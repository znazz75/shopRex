<?php

namespace ShopRex\Services;

use ShopRex\Core\Shop;
use ShopRex\Core\Auth\CustomerAuth;
use ShopRex\Core\Session;

/**
 * Who is buying, where the goods go, and in which currency: everything that
 * makes the same product cost something else for different customers.
 *
 * Product prices are kept once, for the shop's own country and in its own
 * currency. Services\TaxCalculator asks this class for the tax rate, and turns
 * the finished price into the customer's with price(), in one place only, so
 * that the product page, the cart and the order can't disagree.
 *
 * In the back office nobody is buying: there the shop's own country and
 * currency apply, until use() or forOrder() says otherwise.
 */
final class Market
{
    /** Currencies the shop can be offered in, with their signs. Only ones with two decimals, as the tables and most payment providers expect. */
    public const CURRENCIES = [
        'EUR' => '€', 'USD' => '$', 'GBP' => '£', 'CHF' => 'CHF', 'PLN' => 'zł', 'CZK' => 'Kč', 'DKK' => 'DKK', 'SEK' => 'SEK', 'NOK' => 'NOK',
        'RON' => 'RON', 'CAD' => 'CA$', 'AUD' => 'A$', 'NZD' => 'NZ$', 'SGD' => 'S$', 'HKD' => 'HK$', 'AED' => 'AED',
    ];

    private const COUNTRY_KEY = 'market_country';
    private const CURRENCY_KEY = 'market_currency';

    /** Set by use() and forOrder(), instead of the visitor's. @var array<string, mixed>|null */
    private ?array $fixed = null;
    /** The visitor's, kept as long as nothing changes. @var array<string, mixed>|null */
    private ?array $visitor = null;
    /** @var array<string, array<string, mixed>>|null */
    private array $countries = [];
    /** @var array<string, array<string, mixed>>|null */
    private array $currencies = [];
    /** @var array<int, array<int, array{min_quantity: int, price: float}>> Tier prices by product */
    private array $tiers = [];

    /**
     * Stores what it is given, for the functions below. PHP does that by itself for parameters
     * marked "private" or "public", so there is nothing left to do here.
     *
     * @param \PDO               $pdo      Connection to the database
     * @param SettingsRepository $settings The shop's settings
     * @param Session|null       $session  Where a visitor's choice is kept, null for the back office
     */
    public function __construct(private readonly \PDO $pdo, private readonly SettingsRepository $settings, private readonly ?Session $session = null)
    {
    }

    // ------------------------------------------------------------ the shop

    /**
     * Whether the shop sells to other countries.
     *
     * @return bool
     */
    public function isInternational(): bool
    {
        return $this->settings->get('international_enabled', '0') === '1';
    }

    /**
     * The country the shop itself is in.
     *
     * @return string Two letters, e.g. "DE"
     */
    public function home(): string
    {
        return strtoupper((string)$this->settings->get('home_country', 'DE')) ?: 'DE';
    }

    /**
     * The currency in which prices are entered.
     *
     * @return string E.g. "EUR"
     */
    public function baseCurrency(): string
    {
        return strtoupper((string)$this->settings->get('currency', 'EUR')) ?: 'EUR';
    }

    /**
     * The countries the shop delivers to, its own included.
     *
     * @return array<string, array<string, mixed>> Code => row from the countries table
     */
    public function countries(): array
    {
        if (!isset($this->countries[Shop::id()])) {
            $this->countries[Shop::id()] = [$this->home() => ['code' => $this->home(), 'tax_free' => 0, 'rates' => []]];
            if ($this->isInternational()) {
                foreach ($this->pdo->query('SELECT * FROM countries ORDER BY code')->fetchAll() as $row) {
                    $this->countries[Shop::id()][$row['code']] ??= $row + ['rates' => []];
                }
                foreach ($this->pdo->query('SELECT * FROM country_tax_rates')->fetchAll() as $row) {
                    if (isset($this->countries[Shop::id()][$row['country_code']])) {
                        $this->countries[Shop::id()][$row['country_code']]['rates'][(int)$row['tax_rate_id']] = (float)$row['rate'];
                    }
                }
            }
        }
        return $this->countries[Shop::id()];
    }

    /**
     * The currencies customers can choose from, the shop's own first.
     *
     * @return array<string, array<string, mixed>> Code => row from the currencies table
     */
    public function currencies(): array
    {
        if (!isset($this->currencies[Shop::id()])) {
            $this->currencies[Shop::id()] = [$this->baseCurrency() => ['code' => $this->baseCurrency(), 'rate' => 1.0]];
            if ($this->isInternational()) {
                foreach ($this->pdo->query('SELECT * FROM currencies WHERE rate > 0 ORDER BY code')->fetchAll() as $row) {
                    $this->currencies[Shop::id()][$row['code']] ??= $row;
                }
            }
        }
        return $this->currencies[Shop::id()];
    }

    /**
     * The sign of a currency.
     *
     * @param string $code E.g. "CHF"; empty for the shop's own
     * @return string
     */
    public function symbol(string $code): string
    {
        if ($code === '' || $code === $this->baseCurrency()) {
            return (string)$this->settings->get('currency_symbol', SHOPREX_CURRENCY_SYMBOL) ?: SHOPREX_CURRENCY_SYMBOL;
        }
        return self::CURRENCIES[$code] ?? $code;
    }

    // ----------------------------------------------------------- the buyer

    /**
     * Remembers where the visitor wants the goods sent, or what they want to pay with. Anything the
     * shop doesn't offer is ignored.
     *
     * @param string|null $country  Two letters, null to leave it
     * @param string|null $currency E.g. "CHF", null to leave it
     * @return void
     */
    public function choose(?string $country, ?string $currency): void
    {
        if ($country !== null && isset($this->countries()[$country])) {
            $this->session?->set(self::COUNTRY_KEY, $country);
        }
        if ($currency !== null && isset($this->currencies()[$currency])) {
            $this->session?->set(self::CURRENCY_KEY, $currency);
        }
    }

    /**
     * Calculates for a certain customer from now on, whoever is signed in. For orders that staff
     * enter.
     *
     * @param array<string, mixed>|null $customer Row from the customers table, null for a guest
     * @param string|null               $country  Two letters, null for the shop's own
     * @param string|null               $currency E.g. "CHF", null for the shop's own
     * @return void
     */
    public function use(?array $customer, ?string $country, ?string $currency = null): void
    {
        $this->fixed = $this->buyer($customer, $country ?? $this->home(), $currency ?? $this->baseCurrency());
    }

    /**
     * Calculates as it was when an order was placed: same country, same tax treatment, same
     * exchange rate. For changing an order later.
     *
     * @param array<string, mixed>      $order    Row from the orders table
     * @param array<string, mixed>|null $customer The customer it belongs to, null for a guest
     * @return void
     */
    public function forOrder(array $order, ?array $customer): void
    {
        $this->use($customer, $order['shipping_country_code'] ?? null, $order['currency'] ?: null);
        $this->fixed['net'] = !empty($order['shows_net']);
        $this->fixed['treatment'] = $order['tax_treatment'] ?: 'home';
        $this->fixed['currency'] = $order['currency'] ?: $this->baseCurrency();
        $this->fixed['rate'] = (float)$order['exchange_rate'] ?: 1.0;
    }

    /**
     * Ends what use() or forOrder() began.
     *
     * @return void
     */
    public function reset(): void
    {
        $this->fixed = null;
    }

    /**
     * Where the goods go.
     *
     * @return string Two letters, e.g. "AT"
     */
    public function country(): string
    {
        return $this->now()['country'];
    }

    /**
     * What the buyer pays with.
     *
     * @return string E.g. "CHF"
     */
    public function currency(): string
    {
        return $this->now()['currency'];
    }

    /**
     * How much of the buyer's currency one unit of the shop's own is worth.
     *
     * @return float
     */
    public function exchangeRate(): float
    {
        return $this->now()['rate'];
    }

    /**
     * Which tax applies: "home" (that of the shop's country), "country" (that of the buyer's),
     * "eu_company" (none: a company in another EU country pays it there) or "export" (none).
     *
     * @return string
     */
    public function taxTreatment(): string
    {
        return $this->now()['treatment'];
    }

    /**
     * Whether the order is free of tax because of where it goes.
     *
     * @return bool
     */
    public function isTaxFree(): bool
    {
        return in_array($this->taxTreatment(), ['eu_company', 'export'], true);
    }

    /**
     * The customer group of the buyer.
     *
     * @return array<string, mixed>|null Row from the customer_groups table, null without one
     */
    public function group(): ?array
    {
        return $this->now()['group'];
    }

    /**
     * Whether this buyer sees prices without tax.
     *
     * @return bool
     */
    public function showsNet(): bool
    {
        return $this->now()['net'];
    }

    /**
     * Something that changes whenever prices may change, for what is kept during a request.
     *
     * @return string
     */
    public function key(): string
    {
        $now = $this->now();
        return implode('|', [$now['country'], $now['currency'], $now['rate'], $now['treatment'], $now['group']['id'] ?? '', (int)$now['net']]);
    }

    // ---------------------------------------------------------- calculating

    /**
     * The tax rate for this buyer.
     *
     * @param int|null $taxRateId Which of the shop's tax rates the product has
     * @param float    $homeRate  Per cent in the shop's own country
     * @return float
     */
    public function taxRate(?int $taxRateId, float $homeRate): float
    {
        return match ($this->taxTreatment()) {
            'eu_company', 'export' => 0.0,
            'country' => $this->now()['rates'][(int)$taxRateId] ?? $homeRate,
            default => $homeRate,
        };
    }

    /**
     * Whether the price without tax is what stays the same in another country. Otherwise customers
     * pay the same everywhere, and the tax in it differs.
     *
     * @return bool
     */
    public function keepsNet(): bool
    {
        return $this->isTaxFree() || ($this->taxTreatment() === 'country' && $this->settings->get('country_price_mode', 'gross') === 'net');
    }

    /**
     * Turns a finished price for the shop's own country into what this buyer pays.
     *
     * @param float $homeGross Price with the tax of the shop's country, in its currency
     * @param float $homeRate  Tax rate there, in per cent
     * @param float $rate      Tax rate for the buyer, from taxRate()
     * @return float
     */
    public function price(float $homeGross, float $homeRate, float $rate): float
    {
        return $this->convert($this->keepsNet() ? $homeGross / (1 + $homeRate / 100) * (1 + $rate / 100) : $homeGross);
    }

    /**
     * An amount in the buyer's currency, e.g. from which order value shipping is free.
     *
     * @param float $amount In the shop's own currency
     * @return float
     */
    public function convert(float $amount): float
    {
        return round($amount * $this->exchangeRate(), 2);
    }

    /**
     * What shipping costs this buyer. Shipping prices are entered with tax, which comes off if the
     * order is free of tax.
     *
     * @param float $amount With tax, in the shop's own currency
     * @return float
     */
    public function shipping(float $amount): float
    {
        if ($amount > 0 && $this->isTaxFree() && $this->settings->get('vat_enabled', '1') === '1') {
            $amount /= 1 + (float)$this->pdo->query('SELECT rate FROM tax_rates ORDER BY is_default DESC, rate DESC LIMIT 1')->fetchColumn() / 100;
        }
        return $this->convert($amount);
    }

    /**
     * The best price without tax for a quantity, from the tier prices of a product.
     *
     * @param int $productId Id of the product
     * @param int $quantity  Number of pieces
     * @return float|null Null if no tier price applies
     */
    public function tierPrice(int $productId, int $quantity): ?float
    {
        $prices = array_column(array_filter($this->tierPrices($productId), fn ($tier) => $tier['min_quantity'] <= $quantity), 'price');
        return $prices ? min($prices) : null;
    }

    /**
     * The tier prices of a product that this buyer can get: those for everybody and those of their
     * group.
     *
     * @param int $productId Id of the product
     * @return array<int, array{min_quantity: int, price: float}> Prices without tax, smallest quantity first
     */
    public function tierPrices(int $productId): array
    {
        if ($this->settings->get('b2b_tier_prices_enabled', '0') !== '1') {
            return [];
        }
        $group = (int)($this->group()['id'] ?? 0);
        if (!isset($this->tiers[$productId])) {
            $stmt = $this->pdo->prepare('SELECT customer_group_id, min_quantity, price FROM product_tier_prices WHERE product_id = ? ORDER BY min_quantity, price');
            $stmt->execute([$productId]);
            $this->tiers[$productId] = $stmt->fetchAll();
        }
        return array_values(array_map(
            fn ($tier) => ['min_quantity' => (int)$tier['min_quantity'], 'price' => (float)$tier['price']],
            array_filter($this->tiers[$productId], fn ($tier) => $tier['customer_group_id'] === null || (int)$tier['customer_group_id'] === $group)
        ));
    }

    // ------------------------------------------------------------- internal

    /**
     * The buyer that counts now: the one set by use(), else the visitor.
     *
     * @return array<string, mixed>
     */
    private function now(): array
    {
        if ($this->fixed !== null) {
            return $this->fixed;
        }
        $customer = $this->session ? CustomerAuth::current() : null;
        $chosen = [$customer, $this->session?->get(self::COUNTRY_KEY), $this->session?->get(self::CURRENCY_KEY)];
        if (($this->visitor['chosen'] ?? null) !== $chosen) {
            $country = $chosen[1] ?? ($customer && $this->isInternational() ? $this->countryOf((int)$customer['id']) : null);
            $this->visitor = $this->buyer($customer, $country ?? $this->home(), $chosen[2] ?? $this->baseCurrency()) + ['chosen' => $chosen];
        }
        return $this->visitor;
    }

    /**
     * Puts together everything about one buyer. What the shop doesn't offer any more falls back to
     * its own country and currency.
     *
     * @param array<string, mixed>|null $customer Row from the customers table, null for a guest
     * @param string                    $country  Two letters
     * @param string                    $currency E.g. "CHF"
     * @return array<string, mixed>
     */
    private function buyer(?array $customer, string $country, string $currency): array
    {
        $country = isset($this->countries()[$country]) ? $country : $this->home();
        $currency = isset($this->currencies()[$currency]) ? $currency : $this->baseCurrency();
        $rates = $this->countries()[$country]['rates'];
        $group = $this->groupOf($customer);
        return [
            'net' => !empty($group['shows_net']) && $this->settings->get('b2b_net_prices_enabled', '0') === '1',
            'country' => $country, 'currency' => $currency, 'rate' => (float)$this->currencies()[$currency]['rate'],
            'treatment' => $this->treatment($customer, $country), 'rates' => $rates, 'group' => $group,
        ];
    }

    /**
     * Decides which tax applies, see taxTreatment().
     *
     * @param array<string, mixed>|null $customer Row from the customers table, null for a guest
     * @param string                    $country  Two letters
     * @return string
     */
    private function treatment(?array $customer, string $country): string
    {
        if ($country === $this->home() || $this->settings->get('vat_enabled', '1') !== '1') {
            return 'home';
        }
        // A company in another EU country: only with an approved account and a VAT ID from another
        // country that was checked. Otherwise the shop would have to pay the tax itself.
        $isCompany = $customer && ($customer['company_status'] ?? '') === 'approved' && !empty($customer['vat_id_checked_at'])
            && $this->settings->get('b2b_companies_enabled', '0') === '1' && !str_starts_with((string)$customer['vat_id'], self::vatPrefix($this->home()));
        if ($isCompany && Countries::isEu($country) && Countries::isEu($this->home())) {
            return 'eu_company';
        }
        $row = $this->countries()[$country];
        return $row['tax_free'] ? 'export' : ($row['rates'] ? 'country' : 'home');
    }

    /**
     * How VAT IDs of a country begin: with its code, except for Greece.
     *
     * @param string $country Two letters
     * @return string
     */
    public static function vatPrefix(string $country): string
    {
        return $country === 'GR' ? 'EL' : $country;
    }

    /**
     * The group a customer belongs to, if groups are switched on. A company whose account isn't
     * approved yet has to wait for its prices.
     *
     * @param array<string, mixed>|null $customer Row from the customers table, null for a guest
     * @return array<string, mixed>|null
     */
    private function groupOf(?array $customer): ?array
    {
        if (empty($customer['customer_group_id']) || $this->settings->get('b2b_groups_enabled', '0') !== '1' || in_array($customer['company_status'], ['pending', 'rejected'], true)) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT * FROM customer_groups WHERE id = ?');
        $stmt->execute([$customer['customer_group_id']]);
        return $stmt->fetch() ?: null;
    }

    /**
     * The country of a customer's default address, if the shop delivers there.
     *
     * @param int $customerId Id of the customer
     * @return string|null
     */
    private function countryOf(int $customerId): ?string
    {
        $stmt = $this->pdo->prepare('SELECT country FROM customer_addresses WHERE customer_id = ? ORDER BY is_default DESC, id LIMIT 1');
        $stmt->execute([$customerId]);
        $code = Countries::codeOf((string)$stmt->fetchColumn());
        return isset($this->countries()[$code ?? '']) ? $code : null;
    }
}
