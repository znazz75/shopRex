<?php

namespace ShopRex\Services;

use ShopRex\Core\Shop;

/**
 * Coupon codes. A percentage or fixed amount refers to the prices including
 * tax; it is spread over the lines in proportion, and
 * each line's tax is worked out again from what is left. So the discount is
 * exact to the cent also with several tax rates.
 */
final class Coupons
{
    public const TYPES = ['percent', 'fixed', 'shipping'];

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
     * Codes count the same in upper and lower case, and with spaces around them.
     *
     * @param string $code Code of the coupon
     * @return string
     */
    public static function clean(string $code): string
    {
        return mb_strtoupper(trim($code));
    }

    /**
     * The coupon with this code. With $lock nobody else can use it until the
     * transaction ends (FOR UPDATE), or a coupon for one use could be used twice
     * at the same moment.
     *
     * @param string $code Code of the coupon
     * @param bool   $lock Whether nobody else may use it until the transaction ends
     * @return array<string, mixed>|null
     */
    public function find(string $code, bool $lock = false): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM coupons WHERE shop_id = ? AND code = ?' . ($lock ? ' FOR UPDATE' : ''));
        $stmt->execute([Shop::id(), self::clean($code)]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Why this coupon can't be used now (for the customer), or null if it can. $goods = value of the
     * goods including tax.
     *
     * @param array<string, mixed>|null $coupon     Row from the coupons table
     * @param float                     $goods      Value of the goods
     * @param int|null                  $customerId Id of the customer, null for a guest
     * @param string|null               $email      Email address of the customer
     * @return string|null
     */
    public function problem(?array $coupon, float $goods, ?int $customerId, ?string $email): ?string
    {
        $today = date('Y-m-d');
        if (!$coupon || !$coupon['is_active'] || ($coupon['starts_at'] !== null && $coupon['starts_at'] > $today) || ($coupon['ends_at'] !== null && $coupon['ends_at'] < $today)) {
            return __('coupon.invalid');
        }
        if ($coupon['max_uses'] !== null && $this->uses($coupon['code']) >= (int)$coupon['max_uses']) {
            return __('coupon.used_up');
        }
        if ($coupon['once_per_customer'] && ($customerId || $email) && $this->uses($coupon['code'], $customerId, $email) > 0) {
            return __('coupon.already_used');
        }
        if ($coupon['min_order_value'] !== null && round($goods, 2) < convertPrice((float)$coupon['min_order_value'])) {
            return __('coupon.min_order', ['amount' => formatPrice(convertPrice((float)$coupon['min_order_value']))]);
        }
        return null;
    }

    /**
     * Orders with this code that still stand.
     *
     * @param string      $code       Code of the coupon
     * @param int|null    $customerId Id of the customer, null for a guest
     * @param string|null $email      Email address of the customer
     * @return int
     */
    public function uses(string $code, ?int $customerId = null, ?string $email = null): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM orders o LEFT JOIN customers c ON c.id = o.customer_id WHERE o.shop_id = " . Shop::id() . " AND o.coupon_code = ? AND o.status <> 'cancelled' AND o.is_test_order = 0"
            . ($customerId || $email ? ' AND (o.customer_id = ? OR o.guest_email = ? OR c.email = ?)' : ''));
        $stmt->execute($customerId || $email ? [$code, $customerId, $email, $email] : [$code]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Sets discount_amount and the reduced tax_amount of each line.
     *
     * @param array<int, array<string, mixed>> $lines With line_total (including tax), tax_rate and tax_amount
     *                                                before the discount
     * @param string|null                      $type  "percent", "fixed" or "shipping"; null for none
     * @param float                            $value Percentage or amount, depending on $type
     * @return float The whole discount
     */
    public static function apply(array &$lines, ?string $type, float $value): float
    {
        // Calculate in whole cents, because sums of decimal numbers can be off by a tiny bit.
        $gross = array_map(fn ($line) => (int)round($line['line_total'] * 100), $lines);
        $sum = array_sum($gross);
        // The discount for all lines together, never more than they cost
        $off = match ($type) {
            'percent' => (int)round($sum * min(100.0, $value) / 100),
            'fixed' => min($sum, (int)round($value * 100)),
            default => 0,
        };
        $total = 0.0;
        $given = $before = 0;
        foreach ($lines as $i => &$line) {
            // What the lines up to this one get together, less what they have: nothing is lost by rounding.
            $before += $gross[$i];
            $share = $sum > 0 ? (int)round($off * $before / $sum) - $given : 0;
            $given += $share;
            $line['discount_amount'] = 0.0;
            // Less money also means less tax in it.
            if ($share > 0) {
                $line['tax_amount'] = TaxCalculator::contained(($gross[$i] - $share) / 100, $line['tax_rate']);
                $line['discount_amount'] = $share / 100;
                $total += $line['discount_amount'];
            }
        }
        unset($line);
        return round($total, 2);
    }

    /**
     * "10 %", "5,00 €" or "free shipping".
     *
     * @param array<string, mixed> $coupon Row from the coupons table
     * @return string
     */
    public static function describe(array $coupon): string
    {
        return match ($coupon['type']) {
            'percent' => formatPercent((float)$coupon['value']),
            'fixed' => formatPrice((float)$coupon['value']),
            default => __('coupon.free_shipping'),
        };
    }
}
