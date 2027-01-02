<?php

namespace ShopRex\Services;

use ShopRex\Core\Shop;
use ShopRex\Payment\PaymentMethods;

/**
 * The `settings` table. One shared instance (registered in the Container):
 * writing invalidates its own cache immediately, so
 * a write is visible to the very next get() in the same request.
 */
final class SettingsRepository
{
    /**
     * In-memory copy of the whole `settings` table, keyed by setting_key; null
     * means "not loaded yet this request". Set back to null by invalidate() so
     * the next get() re-reads from the database.
     *
     * @var array<string, string|null>|null
     */
    private ?array $cache = null;

    /**
     * Settings with one value for all shops: what the shared products are priced and written in, and
     * how long data is kept. Every other setting exists once per shop.
     */
    public const COMMON = [
        'db_version', 'default_language', 'currency', 'currency_symbol', 'vat_enabled',
        'gdpr_inactivity_months', 'audit_log_days', 'email_log_days', 'license_keys_enabled',
    ];

    /**
     * Stores what it is given, for the functions below. PHP does that by itself for parameters
     * marked "private" or "public", so there is nothing left to do here.
     *
     * @param \PDO $pdo Connection to the database
     */
    public function __construct(private readonly \PDO $pdo)
    {
    }

    /**
     * Reads one setting by its key (e.g. "site_name"), falling back to $default when no row exists for it.
     *
     * @param string      $key     Name of the setting
     * @param string|null $default Used if there is no such value
     * @return string|null
     */
    public function get(string $key, ?string $default = null): ?string
    {
        $this->loadIfNeeded();
        return $this->cache[self::shopFor($key)][$key] ?? $default;
    }

    /**
     * UPDATE-only, for the seeded rows that already have a row in the settings table.
     *
     * @param string      $key   Name of the setting
     * @param string|null $value The new value
     * @return void
     */
    public function update(string $key, ?string $value): void
    {
        $this->pdo->prepare('UPDATE settings SET setting_value = ? WHERE shop_id = ? AND setting_key = ?')->execute([$value, self::shopFor($key), $key]);
        $this->invalidate();
    }

    /**
     * INSERT ... ON DUPLICATE KEY UPDATE, for settings that may not have a seeded row yet.
     *
     * @param string      $key   Name of the setting
     * @param string|null $value The new value
     * @return void
     */
    public function upsert(string $key, ?string $value): void
    {
        $this->pdo->prepare(
            'INSERT INTO settings (shop_id, setting_key, setting_value) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        )->execute([self::shopFor($key), $key, $value]);
        $this->invalidate();
    }

    /**
     * Checks the admin-configurable on/off switch for one payment method at checkout; unknown method
     * names are treated as disabled (default => false) rather than erroring.
     *
     * @param string $method Payment method, e.g. "paypal"
     * @return bool
     */
    public function isPaymentMethodEnabled(string $method): bool
    {
        $setting = "payment_method_{$method}_enabled";
        if (!isset(PaymentMethods::switches()[$setting])) {
            return false;
        }
        // Some are offered even if the admin never touched the setting, so
        // that a fresh install works out of the box.
        return $this->get($setting, empty(PaymentMethods::ALL[$method]['default']) ? '0' : '1') === '1';
    }

    /**
     * The payment methods this customer may use, in the order of the list. Whether one of them goes
     * together with the chosen shipping method is checked separately (PaymentMethods::fitsDelivery()).
     *
     * @param array<string, mixed>|null $customer Row from the customers table, null for a guest
     * @param string                    $currency Currency code, e.g. "EUR"
     * @return string[]
     */
    public function paymentMethodsFor(?array $customer, string $currency): array
    {
        return array_values(array_filter(array_keys(PaymentMethods::ALL), fn ($method) => PaymentMethods::supports($method, $currency)
            && (!str_starts_with($method, 'cash_') || $currency === strtoupper((string)$this->get('currency', 'EUR'))) // nobody wants to give change in another one
            && ($method === 'invoice' ? $this->customerCanPayOnInvoice($customer) : $this->isPaymentMethodEnabled($method))));
    }

    /**
     * What the customer pays on top for a payment method. Only cash on delivery costs something,
     * because the carrier wants a fee for collecting the money. It is part of the shipping costs.
     *
     * @param string $method Payment method, e.g. "cash_on_delivery"
     * @return float Amount including tax
     */
    public function paymentFee(string $method): float
    {
        return $method === 'cash_on_delivery' ? max(0.0, round((float)$this->get('cash_on_delivery_fee', '0'), 2)) : 0.0;
    }

    /**
     * Whether this customer is allowed to place an order on "pay by invoice" terms - a per-customer
     * flag an admin grants manually (e.g. for trusted B2B accounts), not a global setting.
     *
     * @param array<string, mixed>|null $customer Row from the customers table, null for a guest
     * @return bool
     */
    public function customerCanPayOnInvoice(?array $customer): bool
    {
        return $customer !== null && !empty($customer['can_pay_on_invoice']);
    }

    /**
     * Populates $cache from the database the first time it's needed in this request, then leaves it
     * alone - this is what makes get() cheap to call repeatedly.
     *
     * @return void
     */
    private function loadIfNeeded(): void
    {
        if ($this->cache !== null) {
            return;
        }
        $this->cache = [];
        foreach ($this->pdo->query('SELECT shop_id, setting_key, setting_value FROM settings')->fetchAll() as $row) {
            $this->cache[(int)$row['shop_id']][$row['setting_key']] = $row['setting_value'];
        }
    }

    /**
     * Forgets the in-memory cache so the next get() reloads fresh values from the database - called
     * after every write so this request immediately sees its own changes (see class docblock).
     *
     * @return void
     */
    private function invalidate(): void
    {
        $this->cache = null;
    }

    /**
     * Under which shop a setting is stored: 0 for those that apply to all.
     *
     * @param string $key Name of the setting
     * @return int
     */
    private static function shopFor(string $key): int
    {
        return in_array($key, self::COMMON, true) ? 0 : Shop::id();
    }
}
