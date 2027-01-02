<?php

namespace ShopRex\Controllers\Admin;

use ShopRex\Core\AdminController;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Core\Shop;
use ShopRex\Services\Shops;

/** Admin -> Shops: the shops that share this program, its database and this back office. */
final class ShopAdminController extends AdminController
{
    /**
     * GET /admin/shops - the list, and the form for a new shop or the one in ?edit=.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function index(Request $request): Response
    {
        $edit = Shop::all()[(int)$request->get('edit', 0)] ?? null;
        return $this->page($edit ?? [], []);
    }

    /**
     * POST /admin/shops - saves the form, or deletes the shop in delete_id.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function save(Request $request): Response
    {
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        $shops = $this->container->make(Shops::class);
        if ($deleteId = (int)$request->post('delete_id', 0)) {
            $mayDelete = isset(Shop::all()[$deleteId]) && $shops->mayDelete($deleteId);
            if ($mayDelete) {
                $shops->delete($deleteId);
            }
            $this->flash($mayDelete ? 'success' : 'error', __($mayDelete ? 'admin.shops.flash_deleted' : 'admin.shops.cannot_delete'));
            return $this->redirect('/admin/shops');
        }

        $id = (int)$request->post('id', 0) ?: null;
        if ($id && !isset(Shop::all()[$id])) {
            $this->flash('error', __('admin.shops.not_found'));
            return $this->redirect('/admin/shops');
        }
        $name = trim((string)$request->post('name', ''));
        $url = trim((string)$request->post('url', ''));
        $errors = $shops->errors($id, $name, $url);
        if ($errors) {
            return $this->page(['id' => $id, 'name' => $name, 'url' => $url, 'is_active' => $request->post('is_active') ? 1 : 0, 'is_main' => $id ? Shop::all()[$id]['is_main'] : 0], $errors);
        }
        if ($id) {
            $shops->update($id, $name, $url, (bool)$request->post('is_active'), (bool)$request->post('is_main'));
            $this->flash('success', __('admin.shops.flash_saved'));
        } else {
            $from = (int)$request->post('copy_from', 0);
            $shops->create($name, $url, isset(Shop::all()[$from]) ? $from : (int)Shop::main()['id'], (bool)$request->post('with_range'));
            $this->flash('success', __('admin.shops.flash_created'));
        }
        // adminUrl() already knows the new address: a wrong one shows at once.
        return $this->redirect('/admin/shops');
    }

    /**
     * The page with the list and the form.
     *
     * @param array<string, mixed>  $edit   Values for the form, [] for a new shop
     * @param array<string, string> $errors Messages by field
     * @return Response
     */
    private function page(array $edit, array $errors): Response
    {
        $shops = $this->container->make(Shops::class);
        $counts = [];
        foreach (array_keys(Shop::all()) as $id) {
            $counts[$id] = $this->container->make(\PDO::class)->query(
                "SELECT (SELECT COUNT(*) FROM product_shops WHERE shop_id = $id) AS products, (SELECT COUNT(*) FROM customers WHERE shop_id = $id) AS customers, (SELECT COUNT(*) FROM orders WHERE shop_id = $id) AS orders"
            )->fetch() + ['may_delete' => $shops->mayDelete((int)$id)];
        }
        return $this->render('shops/index', ['shops' => Shop::all(), 'counts' => $counts, 'edit' => $edit, 'errors' => $errors, 'pageTitle' => __('admin.shops')]);
    }
}
