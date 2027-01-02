<?php

namespace ShopRex\Services;

use ShopRex\Core\Shop;
use ShopRex\Support\DbLock;

/**
 * Customer-data export/erasure (GDPR "right to access"/"right to
 * erasure") plus the inactivity-cleanup sweep that automatically erases
 * long-dormant accounts.
 *
 * Deletion note: order rows are
 * NOT deleted - shipping_name/address/notes on them are scrubbed, but
 * totals/line items stay so accounting/tax records remain intact (a
 * common reading of GDPR Art. 17(3)(b)). The customers row itself, and
 * its addresses, are hard-deleted.
 */
final class GdprService
{
    /**
     * Stores what it is given, for the functions below. PHP does that by itself for parameters
     * marked "private" or "public", so there is nothing left to do here.
     *
     * @param \PDO               $pdo      Connection to the database
     * @param SettingsRepository $settings The shop's settings
     */
    public function __construct(
        private readonly \PDO $pdo,
        private readonly SettingsRepository $settings,
    ) {
    }

    /**
     * Builds a "data export" package for one customer (their profile, saved addresses, and full order
     * history with line items) - the customer's self-service "download my data" GDPR right, and also
     * usable by an admin on the customer's behalf.
     *
     * @param int $customerId Id of the customer
     * @return array<string, mixed>|null
     */
    public function exportData(int $customerId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, first_name, last_name, email, phone, language, status, company, vat_id, buyer_reference, company_status, terms_accepted_at, created_at FROM customers WHERE id = ?');
        $stmt->execute([$customerId]);
        $customer = $stmt->fetch();
        // No such customer - nothing to export.
        if (!$customer) {
            return null;
        }

        // Everything else that is stored with this customer's id. Passwords and tokens are left out
        // on purpose.
        $addrStmt = $this->pdo->prepare(
            'SELECT full_name, address_line1, address_line2, postal_code, city, country, is_default
             FROM customer_addresses WHERE customer_id = ?'
        );
        $addrStmt->execute([$customerId]);
        $addresses = $addrStmt->fetchAll();

        $orderStmt = $this->pdo->prepare(
            'SELECT id, order_number, status, payment_method, payment_status, subtotal, coupon_code, discount_total, shipping_cost, tax_total, total,
                    shipping_name, shipping_address1, shipping_address2, shipping_city, shipping_postal_code, shipping_country, currency, company, vat_id, buyer_reference,
                    customer_notes, download_consent_at, created_at
             FROM orders WHERE customer_id = ? ORDER BY created_at DESC'
        );
        $orderStmt->execute([$customerId]);
        $orders = $orderStmt->fetchAll();

        // Attach each order's line items and drop the internal numeric 'id'
        // from the exported order - it's a database implementation detail
        // the customer has no use for, unlike the human-facing order_number
        // which is kept.
        $itemStmt = $this->pdo->prepare(
            'SELECT oi.order_id, oi.product_name, oi.option_summary, oi.sku, oi.quantity, oi.unit_price, oi.total_price
             FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE o.customer_id = ? ORDER BY oi.id'
        );
        $itemStmt->execute([$customerId]);
        $itemsByOrder = [];
        foreach ($itemStmt->fetchAll() as $item) {
            $itemsByOrder[$item['order_id']][] = array_diff_key($item, ['order_id' => 1]);
        }
        foreach ($orders as &$order) {
            $order['items'] = $itemsByOrder[$order['id']] ?? [];
            unset($order['id']);
        }
        unset($order);

        // The result, with a heading for each kind of data
        return [
            'exported_at' => date('c'),
            'profile'     => $customer,
            'addresses'   => $addresses,
            'orders'      => $orders,
            'wishlist'    => array_column($this->rows('SELECT p.name FROM wishlist_items w JOIN products p ON p.id = w.product_id WHERE w.customer_id = ? ORDER BY w.created_at', [$customerId]), 'name'),
            'reviews'     => $this->rows('SELECT p.name AS product, r.author_name, r.rating, r.review_text, r.status, r.created_at FROM product_reviews r JOIN products p ON p.id = r.product_id WHERE r.customer_id = ? ORDER BY r.id', [$customerId]),
            'downloads'   => $this->rows(
                'SELECT o.order_number, f.file_name, d.download_count, d.last_download_at FROM order_downloads d JOIN product_files f ON f.id = d.product_file_id
                 JOIN order_items i ON i.id = d.order_item_id JOIN orders o ON o.id = i.order_id WHERE o.customer_id = ? ORDER BY d.last_download_at', [$customerId]
            ),
            'license_keys' => $this->rows(
                'SELECT o.order_number, i.product_name, k.license_key, k.assigned_at FROM product_license_keys k JOIN order_items i ON i.id = k.order_item_id
                 JOIN orders o ON o.id = i.order_id WHERE o.customer_id = ? ORDER BY k.id', [$customerId]
            ),
            'newsletter'  => $this->rows('SELECT language, created_at, confirmed_at FROM newsletter_subscribers WHERE shop_id = (SELECT shop_id FROM customers WHERE id = ?) AND email = ?', [$customerId, $customer['email']]),
            'quotes'      => $this->rows(
                'SELECT q.id, q.status, q.message, q.answer, q.valid_until, q.created_at, i.product_name, i.option_summary, i.quantity, i.price FROM quotes q
                 JOIN quote_items i ON i.quote_id = q.id WHERE q.customer_id = ? ORDER BY i.id', [$customerId]
            ),
            'withdrawals' => $this->rows(
                'SELECT w.withdrawal_number, o.order_number, w.reason, w.status, w.requested_at FROM withdrawal_requests w JOIN orders o ON o.id = w.order_id
                 WHERE w.customer_id = ? ORDER BY w.id', [$customerId]
            ),
            'warranty_tickets' => $this->rows(
                'SELECT r.rma_number, o.order_number, r.defect_description, r.warranty_claim_type, r.status, r.resolution_notes, r.requested_at,
                        (SELECT COUNT(*) FROM rma_ticket_attachments a WHERE a.rma_ticket_id = r.id) AS photos
                 FROM rma_tickets r JOIN orders o ON o.id = r.order_id WHERE r.customer_id = ? ORDER BY r.id', [$customerId]
            ),
            'messages'    => $this->rows(
                'SELECT name, email, subject, message, order_number, created_at FROM contact_messages WHERE customer_id = ? ORDER BY id', [$customerId]
            ),
        ];
    }

    /**
     * Permanently erases a customer's personal data - the GDPR "right to erasure" / "right to be
     * forgotten" path. Deliberately does NOT delete the orders themselves (see class docblock:
     * totals/line items must be kept for accounting/tax law), it only scrubs the
     * personally-identifying fields on them before hard-deleting the customer row itself.
     *
     * @param int $customerId Id of the customer
     * @return void
     */
    public function deleteCustomer(int $customerId): void
    {
        $shopId = (int)($this->rows('SELECT shop_id FROM customers WHERE id = ?', [$customerId])[0]['shop_id'] ?? Shop::id());
        // Wrapped in a transaction so a failure partway through (e.g. the
        // orders UPDATE succeeds but the customers DELETE fails) can't leave
        // the data in a half-scrubbed state - either both steps happen or
        // neither does.
        $email = $this->rows('SELECT email FROM customers WHERE id = ?', [$customerId])[0]['email'] ?? null;
        $photos = array_column($this->rows(
            'SELECT a.file_path FROM rma_ticket_attachments a JOIN rma_tickets r ON r.id = a.rma_ticket_id WHERE r.customer_id = ?', [$customerId]
        ), 'file_path');
        $this->pdo->beginTransaction();
        try {
            // Scrubs personally-identifying fields on the customer's past
            // orders (name, address, notes, guest email) while deliberately
            // leaving totals/line items/status intact - see class docblock
            // for the GDPR Art. 17(3)(b) reasoning.
            $this->pdo->prepare(
                "UPDATE orders SET shipping_name = 'Deleted Customer', shipping_address1 = '', shipping_address2 = NULL,
                 shipping_city = '', shipping_postal_code = '', shipping_state = NULL, customer_notes = NULL, guest_email = NULL,
                 company = NULL, vat_id = NULL, buyer_reference = NULL,
                 billing_name = NULL, billing_address1 = NULL, billing_address2 = NULL, billing_city = NULL, billing_state = NULL,
                 billing_postal_code = NULL, billing_country = NULL
                 WHERE customer_id = ?"
            )->execute([$customerId]);
            // PayPal's and Stripe's raw answers contain the payer's name and
            // email address. The transaction id stays for the accounts.
            $this->pdo->prepare('UPDATE payments p JOIN orders o ON o.id = p.order_id SET p.gateway_response = NULL WHERE o.customer_id = ?')->execute([$customerId]);
            // What the customer wrote and sent in. The cases themselves stay
            // attached to the order.
            $this->pdo->prepare('UPDATE withdrawal_requests SET reason = NULL, admin_notes = NULL WHERE customer_id = ?')->execute([$customerId]);
            $this->pdo->prepare('DELETE a FROM rma_ticket_attachments a JOIN rma_tickets r ON r.id = a.rma_ticket_id WHERE r.customer_id = ?')->execute([$customerId]);
            $this->pdo->prepare("UPDATE rma_tickets SET defect_description = '', admin_notes = NULL, resolution_notes = NULL WHERE customer_id = ?")->execute([$customerId]);
            $this->pdo->prepare('DELETE FROM contact_messages WHERE customer_id = ? OR (shop_id = ? AND email = ?)')->execute([$customerId, $shopId, $email]);
            $this->pdo->prepare('DELETE FROM email_log WHERE shop_id = ? AND recipient = ?')->execute([$shopId, $email]);
            $this->pdo->prepare('DELETE FROM newsletter_subscribers WHERE shop_id = ? AND email = ?')->execute([$shopId, $email]);

            // Addresses, wishlist and reviews go with the customer (foreign keys).
            $reviewed = array_column($this->rows('SELECT product_id FROM product_reviews WHERE customer_id = ?', [$customerId]), 'product_id');
            $this->pdo->prepare('DELETE FROM customers WHERE id = ?')->execute([$customerId]);
            foreach ($reviewed as $productId) {
                (new Reviews($this->pdo, $this->settings))->recount((int)$productId);
            }

            $this->pdo->commit();
        } catch (\Throwable $e) {
            // Undo the partial UPDATE above if the DELETE (or anything else)
            // throws, then re-throw so the caller still finds out it failed.
            $this->pdo->rollBack();
            throw $e;
        }

        // Files last: they can't be rolled back.
        foreach ($photos as $photo) {
            $file = dirname(__DIR__, 2) . '/storage/rma/' . basename($photo);
            if (is_file($file) && !unlink($file)) {
                \ShopRex\Support\ErrorLog::write('Could not delete a file of a deleted customer.');
            }
        }
    }

    /**
     * All rows of a query, with its values passed separately.
     *
     * @param string                 $sql    SQL with ? in place of the values
     * @param array<int, int|string> $params Values for the ? in $sql, in the same order
     * @return array<int, array<string, mixed>>
     */
    private function rows(string $sql, array $params): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Automated inactivity cleanup: customers are warned first and deleted
     * three months later, unless they sign in again. Run from
     * bin/shoprex cron:gdpr or on demand from Admin -> Settings.
     *
     * @return array{warned: int, deleted: int, checked_at: string, already_running?: bool}
     */
    public function runInactivityCleanup(): array
    {
        if (!DbLock::take($this->pdo, 'cron-gdpr', 0)) {
            return ['warned' => 0, 'deleted' => 0, 'already_running' => true, 'checked_at' => date('c')]; // one warning per customer is enough
        }
        try {
            return $this->warnAndDelete();
        } finally {
            DbLock::release($this->pdo, 'cron-gdpr');
        }
    }

    /**
     * Warns customers who haven't been here for a long time, and deletes the
     * accounts of those who didn't react. Returns the numbers for the back office.
     *
     * @return array{warned: int, deleted: int, checked_at: string}
     */
    private function warnAndDelete(): array
    {
        // Admin-configurable "how many months of inactivity before we start
        // the deletion process" - floored at 4 months since the process
        // itself takes 3 months from warning to deletion (see below), so
        // anything less wouldn't leave any inactivity window before warning.
        $months = max(4, (int)$this->settings->get('gdpr_inactivity_months', '24'));

        // Customers are warned 3 months before the full inactivity period is
        // up, so the cutoff for "who gets warned now" is $months minus that
        // 3-month notice period.
        $warnCutoff = date('Y-m-d H:i:s', strtotime('-' . ($months - 3) . ' months'));
        // Finds active, non-test customers who haven't already been warned
        // and whose most recent activity - GREATEST of their last login,
        // their signup date, and their most recent order - is older than the
        // cutoff. Using GREATEST() of multiple activity signals (rather than
        // just last_login_at) means a customer who orders as a guest, or
        // never logs back in but still has recent orders, isn't wrongly
        // flagged as inactive.
        $toWarn = $this->pdo->prepare(
            "SELECT c.* FROM customers c
             WHERE c.is_test_account = 0 AND c.status = 'active' AND c.deletion_warning_sent_at IS NULL
               AND GREATEST(
                     COALESCE(c.last_login_at, c.created_at),
                     c.created_at,
                     COALESCE((SELECT MAX(o.created_at) FROM orders o WHERE o.customer_id = c.id), c.created_at)
                   ) < ?"
        );
        $toWarn->execute([$warnCutoff]);

        $warned = 0;
        foreach ($toWarn->fetchAll() as $customer) {
            // The warning email tells the customer the exact future date
            // their account will be deleted if they don't come back.
            $deletionDate = I18n::formatLocalDate(date('Y-m-d', strtotime('+3 months')), false, $customer['language'] ?? 'en');
            // Only marks the customer as warned if the email actually sent -
            // if delivery fails, they'll be picked up again on the next run
            // instead of silently being marked warned with no email received.
            if (Shop::during((int)$customer['shop_id'], fn () => Mailer::sendAccountDeletionWarning($customer, $deletionDate))) {
                $this->pdo->prepare('UPDATE customers SET deletion_warning_sent_at = NOW() WHERE id = ?')->execute([$customer['id']]);
                $warned++;
            }
        }

        // Anyone warned more than 3 months ago and still inactive/hasn't
        // logged back in (which would have reset deletion_warning_sent_at
        // elsewhere) gets actually deleted now. An order placed since the
        // warning (e.g. by phone, entered by an admin) counts as activity too.
        $deleteCutoff = date('Y-m-d H:i:s', strtotime('-3 months'));
        $toDelete = $this->pdo->prepare(
            "SELECT c.id FROM customers c WHERE c.is_test_account = 0 AND c.deletion_warning_sent_at IS NOT NULL AND c.deletion_warning_sent_at < ?
               AND COALESCE(c.last_login_at, c.created_at) <= c.deletion_warning_sent_at
               AND NOT EXISTS (SELECT 1 FROM orders o WHERE o.customer_id = c.id AND o.created_at > c.deletion_warning_sent_at)"
        );
        $toDelete->execute([$deleteCutoff]);

        $deleted = 0;
        foreach ($toDelete->fetchAll() as $row) {
            $this->deleteCustomer((int)$row['id']);
            $deleted++;
        }

        return ['warned' => $warned, 'deleted' => $deleted, 'checked_at' => date('c')];
    }
}
