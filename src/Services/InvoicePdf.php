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
    public const LABELS = [
        'en' => [
            'invoice' => 'Invoice', 'date' => 'Date', 'order_number' => 'Order number',
            'billing_address' => 'Billing address', 'item' => 'Item', 'discount' => 'Discount', 'qty' => 'Qty',
            'unit_price' => 'Unit price', 'vat' => 'VAT', 'total' => 'Total',
            'subtotal' => 'Subtotal', 'shipping' => 'Shipping', 'grand_total' => 'Total',
            'contained_vat' => 'Includes VAT {rate}%: {tax} (net {net})', 'delivery' => 'Unless stated otherwise, the month of delivery is the month of this invoice.', 'test_notice' => 'TEST ORDER - NO REAL PAYMENT WAS PROCESSED',
            'net_total' => 'Total without VAT', 'plus_vat' => 'plus VAT {rate}%', 'vat_id' => 'Your VAT ID', 'reference' => 'Your reference',
            'tax_eu_goods' => 'Tax-free supply within the European Union.', 'tax_eu_digital' => 'The recipient is liable for the VAT (reverse charge).',
            'tax_export' => 'Tax-free export.', 'tax_exempt' => 'Tax-exempt under the scheme for small businesses.', 'tax_in' => 'VAT in {currency}', 'thank_you' => 'Thank you for your order!',
        ],
        'de' => [
            'invoice' => 'Rechnung', 'date' => 'Datum', 'order_number' => 'Bestellnummer',
            'billing_address' => 'Rechnungsadresse', 'item' => 'Artikel', 'discount' => 'Rabatt', 'qty' => 'Menge',
            'unit_price' => 'Einzelpreis', 'vat' => 'MwSt.', 'total' => 'Gesamt',
            'subtotal' => 'Zwischensumme', 'shipping' => 'Versand', 'grand_total' => 'Gesamtsumme',
            'contained_vat' => 'Enthaltene MwSt. {rate} %: {tax} (netto {net})', 'delivery' => 'Liefermonat ist, soweit nicht anders angegeben, der Monat dieser Rechnung.', 'test_notice' => 'TESTBESTELLUNG - ES WURDE KEINE ECHTE ZAHLUNG VERARBEITET',
            'net_total' => 'Summe netto', 'plus_vat' => 'zzgl. MwSt. {rate} %', 'vat_id' => 'Ihre USt-IdNr.', 'reference' => 'Ihre Referenz',
            'tax_eu_goods' => 'Steuerfreie innergemeinschaftliche Lieferung.', 'tax_eu_digital' => 'Steuerschuldnerschaft des Leistungsempfängers.',
            'tax_export' => 'Steuerfreie Ausfuhrlieferung.', 'tax_exempt' => 'Steuerbefreit nach der Kleinunternehmerregelung.', 'tax_in' => 'MwSt. in {currency}', 'thank_you' => 'Vielen Dank für Ihre Bestellung!',
        ],
        // Accented characters here (é, è, à, ç, ...) are all within
        'fr' => [
            'invoice' => 'Facture', 'date' => 'Date', 'order_number' => 'Numéro de commande',
            'billing_address' => 'Adresse de facturation', 'item' => 'Article', 'discount' => 'Remise', 'qty' => 'Qté',
            'unit_price' => 'Prix unitaire', 'vat' => 'TVA', 'total' => 'Total',
            'subtotal' => 'Sous-total', 'shipping' => 'Livraison', 'grand_total' => 'Total général',
            'contained_vat' => 'Dont TVA {rate} % : {tax} (net {net})', 'delivery' => 'Sauf indication contraire, le mois de livraison est celui de la présente facture.', 'test_notice' => "COMMANDE DE TEST - AUCUN PAIEMENT REEL N'A ETE TRAITE",
            // ^ accent-free by choice: this line is the one drawn as a
            // bold, enlarged all-caps warning banner, and dropping accents
            // on capitals in all-caps French text is a long-standing,
            // still-common typographic convention (unlike every other
            // label here, which is normal mixed-case text and keeps its
            // accents, e.g. 'Numéro de commande' below).
            'net_total' => 'Total hors TVA', 'plus_vat' => 'TVA {rate} %', 'vat_id' => 'Votre n° de TVA', 'reference' => 'Votre référence',
            'tax_eu_goods' => 'Exonération de TVA, livraison intracommunautaire.', 'tax_eu_digital' => 'Autoliquidation : TVA due par le preneur.',
            'tax_export' => 'Exonération de TVA, exportation.', 'tax_exempt' => 'Exonération de TVA, franchise en base des petites entreprises.', 'tax_in' => 'TVA en {currency}', 'thank_you' => 'Merci pour votre commande !',
        ],
        'es' => [
            'invoice' => 'Factura',
            'date' => 'Fecha',
            'order_number' => 'Número de pedido',
            'billing_address' => 'Dirección de facturación',
            'item' => 'Artículo',
            'discount' => 'Descuento',
            'qty' => 'Cant.',
            'unit_price' => 'Precio unitario',
            'vat' => 'IVA',
            'total' => 'Total',
            'subtotal' => 'Subtotal',
            'shipping' => 'Envío',
            'grand_total' => 'Importe total',
            'contained_vat' => 'IVA incluido {rate} %: {tax} (neto {net})',
            'delivery' => 'Salvo indicación contraria, el mes de entrega es el mes de esta factura.',
            'test_notice' => 'PEDIDO DE PRUEBA - NO SE HA PROCESADO NINGÚN PAGO REAL',
            'net_total' => 'Total sin IVA',
            'plus_vat' => 'más IVA {rate} %',
            'vat_id' => 'Su NIF-IVA',
            'reference' => 'Su referencia',
            'tax_eu_goods' => 'Entrega intracomunitaria exenta de IVA.',
            'tax_eu_digital' => 'Inversión del sujeto pasivo: el destinatario debe el IVA.',
            'tax_export' => 'Exportación exenta de IVA.',
            'tax_exempt' => 'Exento de IVA por el régimen de pequeñas empresas.',
            'tax_in' => 'IVA en {currency}',
            'thank_you' => '¡Gracias por su pedido!',
        ],
        'nl' => [
            'invoice' => 'Factuur',
            'date' => 'Datum',
            'order_number' => 'Bestelnummer',
            'billing_address' => 'Factuuradres',
            'item' => 'Artikel',
            'discount' => 'Korting',
            'qty' => 'Aantal',
            'unit_price' => 'Stuksprijs',
            'vat' => 'Btw',
            'total' => 'Totaal',
            'subtotal' => 'Subtotaal',
            'shipping' => 'Verzending',
            'grand_total' => 'Totaalbedrag',
            'contained_vat' => 'Inclusief {rate}% btw: {tax} (netto {net})',
            'delivery' => 'Tenzij anders vermeld, is de maand van levering de maand van deze factuur.',
            'test_notice' => 'TESTBESTELLING - ER IS GEEN ECHTE BETALING VERWERKT',
            'net_total' => 'Totaal exclusief btw',
            'plus_vat' => 'plus {rate}% btw',
            'vat_id' => 'Uw btw-nummer',
            'reference' => 'Uw referentie',
            'tax_eu_goods' => 'Vrijgestelde intracommunautaire levering.',
            'tax_eu_digital' => 'Btw verlegd naar de afnemer.',
            'tax_export' => 'Belastingvrije uitvoer.',
            'tax_exempt' => 'Vrijgesteld van btw volgens de kleineondernemersregeling.',
            'tax_in' => 'Btw in {currency}',
            'thank_you' => 'Bedankt voor uw bestelling!',
        ],
        'pl' => [
            'invoice' => 'Faktura',
            'date' => 'Data',
            'order_number' => 'Numer zamówienia',
            'billing_address' => 'Adres do faktury',
            'item' => 'Artykuł',
            'discount' => 'Rabat',
            'qty' => 'Ilość',
            'unit_price' => 'Cena jedn.',
            'vat' => 'VAT',
            'total' => 'Razem',
            'subtotal' => 'Suma częściowa',
            'shipping' => 'Wysyłka',
            'grand_total' => 'Do zapłaty',
            'contained_vat' => 'Zawiera VAT {rate}%: {tax} (netto {net})',
            'delivery' => 'O ile nie podano inaczej, miesiącem dostawy jest miesiąc wystawienia tej faktury.',
            'test_notice' => 'ZAMÓWIENIE TESTOWE - NIE PRZETWORZONO PRAWDZIWEJ PŁATNOŚCI',
            'net_total' => 'Razem bez VAT',
            'plus_vat' => 'plus VAT {rate}%',
            'vat_id' => 'Twój numer VAT UE',
            'reference' => 'Twoje oznaczenie',
            'tax_eu_goods' => 'Wewnątrzwspólnotowa dostawa towarów zwolniona z VAT.',
            'tax_eu_digital' => 'Odwrotne obciążenie: VAT rozlicza nabywca.',
            'tax_export' => 'Eksport bez VAT.',
            'tax_exempt' => 'Zwolnienie z VAT dla małych przedsiębiorstw.',
            'tax_in' => 'VAT w {currency}',
            'thank_you' => 'Dziękujemy za zamówienie!',
        ],
    ];

    private const MARGIN = 50;
    private const PAGE_BOTTOM = 70;

    /** @var SimplePdf */
    private readonly SimplePdf $pdf;
    /** @var array<string, string> */
    private readonly array $labels;
    /** @var float */
    private readonly float $width;
    /** @var float */
    private float $y;
    /** @var array<string, mixed> The sums as the buyer sees them, from ShownSums */
    private readonly array $sums;

    // Right edges of the table's columns, measured from the right margin, so
    // that the table ends there whatever the page width.
    /** @var float */
    private readonly float $colQty;
    /** @var float */
    private readonly float $colPrice;
    /** @var float */
    private readonly float $colTax;
    /** @var float */
    private readonly float $colTotal;

    /**
     * Starts an empty PDF and works out where the columns of the table go, measured from the right
     * edge of the page.
     *
     * @param array<string, mixed>             $order    Row from the orders table
     * @param array<int, array<string, mixed>> $items    Rows from the order_items table
     * @param string                           $number   Number of the invoice
     * @param string                           $language Language code, e.g. "de"
     */
    public function __construct(private readonly array $order, private readonly array $items, private readonly string $number, private readonly string $language)
    {
        $this->labels = self::LABELS[$language];
        $this->sums = ShownSums::ofOrder($order, $items);
        $this->pdf = new SimplePdf();
        $this->width = $this->pdf->pageWidth();
        $this->y = $this->pdf->pageHeight() - self::MARGIN;
        $right = $this->width - self::MARGIN;
        $this->colQty = $right - 215;
        $this->colPrice = $right - 125;
        $this->colTax = $right - 80;
        $this->colTotal = $right;
    }

    /**
     * The order's language, or English if there are no labels for it (any more).
     *
     * @param array<string, mixed> $order Row from the orders table
     * @return string
     */
    public static function languageOf(array $order): string
    {
        return isset(self::LABELS[$order['language'] ?? '']) ? $order['language'] : 'en';
    }

    /**
     * The finished file.
     *
     * @param string|null $xml Data of an e-invoice to put into it, see EInvoice
     * @return string
     */
    public function output(?string $xml = null): string
    {
        $this->shop();
        $this->heading();
        $this->address();
        $this->tableHeader();
        $this->itemRows();
        $this->totals();
        return $this->pdf->output($xml, $this->labels['invoice'] . ' ' . $this->number);
    }

    /**
     * Starts a new page. PDF counts from the bottom: $y starts at the top edge and gets smaller.
     *
     * @return void
     */
    private function newPage(): void
    {
        $this->pdf->addPage();
        $this->y = $this->pdf->pageHeight() - self::MARGIN;
    }

    /**
     * The shop's name and address at the top.
     *
     * @return void
     */
    private function shop(): void
    {
        $shopName = getSetting('shop_name', SITE_NAME);
        foreach ($this->pdf->wrapText($shopName, $this->width - 2 * self::MARGIN, 18, true) as $i => $line) {
            $this->y -= $i ? 22 : 0;
            $this->pdf->text(self::MARGIN, $this->y, $line, 18, true);
        }
        $this->y -= 10;

        // Who sells, from Admin -> Settings -> Company; empty fields are left out.
        $this->y -= 14;
        foreach (\ShopRex\Support\ShopDetails::lines($this->language) as $line) {
            foreach ($this->pdf->wrapText($line, $this->width - 2 * self::MARGIN, 9) as $text) {
                $this->pdf->text(self::MARGIN, $this->y, $text, 9, false, [0.35, 0.35, 0.35]);
                $this->y -= 12;
            }
        }
    }

    /**
     * The word "Invoice", with number and date.
     *
     * @return void
     */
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
        $this->pdf->text(self::MARGIN, $this->y, I18n::withColon($this->labels['date'], $this->language) . ' ' . I18n::formatLocalDate($this->order['created_at'] ?? date('Y-m-d H:i:s'), false, $this->language), 10);
        $this->y -= 13;
        $this->pdf->text(self::MARGIN, $this->y, I18n::withColon($this->labels['order_number'], $this->language) . ' ' . $this->order['order_number'], 10);
        $this->y -= 28;
    }

    /**
     * The address of the customer who pays.
     *
     * @return void
     */
    private function address(): void
    {
        $this->pdf->text(self::MARGIN, $this->y, I18n::withColon($this->labels['billing_address'], $this->language), 10, true);
        $this->y -= 14;
        // array_filter() drops any blank line (e.g. a customer with no
        // address_line2) so the address block never shows an empty gap.
        $address = empty($this->order['billing_same_as_shipping']) && !empty($this->order['billing_name']) ? 'billing_' : 'shipping_';
        $extra = fn (string $label, string $column) => empty($this->order[$column]) ? '' : I18n::withColon($this->labels[$label], $this->language) . ' ' . $this->order[$column];
        foreach (array_filter([
            $this->order['company'] ?? '',
            $this->order[$address . 'name'] ?? '',
            $this->order[$address . 'address1'] ?? '',
            $this->order[$address . 'address2'] ?? '',
            trim(($this->order[$address . 'postal_code'] ?? '') . ' ' . ($this->order[$address . 'city'] ?? '')),
            $this->order[$address . 'country'] ?? '',
            $extra('vat_id', 'vat_id'),
            $extra('reference', 'buyer_reference'),
        ]) as $line) {
            foreach ($this->pdf->wrapText($line, $this->width - 2 * self::MARGIN, 10) as $lineText) {
                $this->pdf->text(self::MARGIN, $this->y, $lineText, 10);
                $this->y -= 13;
            }
        }
        $this->y -= 15;
    }

    /**
     * Needed again on every page the items spill onto.
     *
     * @return void
     */
    private function tableHeader(): void
    {
        $this->pdf->text(self::MARGIN, $this->y, $this->labels['item'], 10, true);
        $this->pdf->textRight($this->colQty, $this->y, $this->labels['qty'], 10, true);
        $this->pdf->textRight($this->colPrice, $this->y, $this->labels['unit_price'], 10, true);
        $this->pdf->textRight($this->colTax, $this->y, $this->labels['vat'], 10, true);
        $this->pdf->textRight($this->colTotal, $this->y, $this->labels['total'], 10, true);
        $this->y -= 6;
        $this->pdf->line(self::MARGIN, $this->y, $this->width - self::MARGIN, $this->y, 0.75, [0.3, 0.3, 0.3]);
        $this->y -= 14;
    }

    /**
     * One line per product.
     *
     * @return void
     */
    private function itemRows(): void
    {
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
            $line = ShownSums::line($item, $this->sums['net']);
            foreach ($this->pdf->wrapText($item['product_name'], $this->colQty - self::MARGIN - 40, 9) as $j => $lineText) {
                $this->pdf->text(self::MARGIN, $this->y, $lineText, 9);
                if ($j === 0) {
                    $this->pdf->textRight($this->colQty, $this->y, (string)$item['quantity'], 9);
                    $this->pdf->textRight($this->colPrice, $this->y, formatPrice($line['unit'], $this->order['currency']), 9);
                    $this->pdf->textRight($this->colTax, $this->y, formatPercent((float)$item['tax_rate_percent'], $this->language), 9);
                    $this->pdf->textRight($this->colTotal, $this->y, formatPrice($line['total'], $this->order['currency']), 9);
                }
                $this->y -= 12;
            }
            // A chosen option combination (e.g. "Size: M, Color: Red") is
            // printed as a smaller, greyed-out line under the product name.
            if (!empty($item['option_summary'])) {
                foreach ($this->pdf->wrapText($item['option_summary'], $this->colQty - self::MARGIN - 48, 8) as $lineText) {
                    $this->pdf->text(self::MARGIN + 8, $this->y, $lineText, 8, false, [0.45, 0.45, 0.45]);
                    $this->y -= 12;
                }
            }

            $this->y -= 4;
        }
    }

    /**
     * Why an order is free of tax. Within the EU this differs between goods and downloads.
     *
     * @return string[] Empty if it isn't
     */
    private function taxNotes(): array
    {
        $isDigital = array_map(fn ($item) => (bool)$item['is_digital'], $this->items);
        return match ($this->order['tax_treatment'] ?? 'home') {
            'export' => [$this->labels['tax_export']],
            'eu_company' => array_merge(in_array(false, $isDigital, true) ? [$this->labels['tax_eu_goods']] : [], in_array(true, $isDigital, true) ? [$this->labels['tax_eu_digital']] : []),
            default => [],
        };
    }

    /**
     * Subtotal, discount, shipping, taxes and the total.
     *
     * @return void
     */
    private function totals(): void
    {
        // A PDF knows no lines of text: everything is placed by coordinates, and y gets smaller
        // from line to line.
        $this->y -= 6;
        $this->pdf->line(self::MARGIN, $this->y, $this->width - self::MARGIN, $this->y, 0.75, [0.3, 0.3, 0.3]);
        $this->y -= 18;

        $taxes = TaxCalculator::ofOrder($this->order, $this->items)['rates'];
        // Keep the whole block together rather than split it across pages.
        if ($this->y < self::PAGE_BOTTOM + 125 + 13 * count($taxes)) {
            $this->newPage();
        }

        $left = $this->width - self::MARGIN - 260;
        // One line: the amount on the right, the label to its left. A long label continues below.
        $row = function (string $label, string $amount, float $size = 10, bool $bold = false) use ($left) {
            $this->pdf->textRight($this->colTotal, $this->y, $amount, $size, $bold);
            foreach ($this->pdf->wrapText($label, 175, $size, $bold) as $line) {
                $this->pdf->text($left, $this->y, $line, $size, $bold);
                $this->y -= 14;
            }
        };
        // Discount and shipping only appear if there are any.
        $row($this->labels['subtotal'], formatPrice($this->sums['subtotal'], $this->order['currency']));
        if ((float)$this->order['discount_total'] > 0) {
            $row($this->labels['discount'] . ' (' . $this->order['coupon_code'] . ')', '-' . formatPrice($this->sums['discount'], $this->order['currency']));
        }
        $method = (string)($this->order['shipping_method_name'] ?? '');
        if (needsShipping($this->items)) {
            $row($this->labels['shipping'] . ($method !== '' ? " ($method)" : ''), formatPrice($this->sums['shipping'], $this->order['currency']));
        }
        // For buyers who see prices without tax, it is added here. Else it is listed below the total.
        if ($this->sums['net']) {
            $row($this->labels['net_total'], formatPrice($this->sums['net_total'], $this->order['currency']));
            foreach ($this->sums['taxes'] as $rate => $tax) {
                $row(strtr($this->labels['plus_vat'], ['{rate}' => formatTaxRateNumber((float)$rate)]), formatPrice($tax, $this->order['currency']));
            }
            $taxes = [];
        }
        // The total in bold, below a line
        $this->y -= 8;
        $this->pdf->line($left, $this->y + 15, $this->colTotal, $this->y + 15, 0.75, [0.3, 0.3, 0.3]);
        $row($this->labels['grand_total'], formatPrice((float)$this->order['total'], $this->order['currency']), 11, true);

        // What of it is tax, one line per rate. All prices above include it.
        foreach ($taxes as $rate => $sum) {
            $this->pdf->text($left, $this->y, strtr($this->labels['contained_vat'], [
                '{rate}' => formatTaxRateNumber((float)$rate), '{tax}' => formatPrice($sum['tax'], $this->order['currency']), '{net}' => formatPrice($sum['gross'] - $sum['tax'], $this->order['currency']),
            ]), 8.5, false, [0.35, 0.35, 0.35]);
            $this->y -= 13;
        }
        // In a foreign currency: the tax also in that of the shop, as the law wants it
        $home = strtoupper((string)getSetting('currency', 'EUR'));
        if ($this->order['currency'] && $this->order['currency'] !== $home && (float)$this->order['tax_total'] > 0) {
            $tax = (float)$this->order['tax_total'] / ((float)$this->order['exchange_rate'] ?: 1.0);
            $this->pdf->text($left, $this->y, I18n::withColon(strtr($this->labels['tax_in'], ['{currency}' => $home]), $this->language) . ' ' . formatPrice($tax, ''), 8.5, false, [0.35, 0.35, 0.35]);
            $this->y -= 13;
        }
        $this->y -= 18;

        // Why there is no tax: the law wants this on the invoice.
        foreach ($this->taxNotes() as $note) {
            $this->pdf->text(self::MARGIN, $this->y, $note, 9);
            $this->y -= 13;
        }
        $this->pdf->text(self::MARGIN, $this->y, $this->labels['delivery'], 9, false, [0.35, 0.35, 0.35]);
        $this->y -= 20;
        $this->pdf->text(self::MARGIN, $this->y, $this->labels['thank_you'], 10);
    }
}
