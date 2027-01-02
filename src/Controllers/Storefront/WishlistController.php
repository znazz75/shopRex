<?php

namespace ShopRex\Controllers\Storefront;

use ShopRex\Core\Auth\CustomerAuth;
use ShopRex\Core\Controller;
use ShopRex\Core\Response;
use ShopRex\Core\Request;
use ShopRex\Models\Product;
use ShopRex\Services\TranslationOverlay;

/** The signed-in customer's wishlist. */
final class WishlistController extends Controller
{
    /**
     * The signed-in customer's wishlist, newest entry first.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function index(Request $request): Response
    {
        if ($guard = $this->requireCustomerLogin()) {
            return $guard;
        }
        $stmt = $this->container->make(\PDO::class)->prepare(
            'SELECT ' . Product::listColumnsSql() . "
             FROM wishlist_items w JOIN products p ON p.id = w.product_id WHERE w.customer_id = ? AND p.status = 'active' AND " . \ShopRex\Models\Product::inShopSql() . " ORDER BY w.created_at DESC, p.id DESC"
        );
        $stmt->execute([CustomerAuth::current()['id']]);
        $translations = $this->container->make(TranslationOverlay::class);
        $products = array_filter($stmt->fetchAll(), fn ($product) => Product::isRowCurrentlyAvailable($product));
        $translations->preload(array_column($products, 'id'));
        return $this->render('account/wishlist', ['products' => array_map(fn ($product) => $translations->applyToProduct($product), $products), 'pageTitle' => __('wishlist.title')]);
    }

    /**
     * POST product_id, and remove=1 to take it off the list. Goes back to the product or the list.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function save(Request $request): Response
    {
        // Stop if the form does not come from a page of this shop, see Core\Csrf.
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        if ($guard = $this->requireCustomerLogin()) {
            return $guard;
        }
        // Only products that are for sale can be put on the list.
        $pdo = $this->container->make(\PDO::class);
        $product = $pdo->prepare("SELECT id, slug FROM products p WHERE id = ? AND status = 'active' AND " . \ShopRex\Models\Product::inShopSql());
        $product->execute([(int)$request->post('product_id', 0)]);
        if (!$product = $product->fetch()) {
            return $this->redirect('/account/wishlist');
        }
        $remove = (bool)$request->post('remove');
        // "INSERT IGNORE" does nothing if the product is on the list already.
        $pdo->prepare($remove ? 'DELETE FROM wishlist_items WHERE customer_id = ? AND product_id = ?' : 'INSERT IGNORE INTO wishlist_items (customer_id, product_id) VALUES (?, ?)')
            ->execute([CustomerAuth::current()['id'], $product['id']]);
        // Back to where the button was: the list or the product.
        $this->flash('success', __($remove ? 'wishlist.removed' : 'wishlist.added'));
        return $this->redirect($request->post('back') === 'list' ? '/account/wishlist' : '/product/' . urlencode($product['slug']));
    }
}
