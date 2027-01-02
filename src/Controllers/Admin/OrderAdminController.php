<?php

namespace ShopRex\Controllers\Admin;

use ShopRex\Core\Auth\AdminShops;
use ShopRex\Core\Shop;
use ShopRex\Core\Auth\AdminAuth;
use ShopRex\Core\Container;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Models\Order;
use ShopRex\Models\Product;
use ShopRex\Services\CheckoutService;
use ShopRex\Services\Downloads;
use ShopRex\Services\FormState;
use ShopRex\Services\InvoiceGenerator;
use ShopRex\Services\Mailer;
use ShopRex\Services\OrderEditingService;
use ShopRex\Services\PaymentReminderService;
use ShopRex\Services\RefundService;
use ShopRex\Services\ShippingPapers;
use ShopRex\Services\TranslationOverlay;
use ShopRex\Support\Csv;

/**
 * The admin's
 * order management screen: a filterable list plus a per-order detail page
 * where staff change status/payment status, add internal notes, and
 * optionally notify the customer. Not built on AdminCrudController's
 * generic list+edit shape because an order isn't really "edited" like a
 * category/tax rate - it's transitioned through a status workflow, with
 * side effects (transaction ledger entries, shipped_at stamping) that a
 * generic save() wouldn't accommodate.
 */
final class OrderAdminController extends AdminCrudController
{
    /** What the status form changes, with the labels. */
    private const ORDER_FIELDS = [
        'status' => 'admin.order_view.order_status', 'payment_status' => 'admin.order_view.payment_status', 'admin_notes' => 'admin.order_view.admin_notes',
        'tracking_carrier' => 'admin.order_view.carrier', 'tracking_number' => 'order.tracking',
    ];
    /** Payment statuses of an order that can still be paid. */
    private const OPEN = ['pending', 'failed'];

    /**
     * Raw database handle for this controller's queries against `orders` and its related tables
     * (`order_items`, `payments`, `invoices`, `transactions`).
     *
     * @var \PDO
     */
    private readonly \PDO $pdo;
    // The actual create/edit-items/cancel logic (Cart::priceLine()-based
    // server-side pricing, stock deltas, ledger reconciliation, invoice
    // regeneration) - see its class docblock. Kept out of this controller
    // so those rules live in one place a non-admin caller could reuse too.
    /** @var RefundService */
    private readonly RefundService $refunds;
    /** @var OrderEditingService */
    private readonly OrderEditingService $orderEditing;
    /**
     * Sends a "your order is still unpaid" reminder for one order (see sendPaymentReminderNow() below)
     * - the same service the daily cron job (bin/shoprex cron:reminders) uses for automatic sends.
     *
     * @var Downloads
     */
    private readonly Downloads $downloads;
    /** @var PaymentReminderService */
    private readonly PaymentReminderService $paymentReminders;

    /**
     * Gets what the actions of this page work with: the database, refunds, changes to orders,
     * downloads and payment reminders. The container hands it out, so that everything in one
     * request shares the same objects.
     *
     * @param Request   $request   The request being answered
     * @param Container $container Hands out the services, see src/container.php
     */
    public function __construct(Request $request, Container $container)
    {
        parent::__construct($request, $container);
        $this->pdo = $container->make(\PDO::class);
        $this->refunds = $container->make(RefundService::class);
        $this->orderEditing = $container->make(OrderEditingService::class);
        $this->downloads = $container->make(Downloads::class);
        $this->paymentReminders = $container->make(PaymentReminderService::class);
    }

    /**
     * GET /admin/orders - lists orders, optionally filtered by status and/or real-vs-test-order.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function index(Request $request): Response
    {
        [$orders, $statusFilter, $typeFilter] = $this->filtered($request);
        $statuses = ['pending', 'processing', 'paid', 'shipped', 'completed', 'cancelled', 'refunded'];

        return $this->render('orders/index', compact('orders', 'statuses', 'statusFilter', 'typeFilter') + ['pageTitle' => __('admin.orders')]);
    }

    /**
     * Reads the orders that match the filters in the address. Shared by the list and its export, so
     * that the file contains exactly what the page shows.
     *
     * @param Request $request The request being answered
     * @return array{0: array<int, array<string, mixed>>, 1: string, 2: string} The orders matching the page's
     *     filters, and these filters.
     */
    private function filtered(Request $request): array
    {
        $statusFilter = (string)$request->get('status', '');
        $typeFilter = in_array($request->get('type', ''), ['all', 'real', 'test'], true) ? $request->get('type') : 'all';

        // Built up as an array of SQL fragments + matching placeholders
        // (rather than string-concatenating filter values into the query),
        // so every value that ends up in the SQL is still bound through a
        // prepared statement below - filters are optional, so the WHERE
        // clause has to be assembled conditionally.
        $where = [AdminShops::sql('o.shop_id')];
        $params = [];
        if ($statusFilter !== '') {
            $where[] = 'o.status = ?';
            $params[] = $statusFilter;
        }
        // is_test_order isn't a bound parameter here since it only ever
        // takes one of two hardcoded literal values (0 or 1) chosen by
        // this PHP code, never taken from user input directly.
        if ($typeFilter === 'real') {
            $where[] = 'o.is_test_order = 0';
        } elseif ($typeFilter === 'test') {
            $where[] = 'o.is_test_order = 1';
        }

        // LEFT JOIN + COALESCE(c.email, o.guest_email): an order's
        // customer_id can be null (guest checkout), so this falls back to
        // the guest_email column stored on the order itself whenever
        // there's no linked customer row.
        $sql = "SELECT o.*, COALESCE(c.email, o.guest_email) AS customer_email
                FROM orders o LEFT JOIN customers c ON c.id = o.customer_id";
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY o.created_at DESC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $orders = $stmt->fetchAll();
        return [$orders, $statusFilter, $typeFilter];
    }

    /**
     * GET /admin/orders/{id} - the single-order detail page: line items, payments, generated invoice
     * (if any), and the status-change form.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function show(Request $request): Response
    {
        $id = (int)$request->routeParam('id', 0);
        $order = $this->fetchOrder($id);
        if (!$order) {
            $this->flash('error', __('admin.order_view.not_found'));
            return $this->redirect('/admin/orders');
        }

        $statuses = ['pending', 'processing', 'paid', 'shipped', 'completed', 'cancelled', 'refunded'];
        $paymentStatuses = ['pending', 'paid', 'failed', 'refunded'];

        $items = $this->fetchAll('SELECT * FROM order_items WHERE order_id = ?', [$id]);
        $payments = $this->fetchAll('SELECT * FROM payments WHERE order_id = ?', [$id]);
        $invStmt = $this->pdo->prepare('SELECT * FROM invoices WHERE order_id = ? LIMIT 1');
        $invStmt->execute([$id]);
        $invoice = $invStmt->fetch();

        // Everything the "Edit Line Items" card's product/shipping dropdowns
        // need, plus this order's own edit history and whether the current
        // admin is even allowed to cancel it (Super Admin only - see
        // AdminAuth::CAPABILITIES['orders_delete']).
        $products = $this->pdo->query('SELECT p.*, t.rate AS tax_rate_percent FROM products p LEFT JOIN tax_rates t ON t.id = p.tax_rate_id WHERE p.status = "active" AND ' . Product::inShopSql() . ' ORDER BY p.name')->fetchAll();
        $shippingMethods = $this->container->make(TranslationOverlay::class)->applyToNames('shipping_methods', $this->pdo->query('SELECT id, name FROM shipping_methods WHERE shop_id = ' . Shop::id() . ' AND is_active = 1 ORDER BY sort_order, id')->fetchAll());
        $editLog = $this->fetchAll('SELECT oel.*, au.username FROM order_edit_log oel LEFT JOIN admin_users au ON au.id = oel.admin_id WHERE oel.order_id = ? ORDER BY oel.created_at DESC', [$id]);
        $canDelete = AdminAuth::can('orders_delete');
        if (!$canDelete && $order['status'] !== 'cancelled') {
            $statuses = array_diff($statuses, ['cancelled']);
        }
        // What this order already contains must stay selectable even if it is
        // no longer offered - otherwise saving the form would drop it.
        $products = array_merge($products, $this->fetchAll(
            'SELECT p.*, t.rate AS tax_rate_percent FROM products p LEFT JOIN tax_rates t ON t.id = p.tax_rate_id WHERE p.id IN (SELECT product_id FROM order_items WHERE order_id = ?) AND p.status != "active"', [$id]
        ));
        if ($order['shipping_method_id'] && !in_array((int)$order['shipping_method_id'], array_map('intval', array_column($shippingMethods, 'id')), true)) {
            $shippingMethods[] = ['id' => $order['shipping_method_id'], 'name' => $order['shipping_method_name']];
        }

        $refunds = $this->refunds->forOrder($id);
        $refundable = AdminAuth::can('refunds') ? $this->refunds->refundable(Order::find($id)) : 0.0;
        $canRefund = AdminAuth::can('refunds');
        $downloadState = $this->downloads->state(Order::find($id));
        $downloadFiles = $this->downloads->forOrder(Order::find($id));
        $licenseKeys = $this->downloads->keysOf(Order::find($id));
        $canEdit = AdminAuth::can('orders');
        $pageTitle = __('admin.order_view.title', ['number' => $order['order_number']]);
        return $this->render('orders/show', compact('order', 'statuses', 'paymentStatuses', 'items', 'payments', 'invoice', 'products', 'shippingMethods', 'editLog', 'canDelete', 'refunds', 'refundable', 'canRefund', 'canEdit', 'downloadState', 'downloadFiles', 'licenseKeys', 'pageTitle'));
    }

    /**
     * Applies a status/payment-status change (and optional admin note) from
     * the order detail page. Beyond the plain UPDATE, this also keeps two
     * things in sync: the shipped_at timestamp (used elsewhere to compute
     * the withdrawal/cancellation deadline) and the `transactions` ledger
     * that Admin -> Finance reads from - a status change here is the only
     * way those side effects get triggered, since nothing else writes to
     * `transactions` for a manually-marked-paid/refunded order.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function save(Request $request): Response
    {
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        $id = (int)$request->routeParam('id', 0);
        $order = $this->fetchOrder($id);
        if (!$order) {
            $this->flash('error', __('admin.order_view.not_found'));
            return $this->redirect('/admin/orders');
        }

        $statuses = ['pending', 'processing', 'paid', 'shipped', 'completed', 'cancelled', 'refunded'];
        $paymentStatuses = ['pending', 'paid', 'failed', 'refunded'];

        // Whitelisted server-side, not just constrained by the <select> in
        // the form - a POST is just text, and status/payment_status feed
        // straight into the transaction-ledger logic below.
        $carrier = (string)$request->post('tracking_carrier', '');
        $wanted = [
            'status' => in_array($request->post('status', ''), $statuses, true) ? $request->post('status') : $order['status'],
            'payment_status' => in_array($request->post('payment_status', ''), $paymentStatuses, true) ? $request->post('payment_status') : $order['payment_status'],
            'admin_notes' => trim((string)$request->post('admin_notes', '')),
            'tracking_carrier' => isset(Order::CARRIERS[$carrier]) ? $carrier : null,
            'tracking_number' => mb_substr(trim((string)$request->post('tracking_number', '')), 0, 100) ?: null,
        ];

        try {
            $this->change($order, $wanted, $request->post('seen'), (bool)$request->post('notify_customer'));
        } catch (\Throwable $e) {
            $this->flash('error', __('admin.order_view.flash_updated_error', ['message' => $this->reason($e)]));
            return $this->redirect('/admin/orders/' . $id);
        }
        if ($request->post('payment_checked')) {
            $this->pdo->prepare('UPDATE orders SET payment_problem = NULL WHERE id = ? AND payment_problem = ?')->execute([$id, $request->post('payment_checked')]);
        }

        $this->flash('success', __('admin.order_view.flash_updated'));
        return $this->redirect('/admin/orders/' . $id);
    }

    /**
     * Writes a status change with everything that belongs to it.
     *
     * @param array<string, mixed> $order  A row from fetchOrder()
     * @param array<string, mixed> $wanted The new values of some or all of ORDER_FIELDS
     * @param mixed                $seen   Fingerprints of what the page showed (Services\FormState): a payment
     *                                     that arrived or a colleague's change since then is kept, unless the same
     *                                     field was edited here too
     * @param bool                 $notify Whether the customer gets an email
     * @return void
     * @throws \RuntimeException
     */
    private function change(array $order, array $wanted, mixed $seen, bool $notify): void
    {
        // Everything below belongs together, so it happens in one transaction: either all of it is
        // saved or nothing.
        $id = (int)$order['id'];
        $this->pdo->beginTransaction();
        try {
            // "FOR UPDATE" locks the order until the end. Somebody else saving it at the same time
            // has to wait.
            $lock = $this->pdo->prepare('SELECT ' . implode(', ', array_keys(self::ORDER_FIELDS)) . ' FROM orders WHERE id = ? FOR UPDATE');
            $lock->execute([$id]);
            $before = $lock->fetch();
            // merge() compares three states: what the form showed, what was entered, and what is
            // stored now. If somebody else has changed the same field, that is a conflict.
            [$new, $conflict] = $this->merge($seen, $wanted, $before, array_map(__(...), self::ORDER_FIELDS));
            if ($conflict) {
                throw new \RuntimeException($conflict);
            }
            // Fields nobody has changed keep their present value.
            $new += $before;
            // Cancelling counts as deleting and needs the same right.
            if ($new['status'] === 'cancelled' && $before['status'] !== 'cancelled' && !AdminAuth::can('orders_delete')) {
                throw new \RuntimeException(__('admin.no_access'));
            }

            // shipped_at gets the time of the first dispatch and keeps it.
            $this->pdo->prepare(
                'UPDATE orders SET payment_status = ?, admin_notes = ?, tracking_carrier = ?, tracking_number = ?, shipped_at = IF(? = "shipped", COALESCE(shipped_at, NOW()), shipped_at) WHERE id = ?'
            )->execute([$new['payment_status'], $new['admin_notes'], $new['tracking_carrier'], $new['tracking_number'], $new['status'], $id]);

            // The payment status has changed: pass it on to the payment, and write a booking so
            // that the finances add up.
            if ($new['payment_status'] !== $before['payment_status']) {
                $this->pdo->prepare('UPDATE payments SET status = ? WHERE order_id = ?')
                    ->execute([$new['payment_status'] === 'paid' ? 'completed' : $new['payment_status'], $id]);
                $wasPaid = $before['payment_status'] === 'paid';
                $booked = Order::booked($id, $this->pdo); // less than the total after a partial refund
                // Paid adds the order's total, a refund or a correction takes away what was booked.
                // Test orders are left out.
                $entry = match (true) {
                    $new['payment_status'] === 'paid' => ['sale', Order::find($id)->total, 'finance.note.marked_paid'],
                    $wasPaid && $new['payment_status'] === 'refunded' => ['refund', -$booked, 'finance.note.refund_recorded'],
                    $wasPaid => ['adjustment', -$booked, 'finance.note.payment_reset'],
                    default => null,
                };
                if ($entry && empty($order['is_test_order'])) {
                    $this->pdo->prepare('INSERT INTO transactions (order_id, type, amount, note, created_by) VALUES (?, ?, ?, ?, ?)')
                        ->execute([$id, ...$entry, $this->admin['id']]);
                }
                if ($new['payment_status'] === 'refunded') {
                    $this->pdo->prepare('UPDATE orders SET payment_problem = NULL WHERE id = ? AND payment_problem = "cancelled"')->execute([$id]);
                }
            }

            // Cancelling puts the articles back into stock; taking a cancelled order up again
            // removes them once more.
            if ($new['status'] === 'cancelled') {
                $new['payment_status'] = $this->orderEditing->cancelAndRestock(Order::find($id), $this->admin['id'])->paymentStatus;
            } elseif ($new['status'] !== $before['status']) {
                if ($before['status'] === 'cancelled') {
                    $this->orderEditing->takeStockAgain(Order::find($id));
                }
                $this->pdo->prepare('UPDATE orders SET status = ? WHERE id = ?')->execute([$new['status'], $id]);
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        // Nobody should be able to pay any longer if the order is paid or has just been cancelled.
        $isOpen = in_array($new['payment_status'], self::OPEN, true);
        if (in_array($before['payment_status'], self::OPEN, true) && (!$isOpen || ($new['status'] === 'cancelled' && $before['status'] !== 'cancelled'))) {
            $this->closePayments($id);
        }

        // If the order is paid now, its downloads can be sent.
        $this->downloads->release($order['order_number']);

        // The email comes last: it can't be taken back if saving fails.
        if ($notify) {
            Mailer::sendOrderStatusUpdate($new + $order) || $this->flash('error', __('admin.mail_failed'));
        }
    }

    /**
     * Nobody shall pay at PayPal/Stripe any more, for what they started earlier.
     *
     * @param int $orderId Id of the order
     * @return void
     */
    private function closePayments(int $orderId): void
    {
        $this->container->make(CheckoutService::class)->closePayments(Order::find($orderId));
    }

    /**
     * POST /admin/orders/bulk - one action for all ticked orders: a new status, delivery notes or a packing list.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function bulk(Request $request): Response
    {
        // Stop if the form does not come from a page of this shop, see Core\Csrf.
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        // At most 200 whole numbers, each only once. Whatever else was sent is dropped.
        $ids = array_slice(array_unique(array_filter(array_map('intval', array_filter((array)$request->post('ids', []), 'is_scalar')))), 0, 200);
        $action = (string)$request->post('action', '');
        // Afterwards back to the list with the same filters
        $back = '/admin/orders' . (($filter = http_build_query(array_filter(['status' => (string)$request->post('status', ''), 'type' => (string)$request->post('type', '')]))) ? '?' . $filter : '');
        $orders = array_filter(array_map(fn ($id) => Order::find($id), $ids), fn ($order) => $order && AdminShops::may($order->shopId));
        if (!$orders) {
            $this->flash('error', __('admin.bulk.none'));
            return $this->redirect($back);
        }
        // Papers to print: one PDF for all orders. Downloads are not shipped, so orders with
        // nothing else are left out.
        if (in_array($action, ['delivery', 'packing'], true)) {
            $orders = array_filter($orders, fn ($order) => needsShipping($order->items()));
            if (!$orders) {
                $this->flash('error', __('admin.bulk.only_downloads'));
                return $this->redirect($back);
            }
            $papers = new ShippingPapers();
            return self::pdf($action === 'delivery' ? $papers->deliveryNotes($orders) : $papers->packingList($orders), $action === 'delivery' ? 'delivery-notes' : 'packing-list');
        }
        // Only these may be set for many orders at once; the others have consequences that need a
        // closer look.
        if (!in_array($action, ['processing', 'shipped', 'completed'], true)) {
            return $this->redirect($back);
        }
        $done = 0;
        // Change one order after the other. One that can't be changed is noted and doesn't stop the
        // rest.
        $skipped = [];
        foreach ($orders as $order) {
            $row = $this->fetchOrder($order->id);
            if (in_array($row['status'], ['cancelled', 'refunded'], true)) { // to be reopened one at a time, on purpose
                $skipped[] = $row['order_number'];
            } elseif ($row['status'] !== $action) {
                try {
                    Shop::during($order->shopId, fn () => $this->change($row, ['status' => $action], FormState::fields(['status' => $row['status']]), (bool)$request->post('notify_customer')));
                    $done++;
                } catch (\RuntimeException $e) { // changed in this very moment
                    $skipped[] = $row['order_number'];
                }
            }
        }
        $this->flash('success', __('admin.bulk.done', ['n' => $done]));
        if ($skipped) {
            $this->flash('error', __('admin.bulk.skipped', ['numbers' => implode(', ', $skipped)]));
        }
        return $this->redirect($back);
    }

    /**
     * GET /admin/orders/export - the list as shown, one line per article.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function export(Request $request): Response
    {
        // One line per article. The order's own columns repeat on each of them, as spreadsheets
        // expect it.
        $rows = [];
        $items = $this->pdo->prepare('SELECT * FROM order_items WHERE order_id = ? ORDER BY id');
        foreach ($this->filtered($request)[0] as $o) {
            $items->execute([$o['id']]);
            // An order without articles still gets a line.
            foreach ($items->fetchAll() ?: [[]] as $item) {
                $rows[] = [
                    $o['order_number'], $o['created_at'], $o['status'], $o['payment_method'], $o['payment_status'], $o['customer_email'],
                    $o['shipping_name'], $o['shipping_address1'], $o['shipping_address2'], $o['shipping_postal_code'], $o['shipping_city'], $o['shipping_country'],
                    $item['sku'] ?? '', $item['product_name'] ?? '', $item['option_summary'] ?? '', (int)($item['quantity'] ?? 0), (float)($item['unit_price'] ?? 0), (float)($item['tax_rate_percent'] ?? 0),
                    (float)$o['subtotal'], $o['coupon_code'], (float)$o['discount_total'], (float)$o['shipping_cost'], (float)$o['tax_total'], (float)$o['total'], $o['tracking_number'],
                ];
            }
        }
        return Csv::download(Csv::write([
            'order_number', 'date', 'status', 'payment_method', 'payment_status', 'email', 'name', 'address1', 'address2', 'postal_code', 'city', 'country',
            'sku', 'article', 'options', 'quantity', 'unit_price', 'tax_rate', 'order_subtotal', 'coupon', 'order_discount', 'order_shipping', 'order_tax', 'order_total', 'tracking_number',
        ], $rows), 'orders');
    }

    /**
     * Sends a PDF. "inline" lets the browser show it instead of saving it.
     *
     * @param string $content The PDF file itself
     * @param string $name    File name for saving it
     * @return Response
     */
    private static function pdf(string $content, string $name): Response
    {
        return Response::html($content)->withHeader('Content-Type', 'application/pdf')->withHeader('Content-Disposition', 'inline; filename="' . $name . '.pdf"')->withHeader('Cache-Control', 'no-store');
    }

    /**
     * GET /admin/orders/create - the manual order-entry form (e.g. a phone order). Available to
     * managers and Super Admin (the 'orders' capability - see AdminAuth::CAPABILITIES).
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function create(Request $request): Response
    {
        return $this->render('orders/create', $this->createFormData([]));
    }

    /**
     * POST /admin/orders/create - validates and creates a manually-entered order via
     * Services\OrderEditingService::createManualOrder().
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function store(Request $request): Response
    {
        // Stop if the form does not come from a page of this shop, see Core\Csrf.
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }

        // For a registered customer, or for a guest if none was chosen
        $customer = null;
        $customerId = (int)$request->post('customer_id', 0);
        if ($customerId) {
            $stmt = $this->pdo->prepare('SELECT * FROM customers WHERE id = ? AND shop_id = ' . Shop::id());
            $stmt->execute([$customerId]);
            $customer = $stmt->fetch() ?: null;
        }

        // The service checks and saves everything. If something is wrong, the form appears again
        // with the reason.
        try {
            $order = $this->orderEditing->createManualOrder($request->all(), $customer, $this->admin['id']);
        } catch (\RuntimeException $e) {
            return $this->render('orders/create', $this->createFormData([$this->reason($e)]));
        }

        // If it is entered as paid, its downloads can be sent right away.
        $this->downloads->release($order->orderNumber);
        $this->flash('success', __('admin.orders.create.flash_created', ['number' => $order->orderNumber]));
        return $this->redirect('/admin/orders/' . $order->id);
    }

    /**
     * POST /admin/orders/{id}/items - applies a line-item add/remove/quantity change to an existing
     * order via Services\OrderEditingService::applyLineItemChanges().
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function saveItems(Request $request): Response
    {
        // Stop if the form does not come from a page of this shop, see Core\Csrf.
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        $id = (int)$request->routeParam('id', 0);
        $order = Order::find($id);
        if (!$order) {
            $this->flash('error', __('admin.order_view.not_found'));
            return $this->redirect('/admin/orders');
        }

        // The service checks the changes, moves the stock and calculates the new total.
        try {
            $edited = $this->orderEditing->applyLineItemChanges($order, $request->all(), $this->admin['id']);
            if ($edited->canPayOnline() && abs($edited->total - $order->total) >= 0.01) {
                $this->closePayments($id); // they ask for the old total
            }
            $this->downloads->release($order->orderNumber);
            $this->flash('success', __('admin.orders.edit.flash_saved'));
        } catch (\RuntimeException $e) {
            $this->flash('error', $this->reason($e));
        }

        return $this->redirect('/admin/orders/' . $id);
    }

    /**
     * GET /admin/orders/{id}/invoice and .../invoice.xml - the invoice of an order.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function invoice(Request $request): Response
    {
        $stmt = $this->pdo->prepare('SELECT * FROM invoices WHERE order_id = ? LIMIT 1');
        $stmt->execute([(int)$request->routeParam('id', 0)]);
        return InvoiceGenerator::response($stmt->fetch() ?: null, str_ends_with($request->path(), '.xml'));
    }

    /**
     * POST /admin/orders/{id}/resend-invoice - re-sends the order's
     * already-generated invoice PDF to the customer (Services\Mailer::sendInvoiceEmail()).
     * Available to managers too (->capability('orders'), same as
     * create/edit) - unlike cancel, sending an email has no financial or
     * stock effect. Only ever shown/reachable when the order actually has
     * an invoice yet (same guard the "Download Invoice" link already uses).
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function resendInvoice(Request $request): Response
    {
        // Stop if the form does not come from a page of this shop, see Core\Csrf.
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        $id = (int)$request->routeParam('id', 0);
        $order = $this->fetchOrder($id);
        if (!$order) {
            $this->flash('error', __('admin.order_view.not_found'));
            return $this->redirect('/admin/orders');
        }

        // An invoice is created once and then kept, so there is either a file to send or nothing.
        $invStmt = $this->pdo->prepare('SELECT * FROM invoices WHERE order_id = ? LIMIT 1');
        $invStmt->execute([$id]);
        $invoice = $invStmt->fetch();
        if (!$invoice || !InvoiceGenerator::file($invoice)) {
            $this->flash('error', __('admin.orders.resend.no_invoice'));
            return $this->redirect('/admin/orders/' . $id);
        }

        // send...() says whether the mail server has accepted it.
        if (Mailer::sendInvoiceEmail($order, $invoice)) {
            $this->flash('success', __('admin.orders.resend.flash_sent', ['email' => $order['customer_email']]));
        } else {
            $this->flash('error', __('admin.orders.resend.flash_failed'));
        }

        return $this->redirect('/admin/orders/' . $id);
    }

    /**
     * POST /admin/orders/{id}/send-payment-reminder - manually sends a
     * payment-reminder email for this order right now, regardless of the
     * Admin -> Settings -> Payment Reminders automatic-send toggle (that
     * setting only controls the daily cron sweep, not this button). Same
     * 'orders' capability as resendInvoice() - sending an email has no
     * financial/stock effect. Available whenever the order is still
     * unpaid, even if a reminder was already sent before (a manager may
     * reasonably want to send a second one).
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function sendPaymentReminderNow(Request $request): Response
    {
        // Stop if the form does not come from a page of this shop, see Core\Csrf.
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        $id = (int)$request->routeParam('id', 0);
        $order = $this->fetchOrder($id);
        if (!$order) {
            $this->flash('error', __('admin.order_view.not_found'));
            return $this->redirect('/admin/orders');
        }
        // A reminder only makes sense if the order is still open.
        if ($order['payment_status'] !== 'pending' || in_array($order['status'], ['cancelled', 'refunded'], true)) {
            $this->flash('error', __('admin.orders.payment_reminder.not_unpaid'));
            return $this->redirect('/admin/orders/' . $id);
        }

        if ($this->paymentReminders->sendReminder($order)) {
            $this->flash('success', __('admin.orders.payment_reminder.flash_sent', ['email' => $order['customer_email']]));
        } else {
            $this->flash('error', __('admin.orders.payment_reminder.flash_failed'));
        }

        return $this->redirect('/admin/orders/' . $id);
    }

    /**
     * POST /admin/orders/{id}/cancel - "delete" an order (never a real SQL
     * DELETE - see Services\OrderEditingService::cancelAndRestock()'s
     * docblock and sql/schema.sql's order_edit_log comment). Gated
     * separately from the rest of this controller
     * (->capability('orders_delete') in src/routes/admin.php) - Super
     * Admin only, the one irreversible action in this feature.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function cancel(Request $request): Response
    {
        // Stop if the form does not come from a page of this shop, see Core\Csrf.
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        $id = (int)$request->routeParam('id', 0);
        $order = Order::find($id);
        if (!$order) {
            $this->flash('error', __('admin.order_view.not_found'));
            return $this->redirect('/admin/orders');
        }

        // The money first: if the provider refuses, the order stays as it is
        if ($request->post('refund') && AdminAuth::can('refunds') && ($amount = $this->refunds->refundable($order)) > 0) {
            if (!$this->sendRefund(fn () => $this->refunds->refund($order, $amount, '', $this->admin['id'], (int)$request->post('refund_count', -1)))) {
                return $this->redirect('/admin/orders/' . $id);
            }
        }
        // Cancel, and put the articles back into stock. Payments still under way are stopped.
        $cancelled = $this->orderEditing->cancelAndRestock($order, $this->admin['id']);
        if (in_array($cancelled->paymentStatus, self::OPEN, true)) {
            $this->closePayments($id);
        }
        $this->flash('success', __('admin.orders.cancel.flash_cancelled'));
        return $this->redirect('/admin/orders/' . $id);
    }

    /**
     * POST /admin/orders/{id}/refund - sends money back through PayPal/Stripe.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function refund(Request $request): Response
    {
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        $id = (int)$request->routeParam('id', 0);
        if (!$order = Order::find($id)) {
            $this->flash('error', __('admin.order_view.not_found'));
            return $this->redirect('/admin/orders');
        }
        $amount = (float)str_replace(',', '.', trim((string)$request->post('amount', '')));
        $this->sendRefund(fn () => $this->refunds->refund($order, $amount, trim((string)$request->post('reason', '')), $this->admin['id'], (int)$request->post('refund_count', -1)));
        return $this->redirect('/admin/orders/' . $id);
    }

    /**
     * POST /admin/orders/{id}/refund/{refundId} - settles a refund the provider gave no clear answer to.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function settleRefund(Request $request): Response
    {
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        $id = (int)$request->routeParam('id', 0);
        $action = (string)$request->post('action', '');
        if (($order = Order::find($id)) && in_array($action, ['retry', 'completed', 'failed'], true)) {
            $this->sendRefund(fn () => $this->refunds->settle($order, (int)$request->routeParam('refundId', 0), $action, $this->admin['id']), $action);
        }
        return $this->redirect('/admin/orders/' . $id);
    }

    /**
     * POST /admin/orders/{id}/downloads - action=send (the same link again) or renew (new period, counters and link)
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function downloads(Request $request): Response
    {
        // Stop if the form does not come from a page of this shop, see Core\Csrf.
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        $id = (int)$request->routeParam('id', 0);
        if (!$order = Order::find($id)) {
            $this->flash('error', __('admin.order_view.not_found'));
            return $this->redirect('/admin/orders');
        }
        $state = $this->downloads->state($order);
        // "renew" starts the period again with a new link; "send" only repeats the email.
        if ($request->post('action') === 'renew' && in_array($state, ['open', 'expired'], true)) {
            $this->downloads->renew($order);
            $state = 'open';
        }
        if ($state !== 'open') {
            $this->flash('error', __('admin.order_downloads.not_open'));
        } elseif ($this->downloads->send($order->orderNumber)) {
            $this->flash('success', __('admin.order_downloads.sent'));
        } else {
            $this->flash('error', __('admin.mail_failed'));
        }
        return $this->redirect('/admin/orders/' . $id);
    }

    /**
     * POST /admin/orders/{id}/license-keys: license keys that staff have made for this order
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function licenseKeys(Request $request): Response
    {
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        $id = (int)$request->routeParam('id', 0);
        if (!$order = Order::find($id)) {
            $this->flash('error', __('admin.order_view.not_found'));
            return $this->redirect('/admin/orders');
        }
        try {
            $isSent = $this->downloads->giveKeys($order, (int)$request->post('item_id', 0), (string)$request->post('license_keys', ''));
            $this->flash($isSent ? 'success' : 'error', __($isSent ? 'admin.license_keys.sent' : 'admin.license_keys.not_sent'));
        } catch (\RuntimeException $e) {
            if (get_class($e) !== \RuntimeException::class) {
                throw $e; // a database error is not for reading
            }
            $this->flash('error', $e->getMessage());
        }
        return $this->redirect('/admin/orders/' . $id);
    }

    /**
     * Runs $send, which asks the payment provider for a refund, and tells the
     * person how it went; $expected is another status that counts as good news.
     * Returns true only if the money is on its way.
     *
     * @param callable(): string $send     Asks the payment provider for the refund and returns the result
     * @param string             $expected Status to report as a success
     * @return bool
     */
    private function sendRefund(callable $send, string $expected = 'completed'): bool
    {
        try {
            $status = $send();
        } catch (\Throwable $e) {
            $this->flash('error', $this->reason($e));
            return false;
        }
        $this->flash(in_array($status, ['completed', $expected], true) ? 'success' : 'error', __('admin.refund.flash_' . $status));
        return $status === 'completed';
    }

    /**
     * Shared view-data builder for create()/a failed store() - every active product/shipping
     * method/customer the form's dropdowns need, plus whatever validation errors (if any) should be
     * shown above it.
     *
     * @param string[] $errors Messages to show
     * @return array<string, mixed>
     */
    private function createFormData(array $errors): array
    {
        $products = $this->pdo->query('SELECT p.*, t.rate AS tax_rate_percent FROM products p LEFT JOIN tax_rates t ON t.id = p.tax_rate_id WHERE p.status = "active" AND ' . Product::inShopSql() . ' ORDER BY p.name')->fetchAll();
        $shippingMethods = $this->container->make(TranslationOverlay::class)->applyToNames('shipping_methods', $this->pdo->query('SELECT id, name FROM shipping_methods WHERE shop_id = ' . Shop::id() . ' AND is_active = 1 ORDER BY sort_order, id')->fetchAll());
        $customers = $this->pdo->query('SELECT id, first_name, last_name, email FROM customers WHERE shop_id = ' . Shop::id() . ' AND status = "active" ORDER BY first_name, last_name')->fetchAll();
        return compact('errors', 'products', 'shippingMethods', 'customers') + ['pageTitle' => __('admin.orders.create.title')];
    }

    /**
     * Looks up one order by numeric ID, joined with its customer/guest email - shared by show() and
     * save() so both always see the exact same shape of order row.
     *
     * @param int $id Id of the order
     * @return array<string, mixed>|null
     */
    private function fetchOrder(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT o.*, COALESCE(c.email, o.guest_email) AS customer_email
             FROM orders o LEFT JOIN customers c ON c.id = o.customer_id
             WHERE o.id = ?"
        );
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Small prepare+execute+fetchAll shortcut - used for the order's line items and payments, both
     * simple "everything for this order_id" queries.
     *
     * @param string                      $sql    SQL with ? in place of the values
     * @param array<int, int|string|null> $params Values for the ? in $sql, in the same order
     * @return array<int, array<string, mixed>>
     */
    private function fetchAll(string $sql, array $params): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}
