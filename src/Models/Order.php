<?php

namespace ShopRex\Models;

use ShopRex\Core\Shop;
use ShopRex\Core\Model;
use ShopRex\Payment\PaymentMethods;

/**
 * A real, typed order object.
 */
class Order extends Model
{
    /** @var string */
    protected static string $table = 'orders';

    /** Carriers to choose from: name and address of their tracking page. */
    public const CARRIERS = [
        'dhl'    => ['DHL', 'https://www.dhl.de/de/privatkunden/pakete-empfangen/verfolgen.html?piececode=%s'],
        'dpd'    => ['DPD', 'https://tracking.dpd.de/status/de_DE/parcel/%s'],
        'gls'    => ['GLS', 'https://gls-group.eu/DE/de/paketverfolgung?match=%s'],
        'hermes' => ['Hermes', 'https://www.myhermes.de/empfangen/sendungsverfolgung/sendungsinformation/#%s'],
        'ups'    => ['UPS', 'https://www.ups.com/track?tracknum=%s'],
        'fedex'  => ['FedEx', 'https://www.fedex.com/fedextrack/?trknbr=%s'],
        'post'   => ['La Poste', 'https://www.laposte.fr/outils/suivre-vos-envois?code=%s'],
    ];

    /**
     * Parcel number with a link to the carrier, as HTML; '' without a number.
     *
     * @param string|null $carrier Name of the parcel service
     * @param string|null $number  Number of the parcel
     * @return string
     */
    public static function trackingHtml(?string $carrier, ?string $number): string
    {
        if (!$number) {
            return '';
        }
        $known = self::CARRIERS[$carrier ?? ''] ?? null;
        return $known
            ? e($known[0]) . ' <a href="' . e(sprintf($known[1], rawurlencode($number))) . '">' . e($number) . '</a>'
            : e($number);
    }

    /**
     * The shop it was placed in.
     *
     * @var int
     */
    public int $shopId = 0;
    /**
     * Human-facing, hard-to-guess order identifier (e.g. "SR20260815-A1B2C3")
     * - see Services\CheckoutService::generateOrderNumber(). This, not the
     * numeric id, is what's used in URLs/emails.
     *
     * @var string
     */
    public string $orderNumber = '';
    /**
     * Set for a logged-in customer's order; null for a guest checkout (see
     * $guestEmail below for how a guest is still identified).
     *
     * @var int|null
     */
    public ?int $customerId = null;
    /**
     * Email address for a guest order (no customer account) - null when
     * $customerId is set, since a logged-in customer's email comes from
     * their account instead.
     *
     * @var string|null
     */
    public ?string $guestEmail = null;
    /**
     * Fulfillment workflow state (e.g. pending/processing/shipped/...) -
     * distinct from $paymentStatus below, which tracks money, not shipping.
     *
     * @var string
     */
    public string $status = 'pending';
    /**
     * Which payment method was used - one of Payment\PaymentMethods::ALL.
     *
     * @var string
     */
    public string $paymentMethod = '';
    /**
     * Whether payment has actually been received - starts 'pending', flips
     * to 'paid' via markPaid() once a gateway confirms/captures it.
     *
     * @var string
     */
    public string $paymentStatus = 'pending';
    /**
     * True for an order placed by an Admin -> Customers -> Test User account
     * - see claude_architecture.md: never decrements real stock, excluded from finance reports.
     *
     * @var bool
     */
    public bool $isTestOrder = false;
    /**
     * The language the customer was browsing in when they checked out -
     * used so the invoice/confirmation email are generated in that language
     * even if the site's default language later changes.
     *
     * @var string
     */
    public string $language = 'en';
    // Sum of all line items' totals, before discount and shipping. All amounts of an order include tax.
    /** @var float */
    public float $subtotal = 0.0;
    /**
     * What all amounts are in, e.g. "CHF"; empty means the shop's own currency.
     *
     * @var string
     */
    public string $currency = '';
    /**
     * How much of it one unit of the shop's own currency was worth when the order was placed.
     *
     * @var float
     */
    public float $exchangeRate = 1.0;
    /**
     * Whether the buyer saw prices without tax. The amounts here include it all the same.
     *
     * @var bool
     */
    public bool $showsNet = false;
    /**
     * Which tax applied, see Services\Market::taxTreatment().
     *
     * @var string
     */
    public string $taxTreatment = 'home';
    /** @var string|null */
    public ?string $company = null;
    /** @var string|null */
    public ?string $vatId = null;
    /** @var string|null */
    public ?string $buyerReference = null;
    /** @var string|null */
    public ?string $shippingCountryCode = null;
    /** @var float */
    public float $shippingCost = 0.0;
    /** @var int|null */
    public ?int $shippingMethodId = null;
    /**
     * Snapshot of the shipping method's NAME at order time - stored
     * separately from shippingMethodId so the order still shows a sensible
     * method name even if that shipping method is later renamed or deleted.
     *
     * @var string|null
     */
    public ?string $shippingMethodName = null;
    // The coupon as it was when the order was placed - see Services\Coupons.
    /** @var string|null */
    public ?string $couponCode = null;
    /** @var string|null */
    public ?string $couponType = null;
    /** @var float */
    public float $couponValue = 0.0;
    /** @var float */
    public float $discountTotal = 0.0; // net
    /** @var float */
    public float $taxTotal = 0.0;
    // Grand total actually charged: subtotal - discountTotal + shippingCost.
    /** @var float */
    public float $total = 0.0;
    /** @var string|null */
    public ?string $shippingName = null;
    /** @var string|null */
    public ?string $shippingAddress1 = null;
    /** @var string|null */
    public ?string $shippingAddress2 = null;
    /** @var string|null */
    public ?string $shippingCity = null;
    /** @var string|null */
    public ?string $shippingState = null;
    /** @var string|null */
    public ?string $shippingPostalCode = null;
    /** @var string|null */
    public ?string $shippingCountry = null;
    // Whether the billing address fields below should be ignored in favor
    // of the shipping address - true is the common case (same address for
    // both); the billing_* fields only matter when this is false.
    /** @var bool */
    public bool $billingSameAsShipping = true;
    /** @var string|null */
    public ?string $billingName = null;
    /** @var string|null */
    public ?string $billingAddress1 = null;
    /** @var string|null */
    public ?string $billingAddress2 = null;
    /** @var string|null */
    public ?string $billingCity = null;
    /** @var string|null */
    public ?string $billingState = null;
    /** @var string|null */
    public ?string $billingPostalCode = null;
    /** @var string|null */
    public ?string $billingCountry = null;
    /**
     * Notes the customer left at checkout (e.g. delivery instructions).
     *
     * @var string|null
     */
    public ?string $customerNotes = null;
    /**
     * Internal notes an admin can add - never shown to the customer.
     *
     * @var string|null
     */
    public ?string $adminNotes = null;
    /**
     * Stamped the first time an admin transitions this order to
     * 'shipped'; used by WithdrawalRequest::calculateDeadline().
     *
     * @var string|null
     */
    public ?string $shippedAt = null;
    // Money arrived that doesn't fit the order, and nobody has dealt with it yet - see sql/schema.sql
    /** @var string|null */
    public ?string $paymentProblem = null;
    /**
     * Since when the bank has been working on a payment the customer has already made (direct debit).
     *
     * @var string|null
     */
    public ?string $paymentProcessingAt = null;
    /** @var string|null */
    public ?string $trackingCarrier = null;
    /** @var string|null */
    public ?string $trackingNumber = null;
    // Digital products - see Services\Downloads and the comment in sql/schema.sql
    /** @var string|null */
    public ?string $downloadConsentAt = null;
    /**
     * The version of the terms the customer has agreed to, see Services\Terms.
     *
     * @var int|null
     */
    public ?int $termsVersionId = null;
    /** @var string|null */
    public ?string $downloadsReleasedAt = null;
    /** @var string|null */
    public ?string $downloadsUntil = null;
    /** @var string|null */
    public ?string $downloadToken = null;
    /** @var string|null */
    public ?string $createdAt = null;
    /** @var string|null */
    public ?string $updatedAt = null;

    /**
     * Not a real column - joined in via COALESCE(c.email, o.guest_email),
     * same as fetchOrderByNumber()'s original query.
     *
     * @var string|null
     */
    public ?string $customerEmail = null;

    /**
     * The same for visitors: an order of another shop doesn't exist for them.
     *
     * @param string $orderNumber Number of the order
     * @return self|null
     */
    public static function inShop(string $orderNumber): ?self
    {
        $order = self::findByNumber($orderNumber);
        return $order && $order->shopId === Shop::id() ? $order : null;
    }

    /**
     * Looks up an order by its human-facing order number (not the numeric id) - this is how every
     * URL/email/confirmation page finds "the order", since the order number is the only order
     * identifier ever exposed outside the database.
     *
     * @param string $orderNumber Number of the order
     * @return self|null
     */
    public static function findByNumber(string $orderNumber): ?self
    {
        $stmt = static::pdo()->prepare(
            "SELECT o.*, COALESCE(c.email, o.guest_email) AS customer_email
             FROM orders o LEFT JOIN customers c ON c.id = o.customer_id
             WHERE o.order_number = ?"
        );
        $stmt->execute([$orderNumber]);
        $row = $stmt->fetch();
        return $row ? (new self())->fill($row) : null;
    }

    /**
     * The articles of this order as they were when it was placed. Name and price are copies, so
     * they stay the same when the product changes.
     *
     * @return array<int, array<string, mixed>> Every line item (product, quantity, price snapshot) belonging to
     *     this order - fetched fresh from order_items rather than cached on the object, since callers usually only
     *     need this once per request.
     */
    public function items(): array
    {
        $stmt = static::pdo()->prepare('SELECT * FROM order_items WHERE order_id = ?');
        $stmt->execute([$this->id]);
        return $stmt->fetchAll();
    }

    /**
     * Whether the customer can (still) pay this order with PayPal or by card.
     *
     * @return bool
     */
    public function canPayOnline(): bool
    {
        return PaymentMethods::isOnline($this->paymentMethod) && $this->paymentProcessingAt === null
            && in_array($this->paymentStatus, ['pending', 'failed'], true)
            && $this->status !== 'cancelled' && !$this->isTestOrder && $this->total > 0;
    }

    /**
     * Who may see an order in the shop: its customer, or the session that
     * just placed it (guest checkout). Staff use the back office. Order numbers alone are not a secret worth trusting (only
     * ~24 bits of randomness with a predictable date prefix) - see
     * docs/SECURITY_AUDIT.md finding #4.
     *
     * @param array<string, mixed>|null $customer                Row from the customers table
     * @param bool                      $isJustPlacedThisSession Whether this visitor placed it a moment ago
     * @return bool
     */
    public function isAccessibleBy(?array $customer, bool $isJustPlacedThisSession): bool
    {
        // "Owns" this order only if BOTH a customer is logged in AND this
        // order actually has a customer_id (not a guest order) AND the two
        // ids match - a logged-in customer viewing someone else's order
        // number, or anyone viewing a guest order they don't own, fails this.
        $isOwner = $customer && $this->customerId !== null && (int)$this->customerId === (int)$customer['id'];
        // Either one is enough: the actual owner, or -
        // the guest-checkout case - the same browser session that placed
        // this exact order moments ago (see class docblock: order numbers
        // alone aren't secret enough to trust as the only gate).
        return (bool)$isOwner || $isJustPlacedThisSession;
    }

    /**
     * What the finance ledger currently says this order brought in.
     *
     * @param int  $orderId Id of the order
     * @param \PDO $pdo     Connection to the database
     * @return float
     */
    public static function booked(int $orderId, \PDO $pdo): float
    {
        $stmt = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM transactions WHERE order_id = ?');
        $stmt->execute([$orderId]);
        return round((float)$stmt->fetchColumn(), 2);
    }

    /**
     * Idempotent: books nothing if the order is already paid
     * (see docs/SECURITY_AUDIT.md finding #3): a gateway return
     * URL can legitimately be hit more than once (browser back/forward, a
     * retried request), so without this guard every extra hit would
     * insert another "sale" row into the transactions ledger for the same
     * payment, double-counting revenue.
     *
     * @param string|null $transactionId   The provider's id of the payment, if there is one
     * @param string      $gatewayResponse The provider's answer, kept as proof
     * @param \PDO        $pdo             Connection to the database
     * @return void
     */
    public function markPaid(?string $transactionId, string $gatewayResponse, \PDO $pdo): void
    {
        // THE idempotency guard: if this order is already marked paid,
        // do nothing and return immediately. Without this, re-hitting a
        // gateway return URL (browser back/forward, a retried request, or
        // even a deliberate replay) would re-run everything below and
        // insert ANOTHER "sale" row into the transactions ledger for the
        // same payment every time - see docs/SECURITY_AUDIT.md finding #3.
        //
        // The in-memory check alone only catches SEQUENTIAL repeats (the
        // common case - browser back/forward, a reloaded return-URL page):
        // two genuinely concurrent capture requests for the same order
        // (e.g. two tabs, or a double-submitted return-URL hit while the
        // gateway API call is still in flight) could both read this object
        // as not-yet-paid before either one writes. The UPDATE's own
        // "AND payment_status != 'paid'" condition plus the rowCount()
        // check below is what actually closes that: it's atomic per-row in
        // MySQL/InnoDB, so whichever request's UPDATE runs second sees the
        // row already paid and simply matches zero rows.
        if ($this->paymentStatus === 'paid') {
            return;
        }

        $ownTransaction = !$pdo->inTransaction();
        if ($ownTransaction) {
            $pdo->beginTransaction();
        }
        try {
            $this->recordPayment($transactionId, $gatewayResponse, $pdo);
            if ($ownTransaction) {
                $pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($ownTransaction) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Marks the order as paid and stores the payment. Safe to call twice: PayPal
     * and Stripe report a payment both through the returning customer and through
     * a webhook, often at the same moment.
     *
     * @param string|null $transactionId   The provider's id of the payment, if there is one
     * @param string      $gatewayResponse The provider's answer, kept as proof
     * @param \PDO        $pdo             Connection to the database
     * @return void
     */
    private function recordPayment(?string $transactionId, string $gatewayResponse, \PDO $pdo): void
    {
        // Only a new order moves on to "processing". One that is already
        // shipped stays shipped, and a cancelled one stays cancelled: its
        // goods are back in stock and may have been sold to somebody else.
        $stmt = $pdo->prepare('UPDATE orders SET status = IF(status = "pending", "processing", status), payment_status = "paid", payment_processing_at = NULL, payment_problem = IF(payment_problem IN ("amount", "failed"), NULL, payment_problem) WHERE id = ? AND payment_status != "paid"');
        $stmt->execute([$this->id]);
        $lostRace = $stmt->rowCount() === 0;
        $statusStmt = $pdo->prepare('SELECT status, total FROM orders WHERE id = ?');
        $statusStmt->execute([$this->id]);
        // Keeps this in-memory object's fields in sync with the database, so
        // the caller can use them without re-fetching.
        $now = $statusStmt->fetch();
        $this->status = (string)$now['status'];
        $this->paymentStatus = 'paid';
        if ($lostRace) {
            // Another concurrent call is already writing (or has written)
            // the payments/transactions rows below, so this call must not
            // write them a second time.
            return;
        }
        // $this->total is what the provider confirmed. If the order was edited
        // while it was asked, the order's total is another one by now.
        $paid = (float)$this->total;
        $this->total = (float)$now['total'];
        // COALESCE(?, transaction_id) keeps the existing transaction_id if
        // this call didn't provide a new one (e.g. a gateway path that
        // confirms payment without returning a fresh id), rather than
        // overwriting a real id with NULL.
        $pdo->prepare(
            'UPDATE payments SET status = "completed", amount = ?, transaction_id = COALESCE(?, transaction_id), gateway_response = ? WHERE order_id = ?'
        )->execute([$paid, $transactionId, $gatewayResponse, $this->id]);

        // Test orders never touch the financial ledger.
        if (!$this->isTestOrder) {
            $pdo->prepare('INSERT INTO transactions (order_id, type, amount, note) VALUES (?, "sale", ?, "finance.note.payment_captured")')
                ->execute([$this->id, $paid]);
            if (abs($this->total - $paid) >= 0.01) {
                $pdo->prepare('INSERT INTO transactions (order_id, type, amount, note) VALUES (?, "adjustment", ?, "finance.note.items_edited")')
                    ->execute([$this->id, round($this->total - $paid, 2)]);
            }
        }
    }
}
