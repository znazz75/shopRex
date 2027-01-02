<?php

namespace ShopRex\Services;

use ShopRex\Models\Order;
use ShopRex\Payment\PaymentGatewayFactory;
use ShopRex\Payment\PaymentMethods;
use ShopRex\Payment\RefundableGateway;

/**
 * Sends money back through PayPal/Stripe, in full or in part. The refund is
 * stored before the provider is asked and repeated with the same key, so
 * neither a double click nor a lost answer can pay twice.
 */
final class RefundService
{
    /** Providers remember a key for at least a day; later a repeat could pay again. */
    private const RETRY_HOURS = 20;

    /**
     * Stores what it is given, for the functions below. PHP does that by itself for parameters
     * marked "private" or "public", so there is nothing left to do here.
     *
     * @param \PDO                  $pdo      Connection to the database
     * @param PaymentGatewayFactory $gateways Creates the class for a payment method
     */
    public function __construct(private readonly \PDO $pdo, private readonly PaymentGatewayFactory $gateways)
    {
    }

    /**
     * What can still be sent back through the provider; 0 if this order has no such payment.
     *
     * @param Order $order The order
     * @return float
     */
    public function refundable(Order $order): float
    {
        if ($order->isTestOrder || $order->paymentStatus !== 'paid' || !PaymentMethods::isOnline($order->paymentMethod)) {
            return 0.0;
        }
        $stmt = $this->pdo->prepare("SELECT p.amount - COALESCE((SELECT SUM(amount) FROM refunds WHERE order_id = p.order_id AND status <> 'failed'), 0)
            FROM payments p WHERE p.order_id = ? AND p.transaction_id IS NOT NULL ORDER BY p.id DESC LIMIT 1");
        $stmt->execute([$order->id]);
        return max(0.0, round((float)$stmt->fetchColumn(), 2));
    }

    /**
     * All refunds of an order with who made them, and whether an open one may still be tried again.
     *
     * @param int $orderId Id of the order
     * @return array<int, array<string, mixed>>
     */
    public function forOrder(int $orderId): array
    {
        $stmt = $this->pdo->prepare('SELECT r.*, a.username, r.created_at > NOW() - INTERVAL ' . self::RETRY_HOURS . ' HOUR AS can_retry
            FROM refunds r LEFT JOIN admin_users a ON a.id = r.created_by WHERE r.order_id = ? ORDER BY r.id');
        $stmt->execute([$orderId]);
        return $stmt->fetchAll();
    }

    /**
     * Sends money back to the customer.
     *
     * First the refund is saved, then the provider is asked. If the connection breaks in between,
     * the shop still knows that money may have moved, and nobody sends it twice by mistake.
     *
     * @param Order    $order   The order
     * @param float    $amount  Amount in the shop's currency
     * @param string   $reason  Why, as noted by the admin
     * @param int|null $adminId Id of the admin who does it, null for the system itself
     * @param int      $known   Number of refunds the admin saw on the page.
     * @return string "completed", "pending" (no clear answer) or "failed"
     * @throws \RuntimeException with a message for the admin
     */
    public function refund(Order $order, float $amount, string $reason, ?int $adminId, int $known): string
    {
        $this->pdo->beginTransaction();
        try {
            // Lock the order: of two refunds at the same moment, the second has to wait and then
            // sees the first.
            $this->pdo->prepare('SELECT id FROM orders WHERE id = ? FOR UPDATE')->execute([$order->id]);
            $order = Order::find($order->id);
            // $known is the number of refunds the page showed. If there are more by now, somebody
            // else was faster.
            if (count($this->forOrder($order->id)) !== $known) {
                throw new \RuntimeException(__('admin.refund.outdated'));
            }
            // Never more than is left. The small addition allows for decimal numbers that are not
            // exact.
            if ($amount < 0.01 || $amount > $this->refundable($order) + 0.001) {
                throw new \RuntimeException(__('admin.refund.invalid_amount', ['max' => formatPrice($this->refundable($order), $order->currency)]));
            }
            $this->pdo->prepare('INSERT INTO refunds (order_id, amount, reason, created_by) VALUES (?, ?, ?, ?)')
                ->execute([$order->id, round($amount, 2), mb_substr($reason, 0, 255) ?: null, $adminId]);
            $id = (int)$this->pdo->lastInsertId();
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
        return $this->send($order, $id, $adminId);
    }

    /**
     * Settles a refund without a clear answer: "retry" asks again with the
     * same key, "completed"/"failed" record what the admin saw at the provider.
     *
     * @param Order    $order    The order
     * @param int      $refundId Id of the refund
     * @param string   $action   "retry", "completed" or "failed"
     * @param int|null $adminId  Id of the admin who does it, null for the system itself
     * @return string
     * @throws \RuntimeException with a message for the admin
     */
    public function settle(Order $order, int $refundId, string $action, ?int $adminId): string
    {
        $refund = array_column($this->forOrder($order->id), null, 'id')[$refundId] ?? null;
        if (!$refund || $refund['status'] !== 'pending' || ($action === 'retry' && !$refund['can_retry'])) {
            throw new \RuntimeException(__('admin.refund.outdated'));
        }
        if ($action === 'retry') {
            return $this->send($order, $refundId, $adminId);
        }
        $this->finish($order->id, $refundId, $action === 'completed' ? 'completed' : 'failed', null, '', $adminId);
        return $action === 'completed' ? 'completed' : 'failed';
    }

    /**
     * Asks the payment provider to send the money back, and returns the status.
     *
     * @param Order    $order    The order
     * @param int      $refundId Id of the refund
     * @param int|null $adminId  Id of the admin who does it, null for the system itself
     * @return string
     * @throws \RuntimeException
     */
    private function send(Order $order, int $refundId, ?int $adminId): string
    {
        $stmt = $this->pdo->prepare('SELECT r.amount, p.transaction_id, p.currency FROM refunds r JOIN payments p ON p.order_id = r.order_id WHERE r.id = ? ORDER BY p.id DESC LIMIT 1');
        $stmt->execute([$refundId]);
        $row = $stmt->fetch();
        $gateway = $this->gateways->make($order->paymentMethod);
        if (!$gateway instanceof RefundableGateway) {
            throw new \RuntimeException(__('admin.refund.outdated'));
        }
        $result = $gateway->refund($row['transaction_id'], (float)$row['amount'], $row['currency'], "refund-{$order->orderNumber}-$refundId");
        if ($result->status !== 'pending') {
            $this->finish($order->id, $refundId, $result->status, $result->providerId, $result->message, $adminId);
        }
        return $result->status;
    }

    /**
     * Notes how the refund ended. "AND status = 'pending'" makes sure that this
     * only happens once, even if two answers arrive.
     *
     * @param int         $orderId    Id of the order
     * @param int         $refundId   Id of the refund
     * @param string      $status     "completed" or "failed"
     * @param string|null $providerId The provider's id of the refund, null if there is none
     * @param string      $message    The provider's explanation
     * @param int|null    $adminId    Id of the admin who does it, null for the system itself
     * @return void
     */
    private function finish(int $orderId, int $refundId, string $status, ?string $providerId, string $message, ?int $adminId): void
    {
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('SELECT id FROM orders WHERE id = ? FOR UPDATE')->execute([$orderId]);
            $stmt = $this->pdo->prepare("UPDATE refunds SET status = ?, provider_id = ?, message = ? WHERE id = ? AND status = 'pending'");
            $stmt->execute([$status, $providerId ?: null, $message ?: null, $refundId]);
            if ($stmt->rowCount() && $status === 'completed') {
                $this->book($orderId, $refundId, $adminId);
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Ledger, payment status and order history for a completed refund.
     *
     * @param int      $orderId  Id of the order
     * @param int      $refundId Id of the refund
     * @param int|null $adminId  Id of the admin who does it, null for the system itself
     * @return void
     */
    private function book(int $orderId, int $refundId, ?int $adminId): void
    {
        $stmt = $this->pdo->prepare("SELECT r.amount, o.currency, o.payment_status, (SELECT amount FROM payments WHERE order_id = o.id ORDER BY id DESC LIMIT 1)
            - (SELECT SUM(amount) FROM refunds WHERE order_id = o.id AND status = 'completed') AS kept
            FROM refunds r JOIN orders o ON o.id = r.order_id WHERE r.id = ?");
        $stmt->execute([$refundId]);
        $row = $stmt->fetch();
        $booked = Order::booked($orderId, $this->pdo);
        // An order made cheaper after payment already has the difference in the
        // ledger (OrderEditingService), so only what is missing is booked.
        $all = (float)$row['kept'] < 0.01;
        $entry = $all ? $booked : min((float)$row['amount'], max(0.0, $booked - (float)$row['kept']));
        if ($row['payment_status'] === 'paid' && $entry >= 0.01) {
            $this->pdo->prepare('INSERT INTO transactions (order_id, type, amount, note, created_by) VALUES (?, "refund", ?, "finance.note.provider_refund", ?)')
                ->execute([$orderId, -round($entry, 2), $adminId]);
        }
        if ($all) {
            $this->pdo->prepare('UPDATE orders SET payment_status = "refunded", payment_problem = IF(payment_problem = "cancelled", NULL, payment_problem) WHERE id = ? AND payment_status = "paid"')->execute([$orderId]);
            $this->pdo->prepare('UPDATE payments SET status = "refunded" WHERE order_id = ?')->execute([$orderId]);
        }
        $this->pdo->prepare('INSERT INTO order_edit_log (order_id, admin_id, action, summary) VALUES (?, ?, "refunded", ?)')
            ->execute([$orderId, $adminId, formatPrice((float)$row['amount'], $row['currency'])]);
    }
}
