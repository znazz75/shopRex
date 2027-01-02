<?php

namespace ShopRex\Services;

use ShopRex\Core\Auth\AdminShops;

/**
 * Customers who buy for a company. They enter its name and VAT ID, somebody
 * from the shop approves them, and only then do special prices apply.
 */
final class Companies
{
    /** none: a private customer. pending: waits for the shop to have a look. */
    public const STATUSES = ['none', 'pending', 'approved', 'rejected'];

    /**
     * Stores what it is given, for the functions below. PHP does that by itself for parameters
     * marked "private" or "public", so there is nothing left to do here.
     *
     * @param \PDO               $pdo      Connection to the database
     * @param SettingsRepository $settings The shop's settings
     */
    public function __construct(private readonly \PDO $pdo, private readonly SettingsRepository $settings)
    {
    }

    /**
     * Whether customers can register for a company.
     *
     * @return bool
     */
    public function isEnabled(): bool
    {
        return $this->settings->get('b2b_companies_enabled', '0') === '1';
    }

    /**
     * Reads the details of a company from a form and checks them.
     *
     * @param array<string, mixed> $post The submitted form
     * @return array{0: array{company: string, vat_id: string, buyer_reference: string}, 1: array<string, string>} Values and messages by field
     */
    public static function read(array $post): array
    {
        $text = fn (string $field): string => is_scalar($post[$field] ?? null) ? trim((string)$post[$field]) : '';
        $values = [
            'company' => $text('company'),
            // People write VAT IDs with spaces, dots and dashes: "DE 123.456.789"
            'vat_id' => strtoupper((string)preg_replace('/[^a-z0-9+*]/i', '', $text('vat_id'))),
            'buyer_reference' => $text('buyer_reference'),
        ];
        $errors = [];
        if ($values['company'] === '') {
            $errors['company'] = __('company.name_required');
        }
        if ($values['vat_id'] !== '' && !preg_match('/^[A-Z]{2}[A-Z0-9+*]{2,18}$/', $values['vat_id'])) {
            $errors['vat_id'] = __('company.vat_id_invalid');
        }
        if (mb_strlen($values['company']) > 150 || mb_strlen($values['buyer_reference']) > 50) {
            $errors[] = __('validation.input_too_long');
        }
        return [$values, $errors];
    }

    /**
     * Saves what a customer entered. With another name or VAT ID the shop has to have a look again,
     * and until then the usual prices apply.
     *
     * @param array<string, mixed> $customer Row from the customers table
     * @param array{company: string, vat_id: string, buyer_reference: string} $values From read()
     * @return bool Whether the shop has to approve it
     */
    public function apply(array $customer, array $values): bool
    {
        $isSame = $customer['company_status'] === 'approved' && $values['company'] === (string)$customer['company'] && $values['vat_id'] === (string)$customer['vat_id'];
        $this->pdo->prepare('UPDATE customers SET company = ?, vat_id = ?, buyer_reference = ? WHERE id = ?')
            ->execute([$values['company'], $values['vat_id'] ?: null, $values['buyer_reference'] ?: null, $customer['id']]);
        if ($isSame) {
            return false;
        }
        $this->pdo->prepare("UPDATE customers SET company_status = 'pending', vat_id_checked_at = NULL WHERE id = ?")->execute([$customer['id']]);
        try {
            Mailer::notifyShop('company_request_notify_shop', [
                'customer_name' => e($customer['first_name'] . ' ' . $customer['last_name']), 'company' => e($values['company']), 'vat_id' => e($values['vat_id'] ?: '-'),
                'admin_url' => e(adminUrl() . '/admin/customers/' . $customer['id']),
            ], $customer['email']);
        } catch (\Throwable $e) {
            \ShopRex\Support\ErrorLog::write('company request not reported', $e);
        }
        return true;
    }

    /**
     * Saves what staff decided about a company, and tells the customer when they approve or reject it.
     *
     * @param array<string, mixed> $customer Row from the customers table
     * @param string               $status   One of STATUSES
     * @param bool                 $isVatIdChecked Whether somebody made sure that the VAT ID is right
     * @param int|null             $groupId  Customer group, null for none
     * @param array{company: string, vat_id: string, buyer_reference: string} $values From read()
     * @return void
     */
    public function decide(array $customer, string $status, bool $isVatIdChecked, ?int $groupId, array $values): void
    {
        $this->pdo->prepare(
            'UPDATE customers SET company_status = ?, company = ?, vat_id = ?, buyer_reference = ?, customer_group_id = ?,
                    vat_id_checked_at = IF(?, IF(vat_id <=> ?, COALESCE(vat_id_checked_at, NOW()), NOW()), NULL) WHERE id = ?'
        )->execute([$status, $values['company'] ?: null, $values['vat_id'] ?: null, $values['buyer_reference'] ?: null, $groupId, $isVatIdChecked && $values['vat_id'] !== '' ? 1 : 0, $values['vat_id'] ?: null, $customer['id']]);
        if ($status !== $customer['company_status'] && in_array($status, ['approved', 'rejected'], true)) {
            Mailer::sendToCustomer("company_$status", $customer, ['company' => e($values['company']), 'login_url' => e(siteUrl() . '/login')]);
        }
    }

    /**
     * How many companies wait for the shop.
     *
     * @return int
     */
    public function pending(): int
    {
        return $this->isEnabled() ? (int)$this->pdo->query("SELECT COUNT(*) FROM customers WHERE company_status = 'pending' AND " . \ShopRex\Core\Auth\AdminShops::sql())->fetchColumn() : 0;
    }

    /**
     * What an order keeps about the company, so that it stays the same when the customer's details
     * change later.
     *
     * @param array<string, mixed>|null $customer Row from the customers table, null for a guest
     * @return array{0: string|null, 1: string|null, 2: string|null} Name, VAT ID and reference for invoices
     */
    public static function forOrder(?array $customer): array
    {
        if (!$customer || getSetting('b2b_companies_enabled', '0') !== '1' || in_array($customer['company_status'] ?? 'none', ['none', 'rejected'], true)) {
            return [null, null, null];
        }
        return [$customer['company'] ?: null, $customer['vat_id'] ?: null, $customer['buyer_reference'] ?: null];
    }
}
