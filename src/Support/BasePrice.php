<?php

namespace ShopRex\Support;

/** Price per kilogram, litre, metre or square metre, which goods sold by quantity have to show. */
final class BasePrice
{
    /** Unit of the content => [unit shown, how many of them make one] */
    public const UNITS = ['g' => ['kg', 1000], 'kg' => ['kg', 1], 'ml' => ['l', 1000], 'l' => ['l', 1], 'cm' => ['m', 100], 'm' => ['m', 1], 'm2' => ['m²', 1]];

    /**
     * The price per kilogram, litre, metre and so on, and its unit. The law requires it for goods
     * sold by weight, volume or length. Null if the product has no such content.
     *
     * @param array<string, mixed> $product Row from the products table
     * @param float                $price   Price including tax
     * @return array{0: float, 1: string}|null Price and unit; null if the product has no such content.
     */
    public static function of(array $product, float $price): ?array
    {
        $unit = self::UNITS[$product['content_unit'] ?? ''] ?? null;
        $amount = (float)($product['content_amount'] ?? 0);
        return $unit && $amount > 0 ? [round($price / $amount * $unit[1], 2), $unit[0]] : null;
    }
}
