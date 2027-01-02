<?php

namespace ShopRex\Payment;

/**
 * Turns a payment method's string name (as stored on an order / submitted
 * from the checkout form) into the actual gateway object that knows how to
 * process it. Exists so the rest of the app (Services\CheckoutService) only
 * has to know the string identifier for a payment method, not which
 * concrete class implements it or how to construct it (PayPal/Stripe
 * need PaymentSettings injected, the others don't) - classic factory
 * pattern.  
 */
final class PaymentGatewayFactory
{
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
     * Maps a payment method identifier to a freshly-constructed gateway
     * instance implementing PaymentGateway. Throws on an unrecognized
     * method rather than silently picking a default, so a typo'd or
     * tampered-with payment method string fails loudly instead of quietly
     * routing to the wrong gateway.
     *
     * @param string $method Payment method, e.g. "paypal"
     * @return PaymentGateway
     * @throws \InvalidArgumentException
     */
    public function make(string $method): PaymentGateway
    {
        return match (PaymentMethods::provider($method) ?? $method) {
            'paypal'                             => new PayPalGateway($this->settings),
            'stripe'                             => new StripeGateway($this->settings),
            'bank_transfer'                      => new BankTransferGateway(),
            'invoice'                            => new InvoiceGateway(),
            'cash_on_pickup', 'cash_on_delivery' => new CashGateway(),
            default                              => throw new \InvalidArgumentException('Unknown payment method: ' . $method),
        };
    }
}
