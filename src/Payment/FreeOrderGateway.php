<?php

namespace ShopRex\Payment;

/** For orders that cost nothing (e.g. 100 % discount, free shipping): there is nothing to pay, and PayPal and Stripe refuse an amount of 0.00. */
final class FreeOrderGateway implements PaymentGateway
{
    /**
     * Nothing has to be paid, so the payment is complete right away.
     *
     * @param array<string, mixed>             $order The order
     * @param array<int, array<string, mixed>> $items The items of the order
     * @return array{redirect_url: string|null, transaction_id: string|null, status: string}
     */
    public function start(array $order, array $items): array
    {
        return ['redirect_url' => null, 'transaction_id' => null, 'status' => 'completed'];
    }
}
