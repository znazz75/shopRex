<?php

namespace ShopRex\Payment;

/**
 * The one list of all payment methods the shop knows. Checkout, settings,
 * command line, refunds and the back office all read it, so a new method only
 * has to be added here (plus its texts in lang/ and, for a new provider, a
 * gateway in PaymentGatewayFactory).
 */
final class PaymentMethods
{
    /**
     * Name as stored in orders.payment_method => what the shop has to know:
     *
     * - icon:       Bootstrap icon
     * - provider:   who carries out the payment ("paypal" or "stripe"); missing if it happens outside
     *               the shop, as with a bank transfer
     * - stripe:     what Stripe calls this method
     * - currencies: currencies in which the provider offers it; missing if there is no such limit
     * - default:    whether a shop offers it before anybody has changed the settings
     *
     * Apple Pay and Google Pay aren't listed: Stripe shows them by itself together with the
     * credit card, on devices that can use them.
     *
     * @var array<string, array{icon: string, provider?: string, stripe?: string, currencies?: string[], default?: bool}>
     */
    public const ALL = [
        'bank_transfer'    => ['icon' => 'bi-bank', 'default' => true],
        'paypal'           => ['icon' => 'bi-paypal', 'provider' => 'paypal', 'default' => true, 'currencies' => ['AUD', 'BRL', 'CAD', 'CHF', 'CZK', 'DKK', 'EUR', 'GBP', 'HKD', 'HUF', 'ILS', 'JPY', 'MXN', 'MYR', 'NOK', 'NZD', 'PHP', 'PLN', 'SEK', 'SGD', 'THB', 'TWD', 'USD']],
        'credit_card'      => ['icon' => 'bi-credit-card', 'provider' => 'stripe', 'stripe' => 'card', 'default' => true],
        'klarna'           => ['icon' => 'bi-bag-check', 'provider' => 'stripe', 'stripe' => 'klarna', 'currencies' => ['EUR', 'GBP', 'CHF', 'USD', 'DKK', 'NOK', 'SEK', 'PLN', 'CZK', 'RON', 'CAD', 'AUD', 'NZD']],
        'sepa_debit'       => ['icon' => 'bi-arrow-left-right', 'provider' => 'stripe', 'stripe' => 'sepa_debit', 'currencies' => ['EUR']],
        'amazon_pay'       => ['icon' => 'bi-amazon', 'provider' => 'stripe', 'stripe' => 'amazon_pay', 'currencies' => ['EUR', 'GBP', 'CHF', 'USD', 'DKK', 'NOK', 'SEK', 'AUD', 'NZD', 'HKD', 'JPY', 'ZAR']],
        'eps'              => ['icon' => 'bi-bank2', 'provider' => 'stripe', 'stripe' => 'eps', 'currencies' => ['EUR']],
        'bancontact'       => ['icon' => 'bi-credit-card-2-front', 'provider' => 'stripe', 'stripe' => 'bancontact', 'currencies' => ['EUR']],
        'ideal'            => ['icon' => 'bi-bank2', 'provider' => 'stripe', 'stripe' => 'ideal', 'currencies' => ['EUR']],
        'p24'              => ['icon' => 'bi-bank2', 'provider' => 'stripe', 'stripe' => 'p24', 'currencies' => ['EUR', 'PLN']],
        'twint'            => ['icon' => 'bi-phone', 'provider' => 'stripe', 'stripe' => 'twint', 'currencies' => ['CHF']],
        'cash_on_pickup'   => ['icon' => 'bi-shop'],
        'cash_on_delivery' => ['icon' => 'bi-cash-coin'],
        'invoice'          => ['icon' => 'bi-receipt'],
    ];

    /** Paid later without a provider: the shop may have to remind the customer. */
    public const REMINDABLE = ['bank_transfer', 'invoice'];

    /**
     * Who carries out this payment. Used to find the gateway, and to recognise which of the shop's
     * orders a provider's message can be about.
     *
     * @param string $method Payment method, e.g. "klarna"
     * @return string|null "paypal", "stripe" or null if no provider is involved
     */
    public static function provider(string $method): ?string
    {
        return self::ALL[$method]['provider'] ?? null;
    }

    /**
     * Whether the customer pays on a provider's page. Only then can the shop ask whether the money
     * has arrived, and send it back by itself.
     *
     * @param string $method Payment method, e.g. "klarna"
     * @return bool
     */
    public static function isOnline(string $method): bool
    {
        return self::provider($method) !== null;
    }

    /**
     * All methods that are paid on a provider's page, for database queries.
     *
     * @return string[]
     */
    public static function online(): array
    {
        return array_keys(array_filter(self::ALL, fn ($method) => isset($method['provider'])));
    }

    /**
     * The methods that can be switched on and off in the settings. Buying on invoice isn't among
     * them: it is allowed for each customer separately.
     *
     * @return array<string, string> Name of the setting => payment method
     */
    public static function switches(): array
    {
        $switches = [];
        foreach (array_diff(array_keys(self::ALL), ['invoice']) as $method) {
            $switches["payment_method_{$method}_enabled"] = $method;
        }
        return $switches;
    }

    /**
     * Whether the provider offers this method in a currency. Somebody who pays in francs, for
     * example, can't use a SEPA direct debit.
     *
     * @param string $method   Payment method, e.g. "sepa_debit"
     * @param string $currency Currency code, e.g. "EUR"
     * @return bool
     */
    public static function supports(string $method, string $currency): bool
    {
        $currencies = self::ALL[$method]['currencies'] ?? null;
        return $currencies === null || in_array(strtoupper($currency), $currencies, true);
    }

    /**
     * Whether a payment method goes together with the way the goods get to the customer. Cash in the
     * shop needs somebody who comes to fetch the goods, cash on delivery needs a parcel.
     *
     * @param string    $method   Payment method, e.g. "cash_on_pickup"
     * @param bool|null $isPickup Whether the customer fetches the goods, null if nothing is sent
     *                            (downloads)
     * @return bool
     */
    public static function fitsDelivery(string $method, ?bool $isPickup): bool
    {
        return match ($method) {
            'cash_on_pickup'   => $isPickup === true,
            'cash_on_delivery' => $isPickup === false,
            default            => true,
        };
    }
}
