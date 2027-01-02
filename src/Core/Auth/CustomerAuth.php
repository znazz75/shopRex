<?php

namespace ShopRex\Core\Auth;

use ShopRex\Core\Shop;

/**
 * Static for the same reason as AdminAuth - the
 * whole app already treats $_SESSION and the DB connection as ambient.
 *
 * In plain terms: this is the storefront equivalent of AdminAuth - it
 * answers "which customer (if any) is logged in on this browsing session?"
 * It's deliberately much simpler than AdminAuth because customers don't
 * have roles/capabilities, just "logged in" or "not logged in".
 */
final class CustomerAuth
{
    /**
     * Memoized result of the currently-logged-in customer's DB row lookup (see $lookedUp) - null both
     * before the lookup has run and when nobody is logged in.
     *
     * @var array<string, mixed>|null
     */
    private static ?array $cachedCustomer = null;

    /**
     * Whether current() has already queried the database this request - avoids re-querying the
     * customers table on every call within the same request.
     *
     * @var bool
     */
    private static bool $lookedUp = false;

    /**
     * Returns the logged-in customer's full DB row (as an array), or null if
     * nobody is logged in. Memoized per request just like
     * AdminAuth::current() - see that method's comment for why.
     *
     * @return array<string, mixed>|null
     */
    public static function current(): ?array
    {
        if (empty($_SESSION['customer_id'])) {
            return null;
        }
        if (!self::$lookedUp) {
            // status = 'active': blocking a customer also ends their running sessions.
            $stmt = \ShopRex\Core\Database::getConnection()->prepare("SELECT * FROM customers WHERE id = ? AND shop_id = " . \ShopRex\Core\Shop::id() . " AND status = 'active'");
            $stmt->execute([$_SESSION['customer_id']]);
            $customer = $stmt->fetch() ?: null;
            if ($customer && !hash_equals(self::fingerprint($customer), (string)($_SESSION['customer_key'] ?? ''))) {
                $customer = null; // the password was changed since this sign-in
            }
            self::$cachedCustomer = $customer;
            self::$lookedUp = true;
        }
        return self::$cachedCustomer;
    }

    /**
     * Signs a customer in (row from the customers table) - the only place that writes these session values.
     *
     * @param array<string, mixed> $customer Row from the customers table
     * @return void
     */
    public static function login(array $customer): void
    {
        $_SESSION['customer_id'] = (int)$customer['id'];
        $_SESSION['customer_key'] = self::fingerprint($customer);
        self::forget();
    }

    /**
     * Signs the customer out. Only these keys are removed, the cart in the session stays.
     *
     * @return void
     */
    public static function logout(): void
    {
        unset($_SESSION['customer_id'], $_SESSION['customer_key']);
        self::forget();
    }

    /**
     * Changes with the password, so a new password signs out every other device.
     *
     * @param array<string, mixed> $customer Row from the customers table
     * @return string
     */
    private static function fingerprint(array $customer): string
    {
        return hash('sha256', 'customer|' . $customer['id'] . '|' . $customer['password_hash']);
    }

    /**
     * Convenience boolean form of current() for places that only need to know "is someone logged in", not who.
     *
     * @return bool
     */
    public static function check(): bool
    {
        return self::current() !== null;
    }

    /**
     * Reset the per-request memoized lookup - call right after login/logout so a later current() call
     * in the same request re-queries instead of returning a stale result.
     *
     * @return void
     */
    public static function forget(): void
    {
        self::$cachedCustomer = null;
        self::$lookedUp = false;
    }
}
