<?php

namespace ShopRex\Services;

/**
 * Admin -> Finance -> Annual Report: a printable/downloadable PDF listing
 * every paid, non-test order in one calendar year, drawn with
 * Services\SimplePdf.
 *
 * Unlike InvoiceGenerator, this is never saved to disk/a DB row - it's a
 * point-in-time report regenerated fresh on every request
 * (Controllers\Admin\FinanceAdminController::annualReport()), so it
 * doesn't need that class's idempotency/reuse machinery. It's also always
 * generated live inside an authenticated admin request, so - unlike
 * InvoiceGenerator/Mailer, which must lock their text to the ORDER's own
 * language regardless of who's viewing them later - using the site-wide
 * __() helper here is fine: it renders in whichever language the admin
 * generating the report is currently browsing in, which is exactly the
 * right one for an admin-only report.
 */
final class AnnualReportGenerator
{
    /**
     * @param array $orders Every paid, non-test order in $year - each row
     *        needs order_number, created_at, customer_email, subtotal,
     *        shipping_cost, tax_total, total (see FinanceAdminController::annualReport()'s query).
     */
    public function generate(int $year, array $orders): string
    {
        $pdf = new SimplePdf();
        $margin = 40;
        $width = $pdf->pageWidth();
        $pageBottom = 70;
        $y = $pdf->pageHeight() - $margin;

        $shopName = getSetting('shop_name', SITE_NAME);
        foreach ($pdf->wrapText($shopName, $width - 2 * $margin, 16, true) as $line) {
            $pdf->text($margin, $y, $line, 16, true);
            $y -= 22;
        }
        $pdf->text($margin, $y, __('admin.finance.annual_report.title', ['year' => $year]), 13, true);
        $y -= 16;
        $pdf->text($margin, $y, __('admin.finance.annual_report.generated_at', ['date' => formatLocalDate(date('Y-m-d H:i:s'), true)]), 9, false, [0.4, 0.4, 0.4]);
        $y -= 24;

        // Column x-positions measured backwards from the right margin,
        // same approach InvoiceGenerator's item table uses, so the table's
        // right edge always lines up regardless of page width.
        $colNumber = $margin;
        $colDate = $margin + 105;
        $colCustomer = $margin + 170;
        // The columns of numbers by their right edge
        $colSubtotal = $width - $margin - 200;
        $colShipping = $width - $margin - 140;
        $colTotal = $width - $margin - 65;
        $colTax = $width - $margin;

        $drawHeader = function () use ($pdf, &$y, $margin, $width, $colNumber, $colDate, $colCustomer, $colSubtotal, $colShipping, $colTax, $colTotal) {
            $pdf->text($colNumber, $y, __('admin.dashboard.order_number'), 9, true);
            $pdf->text($colDate, $y, __('common.date'), 9, true);
            $pdf->text($colCustomer, $y, __('admin.dashboard.customer'), 9, true);
            $pdf->textRight($colSubtotal, $y, __('admin.finance.annual_report.goods'), 9, true);
            $pdf->textRight($colShipping, $y, __('common.shipping'), 9, true);
            $pdf->textRight($colTax, $y, __('admin.finance.annual_report.tax'), 9, true);
            $pdf->textRight($colTotal, $y, __('common.total'), 9, true);
            $y -= 6;
            $pdf->line($margin, $y, $width - $margin, $y, 0.75, [0.3, 0.3, 0.3]);
            $y -= 14;
        };
        $drawHeader();

        $subtotalSum = 0.0;
        $shippingSum = 0.0;
        $taxSum = 0.0;
        $totalSum = 0.0;

        foreach ($orders as $order) {
            if ($y < $pageBottom + 30) {
                $pdf->addPage();
                $y = $pdf->pageHeight() - $margin;
                $drawHeader();
            }

            $pdf->text($colNumber, $y, $order['order_number'], 9);
            $pdf->text($colDate, $y, formatLocalDate($order['created_at']), 9);
            // Customer email is often too wide for its column - wrapText()'s
            // first line only, same "truncate rather than overlap the next
            // column" tradeoff a fixed-width table needs somewhere.
            $customerLines = $pdf->wrapText($order['customer_email'], $colSubtotal - $colCustomer - 65, 9);
            $pdf->text($colCustomer, $y, $customerLines[0] ?? '', 9);
            $pdf->textRight($colSubtotal, $y, formatPrice((float)$order['subtotal']), 9);
            $pdf->textRight($colShipping, $y, formatPrice((float)$order['shipping_cost']), 9);
            $pdf->textRight($colTax, $y, formatPrice((float)$order['tax_total']), 9);
            $pdf->textRight($colTotal, $y, formatPrice((float)$order['total']), 9);
            $y -= 14;

            $subtotalSum += (float)$order['subtotal'];
            $shippingSum += (float)$order['shipping_cost'];
            $taxSum += (float)$order['tax_total'];
            $totalSum += (float)$order['total'];
        }

        if ($y < $pageBottom + 40) {
            $pdf->addPage();
            $y = $pdf->pageHeight() - $margin;
        }
        $y -= 6;
        $pdf->line($margin, $y, $width - $margin, $y, 0.75, [0.3, 0.3, 0.3]);
        $y -= 16;
        $pdf->text($colNumber, $y, __('admin.finance.annual_report.order_count', ['count' => count($orders)]), 10, true);
        $pdf->textRight($colSubtotal, $y, formatPrice($subtotalSum), 10, true);
        $pdf->textRight($colShipping, $y, formatPrice($shippingSum), 10, true);
        $pdf->textRight($colTax, $y, formatPrice($taxSum), 10, true);
        $pdf->textRight($colTotal, $y, formatPrice($totalSum), 10, true);

        return $pdf->output();
    }
}
