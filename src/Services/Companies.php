<?php

namespace ShopRex\Services;

/**
 * Customers who buy for a company. They enter its name and VAT ID, somebody
 * from the shop approves them, and only then do special prices apply.
 */
final class Companies
{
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
