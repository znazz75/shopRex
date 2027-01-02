<?php

namespace ShopRex\Services;

use ShopRex\Core\Shop;
use ShopRex\Payment\PaymentMethods;
use ShopRex\Support\DbLock;

/**
 * Sends a "your order is still unpaid" reminder email a configurable
 * number of days after an order is placed (Admin -> Settings -> Payment
 * Reminders: days threshold + an automatic/manual on-off toggle), for the
 * two payment methods with no gateway auto-capture - bank_transfer/
 * invoice. PayPal/credit-card orders settle via a gateway callback
 * (Payment\CapturableGateway), so a reminder wouldn't make sense there.
 * One reminder per order (not recurring) - orders.payment_reminder_sent_at
 * is stamped on every send, manual or automatic, and both entry points
 * below funnel through the same sendReminder() so they can never drift
 * into two different implementations. Same dual-entry-point shape as
 * Services\GdprService::runInactivityCleanup() (daily cron +
 * admin-triggered "run now" both call one shared method).
 */
final class PaymentReminderService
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
     * Sends the reminder email for one order and, if that worked, stamps
     * payment_reminder_sent_at. After a failure the daily job tries again,
     * but at most three times (see runAutomaticReminders()).
     *
     * @param array<string, mixed> $order Row from the orders table
     * @return bool
     */
    public function sendReminder(array $order): bool
    {
        // Whole days elapsed since the order was placed - shown in the
        // email itself (the {{days_since_order}} token).
        $daysSinceOrder = (int)floor((time() - strtotime((string)$order['created_at'])) / 86400);
        $sent = Shop::during((int)$order['shop_id'], fn () => Mailer::sendPaymentReminder($order, $daysSinceOrder));
        if ($sent) {
            $this->pdo->prepare('UPDATE orders SET payment_reminder_sent_at = NOW() WHERE id = ?')->execute([$order['id']]);
        }
        return $sent;
    }

    /**
     * Cron entry point (bin/shoprex cron:reminders) - no-ops
     * immediately unless an admin has explicitly opted into automatic
     * sending, so the crontab line never needs editing when that setting
     * is later toggled on/off; the cron can just run daily regardless.
     *
     * @return array{checked_at: string, enabled?: bool, checked: int, sent: int, already_running?: bool}
     */
    public function runAutomaticReminders(): array
    {
        if (!DbLock::take($this->pdo, 'cron-reminders', 0)) {
            return ['checked_at' => date('c'), 'already_running' => true, 'checked' => 0, 'sent' => 0];
        }
        try {
            // Every shop decides on its own whether and when it reminds.
            $result = ['checked_at' => date('c'), 'enabled' => false, 'checked' => 0, 'sent' => 0];
            foreach (array_keys(Shop::all()) as $id) {
                $one = Shop::during((int)$id, $this->sendDueReminders(...));
                $result = ['enabled' => $result['enabled'] || $one['enabled'], 'checked' => $result['checked'] + $one['checked'], 'sent' => $result['sent'] + $one['sent']] + $result;
            }
            return $result;
        } finally {
            DbLock::release($this->pdo, 'cron-reminders');
        }
    }

    /**
     * Sends the reminders that are due, if this is switched on. Returns what was
     * done, for the back office.
     *
     * @return array{checked_at: string, enabled: bool, checked: int, sent: int}
     */
    private function sendDueReminders(): array
    {
        $checkedAt = date('c');
        if ($this->settings->get('payment_reminder_auto_send', '0') !== '1') {
            return ['checked_at' => $checkedAt, 'enabled' => false, 'checked' => 0, 'sent' => 0];
        }

        // Clamped to a 1-day minimum, same defensive reasoning as
        // GdprService's inactivity-months floor.
        $days = max(1, (int)$this->settings->get('payment_reminder_days', '7'));

        // Same COALESCE(c.email, o.guest_email) join every other order
        // query in this app uses (see Models\Order::findByNumber()/
        // Controllers\Admin\OrderAdminController) - an order's customer_id
        // can be null for a guest checkout.
        $stmt = $this->pdo->prepare(
            "SELECT o.*, COALESCE(c.email, o.guest_email) AS customer_email
             FROM orders o LEFT JOIN customers c ON c.id = o.customer_id
             WHERE o.shop_id = " . Shop::id() . " AND o.payment_status = 'pending'
               AND o.status NOT IN ('cancelled', 'refunded')
               AND o.payment_method IN ('" . implode("', '", PaymentMethods::REMINDABLE) . "')
               AND o.is_test_order = 0
               AND o.payment_reminder_sent_at IS NULL
               AND o.created_at <= NOW() - INTERVAL ? DAY
               AND (SELECT COUNT(*) FROM email_log l WHERE l.order_id = o.id AND l.template = 'payment_reminder' AND l.status = 'failed') < 3"
        );
        $stmt->execute([$days]);
        $orders = $stmt->fetchAll();

        $sent = 0;
        foreach ($orders as $order) {
            if ($this->sendReminder($order)) {
                $sent++;
            }
        }

        return ['checked_at' => $checkedAt, 'enabled' => true, 'checked' => count($orders), 'sent' => $sent];
    }
}
