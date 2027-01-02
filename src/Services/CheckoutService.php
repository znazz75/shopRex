<?php

namespace ShopRex\Services;

use ShopRex\Core\Shop;
use ShopRex\Models\Cart;
use ShopRex\Models\Order;
use ShopRex\Payment\CapturableGateway;
use ShopRex\Payment\CaptureResult;
use ShopRex\Payment\FreeOrderGateway;
use ShopRex\Payment\PaymentGatewayFactory;
use ShopRex\Payment\PaymentMethods;
use ShopRex\Payment\TestGateway;
use ShopRex\Support\DbLock;
// InvoiceGenerator/Mailer are unqualified below - both already live in
// this same ShopRex\Services namespace, so no `use` import is needed.

/**
 * Turns a cart into an order and books online payments. The most
 * security-sensitive class of the shop: read docs/SECURITY_AUDIT.md,
 * findings #2 and #3, before changing it.
 */
final class CheckoutService
{
    /**
     * Stores what it is given, for the functions below. PHP does that by itself for parameters
     * marked "private" or "public", so there is nothing left to do here.
     *
     * @param \PDO                  $pdo       Connection to the database
     * @param Cart                  $cart      The visitor's cart
     * @param PaymentGatewayFactory $gateways  Creates the class for a payment method
     * @param SettingsRepository    $settings  The shop's settings
     * @param NumberSequenceService $sequences Hands out consecutive numbers
     * @param OrderStockService     $stock     Books goods in and out
     * @param Coupons               $coupons   Checks and applies coupons
     * @param Downloads             $downloads The files of digital products
     * @param Terms                 $terms     The versions of the terms customers agree to
     * @param Market                $market    Who is buying, where, and in which currency
     * @param Quotes                $quotes        Offers the shop has made
     */
    public function __construct(
        private readonly \PDO $pdo,
        private readonly Cart $cart,
        private readonly PaymentGatewayFactory $gateways,
        private readonly SettingsRepository $settings,
        private readonly NumberSequenceService $sequences,
        private readonly OrderStockService $stock,
        private readonly Coupons $coupons,
        private readonly Downloads $downloads,
        private readonly Terms $terms,
        private readonly Market $market,
        private readonly Quotes $quotes,
    ) {
    }

    /**
     * Places the order for the current cart: checks everything again on the
     * server (prices, methods and stock are never taken from the form),
     * stores order, items and payment in one transaction, and only then
     * contacts the payment provider and sends the confirmation. Keep that
     * order of steps: nothing may be charged for goods that weren't reserved.
     *
     * @param array<string, mixed>      $post     The submitted form
     * @param array<string, mixed>|null $customer Row from the customers table, null for a guest
     * @return PlaceOrderResult
     * @throws CheckoutException with a message for the customer
     */
    public function placeOrder(array $post, ?array $customer): PlaceOrderResult
    {
        $country = $this->checkedCountry($post['shipping_country'] ?? '');
        $cart = $this->checkedCart();
        $input = $this->checkedInput($post, $customer);
        // By its code if it is known. Where the shop only sells at home, people write what they like.
        $input['shipping_country_code'] = $country ?? Countries::codeOf($input['shipping_country']);
        $input['shipping_country'] = $country ? Countries::name($country) : $input['shipping_country'];
        // Without it the customer could download the files and still withdraw.
        $input['download_consent'] = (bool)array_filter(array_column($cart['items'], 'is_digital'));
        if ($input['download_consent'] && empty($post['download_consent'])) {
            throw new CheckoutException(__('checkout.download_consent_required'));
        }
        if ($this->terms->isMissing($post)) {
            throw new CheckoutException(__('terms.required'));
        }
        // Which version the customer has agreed to. Empty if the shop doesn't ask.
        $input['terms_version_id'] = !empty($post['terms']) && $this->terms->isRequired() ? $this->terms->current() : null;
        $shipping = $this->checkedShipping($input['shipping_method_id'], $input['payment_method']);
        if ($cart['coupon_problem']) {
            $this->dropCoupon($cart['coupon_problem']);
        }

        $seen = $post['seen_total'][$shipping['id'] ?? 0] ?? null; // on the page the customer has just agreed to
        if (is_numeric($seen) && $shipping['fee'] > 0) {
            $seen += is_numeric($post['seen_fee'] ?? null) ? (float)$post['seen_fee'] : 0.0;
        }
        $total = Cart::totals($cart['items'], $shipping['cost'])['total'];
        if (is_numeric($seen) && abs((float)$seen - $total) >= 0.01) {
            throw new CheckoutException(__('checkout.total_changed', ['old' => formatPrice((float)$seen), 'new' => formatPrice($total)]));
        }

        $order = Order::findByNumber($this->store($cart, $input, $shipping, $customer));
        if ($customer && $input['terms_version_id']) {
            $this->terms->accept((int)$customer['id']);
        }
        [$order, $result] = $this->startPayment($order);
        $this->finish($order);

        return new PlaceOrderResult($order, $result['redirect_url'] ?? null, !empty($result['failed']));
    }

    /**
     * The country the customer has chosen, if the shop sells abroad. Tax and shipping depend on it,
     * so if it isn't the one the page was made for, the customer sees the new sums first.
     *
     * @param mixed $submitted From the form: a code, or a name when it comes from the command line
     * @return string|null Two letters, null if the shop only sells at home
     * @throws CheckoutException
     */
    private function checkedCountry(mixed $submitted): ?string
    {
        if (!$this->market->isInternational()) {
            return null;
        }
        $country = Countries::codeOf(is_string($submitted) ? $submitted : '');
        if ($country === null || !isset($this->market->countries()[$country])) {
            throw new CheckoutException(__('checkout.no_delivery', ['country' => $country ? Countries::name($country) : (is_string($submitted) ? $submitted : '')]));
        }
        if ($country !== $this->market->country()) {
            $this->market->choose($country, null);
            if (PHP_SAPI !== 'cli') {
                throw new CheckoutException(__('checkout.country_changed', ['country' => Countries::name($country)]));
            }
        }
        return $country;
    }

    /**
     * The cart with current prices, after making sure that all of it may be ordered.
     *
     * @return array{items: array<int, array<string, mixed>>, subtotal: float, discount: float, coupon: array<string, mixed>|null, coupon_problem: string|null}
     * @throws CheckoutException
     */
    private function checkedCart(): array
    {
        // Cart::getItems() re-derives prices/stock from the database on every
        // read (see claude_architecture.md) rather than trusting whatever was last shown
        // to the browser - this is what keeps the eventual order total honest.
        $this->cart->refresh();
        // The cart can be days old: products may have been archived or their
        // sale period may be over by now.
        if ($this->cart->quoteId() !== null && in_array(false, array_column($this->cart->getItems()['items'], 'purchasable'), true)) {
            throw new CheckoutException(__('quote.unavailable'), '/cart');
        }
        if ($gone = $this->cart->removeUnavailable()) {
            throw new CheckoutException(__('cart.items_removed', ['names' => implode(', ', $gone)]), '/cart');
        }
        $cart = $this->cart->getItems();
        $items = $cart['items'];
        if (empty($items)) {
            throw new CheckoutException(__('cart.empty'), '/cart');
        }
        foreach ($items as $item) {
            if ($item['max_order_quantity'] !== null && $item['quantity'] > $item['max_order_quantity']) {
                throw new CheckoutException(__('cart.quantity_limited', ['name' => $item['name'], 'n' => $item['max_order_quantity']]), '/cart');
            }
        }
        if ($shortfalls = $this->cart->shortfalls()) {
            throw new CheckoutException($shortfalls[0], '/cart');
        }
        return $cart;
    }

    /**
     * Email address, payment and shipping method, delivery address and notes
     * from the form. The shipping method is checked by checkedShipping().
     *
     * @param array<string, mixed>      $post     The submitted form
     * @param array<string, mixed>|null $customer Row from the customers table, null for a guest
     * @return array<string, string|int>
     * @throws CheckoutException
     */
    private function checkedInput(array $post, ?array $customer): array
    {
        // Plain texts only - a field sent as a list counts as missing.
        $post = array_filter($post, 'is_scalar');

        // filter_var(..., FILTER_VALIDATE_EMAIL) returns false for anything
        // that isn't a well-formed address, which is falsy - the `!$email`
        // check below catches both "missing" and "malformed" in one go.
        $email = filter_var($post['email'] ?? '', FILTER_VALIDATE_EMAIL);
        $paymentMethod = $post['payment_method'] ?? '';
        // Re-validate the payment method server-side rather than trusting
        // the submitted value - it must currently be enabled (Admin ->
        // Settings -> Payment Methods), and invoice must have been
        // explicitly granted to this specific logged-in customer (Admin ->
        // Customers -> [customer] -> Payment).
        $paymentMethodAllowed = in_array($paymentMethod, $this->settings->paymentMethodsFor($customer, $this->market->currency()), true);
        if (!$email || !$paymentMethodAllowed) {
            throw new CheckoutException(__('checkout.missing_fields'));
        }

        $input = ['email' => $email, 'payment_method' => $paymentMethod, 'shipping_method_id' => (int)($post['shipping_method_id'] ?? 0)];
        foreach (['shipping_name', 'shipping_address1', 'shipping_address2', 'shipping_city', 'shipping_postal_code', 'shipping_country', 'customer_notes'] as $field) {
            $input[$field] = trim($post[$field] ?? '');
        }

        // Column sizes of the orders table. Cutting an address off silently
        // could send the parcel to the wrong place, so the customer is asked.
        $tooLong = mb_strlen($input['shipping_name']) > 150 || mb_strlen($input['shipping_address1']) > 200 || mb_strlen($input['shipping_address2']) > 200
            || mb_strlen($input['shipping_city']) > 100 || mb_strlen($input['shipping_postal_code']) > 20 || mb_strlen($input['shipping_country']) > 100
            || mb_strlen($input['customer_notes']) > 500 || strlen($email) > 190;
        if ($tooLong) {
            throw new CheckoutException(__('validation.input_too_long'));
        }

        // shipping_address2 is optional (apartment/suite line); everything
        // else in the shipping address is required to fulfill an order.
        if ($input['shipping_name'] === '' || $input['shipping_address1'] === '' || $input['shipping_city'] === '' || $input['shipping_postal_code'] === '' || $input['shipping_country'] === '') {
            throw new CheckoutException(__('checkout.missing_address'));
        }
        return $input;
    }

    /**
     * The chosen shipping method and what it costs for this cart, including the fee of the payment
     * method, and whether both go together.
     *
     * @param int    $id            Id of the shipping method
     * @param string $paymentMethod Payment method, e.g. "cash_on_delivery"
     * @return array{id: ?int, name: ?string, cost: float, fee: float}
     * @throws CheckoutException
     */
    private function checkedShipping(int $id, string $paymentMethod): array
    {
        if (!needsShipping($this->cart->getItems()['items'])) {
            $this->checkDelivery($paymentMethod, null);
            return ['id' => null, 'name' => null, 'cost' => 0.0, 'fee' => 0.0];
        }
        // Shipping cost/method is always recomputed server-side from the
        // posted method id - never trust a client-submitted price.
        $name = null;
        $cost = 0.0;
        if ($id) {
            // Only an active shipping method may be used - a posted ID that
            // doesn't match one (or was deactivated meanwhile) counts as
            // "no shipping method chosen" and is handled below.
            $offered = array_column($this->cart->getActiveShippingMethods(), 'id');
            $name = in_array($id, array_map('intval', $offered), true) ? $this->cart->shippingMethodName($id) : null;
            if ($name === null) {
                $id = null;
            } else {
                // The actual cost is computed server-side from the cart's
                // real weight/subtotal/quantity, not accepted from the client.
                $cost = $this->cart->shippingCost($id);
            }
        } else {
            $id = null;
        }
        // Without a valid method the order would ship for free, so a missing
        // or invalid ID must be rejected. Only a shop that has no active
        // shipping method at all may take orders without one.
        if ($id === null && $this->cart->getActiveShippingMethods() !== []) {
            throw new CheckoutException(__('checkout.shipping_method_required'));
        }
        // None for this country is something else than none at all.
        if ($id === null && $this->market->isInternational() && $this->pdo->query('SELECT 1 FROM shipping_methods WHERE shop_id = ' . Shop::id() . ' AND is_active = 1 LIMIT 1')->fetchColumn()) {
            throw new CheckoutException(__('checkout.no_delivery', ['country' => Countries::name($this->market->country())]));
        }
        $method = array_column($this->cart->getActiveShippingMethods(), null, 'id')[$id ?? 0] ?? null;
        $this->checkDelivery($paymentMethod, !empty($method['is_pickup']));
        $fee = $this->market->shipping($this->settings->paymentFee($paymentMethod));
        return ['id' => $id, 'name' => $name, 'cost' => round($cost + $fee, 2), 'fee' => $fee];
    }

    /**
     * Refuses a payment method that doesn't go together with the way the goods get to the customer,
     * e.g. cash on delivery for a download. The page doesn't offer that, but a form can be changed.
     *
     * @param string    $paymentMethod Payment method, e.g. "cash_on_pickup"
     * @param bool|null $isPickup      Whether the customer fetches the goods, null if nothing is sent
     * @return void
     * @throws CheckoutException
     */
    private function checkDelivery(string $paymentMethod, ?bool $isPickup): void
    {
        if (!PaymentMethods::fitsDelivery($paymentMethod, $isPickup)) {
            throw new CheckoutException(__('checkout.payment_not_possible', ['method' => __('checkout.' . $paymentMethod)]));
        }
    }

    /**
     * Stores order, items, stock and payment together or not at all. Returns the order number.
     *
     * @param array{items: array<int, array<string, mixed>>, subtotal: float, discount: float, coupon: array<string, mixed>|null, coupon_problem: string|null} $cart
     *     The cart, from Cart::getItems()
     * @param array<string, mixed> $input The checked form, from checkedInput()
     * @param array{id: int|null, name: string|null, cost: float, fee: float} $shipping The shipping method, from checkedShipping()
     * @param array<string, mixed>|null $customer Row from the customers table, null for a guest
     * @return string
     * @throws CheckoutException
     */
    private function store(array $cart, array $input, array $shipping, ?array $customer): string
    {
        $items = $cart['items'];
        $coupon = $cart['coupon'];
        ['total' => $total, 'tax_total' => $taxTotal, 'shipping_tax' => $shippingTax] = Cart::totals($items, $shipping['cost']);
        // Trial orders placed by an Admin -> Customers -> Test Users
        // account: no real gateway call, no stock decrement, excluded from
        // financial reports.
        $isTestOrder = $customer && !empty($customer['is_test_account']);

        try {
            // Everything from here to commit() happens as one atomic
            // transaction - the order row, its line items, stock
            // decrements, and the payment row must all succeed together or
            // not at all, otherwise the database could end up with e.g. an
            // order that was charged for stock that was never actually
            // reserved.
            $sellsKeys = (bool)array_filter($items, fn ($item) => $item['license_mode'] === 'pool');
            if ($sellsKeys && !DbLock::take($this->pdo, 'license-sale', 20)) {
                throw new CheckoutException(__('checkout.order_failed', ['reason' => __('checkout.try_again_later')]), '/cart');
            }
            $this->pdo->beginTransaction();
            if ($coupon) {
                // Locked, so that two customers can't both take the last one.
                // First of all, as nothing may have been read before the wait.
                $goods = array_sum(array_column($items, 'line_total'));
                if ($problem = $this->coupons->problem($this->coupons->find($coupon['code'], lock: true), $goods, $customer ? (int)$customer['id'] : null, $input['email'])) {
                    $this->dropCoupon($problem);
                }
            }
            $this->stock->lock($items, $this->pdo);

            // Re-check stock for every line before committing to the order.
            // This still isn't the whole story: available_stock was read
            // outside this transaction, so a second checkout for the same
            // item running concurrently could pass this same check before
            // either has decremented anything (classic check-then-act race,
            // not closed by wrapping the check alone in a transaction) - the
            // UPDATE ... WHERE stock_quantity >= ? guards below are what
            // actually close it, by making the decrement itself conditional
            // and re-checked via rowCount().
            foreach ($items as $item) {
                if ($item['license_mode'] === 'pool') { // counted again, now that nobody else can take one
                    $item['available_stock'] = (new LicenseKeys($this->pdo))->available((int)$item['product_id']);
                }
                if ($item['quantity'] > $item['available_stock']) {
                    throw new \RuntimeException($item['available_stock'] > 0
                        ? __('checkout.only_left', ['name' => $item['name'], 'n' => $item['available_stock']])
                        : __('checkout.sold_out', ['name' => $item['name']]));
                }
            }

            $orderNumber = self::generateOrderNumber();

            $stmt = $this->pdo->prepare(
                'INSERT INTO orders (shop_id, order_number, customer_id, guest_email, status, payment_method, payment_status, is_test_order, language,
                                      subtotal, coupon_code, coupon_type, coupon_value, discount_total, shipping_cost, shipping_tax, shipping_method_id, shipping_method_name, tax_total, total, currency, exchange_rate, shows_net, tax_treatment, company, vat_id, buyer_reference,
                                      shipping_name, shipping_address1, shipping_address2, shipping_city, shipping_postal_code, shipping_country, shipping_country_code,
                                      billing_same_as_shipping, customer_notes, terms_version_id, download_consent_at)
                 VALUES (?, ?, ?, ?, "pending", ?, "pending", ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, IF(? = 1, NOW(), NULL))'
            );
            $stmt->execute([
                Shop::id(), $orderNumber, $customer['id'] ?? null, $input['email'], $input['payment_method'], $isTestOrder ? 1 : 0, I18n::current(),
                $cart['subtotal'], $coupon['code'] ?? null, $coupon['type'] ?? null, $coupon['value'] ?? 0, $cart['discount'], $shipping['cost'], $shippingTax, $shipping['id'], $shipping['name'], $taxTotal, $total,
                $this->market->currency(), $this->market->exchangeRate(), $this->market->showsNet() ? 1 : 0, $this->market->taxTreatment(), ...Companies::forOrder($customer),
                $input['shipping_name'], $input['shipping_address1'], $input['shipping_address2'], $input['shipping_city'], $input['shipping_postal_code'], $input['shipping_country'], $input['shipping_country_code'],
                $input['customer_notes'], $input['terms_version_id'], $input['download_consent'] ? 1 : 0,
            ]);
            // lastInsertId() reads back the auto-increment ID the order row
            // was just assigned, needed below to attach line items/payments to it.
            $orderId = (int)$this->pdo->lastInsertId();

            $this->insertItems($orderId, $items);
            if ($this->cart->quoteId() !== null) {
                $this->quotes->ordered($this->cart->quoteId(), $orderId);
            }
            // The actual stock decrement (oversell-safe guarded UPDATE +
            // rowCount() check, test-order exemption, inventory_log write)
            // lives in OrderStockService - shared with admin-created/edited
            // orders (Services\OrderEditingService) so there's exactly one
            // implementation of this security-critical logic, not a second
            // copy that could drift out of sync.
            $this->stock->decrementForItems($items, $orderNumber, $isTestOrder, $this->pdo);

            // The payments row starts "pending" regardless of method - even
            // for gateways that end up completing immediately below, so
            // there's always exactly one payments row per order to update
            // rather than conditionally inserting different shapes.
            $paymentStmt = $this->pdo->prepare(
                'INSERT INTO payments (order_id, payment_method, amount, currency, status) VALUES (?, ?, ?, ?, "pending")'
            );
            $paymentStmt->execute([$orderId, $input['payment_method'], $total, $this->market->currency()]);

            $this->pdo->commit();
        } catch (\Throwable $e) {
            // Any failure anywhere above (stock shortfall, DB error, etc.)
            // undoes the whole transaction - no half-created order is ever
            // left behind - and is re-surfaced as a CheckoutException so the
            // controller can flash it and send the customer back to their cart.
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($e instanceof CheckoutException) {
                throw $e;
            }
            // Only our own stock messages (plain RuntimeExceptions) are meant
            // for the customer. Anything else, like an SQL error, is logged.
            $reason = $e->getMessage();
            if (get_class($e) !== \RuntimeException::class) {
                \ShopRex\Support\ErrorLog::write('checkout failed', $e);
                $reason = __('checkout.try_again_later');
            }
            throw new CheckoutException(__('checkout.order_failed', ['reason' => $reason]), '/cart');
        } finally {
            if (!empty($sellsKeys)) {
                DbLock::release($this->pdo, 'license-sale');
            }
        }
        return $orderNumber;
    }

    /**
     * Copies the cart into the order. Names and prices are stored again on
     * purpose: the order has to stay as it was when the product changes later.
     *
     * @param int                              $orderId Id of the order
     * @param array<int, array<string, mixed>> $items   The priced lines of the cart
     * @return void
     */
    private function insertItems(int $orderId, array $items): void
    {
        $itemStmt = $this->pdo->prepare(
            'INSERT INTO order_items (order_id, product_id, product_name, sku, option_summary, product_variant_id, option_value_ids, is_digital, license_mode, quantity, unit_price, total_price, tax_rate_percent, discount_amount, tax_amount)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($items as $item) {
            // product_variant_id/option_value_ids record which stock
            // pool this line was actually tracked against, so a later
            // cancel/edit (Services\OrderEditingService) can restock
            // the right one - see sql/schema.sql's comment on these
            // columns. option_value_ids is stored as a plain
            // comma-separated list (same simplicity level as the
            // existing option_summary column) - empty() means "none".
            $itemStmt->execute([
                $orderId, $item['product_id'], $item['name'], $item['sku'], $item['option_label'],
                $item['variant_id'] ?: null,
                !empty($item['option_value_ids']) ? implode(',', $item['option_value_ids']) : null,
                $item['is_digital'], $item['license_mode'], $item['quantity'], $item['unit_price'], $item['line_total'],
                $item['tax_rate'], $item['discount_amount'], $item['tax_amount'],
            ]);
        }
    }

    /**
     * Starts the payment of an order that has just been saved, and returns the order and the
     * provider's answer. The answer may contain the address of a page to which the customer has to
     * go to pay.
     *
     * @param Order $order The order
     * @return array{0: Order, 1: array{redirect_url: string|null, transaction_id: string|null, status: string, failed?: bool}} The order, paid already or not, and the gateway's answer (see PaymentGateway).
     */
    private function startPayment(Order $order): array
    {
        // Order + items are committed. Now kick off the payment gateway (or,
        // for a test order, the no-op TestGateway that never calls out
        // anywhere).
        if ($order->isTestOrder) {
            $gateway = new TestGateway();
        } elseif ($order->total <= 0) {
            $gateway = new FreeOrderGateway(); // PayPal and Stripe refuse 0.00
        } else {
            $gateway = $this->gateways->make($order->paymentMethod);
        }
        // start() is what actually talks to PayPal/Stripe (creates their
        // hosted checkout session) or, for bank transfer, just returns
        // "pending" with no external call at all.
        $result = $gateway->start($order->toRow(), $order->items());

        if (!empty($result['transaction_id'])) {
            $this->remember($order, $result['transaction_id']);
        }

        // Some methods (bank transfer, TestGateway, or a gateway configured
        // to auto-capture) report the order as fully paid immediately rather
        // than needing the customer to be redirected off-site first.
        if (($result['status'] ?? '') === 'completed') {
            $order->markPaid(
                $result['transaction_id'] ?? null,
                $order->isTestOrder ? 'Test order - simulated payment, no real transaction was processed.' : 'Captured immediately.',
                $this->pdo
            );
            // Re-fetches the order so the in-memory object reflects the
            // payment_status/status columns markPaid() just wrote.
            $order = Order::findByNumber($order->orderNumber);
        }
        return [$order, $result];
    }

    /**
     * Invoice, empty cart and confirmation. Nothing here may fail the order: it exists and may be paid.
     *
     * @param Order $order The order
     * @return void
     */
    private function finish(Order $order): void
    {
        $orderItems = $order->items();
        // Generate the invoice PDF (in the order's language) before emailing
        // the confirmation, so it can go out as an attachment.
        try {
            InvoiceGenerator::generateForOrder($order->toRow(), $orderItems, $this->sequences);
        } catch (\Throwable $e) {
            \ShopRex\Support\ErrorLog::write('Invoice generation failed', $e);
        }

        // Bank transfer (and any gateway that could not be reached) stays
        // "pending" and the customer is sent straight to the confirmation
        // page with instructions.
        $this->cart->clear();
        try {
            Mailer::sendOrderConfirmation($order->toRow(), $orderItems);
            Mailer::sendNewOrderNotice($order->toRow(), $orderItems);
        } catch (\Throwable $e) {
            // The order exists and may be paid already - don't answer with an error page.
            \ShopRex\Support\ErrorLog::write('Order confirmation failed', $e);
        }
        $this->downloads->release($order->orderNumber); // already paid: a free or test order
    }

    /**
     * "Pay now" on the order page, for an online payment that was cancelled,
     * interrupted or couldn't be started. Asks the provider about the
     * earlier attempt first, so nobody pays twice.
     *
     * @param Order $order The order
     * @return string|null Address of the payment page, or null if there is nothing (more) to pay or the provider
     *     can't be reached.
     */
    public function payAgain(Order $order): ?string
    {
        if (!$order->canPayOnline()) {
            return null;
        }
        // Two tabs at once: the second one continues what the first has started
        $lock = 'pay-' . $order->id;
        if (!DbLock::take($this->pdo, $lock, 20)) {
            return null;
        }
        try {
            // First ask about the earlier attempt: perhaps the money has arrived already, or the
            // same payment can go on.
            $earlier = $this->checkPayment($order);
            if ($earlier?->success) {
                return null;
            }
            if ($earlier?->continueUrl) {
                return $earlier->continueUrl;
            }
            if ($earlier?->needsReview || $earlier?->processing) {
                return null; // money has already moved, or is about to
            }
            // It can't, so close it and start a new one.
            $this->closePayments($order);
            $result = $this->gateways->make($order->paymentMethod)->start($order->toRow(), $order->items());
            if (empty($result['transaction_id']) || empty($result['redirect_url'])) {
                return null;
            }
            $this->remember($order, $result['transaction_id']);
            return $result['redirect_url'];
        } finally {
            DbLock::release($this->pdo, $lock);
        }
    }

    /**
     * Notes the provider's id of a payment that was just started: the values
     * ask() trusts, instead of anything a return URL claims (see
     * docs/SECURITY_AUDIT.md finding #2). Earlier ones are kept, because the
     * customer may still have their payment page open.
     *
     * @param Order  $order      The order
     * @param string $identifier The provider's id of the payment
     * @return void
     */
    private function remember(Order $order, string $identifier): void
    {
        $this->pdo->prepare('UPDATE payments SET transaction_id = ? WHERE order_id = ?')->execute([$identifier, $order->id]);
        if (PaymentMethods::isOnline($order->paymentMethod) && !$order->isTestOrder) {
            $this->pdo->prepare('INSERT INTO payment_attempts (transaction_id, order_id) VALUES (?, ?)')->execute([$identifier, $order->id]);
        }
    }

    /**
     * The provider's ids of all payments ever started for this order, the latest first. A customer
     * may have opened the payment page more than once, and may have paid on any of them.
     *
     * @param Order $order The order
     * @return string[] Newest first
     */
    private function attempts(Order $order): array
    {
        $stmt = $this->pdo->prepare('SELECT transaction_id FROM payment_attempts WHERE order_id = ? ORDER BY id DESC');
        $stmt->execute([$order->id]);
        return $stmt->fetchAll(\PDO::FETCH_COLUMN);
    }

    /**
     * The class that talks to the order's payment provider, or null if nobody has
     * to be asked (bank transfer, invoice, test orders).
     *
     * @param Order $order The order
     * @return CapturableGateway|null
     */
    private function gatewayFor(Order $order): ?CapturableGateway
    {
        $gateway = PaymentMethods::isOnline($order->paymentMethod) && !$order->isTestOrder ? $this->gateways->make($order->paymentMethod) : null;
        return $gateway instanceof CapturableGateway ? $gateway : null;
    }

    /**
     * The order was cancelled, changed or paid otherwise: nobody shall pay on a page that is still open.
     *
     * @param Order $order The order
     * @return void
     */
    public function closePayments(Order $order): void
    {
        if ($gateway = $this->gatewayFor($order)) {
            array_map($gateway->close(...), $this->attempts($order));
        }
    }

    /**
     * Asks PayPal/Stripe whether this order's payment has arrived and, if
     * so, records it. Null if the order has no online payment to ask about.
     *
     * @param Order $order The order
     * @return CaptureResult|null
     */
    public function checkPayment(Order $order): ?CaptureResult
    {
        $gateway = $this->gatewayFor($order);
        if (!$gateway || !in_array($order->paymentStatus, ['pending', 'failed'], true)) {
            return null;
        }
        $answer = null;
        foreach ($this->attempts($order) as $identifier) {
            $result = $this->ask($gateway, $order, $identifier);
            if ($result->success) {
                return $result;
            }
            if (!$answer || ($result->needsReview && !$answer->needsReview) || ($result->processing && !$answer->needsReview)) {
                $answer = $result;
            }
        }
        return $answer;
    }

    /**
     * Notes that the customer has paid and the bank is still at it, or that this is over. Until then
     * the order page doesn't ask for the money.
     *
     * @param Order $order      The order
     * @param bool  $processing Whether the payment is under way
     * @return void
     */
    private function markProcessing(Order $order, bool $processing): void
    {
        $this->pdo->prepare('UPDATE orders SET payment_processing_at = ' . ($processing ? 'COALESCE(payment_processing_at, NOW())' : 'NULL') . ' WHERE id = ?')->execute([$order->id]);
        $order->paymentProcessingAt = $processing ? ($order->paymentProcessingAt ?? date('Y-m-d H:i:s')) : null;
    }

    /**
     * Asks the provider about one payment of this order and records what has
     * arrived. Nothing is collected for an order that is cancelled or paid by
     * now. If money came in nevertheless, or not the right amount, the shop
     * is told (orders.payment_problem).
     *
     * @param CapturableGateway $gateway    The payment provider
     * @param Order             $order      The order
     * @param string            $identifier The provider's id of the payment
     * @return CaptureResult
     */
    private function ask(CapturableGateway $gateway, Order $order, string $identifier): CaptureResult
    {
        // Money may only be collected as long as the order is open and not cancelled. Otherwise the
        // provider is only asked.
        $isOpen = in_array($order->paymentStatus, ['pending', 'failed'], true);
        $result = $gateway->check($identifier, (float)$order->total, $this->storedPayment($order)[1], capture: $isOpen && $order->status !== 'cancelled');
        // Already paid, and now there is a second payment: somebody has to send it back.
        if (!$isOpen) {
            if ($result->success || $result->needsReview) {
                $this->reportProblem($order, 'twice');
            }
            return $result;
        }
        // The money is there. Record it, and then see whether anything about it is unusual.
        if ($result->success) {
            $order->markPaid($result->transactionId, $result->rawResponse, $this->pdo);
            if ($this->storedPayment($order)[0] !== $identifier) {
                $this->reportProblem($order, 'twice'); // another attempt was faster
            } elseif ($order->status === 'cancelled') {
                $this->reportProblem($order, 'cancelled');
            }
            $this->downloads->release($order->orderNumber);
        } elseif ($result->needsReview) {
            $this->reportProblem($order, 'amount');
        } elseif ($result->processing) {
            $this->markProcessing($order, true);
        } elseif ($order->paymentProcessingAt !== null && $this->storedPayment($order)[0] === $identifier && (array)json_decode($result->rawResponse, true) !== []) {
            // The bank has refused the direct debit. The customer may pay again, and the shop has to
            // know, because the goods may be on their way. No answer at all doesn't count as "refused".
            $this->markProcessing($order, false);
            $this->reportProblem($order, 'failed');
        }
        return $result;
    }

    /**
     * Shown on the dashboard and the order page until somebody has dealt with it; the email is only sent once.
     *
     * @param Order  $order   The order
     * @param string $problem What happened
     * @return void
     */
    private function reportProblem(Order $order, string $problem): void
    {
        // Only if this problem isn't noted yet. "<=>" also compares with NULL.
        $stmt = $this->pdo->prepare('UPDATE orders SET payment_problem = ? WHERE id = ? AND NOT (payment_problem <=> ?)');
        $stmt->execute([$problem, $order->id, $problem]);
        $order->paymentProblem = $problem;
        // Nothing was changed, so the shop has already been told.
        if ($stmt->rowCount() === 0) {
            return;
        }
        \ShopRex\Support\ErrorLog::write("payment of an order needs a look ($problem)");
        // A failing email must not stop the payment from being recorded.
        try {
            I18n::withLanguage(Mailer::shopLanguage(), fn () => Mailer::notifyShop('payment_problem_notify_shop', [
                'order_number' => e($order->orderNumber),
                'problem' => e(__('admin.payment_problem.' . $problem)),
                'order_url' => e(adminUrl() . '/admin/orders/' . $order->id),
            ], null, $order->id));
        } catch (\Throwable $e) {
            \ShopRex\Support\ErrorLog::write('notice about a payment not sent', $e);
        }
    }

    /**
     * Daily (or more frequent) job: a customer who closes the browser right
     * after paying never comes back to /checkout/capture, so the shop has to
     * ask by itself.
     *
     * @param int $days How many days to look back
     * @return array{checked: int, paid: string[], paid_but_cancelled: string[]}
     */
    public function checkOpenPayments(int $days = 7): array
    {
        // Online payments of the last days that are still open. A direct debit may take longer, so
        // those are asked about for two months.
        $online = "'" . implode("','", PaymentMethods::online()) . "'";
        $stmt = $this->pdo->prepare(
            "SELECT o.order_number FROM orders o JOIN payments p ON p.order_id = o.id
             WHERE o.payment_method IN ($online) AND o.payment_status IN ('pending', 'failed')
               AND o.is_test_order = 0 AND p.transaction_id IS NOT NULL AND (o.created_at > NOW() - INTERVAL ? DAY OR o.payment_processing_at > NOW() - INTERVAL 60 DAY)
             ORDER BY o.id"
        );
        $stmt->execute([$days]);
        $result = ['checked' => 0, 'paid' => [], 'paid_but_cancelled' => []];
        // Ask the provider about each of them. checkPayment() records what has arrived.
        foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $orderNumber) {
            $order = Order::findByNumber($orderNumber);
            $result['checked']++;
            // With the account at PayPal or Stripe of the shop where it was placed
            if (Shop::during($order->shopId, fn () => $this->checkPayment($order))?->success) {
                $result[$order->status === 'cancelled' ? 'paid_but_cancelled' : 'paid'][] = $orderNumber;
            }
        }
        return $result;
    }

    /**
     * A webhook named this payment. Returns false if the provider couldn't be asked about it.
     *
     * @param string $provider   Who sent the message: "paypal" or "stripe"
     * @param string $identifier The provider's id of the payment
     * @return bool
     */
    public function paymentReported(string $provider, string $identifier): bool
    {
        $stmt = $this->pdo->prepare('SELECT order_id FROM payment_attempts WHERE transaction_id = ?');
        $stmt->execute([$identifier]);
        $order = Order::find((int)$stmt->fetchColumn());
        $gateway = $order && PaymentMethods::provider($order->paymentMethod) === $provider ? $this->gatewayFor($order) : null;
        $isOpen = $order && in_array($order->paymentStatus, ['pending', 'failed'], true);
        if (!$gateway || (!$isOpen && $this->storedPayment($order)[0] === $identifier)) {
            return true; // not ours, or known already
        }
        $result = Shop::during($order->shopId, fn () => $this->ask($gateway, $order, $identifier));
        return $result->success || $result->needsReview || (array)json_decode($result->rawResponse, true) !== [];
    }

    /**
     * The provider's id of the order's present payment (null if none was started) and its currency.
     *
     * @param Order $order The order
     * @return array{0: ?string, 1: string} The provider's id of this order's payment and its currency, both as
     *     recorded by the shop.
     */
    private function storedPayment(Order $order): array
    {
        $stmt = $this->pdo->prepare('SELECT transaction_id, currency FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1');
        $stmt->execute([$order->id]);
        $payment = $stmt->fetch() ?: [];
        return [($payment['transaction_id'] ?? '') ?: null, (string)($payment['currency'] ?? 'EUR')];
    }

    /**
     * The customer comes back from PayPal/Stripe. Everything in the address is
     * under the visitor's control (docs/SECURITY_AUDIT.md finding #2), so it
     * only says which order and which payment to look at: that payment must be
     * one this shop has started for this very order, and the provider is asked
     * whether the order's total has been paid with it.
     *
     * @param string      $gatewayName        Name of the payment method in the address
     * @param string      $orderNumber        Number of the order
     * @param string|null $submittedToken     PayPal's id from the address
     * @param string|null $submittedSessionId Stripe's id from the address
     * @return Order
     * @throws \RuntimeException
     */
    public function handleCapture(string $gatewayName, string $orderNumber, ?string $submittedToken, ?string $submittedSessionId): Order
    {
        $order = Order::inShop($orderNumber);
        if (!$order) {
            throw new \RuntimeException(__('order.not_found_text'));
        }
        $submitted = $gatewayName === 'paypal' ? $submittedToken : $submittedSessionId;
        // A reload of the return page must not ask for anything again
        $isOpen = in_array($order->paymentStatus, ['pending', 'failed'], true);
        if ($isOpen && $gatewayName === $order->paymentMethod && in_array($submitted, $this->attempts($order), true) && $gateway = $this->gatewayFor($order)) {
            $this->ask($gateway, $order, $submitted);
        }
        return $order;
    }

    /**
     * The total would be higher than the one just shown, so the customer has to see it first.
     *
     * @param string $reason Why the coupon no longer applies
     * @return never
     * @throws CheckoutException
     */
    private function dropCoupon(string $reason): never
    {
        $this->cart->setCoupon('');
        throw new CheckoutException(__('coupon.dropped', ['reason' => $reason]));
    }

    /**
     * Generates the human-facing order number shown to customers/admins (e.g. "SR20260815-A1B2C3") - a
     * date prefix plus 3 random bytes hex-encoded, not a sequential ID, so order numbers can't be
     * easily guessed/enumerated in sequence. Public+static (pure, stateless) so
     * Services\OrderEditingService's admin-created-order path can reuse the exact same scheme rather
     * than a second implementation - order numbers stay date+random everywhere, deliberately never
     * admin-configurable (see sql/schema.sql's number_sequences comment).
     *
     * @return string
     */
    public static function generateOrderNumber(): string
    {
        return 'SR' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }
}
