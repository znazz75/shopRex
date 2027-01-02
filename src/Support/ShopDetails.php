<?php

namespace ShopRex\Support;

use ShopRex\Services\I18n;

/** Who runs the shop, from Admin -> Settings -> Company / Legal. For invoices and below every email to customers. */
final class ShopDetails
{
    /**
     * Name, address, email and tax numbers of the shop, one per line, as they have to appear in
     * emails and on invoices. Empty settings are left out.
     *
     * @param string $lang Language code, e.g. "de"
     * @return string[] One line each; fields nobody filled in are left out.
     */
    public static function lines(string $lang): array
    {
        $setting = fn (string $key): string => trim((string)getSetting($key, ''));
        $lines = [$setting('company_legal_name'), ...explode("\n", $setting('company_address')), $setting('shop_email')];
        foreach (['tax_number', 'vat_id', 'company_registration_number'] as $key) {
            $lines[] = $setting($key) !== '' ? I18n::withColon(I18n::t("admin.settings.$key", [], $lang), $lang) . ' ' . $setting($key) : '';
        }
        return array_values(array_filter(array_map('trim', $lines)));
    }
}
