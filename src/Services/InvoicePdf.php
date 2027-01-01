<?php

namespace ShopRex\Services;

/**
 * Draws one invoice, top to bottom: shop, heading, address, items, totals.
 * Numbering and storing it is up to InvoiceGenerator.
 *
 * Drawn by hand with SimplePdf's text and line primitives rather than a
 * template, since the layout is simple and fixed. $y is the "cursor": the
 * origin of a PDF page is its bottom left corner, so moving down means
 * decreasing it.
 */
final class InvoicePdf
{
    // Every fixed label the PDF layout needs, per supported invoice
    // language - looked up as $this->labels['key'] rather than going through the site-wide __()/i18n system,
    // since this text is baked into a downloadable file rather than
    // rendered live on a page.
    private const LABELS = [
        'en' => [
            'invoice' => 'Invoice', 'date' => 'Date', 'order_number' => 'Order number',
            'billing_address' => 'Billing address', 'item' => 'Item', 'discount' => 'Discount', 'qty' => 'Qty',
            'net_price' => 'Net Price', 'vat' => 'VAT', 'total' => 'Total',
            'subtotal' => 'Subtotal', 'shipping' => 'Shipping', 'grand_total' => 'Total',
            'vat_on' => 'VAT', 'test_notice' => 'TEST ORDER - NO REAL PAYMENT WAS PROCESSED',
            'thank_you' => 'Thank you for your order!',
            'vat_id' => 'VAT ID', 'company_reg' => 'Company registration no.',
        ],
        'de' => [
            'invoice' => 'Rechnung', 'date' => 'Datum', 'order_number' => 'Bestellnummer',
            'billing_address' => 'Rechnungsadresse', 'item' => 'Artikel', 'discount' => 'Rabatt', 'qty' => 'Menge',
            'net_price' => 'Nettopreis', 'vat' => 'MwSt.', 'total' => 'Gesamt',
            'subtotal' => 'Zwischensumme', 'shipping' => 'Versand', 'grand_total' => 'Gesamtsumme',
            'vat_on' => 'MwSt.', 'test_notice' => 'TESTBESTELLUNG - ES WURDE KEINE ECHTE ZAHLUNG VERARBEITET',
            'thank_you' => 'Vielen Dank für Ihre Bestellung!',
            'vat_id' => 'USt-IdNr.', 'company_reg' => 'Handelsregisternummer',
        ],
        // Accented characters here (é, è, à, ç, ...) are all within
        // WinAnsiEncoding/Latin-1, same as German's umlauts - SimplePdf
        // renders them natively, no transliteration needed (see
        // SimplePdf's own docblock for the encoding this class relies on).
        'fr' => [
            'invoice' => 'Facture', 'date' => 'Date', 'order_number' => 'Numéro de commande',
            'billing_address' => 'Adresse de facturation', 'item' => 'Article', 'discount' => 'Remise', 'qty' => 'Qté',
            'net_price' => 'Prix net', 'vat' => 'TVA', 'total' => 'Total',
            'subtotal' => 'Sous-total', 'shipping' => 'Livraison', 'grand_total' => 'Total général',
            'vat_on' => 'TVA', 'test_notice' => "COMMANDE DE TEST - AUCUN PAIEMENT REEL N'A ETE TRAITE",
            // ^ accent-free by choice: this line is the one drawn as a
            // bold, enlarged all-caps warning banner, and dropping accents
            // on capitals in all-caps French text is a long-standing,
            // still-common typographic convention (unlike every other
            // label here, which is normal mixed-case text and keeps its
            // accents, e.g. 'Numéro de commande' below).
            'thank_you' => 'Merci pour votre commande !',
            'vat_id' => 'N° TVA', 'company_reg' => 'N° RCS',
        ],
    ];

    private const MARGIN = 50;
    private const PAGE_BOTTOM = 70;

    private readonly SimplePdf $pdf;
    /** @var array<string, string> */
    private readonly array $labels;
    private readonly float $width;
    private float $y;

    // Left edges of the table's columns, measured from the right margin, so
    // that the table ends there whatever the page width.
    private readonly float $colQty;
    private readonly float $colPrice;
    private readonly float $colTax;
    private readonly float $colTotal;

    public function __construct(private readonly array $order, private readonly array $items, private readonly string $number, private readonly string $language)
    {
        $this->labels = self::LABELS[$language];
        $this->pdf = new SimplePdf();
        $this->width = $this->pdf->pageWidth();
        $this->y = $this->pdf->pageHeight() - self::MARGIN;
        $right = $this->width - self::MARGIN;
        $this->colQty = $right - 260;
        $this->colPrice = $right - 205;
        $this->colTax = $right - 110;
        $this->colTotal = $right - 60;
    }

    /** The order's language, or English if there are no labels for it (any more). */
    public static function languageOf(array $order): string
    {
        return isset(self::LABELS[$order['language'] ?? '']) ? $order['language'] : 'en';
    }

    /** The finished file. */
    public function output(): string
    {
        $this->shop();
        $this->heading();
        $this->address();
        $this->tableHeader();
        $this->totals($this->itemRows());
        return $this->pdf->output();
    }

    private function newPage(): void
    {
        $this->pdf->addPage();
        $this->y = $this->pdf->pageHeight() - self::MARGIN;
    }

    private function shop(): void
    {
        $shopName = getSetting('shop_name', SITE_NAME);
        // Bold type is wider than wrapText() assumes, hence the 0.85
        foreach ($this->pdf->wrapText($shopName, ($this->width - 2 * self::MARGIN) * 0.85, 18) as $i => $line) {
            $this->y -= $i ? 22 : 0;
            $this->pdf->text(self::MARGIN, $this->y, $line, 18, true);
        }
        $this->y -= 10;

        // Company/legal footer (Admin -> Settings -> Company / Legal) -
        // printed right under the shop name whenever at least one of the
        // three fields is actually filled in, matching that settings
        // screen's own hint text ("Printed on invoices when filled in").
        // Skipped entirely (not just left blank) when none are set, so an
        // invoice generated before these were configured doesn't gain
        // empty lines retroactively.
        $companyLegalName = trim((string)getSetting('company_legal_name', ''));
        $vatId = trim((string)getSetting('vat_id', ''));
        $companyRegNumber = trim((string)getSetting('company_registration_number', ''));
        if ($companyLegalName !== '' || $vatId !== '' || $companyRegNumber !== '') {
            $this->y -= 14;
            if ($companyLegalName !== '') {
                $this->pdf->text(self::MARGIN, $this->y, $companyLegalName, 9, false, [0.35, 0.35, 0.35]);
                $this->y -= 12;
            }
            if ($vatId !== '') {
                $this->pdf->text(self::MARGIN, $this->y, $this->labels['vat_id'] . ': ' . $vatId, 9, false, [0.35, 0.35, 0.35]);
                $this->y -= 12;
            }
            if ($companyRegNumber !== '') {
                $this->pdf->text(self::MARGIN, $this->y, $this->labels['company_reg'] . ': ' . $companyRegNumber, 9, false, [0.35, 0.35, 0.35]);
                $this->y -= 12;
            }
        }
    }

    private function heading(): void
    {
        // Stamp a red "TEST ORDER" warning near the top of test-account
        // invoices, so nobody mistakes a demo/trial order's PDF for a real
        // one (see claude_architecture.md's "Test accounts" section).
        if (!empty($this->order['is_test_order'])) {
            $this->pdf->text(self::MARGIN, $this->y - 14, $this->labels['test_notice'], 9, true, [0.7, 0, 0]);
            $this->y -= 28;
        } else {
            $this->y -= 18;
        }

        $this->pdf->text(self::MARGIN, $this->y, $this->labels['invoice'] . ' ' . $this->number, 13, true);
        $this->y -= 16;
        $this->pdf->text(self::MARGIN, $this->y, $this->labels['date'] . ': ' . I18n::formatLocalDate($this->order['created_at'] ?? date('Y-m-d H:i:s'), false, $this->language), 10);
        $this->y -= 13;
        $this->pdf->text(self::MARGIN, $this->y, $this->labels['order_number'] . ': ' . $this->order['order_number'], 10);
        $this->y -= 28;
    }

    private function address(): void
    {
        $this->pdf->text(self::MARGIN, $this->y, $this->labels['billing_address'] . ':', 10, true);
        $this->y -= 14;
        // array_filter() drops any blank line (e.g. a customer with no
        // address_line2) so the address block never shows an empty gap.
        $address = empty($this->order['billing_same_as_shipping']) && !empty($this->order['billing_name']) ? 'billing_' : 'shipping_';
        foreach (array_filter([
            $this->order[$address . 'name'] ?? '',
            $this->order[$address . 'address1'] ?? '',
            $this->order[$address . 'address2'] ?? '',
            trim(($this->order[$address . 'postal_code'] ?? '') . ' ' . ($this->order[$address . 'city'] ?? '')),
            $this->order[$address . 'country'] ?? '',
        ]) as $line) {
            foreach ($this->pdf->wrapText($line, $this->width - 2 * self::MARGIN, 10) as $lineText) {
                $this->pdf->text(self::MARGIN, $this->y, $lineText, 10);
                $this->y -= 13;
            }
        }
        $this->y -= 15;
    }

    /** Needed again on every page the items spill onto. */
    private function tableHeader(): void
    {
        $this->pdf->text(self::MARGIN, $this->y, $this->labels['item'], 10, true);
        $this->pdf->text($this->colQty, $this->y, $this->labels['qty'], 10, true);
        $this->pdf->text($this->colPrice, $this->y, $this->labels['net_price'], 10, true);
        $this->pdf->text($this->colTax, $this->y, $this->labels['vat'], 10, true);
        $this->pdf->text($this->colTotal, $this->y, $this->labels['total'], 10, true);
        $this->y -= 6;
        $this->pdf->line(self::MARGIN, $this->y, $this->width - self::MARGIN, $this->y, 0.75, [0.3, 0.3, 0.3]);
        $this->y -= 14;
    }

    /** @return array<int|string, float> Tax per rate, lowest rate first. */
    private function itemRows(): array
    {
        $taxBreakdown = [];
        foreach ($this->items as $item) {
            // Not enough vertical room left for another row - start a new
            // page and repeat the column headers there before continuing.
            if ($this->y < self::PAGE_BOTTOM + 40) {
                $this->newPage();
                $this->tableHeader();
            }

            // A long product name may need to wrap onto more than one line -
            // wrapText() splits it, and only the *first* wrapped line ($j
            // === 0) also gets the quantity/price/tax/total columns, so
            // those numbers don't repeat once per wrapped line.
            foreach ($this->pdf->wrapText($item['product_name'], $this->colQty - self::MARGIN - 10, 9) as $j => $lineText) {
                $this->pdf->text(self::MARGIN, $this->y, $lineText, 9);
                if ($j === 0) {
                    $this->pdf->text($this->colQty, $this->y, (string)$item['quantity'], 9);
                    $this->pdf->text($this->colPrice, $this->y, formatPrice((float)$item['unit_price']), 9);
                    $this->pdf->text($this->colTax, $this->y, formatTaxRateNumber((float)$item['tax_rate_percent']) . '%', 9);
                    $this->pdf->text($this->colTotal, $this->y, formatPrice((float)$item['total_price']), 9);
                }
                $this->y -= 12;
            }
            // A chosen option combination (e.g. "Size: M, Color: Red") is
            // printed as a smaller, greyed-out line under the product name.
            if (!empty($item['option_summary'])) {
                foreach ($this->pdf->wrapText($item['option_summary'], $this->colQty - self::MARGIN - 18, 8) as $lineText) {
                    $this->pdf->text(self::MARGIN + 8, $this->y, $lineText, 8, false, [0.45, 0.45, 0.45]);
                    $this->y -= 12;
                }
            }

            // Accumulate this line's tax into the running per-rate total,
            // for the "VAT 19%: X / VAT 7%: Y" summary block below.
            // As text: PHP cuts a float used as array key, 5.5 would become 5.
            $rate = (string)(float)$item['tax_rate_percent'];
            if ($rate > 0) {
                $taxBreakdown[$rate] = ($taxBreakdown[$rate] ?? 0) + (float)$item['tax_amount'];
            }
            $this->y -= 4;
        }
        // Sort by rate ascending for a stable, predictable display order.
        ksort($taxBreakdown, SORT_NUMERIC);
        return $taxBreakdown;
    }

    /** @param array<int|string, float> $taxBreakdown */
    private function totals(array $taxBreakdown): void
    {
        $this->y -= 6;
        $this->pdf->line(self::MARGIN, $this->y, $this->width - self::MARGIN, $this->y, 0.75, [0.3, 0.3, 0.3]);
        $this->y -= 18;

        // Make sure the whole totals block (subtotal + every tax line +
        // shipping + grand total) fits before starting it, rather than
        // letting it get split awkwardly across a page break partway through.
        if ($this->y < self::PAGE_BOTTOM + 115) {
            $this->newPage();
        }

        // Starts further left than the table's columns: "Shipping (name)" needs the room.
        $colLabel = $this->colQty;
        $this->pdf->text($colLabel, $this->y, $this->labels['subtotal'] . ':', 10);
        $this->pdf->text($this->colTotal, $this->y, formatPrice((float)$this->order['subtotal']), 10);
        $this->y -= 15;
        if ((float)$this->order['discount_total'] > 0) {
            $this->pdf->text($colLabel, $this->y, $this->labels['discount'] . ' (' . $this->order['coupon_code'] . '):', 10);
            $this->pdf->text($this->colTotal, $this->y, '-' . formatPrice((float)$this->order['discount_total']), 10);
            $this->y -= 15;
        }

        // One line per distinct tax rate present in the order (e.g. an
        // order mixing 19% and 7% VAT items shows both separately).
        foreach ($taxBreakdown as $rate => $amount) {
            $this->pdf->text($colLabel, $this->y, $this->labels['vat_on'] . ' ' . formatTaxRateNumber((float)$rate) . '%:', 10);
            $this->pdf->text($this->colTotal, $this->y, formatPrice($amount), 10);
            $this->y -= 15;
        }

        $shippingLabel = !empty($this->order['shipping_method_name']) ? $this->labels['shipping'] . ' (' . $this->order['shipping_method_name'] . '):' : $this->labels['shipping'] . ':';
        $this->pdf->text($this->colTotal, $this->y, formatPrice((float)$this->order['shipping_cost']), 10);
        foreach ($this->pdf->wrapText($shippingLabel, $this->colTotal - $colLabel - 10, 10) as $lineText) {
            $this->pdf->text($colLabel, $this->y, $lineText, 10);
            $this->y -= 13;
        }
        $this->y -= 7;

        // Bold divider + grand total line, visually separated from the
        // subtotal/tax/shipping rows above it.
        $this->pdf->line($colLabel, $this->y + 14, $this->width - self::MARGIN, $this->y + 14, 0.75, [0.3, 0.3, 0.3]);
        $this->pdf->text($colLabel, $this->y, $this->labels['grand_total'] . ':', 12, true);
        $this->pdf->text($this->colTotal, $this->y, formatPrice((float)$this->order['total']), 12, true);
        $this->y -= 30;

        $this->pdf->text(self::MARGIN, $this->y, $this->labels['thank_you'], 10);
    }
}
