<?php

namespace ShopRex\Controllers\Storefront;

use ShopRex\Core\Auth\AdminAuth;
use ShopRex\Core\Auth\CustomerAuth;
use ShopRex\Core\Container;
use ShopRex\Core\Controller;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Models\Cart;
use ShopRex\Models\Page;
use ShopRex\Payment\PaymentMethods;
use ShopRex\Services\I18n;
use ShopRex\Services\Market;
use ShopRex\Models\Order;
use ShopRex\Services\AddressBook;
use ShopRex\Services\CheckoutException;
use ShopRex\Services\CheckoutService;
use ShopRex\Services\Countries;
use ShopRex\Services\SettingsRepository;
use ShopRex\Services\ShownSums;
use ShopRex\Services\Terms;

/**
 * Drives the checkout flow: showing the checkout page (shipping/payment
 * choice + order summary), placing the order, and handling the browser's
 * return from an external payment gateway (PayPal/Stripe). This last
 * piece - capture() below - is one of the highest-security-sensitivity
 * entry points in the app; see its own docblock and
 * docs/SECURITY_AUDIT.md finding #2 before changing anything here.
 */
final class CheckoutController extends Controller
{
    /** What was entered is kept in the session under this name until the order is placed. */
    private const DRAFT_KEY = 'checkout_draft';
    private const DRAFT = ['email', 'shipping_name', 'shipping_address1', 'shipping_address2', 'shipping_postal_code', 'shipping_city', 'shipping_country', 'customer_notes', 'payment_method'];

    /** @var Cart */
    private readonly Cart $cart; // The current visitor's shopping cart - re-read here to compute totals/shipping options and, in process(), to hand off to CheckoutService for order creation.
    /** @var \PDO */
    private readonly \PDO $pdo; // Raw DB handle (currently unused directly in this controller's own queries, but kept available for the container-provided pattern shared with sibling controllers).
    /** @var CheckoutService */
    private readonly CheckoutService $checkout; // Where the actual "create the order, charge/redirect to the gateway, verify a capture" logic lives - this controller is a thin HTTP-facing wrapper around it.
    /** @var SettingsRepository */
    private readonly SettingsRepository $settings; // Used here to check which payment methods are currently enabled for display.
    /** @var AddressBook */
    private readonly AddressBook $addresses;

    /**
     * Gets what the actions of this page work with: the cart, the database, the checkout, the
     * shop's settings and saved addresses. The container hands it out, so that everything in one
     * request shares the same objects.
     *
     * @param Request   $request   The request being answered
     * @param Container $container Hands out the services, see src/container.php
     */
    public function __construct(Request $request, Container $container)
    {
        parent::__construct($request, $container);
        $this->cart = $container->make(Cart::class);
        $this->pdo = $container->make(\PDO::class);
        $this->checkout = $container->make(CheckoutService::class);
        $this->settings = $container->make(SettingsRepository::class);
        $this->addresses = $container->make(AddressBook::class);
    }

    /**
     * Shows the checkout page: cart contents, shipping cost for the
     * selected (or default) shipping method, tax breakdown, and which
     * payment methods are actually available to this customer. Redirects
     * back to the cart if it's empty, since there's nothing to check out.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function index(Request $request): Response
    {
        if ($gone = $this->cart->removeUnavailable()) {
            $this->flash('error', __('cart.items_removed', ['names' => implode(', ', $gone)]));
            return $this->redirect('/cart');
        }
        $cart = $this->cart->getItems();
        if ($cart['coupon_problem']) {
            $this->cart->setCoupon('');
            $this->flash('error', __('coupon.dropped', ['reason' => $cart['coupon_problem']]));
            $cart = $this->cart->getItems();
        }
        $discount = $cart['discount'];
        $coupon = $cart['coupon'];
        $items = $cart['items'];

        if (empty($items)) {
            $this->flash('error', __('cart.empty'));
            return $this->redirect('/cart');
        }
        if ($shortfalls = $this->cart->shortfalls()) {
            $this->flash('error', $shortfalls[0]);
            return $this->redirect('/cart');
        }

        // Each shipping method's cost can depend on cart weight/subtotal/
        // quantity (e.g. free shipping over a threshold, per-kg rates), so
        // it's computed per method here rather than being a flat stored price.
        $shippingMethods = $this->cart->getActiveShippingMethods();
        foreach ($shippingMethods as &$method) {
            $method['cost'] = $this->cart->shippingCost((int)$method['id']);
            $method += Cart::totals($items, $method['cost']);
            $method['shown_cost'] = ShownSums::ofCart($cart, $method['cost'], $this->container->make(Market::class)->showsNet())['shipping'];
        }
        unset($method);

        // Whatever the shopper had selected (re-posted when they change
        // shipping method on this page) falls back to the first available
        // method if nothing was posted yet.
        $selectedShippingMethodId = (int)$request->post('shipping_method_id', $shippingMethods[0]['id'] ?? 0);
        $shipping = 0.0;
        foreach ($shippingMethods as $method) {
            if ((int)$method['id'] === $selectedShippingMethodId) {
                $shipping = $method['cost'];
                break;
            }
        }

        $isNet = $this->container->make(Market::class)->showsNet();
        $shown = ShownSums::ofCart($cart, $shipping, $isNet);

        $customer = CustomerAuth::current();

        // Only offer payment methods the shop has actually enabled in
        // Settings - 'invoice' additionally requires this specific
        // customer's account to have that permission (see
        // SettingsRepository::customerCanPayOnInvoice()), so it's not a
        // simple on/off setting like the others.
        $market = $this->container->make(Market::class);
        $addresses = $customer ? $this->addresses->all((int)$customer['id']) : [];
        $allowed = $this->settings->paymentMethodsFor($customer, $market->currency());
        $paymentFee = $market->shipping($this->settings->paymentFee('cash_on_delivery'));
        // What the page shows for each shipping method: the payment methods that go together with it,
        // and the sums with and without the fee for cash on delivery. 0 stands for "nothing is sent".
        $texts = function (float $cost) use ($cart, $isNet): array {
            $sum = ShownSums::ofCart($cart, $cost, $isNet);
            return ['shipping' => $cost > 0 ? formatPrice($sum['shipping']) : __('common.free'), 'total' => formatPrice($sum['total']), 'taxes' => taxLines($sum)];
        };
        $sums = [];
        foreach ($shippingMethods ?: [['id' => 0, 'cost' => 0.0, 'is_pickup' => null]] as $method) {
            $isPickup = $method['is_pickup'] === null && !needsShipping($items) ? null : (bool)$method['is_pickup'];
            $sums[(int)$method['id']] = [
                'methods' => array_values(array_filter($allowed, fn ($name) => PaymentMethods::fitsDelivery($name, $isPickup))),
                'plain'   => $texts($method['cost']),
                'withFee' => $texts(round($method['cost'] + $paymentFee, 2)),
            ];
        }
        $availablePaymentMethods = array_values(array_intersect($allowed, array_merge(...array_column($sums, 'methods'))));

        // What was entered before, if the order couldn't be placed or the country was changed; else the
        // customer's default address
        $saved = $addresses[0] ?? [];
        $entered = (array)$this->request->session()->get(self::DRAFT_KEY, []) + [
            'email' => $customer['email'] ?? '', 'shipping_name' => $saved['full_name'] ?? trim(($customer['first_name'] ?? '') . ' ' . ($customer['last_name'] ?? '')),
            'shipping_address1' => $saved['address_line1'] ?? '', 'shipping_address2' => $saved['address_line2'] ?? '', 'shipping_postal_code' => $saved['postal_code'] ?? '',
            'shipping_city' => $saved['city'] ?? '', 'shipping_country' => $saved['country'] ?? (getSetting('default_country', '') ?: __('checkout.default_country')), 'customer_notes' => '',
        ];
        // To choose from, if the shop sells abroad
        $countries = $market->isInternational() ? array_intersect_key(Countries::all(), $market->countries()) : [];
        $country = $market->country();
        $noDelivery = $market->isInternational() && !$shippingMethods && needsShipping($items);

        $pageTitle = __('checkout.title');
        $termsRequired = $this->container->make(Terms::class)->isRequired();
        $legalLinks = [];
        foreach (['{terms}' => 'terms-conditions', '{withdrawal}' => 'right-of-withdrawal', '{privacy}' => 'privacy-policy'] as $token => $slug) {
            $page = Page::findForSlugAndLanguage($slug, I18n::current(), $this->settings);
            $legalLinks[$token] = $page ? '<a href="' . e(rtrim(SITE_URL, '/') . '/page/' . $slug) . '" target="_blank">' . e($page->title) . newWindowHint() . '</a>' : '';
        }
        $cancelled = (bool)$request->get('cancelled');

        return $this->render('checkout/index', compact(
            'items', 'discount', 'coupon', 'shipping', 'shown',
            'shippingMethods', 'selectedShippingMethodId', 'customer', 'addresses',
            'availablePaymentMethods', 'paymentFee', 'sums', 'pageTitle', 'cancelled', 'legalLinks', 'termsRequired', 'entered', 'countries', 'country', 'noDelivery'
        ));
    }

    /**
     * Places the order: hands the submitted form data (shipping address,
     * chosen shipping/payment method, etc.) and the current customer (or
     * null for a guest) to CheckoutService::placeOrder(), which does the
     * actual validation, re-pricing from the server-side cart, and
     * creation. All of the "is this actually valid/affordable" logic lives
     * in that service, not here - this method's job is purely translating
     * the HTTP request into that call and the result into a redirect.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function process(Request $request): Response
    {
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }

        $customer = CustomerAuth::current();

        try {
            $result = $this->checkout->placeOrder($request->all(), $customer);
        } catch (CheckoutException $e) {
            // CheckoutException carries both a user-facing message (e.g.
            // "that item just sold out") and where to send the shopper back
            // to - lets CheckoutService reject an order for many different
            // reasons without this controller needing to know each one.
            $this->request->session()->set(self::DRAFT_KEY, array_map(fn ($text) => mb_substr(trim($text), 0, 500), array_filter(array_intersect_key($request->all(), array_flip(self::DRAFT)), 'is_string')));
            $this->flash('error', $e->getMessage());
            return $this->redirect($e->redirectPath);
        }

        $this->request->session()->set(self::DRAFT_KEY, []);
        // Remember that *this* browser session is the one that just placed
        // this order - OrderController uses it to show a guest their own
        // order without requiring an account (see Models\Order::isAccessibleBy()).
        $this->request->session()->set('last_order_id', $result->order->id);
        $this->request->session()->set('thank_for_order', $result->order->id); // once, see OrderController::confirmation()
        if ($customer && $request->post('save_address')) {
            $address = AddressBook::clean([
                'full_name' => $request->post('shipping_name'), 'address_line1' => $request->post('shipping_address1'), 'address_line2' => $request->post('shipping_address2'),
                'postal_code' => $request->post('shipping_postal_code'), 'city' => $request->post('shipping_city'), 'country' => $request->post('shipping_country'),
            ]);
            $this->addresses->save((int)$customer['id'], null, $address, false);
        }

        // A redirect-based gateway (PayPal/Stripe) sends the shopper off-site
        // to approve payment before landing back on capture() below; the
        // non-redirect methods (bank transfer/invoice/test) go straight to
        // the order confirmation page.
        if ($result->gatewayRedirectUrl) {
            return Response::redirect($result->gatewayRedirectUrl);
        }
        if ($result->paymentNotStarted) {
            $this->flash('error', __('order.payment_not_started'));
        }
        return $this->redirect('/order/' . urlencode($result->order->orderNumber));
    }

    /**
     * The PayPal/Stripe "return URL" the shopper's browser lands on after
     * approving (or cancelling) payment on the gateway's own site - reached
     * via a plain GET, so nothing about this request (including the order
     * number and gateway-supplied token/session_id in the query string) can
     * be trusted as-is; it's all attacker-visible/attacker-modifiable input.
     *
     * SECURITY (docs/SECURITY_AUDIT.md finding #2): this method itself does
     * no verification - it just passes $gateway/$orderNumber/token/
     * $sessionId straight through to
     * Services\CheckoutService::handleCapture(), which is what actually
     * enforces that the token/session_id of the query string belongs to a
     * payment the shop has started for THIS order (`payment_attempts`), and
     * asks the gateway "was this really paid, and for the right amount?"
     * before marking anything paid.
     * GET /checkout/capture - gateway return URL.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function capture(Request $request): Response
    {
        $gateway = (string)$request->get('gateway', '');
        $orderNumber = (string)$request->get('order', '');
        $sessionId = $request->get('session_id', '') ?: null;

        try {
            $order = $this->checkout->handleCapture($gateway, $orderNumber, $request->get('token', '') ?: null, $sessionId);
        } catch (\RuntimeException $e) {
            // Order number in the URL doesn't resolve to a real order at
            // all - nothing to capture against.
            return Response::error(__('order.not_found_text'), 404);
        }

        // Whether or not the capture actually succeeded, send the shopper
        // to the normal order confirmation page - it displays whatever the
        // order's real, server-verified payment_status ended up being
        // (handleCapture() only marks it paid when verification passed),
        // rather than this response claiming success/failure itself.
        if ($order->status === 'cancelled') {
            $this->flash('error', __($order->paymentStatus === 'paid' || $order->paymentProblem ? 'order.cancelled_but_paid' : 'order.cancelled_not_charged'));
        }
        return $this->redirect('/order/' . urlencode($order->orderNumber));
    }

    /**
     * "Pay now" on the order page: continues an online payment that was
     * cancelled or interrupted. Same access rule as the page itself.
     * POST /order/{orderNumber}/pay
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function pay(Request $request): Response
    {
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        $order = Order::findByNumber((string)$request->routeParam('orderNumber', ''));
        $isJustPlaced = $order && (int)$request->session()->get('last_order_id', 0) === $order->id;
        if (!$order || !$order->isAccessibleBy(CustomerAuth::current(), AdminAuth::current() !== null, $isJustPlaced)) {
            return Response::error(__('order.not_found_text'), 404);
        }
        if ($url = $this->checkout->payAgain($order)) {
            return Response::redirect($url);
        }
        if ($order->paymentStatus !== 'paid') {
            $this->flash('error', __('order.payment_not_started'));
        }
        return $this->redirect('/order/' . urlencode($order->orderNumber));
    }
}
