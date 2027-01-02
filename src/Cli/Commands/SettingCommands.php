<?php

namespace ShopRex\Cli\Commands;

use ShopRex\Cli\CliError;
use ShopRex\Cli\Command;
use ShopRex\Cli\Input;
use ShopRex\Cli\Kernel;
use ShopRex\Services\I18n;
use ShopRex\Payment\PaymentMethods;
use ShopRex\Services\Maintenance;
use ShopRex\Services\PerPageResolver;
use ShopRex\Services\SettingsRepository;

/** Shop settings, tax rates, shipping methods and number ranges. */
final class SettingCommands
{
    private const SECRET = ['paypal_client_secret', 'stripe_secret_key', 'smtp_password'];
    private const SWITCHES = ['vat_enabled', 'terms_consent_enabled', 'b2b_companies_enabled', 'b2b_groups_enabled', 'b2b_tier_prices_enabled', 'b2b_net_prices_enabled', 'b2b_minimums_enabled', 'b2b_quotes_enabled', 'einvoice_enabled', 'newsletter_enabled', 'license_keys_enabled', 'reviews_enabled', 'payment_reminder_auto_send'];
    /** Smallest value the shop works with - see SettingsAdminController::save() for the first two. */
    private const NUMBERS = ['delivery_days_min' => 0, 'delivery_days_max' => 0, 'download_limit' => 0, 'download_days' => 0, 'gdpr_inactivity_months' => 4, 'audit_log_days' => 1, 'email_log_days' => 7, 'payment_reminder_days' => 1, 'smtp_port' => 1, 'withdrawal_period_days' => 0, 'assumed_delivery_days_after_shipment' => 0];

    /**
     * The commands for settings, maintenance mode, shipping, taxes and number ranges.
     *
     * Each entry names the command, its arguments and its options, followed by a function that does
     * the work. That function usually submits the same form as the page in the back office. Nothing
     * is carried out here: the list is only read by Application.
     *
     * @return Command[]
     */
    public static function all(): array
    {
        // Options that creating and changing have in common, for shipping methods and for tax rates
        $shipping = [
            'name=' => 'Name', 'lang=' => 'Language of the name (default: the shop\'s)', 'tier=*' => 'Price up to a weight in kg: "5=4.90" (replaces all tiers)', 'active' => 'Offered at checkout (--no-active hides it)', 'sort=' => 'Position',
            'free-from=' => 'Free from this order value ("" = never)', 'free-quantity=' => 'Free from this number of items ("" = never)',
            'pickup' => 'The customer fetches the goods (needed for cash on pickup)', 'countries=' => 'Countries it delivers to, with what they cost extra, e.g. "DE,AT:5,CH:12.50"', 'extra-kg=' => 'Above the last tier: per this many kg ...', 'extra-price=' => '... add this price',
        ];
        $tax = ['name=' => 'Name', 'lang=' => 'Language of the name (default: the shop\'s)', 'rate=' => 'Per cent', 'default' => 'Use for new products'];
        return [
            // Settings of the shop, and maintenance mode
            new Command('setting:list', 'List all settings', [], ['show-secrets' => 'Also print the PayPal, Stripe and email passwords'], function (Input $in, Kernel $k) {
                $rows = [['key' => 'site_url', 'value' => SITE_URL]];
                foreach (self::current($k) as $key => $value) {
                    $rows[] = ['key' => $key, 'value' => in_array($key, self::SECRET, true) && $value !== '' && !$in->get('show-secrets') ? '********' : $value];
                }
                return $rows;
            }),
            new Command('setting:get', 'Print one setting', ['key'], [], fn (Input $in, Kernel $k) => $in->arg('key') === 'site_url' ? SITE_URL : (self::current($k)[$in->arg('key')] ?? throw new CliError('Unknown setting. See: bin/shoprex setting:list'))),
            new Command('setting:set', 'Change one setting', ['key', 'value'], [], self::set(...), help: "Keys: bin/shoprex setting:list. Use - as the value to read it from standard input.\nLanguages: setting:set enabled_languages de,en"),
            new Command('setting:favicon', 'Set the icon of the shop (.ico or .png)', ['file'], [], fn (Input $in, Kernel $k) => $k->submit('/admin/settings/favicon', [], ['favicon' => Kernel::file($in->arg('file'))])->report()),

            new Command('maintenance:show', 'Show whether the shop is open, and the texts for visitors', [], [], function (Input $in, Kernel $k) {
                $page = $k->get('/admin/maintenance');
                return ['mode' => $page['mode'], 'texts' => $page['texts']];
            }),
            new Command('maintenance:set', 'Open or close the shop, and edit the texts for visitors', ['mode'], ['lang=' => 'Language of the texts (default: shop language)', 'title=' => 'Heading ("" = standard text)', 'text=' => 'Text ("" = standard text)'], self::saveMaintenance(...), help: "<mode>: off (open), accounts (closed, customers can sign in) or full (completely closed).\nTexts belong to the mode you set; with off, only the mode changes."),

            // Tax rates
            new Command('tax:list', 'List tax rates', [], [], fn (Input $in, Kernel $k) => $k->get('/admin/tax-rates')['rates']),
            new Command('tax:create', 'Create a tax rate', [], $tax, fn (Input $in, Kernel $k) => self::saveTax($in, $k, null)),
            new Command('tax:update', 'Change a tax rate - only what you pass', ['rate'], $tax, fn (Input $in, Kernel $k) => self::saveTax($in, $k, $k->find('tax_rates', $in->arg('rate'), ['name'])), help: '<rate> is an id or name.'),
            new Command('tax:delete', 'Delete a tax rate', ['rate'], [], fn (Input $in, Kernel $k) => $k->submit('/admin/tax-rates', ['delete_id' => $k->find('tax_rates', $in->arg('rate'), ['name'])['id']])->report(), 'Delete this tax rate'),

            // Shipping methods
            new Command('shipping:list', 'List shipping methods', [], [], fn (Input $in, Kernel $k) => $k->get('/admin/shipping')['methods']),
            new Command('shipping:show', 'Show a shipping method with its weight tiers and translations', ['method'], [], function (Input $in, Kernel $k) {
                $method = $k->find('shipping_methods', $in->arg('method'), ['name']);
                return $method + ['tiers' => self::tiers($k, $method['id']), 'countries' => $k->rows('SELECT country_code, surcharge FROM shipping_method_countries WHERE shipping_method_id = ? ORDER BY country_code', [$method['id']]), 'translations' => $k->rows('SELECT language, name FROM shipping_method_translations WHERE shipping_method_id = ? ORDER BY language', [$method['id']])];
            }),
            new Command('shipping:create', 'Create a shipping method', [], $shipping, fn (Input $in, Kernel $k) => self::saveShipping($in, $k, null)),
            new Command('shipping:update', 'Change a shipping method - only what you pass', ['method'], $shipping, fn (Input $in, Kernel $k) => self::saveShipping($in, $k, $k->find('shipping_methods', $in->arg('method'), ['name'])), help: '<method> is an id or name.'),
            new Command('shipping:delete', 'Delete a shipping method', ['method'], [], fn (Input $in, Kernel $k) => $k->submit('/admin/shipping', ['delete_id' => $k->find('shipping_methods', $in->arg('method'), ['name'])['id']])->report(), 'Delete this shipping method'),

            // Countries and currencies
            new Command('market:show', 'Show the shop\'s own country, the countries it delivers to, and the currencies', [], [], function (Input $in, Kernel $k) {
                $page = $k->get('/admin/markets');
                return ['international' => $page['isInternational'], 'home' => $page['home'], 'price_mode' => $page['priceMode'], 'countries' => $page['countries'], 'currencies' => $page['currencies']];
            }),
            new Command('market:set', 'Sell abroad or not, and how - only what you pass', [], ['international' => 'Sell to other countries (--no-international: only at home)', 'home=' => 'The shop\'s own country, e.g. DE', 'price-mode=gross|net' => 'What stays the same in every country: the final price (gross) or the price without tax (net)'], function (Input $in, Kernel $k) {
                $page = $k->get('/admin/markets');
                $fields = ['settings_sent' => '1', 'international_enabled' => $page['isInternational'] ? '1' : '', 'home_country' => $in->has('home') ? self::country((string)$in->get('home')) : $page['home'], 'country_price_mode' => $page['priceMode']];
                return $k->submit('/admin/markets', $in->apply($fields, ['international' => 'international_enabled', 'price-mode' => 'country_price_mode']))->report();
            }),
            new Command('country:set', 'Deliver to a country, or change its taxes', ['country'], ['tax-free' => 'No tax is charged, because it is an export', 'rate=*' => 'Tax there for one of the shop\'s rates, e.g. --rate="Standard=20"; can be repeated'], function (Input $in, Kernel $k) {
                $code = self::country($in->arg('country'));
                $now = $k->get('/admin/markets')['countries'][$code] ?? null;
                $fields = $in->apply(['sent' => '1', 'tax_free' => ($now['tax_free'] ?? false) ? '1' : ''], ['tax-free' => 'tax_free']);
                $fields['rates'] = $now['rates'] ?? [];
                foreach ((array)$in->get('rate', []) as $rate) {
                    [$name, $percent] = array_pad(explode('=', $rate, 2), 2, '');
                    $fields['rates'][$k->find('tax_rates', $name, ['name'])['id']] = Input::number($percent, 'Per cent in --rate');
                }
                return $k->submit('/admin/markets', ['countries' => [$code => $fields]])->report();
            }, help: '<country> is a code like AT, or a name.'),
            new Command('country:remove', 'Don\'t deliver to a country any more', ['country'], [], fn (Input $in, Kernel $k) => $k->submit('/admin/markets', ['countries' => [self::country($in->arg('country')) => ['remove' => '1']]])->report()),
            new Command('currency:set', 'Offer a currency, or change its exchange rate', ['currency', 'rate'], [], fn (Input $in, Kernel $k) => $k->submit('/admin/markets', ['currencies' => [$in->arg('currency') => Input::number($in->arg('rate'), '<rate>')]])->report(), help: '<rate> is how much of it one unit of the shop\'s own currency is worth.'),
            new Command('currency:remove', 'Don\'t offer a currency any more', ['currency'], [], fn (Input $in, Kernel $k) => $k->submit('/admin/markets', ['currencies' => [$in->arg('currency') => '']])->report()),

            // Number ranges, e.g. how the next invoice is numbered
            new Command('numbering:list', 'List number ranges (customers, invoices, ...)', [], [], fn (Input $in, Kernel $k) => array_values($k->get('/admin/numbering')['sequences'])),
            new Command('numbering:update', 'Change a number range - only what you pass', ['type'], ['prefix=' => 'Text before the number', 'suffix=' => 'Text after it', 'date-format=' => 'Date part, PHP format, e.g. Y or Ym ("" = none)', 'padding=' => 'Minimum number of digits', 'start=' => 'First number', 'increment=' => 'Step', 'next=' => 'Next number', 'reset' => 'Start again when the date part changes'], self::saveNumbering(...), help: '<type> as shown by numbering:list.'),
        ];
    }

    /**
     * The code of a country given as code or name.
     *
     * @param string $text E.g. "AT" or "Austria"
     * @return string
     * @throws CliError
     */
    private static function country(string $text): string
    {
        return \ShopRex\Services\Countries::codeOf($text) ?? throw new CliError("Unknown country: $text");
    }

    /**
     * All settings with their present values, including those never saved so far. set() needs the
     * complete list, because the settings form always saves every field.
     *
     * @param Kernel $k Runs requests against the shop, see Cli\Kernel
     * @return array<string, string>
     */
    private static function current(Kernel $k): array
    {
        return array_map(fn ($v) => (string)$v, array_column($k->rows('SELECT setting_key, setting_value FROM settings ORDER BY setting_key'), 'setting_value', 'setting_key'))
            // Settings that only get a row once they are saved for the first time
            + ['enabled_languages' => implode(',', array_keys(I18n::enabledLanguages())), 'site_theme_package' => 'default', 'paypal_mode' => 'sandbox', 'smtp_port' => '587', 'smtp_encryption' => 'tls']
            + array_fill_keys(['paypal_client_id', 'stripe_publishable_key', 'smtp_host', 'smtp_user', ...self::SECRET], '');
    }

    /**
     * Changes one setting. The settings form saves all fields at once, so the
     * others are sent along with their present values.
     *
     * @param Input  $in Arguments and options of the command
     * @param Kernel $k  Runs requests against the shop, see Cli\Kernel
     * @return array<string, string[]>
     * @throws CliError
     */
    private static function set(Input $in, Kernel $k): array
    {
        // "-" reads the value from the standard input. That way a password doesn't end up in the
        // list of typed commands.
        $key = (string)$in->arg('key');
        $value = (string)$in->arg('value');
        $value = $value === '-' ? rtrim((string)stream_get_contents(STDIN), "\r\n") : trim($value);
        // These have pages or commands of their own.
        if ($key === 'site_url') {
            return $k->submit('/admin/settings/site-url', ['site_url' => $value])->report();
        }
        $current = self::current($k);
        if (!isset($current[$key])) {
            throw new CliError("Unknown setting \"$key\". See: bin/shoprex setting:list");
        }
        if (str_starts_with($key, 'maintenance_')) {
            throw CliError::usage('Use maintenance:set.');
        }
        if ($key === 'favicon_path') {
            throw CliError::usage('Use setting:favicon <file>.');
        }

        // The settings form quietly replaces a value it doesn't know by a default. Say so instead.
        $form = $k->get('/admin/settings');
        $languages = array_keys($form['allAvailableLangsForForm']);
        $choices = [
            'site_theme' => array_keys($form['colorThemes']), 'site_theme_package' => array_keys($form['availableThemePackages']),
            'items_per_page_default' => PerPageResolver::OPTIONS, 'paypal_mode' => ['sandbox', 'live'], 'smtp_encryption' => ['tls', 'ssl', 'none'],
            'default_language' => explode(',', $current['enabled_languages']), ...array_fill_keys(self::switches(), ['0', '1']),
        ][$key] ?? null;
        if ($key === 'enabled_languages') {
            $codes = array_values(array_unique(array_filter(array_map('trim', explode(',', $value)))));
            if (!$codes || array_diff($codes, $languages)) {
                throw CliError::usage('Languages, separated by commas: ' . implode(', ', $languages));
            }
            if (!in_array($current['default_language'], $codes, true)) {
                throw CliError::usage("The default language ({$current['default_language']}) must stay enabled - change default_language first.");
            }
            $value = implode(',', $codes);
        } elseif ($choices !== null && !in_array($value, $choices, true)) {
            throw CliError::usage("$key must be one of: " . implode(', ', $choices));
        } elseif (isset(self::NUMBERS[$key]) && (!ctype_digit($value) || (int)$value < self::NUMBERS[$key])) {
            throw CliError::usage("$key must be a whole number, at least " . self::NUMBERS[$key] . '.');
        } elseif ($key === 'shop_email' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            throw CliError::usage('shop_email must be an email address.');
        }

        // Not on the settings page at all, or an empty secret (which the form takes as "keep the old one").
        if (in_array($key, ['withdrawal_period_days', 'assumed_delivery_days_after_shipment', 'flat_shipping_cost', 'free_shipping_threshold'], true) || (in_array($key, self::SECRET, true) && $value === '')) {
            $k->container()->make(SettingsRepository::class)->upsert($key, $value);
            return ['messages' => ['Saved.']];
        }
        // Send the whole form: the new value first ("+" keeps the left one), then the present ones.
        // Secrets are left out, which the form takes as "unchanged".
        $fields = [$key => $value] + array_diff_key($current, array_flip(self::SECRET));
        // The form sends languages as a list and a switch as "1" or nothing.
        $fields['enabled_languages'] = explode(',', $fields['enabled_languages']);
        foreach (self::switches() as $switch) {
            $fields[$switch] = $fields[$switch] === '1' ? '1' : '';
        }
        return $k->submit('/admin/settings', $fields)->report();
    }

    /**
     * Opens or closes the shop, and changes the texts visitors see meanwhile.
     *
     * @param Input  $in Arguments and options of the command
     * @param Kernel $k  Runs requests against the shop, see Cli\Kernel
     * @return array<string, string[]>
     */
    private static function saveMaintenance(Input $in, Kernel $k): array
    {
        $mode = (string)$in->arg('mode');
        if (!in_array($mode, Maintenance::MODES, true)) {
            throw CliError::usage('<mode> must be one of: ' . implode(', ', Maintenance::MODES));
        }
        $texts = [];
        if ($in->anyOf('title', 'text', 'lang')) {
            if ($mode === Maintenance::OFF) {
                throw CliError::usage('Texts belong to the modes accounts and full.');
            }
            // The form keeps every text that isn't sent
            $texts[$mode][$k->checkLanguage((string)$in->get('lang', $k->defaultLanguage()))] = $in->apply([], ['title' => 'title', 'text' => 'text']);
        }
        return $k->submit('/admin/maintenance', ['mode' => $mode, 'texts' => $texts])->report();
    }

    /**
     * All settings that are either on or off, including one for each payment method.
     *
     * @return string[]
     */
    private static function switches(): array
    {
        return [...self::SWITCHES, ...array_keys(PaymentMethods::switches())];
    }

    /**
     * The name belongs to the shop's language or, with --lang, to another one.
     *
     * @param Input                $in     Arguments and options of the command
     * @param Kernel               $k      Runs requests against the shop, see Cli\Kernel
     * @param array<string, mixed> $fields Form fields with their values
     * @param bool                 $exists Whether there is such a record yet
     * @return array<string, mixed>
     */
    private static function applyName(Input $in, Kernel $k, array $fields, bool $exists): array
    {
        $lang = $k->checkLanguage((string)$in->get('lang', $k->defaultLanguage()));
        if ($lang === $k->defaultLanguage()) {
            return $in->apply($fields, ['name' => 'name']);
        }
        if (!$exists) {
            throw CliError::usage("Create it in the shop's default language ({$k->defaultLanguage()}) first, then add the name with --lang=$lang.");
        }
        return $in->has('name') ? ['name_translations' => [$lang => (string)$in->get('name')]] + $fields : $fields;
    }

    /**
     * Fills in and submits the form of a tax rate; $rate is null for a new one.
     *
     * @param Input                     $in   Arguments and options of the command
     * @param Kernel                    $k    Runs requests against the shop, see Cli\Kernel
     * @param array<string, mixed>|null $rate Row from the tax_rates table, null for a new one
     * @return array{messages: string[], id: int}
     */
    private static function saveTax(Input $in, Kernel $k, ?array $rate): array
    {
        if ($in->has('rate')) {
            Input::number((string)$in->get('rate'), '--rate');
        }
        if ($rate && $rate['is_default'] && $in->get('default') === false) {
            throw CliError::usage('One rate must be the default - make another one the default instead.');
        }
        $fields = $rate ? ['id' => $rate['id'], 'name' => $rate['name'], 'rate' => $rate['rate'], 'is_default' => $rate['is_default'] ? '1' : ''] : [];
        $result = $k->submit('/admin/tax-rates', $in->apply(self::applyName($in, $k, $fields, $rate !== null), ['rate' => 'rate', 'default' => 'is_default']));
        return $result->report(['id' => (int)($rate['id'] ?? $k->lastId('tax_rates'))]);
    }

    /**
     * The weight tiers of a shipping method ("up to 5 kg: 4.90"), lightest first.
     *
     * @param Kernel     $k  Runs requests against the shop, see Cli\Kernel
     * @param int|string $id Id of the shipping method
     * @return array<int, array{up_to_weight_kg: string, price: string}>
     */
    private static function tiers(Kernel $k, int|string $id): array
    {
        return $k->rows('SELECT up_to_weight_kg, price FROM shipping_weight_tiers WHERE shipping_method_id = ? ORDER BY up_to_weight_kg', [$id]);
    }

    /**
     * Fills in and submits the form of a shipping method; $method is null for a new one.
     *
     * @param Input                     $in     Arguments and options of the command
     * @param Kernel                    $k      Runs requests against the shop, see Cli\Kernel
     * @param array<string, mixed>|null $method Row from the shipping_methods table, null for a new one
     * @return array{messages: string[], id: int}
     */
    private static function saveShipping(Input $in, Kernel $k, ?array $method): array
    {
        // Check the numbers here, so that the message can name the option and not the form field.
        foreach (['sort', 'free-from', 'free-quantity', 'extra-kg', 'extra-price'] as $option) {
            if ($in->has($option)) {
                Input::number((string)$in->get($option), "--$option", in_array($option, ['sort', 'free-quantity'], true));
            }
        }
        $map = ['free-from' => 'free_shipping_min_order_value', 'free-quantity' => 'free_shipping_min_quantity', 'extra-kg' => 'extra_weight_step_kg', 'extra-price' => 'extra_weight_step_price'];
        $fields = ['is_active' => '1'];
        // The form always saves all fields, so start with the present values, including the prices
        // by weight ("tiers").
        if ($method) {
            $fields = ['id' => $method['id'], 'name' => $method['name'], 'is_active' => $method['is_active'] ? '1' : '', 'is_pickup' => $method['is_pickup'] ? '1' : '', 'sort_order' => $method['sort_order']];
            foreach ($map as $field) {
                $fields[$field] = (string)$method[$field];
            }
            $tiers = self::tiers($k, $method['id']);
            $fields += ['tier_up_to' => array_column($tiers, 'up_to_weight_kg'), 'tier_price' => array_column($tiers, 'price')];
        }
        $fields = $in->apply(self::applyName($in, $k, $fields, $method !== null), $map + ['active' => 'is_active', 'pickup' => 'is_pickup', 'sort' => 'sort_order']);
        if ($in->has('countries')) {
            $fields['countries_sent'] = '1';
            foreach (array_filter(array_map('trim', explode(',', (string)$in->get('countries')))) as $entry) {
                [$country, $surcharge] = array_pad(explode(':', $entry, 2), 2, '');
                $fields['countries'][self::country($country)] = ['chosen' => '1', 'surcharge' => $surcharge === '' ? '' : Input::number($surcharge, 'Surcharge in --countries')];
            }
        }
        if ($in->has('tier')) {
            $fields['tier_up_to'] = $fields['tier_price'] = [];
            foreach ($in->get('tier') as $tier) {
                [$weight, $price] = array_pad(explode('=', $tier, 2), 2, '');
                if (trim($weight) === '' || trim($price) === '') {
                    throw CliError::usage('--tier must look like "5=4.90" (up to 5 kg for 4.90).');
                }
                $fields['tier_up_to'][] = Input::number($weight, 'Weight in --tier');
                $fields['tier_price'][] = Input::number($price, 'Price in --tier');
            }
        }
        $result = $k->submit('/admin/shipping', $fields);
        return $result->report(['id' => (int)($method['id'] ?? $k->lastId('shipping_methods'))]);
    }

    /**
     * Changes how invoice, order and other numbers are built.
     *
     * @param Input  $in Arguments and options of the command
     * @param Kernel $k  Runs requests against the shop, see Cli\Kernel
     * @return array<string, string[]>
     */
    private static function saveNumbering(Input $in, Kernel $k): array
    {
        // The page saves all number ranges together, so start with all of them.
        $sequences = $k->get('/admin/numbering')['sequences'];
        $type = (string)$in->arg('type');
        if (!isset($sequences[$type])) {
            throw CliError::usage('<type> must be one of: ' . implode(', ', array_keys($sequences)));
        }
        $map = ['prefix' => 'prefix', 'suffix' => 'suffix', 'date-format' => 'date_format', 'padding' => 'padding', 'start' => 'start_value', 'increment' => 'increment', 'next' => 'next_value', 'reset' => 'reset_on_date_change'];
        // These must be numbers. An empty text would pass the check as "nothing entered", so it is
        // refused here.
        foreach (['padding', 'start', 'increment', 'next'] as $option) {
            if ($in->has($option) && Input::number((string)$in->get($option), "--$option", true) === '') {
                throw CliError::usage("--$option needs a number.");
            }
        }
        // Change only the chosen one and then build the form: one list per field, with an entry for
        // every number range.
        $sequences[$type] = $in->apply($sequences[$type], $map);
        $fields = [];
        foreach ($sequences as $name => $row) {
            foreach ($map as $field) {
                $fields[$field][$name] = $row[$field];
            }
        }
        return $k->submit('/admin/numbering', $fields)->report();
    }
}
