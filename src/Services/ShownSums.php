<?php

namespace ShopRex\Services;

/**
 * The sums of a cart or an order the way the buyer sees them. Everything is
 * stored including tax. Groups that see net prices get the amounts without it
 * here, and the tax as a line of its own above the total.
 */
final class ShownSums
{
    /**
     * What a line costs, without tax if $net. Lines are calculated so that no cent gets lost when
     * the tax comes off, see TaxCalculator::lineTotal().
     *
     * @param array<string, mixed> $item A line of the cart, or a row from the order_items table
     * @param bool                 $net  Whether the buyer sees prices without tax
     * @return array{unit: float, total: float}
     */
    public static function line(array $item, bool $net): array
    {
        $rate = $net ? (float)($item['tax_rate'] ?? $item['tax_rate_percent']) : 0.0;
        $shown = fn (float $gross): float => round($gross - TaxCalculator::contained($gross, $rate), 2);
        return ['unit' => $shown((float)$item['unit_price']), 'total' => $shown((float)($item['line_total'] ?? $item['total_price']))];
    }

    /**
     * The sums of a cart.
     *
     * @param array<string, mixed> $cart     From Cart::getItems()
     * @param float                $shipping Cost of shipping
     * @param bool                 $net      Whether the buyer sees prices without tax
     * @return array{net: bool, subtotal: float, discount: float, shipping: float, net_total: float, total: float, taxes: array<int|string, float>}
     */
    public static function ofCart(array $cart, float $shipping, bool $net): array
    {
        $sums = \ShopRex\Models\Cart::totals($cart['items'], $shipping);
        return self::put($cart['items'], $cart['subtotal'], $cart['discount'], $shipping, $sums['shipping_tax'], $sums['total'], $sums['taxes'], $net);
    }

    /**
     * The sums of an order.
     *
     * @param array<string, mixed>             $order Row from the orders table
     * @param array<int, array<string, mixed>> $items Rows from the order_items table
     * @return array{net: bool, subtotal: float, discount: float, shipping: float, net_total: float, total: float, taxes: array<int|string, float>}
     */
    public static function ofOrder(array $order, array $items): array
    {
        $tax = TaxCalculator::ofOrder($order, $items);
        return self::put($items, (float)$order['subtotal'], (float)$order['discount_total'], (float)$order['shipping_cost'], $tax['shipping'], (float)$order['total'], $tax['rates'], !empty($order['shows_net']));
    }

    /**
     * Puts the sums together.
     *
     * @param array<int, array<string, mixed>> $items       The lines
     * @param float $subtotal    Goods, including tax
     * @param float $discount    Discount, including tax
     * @param float $shipping    Shipping, including tax
     * @param float $shippingTax Tax in it
     * @param float $total       Everything, including tax
     * @param array<int|string, array{gross: float, tax: float}> $taxes From TaxCalculator::breakdown()
     * @param bool  $net         Whether the buyer sees prices without tax
     * @return array{net: bool, subtotal: float, discount: float, shipping: float, net_total: float, total: float, taxes: array<int|string, float>}
     */
    private static function put(array $items, float $subtotal, float $discount, float $shipping, float $shippingTax, float $total, array $taxes, bool $net): array
    {
        $taxes = array_map(fn ($sum) => (float)$sum['tax'], $taxes);
        $netTotal = round($total - array_sum($taxes), 2);
        if ($net) {
            $subtotal = array_sum(array_map(fn ($item) => self::line($item, true)['total'], $items));
            // What is missing between goods, shipping and the net total is the discount.
            $discount = $discount > 0 ? round($subtotal + $shipping - $shippingTax - $netTotal, 2) : 0.0;
            $shipping = $netTotal - $subtotal + $discount;
        }
        return ['net' => $net, 'subtotal' => round($subtotal, 2), 'discount' => $discount, 'shipping' => round($shipping, 2), 'net_total' => $netTotal, 'total' => $total, 'taxes' => $taxes];
    }
}
