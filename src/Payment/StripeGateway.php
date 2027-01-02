<?php

namespace ShopRex\Payment;

/**
 * Talks to Stripe's real Checkout Sessions API (test mode by default). It
 * serves every payment method that runs through Stripe - credit card, Klarna,
 * SEPA direct debit, Amazon Pay and others, see PaymentMethods. This is one of the highest-security-
 * sensitivity files in the app: see the SECURITY comment on capture()
 * below and docs/SECURITY_AUDIT.md finding #2 for the exact attack it
 * defends against (a shopper substituting a *different* order number onto
 * their own real, paid Stripe session to get someone else's order marked
 * paid for free).
 *
 * Stripe Checkout Sessions (test mode by default).
 */
final class StripeGateway implements PaymentGateway, CapturableGateway, RefundableGateway
{
    /**
     * The version of Stripe's interface this class was written for. Without it, Stripe uses the one
     * of the account, and a later one no longer accepts "payment_method_types".
     */
    private const API_VERSION = 'Stripe-Version: 2025-09-30.clover';

    /**
     * Stores what it is given, for the functions below. PHP does that by itself for parameters
     * marked "private" or "public", so there is nothing left to do here.
     *
     * @param PaymentSettings $settings The shop's settings
     */
    public function __construct(private readonly PaymentSettings $settings)
    {
    }

    /**
     * Creates a Stripe Checkout Session for this order's items/total and
     * returns the URL to redirect the shopper to Stripe's own hosted
     * payment page. The session id returned here is what gets saved as
     * this order's `payments.transaction_id` - the value capture() later
     * trusts instead of anything the return URL supplies (see capture()'s
     * security note).
     *
     * @param array<string, mixed>             $order The order
     * @param array<int, array<string, mixed>> $items The items of the order
     * @return array{redirect_url: string|null, transaction_id: string|null, status: string, failed: bool}
     */
    public function start(array $order, array $items): array
    {
        $secretKey = $this->settings->stripeSecretKey();
        if ($secretKey === 'sk_test_yourkey' || $secretKey === '') {
            // No real Stripe key configured - the order stays open.
            return ['redirect_url' => null, 'transaction_id' => null, 'status' => 'pending', 'failed' => true];
        }

        $fields = [
            'mode' => 'payment',
            // {CHECKOUT_SESSION_ID} is a literal placeholder token Stripe
            // itself substitutes with the real session id when it redirects
            // the shopper back - it is not PHP interpolation. Note this URL
            // also carries the order number as a plain query parameter -
            // see capture()'s docblock for why that alone is never trusted.
            'success_url' => rtrim(SITE_URL, '/') . '/checkout/capture?gateway=' . $order['payment_method'] . '&order=' . $order['order_number'] . '&action=capture&session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => rtrim(SITE_URL, '/') . '/order/' . $order['order_number'] . '?payment=cancelled',
            // Shows up in Stripe's dashboard, so a payment can be matched to its order.
            'client_reference_id' => $order['order_number'],
            // Only what the customer has chosen in the shop, not everything the account could do.
            'payment_method_types[0]' => PaymentMethods::ALL[$order['payment_method']]['stripe'] ?? 'card',
        ];
        if ($email = ($order['guest_email'] ?? '') ?: ($order['customer_email'] ?? '')) {
            $fields['customer_email'] = $email; // Stripe refuses an empty one
        }

        // Stripe's Checkout API expects each line item as indexed form
        // fields (line_items[0][...], line_items[1][...], ...) rather than
        // a JSON array, so this builds that shape by hand.
        $currency = strtolower($order['currency'] ?: getSetting('currency', 'EUR'));
        foreach ($this->lineItems($order, $items, $currency) as $i => [$name, $amount]) {
            $fields["line_items[$i][price_data][currency]"] = $currency;
            $fields["line_items[$i][price_data][product_data][name]"] = $name;
            $fields["line_items[$i][price_data][unit_amount]"] = $amount;
            $fields["line_items[$i][quantity]"] = 1;
        }

        // Stripe authenticates API calls via HTTP Basic Auth with the
        // secret key as the username and an empty password.
        $data = HttpClient::json($this->settings->stripeApiBase() . '/v1/checkout/sessions', [self::API_VERSION], basicAuth: $secretKey . ':', body: http_build_query($fields));

        return [
            'redirect_url'   => $data['url'] ?? null,
            'transaction_id' => $data['id'] ?? null,
            'status'         => 'pending',
            'failed'         => empty($data['url']),
        ];
    }

    /**
     * What the customer sees on Stripe's page: [name, amount in the smallest
     * currency unit]. All prices include tax. Stripe charges the sum of the lines, which must be
     * exactly the order total; each line is therefore one whole position
     * ("2 × Shirt") instead of a unit price that would be rounded again.
     *
     * @param array<string, mixed>             $order    The order
     * @param array<int, array<string, mixed>> $items    The items of the order
     * @param string                           $currency Currency code, e.g. "EUR"
     * @return array<int, array{0: string, 1: int}>
     */
    private function lineItems(array $order, array $items, string $currency): array
    {
        $cents = fn ($amount) => (int)round((float)$amount * self::unitsPer($currency));
        $lines = [];
        foreach ($items as $item) {
            $name = ((int)$item['quantity'] > 1 ? (int)$item['quantity'] . ' × ' : '') . $item['product_name'];
            $lines[] = [mb_substr($name, 0, 250), $cents((float)$item['total_price'] - (float)$item['discount_amount'])];
        }
        if ((float)$order['shipping_cost'] > 0) {
            $lines[] = [__('common.shipping'), $cents($order['shipping_cost'])];
        }
        $total = $cents($order['total']);
        return array_sum(array_column($lines, 1)) === $total ? $lines : [[__('order.number') . ' ' . $order['order_number'], $total]];
    }

    /**
     * Stripe counts in the smallest unit of a currency: cents, but whole yen.
     *
     * @param string $currency Currency code, e.g. "EUR"
     * @return int
     */
    private static function unitsPer(string $currency): int
    {
        return in_array(strtoupper($currency), ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'], true) ? 1 : 100;
    }

    /**
     * Looks up the Checkout Session directly at Stripe (read-only) and
     * decides whether this order has been paid.
     *
     * @param string $identifier The provider's id of the payment
     * @param float  $orderTotal Amount the order costs
     * @param string $currency   Currency code, e.g. "EUR"
     * @param bool   $capture    Whether to collect the money if the customer has agreed
     * @return CaptureResult
     */
    public function check(string $identifier, float $orderTotal, string $currency, bool $capture = true): CaptureResult
    {
        // "expand" makes Stripe send the payment itself along, not only its number.
        $session = HttpClient::json(
            $this->settings->stripeApiBase() . '/v1/checkout/sessions/' . urlencode($identifier) . '?expand%5B%5D=payment_intent',
            [self::API_VERSION],
            basicAuth: $this->settings->stripeSecretKey() . ':'
        ) ?? [];
        $raw = (string)json_encode($session);
        if (($session['payment_status'] ?? '') !== 'paid') {
            // A direct debit takes days: the customer has done their part, but the money isn't there
            // yet. Until the bank has answered, they must not be asked to pay again.
            if (($session['status'] ?? '') === 'complete' && ($session['payment_intent']['status'] ?? '') === 'processing') {
                return new CaptureResult(false, $identifier, $raw, processing: true);
            }
            // An order edited after this attempt began needs a new one, since this one asks for the wrong amount.
            $open = ($session['status'] ?? '') === 'open' && abs(($session['amount_total'] ?? 0) / self::unitsPer($currency) - $orderTotal) < 0.01;
            return new CaptureResult(false, $identifier, $raw, $open ? ($session['url'] ?? null) : null);
        }

        // Paid - but only amount AND currency of this order settle it. A
        // partial payment must never be treated as a full payment.
        $amount = ($session['amount_total'] ?? 0) / self::unitsPer($currency);
        $success = abs($amount - $orderTotal) < 0.01 && strcasecmp((string)($session['currency'] ?? ''), $currency) === 0;
        if (!$success) {
            \ShopRex\Support\ErrorLog::write("Stripe payment $identifier needs a look: $amount " . ($session['currency'] ?? '?') . ", expected $orderTotal $currency");
        }
        return new CaptureResult($success, $identifier, $raw, needsReview: !$success);
    }

    /**
     * Ends an unfinished payment page at Stripe, so that an order that was
     * cancelled or changed can't be paid there any more.
     *
     * @param string $identifier The provider's id of the payment
     * @return void
     */
    public function close(string $identifier): void
    {
        $address = $this->settings->stripeApiBase() . '/v1/checkout/sessions/' . urlencode($identifier);
        $auth = $this->settings->stripeSecretKey() . ':';
        if ((HttpClient::json($address, [self::API_VERSION], basicAuth: $auth)['status'] ?? '') === 'open') {
            HttpClient::json($address . '/expire', [self::API_VERSION], basicAuth: $auth, body: ''); // refused if it is paid right now: the webhook reports that
        }
    }

    /**
     * Sends money back through Stripe. $key makes Stripe carry out a repeated request only once.
     *
     * @param string $storedIdentifier The provider's id of the payment, as stored by the shop
     * @param float  $amount           Amount in the shop's currency
     * @param string $currency         Currency code, e.g. "EUR"
     * @param string $key              The same key again never refunds twice
     * @return RefundResult
     */
    public function refund(string $storedIdentifier, float $amount, string $currency, string $key): RefundResult
    {
        // The shop only knows the checkout page ("session") of the payment. Ask Stripe for the
        // payment that belongs to it.
        $auth = $this->settings->stripeSecretKey() . ':';
        $session = HttpClient::json($this->settings->stripeApiBase() . '/v1/checkout/sessions/' . urlencode($storedIdentifier), [self::API_VERSION], basicAuth: $auth);
        if (!is_string($session['payment_intent'] ?? null)) {
            return RefundResult::failed(__('admin.refund.provider_unreachable')); // nothing was asked for yet
        }
        // Stripe expects the amount in the smallest unit: 12.50 EUR are 1250 cents.
        [$status, $data] = HttpClient::request(
            $this->settings->stripeApiBase() . '/v1/refunds',
            ['Idempotency-Key: ' . $key, self::API_VERSION],
            $auth,
            http_build_query(['payment_intent' => $session['payment_intent'], 'amount' => (int)round($amount * self::unitsPer($currency))])
        );
        // Accepted, even if the money only arrives later
        if ($status >= 200 && $status < 300 && in_array($data['status'] ?? '', ['succeeded', 'pending', 'requires_action'], true)) {
            return RefundResult::completed((string)($data['id'] ?? ''));
        }
        // Clearly failed, or an answer that leaves it open. refused() decides what that means by
        // the status.
        return in_array($data['status'] ?? '', ['failed', 'canceled'], true)
            ? RefundResult::failed((string)($data['failure_reason'] ?? $data['status']))
            : RefundResult::refused($status, (string)($data['error']['message'] ?? ''));
    }
}
