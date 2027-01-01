<?php

namespace ShopRex\Payment;

/**
 * Talks to Stripe's real Checkout Sessions API (test mode by default) to
 * take a credit card payment - "CreditCard" is the shop-facing name for
 * what Stripe calls Checkout. This is one of the highest-security-
 * sensitivity files in the app: see the SECURITY comment on capture()
 * below and docs/SECURITY_AUDIT.md finding #2 for the exact attack it
 * defends against (a shopper substituting a *different* order number onto
 * their own real, paid Stripe session to get someone else's order marked
 * paid for free).
 *
 * Stripe Checkout Sessions (test mode by default). Direct port, capture() relocated from checkout_process.php's handleCapture() 'credit_card' branch + fetchStripeSession().
 */
final class CreditCardGateway implements PaymentGateway, CapturableGateway, RefundableGateway
{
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
            'success_url' => rtrim(SITE_URL, '/') . '/checkout/capture?gateway=credit_card&order=' . $order['order_number'] . '&action=capture&session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => rtrim(SITE_URL, '/') . '/order/' . $order['order_number'] . '?payment=cancelled',
            // Shows up in Stripe's dashboard, so a payment can be matched to its order.
            'client_reference_id' => $order['order_number'],
        ];
        if ($email = ($order['guest_email'] ?? '') ?: ($order['customer_email'] ?? '')) {
            $fields['customer_email'] = $email; // Stripe refuses an empty one
        }

        // Stripe's Checkout API expects each line item as indexed form
        // fields (line_items[0][...], line_items[1][...], ...) rather than
        // a JSON array, so this builds that shape by hand.
        $currency = strtolower(getSetting('currency', 'EUR'));
        foreach ($this->lineItems($order, $items, $currency) as $i => [$name, $amount]) {
            $fields["line_items[$i][price_data][currency]"] = $currency;
            $fields["line_items[$i][price_data][product_data][name]"] = $name;
            $fields["line_items[$i][price_data][unit_amount]"] = $amount;
            $fields["line_items[$i][quantity]"] = 1;
        }

        // Stripe authenticates API calls via HTTP Basic Auth with the
        // secret key as the username and an empty password.
        $data = HttpClient::json($this->settings->stripeApiBase() . '/v1/checkout/sessions', basicAuth: $secretKey . ':', body: http_build_query($fields));

        return [
            'redirect_url'   => $data['url'] ?? null,
            'transaction_id' => $data['id'] ?? null,
            'status'         => 'pending',
            'failed'         => empty($data['url']),
        ];
    }

    /**
     * What the customer sees on Stripe's page: [name, amount in the smallest
     * currency unit]. The order's prices are net, so VAT and shipping are
     * lines of their own. Stripe charges the sum of the lines, which must be
     * exactly the order total; each line is therefore one whole position
     * ("2 × Shirt") instead of a unit price that would be rounded again.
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
        if ((float)$order['tax_total'] > 0) {
            $lines[] = [__('common.tax'), $cents($order['tax_total'])];
        }
        $total = $cents($order['total']);
        return array_sum(array_column($lines, 1)) === $total ? $lines : [[__('order.number') . ' ' . $order['order_number'], $total]];
    }

    /** Stripe counts in the smallest unit of a currency: cents, but whole yen. */
    private static function unitsPer(string $currency): int
    {
        return in_array(strtoupper($currency), ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'], true) ? 1 : 100;
    }

    /**
     * Confirms that money actually changed hands for THIS order and only
     * this order, then hands back the result for CheckoutController/
     * CheckoutService to act on.
     *
     * SECURITY (docs/SECURITY_AUDIT.md finding #2): $storedIdentifier is
     * the Stripe Checkout Session id that was saved on THIS shop order's
     * `payments` row back when start() created it; $submitted is whatever
     * the `session_id` query parameter says on the browser's return from
     * Stripe - i.e. attacker-controlled input, since it arrives via a
     * plain GET redirect with no CSRF protection possible. The only thing
     * this method ever uses to talk to Stripe is $storedIdentifier -
     * $submitted is used *exclusively* to check it matches, never passed
     * to Stripe itself. Without this check, an attacker could pay for a
     * cheap order of their own, get a real/valid Stripe session id back,
     * then replay that real session id against someone else's (or their
     * own more expensive) order number to get it marked paid without
     * paying for it. Any mismatch, or a missing stored identifier, fails
     * closed via CaptureResult::failure() - it never falls back to
     * trusting $submitted.
     */
    public function capture(?string $storedIdentifier, ?string $submitted, float $orderTotal, string $currency): CaptureResult
    {
        // SECURITY (docs/SECURITY_AUDIT.md finding #2): only ever capture
        // using the Stripe Checkout Session id THIS order's payment was
        // created with, never whatever session_id happens to be in the URL.
        if (!$storedIdentifier || $submitted !== $storedIdentifier) {
            return CaptureResult::failure();
        }

        return $this->check($storedIdentifier, $orderTotal, $currency);
    }

    /**
     * Looks up the Checkout Session directly at Stripe (read-only) and
     * decides whether this order has been paid.
     */
    public function check(string $storedIdentifier, float $orderTotal, string $currency): CaptureResult
    {
        $session = HttpClient::json(
            $this->settings->stripeApiBase() . '/v1/checkout/sessions/' . urlencode($storedIdentifier),
            basicAuth: $this->settings->stripeSecretKey() . ':'
        ) ?? [];
        $raw = (string)json_encode($session);
        if (($session['payment_status'] ?? '') !== 'paid') {
            // An order edited after this attempt began needs a new one, since this one asks for the wrong amount.
            $open = ($session['status'] ?? '') === 'open' && abs(($session['amount_total'] ?? 0) / self::unitsPer($currency) - $orderTotal) < 0.01;
            return new CaptureResult(false, $storedIdentifier, $raw, $open ? ($session['url'] ?? null) : null);
        }

        // Paid - but only amount AND currency of this order settle it. A
        // partial payment must never be treated as a full payment.
        $amount = ($session['amount_total'] ?? 0) / self::unitsPer($currency);
        $success = abs($amount - $orderTotal) < 0.01 && strcasecmp((string)($session['currency'] ?? ''), $currency) === 0;
        if (!$success) {
            error_log("Stripe payment $storedIdentifier needs a look: $amount " . ($session['currency'] ?? '?') . ", expected $orderTotal $currency");
        }
        return new CaptureResult($success, $storedIdentifier, $raw, needsReview: !$success);
    }

    public function refund(string $storedIdentifier, float $amount, string $currency, string $key): RefundResult
    {
        $auth = $this->settings->stripeSecretKey() . ':';
        $session = HttpClient::json($this->settings->stripeApiBase() . '/v1/checkout/sessions/' . urlencode($storedIdentifier), basicAuth: $auth);
        if (!is_string($session['payment_intent'] ?? null)) {
            return RefundResult::failed(__('admin.refund.provider_unreachable')); // nothing was asked for yet
        }
        [$status, $data] = HttpClient::request(
            $this->settings->stripeApiBase() . '/v1/refunds',
            ['Idempotency-Key: ' . $key],
            $auth,
            http_build_query(['payment_intent' => $session['payment_intent'], 'amount' => (int)round($amount * self::unitsPer($currency))])
        );
        if ($status >= 200 && $status < 300 && in_array($data['status'] ?? '', ['succeeded', 'pending', 'requires_action'], true)) {
            return RefundResult::completed((string)($data['id'] ?? ''));
        }
        return in_array($data['status'] ?? '', ['failed', 'canceled'], true)
            ? RefundResult::failed((string)($data['failure_reason'] ?? $data['status']))
            : RefundResult::refused($status, (string)($data['error']['message'] ?? ''));
    }
}
