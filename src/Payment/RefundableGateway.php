<?php

namespace ShopRex\Payment;

/** A payment provider that can send money back. */
interface RefundableGateway
{
    /**
     * @param string $storedIdentifier The provider's id of the payment, as stored by the shop.
     * @param string $key              The same key again never refunds twice.
     */
    public function refund(string $storedIdentifier, float $amount, string $currency, string $key): RefundResult;
}
