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
     * @param Market             $market    Who is buying, and where
     */
    public function __construct(
        private readonly \PDO $pdo,
        private readonly SettingsRepository $settings,
        private readonly DiscountCalculator $discounts,
        private readonly Market $market,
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
     * The price including tax in the shop's own country and currency, after everything that makes it
     * lower: a running discount, the discount of the buyer's group, and tier prices. They don't add
     * up, the lowest one counts.
     *
     * @param array<string, mixed> $product  Row from the products table
     * @param int                  $quantity Number of pieces, for tier prices
     * @return float
     */
    public function grossPrice(array $product, int $quantity = 1): float
    {
        $regular = $this->regularPrice($product);
        $price = $this->discounts->apply($product, $regular);
        if ($group = $this->market->group()) {
            $price = min($price, round($regular * (1 - min(100.0, (float)$group['discount_percent']) / 100), 2));
        }
        $tier = $this->market->tierPrice((int)($product['id'] ?? 0), $quantity);
        return $tier === null ? $price : min($price, round($tier * (1 + $this->percentFor($product) / 100), 2));
    }

    /**
     * The tax rate that applies to the buyer, which depends on where the goods go.
     *
     * @param array<string, mixed> $product Row from the products table
     * @return float Per cent
     */
    public function buyerPercent(array $product): float
    {
        return $this->market->taxRate((int)($product['tax_rate_id'] ?? 0), $this->percentFor($product));
    }

    /**
     * What the buyer pays, in their currency and with the tax of their country. $homeGross has to
     * be finished, with the extra charges of options: converting parts on their own and adding them
     * up would be off by a cent now and then.
     *
     * @param array<string, mixed> $product   Row from the products table
     * @param float                $homeGross Price from grossPrice(), plus extra charges
     * @return float
     */
    public function buyerPrice(array $product, float $homeGross): float
    {
        return $this->market->price($homeGross, $this->percentFor($product), $this->buyerPercent($product));
    }

    /**
     * The same price as it is shown to the buyer: without tax for groups that see net prices.
     *
     * @param array<string, mixed> $product   Row from the products table
     * @param float                $homeGross Price from grossPrice(), plus extra charges
     * @return float
     */
    public function shownPrice(array $product, float $homeGross): float
    {
        $price = $this->buyerPrice($product, $homeGross);
        return $this->market->showsNet() ? round($price - self::contained($price, $this->buyerPercent($product)), 2) : $price;
    }

    /**
     * What several pieces cost. Where the buyer sees prices without tax, these are multiplied and
     * the tax is added at the end: 100 pieces for 8.40 have to be 840.00 then, not 840.34.
     *
     * @param float $unitPrice For one piece, including tax
     * @param int   $quantity  Number of pieces
     * @param float $rate      Tax rate in percent
     * @param bool  $net       Whether the buyer sees prices without tax
     * @return float Including tax
     */
    public static function lineTotal(float $unitPrice, int $quantity, float $rate, bool $net): float
    {
        return $net ? round(round($unitPrice - self::contained($unitPrice, $rate), 2) * $quantity * (1 + $rate / 100), 2) : round($unitPrice * $quantity, 2);
    }

    /**
     * From which quantity a product gets cheaper for this buyer, for the product page.
     *
     * @param array<string, mixed> $product Row from the products table
     * @return array<int, float> Quantity => price as the buyer sees it
     */
    public function tiers(array $product): array
    {
        $tiers = [];
        $last = $this->grossPrice($product);
        foreach (array_unique(array_column($this->market->tierPrices((int)$product['id']), 'min_quantity')) as $quantity) {
            $price = $this->grossPrice($product, $quantity);
            if ($quantity > 1 && $price < $last) {
                $tiers[$quantity] = $this->shownPrice($product, $last = $price);
            }
        }
        return $tiers;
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
