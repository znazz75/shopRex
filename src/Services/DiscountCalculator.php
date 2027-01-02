<?php

namespace ShopRex\Services;

/** Promotional prices of products: whether one applies now, and what it makes of the price. */
final class DiscountCalculator
{
    /**
     * If $product currently has an active discount, details for rendering it; otherwise null.
     *
     * @param array<string, mixed> $product Row from the products table
     * @return array{type: string, value: float, label: string, starts_at: string|null, ends_at: string|null}|null
     */
    public function activeFor(array $product): ?array
    {
        $type = $product['discount_type'] ?? 'none';
        // No discount configured at all, or a zero/blank value - nothing to apply.
        if ($type === 'none' || empty($product['discount_value'])) {
            return null;
        }

        // A discount can be scheduled for the future or already expired -
        // both are treated as "not active right now" even though the
        // discount fields are still set on the product.
        $now = new \DateTimeImmutable();
        if (!empty($product['discount_starts_at']) && $now < new \DateTimeImmutable($product['discount_starts_at'])) {
            return null;
        }
        if (!empty($product['discount_ends_at']) && $now > new \DateTimeImmutable($product['discount_ends_at'])) {
            return null;
        }

        $value = (float)$product['discount_value'];

        return [
            'type'      => $type,
            'value'     => $value,
            // Human-readable badge text, e.g. "20% off" or "Save $5.00" -
            // built here so every place that shows a discount badge (product
            // listing, product page, cart) renders it identically.
            'label'     => $type === 'percent'
                ? __('discount.percent_off', ['value' => TaxCalculator::formatRateNumber($value)])
                : __('discount.save_amount', ['amount' => formatPrice(convertPrice($value))]),
            'starts_at' => $product['discount_starts_at'] ?? null,
            'ends_at'   => $product['discount_ends_at'] ?? null,
        ];
    }

    /**
     * The price after any active discount. $price includes tax, as that is
     * the price the customer compares: "save 0.50" takes off exactly 0.50.
     * Never below 0, whatever was entered.
     *
     * @param array<string, mixed> $product Row from the products table
     * @param float                $price   Price including tax
     * @return float
     */
    public function apply(array $product, float $price): float
    {
        $discount = $this->activeFor($product);
        return match ($discount['type'] ?? null) {
            'percent' => round($price * (1 - min($discount['value'], 100) / 100), 2),
            'fixed' => max(0.0, round($price - $discount['value'], 2)),
            default => $price,
        };
    }

    /**
     * Turns a discount's start/end dates into a human sentence like "Valid Jan 1 - Jan 31" for display
     * near the discount badge; returns null if the discount has no date restrictions at all (an
     * "always on" discount).
     *
     * @param array{type: string, value: float, label: string, starts_at: string|null, ends_at: string|null} $discount
     *     The discount, as returned by activeFor()
     * @return string|null
     */
    public function dateRangeLabel(array $discount): ?string
    {
        $starts = $discount['starts_at'] ?? null;
        $ends = $discount['ends_at'] ?? null;
        if (!$starts && !$ends) {
            return null;
        }
        // Three distinct phrasings depending on which bound(s) are set:
        // both start+end, only an end (open-ended discount that's ending),
        // or only a start (already-open discount with no end yet).
        if ($starts && $ends) {
            return __('discount.valid_range', ['start' => \ShopRex\Services\I18n::formatLocalDate($starts), 'end' => \ShopRex\Services\I18n::formatLocalDate($ends)]);
        }
        if ($ends) {
            return __('discount.ends', ['date' => \ShopRex\Services\I18n::formatLocalDate($ends)]);
        }
        return __('discount.starts', ['date' => \ShopRex\Services\I18n::formatLocalDate($starts)]);
    }
}
