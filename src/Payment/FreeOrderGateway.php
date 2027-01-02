<?php

namespace ShopRex\Payment;

/** For orders that cost nothing (e.g. 100 % discount, free shipping): there is nothing to pay, and PayPal and Stripe refuse an amount of 0.00. */
final class FreeOrderGateway implements PaymentGateway
{
    /** Nothing has to be paid, so the payment is complete right away. */
    public function start(array $order, array $items): array
    {
        return ['redirect_url' => null, 'transaction_id' => null, 'status' => 'completed'];
    }
}
