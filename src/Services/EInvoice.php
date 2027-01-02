<?php

namespace ShopRex\Services;

/**
 * The data of an invoice as XML that other programs can read, by the European standard EN 16931
 * in the format CII. The same content is used in two ways:
 *
 *  - ZUGFeRD / Factur-X: inside the PDF, see ArchivePdf. Companies get this.
 *  - XRechnung: a file of its own. German authorities want this; they give a "Leitweg-ID".
 *
 * All amounts in it are without tax, while the shop calculates with tax included. So the amounts
 * of each tax rate are converted and then made to add up to exactly what the order says.
 *
 * Element names and their order are fixed by the standard; the comments name the business terms
 * (BT-...) and groups (BG-...) it uses in its description.
 */
final class EInvoice
{
    private const ZUGFERD = 'urn:cen.eu:en16931:2017';
    private const XRECHNUNG = 'urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0';

    /** @var array<string, string> Words for the invoice in its language */
    private readonly array $labels;

    /**
     * Keeps what the invoice is about.
     *
     * @param array<string, mixed>             $order    Row from the orders table
     * @param array<int, array<string, mixed>> $items    Rows from the order_items table
     * @param string                           $number   Number of the invoice
     * @param string                           $language Language code, e.g. "de"
     */
    public function __construct(private readonly array $order, private readonly array $items, private readonly string $number, private readonly string $language)
    {
        $this->labels = InvoicePdf::LABELS[$language];
    }

    /**
     * Whether an order gets one: only for companies, if it is switched on and the shop has entered
     * everything that has to be in there.
     *
     * @param array<string, mixed> $order Row from the orders table
     * @return bool
     */
    public static function isFor(array $order): bool
    {
        return getSetting('einvoice_enabled', '0') === '1' && !empty($order['company']) && empty($order['is_test_order']) && !self::missing();
    }

    /**
     * Whether the buyer is an authority that needs the XML file: its reference is a Leitweg-ID,
     * such as 04011000-12345-34.
     *
     * @param array<string, mixed> $order Row from the orders table
     * @return bool
     */
    public static function needsFile(array $order): bool
    {
        return (bool)preg_match('/^\d{2,12}(-[0-9a-z]{1,30})?-\d{2}$/i', (string)($order['buyer_reference'] ?? ''));
    }

    /**
     * What the shop still has to enter in the settings before there can be e-invoices.
     *
     * @return string[] Names of the settings
     */
    public static function missing(): array
    {
        $missing = array_filter(['einvoice_street', 'einvoice_postal_code', 'einvoice_city', 'einvoice_contact', 'einvoice_phone', 'shop_email'], fn ($key) => self::setting($key) === '');
        if (self::setting('vat_id') === '' && self::setting('tax_number') === '') {
            $missing[] = 'vat_id';
        }
        if (getSetting('payment_method_bank_transfer_enabled', '0') === '1' && !self::isIban(self::setting('bank_iban'))) {
            $missing[] = 'bank_iban';
        }
        return array_values($missing);
    }

    /**
     * Whether an account number can be right: its two check digits have to fit the rest.
     *
     * @param string $iban With or without spaces
     * @return bool
     */
    public static function isIban(string $iban): bool
    {
        $iban = strtoupper((string)preg_replace('/\s+/', '', $iban));
        if (!preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $iban)) {
            return false;
        }
        // Country and check digits go to the end, letters become numbers (A = 10). The whole
        // number divided by 97 has to leave 1; it is too long for PHP, so digit by digit.
        $rest = 0;
        foreach (str_split(substr($iban, 4) . substr($iban, 0, 4)) as $char) {
            foreach (str_split((string)(ctype_digit($char) ? $char : ord($char) - 55)) as $digit) {
                $rest = ($rest * 10 + (int)$digit) % 97;
            }
        }
        return $rest === 1;
    }

    /**
     * The finished XML.
     *
     * @param bool $isFile True for the file of its own (XRechnung), false for the one inside the PDF
     * @return string
     * @throws \RuntimeException If the amounts don't add up
     */
    public function xml(bool $isFile): string
    {
        $sums = $this->sums();
        $lines = '';
        foreach ($this->items as $i => $item) {
            $lines .= $this->line($i + 1, $item, $sums['lines'][$i]);
        }
        return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<rsm:CrossIndustryInvoice xmlns:rsm="urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100"'
            . ' xmlns:ram="urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100"'
            . ' xmlns:udt="urn:un:unece:uncefact:data:standard:UnqualifiedDataType:100">'
            . self::tag('rsm:ExchangedDocumentContext',
                self::tag('ram:BusinessProcessSpecifiedDocumentContextParameter', self::text('ram:ID', 'urn:fdc:peppol.eu:2017:poacc:billing:01:1.0'))
                . self::tag('ram:GuidelineSpecifiedDocumentContextParameter', self::text('ram:ID', $isFile ? self::XRECHNUNG : self::ZUGFERD)))
            . self::tag('rsm:ExchangedDocument',
                self::text('ram:ID', $this->number) . self::text('ram:TypeCode', '380') // 380 = invoice
                . self::tag('ram:IssueDateTime', self::date('udt', strtotime((string)$this->order['created_at']))))
            . self::tag('rsm:SupplyChainTradeTransaction', $lines . $this->agreement() . $this->delivery() . $this->settlement($sums))
            . '</rsm:CrossIndustryInvoice>' . "\n";
    }

    /**
     * Converts the amounts of the order into amounts without tax.
     *
     * @return array{lines: array<int, array{net: float, category: string, rate: float}>, groups: array<string, array{category: string, rate: float, gross: float, discount: float, shipping: float, basis: float, tax: float}>}
     * @throws \RuntimeException If the amounts don't add up
     */
    private function sums(): array
    {
        // 1. Every line without tax, and the lines with the same kind of tax together.
        $lines = $groups = [];
        foreach ($this->items as $i => $item) {
            $rate = (float)$item['tax_rate_percent'];
            $category = $this->category($item);
            $lines[$i] = ['net' => ShownSums::line($item, true)['total'], 'category' => $category, 'rate' => $rate];
            $groups["$category $rate"] ??= ['category' => $category, 'rate' => $rate, 'gross' => 0.0, 'discount' => 0.0, 'shipping' => 0.0, 'basis' => 0.0, 'tax' => 0.0];
            $groups["$category $rate"]['gross'] += $item['total_price'] - $item['discount_amount'];
            $groups["$category $rate"]['discount'] += (float)$item['discount_amount'];
        }
        // 2. The shop's own sums say how much shipping and tax belong to each rate. Without tax,
        //    all shipping left over goes to one group, goods before downloads ("K" before "AE").
        $rates = TaxCalculator::ofOrder($this->order, $this->items)['rates'];
        $shippingLeft = (float)$this->order['shipping_cost'];
        foreach ($groups as &$group) {
            if ($group['rate'] > 0) {
                $sum = $rates[(string)$group['rate']];
                $group['shipping'] = round($sum['gross'] - $group['gross'], 2);
                $shippingLeft -= $group['shipping'];
                $group['tax'] = $sum['tax'];
                $group['gross'] = $sum['gross'];
            }
        }
        unset($group);
        krsort($groups);
        foreach ($groups as $key => $group) {
            if ($group['rate'] == 0.0 && abs($shippingLeft) >= 0.005 && ($group['category'] !== 'AE' || count($groups) === 1)) {
                $groups[$key]['shipping'] = round($shippingLeft, 2);
                $groups[$key]['gross'] += $shippingLeft;
                break;
            }
        }
        // 3. lines - discount + shipping has to be exactly the amount that is taxed. Converting each
        //    of them for itself can miss it by a cent; that goes where it is noticed least.
        foreach ($groups as $key => &$group) {
            $group['basis'] = round($group['gross'] - $group['tax'], 2);
            $group['discount'] = round($group['discount'] / (1 + $group['rate'] / 100), 2);
            $group['shipping'] = round($group['shipping'] / (1 + $group['rate'] / 100), 2);
            $own = array_filter($lines, fn ($line) => "$line[category] $line[rate]" === $key);
            $difference = round($group['basis'] - array_sum(array_column($own, 'net')) + $group['discount'] - $group['shipping'], 2);
            if ($group['shipping'] > 0) {
                $group['shipping'] = round($group['shipping'] + $difference, 2);
            } elseif ($group['discount'] > 0) {
                $group['discount'] = round($group['discount'] - $difference, 2);
            } else {
                $largest = array_search(max(array_column($own, 'net')), array_map(fn ($line) => $line['net'], $own), true);
                $lines[$largest]['net'] = round($lines[$largest]['net'] + $difference, 2);
            }
        }
        unset($group);
        // 4. An invoice with a wrong total is worse than none.
        $total = array_sum(array_column($groups, 'basis')) + array_sum(array_column($groups, 'tax'));
        if (abs($total - (float)$this->order['total']) >= 0.005) {
            throw new \RuntimeException('e-invoice: the sums make ' . round($total, 2) . ' instead of ' . $this->order['total']);
        }
        return ['lines' => $lines, 'groups' => $groups];
    }

    /**
     * The kind of tax of a line, as a letter from the standard: S = with tax, K = delivery to a
     * company in another EU country, AE = the buyer pays the tax (downloads for such a company),
     * G = export, E = the shop doesn't charge tax at all, Z = a rate of 0 %.
     *
     * @param array<string, mixed> $item Row from the order_items table
     * @return string
     */
    private function category(array $item): string
    {
        return match (true) {
            $this->order['tax_treatment'] === 'export' => 'G',
            $this->order['tax_treatment'] === 'eu_company' => $item['is_digital'] ? 'AE' : 'K',
            (float)$item['tax_rate_percent'] > 0 => 'S',
            default => vatIsEnabled() ? 'Z' : 'E',
        };
    }

    /**
     * One line of the invoice (BG-25).
     *
     * @param int                                                $position Its number, from 1
     * @param array<string, mixed>                               $item     Row from the order_items table
     * @param array{net: float, category: string, rate: float} $sum      From sums()
     * @return string
     */
    private function line(int $position, array $item, array $sum): string
    {
        $quantity = max(1, (int)$item['quantity']);
        // The price for one piece with more decimals, so that quantity x price gives the line again
        $price = rtrim(rtrim(number_format($sum['net'] / $quantity, 6, '.', ''), '0'), '.');
        return self::tag('ram:IncludedSupplyChainTradeLineItem',
            self::tag('ram:AssociatedDocumentLineDocument', self::text('ram:LineID', (string)$position))
            . self::tag('ram:SpecifiedTradeProduct', self::text('ram:SellerAssignedID', (string)$item['sku']) . self::text('ram:Name', (string)$item['product_name']) . self::text('ram:Description', (string)$item['option_summary']))
            . self::tag('ram:SpecifiedLineTradeAgreement', self::tag('ram:NetPriceProductTradePrice', self::text('ram:ChargeAmount', $price)))
            . self::tag('ram:SpecifiedLineTradeDelivery', self::text('ram:BilledQuantity', (string)$quantity, ['unitCode' => 'H87'])) // H87 = piece
            . self::tag('ram:SpecifiedLineTradeSettlement',
                self::tag('ram:ApplicableTradeTax', $this->tax($sum))
                . self::tag('ram:SpecifiedTradeSettlementLineMonetarySummation', self::text('ram:LineTotalAmount', self::amount($sum['net'])))));
    }

    /**
     * Type, category and rate of a tax, as they appear in several places.
     *
     * @param array{category: string, rate: float, ...} $sum A line or a group from sums()
     * @return string
     */
    private function tax(array $sum): string
    {
        return self::text('ram:TypeCode', 'VAT') . self::text('ram:CategoryCode', $sum['category']) . self::text('ram:RateApplicablePercent', self::amount($sum['rate']));
    }

    /**
     * Who sells and who buys.
     *
     * @return string
     */
    private function agreement(): string
    {
        $home = strtoupper((string)getSetting('home_country', 'DE'));
        // The seller: everything comes from the settings, missing() has made sure that it is there.
        $name = self::setting('company_legal_name') ?: (string)getSetting('shop_name', SITE_NAME);
        $seller = self::text('ram:Name', $name)
            . (self::setting('company_registration_number') !== '' ? self::tag('ram:SpecifiedLegalOrganization', self::text('ram:ID', self::setting('company_registration_number'))) : '')
            . self::tag('ram:DefinedTradeContact',
                self::text('ram:PersonName', self::setting('einvoice_contact'))
                . self::tag('ram:TelephoneUniversalCommunication', self::text('ram:CompleteNumber', self::setting('einvoice_phone')))
                . self::tag('ram:EmailURIUniversalCommunication', self::text('ram:URIID', self::setting('shop_email'))))
            . self::address([self::setting('einvoice_postal_code'), self::setting('einvoice_street'), '', self::setting('einvoice_city'), $home])
            . self::mailbox(self::setting('shop_email'))
            . self::taxId('FC', self::setting('tax_number')) . self::taxId('VA', (string)preg_replace('/\s+/', '', self::setting('vat_id')));

        // The buyer: the company, and the person from the billing address as its contact.
        $at = empty($this->order['billing_same_as_shipping']) && !empty($this->order['billing_name']) ? 'billing_' : 'shipping_';
        $buyer = self::text('ram:Name', (string)$this->order['company'])
            . self::tag('ram:DefinedTradeContact', self::text('ram:PersonName', (string)$this->order[$at . 'name']))
            . $this->addressOf($at, $home)
            . self::mailbox((string)$this->order['customer_email'])
            . self::taxId('VA', (string)$this->order['vat_id']);

        return self::tag('ram:ApplicableHeaderTradeAgreement',
            self::text('ram:BuyerReference', (string)($this->order['buyer_reference'] ?: $this->order['order_number']))
            . self::tag('ram:SellerTradeParty', $seller) . self::tag('ram:BuyerTradeParty', $buyer)
            . self::tag('ram:SellerOrderReferencedDocument', self::text('ram:IssuerAssignedID', $this->order['order_number'])));
    }

    /**
     * Where the goods go. The element has to be there even if it is empty.
     *
     * @return string
     */
    private function delivery(): string
    {
        $home = strtoupper((string)getSetting('home_country', 'DE'));
        $to = needsShipping($this->items) ? self::tag('ram:ShipToTradeParty', self::text('ram:Name', (string)$this->order['shipping_name']) . $this->addressOf('shipping_', $home)) : '';
        return "<ram:ApplicableHeaderTradeDelivery>$to</ram:ApplicableHeaderTradeDelivery>";
    }

    /**
     * Payment, taxes and sums.
     *
     * @param array{groups: array<string, array{category: string, rate: float, discount: float, shipping: float, basis: float, tax: float, ...}>, lines: array<int, array{net: float, ...}>} $sums From sums()
     * @return string
     */
    private function settlement(array $sums): string
    {
        $home = strtoupper((string)getSetting('currency', 'EUR'));
        $currency = $this->order['currency'] ?: $home;
        $isForeign = $currency !== $home;

        // 1. The taxes, each with its reason if there is none, and discount and shipping per tax rate.
        $taxes = $allowances = '';
        foreach ($sums['groups'] as $group) {
            [$reason, $code] = match ($group['category']) {
                'K' => [$this->labels['tax_eu_goods'], 'VATEX-EU-IC'],
                'AE' => [$this->labels['tax_eu_digital'], 'VATEX-EU-AE'],
                'G' => [$this->labels['tax_export'], 'VATEX-EU-G'],
                'E' => [$this->labels['tax_exempt'], ''],
                default => ['', ''],
            };
            $taxes .= self::tag('ram:ApplicableTradeTax', self::text('ram:CalculatedAmount', self::amount($group['tax'])) . self::text('ram:TypeCode', 'VAT') . self::text('ram:ExemptionReason', $reason)
                . self::text('ram:BasisAmount', self::amount($group['basis'])) . self::text('ram:CategoryCode', $group['category']) . self::text('ram:ExemptionReasonCode', $code) . self::text('ram:RateApplicablePercent', self::amount($group['rate'])));
            foreach (['discount' => [false, '95', $this->labels['discount']], 'shipping' => [true, 'FC', $this->labels['shipping']]] as $part => [$isCharge, $reasonCode, $label]) {
                if ($group[$part] != 0.0) {
                    $allowances .= self::tag('ram:SpecifiedTradeAllowanceCharge', self::tag('ram:ChargeIndicator', self::text('udt:Indicator', $isCharge ? 'true' : 'false'))
                        . self::text('ram:ActualAmount', self::amount($group[$part])) . self::text('ram:ReasonCode', $reasonCode) . self::text('ram:Reason', $label) . self::tag('ram:CategoryTradeTax', $this->tax($group)));
                }
            }
        }

        // 2. The sums (BG-22)
        $sum = fn (string $column): float => round(array_sum(array_column($sums['groups'], $column)), 2);
        $tax = $sum('tax');
        $summation = self::text('ram:LineTotalAmount', self::amount(array_sum(array_column($sums['lines'], 'net'))))
            . self::text('ram:ChargeTotalAmount', self::amount($sum('shipping'))) . self::text('ram:AllowanceTotalAmount', self::amount($sum('discount')))
            . self::text('ram:TaxBasisTotalAmount', self::amount($sum('basis'))) . self::text('ram:TaxTotalAmount', self::amount($tax), ['currencyID' => $currency])
            // The tax office wants the tax in the currency of the country, too.
            . ($isForeign ? self::text('ram:TaxTotalAmount', self::amount($tax / ((float)$this->order['exchange_rate'] ?: 1.0)), ['currencyID' => $home]) : '')
            . self::text('ram:GrandTotalAmount', self::amount($sum('basis') + $tax)) . self::text('ram:DuePayableAmount', self::amount($sum('basis') + $tax));

        // 3. As the invoice says: the month of delivery is the month of the invoice.
        $created = strtotime((string)$this->order['created_at']);
        $period = self::tag('ram:BillingSpecifiedPeriod', self::tag('ram:StartDateTime', self::date('udt', strtotime(date('Y-m-01', $created)))) . self::tag('ram:EndDateTime', self::date('udt', strtotime(date('Y-m-t', $created)))));

        return self::tag('ram:ApplicableHeaderTradeSettlement',
            self::text('ram:PaymentReference', $this->order['order_number']) . ($isForeign ? self::text('ram:TaxCurrencyCode', $home) : '') . self::text('ram:InvoiceCurrencyCode', $currency)
            . $this->paymentMeans($currency) . $taxes . $period . $allowances
            . self::tag('ram:SpecifiedTradePaymentTerms', self::text('ram:Description', $this->paymentName()))
            . self::tag('ram:SpecifiedTradeSettlementHeaderMonetarySummation', $summation));
    }

    /**
     * How it is paid (BG-16), as a code: 58 = SEPA transfer, 30 = other transfer, 10 = cash,
     * 68 = online payment service.
     *
     * @param string $currency Currency of the invoice
     * @return string
     */
    private function paymentMeans(string $currency): string
    {
        $method = (string)$this->order['payment_method'];
        if ($method !== 'bank_transfer') {
            return self::tag('ram:SpecifiedTradeSettlementPaymentMeans', self::text('ram:TypeCode', str_starts_with($method, 'cash_') ? '10' : '68') . self::text('ram:Information', $this->paymentName()));
        }
        $bic = (string)preg_replace('/\s+/', '', self::setting('bank_bic'));
        return self::tag('ram:SpecifiedTradeSettlementPaymentMeans', self::text('ram:TypeCode', $currency === 'EUR' ? '58' : '30') . self::text('ram:Information', $this->paymentName())
            . self::tag('ram:PayeePartyCreditorFinancialAccount', self::text('ram:IBANID', (string)preg_replace('/\s+/', '', self::setting('bank_iban'))) . self::text('ram:AccountName', self::setting('bank_account_holder')))
            . ($bic !== '' ? self::tag('ram:PayeeSpecifiedCreditorFinancialInstitution', self::text('ram:BICID', $bic)) : ''));
    }

    /**
     * The payment method in the language of the invoice.
     *
     * @return string
     */
    private function paymentName(): string
    {
        return I18n::t('checkout.' . $this->order['payment_method'], [], $this->language);
    }

    /**
     * An address of the order.
     *
     * @param string $at   Which one: "billing_" or "shipping_"
     * @param string $home Country of the shop, if that of the address isn't known
     * @return string
     */
    private function addressOf(string $at, string $home): string
    {
        $country = ($at === 'shipping_' ? $this->order['shipping_country_code'] : null) ?: Countries::codeOf((string)$this->order[$at . 'country']) ?: $home;
        return self::address([(string)$this->order[$at . 'postal_code'], (string)$this->order[$at . 'address1'], (string)$this->order[$at . 'address2'], (string)$this->order[$at . 'city'], $country]);
    }

    // ---------------------------------------------------------- writing XML

    /**
     * An address.
     *
     * @param array{string, string, string, string, string} $parts Postal code, street, second line, town, country code
     * @return string
     */
    private static function address(array $parts): string
    {
        return self::tag('ram:PostalTradeAddress', self::text('ram:PostcodeCode', $parts[0]) . self::text('ram:LineOne', $parts[1]) . self::text('ram:LineTwo', $parts[2]) . self::text('ram:CityName', $parts[3]) . self::text('ram:CountryID', $parts[4]));
    }

    /**
     * Where somebody receives invoices. EM = by email.
     *
     * @param string $email Email address
     * @return string
     */
    private static function mailbox(string $email): string
    {
        return self::tag('ram:URIUniversalCommunication', self::text('ram:URIID', $email, ['schemeID' => 'EM']));
    }

    /**
     * A tax number, nothing if it is empty.
     *
     * @param string $scheme "VA" for a VAT ID, "FC" for a national tax number
     * @param string $id     The number
     * @return string
     */
    private static function taxId(string $scheme, string $id): string
    {
        return $id === '' ? '' : self::tag('ram:SpecifiedTaxRegistration', self::text('ram:ID', $id, ['schemeID' => $scheme]));
    }

    /**
     * A date. 102 means year, month and day without anything in between.
     *
     * @param string $namespace Prefix of the element
     * @param int    $time      Point in time
     * @return string
     */
    private static function date(string $namespace, int $time): string
    {
        return self::text("$namespace:DateTimeString", date('Ymd', $time), ['format' => '102']);
    }

    /**
     * An amount as the standard wants it: a dot and two decimals.
     *
     * @param float $amount The amount
     * @return string
     */
    private static function amount(float $amount): string
    {
        return number_format(round($amount, 2) + 0.0, 2, '.', '');
    }

    /**
     * An element with other elements inside.
     *
     * @param string $name    Name of the element
     * @param string $content Finished XML
     * @return string
     */
    private static function tag(string $name, string $content): string
    {
        return "<$name>$content</$name>";
    }

    /**
     * An element with a text. Empty ones are not allowed, so they are left out.
     *
     * @param string                $name       Name of the element
     * @param string                $text       The text, not escaped yet
     * @param array<string, string> $attributes Its attributes
     * @return string
     */
    private static function text(string $name, string $text, array $attributes = []): string
    {
        // XML knows no control characters, not even escaped ones.
        $text = trim((string)preg_replace('/[\x00-\x1F\x7F]+/', ' ', mb_scrub($text, 'UTF-8')));
        $extra = '';
        foreach ($attributes as $key => $value) {
            $extra .= " $key=\"" . htmlspecialchars($value, ENT_XML1 | ENT_QUOTES) . '"';
        }
        return $text === '' ? '' : "<$name$extra>" . htmlspecialchars($text, ENT_XML1 | ENT_QUOTES) . "</$name>";
    }

    /**
     * A setting without spaces around it.
     *
     * @param string $key Name of the setting
     * @return string
     */
    private static function setting(string $key): string
    {
        return trim((string)getSetting($key, ''));
    }
}
