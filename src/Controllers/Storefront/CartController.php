<?php

namespace ShopRex\Controllers\Storefront;

use ShopRex\Core\Container;
use ShopRex\Services\RateLimiter;
use ShopRex\Services\Countries;
use ShopRex\Services\Market;
use ShopRex\Services\Quotes;
use ShopRex\Services\ShownSums;
use ShopRex\Services\Coupons;
use ShopRex\Models\Order;
use ShopRex\Core\Auth\CustomerAuth;
use ShopRex\Core\Controller;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Models\Cart;

/**
 * Every mutation goes through Models\Cart's API only - no $_SESSION['cart']
 * access here at all (see Models\Cart's docblock).
 */
final class CartController extends Controller
{
    /** @var Cart */
    private readonly Cart $cart; // The current visitor's session-backed shopping cart - see Models\Cart's own docblock for the security-relevant option-value scoping this class relies on.
    /** @var \PDO */
    private readonly \PDO $pdo; // Raw DB handle used here for the "does this option value actually belong to this product" ownership check in add().

    /**
     * Gets what the actions of this page work with: the cart and the database. The container hands
     * it out, so that everything in one request shares the same objects.
     *
     * @param Request   $request   The request being answered
     * @param Container $container Hands out the services, see src/container.php
     */
    public function __construct(Request $request, Container $container)
    {
        parent::__construct($request, $container);
        $this->cart = $container->make(Cart::class);
        $this->pdo = $container->make(\PDO::class);
    }

    /**
     * Shows the cart page: line items, tax, and the cheapest available shipping cost shown as a
     * preview (the shopper picks the actual method at checkout).
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function index(Request $request): Response
    {
        if ($gone = $this->cart->removeUnavailable()) {
            $this->flash('error', __('cart.items_removed', ['names' => implode(', ', $gone)]));
        }
        $cart = $this->cart->getItems();
        $items = $cart['items'];
        $subtotal = $cart['subtotal'];

        ['discount' => $discount, 'coupon' => $coupon, 'coupon_problem' => $couponProblem] = $cart;
        $couponCode = $this->cart->couponCode();
        // Show the cheapest of the active shipping methods as a preview
        // figure on the cart page - the shopper doesn't choose a specific
        // method until checkout, so this is just "shipping starts at ...".
        $shipping = null;
        $activeShippingMethods = $this->cart->getActiveShippingMethods();
        foreach ($activeShippingMethods as $method) {
            $cost = $this->cart->shippingCost((int)$method['id']);
            if ($shipping === null || $cost < $shipping) {
                $shipping = $cost;
            }
        }
        // No active shipping methods at all falls back to 0.0 rather than
        // null, so the view can always treat $shipping as a plain number.
        $shipping = $shipping ?? 0.0;
        $market = $this->container->make(Market::class);
        $sums = ShownSums::ofCart(compact('items', 'subtotal', 'discount'), $shipping, $market->showsNet());
        $shortfalls = $this->cart->shortfalls();
        $quoteId = $this->cart->quoteId();
        $mayRequestQuote = $this->container->make(Quotes::class)->mayRequest(CustomerAuth::current());
        // Nothing is delivered to this country, although the shop has shipping methods.
        $noDelivery = $items && !$activeShippingMethods && needsShipping($items) && $market->isInternational() ? Countries::name($market->country()) : null;
        // "Continue shopping" links back to whichever product page the
        // visitor was on last (set by ProductController::show()), falling
        // back to the storefront home page if they came straight to the cart.
        $continueShoppingUrl = $request->session()->get('last_product_url', rtrim(SITE_URL, '/') . '/');
        $pageTitle = __('cart.title');

        return $this->render('cart/index', compact(
            'items', 'subtotal', 'discount', 'coupon', 'couponProblem', 'couponCode', 'shipping', 'sums', 'shortfalls', 'quoteId', 'mayRequestQuote', 'noDelivery',
            'activeShippingMethods', 'continueShoppingUrl', 'pageTitle'
        ));
    }

    /**
     * Single POST endpoint for every cart mutation (add/update/remove),
     * dispatched by the action field, so every "add to cart"/quantity-update/remove form on the site
     * can post to the same URL. Falls back to just redirecting to the cart
     * page for a GET request or an unrecognized action, rather than erroring.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function handleAction(Request $request): Response
    {
        if (!$request->isPost()) {
            return $this->redirect('/cart');
        }
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }

        $action = (string)$request->post('action', '');
        // A quote is ordered as it is. Adding something means going back to the usual cart.
        if ($this->cart->quoteId() !== null) {
            $this->cart->useQuote(null);
            if ($action !== 'add') {
                return $this->redirect('/cart');
            }
        }

        return match ($action) {
            'add'    => $this->add($request),
            'update' => $this->update($request),
            'remove' => $this->remove($request),
            default  => $this->redirect('/cart'),
        };
    }

    /**
     * Adds a product (with its chosen options, if any) to the cart,
     * enforcing option ownership, per-product order limits, and available
     * stock before the line is actually added. This is the primary
     * defense point for docs/SECURITY_AUDIT.md finding #1 - see the
     * SECURITY comment below for exactly what it stops.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    private function add(Request $request): Response
    {
        $productId = (int)$request->post('product_id', 0);
        $quantity = max(1, (int)$request->post('quantity', 1));
        $optionValueIds = [];

        $submittedOptions = $request->post('options');
        // SECURITY (docs/SECURITY_AUDIT.md finding #1): every submitted
        // option value must actually belong to *this* product's own
        // option groups - otherwise a crafted option_value_id borrowed
        // from a different product could later have its price_modifier/
        // stock_quantity applied here via Models\Cart::getItems().
        if (!empty($submittedOptions) && is_array($submittedOptions)) {
            foreach ($submittedOptions as $optId => $valId) {
                $valId = (int)$valId;
                if ($valId <= 0) {
                    $this->flash('error', __('cart.select_all_options'));
                    return $this->redirectBackOrHome($request);
                }
                // The actual ownership check: JOIN from the submitted
                // option-value id up to its option group, then require that
                // group's product_id to match the product being added to -
                // this is the query docs/SECURITY_AUDIT.md finding #1 says
                // must never be dropped. A value id belonging to a
                // *different* product's option group finds no matching row
                // and is rejected below.
                $ownStmt = $this->pdo->prepare(
                    'SELECT 1 FROM product_option_values ov
                     JOIN product_options po ON po.id = ov.product_option_id
                     WHERE ov.id = ? AND po.product_id = ?'
                );
                $ownStmt->execute([$valId, $productId]);
                if (!$ownStmt->fetchColumn()) {
                    $this->flash('error', __('cart.select_all_options'));
                    return $this->redirectBackOrHome($request);
                }
                $optionValueIds[] = $valId;
            }
        }

        // Every option group needs a choice. Without this a product with
        // options could be "added" without any and would then silently
        // disappear from the cart again.
        $groupStmt = $this->pdo->prepare('SELECT COUNT(*) FROM product_options WHERE product_id = ?');
        $groupStmt->execute([$productId]);
        if ((int)$groupStmt->fetchColumn() !== count($optionValueIds)) {
            $this->flash('error', __('cart.select_all_options'));
            return $this->redirectBackOrHome($request);
        }

        // status = 'active' means a disabled/hidden product can't be added
        // even if its id is guessed directly.
        // Neither can one outside its sale period, nor a combination of
        // options that doesn't exist.
        $product = $this->cart->priceLine($productId, $quantity, $optionValueIds);
        if (!$product || !$product['purchasable']) {
            $this->flash('error', __('cart.product_unavailable'));
            return $this->redirect('/');
        }

        // key()/quantityFor() find how many of this exact product+option
        // combination are already in the cart, so the limits below account
        // for what's already there, not just the newly requested quantity.
        $existingKey = $this->cart->key($productId, $optionValueIds);
        $existingQty = $this->cart->quantityFor($existingKey);

        // At least the minimum quantity, and whole packaging units
        $wanted = Cart::allowedQuantity($product, $existingQty + $quantity) - $existingQty;
        if ($wanted !== $quantity) {
            $quantity = $wanted;
            $this->flash('error', Cart::quantityRule($product));
        }

        // A per-product cap on how many a single customer can order at once
        // (max_order_quantity, null = no limit) - if adding this quantity
        // would exceed it, silently clamp to whatever's still allowed
        // rather than rejecting the whole add, and tell the shopper why.
        if ($product['max_order_quantity'] !== null) {
            $maxOrderQty = (int)$product['max_order_quantity'];
            if ($existingQty + $quantity > $maxOrderQty) {
                $quantity = max(0, Cart::allowedQuantity($product, $maxOrderQty, $maxOrderQty) - $existingQty);
                $this->flash('error', __('cart.quantity_limited', ['name' => $product['name'], 'n' => $maxOrderQty]));
                if ($quantity <= 0) {
                    return $this->redirectBackOrHome($request);
                }
            }
        }

        // The stock of the chosen variant, or of the product itself if it has
        // no options.
        $available = $product['available_stock'] - $existingQty;
        if ($quantity > $available) {
            $quantity = $available > 0 ? max(0, Cart::allowedQuantity($product, $existingQty + $available, $existingQty + $available) - $existingQty) : 0;
            $this->flash('error', $quantity > 0
                ? __('cart.only_left', ['n' => $product['available_stock']])
                : __('shop.out_of_stock'));
            if ($quantity <= 0) {
                return $this->redirectBackOrHome($request);
            }
        }

        $this->cart->add($productId, $optionValueIds, $quantity);
        $this->flash('success', __('cart.added'));
        return $this->redirect('/cart');
    }

    /**
     * Applies quantity changes from the cart page's "update" form - one $key => $qty pair per line,
     * re-enforcing each product's max_order_quantity the same way add() does. A quantity of 0 or less
     * removes the line (handled inside Cart::updateQuantity()).
     *
     * @param Request $request The request being answered
     * @return Response
     */
    private function update(Request $request): Response
    {
        $quantities = $request->post('quantity', []);
        $limitedNames = [];
        // Cart::getItems() re-hydrates the whole cart from the DB on every
        // call (see Models\Cart's docblock) - called once here, up front,
        // rather than once per posted line below, so a cart with N lines
        // costs one rehydration instead of N.
        $items = array_column($this->cart->getItems()['items'], null, 'key');
        foreach ((array)$quantities as $key => $qty) {
            $qty = is_scalar($qty) ? (int)$qty : 0;
            $item = $items[$key] ?? null;
            if ($item === null) {
                continue;
            }
            if ($qty > 0 && ($allowed = Cart::allowedQuantity($item, $qty)) !== $qty) {
                $qty = $allowed;
                $limitedNames[] = Cart::quantityRule($item);
            }
            if ($item['max_order_quantity'] !== null && $qty > $item['max_order_quantity']) {
                $qty = Cart::allowedQuantity($item, $qty, $item['max_order_quantity']);
                $limitedNames[] = __('cart.quantity_limited', ['name' => $item['name'], 'n' => $qty]);
            }
            // Never raise it above the stock. Sold-out lines keep their
            // quantity and are marked on the page; checkout refuses them.
            if ($qty > $item['available_stock'] && $item['available_stock'] > 0) {
                $qty = Cart::allowedQuantity($item, $qty, $item['available_stock']) ?: $item['quantity'];
                $limitedNames[] = __('checkout.only_left', ['name' => $item['name'], 'n' => $qty]);
            }
            $this->cart->updateQuantity((string)$key, $qty);
        }
        foreach ($limitedNames as $msg) {
            $this->flash('error', $msg);
        }
        $this->flash('success', __('cart.updated'));
        return $this->redirect('/cart');
    }

    /**
     * POST /cart/coupon - sets the coupon code, or removes it with an empty one.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function coupon(Request $request): Response
    {
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        $limiter = $this->container->make(RateLimiter::class);
        $address = $limiter->addressIdentifier('coupon');
        $code = mb_substr(Coupons::clean((string)$request->post('code', '')), 0, 40);
        if ($code !== '' && $limiter->tooManyAttempts($address, 20)) { // no trying out codes
            $this->flash('error', __('coupon.too_many'));
            return $this->redirect('/cart');
        }
        $this->cart->setCoupon($code);
        $cart = $this->cart->getItems();
        if ($code === '') {
            $this->flash('success', __('coupon.removed'));
        } elseif ($cart['coupon']) {
            $this->flash('success', __('coupon.applied', ['code' => $code]));
        } elseif (!$this->container->make(Coupons::class)->find($code)) {
            $limiter->recordFailedAttempt($address);
            $this->cart->setCoupon('');
            $this->flash('error', __('coupon.invalid'));
        } // anything else is explained on the page: more goods may be all it needs
        return $this->redirect('/cart');
    }

    /**
     * POST /order/{orderNumber}/again - the customer's own order into the cart once more.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function again(Request $request): Response
    {
        // Stop if the form does not come from a page of this shop, see Core\Csrf.
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        if ($guard = $this->requireCustomerLogin()) {
            return $guard;
        }
        // The number is part of the address, and anybody could type another one. So only the
        // customer's own orders count.
        $order = Order::findByNumber((string)$request->routeParam('orderNumber', ''));
        if (!$order || $order->customerId !== (int)CustomerAuth::current()['id']) {
            return Response::error(__('order.not_found_text'), 404);
        }
        // Articles that are sold out or no longer exist are named in a message.
        [$added, $missing] = $this->cart->addAgain($order->items());
        if ($added) {
            $this->flash('success', __('cart.added_again'));
        }
        if ($missing) {
            $this->flash('error', __('cart.again_missing', ['names' => implode(', ', array_unique($missing))]));
        }
        return $this->redirect('/cart');
    }

    /**
     * Removes one line from the cart by its composite key (see Models\Cart::key()).
     *
     * @param Request $request The request being answered
     * @return Response
     */
    private function remove(Request $request): Response
    {
        $this->cart->remove((string)$request->post('key', ''));
        $this->flash('success', __('cart.item_removed'));
        return $this->redirect('/cart');
    }

    /**
     * Sends the shopper back to whichever page they came from (e.g. the product page they added from)
     * when a cart action can't proceed, falling back to the storefront home page if there's no usable
     * referer.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    private function redirectBackOrHome(Request $request): Response
    {
        // The browser reports this address; only pages of this shop count.
        $referer = (string)$request->referer();
        return str_starts_with($referer, rtrim(SITE_URL, '/') . '/') ? Response::redirect($referer) : $this->redirect('/');
    }
}
