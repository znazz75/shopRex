<?php

namespace ShopRex\Payment;

/**
 * Talks to PayPal's real Orders v2 REST API (sandbox by default, live when
 * configured - see PaymentSettings::paypalMode()) to create and later
 * capture a PayPal payment. This is one of the highest-security-sensitivity
 * files in the app: see the SECURITY comment on capture() below and
 * docs/SECURITY_AUDIT.md finding #2 for the exact attack it defends
 * against (a shopper substituting a *different* order number onto their
 * own real, paid PayPal token to get someone else's order marked paid for
 * free).
 *
 * PayPal Orders v2 REST API (sandbox by default).  start() body unchanged;
 * capture() is checkout_process.php's handleCapture() 'paypal' branch
 * plus capturePayPalOrder(), relocated here per the architecture plan
 * ("relocate capture logic into the owning gateway").
 */
final class PayPalGateway implements PaymentGateway, CapturableGateway, RefundableGateway
{
    public function __construct(private readonly PaymentSettings $settings)
    {
    }

    /**
     * Logs in to PayPal as this shop (not as the customer) using the
     * client ID/secret from PaymentSettings, via OAuth2's "client
     * credentials" grant - the standard way a server authenticates itself
     * to PayPal's API before it can create or capture orders. Returns null
     * (rather than throwing) on any failure so callers can fall back to a
     * pending order instead of crashing checkout.
     */
    private function getAccessToken(): ?string
    {
        $data = HttpClient::json(
            $this->settings->paypalApiBase() . '/v1/oauth2/token',
            basicAuth: $this->settings->paypalClientId() . ':' . $this->settings->paypalClientSecret(),
            body: 'grant_type=client_credentials'
        );
        return $data['access_token'] ?? null;
    }

    /**
     * Creates a new PayPal order (PayPal's term, distinct from this shop's
     * own order) for the shop's order total and returns the URL to redirect
     * the shopper to so they can approve payment on PayPal's site. The
     * PayPal order id returned here is what gets saved as this order's
     * `payments.transaction_id` - the value capture() later trusts instead
     * of anything the return URL supplies (see capture()'s security note).
     */
    public function start(array $order, array $items): array
    {
        $token = $this->getAccessToken();
        if (!$token) {
            // Credentials not configured / PayPal unreachable - the order
            // stays open and the customer can try again on its page.
            return ['redirect_url' => null, 'transaction_id' => null, 'status' => 'pending', 'failed' => true];
        }

        $payload = [
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                // reference_id ties PayPal's order back to this shop's order
                // number for PayPal's own records/dashboard - it is NOT what
                // capture() relies on for security (see below).
                'reference_id' => $order['order_number'],
                'amount' => [
                    'currency_code' => getSetting('currency', 'EUR'),
                    // number_format(...,2,'.','') formats the total as a
                    // plain "1234.56" string with a dot decimal separator and
                    // no thousands separator - the exact format PayPal's API
                    // requires, regardless of the site's display locale.
                    'value' => number_format((float)$order['total'], 2, '.', ''),
                ],
            ]],
            'application_context' => [
                // Where PayPal sends the shopper's browser back to after they
                // approve (or cancel) payment on PayPal's site. Note this URL
                // carries the order number as a plain query parameter - see
                // capture()'s docblock for why that alone is never trusted.
                'return_url' => rtrim(SITE_URL, '/') . '/checkout/capture?gateway=paypal&order=' . $order['order_number'] . '&action=capture',
                'cancel_url' => rtrim(SITE_URL, '/') . '/order/' . $order['order_number'] . '?payment=cancelled',
            ],
        ];

        $data = HttpClient::json(
            $this->settings->paypalApiBase() . '/v2/checkout/orders',
            ['Content-Type: application/json', 'Authorization: Bearer ' . $token],
            body: (string)json_encode($payload)
        );
        $approveUrl = $this->approveUrl($data ?? []);

        return [
            'redirect_url'   => $approveUrl,
            'transaction_id' => $data['id'] ?? null,
            'status'         => 'pending',
            'failed'         => $approveUrl === null,
        ];
    }

    /** PayPal's response includes a set of links for different actions; the one with rel "approve" is the page where the shopper approves the payment. */
    private function approveUrl(array $data): ?string
    {
        foreach ($data['links'] ?? [] as $link) {
            if (in_array($link['rel'] ?? '', ['approve', 'payer-action'], true)) {
                return $link['href'];
            }
        }
        return null;
    }

    /**
     * Confirms that money actually changed hands for THIS order and only
     * this order, then hands back the result for CheckoutController/
     * CheckoutService to act on.
     *
     * SECURITY (docs/SECURITY_AUDIT.md finding #2): $storedIdentifier is
     * the PayPal order id that was saved on THIS shop order's `payments`
     * row back when start() created it; $submitted is whatever the
     * `token` query parameter says on the browser's return from PayPal -
     * i.e. attacker-controlled input, since it arrives via a plain GET
     * redirect with no CSRF protection possible. The only thing this
     * method ever uses to talk to PayPal is $storedIdentifier - $submitted
     * is used *exclusively* to check it matches, never passed to PayPal
     * itself. Without this check, an attacker could pay for a cheap order
     * of their own, get a real/valid PayPal token back, then replay that
     * real token against someone else's (or their own more expensive)
     * order number to get it marked paid without paying for it. Any
     * mismatch, or a missing stored identifier, fails closed via
     * CaptureResult::failure() - it never falls back to trusting
     * $submitted.
     */
    public function capture(?string $storedIdentifier, ?string $submitted, float $orderTotal, string $currency): CaptureResult
    {
        // SECURITY (docs/SECURITY_AUDIT.md finding #2): only ever capture
        // using the PayPal order id THIS order's payment was created for -
        // a $submitted token that doesn't match it is ignored, never
        // substituted in.
        if (!$storedIdentifier || $submitted !== $storedIdentifier) {
            return CaptureResult::failure();
        }

        return $this->check($storedIdentifier, $orderTotal, $currency);
    }

    /**
     * Asks PayPal how far this payment has got, and captures it if the
     * customer has approved it. Used on the customer's return as well as
     * later (payment page left open, browser closed too early).
     */
    public function check(string $storedIdentifier, float $orderTotal, string $currency): CaptureResult
    {
        $token = $this->getAccessToken();
        if (!$token) {
            return CaptureResult::failure();
        }
        $data = HttpClient::json(
            $this->settings->paypalApiBase() . '/v2/checkout/orders/' . urlencode($storedIdentifier),
            ['Authorization: Bearer ' . $token]
        ) ?? [];
        $status = $data['status'] ?? '';
        // The order was edited after this attempt began: it asks for the
        // wrong amount, so it is neither continued nor captured.
        $asked = $data['purchase_units'][0]['amount']['value'] ?? null;
        if ($status !== 'COMPLETED' && (!is_numeric($asked) || abs((float)$asked - $orderTotal) >= 0.01)) {
            return new CaptureResult(false, $storedIdentifier, (string)json_encode($data));
        }
        if (in_array($status, ['CREATED', 'PAYER_ACTION_REQUIRED'], true)) {
            return new CaptureResult(false, $storedIdentifier, (string)json_encode($data), $this->approveUrl($data));
        }
        if ($status === 'APPROVED') {
            $data = $this->capturePayPalOrder($storedIdentifier, $token);
        }
        if (($data['status'] ?? '') !== 'COMPLETED') {
            return new CaptureResult(false, $storedIdentifier, (string)json_encode($data));
        }

        // PayPal says the order is completed. It only counts as paid if the
        // money itself has arrived (a capture can still be "PENDING", e.g.
        // while PayPal reviews it) and amount and currency are exactly the
        // ones of this order - a partial or foreign-currency payment must
        // never be treated as a full payment.
        $capture = $data['purchase_units'][0]['payments']['captures'][0] ?? [];
        $amount = $capture['amount']['value'] ?? null;
        $matches = is_numeric($amount)
            && abs((float)$amount - $orderTotal) < 0.01
            && strcasecmp((string)($capture['amount']['currency_code'] ?? ''), $currency) === 0;
        $success = $matches && ($capture['status'] ?? '') === 'COMPLETED';
        if (!$success) {
            error_log("PayPal payment $storedIdentifier needs a look: " . ($capture['status'] ?? '?') . ' ' . json_encode($capture['amount'] ?? null) . ", expected $orderTotal $currency");
        }
        return new CaptureResult($success, $storedIdentifier, (string)json_encode($data), needsReview: !$success);
    }

    /**
     * The actual PayPal API call that finalizes ("captures") a
     * previously-approved order and moves the money. Kept private/internal
     * because it must only ever get the identifier stored for this
     * order (see capture()), never unchecked user input.
     */
    private function capturePayPalOrder(string $paypalOrderId, string $token): array
    {
        return HttpClient::json(
            $this->settings->paypalApiBase() . '/v2/checkout/orders/' . urlencode($paypalOrderId) . '/capture',
            // The request id makes PayPal treat a repeated call as the same one.
            ['Content-Type: application/json', 'Authorization: Bearer ' . $token, 'PayPal-Request-Id: capture-' . $paypalOrderId],
            body: '{}'
        ) ?? [];
    }

    public function refund(string $storedIdentifier, float $amount, string $currency, string $key): RefundResult
    {
        $token = $this->getAccessToken();
        $headers = ['Content-Type: application/json', 'Authorization: Bearer ' . $token];
        $order = $token ? HttpClient::json($this->settings->paypalApiBase() . '/v2/checkout/orders/' . urlencode($storedIdentifier), $headers) : null;
        $capture = $order['purchase_units'][0]['payments']['captures'][0]['id'] ?? null;
        if (!$capture) {
            return RefundResult::failed(__('admin.refund.provider_unreachable')); // nothing was asked for yet
        }
        [$status, $data] = HttpClient::request(
            $this->settings->paypalApiBase() . '/v2/payments/captures/' . urlencode($capture) . '/refund',
            [...$headers, 'PayPal-Request-Id: ' . $key, 'Prefer: return=representation'],
            body: (string)json_encode(['amount' => ['value' => number_format($amount, 2, '.', ''), 'currency_code' => $currency]])
        );
        // PENDING is accepted too: PayPal pays it out once the seller's balance allows
        if ($status >= 200 && $status < 300 && in_array($data['status'] ?? '', ['COMPLETED', 'PENDING'], true)) {
            return RefundResult::completed((string)($data['id'] ?? ''));
        }
        return in_array($data['status'] ?? '', ['FAILED', 'CANCELLED'], true)
            ? RefundResult::failed((string)$data['status'])
            : RefundResult::refused($status, (string)($data['details'][0]['description'] ?? $data['message'] ?? ''));
    }
}
