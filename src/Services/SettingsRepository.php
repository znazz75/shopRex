<?php

namespace ShopRex\Services;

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
        return $this->cache[$key] ?? $default;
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
        $this->pdo->prepare('UPDATE settings SET setting_value = ? WHERE setting_key = ?')->execute([$value, $key]);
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
            'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        )->execute([$key, $value]);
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
        // Each gateway defaults to '1' (enabled) if the admin never touched
        // the setting, so a fresh install works out of the box.
        return match ($method) {
            'paypal'        => $this->get('payment_method_paypal_enabled', '1') === '1',
            'credit_card'   => $this->get('payment_method_credit_card_enabled', '1') === '1',
            'bank_transfer' => $this->get('payment_method_bank_transfer_enabled', '1') === '1',
            default         => false,
        };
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
        foreach ($this->pdo->query('SELECT setting_key, setting_value FROM settings')->fetchAll() as $row) {
            $this->cache[$row['setting_key']] = $row['setting_value'];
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
}
