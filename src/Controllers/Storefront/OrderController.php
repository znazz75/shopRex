<?php

namespace ShopRex\Controllers\Storefront;

use ShopRex\Core\Auth\AdminAuth;
use ShopRex\Core\Auth\CustomerAuth;
use ShopRex\Core\Container;
use ShopRex\Core\Controller;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Models\Order;
use ShopRex\Services\Downloads;
use ShopRex\Services\InvoiceGenerator;

/**
 * Order confirmation page and invoice PDF download - both are pages that
 * disclose a customer's personal order details, so both are access-
 * controlled (see isAccessible() and downloadInvoice() below). Without
 * that, anyone who sees or guesses an order number could view another
 * customer's name, address, email and purchases (docs/SECURITY_AUDIT.md
 * finding #4).
 */
final class OrderController extends Controller
{
    /** @var \PDO */
    private readonly \PDO $pdo; // Raw DB handle for the invoice-existence/invoice-row lookups below.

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
     * Shows the "thank you for your order" confirmation page. Access is
     * gated by isAccessible() below (order owner, an admin, or the guest
     * who just placed it) rather than the order number alone being
     * sufficient - see this class's docblock for why.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function confirmation(Request $request): Response
    {
        $orderNumber = (string)$request->routeParam('orderNumber', '');
        $order = Order::findByNumber($orderNumber);

        if (!$order) {
            $html = $this->view->render('order/not_found', ['pageTitle' => __('order.not_found_title')]);
            return Response::html($html, 404);
        }

        if (!$this->isAccessible($order, $request)) {
            // Same "not found" response/status intentionally reused for
            // "exists but you can't see it" (403) as for "doesn't exist"
            // (404 above) - avoids confirming to an unauthorized visitor
            // that a given order number is real.
            $html = $this->view->render('order/not_found', ['pageTitle' => __('order.not_found_title')]);
            return Response::html($html, 403);
        }

        $downloads = $this->container->make(Downloads::class);
        $downloads->release($order->orderNumber); // in case the request that booked the payment was cut off
        $order = Order::findByNumber($order->orderNumber);
        $downloadState = $downloads->state($order);
        $downloadFiles = $downloads->forOrder($order);
        $licenseKeys = $downloads->keysOf($order);
        $items = $order->items();

        $invoiceStmt = $this->pdo->prepare('SELECT * FROM invoices WHERE order_id = ? LIMIT 1');
        $invoiceStmt->execute([$order->id]);
        $invoice = $invoiceStmt->fetch();
        $invoiceExists = (bool)$invoice;
        $hasXml = $invoice && InvoiceGenerator::xmlFile($invoice) !== null;

        $paymentCancelled = $request->get('payment', '') === 'cancelled' && $order->canPayOnline();
        // Thanks are for the first visit; later this is simply the page of the order.
        $justOrdered = !$paymentCancelled && $request->session()->get('thank_for_order') === $order->id;
        if ($justOrdered) {
            $request->session()->remove('thank_for_order');
        }
        $pageTitle = $justOrdered ? __('order.confirmation_title') : __('order.heading', ['number' => $order->orderNumber]);

        return $this->render('order/confirmation', compact('order', 'items', 'invoiceExists', 'hasXml', 'paymentCancelled', 'justOrdered', 'downloadState', 'downloadFiles', 'licenseKeys', 'pageTitle'));
    }

    /**
     * Streams the order's invoice PDF. Whoever may see the confirmation page
     * may also use the download link on it.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function downloadInvoice(Request $request): Response
    {
        $orderNumber = (string)$request->routeParam('orderNumber', '');
        $order = Order::findByNumber($orderNumber);

        if (!$order) {
            return Response::error(__('order.not_found_text'), 404);
        }

        // Same rule as the page with the download link (owner, admin, or the
        // guest who just placed this order) - without it anyone who knew an
        // order number could pull another customer's invoice.
        if (!$this->isAccessible($order, $request)) {
            return Response::error(__('order.not_found_text'), 403);
        }

        $invStmt = $this->pdo->prepare('SELECT * FROM invoices WHERE order_id = ? LIMIT 1');
        $invStmt->execute([$order->id]);
        $invoice = $invStmt->fetch();

        // .../invoice.xml is the data of an e-invoice, which only some have
        $isXml = str_ends_with($request->path(), '.xml');
        $path = $invoice ? ($isXml ? InvoiceGenerator::xmlFile($invoice) : InvoiceGenerator::file($invoice)) : null;
        if ($path === null) {
            return Response::error(__('order.invoice_not_ready'), 404);
        }

        $pdfBytes = (string)file_get_contents($path);
        return Response::html($pdfBytes)
            ->withHeader('Content-Type', $isXml ? 'application/xml' : 'application/pdf')
            ->withHeader('Content-Disposition', ($isXml ? 'attachment' : 'inline') . '; filename="' . preg_replace('/[^A-Za-z0-9._-]+/', '-', $invoice['invoice_number']) . ($isXml ? '.xml"' : '.pdf"'))
            // X-Content-Type-Options: nosniff stops the browser from
            // second-guessing the declared Content-Type based on sniffed
            // file content.
            ->withHeader('Content-Length', (string)strlen($pdfBytes))
            ->withHeader('X-Content-Type-Options', 'nosniff');
    }

    /**
     * The three ways a visitor is allowed to view this order's
     * confirmation page: they own it (logged-in customer whose id matches),
     * they're an admin, or this is the guest who just placed it this same
     * browser session (see CheckoutController::process(), which sets
     * 'last_order_id' right after order creation) - that third case is what
     * lets a guest with no account see their own just-placed order without
     * requiring login. Delegates the actual decision to
     * Order::isAccessibleBy() so the rule lives on the model, not duplicated
     * across controllers.
     *
     * @param Order   $order   The order
     * @param Request $request The request being answered
     * @return bool
     */
    private function isAccessible(Order $order, Request $request): bool
    {
        $customer = CustomerAuth::current();
        $isAdmin = AdminAuth::current() !== null;
        $lastOrderId = $request->session()->get('last_order_id');
        $isJustPlaced = $lastOrderId !== null && (int)$lastOrderId === (int)$order->id;

        return $order->isAccessibleBy($customer, $isAdmin, $isJustPlaced);
    }
}
