<?php

namespace ShopRex\Payment;

/**
 * Second, optional contract - on top of PaymentGateway::start() - for
 * gateways where "the customer paid" is a separate step that happens later,
 * after they've been redirected away to PayPal/Stripe and back. It's kept
 * as its own interface (rather than folded into PaymentGateway) precisely
 * because it doesn't apply to every gateway: implemented only by the two
 * redirect-based gateways (PayPal, Stripe credit card) - BankTransferGateway/
 * InvoiceGateway/TestGateway never redirect out, so there's nothing to
 * capture, and PHP interfaces let CheckoutController check
 * `instanceof CapturableGateway` instead of every gateway needing a no-op
 * method.
 *
 * SECURITY (docs/SECURITY_AUDIT.md finding #2): $identifier must come from
 * the payment_attempts table and belong to the order in question, never
 * straight from a URL. Otherwise anyone could pay for a cheap order of their
 * own and then use that real payment id to have another order marked paid.
 * Services\CheckoutService sees to that.
 */
interface CapturableGateway
{
    /**
     * Asks the provider how far a payment this shop started has got. It is
     * only reported as a success if exactly $orderTotal has been paid.
     *
     * @param string $identifier The provider's id of the payment
     * @param float  $orderTotal Amount the order costs
     * @param string $currency   Currency code, e.g. "EUR"
     * @param bool   $capture    Take the money if the customer has agreed to the payment but the shop has to
     *                           collect it (PayPal). False for an order that is cancelled or paid already.
     * @return CaptureResult
     */
    public function check(string $identifier, float $orderTotal, string $currency, bool $capture = true): CaptureResult;

    /**
     * This payment is no longer wanted (order cancelled, changed or paid otherwise): makes sure that
     * its payment page can't be used any more.
     *
     * @param string $identifier The provider's id of the payment
     * @return void
     */
    public function close(string $identifier): void;
}
