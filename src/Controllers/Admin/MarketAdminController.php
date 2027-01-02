<?php

namespace ShopRex\Controllers\Admin;

use ShopRex\Core\Shop;
use ShopRex\Core\Container;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Services\Countries;
use ShopRex\Services\Market;
use ShopRex\Services\SettingsRepository;

/**
 * Admin -> Countries & Currencies: the shop's own country, the countries it
 * delivers to with their tax rates, and the currencies customers can pay in.
 * What shipping to a country costs is set with each shipping method.
 */
final class MarketAdminController extends AdminCrudController
{
    /** @var \PDO */
    private readonly \PDO $pdo;
    /** @var SettingsRepository */
    private readonly SettingsRepository $settings;

    /**
     * Gets what the actions of this page work with. The container hands it out, so that everything
     * in one request shares the same objects.
     *
     * @param Request   $request   The request being answered
     * @param Container $container Hands out the services, see src/container.php
     */
    public function __construct(Request $request, Container $container)
    {
        parent::__construct($request, $container);
        $this->pdo = $container->make(\PDO::class);
        $this->settings = $container->make(SettingsRepository::class);
    }

    /**
     * Shows the page.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function index(Request $request): Response
    {
        return $this->page([]);
    }

    /**
     * Saves everything on the page. Only what was sent is changed, so the command line can send a
     * single country or currency.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function save(Request $request): Response
    {
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        // 1. Read and check everything first: either all of it is saved or nothing.
        $errors = [];
        $home = strtoupper((string)$request->post('home_country', $this->market()->home()));
        if (!isset(Countries::all()[$home])) {
            $errors['home_country'] = __('admin.markets.unknown_country');
        }
        $countries = $this->sentCountries($request, $home, $errors);
        $currencies = $this->sentCurrencies($request, $errors);
        if ($errors) {
            return $this->page($errors);
        }

        // 2. Save
        $this->pdo->beginTransaction();
        if ($request->post('settings_sent')) {
            $this->settings->upsert('international_enabled', $request->post('international_enabled') ? '1' : '0');
            $this->settings->upsert('country_price_mode', $request->post('country_price_mode') === 'net' ? 'net' : 'gross');
            $this->settings->upsert('home_country', $home);
        }
        foreach ($countries as $code => $country) {
            $this->pdo->prepare('DELETE FROM country_tax_rates WHERE country_code = ?')->execute([$code]);
            if ($country === null) {
                $this->pdo->prepare('DELETE FROM countries WHERE code = ?')->execute([$code]);
                $this->pdo->prepare('DELETE FROM shipping_method_countries WHERE country_code = ?')->execute([$code]);
                continue;
            }
            $this->pdo->prepare('INSERT INTO countries (code, tax_free) VALUES (?, ?) ON DUPLICATE KEY UPDATE tax_free = VALUES(tax_free)')->execute([$code, $country['tax_free'] ? 1 : 0]);
            foreach ($country['rates'] as $id => $rate) {
                $this->pdo->prepare('INSERT INTO country_tax_rates (country_code, tax_rate_id, rate) VALUES (?, ?, ?)')->execute([$code, $id, $rate]);
            }
        }
        foreach ($currencies as $code => $rate) {
            if ($rate === null) {
                $this->pdo->prepare('DELETE FROM currencies WHERE code = ?')->execute([$code]);
            } else {
                $this->pdo->prepare('INSERT INTO currencies (code, rate) VALUES (?, ?) ON DUPLICATE KEY UPDATE rate = VALUES(rate)')->execute([$code, $rate]);
            }
        }
        $this->pdo->commit();
        $this->flash('success', __('admin.markets.saved'));
        return $this->redirect('/admin/markets');
    }

    /**
     * The countries from the form.
     *
     * @param Request               $request The request being answered
     * @param string                $home    The shop's own country, which isn't in the list
     * @param array<string, string> $errors  Messages are added here
     * @return array<string, array{tax_free: bool, rates: array<int, float>}|null> By code; null means: remove
     */
    private function sentCountries(Request $request, string $home, array &$errors): array
    {
        $countries = [];
        $rateIds = array_map('intval', $this->pdo->query('SELECT id FROM tax_rates')->fetchAll(\PDO::FETCH_COLUMN));
        foreach ((array)$request->post('countries', []) as $code => $sent) {
            $code = strtoupper((string)$code);
            if (!is_array($sent) || !isset(Countries::all()[$code])) {
                $errors[] = __('admin.markets.unknown_country');
                continue;
            }
            if (!empty($sent['remove'])) {
                $countries[$code] = null;
                continue;
            }
            $countries[$code] = ['tax_free' => !empty($sent['tax_free']), 'rates' => []];
            foreach ((array)($sent['rates'] ?? []) as $id => $rate) {
                $rate = str_replace(',', '.', trim((string)$rate));
                if ($rate === '' || !in_array((int)$id, $rateIds, true)) {
                    continue; // empty: as in the shop's own country
                }
                if (!is_numeric($rate) || $rate < 0 || $rate > 100) {
                    $errors["rate_{$code}_$id"] = __('admin.markets.invalid_rate', ['country' => Countries::name($code)]);
                    continue;
                }
                $countries[$code]['rates'][(int)$id] = round((float)$rate, 2);
            }
        }
        // New ones: a single country, or all of the EU at once. Goods that leave the EU are free of
        // tax, so that is ticked for them.
        $new = $request->post('add_eu') ? array_filter(array_keys(Countries::all()), Countries::isEu(...)) : [];
        if ($request->post('add_country')) {
            $new[] = strtoupper((string)$request->post('add_country'));
        }
        foreach ($new as $code) {
            if (!isset(Countries::all()[$code])) {
                $errors['add_country'] = __('admin.markets.unknown_country');
            } elseif ($code !== $home) {
                $countries[$code] ??= isset($this->market()->countries()[$code]) && $this->market()->isInternational()
                    ? ['tax_free' => (bool)$this->market()->countries()[$code]['tax_free'], 'rates' => $this->market()->countries()[$code]['rates']]
                    : ['tax_free' => Countries::isEu($home) && !Countries::isEu($code), 'rates' => []];
            }
        }
        unset($countries[$home]);
        return $countries;
    }

    /**
     * The currencies from the form.
     *
     * @param Request               $request The request being answered
     * @param array<string, string> $errors  Messages are added here
     * @return array<string, float|null> Exchange rate by code; null means: remove
     */
    private function sentCurrencies(Request $request, array &$errors): array
    {
        $sent = (array)$request->post('currencies', []);
        if ($request->post('add_currency')) {
            $sent[(string)$request->post('add_currency')] = $request->post('add_currency_rate', '');
        }
        $currencies = [];
        foreach ($sent as $code => $rate) {
            $code = strtoupper((string)$code);
            $rate = str_replace(',', '.', trim((string)$rate));
            if (!isset(Market::CURRENCIES[$code]) || $code === $this->market()->baseCurrency()) {
                $errors['add_currency'] = __('admin.markets.unknown_currency');
            } elseif ($rate === '') {
                $currencies[$code] = null;
            } elseif (!is_numeric($rate) || $rate < 0.000001 || $rate > 9999999) {
                $errors["currency_$code"] = __('admin.markets.invalid_exchange_rate', ['currency' => $code]);
            } else {
                $currencies[$code] = (float)$rate;
            }
        }
        // A new one needs its rate. Empty only means "remove" for one that is there.
        if ($request->post('add_currency') && trim((string)$request->post('add_currency_rate', '')) === '') {
            $errors['add_currency_rate'] = __('admin.markets.invalid_exchange_rate', ['currency' => (string)$request->post('add_currency')]);
        }
        return $currencies;
    }

    /**
     * The page itself.
     *
     * @param array<string, string> $errors Messages to show
     * @return Response
     */
    private function page(array $errors): Response
    {
        $rates = [];
        foreach ($this->pdo->query('SELECT * FROM country_tax_rates')->fetchAll() as $row) {
            $rates[$row['country_code']][(int)$row['tax_rate_id']] = (float)$row['rate'];
        }
        $countries = [];
        foreach ($this->pdo->query('SELECT * FROM countries')->fetchAll() as $row) {
            $countries[$row['code']] = ['name' => Countries::name($row['code']), 'tax_free' => (bool)$row['tax_free'], 'rates' => $rates[$row['code']] ?? []];
        }
        unset($countries[$this->market()->home()]);
        $countries = array_replace(array_intersect_key(Countries::all(), $countries), $countries); // in alphabetical order
        // Countries nothing is sent to yet: no shipping method names them.
        $served = $this->pdo->query('SELECT DISTINCT c.country_code FROM shipping_method_countries c JOIN shipping_methods m ON m.id = c.shipping_method_id WHERE m.is_active = 1 AND m.shop_id = ' . Shop::id())->fetchAll(\PDO::FETCH_COLUMN);
        return $this->render('markets/index', [
            'errors' => $errors, 'isInternational' => $this->settings->get('international_enabled', '0') === '1', 'home' => $this->market()->home(),
            'priceMode' => (string)$this->settings->get('country_price_mode', 'gross'), 'allCountries' => Countries::all(),
            'countries' => $countries, 'unserved' => array_diff(array_keys($countries), $served),
            'taxRates' => $this->pdo->query('SELECT id, name, rate FROM tax_rates ORDER BY rate DESC')->fetchAll(), 'baseCurrency' => $this->market()->baseCurrency(),
            'currencies' => $this->pdo->query('SELECT * FROM currencies ORDER BY code')->fetchAll(), 'pageTitle' => __('admin.markets'),
        ]);
    }

    /**
     * The service behind this page.
     *
     * @return Market
     */
    private function market(): Market
    {
        return $this->container->make(Market::class);
    }
}
