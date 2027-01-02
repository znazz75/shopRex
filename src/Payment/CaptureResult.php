<?php

namespace ShopRex\Payment;

/**
 * Result of a CapturableGateway::capture() call - what
 * Services\CheckoutService::handleCapture() uses to decide whether to call
 * Models\Order::markPaid(). Exists as its own small value object (rather
 * than a raw array) so callers get typed, named fields instead of having to
 * remember array keys for something this security-sensitive.
 */
final class CaptureResult
{
    /**
     * Fills in the answer. It can't be changed afterwards ("readonly"), so nobody can turn a failed
     * payment into a paid one by mistake.
     *
     * @param bool        $success       Whether it worked
     * @param string|null $transactionId The provider's id of the payment, if there is one
     * @param string      $rawResponse   The provider's answer as it came
     * @param string|null $continueUrl   Page on which the customer can go on paying, null if there is none
     * @param bool        $needsReview   Whether somebody has to look at it
     * @param bool        $processing    Whether the customer has paid and the bank needs some days
     */
    public function __construct(
        // True only when the gateway confirmed the payment completed AND the
        // captured amount matched the order total - see PayPalGateway/
        // StripeGateway::capture() for the actual check.
        public readonly bool $success,
        // The gateway's transaction/session id, for storing on the order's
        // payments row as a paper trail; null when capture failed.
        public readonly ?string $transactionId,
        // The raw JSON response from the gateway, kept as-is (not parsed)
        // for logging/debugging a disputed or failed payment later.
        public readonly string $rawResponse,
        /**
         * Set while the customer hasn't paid yet but still can: the
         * provider's payment page for this very attempt.
         *
         * @var string|null
         */
        public readonly ?string $continueUrl = null,
        /**
         * Money moved, but it isn't (yet) the expected amount. Somebody has
         * to look at it, and the customer must not be asked to pay again.
         *
         * @var bool
         */
        public readonly bool $needsReview = false,
        /**
         * The customer has done their part, but the bank needs some days, as with a direct debit.
         * It may still fail.
         *
         * @var bool
         */
        public readonly bool $processing = false,
    ) {
    }

    /**
     * Shorthand for "capture did not succeed" - used whenever the identifier check fails or the
     * gateway call itself doesn't confirm payment, so callers don't need to hand-build a failed
     * CaptureResult inline.
     *
     * @return self
     */
    public static function failure(): self
    {
        return new self(false, null, '');
    }
}
