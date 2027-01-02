<?php

namespace ShopRex\Services;

/**
 * Thrown by CheckoutService when the order can't be placed: show the message
 * and send the customer back. $redirectPath is
 * where the controller should send the customer back to.
 */
final class CheckoutException extends \RuntimeException
{
    /**
     * $message becomes the flash-error text shown to the customer; $redirectPath
     * is which page the controller sends them back to (e.g. back to the cart if
     * stock ran out, or back to checkout if a required field was missing).
     *
     * @param string $message      Text for the customer, already translated
     * @param string $redirectPath Page to go back to
     */
    public function __construct(
        string $message,
        /**
         * Where to redirect the browser after catching this exception - defaults
         * to the checkout page itself since most failures happen there.
         *
         * @var string
         */
        public readonly string $redirectPath = '/checkout',
    ) {
        parent::__construct($message);
    }
}
