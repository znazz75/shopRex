<?php

namespace ShopRex\Controllers\Storefront;

use ShopRex\Core\Container;
use ShopRex\Core\Controller;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Models\Cart;

/**
 * Direct port of cart.php (display) + cart_action.php (mutations - add/
 * update/remove, dispatched by $_POST['action'], same single-endpoint
 * shape as the original so product/show.php's still-unrewritten-style
 * add-to-cart form and this controller's own update/remove forms all post
 * to the same place). Every mutation goes through Models\Cart's API only -
 * no $_SESSION['cart'] access here at all, closing the two encapsulation
 * breaks the original cart_action.php had (see Models\Cart's docblock).
 */
final class CartController extends Controller
{
    private readonly Cart $cart; // The current visitor's session-backed shopping cart - see Models\Cart's own docblock for the security-relevant option-value scoping this class relies on.
    private readonly \PDO $pdo; // Raw DB handle used here for the "does this option value actually belong to this product" ownership check in add().

    public function __construct(Request $request, Container $container)
    {
        parent::__construct($request, $container);
        $this->cart = $container->make(Cart::class);
        $this->pdo = $container->make(\PDO::class);
    }

    /** Shows the cart page: line items, tax, and the cheapest available shipping cost shown as a preview (the shopper picks the actual method at checkout). Ported from cart.php. */
    public function index(Request $request): Response
    {
        $cart = $this->cart->getItems();
        $items = $cart['items'];
        $subtotal = $cart['subtotal'];
        $tax = $cart['tax_total'];
        $taxBreakdown = $cart['tax_breakdown'];

        $cartWeightKg = $this->cart->getWeightKg();
        $totalQuantity = $this->cart->count();
        // Show the cheapest of the active shipping methods as a preview
        // figure on the cart page - the shopper doesn't choose a specific
        // method until checkout, so this is just "shipping starts at ...".
        $shipping = null;
        $activeShippingMethods = $this->cart->getActiveShippingMethods();
        foreach ($activeShippingMethods as $method) {
            $cost = $this->cart->calculateShippingForMethod((int)$method['id'], $cartWeightKg, $subtotal, $totalQuantity);
            if ($shipping === null || $cost < $shipping) {
                $shipping = $cost;
            }
        }
        // No active shipping methods at all falls back to 0.0 rather than
        // null, so the view can always treat $shipping as a plain number.
        $shipping = $shipping ?? 0.0;
        // "Continue shopping" links back to whichever product page the
        // visitor was on last (set by ProductController::show()), falling
        // back to the storefront home page if they came straight to the cart.
        $continueShoppingUrl = $request->session()->get('last_product_url', rtrim(SITE_URL, '/') . '/');
        $pageTitle = __('cart.title');

        return $this->render('cart/index', compact(
            'items', 'subtotal', 'tax', 'taxBreakdown', 'shipping',
            'activeShippingMethods', 'continueShoppingUrl', 'pageTitle'
        ));
    }

    /**
     * Single POST endpoint for every cart mutation (add/update/remove),
     * dispatched by the action field - matches cart_action.php's original
     * shape so every "add to cart"/quantity-update/remove form on the site
     * can post to the same URL. Falls back to just redirecting to the cart
     * page for a GET request or an unrecognized action, rather than erroring.
     * Direct port of cart_action.php.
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
        $stmt = $this->pdo->prepare("SELECT id, name, stock_quantity, max_order_quantity FROM products WHERE id = ? AND status = 'active'");
        $stmt->execute([$productId]);
        $product = $stmt->fetch();
        if (!$product) {
            $this->flash('error', __('cart.product_unavailable'));
            return $this->redirect('/');
        }

        // key()/quantityFor() find how many of this exact product+option
        // combination are already in the cart, so the limits below account
        // for what's already there, not just the newly requested quantity.
        $existingKey = $this->cart->key($productId, $optionValueIds);
        $existingQty = $this->cart->quantityFor($existingKey);

        // A per-product cap on how many a single customer can order at once
        // (max_order_quantity, null = no limit) - if adding this quantity
        // would exceed it, silently clamp to whatever's still allowed
        // rather than rejecting the whole add, and tell the shopper why.
        if ($product['max_order_quantity'] !== null) {
            $maxOrderQty = (int)$product['max_order_quantity'];
            if ($existingQty + $quantity > $maxOrderQty) {
                $quantity = max(0, $maxOrderQty - $existingQty);
                $this->flash('error', __('cart.quantity_limited', ['name' => $product['name'], 'n' => $maxOrderQty]));
                if ($quantity <= 0) {
                    return $this->redirectBackOrHome($request);
                }
            }
        }

        // For a product with options, stock is tracked per exact variant
        // combination (product_variants), not per single option value -
        // findVariant() only returns a row when every one of the product's
        // option groups is represented in $optionValueIds (see its
        // docblock in Models\Cart). No matching variant just means no
        // stock limit is enforced here (the product doesn't use variant-
        // level stock tracking).
        if ($optionValueIds) {
            $variant = $this->cart->findVariant($productId, $optionValueIds);
            if ($variant) {
                $available = (int)$variant['stock_quantity'] - $existingQty;
                if ($quantity > $available) {
                    $quantity = max(0, $available);
                    $this->flash('error', $quantity > 0
                        ? __('cart.only_left', ['n' => $available])
                        : __('shop.out_of_stock'));
                    if ($quantity <= 0) {
                        return $this->redirectBackOrHome($request);
                    }
                }
            }
        }

        $this->cart->add($productId, $optionValueIds, $quantity);
        $this->flash('success', __('cart.added'));
        return $this->redirect('/cart');
    }

    /** Applies quantity changes from the cart page's "update" form - one $key => $qty pair per line, re-enforcing each product's max_order_quantity the same way add() does. A quantity of 0 or less removes the line (handled inside Cart::updateQuantity()). */
    private function update(Request $request): Response
    {
        $quantities = $request->post('quantity', []);
        $limitedNames = [];
        // Cart::getItems() re-hydrates the whole cart from the DB on every
        // call (see Models\Cart's docblock) - called once here, up front,
        // rather than once per posted line below, so a cart with N lines
        // costs one rehydration instead of N.
        $productIdsByKey = array_column($this->cart->getItems()['items'], 'product_id', 'key');
        foreach ((array)$quantities as $key => $qty) {
            $qty = (int)$qty;
            if ($qty > 0 && $this->cart->has($key)) {
                $productId = $productIdsByKey[$key] ?? null;
                if ($productId !== null) {
                    $stmt = $this->pdo->prepare('SELECT name, max_order_quantity FROM products WHERE id = ?');
                    $stmt->execute([$productId]);
                    $p = $stmt->fetch();
                    if ($p && $p['max_order_quantity'] !== null && $qty > (int)$p['max_order_quantity']) {
                        $qty = (int)$p['max_order_quantity'];
                        $limitedNames[] = __('cart.quantity_limited', ['name' => $p['name'], 'n' => $p['max_order_quantity']]);
                    }
                }
            }
            $this->cart->updateQuantity((string)$key, $qty);
        }
        foreach ($limitedNames as $msg) {
            $this->flash('error', $msg);
        }
        $this->flash('success', __('cart.updated'));
        return $this->redirect('/cart');
    }

    /** Removes one line from the cart by its composite key (see Models\Cart::key()). */
    private function remove(Request $request): Response
    {
        $this->cart->remove((string)$request->post('key', ''));
        $this->flash('success', __('cart.item_removed'));
        return $this->redirect('/cart');
    }

    /** Sends the shopper back to whichever page they came from (e.g. the product page they added from) when a cart action can't proceed, falling back to the storefront home page if there's no usable referer. */
    private function redirectBackOrHome(Request $request): Response
    {
        $referer = $request->referer();
        return $referer ? Response::redirect($referer) : $this->redirect('/');
    }
}
