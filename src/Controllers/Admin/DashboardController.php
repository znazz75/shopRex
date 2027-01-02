<?php

namespace ShopRex\Controllers\Admin;

use ShopRex\Core\Auth\AdminShops;
use ShopRex\Core\Auth\AdminAuth;
use ShopRex\Core\Container;
use ShopRex\Core\Request;
use ShopRex\Core\Response;

/**
 * Renders the admin back-office home page (the first screen after login) -
 * a mix of inventory health (product/low-stock counts, always shown) and
 * financial figures (revenue, order counts, recent orders, only shown to
 * Super Admins).   It's its own controller
 * rather than folded into another one because it's the one page every
 * admin lands on regardless of role, so it needs its own capability-gated
 * route ('dashboard', open to both roles) with extra internal gating for
 * the finance-flavored parts.
 */
final class DashboardController extends AdminCrudController
{
    /**
     * Shared PDO connection, pulled from the container - used directly here
     * (rather than through a Model) because this page is just read-only
     * aggregate counts, not entity CRUD.
     *
     * @var \PDO
     */
    private readonly \PDO $pdo;

    /**
     * Gets what the actions of this page work with: the database. The container hands it out, so
     * that everything in one request shares the same objects.
     *
     * @param Request   $request   The request being answered
     * @param Container $container Hands out the services, see src/container.php
     */
    public function __construct(Request $request, Container $container)
    {
        parent::__construct($request, $container);
        $this->pdo = $container->make(\PDO::class);
    }

    /**
     * Gathers the stats shown on the dashboard and renders the page - product/stock counts for
     * everyone, revenue and order figures only for Super Admins.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function index(Request $request): Response
    {
        // 'finance' capability is Super Admin-only (see AdminAuth::CAPABILITIES) -
        // reused here as a stand-in for "is this admin a Super Admin", since a
        // Manager shouldn't see revenue/order figures even though both roles can
        // view this page at all.
        $isSuperAdmin = AdminAuth::can('finance');
        $shops = AdminShops::sql(); // only numbers of the shops this account works for

        $productCount = (int)$this->pdo->query('SELECT COUNT(*) FROM products p WHERE ' . AdminShops::productSql())->fetchColumn();
        // "Low stock" = current stock at or below the per-product reorder
        // threshold. A product with variants is stocked per variant (its own
        // figure means nothing then), and archived products aren't restocked.
        $lowStock = $this->pdo->query(
            "SELECT * FROM (
                 SELECT p.id, p.name, p.sku, p.stock_quantity, p.stock_threshold FROM products p
                 WHERE " . AdminShops::productSql() . " AND p.status != 'archived' AND p.is_digital = 0 AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id)
                 UNION ALL
                 SELECT p.id, CONCAT(p.name, ' (', COALESCE((SELECT GROUP_CONCAT(ov.value ORDER BY po.sort_order SEPARATOR ', ') FROM product_variant_values vv
                     JOIN product_option_values ov ON ov.id = vv.product_option_value_id JOIN product_options po ON po.id = ov.product_option_id
                     WHERE vv.product_variant_id = pv.id), ''), ')'), COALESCE(pv.sku, p.sku), pv.stock_quantity, p.stock_threshold
                 FROM product_variants pv JOIN products p ON p.id = pv.product_id WHERE " . AdminShops::productSql() . " AND p.status != 'archived' AND p.is_digital = 0
             ) AS stock WHERE stock_quantity <= stock_threshold ORDER BY stock_quantity ASC, name ASC"
        )->fetchAll();
        $lowStockCount = count($lowStock);
        $lowStock = array_slice($lowStock, 0, 8);

        // Defaults used when the viewer isn't a Super Admin - keeps the view
        // template simple (it can always reference these keys) without leaking
        // real figures to a Manager.
        $revenueToday = 0.0;
        $revenueMonth = 0.0;
        $orderCount = 0;
        $pendingOrders = 0;
        $customerCount = 0;
        $testOrderCount = 0;
        $recentOrders = [];

        if ($isSuperAdmin) {
            // is_test_order = 0 / is_test_account = 0 excludes orders/customers created
            // via "is_test_account" test logins (see claude_architecture.md's Test accounts section) -
            // those are sandbox activity, not real sales, and must never appear in
            // financial totals.
            $revenueToday = (float)$this->pdo->query(
                "SELECT COALESCE(SUM(total / exchange_rate),0) FROM orders WHERE {$shops} AND payment_status = 'paid' AND is_test_order = 0 AND created_at >= CURDATE()"
            )->fetchColumn();
            $revenueMonth = (float)$this->pdo->query(
                "SELECT COALESCE(SUM(total / exchange_rate),0) FROM orders WHERE {$shops} AND payment_status = 'paid' AND is_test_order = 0 AND created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')"
            )->fetchColumn();
            $orderCount = (int)$this->pdo->query("SELECT COUNT(*) FROM orders WHERE {$shops} AND is_test_order = 0")->fetchColumn();
            $pendingOrders = (int)$this->pdo->query("SELECT COUNT(*) FROM orders WHERE {$shops} AND status = 'pending' AND is_test_order = 0")->fetchColumn();
            $customerCount = (int)$this->pdo->query("SELECT COUNT(*) FROM customers WHERE $shops AND is_test_account = 0")->fetchColumn();
            $testOrderCount = (int)$this->pdo->query("SELECT COUNT(*) FROM orders WHERE {$shops} AND is_test_order = 1")->fetchColumn();
            // LEFT JOIN + COALESCE so a guest checkout (no customers row, customer_id
            // is null) still shows an email address by falling back to the order's own
            // guest_email column.
            $recentOrders = $this->pdo->query(
                "SELECT o.*, COALESCE(c.email, o.guest_email) AS customer_email
                 FROM orders o LEFT JOIN customers c ON c.id = o.customer_id WHERE o.$shops
                 ORDER BY o.created_at DESC LIMIT 8"
            )->fetchAll();
        }

        // Nobody notices an email that wasn't sent, so say it here.
        $failedEmails = (int)$this->pdo->query("SELECT COUNT(*) FROM email_log WHERE $shops AND status = 'failed' AND created_at > NOW() - INTERVAL 7 DAY")->fetchColumn();

        $paymentProblems = AdminAuth::can('orders') ? $this->pdo->query("SELECT id, order_number, payment_problem FROM orders WHERE {$shops} AND payment_problem IS NOT NULL ORDER BY id DESC LIMIT 10")->fetchAll() : [];

        // Requests waiting for an answer, for whoever may handle them
        $waiting = [];
        foreach (['withdrawals' => "withdrawal_requests w JOIN orders o ON o.id = w.order_id WHERE o.$shops AND w.status IN ('submitted', 'under_review')", 'rma_tickets' => "rma_tickets r JOIN orders o ON o.id = r.order_id WHERE o.$shops AND r.status IN ('submitted', 'under_review')", 'contact_messages' => "contact_messages WHERE $shops AND status = 'new'", 'reviews' => "product_reviews WHERE $shops AND status = 'pending'"] as $capability => $from) {
            if (AdminAuth::can($capability)) {
                $waiting[$capability] = (int)$this->pdo->query("SELECT COUNT(*) FROM $from")->fetchColumn();
            }
        }
        if (AdminAuth::can('quotes') && getSetting('b2b_quotes_enabled', '0') === '1') {
            $waiting['quotes'] = (int)$this->pdo->query("SELECT COUNT(*) FROM quotes WHERE $shops AND status = 'requested'")->fetchColumn();
        }
        if (AdminAuth::can('error_log') && ($errors = \ShopRex\Support\ErrorLog::groups())) {
            $waiting['error_log'] = count($errors);
        }
        if (AdminAuth::can('license_keys') && ($orders = $this->container->make(\ShopRex\Services\LicenseKeys::class)->waitingOrders())) {
            $waiting['license_keys'] = count($orders);
        }
        if (AdminAuth::can('customers') && ($companies = $this->container->make(\ShopRex\Services\Companies::class)->pending())) {
            $waiting['customers'] = $companies;
        }

        return $this->render('dashboard/index', [
            'waiting' => $waiting,
            'waitingMails' => AdminAuth::can('mail_queue') ? $this->container->make(\ShopRex\Services\MailQueue::class)->waiting() : 0,
            'paymentProblems' => $paymentProblems,
            'failedEmails' => $failedEmails,
            'isSuperAdmin' => $isSuperAdmin, 'productCount' => $productCount, 'lowStockCount' => $lowStockCount,
            'lowStock' => $lowStock, 'revenueToday' => $revenueToday, 'revenueMonth' => $revenueMonth,
            'orderCount' => $orderCount, 'pendingOrders' => $pendingOrders, 'customerCount' => $customerCount,
            'testOrderCount' => $testOrderCount, 'recentOrders' => $recentOrders, 'pageTitle' => __('admin.dashboard'),
        ]);
    }
}
