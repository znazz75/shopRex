<?php

namespace ShopRex\Payment;

/** A payment provider that can send money back. */
interface RefundableGateway
{
    /**
     * Asks the provider to send money back to the customer. The answer says whether that worked,
     * failed or is still open.
     *
     * @param string $storedIdentifier The provider's id of the payment, as stored by the shop.
     * @param float  $amount           Amount in the shop's currency
     * @param string $currency         Currency code, e.g. "EUR"
     * @param string $key              The same key again never refunds twice.
     * @return RefundResult
     */
    public function refund(string $storedIdentifier, float $amount, string $currency, string $key): RefundResult;
}
