<?php

namespace ShopRex\Controllers\Admin;

use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Models\Product;
use ShopRex\Services\Downloads;
use ShopRex\Services\LicenseKeys;

/** Admin -> License Keys: the stock of keys of each product that is sold with them. */
final class LicenseKeyAdminController extends AdminCrudController
{
    /**
     * Lists the products with license keys.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function index(Request $request): Response
    {
        $keys = $this->container->make(LicenseKeys::class);
        return $this->render('license_keys/index', ['products' => $keys->products(), 'waiting' => $keys->waitingOrders(), 'pageTitle' => __('admin.license_keys')]);
    }

    /**
     * Shows the keys of one product.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function show(Request $request): Response
    {
        $product = Product::find((int)$request->routeParam('id', 0));
        if (!$product) {
            return $this->unknownProduct();
        }
        $keys = $this->container->make(LicenseKeys::class);
        return $this->render('license_keys/show', [
            'product' => $product->toRow(), 'keys' => $keys->ofProduct($product->id), 'waiting' => $keys->waitingOrders($product->id), 'pageTitle' => __('admin.license_keys.title', ['name' => $product->name]),
        ]);
    }

    /**
     * Adds keys, or deletes one that hasn't been sold.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function save(Request $request): Response
    {
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        $product = Product::find((int)$request->routeParam('id', 0));
        if (!$product) {
            return $this->unknownProduct();
        }
        if ($deleteId = (int)$request->post('delete_id', 0)) {
            $isDeleted = $this->container->make(LicenseKeys::class)->delete($product->id, $deleteId);
            $this->flash($isDeleted ? 'success' : 'error', __($isDeleted ? 'admin.license_keys.deleted' : 'admin.license_keys.sold_already'));
            return $this->redirect("/admin/license-keys/{$product->id}");
        }
        try {
            $added = $this->container->make(Downloads::class)->addKeys($product->id, (string)$request->post('license_keys', ''));
            $this->flash('success', __('admin.license_keys.added', ['n' => $added]));
        } catch (\RuntimeException $e) {
            if (get_class($e) !== \RuntimeException::class) {
                throw $e; // a database error is not for reading
            }
            $this->flash('error', $e->getMessage());
        }
        return $this->redirect("/admin/license-keys/{$product->id}");
    }

    /**
     * Back to the list, if somebody opens a product that doesn't exist.
     *
     * @return Response
     */
    private function unknownProduct(): Response
    {
        $this->flash('error', __('admin.product_edit.not_found'));
        return $this->redirect('/admin/license-keys');
    }
}
