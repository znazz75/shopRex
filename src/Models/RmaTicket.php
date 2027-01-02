<?php

namespace ShopRex\Models;

use ShopRex\Services\NumberSequenceService;

/**
 * RMA / defect ticket - warranty-based, item-level (a defect claim is
 * always about one specific product), distinct from the no-reason-needed,
 * order-level WithdrawalRequest above despite sharing CustomerRequest.
 * Eligibility is driven by whichever warranty the customer is claiming
 * under (Product::statutoryWarrantyMonths vs manufacturerWarrantyMonths),
 * not a fixed short window.
 */
class RmaTicket extends CustomerRequest
{
    /** @var string */
    protected static string $table = 'rma_tickets';

    /**
     * Admin-configurable via Admin -> Numbering (see Services\NumberSequenceService);
     * null for any ticket submitted before that feature existed.
     *
     * @var string|null
     */
    public ?string $rmaNumber = null;
    /**
     * Which specific line item within the order this defect claim is
     * about - unlike WithdrawalRequest, an RMA is always tied to one item,
     * never the whole order.
     *
     * @var int|null
     */
    public ?int $orderItemId = null;
    /**
     * The customer's free-text description of what's wrong with the product.
     *
     * @var string
     */
    public string $defectDescription = '';
    /**
     * Which warranty the customer is claiming under - 'statutory' (the
     * legally mandated minimum) or 'manufacturer' (a longer, product-specific
     * warranty the seller/manufacturer optionally offers) - see isEligible().
     *
     * @var string
     */
    public string $warrantyClaimType = 'statutory';
    /**
     * Admin-written notes on how the claim was resolved (e.g. "replacement
     * sent", "refund issued") - distinct from the shared adminNotes field,
     * this is specifically the outcome/resolution record.
     *
     * @var string|null
     */
    public ?string $resolutionNotes = null;

    /**
     * True while $orderCreatedAt + the relevant warranty period (statutory
     * or manufacturer, per $claimType) hasn't yet elapsed. A manufacturer
     * claim against a product with no manufacturer warranty configured
     * (manufacturerWarrantyMonths === null) is never eligible.
     *
     * @param Product            $product        Row from the products table
     * @param string             $claimType      Kind of warranty: "statutory" or "manufacturer"
     * @param \DateTimeInterface $orderCreatedAt When the order was placed
     * @return bool
     */
    public static function isEligible(Product $product, string $claimType, \DateTimeInterface $orderCreatedAt): bool
    {
        // Picks whichever warranty length applies to the type of claim
        // being made - the two are independent (a product can have a
        // manufacturer warranty longer, shorter, or the same length as its
        // statutory one).
        $months = $claimType === 'manufacturer'
            ? $product->manufacturerWarrantyMonths
            : $product->statutoryWarrantyMonths;

        // No warranty period configured for this claim type at all (most
        // commonly: a product with no manufacturer warranty being claimed
        // as 'manufacturer') - can never be eligible, regardless of dates.
        if ($months === null) {
            return false;
        }

        // Eligibility window runs from when the order was placed, not from
        // delivery - a simpler, more conservative proxy than
        // WithdrawalRequest's shipped-date-based calculation, appropriate
        // since warranty periods are typically much longer than the
        // shipping-time margin would matter for.
        $expiry = \DateTimeImmutable::createFromInterface($orderCreatedAt)->modify("+{$months} months");
        return new \DateTimeImmutable() <= $expiry;
    }

    /**
     * Opens a new RMA/defect ticket for one order item - the storefront controller is expected to have
     * already checked isEligible() before calling this; this method itself doesn't re-verify warranty
     * eligibility.
     *
     * @param int                       $orderId     Id of the order
     * @param int                       $orderItemId Id of the order item
     * @param array<string, mixed>|null $customer    Row from the customers table
     * @param string                    $claimType   Kind of warranty: "statutory" or "manufacturer"
     * @param string                    $description What is wrong, in the customer's words
     * @param \PDO                      $pdo         Connection to the database
     * @param NumberSequenceService     $sequences   Hands out consecutive numbers
     * @return self
     */
    public static function createFor(int $orderId, int $orderItemId, ?array $customer, string $claimType, string $description, \PDO $pdo, NumberSequenceService $sequences): self
    {
        // Admin -> Numbering (see Services\NumberSequenceService) - allocated
        // right before the insert, not earlier, to minimize (though not
        // fully eliminate) leaving a gap in the sequence if this insert
        // somehow fails.
        $rmaNumber = $sequences->next('rma_ticket');
        $stmt = $pdo->prepare(
            'INSERT INTO rma_tickets (rma_number, order_id, order_item_id, customer_id, defect_description, warranty_claim_type, status)
             VALUES (?, ?, ?, ?, ?, ?, "submitted")'
        );
        $stmt->execute([$rmaNumber, $orderId, $orderItemId, $customer['id'] ?? null, $description, $claimType]);
        return self::find((int)$pdo->lastInsertId());
    }

    /**
     * Persists an already-validated (extension + real content checked),
     * already-moved attachment file. The validation itself (rejecting
     * disguised/non-image files) must happen in the controller BEFORE this
     * is called - see docs/SECURITY_AUDIT.md finding #6 on why extension-only
     * checks aren't sufficient for uploads; this method just records the
     * path of a file that's already been through that check and saved to disk.
     *
     * @param string $relativePath Path below uploads/
     * @param \PDO   $pdo          Connection to the database
     * @return void
     */
    public function addAttachment(string $relativePath, \PDO $pdo): void
    {
        $pdo->prepare('INSERT INTO rma_ticket_attachments (rma_ticket_id, file_path) VALUES (?, ?)')->execute([$this->id, $relativePath]);
    }

    /**
     * The photos the customer has sent with this warranty case.
     *
     * @return array<int, array<string, mixed>> Every photo attached to this ticket (up to 5, enforced by the
     *     controller - see class docblock), for rendering thumbnails/links in the admin and customer views.
     */
    public function attachments(): array
    {
        $stmt = static::pdo()->prepare('SELECT * FROM rma_ticket_attachments WHERE rma_ticket_id = ?');
        $stmt->execute([$this->id]);
        return $stmt->fetchAll();
    }
}
