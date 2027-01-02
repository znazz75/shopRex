<?php

namespace ShopRex\Services;

/**
 * VAT rates and gross prices. Depends on DiscountCalculator, because tax is
 * calculated on the discounted price.
 */
final class TaxCalculator
{
    /**
     * Memoizes allRates() for the rest of the request so repeated calls (e.g.
     * once per product row on a listing page) don't each hit the database.
     *
     * @var array<int, array<string, mixed>>|null
     */
    private ?array $ratesCache = null;

    /**
     * Stores what it is given, for the functions below. PHP does that by itself for parameters
     * marked "private" or "public", so there is nothing left to do here.
     *
     * @param \PDO               $pdo       Connection to the database
     * @param SettingsRepository $settings  The shop's settings
     * @param DiscountCalculator $discounts Calculates discounts
     */
    public function __construct(
        private readonly \PDO $pdo,
        private readonly SettingsRepository $settings,
        private readonly DiscountCalculator $discounts,
    ) {
    }

    /**
     * Whether VAT/tax should be applied and shown at all - a shop-wide admin toggle for stores that
     * don't need to charge tax.
     *
     * @return bool
     */
    public function vatEnabled(): bool
    {
        return $this->settings->get('vat_enabled', '1') === '1';
    }

    /**
     * All configured tax rates, highest first.
     *
     * @return array<int, array<string, mixed>>
     */
    public function allRates(): array
    {
        if ($this->ratesCache === null) {
            // ORDER BY rate DESC just controls display order in admin
            // dropdowns/lists - it has no effect on which rate applies to a
            // given product (that's decided by product.tax_rate_id).
            $this->ratesCache = $this->pdo->query('SELECT * FROM tax_rates ORDER BY rate DESC')->fetchAll();
        }
        return $this->ratesCache;
    }

    /**
     * Expects a tax_rate_percent column on $product (see index.php's subquery pattern).
     *
     * @param array<string, mixed> $product Row from the products table
     * @return float
     */
    public function percentFor(array $product): float
    {
        // VAT disabled shop-wide overrides any per-product rate - always 0%.
        if (!$this->vatEnabled()) {
            return 0.0;
        }
        return isset($product['tax_rate_percent']) ? (float)$product['tax_rate_percent'] : 0.0;
    }

    /**
     * The regular price including tax, before any discount.
     *
     * @param array<string, mixed> $product Row from the products table
     * @return float
     */
    public function regularPrice(array $product): float
    {
        return round((float)$product['price'] * (1 + $this->percentFor($product) / 100), 2);
    }

    /**
     * The price including tax after any discount - what the customer pays.
     *
     * @param array<string, mixed> $product Row from the products table
     * @return float
     */
    public function grossPrice(array $product): float
    {
        return $this->discounts->apply($product, $this->regularPrice($product));
    }

    /**
     * The tax contained in an amount that includes it.
     *
     * @param float $gross Amount including tax
     * @param float $rate  Tax rate in percent
     * @return float
     */
    public static function contained(float $gross, float $rate): float
    {
        return round($gross * $rate / (100 + $rate), 2);
    }

    /**
     * Tax contained in an order, per rate. Shipping has no rate of its own:
     * it follows the goods, in proportion to their value (Abschnitt 3.10
     * UStAE). If the goods cost nothing, their highest rate counts.
     *
     * @param array<int, array{gross: float, rate: float|string, tax: float}> $lines With gross (after any
     *     discount), rate and tax
     * @param float $shipping Cost of shipping
     * @return array{total: float, shipping: float, rates: array<int|string, array{gross: float, tax: float}>}
     */
    public static function breakdown(array $lines, float $shipping): array
    {
        $rates = [];
        foreach ($lines as $line) {
            // As text: PHP cuts a float used as array key, 5.5 would become 5.
            $rate = (string)(float)$line['rate'];
            $rates[$rate]['gross'] = ($rates[$rate]['gross'] ?? 0.0) + $line['gross'];
            $rates[$rate]['tax'] = ($rates[$rate]['tax'] ?? 0.0) + $line['tax'];
        }
        ksort($rates, SORT_NUMERIC); // the last one is the highest
        $goods = array_sum(array_column($rates, 'gross'));
        $shippingTax = $before = $given = 0.0;
        $highest = array_key_last($rates);
        foreach ($rates as $rate => &$sum) {
            $before += $sum['gross'];
            $part = $goods > 0 ? round($shipping * $before / $goods, 2) - $given : ((string)$rate === (string)$highest ? $shipping : 0.0);
            $given += $part;
            $tax = self::contained($part, (float)$rate);
            $shippingTax += $tax;
            $sum = ['gross' => round($sum['gross'] + $part, 2), 'tax' => round($sum['tax'] + $tax, 2)];
        }
        unset($sum);
        unset($rates['0']); // nothing to show for tax-free goods
        return ['total' => round(array_sum(array_column($rates, 'tax')), 2), 'shipping' => round($shippingTax, 2), 'rates' => $rates];
    }

    /**
     * breakdown() of a stored order.
     *
     * @param array<string, mixed>             $order Row from the orders table
     * @param array<int, array<string, mixed>> $items Rows from the order_items table
     * @return array{total: float, shipping: float, rates: array<int|string, array{gross: float, tax: float}>}
     */
    public static function ofOrder(array $order, array $items): array
    {
        return self::breakdown(array_map(fn ($item) => [
            'gross' => (float)$item['total_price'] - (float)$item['discount_amount'], 'rate' => $item['tax_rate_percent'], 'tax' => (float)$item['tax_amount'],
        ], $items), (float)$order['shipping_cost']);
    }

    /**
     * Formats a tax rate for display without trailing zeros, e.g. 19.00 -> "19", 7.50 -> "7.5".
     *
     * @param float $rate Tax rate in percent
     * @return string
     */
    public static function formatRateNumber(float $rate): string
    {
        // As few decimals as it needs: 19, but 5,5
        return I18n::formatNumber($rate, $rate == round($rate) ? 0 : ($rate * 10 == round($rate * 10) ? 1 : 2));
    }
}
