<?php

namespace ShopRex\Controllers\Admin;

use ShopRex\Core\Auth\AdminShops;
use ShopRex\Core\Container;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Payment\PaymentMethods;
use ShopRex\Services\AnnualReportGenerator;
use ShopRex\Services\SettingsRepository;
use ShopRex\Support\Csv;

/**
 * read-only reporting page, no forms.
 * Gives a super admin/manager a bird's-eye view of the shop's money:
 * total revenue, refunds, pending payments, average order value, a
 * 6-month revenue trend, the recent transaction ledger, and a breakdown
 * by payment method. Exists as its own controller because it's pure
 * aggregation across `orders`/`transactions` - nothing here is a single
 * entity being created/edited, so it doesn't fit any CRUD shape.
 */
final class FinanceAdminController extends AdminCrudController
{
    /**
     * Raw database handle for this controller's read-only aggregate queries against
     * `orders`/`transactions`.
     *
     * @var \PDO
     */
    private readonly \PDO $pdo;
    /** @var AnnualReportGenerator */
    private readonly AnnualReportGenerator $annualReportGenerator;
    /**
     * Used here just to read the payment-reminder days threshold, for the "Overdue Unpaid Orders" list
     * below (Services\PaymentReminderService uses the same setting for its own eligibility query).
     *
     * @var SettingsRepository
     */
    private readonly SettingsRepository $settings;

    /**
     * Gets what the actions of this page work with: the database, the annual report and the shop's
     * settings. The container hands it out, so that everything in one request shares the same
     * objects.
     *
     * @param Request   $request   The request being answered
     * @param Container $container Hands out the services, see src/container.php
     */
    public function __construct(Request $request, Container $container)
    {
        parent::__construct($request, $container);
        $this->pdo = $container->make(\PDO::class);
        $this->annualReportGenerator = $container->make(AnnualReportGenerator::class);
        $this->settings = $container->make(SettingsRepository::class);
    }

    /**
     * GET /admin/finance - computes every figure/table on the finance dashboard in one request; every
     * query below excludes `is_test_account`/`is_test_order` data (see claude_architecture.md's "Test
     * accounts" section) so demo/test orders never inflate real revenue figures.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function index(Request $request): Response
    {
        // Only orders that actually got paid, and never a test order -
        // COALESCE(...,0) turns "no matching rows" (SUM() would return
        // NULL) into a clean 0.00 instead of null arithmetic downstream.
        $shops = AdminShops::sql();
        $ofOrder = AdminShops::sql('o.shop_id');
        $totalRevenue = (float)$this->pdo->query("SELECT COALESCE(SUM(total / exchange_rate),0) FROM orders WHERE {$shops} AND payment_status = 'paid' AND is_test_order = 0")->fetchColumn();
        // Refund amounts in `transactions` are stored negative (see
        // OrderAdminController::save()), so SUM(-amount) flips the sign
        // back to a positive "total refunded" figure for display.
        $totalRefunded = (float)$this->pdo->query("SELECT COALESCE(SUM(-t.amount / COALESCE(o.exchange_rate, 1)),0) FROM transactions t LEFT JOIN orders o ON o.id = t.order_id WHERE $ofOrder AND t.type = 'refund'")->fetchColumn();
        $pendingPayments = (float)$this->pdo->query("SELECT COALESCE(SUM(total / exchange_rate),0) FROM orders WHERE {$shops} AND payment_status = 'pending' AND status NOT IN ('cancelled', 'refunded') AND is_test_order = 0")->fetchColumn();
        $avgOrderValue = (float)$this->pdo->query("SELECT COALESCE(AVG(total / exchange_rate),0) FROM orders WHERE {$shops} AND payment_status = 'paid' AND is_test_order = 0")->fetchColumn();
        // Shown separately (not folded into the real-money figures above)
        // just so an admin can see how much test traffic exists, without
        // it affecting any dollar amount.
        $testOrderCount = (int)$this->pdo->query("SELECT COUNT(*) FROM orders WHERE {$shops} AND is_test_order = 1")->fetchColumn();

        // Revenue/order-count grouped by calendar month - DATE_FORMAT(...,
        // '%Y-%m') collapses every order's timestamp down to just its
        // year-month, so GROUP BY produces one row per month. Newest 6
        // months only (LIMIT 6 after ORDER BY ym DESC).
        $monthly = $this->pdo->query(
            "SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, SUM(total / exchange_rate) AS revenue, COUNT(*) AS orders
             FROM orders WHERE {$shops} AND payment_status = 'paid' AND is_test_order = 0
             GROUP BY ym ORDER BY ym DESC LIMIT 6"
        )->fetchAll();

        // Raw ledger of every sale/refund/manual entry, newest first,
        // capped at the most recent 30 - LEFT JOINs (not INNER) because a
        // transaction might not have an associated order or a recorded
        // admin (e.g. a system-generated entry).
        $transactions = $this->pdo->query(
            "SELECT t.*, o.order_number, COALESCE(o.currency, '') AS currency, a.username AS created_by_name
             FROM transactions t
             LEFT JOIN orders o ON o.id = t.order_id
             LEFT JOIN admin_users a ON a.id = t.created_by
             WHERE $ofOrder ORDER BY t.created_at DESC LIMIT 30"
        )->fetchAll();

        $paymentMethodBreakdown = $this->pdo->query(
            "SELECT payment_method, COUNT(*) AS cnt, COALESCE(SUM(total / exchange_rate),0) AS revenue
             FROM orders WHERE {$shops} AND payment_status = 'paid' AND is_test_order = 0 GROUP BY payment_method"
        )->fetchAll();

        // Sales of this year by country and tax rate, in the shop's currency: what a tax return for
        // sales to other countries (e.g. the One-Stop-Shop of the EU) asks for.
        $byCountry = $this->pdo->query(
            "SELECT COALESCE(o.shipping_country_code, '') AS country, o.tax_treatment, oi.tax_rate_percent AS rate,
                    SUM((oi.total_price - oi.discount_amount) / o.exchange_rate) AS gross, SUM(oi.tax_amount / o.exchange_rate) AS tax, COUNT(DISTINCT o.id) AS orders
             FROM orders o JOIN order_items oi ON oi.order_id = o.id
             WHERE $ofOrder AND o.payment_status = 'paid' AND o.is_test_order = 0 AND o.created_at >= DATE_FORMAT(CURDATE(), '%Y-01-01')
             GROUP BY country, o.tax_treatment, rate ORDER BY country, rate DESC"
        )->fetchAll();

        // Every year that has at least one paid, non-test order - populates
        // the Annual Report card's year picker. Newest first.
        $reportYears = array_column(
            $this->pdo->query(
                "SELECT DISTINCT YEAR(created_at) AS y FROM orders WHERE {$shops} AND payment_status = 'paid' AND is_test_order = 0 ORDER BY y DESC"
            )->fetchAll(),
            'y'
        );

        // Orders eligible for (or already sent) a payment reminder:
        // same "pending, no-gateway-auto-capture method, not a test order,
        // past the configured days threshold" query
        // Services\PaymentReminderService::runAutomaticReminders() uses -
        // just for visibility here, not a send action (that stays a
        // single code path on the order detail page - see
        // Controllers\Admin\OrderAdminController::sendPaymentReminderNow()).
        $reminderDays = max(1, (int)$this->settings->get('payment_reminder_days', '7'));
        $overdueUnpaidOrders = $this->pdo->prepare(
            "SELECT o.id, o.order_number, o.created_at, o.total, o.currency, o.payment_method, o.payment_reminder_sent_at,
                    COALESCE(c.email, o.guest_email) AS customer_email
             FROM orders o LEFT JOIN customers c ON c.id = o.customer_id
             WHERE $ofOrder AND o.payment_status = 'pending'
               AND o.status NOT IN ('cancelled', 'refunded')
               AND o.payment_method IN ('" . implode("', '", PaymentMethods::REMINDABLE) . "')
               AND o.is_test_order = 0
               AND o.created_at <= NOW() - INTERVAL ? DAY
             ORDER BY o.created_at ASC"
        );
        $overdueUnpaidOrders->execute([$reminderDays]);
        $overdueUnpaidOrders = $overdueUnpaidOrders->fetchAll();

        return $this->render('finance/index', compact(
            'totalRevenue', 'totalRefunded', 'pendingPayments', 'avgOrderValue', 'testOrderCount',
            'monthly', 'transactions', 'paymentMethodBreakdown', 'byCountry', 'reportYears', 'overdueUnpaidOrders', 'reminderDays'
        ) + ['pageTitle' => __('admin.finance')]);
    }

    /**
     * GET /admin/finance/export?from=&to= - every booking of the period for
     * the accountant. Net goods, shipping and tax are the order's own, in
     * proportion to the booked amount (a partial refund is a part of each).
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function export(Request $request): Response
    {
        // The period from the address; without one, from January 1 until today.
        $ofOrder = AdminShops::sql('o.shop_id');
        $day = fn (string $key, string $default) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$request->get($key, '')) ? (string)$request->get($key) : $default;
        $stmt = $this->pdo->prepare(
            "SELECT t.*, o.order_number, o.currency, o.exchange_rate, o.tax_treatment, COALESCE(o.shipping_country_code, o.shipping_country) AS country, o.vat_id, o.payment_method, o.total, o.shipping_cost - o.shipping_tax AS shipping_net, o.tax_total, o.shipping_name, i.invoice_number,
                    (SELECT GROUP_CONCAT(DISTINCT TRIM(TRAILING '.' FROM TRIM(TRAILING '0' FROM oi.tax_rate_percent)) ORDER BY oi.tax_rate_percent SEPARATOR ' + ') FROM order_items oi WHERE oi.order_id = o.id) AS rates
             FROM transactions t LEFT JOIN orders o ON o.id = t.order_id LEFT JOIN invoices i ON i.order_id = o.id
             WHERE $ofOrder AND t.created_at >= ? AND t.created_at < ? + INTERVAL 1 DAY ORDER BY t.created_at, t.id"
        );
        $stmt->execute([$day('from', date('Y-01-01')), $day('to', date('Y-m-d'))]);
        $rows = [];
        // A booking may be only a part of the order, e.g. a partial refund. Tax and shipping are
        // then divided in the same proportion, and the goods are the rest.
        foreach ($stmt as $t) {
            $share = (float)$t['total'] ? (float)$t['amount'] / (float)$t['total'] : 0.0;
            $tax = round((float)$t['tax_total'] * $share, 2);
            $shipping = round((float)$t['shipping_net'] * $share, 2);
            $rows[] = [$t['created_at'], $t['type'], $t['order_number'], $t['invoice_number'], $t['shipping_name'], $t['payment_method'], round((float)$t['amount'] - $tax - $shipping, 2), $shipping, $tax, $t['rates'], (float)$t['amount'], $t['currency'] ?: (string)getSetting('currency', 'EUR'), __((string)$t['note']), (float)($t['exchange_rate'] ?? 1), $t['country'], $t['tax_treatment'], $t['vat_id']];
        }
        return Csv::download(Csv::write(['date', 'type', 'order_number', 'invoice_number', 'name', 'payment_method', 'net_goods', 'net_shipping', 'tax', 'tax_rates', 'amount', 'currency', 'note', 'exchange_rate', 'country', 'tax_treatment', 'vat_id'], $rows), 'bookings');
    }

    /**
     * GET /admin/finance/annual-report?year=YYYY - streams a generated PDF
     * (Services\AnnualReportGenerator) listing every paid, non-test order
     * in that year, inline (same Content-Disposition pattern
     * Controllers\Storefront\OrderController::downloadInvoice() already
     * uses) so it opens straight in the browser, printable immediately.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function annualReport(Request $request): Response
    {
        $year = (int)$request->get('year', date('Y'));
        // A sane range check, not a real validation need (the query below
        // is fully parameterized) - just avoids generating a technically-valid
        // but meaningless report for e.g. year 0 or year 99999 from a
        // tampered/typo'd query string.
        if ($year < 2000 || $year > (int)date('Y') + 1) {
            $year = (int)date('Y');
        }

        $ofOrder = AdminShops::sql('o.shop_id');
        $orders = $this->pdo->prepare(
            "SELECT o.order_number, o.created_at, COALESCE(c.email, o.guest_email) AS customer_email,
                    ROUND((o.subtotal - o.discount_total) / o.exchange_rate, 2) AS subtotal, ROUND(o.shipping_cost / o.exchange_rate, 2) AS shipping_cost,
                    ROUND(o.tax_total / o.exchange_rate, 2) AS tax_total, ROUND(o.total / o.exchange_rate, 2) AS total
             FROM orders o LEFT JOIN customers c ON c.id = o.customer_id
             WHERE $ofOrder AND o.payment_status = 'paid' AND o.is_test_order = 0 AND o.created_at >= ? AND o.created_at < ?
             ORDER BY o.created_at ASC"
        );
        $orders->execute(["$year-01-01", ($year + 1) . '-01-01']);
        $orders = $orders->fetchAll();

        $pdfBytes = $this->annualReportGenerator->generate($year, $orders);

        return Response::html($pdfBytes)
            ->withHeader('Content-Type', 'application/pdf')
            ->withHeader('Content-Disposition', 'inline; filename="annual-report-' . $year . '.pdf"')
            ->withHeader('Content-Length', (string)strlen($pdfBytes))
            ->withHeader('X-Content-Type-Options', 'nosniff');
    }
}
