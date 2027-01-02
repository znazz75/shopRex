<?php

namespace ShopRex\Services;

use ShopRex\Models\Order;

/** Delivery notes (one page or more per order, in its language, without prices) and a packing list for several orders, as PDF. */
final class ShippingPapers
{
    private const MARGIN = 50;
    private const BOTTOM = 60;
    private const GREY = [0.35, 0.35, 0.35];

    /** @var SimplePdf */
    private SimplePdf $pdf;
    /** @var float */
    private float $y;

    /**
     * One delivery note per order, all in one PDF to print. Each is in the language of its
     * customer.
     *
     * @param Order[] $orders The orders to print
     * @return string
     */
    public function deliveryNotes(array $orders): string
    {
        $this->pdf = new SimplePdf();
        foreach (array_values($orders) as $i => $order) {
            $i && $this->pdf->addPage();
            I18n::withLanguage($order->language, fn () => $this->deliveryNote($order));
        }
        return $this->pdf->output();
    }

    /**
     * One order: the address and what belongs into the parcel, without prices.
     *
     * @param Order $order The order
     * @return void
     */
    private function deliveryNote(Order $order): void
    {
        // From top to bottom: shop and order number, date, address, way of shipping, the articles,
        // and the customer's note. $this->y is the height on the page and gets smaller from line to
        // line.
        $this->top((string)getSetting('shop_name', SITE_NAME), __('papers.delivery_note') . ' ' . $order->orderNumber);
        $this->lines([withColon(__('papers.order_date')) . ' ' . I18n::formatLocalDate((string)$order->createdAt)], 10);
        $this->y -= 10;
        $this->lines([withColon(__('checkout.shipping_address'))], 10, true);
        $this->lines(array_filter([$order->shippingName, $order->shippingAddress1, $order->shippingAddress2, trim($order->shippingPostalCode . ' ' . $order->shippingCity), $order->shippingCountry]), 10);
        if ($order->shippingMethodName) {
            $this->y -= 6;
            $this->lines([withColon(__('checkout.shipping_method')) . ' ' . $order->shippingMethodName], 10);
        }
        $this->y -= 12;
        $this->table(array_map(fn ($item) => [(int)$item['quantity'], (string)$item['sku'], $item['product_name'], (string)$item['option_summary']], self::toSend($order)));
        if ($order->customerNotes) {
            $this->y -= 10;
            $this->lines([withColon(__('admin.order_view.customer_notes')) . ' ' . $order->customerNotes], 9);
        }
    }

    /**
     * Everything to fetch from the shelves for these orders, each article once.
     *
     * @param Order[] $orders The orders to print
     * @return string
     */
    public function packingList(array $orders): string
    {
        $this->pdf = new SimplePdf();
        $this->top((string)getSetting('shop_name', SITE_NAME), __('papers.packing_list') . ' ' . I18n::formatLocalDate(date('Y-m-d H:i:s'), true));
        // Add up the same articles of all orders. The key puts together what makes them the same:
        // SKU, name and options.
        $sum = [];
        foreach ($orders as $order) {
            foreach (self::toSend($order) as $item) {
                $key = $item['sku'] . '|' . $item['product_name'] . '|' . $item['option_summary'];
                $sum[$key] ??= [0, (string)$item['sku'], $item['product_name'], (string)$item['option_summary']];
                $sum[$key][0] += (int)$item['quantity'];
            }
        }
        // Sort by SKU as a person would: "A2" comes before "A10".
        usort($sum, fn ($a, $b) => strnatcasecmp($a[1] . $a[2] . $a[3], $b[1] . $b[2] . $b[3]));
        $this->table($sum);
        $this->y -= 12;
        $this->lines([withColon(count($orders) === 1 ? __('papers.for_one_order') : __('papers.for_orders', ['n' => count($orders)])) . ' ' . implode(', ', array_map(fn ($o) => $o->orderNumber, $orders))], 9);
        return $this->pdf->output();
    }

    /**
     * Downloads don't belong in a parcel.
     *
     * @param Order $order The order
     * @return array<int, array<string, mixed>>
     */
    private static function toSend(Order $order): array
    {
        return array_values(array_filter($order->items(), fn ($item) => !$item['is_digital']));
    }

    /**
     * Shop name and title at the top of a page.
     *
     * @param string $shop  Name of the shop
     * @param string $title The heading
     * @return void
     */
    private function top(string $shop, string $title): void
    {
        $this->y = $this->pdf->pageHeight() - self::MARGIN;
        $this->lines([$shop], 16, true);
        $this->y -= 8;
        $this->lines([$title], 13, true);
    }

    /**
     * Writes lines of text below each other and moves $y down.
     *
     * @param string[] $texts The texts
     * @param float    $size  Font size in points
     * @param bool     $bold  Whether to write in bold
     * @return void
     */
    private function lines(array $texts, float $size, bool $bold = false): void
    {
        foreach ($texts as $text) {
            foreach ($this->pdf->wrapText((string)$text, $this->pdf->pageWidth() - 2 * self::MARGIN, $size, $bold) as $line) {
                $this->room();
                $this->pdf->text(self::MARGIN, $this->y, $line, $size, $bold);
                $this->y -= $size * 1.35;
            }
        }
    }

    /**
     * Draws the table of articles: how many, SKU, name with options, and a box to tick. Continues
     * on a new page if necessary.
     *
     * @param array<int, array{0: int, 1: string, 2: string, 3: string}> $rows Quantity, article number, name, options
     * @return void
     */
    private function table(array $rows): void
    {
        // Left edge of each column
        $x = [self::MARGIN, self::MARGIN + 45, self::MARGIN + 165];
        $right = $this->pdf->pageWidth() - self::MARGIN;
        // The column names. A function, because they are repeated on every page.
        $head = function () use ($x, $right) {
            foreach ([__('papers.quantity'), __('papers.sku'), __('papers.article')] as $i => $label) {
                $this->pdf->text($x[$i], $this->y, $label, 10, true);
            }
            $this->pdf->line($x[0], $this->y - 6, $right, $this->y - 6, 0.75, self::GREY);
            $this->y -= 20;
        };
        $head();
        foreach ($rows as [$quantity, $sku, $name, $options]) {
            // Long texts get several lines. The longest column decides how much room a row needs.
            $name = $this->pdf->wrapText($name, $right - $x[2] - 30, 10);
            $sku = $this->pdf->wrapText($sku, $x[2] - $x[1] - 10, 9);
            $options = $options !== '' ? $this->pdf->wrapText($options, $right - $x[2] - 30, 9) : [];
            if ($this->y - 13 * max(count($sku), count($name) + count($options)) < self::BOTTOM) {
                $this->pdf->addPage();
                $this->y = $this->pdf->pageHeight() - self::MARGIN;
                $head();
            }
            $this->pdf->text($x[0], $this->y, $quantity . ' x', 10, true);
            foreach ($sku as $i => $line) {
                $this->pdf->text($x[1], $this->y - 13 * $i, $line, 9);
            }
            foreach ([...$name, ...$options] as $i => $line) {
                $this->pdf->text($x[2], $this->y - 13 * $i, $line, $i < count($name) ? 10 : 9, false, $i < count($name) ? [0, 0, 0] : self::GREY);
            }
            // A box to tick when the article is in the parcel
            foreach ([[0, 0, 10, 0], [10, 0, 10, 10], [10, 10, 0, 10], [0, 10, 0, 0]] as [$x1, $y1, $x2, $y2]) {
                $this->pdf->line($right - 12 + $x1, $this->y - 1 + $y1, $right - 12 + $x2, $this->y - 1 + $y2, 0.75, self::GREY);
            }
            $this->y -= 13 * max(count($sku), count($name) + count($options)) + 6;
        }
    }

    /**
     * Starts a new page if this one is full.
     *
     * @return void
     */
    private function room(): void
    {
        if ($this->y < self::BOTTOM) {
            $this->pdf->addPage();
            $this->y = $this->pdf->pageHeight() - self::MARGIN;
        }
    }
}
