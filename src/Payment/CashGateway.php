<?php

namespace ShopRex\Payment;

/**
 * Cash, either when the customer fetches the goods or when the parcel arrives.
 * No provider is involved: the order stays unpaid until somebody in the shop
 * has the money and sets it to "paid" in the back office.
 */
final class CashGateway implements PaymentGateway
{
    /**
     * Nothing to start: the order simply stays open until the money has been counted.
     *
     * @param array<string, mixed>             $order The order
     * @param array<int, array<string, mixed>> $items The items of the order
     * @return array{redirect_url: string|null, transaction_id: string|null, status: string}
     */
    public function start(array $order, array $items): array
    {
        return ['redirect_url' => null, 'transaction_id' => null, 'status' => 'pending'];
    }
}
