<?php

namespace ShopRex\Controllers\Admin;

use ShopRex\Core\Auth\AdminShops;
use ShopRex\Core\Container;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Models\Product;
use ShopRex\Services\CategoryTreeService;
use ShopRex\Services\ProductImages;
use ShopRex\Services\ProductListing;
use ShopRex\Services\ProductOptions;
use ShopRex\Support\FormerAddress;
use ShopRex\Support\Slugger;

/**
 * The product list: search, filter, duplicate, delete in the admin back
 * office.   Kept separate from
 * ProductEditController because the list/search/delete flow and the
 * create/edit form are two very different concerns - this file stays a
 * short, simple "browse and remove" page while all the per-language
 * translation/option/variant complexity lives in the edit controller.
 */
final class ProductAdminController extends AdminCrudController
{
    /**
     * Shared PDO connection used for the raw list/search/delete queries below.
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

    private const PER_PAGE = 50;
    private const SORTS = ['newest' => 'p.created_at DESC, p.id DESC', 'name' => 'p.name, p.id', 'sku' => 'p.sku', 'price' => 'p.price, p.id', 'stock' => 'available_stock, p.id'];

    /**
     * GET /admin/products - 50 on a page; ?per_page=all shows every product.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function index(Request $request): Response
    {
        // 1. The filters from the address. Only known values count; anything else means "no
        //    filter".
        $filter = ['q' => trim((string)$request->get('q', '')), 'category' => (string)$request->get('category', '')];
        foreach (['status' => ['active', 'draft', 'archived'], 'stock' => ['low', 'out'], 'sort' => array_keys(self::SORTS)] as $name => $allowed) {
            $filter[$name] = in_array($request->get($name, ''), $allowed, true) ? $request->get($name) : '';
        }
        $tree = $this->container->make(CategoryTreeService::class);
        // 2. Turn them into conditions. The values are passed separately ("?"), so nobody can slip
        //    in SQL.
        $where = [AdminShops::productSql()];
        $params = [];
        foreach (ProductListing::words($filter['q']) as $word) {
            $where[] = "(CONCAT_WS(' ', p.name, p.sku) LIKE ? OR EXISTS (SELECT 1 FROM product_variants WHERE product_id = p.id AND sku LIKE ?))";
            array_push($params, ProductListing::like($word), ProductListing::like($word));
        }
        if ($filter['status'] !== '') {
            $where[] = 'p.status = ?';
            $params[] = $filter['status'];
        }
        if ($filter['category'] === 'none') {
            $where[] = 'p.category_id IS NULL';
        } elseif ((int)$filter['category'] > 0) {
            // The category and everything below it. The ids come from the database and are numbers.
            $where[] = 'p.category_id IN (' . implode(',', $tree->descendantIds((int)$filter['category'])) . ')';
        }
        if ($filter['stock'] !== '') {
            // With options, one combination is enough: that one cannot be bought
            $limit = $filter['stock'] === 'out' ? '0' : 'p.stock_threshold';
            $where[] = "p.is_digital = 0 AND (CASE WHEN EXISTS (SELECT 1 FROM product_options WHERE product_id = p.id)
                THEN EXISTS (SELECT 1 FROM product_variants WHERE product_id = p.id AND stock_quantity <= $limit) ELSE p.stock_quantity <= $limit END)";
        }
        $where = ' WHERE ' . implode(' AND ', $where);
        // 3. Count first, to know how many pages there are, and then read only this page.
        $count = $this->pdo->prepare("SELECT COUNT(*) FROM products p$where");
        $count->execute($params);
        $total = (int)$count->fetchColumn();
        $all = $request->get('per_page', '') === 'all';
        $pages = $all ? 1 : max(1, (int)ceil($total / self::PER_PAGE));
        $page = min($pages, max(1, (int)$request->get('page', 1)));
        $stmt = $this->pdo->prepare(
            'SELECT ' . Product::listColumnsSql() . ", c.name AS category_name, COALESCE((SELECT GROUP_CONCAT(s.shop_id ORDER BY s.shop_id) FROM product_shops s WHERE s.product_id = p.id), '') AS shops
             FROM products p LEFT JOIN categories c ON c.id = p.category_id$where
             ORDER BY " . self::SORTS[$filter['sort'] ?: 'newest'] . ($all ? '' : ' LIMIT ' . self::PER_PAGE . ' OFFSET ' . ($page - 1) * self::PER_PAGE)
        );
        $stmt->execute($params);
        $products = $stmt->fetchAll();
        // 4. Names for the table: tax rates in the language of the back office, categories as a
        //    tree for the filter.
        $rates = $this->container->make(\ShopRex\Services\TranslationOverlay::class)->applyToNames('tax_rates', $this->pdo->query('SELECT id, name FROM tax_rates')->fetchAll());
        $taxRateNames = array_column($rates, 'name', 'id');
        $categories = $tree->flatten($tree->tree());

        return $this->render('products/index', compact('filter', 'products', 'categories', 'total', 'page', 'pages', 'taxRateNames') + ['sorts' => array_keys(self::SORTS), 'pageTitle' => __('admin.products')]);
    }

    /**
     * POST /admin/products/{id}/duplicate - a draft with the same texts, options
     * and images. Stock, files for download, reviews and the SKUs of the
     * combinations belong to the original alone.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function duplicate(Request $request): Response
    {
        // Stop if the form does not come from a page of this shop, see Core\Csrf.
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        // 1. Read the original.
        $id = (int)$request->routeParam('id', 0);
        $stmt = $this->pdo->prepare('SELECT * FROM products WHERE id = ?');
        $stmt->execute([$id]);
        $product = $stmt->fetch();
        if (!$product) {
            $this->flash('error', __('admin.product_edit.not_found'));
            return $this->redirect('/admin/products');
        }
        // 2. Name, SKU and address must not exist twice, so the copy gets new ones. The loop counts
        //    up until the SKU is free.
        $name = __('admin.products.copy_name', ['name' => mb_substr($product['name'], 0, 180)]);
        for ($n = 1; Product::skuIsTaken($sku = mb_substr($product['sku'], 0, 55) . '-COPY' . ($n > 1 ? $n : ''), null, $this->pdo); $n++);
        // "+" keeps the values on the left and takes everything else from the original. Times, id
        // and ratings are the original's own.
        $copy = ['name' => $name, 'sku' => $sku, 'slug' => Product::freeSlug(Slugger::slug($name), null, $this->pdo), 'status' => 'draft', 'stock_quantity' => 0] + $product;
        unset($copy['id'], $copy['created_at'], $copy['updated_at']);

        // 3. Options and values without their ids are saved as new ones.
        $options = (new ProductOptions($this->pdo))->load($id);
        foreach ($options['groups'] as &$group) {
            $group['id'] = null;
            foreach ($group['values'] as &$value) {
                $value['id'] = null;
            }
            unset($value);
        }
        unset($group);

        // 4. Save it all together or not at all. The images are copied first, because options and
        //    combinations refer to them: $images says which copy belongs to which original.
        $images = [];
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('INSERT INTO products (' . implode(', ', array_keys($copy)) . ') VALUES (' . implode(', ', array_fill(0, count($copy), '?')) . ')')->execute(array_values($copy));
            $newId = (int)$this->pdo->lastInsertId();
            $this->pdo->prepare('INSERT INTO product_translations (product_id, language, name, short_description, description) SELECT ?, language, name, short_description, description FROM product_translations WHERE product_id = ?')->execute([$newId, $id]);
            AdminShops::offer('product', $newId, AdminShops::offeredIn('product', $id));
            $images = $this->container->make(ProductImages::class)->copyAll($id, $newId);
            foreach ($options['groups'] as &$group) {
                $group['image'] = $images[$group['image'] ?? 0] ?? null;
            }
            unset($group);
            // Combinations keep their values, but start without stock and without SKU.
            foreach ($options['variants'] as &$variant) {
                $variant = ['values' => $variant['values'], 'stock' => 0, 'was' => null, 'sku' => '', 'image' => $images[$variant['image'] ?? 0] ?? null];
            }
            unset($variant);
            (new ProductOptions($this->pdo))->save($newId, $options, $this->admin['id']);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            // The database takes its changes back by itself, files have to be deleted here.
            if ($images) {
                $this->removeImages($newId);
            }
            $this->pdo->rollBack();
            throw $e;
        }
        $this->flash('success', __('admin.products.flash_duplicated'));
        return $this->redirect('/admin/products/' . $newId . '/edit');
    }

    /**
     * Deletes the image files of a product. Its rows in the database go by
     * themselves (ON DELETE CASCADE), files don't.
     *
     * @param int $productId Id of the product
     * @return void
     */
    private function removeImages(int $productId): void
    {
        $stmt = $this->pdo->prepare('SELECT image_path, cropped_path FROM product_images WHERE product_id = ?');
        $stmt->execute([$productId]);
        foreach ($stmt->fetchAll() as $image) {
            ProductImages::remove($image['image_path'], $image['cropped_path']);
        }
    }

    /**
     * Permanently deletes one product by id, after checking the submitted
     * form carries a valid CSRF token. Every dependent row (translations,
     * images, options/values, variants, cart_items, inventory_log) is
     * cleaned up automatically by the DB's ON DELETE CASCADE foreign keys
     * (see sql/schema.sql); order_items instead uses ON DELETE SET NULL,
     * so historical orders keep their line items - deleting a product
     * never rewrites past order history. The one thing the database can't
     * clean up on its own is the actual uploaded image *files* on disk
     * (product_images rows disappear via cascade, but their files don't),
     * so those are unlinked explicitly first, same as
     * ProductImageController's own single-image delete action does.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function delete(Request $request): Response
    {
        // Blocks a cross-site request forgery attempt (a malicious page tricking
        // a logged-in admin's browser into submitting this delete form) - see
        // Controller::requireCsrf().
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        $productId = (int)$request->post('delete_id');
        if (!AdminShops::mayDelete('product', $productId)) { // another shop sells it, too
            $this->flash('error', __('admin.shops.delete_elsewhere'));
            return $this->redirect('/admin/products');
        }

        $this->removeImages($productId);
        FormerAddress::forget('product', $productId, $this->pdo);
        $this->container->make(\ShopRex\Services\Downloads::class)->deleteAll($productId);
        $this->pdo->prepare('DELETE FROM products WHERE id = ?')->execute([$productId]);
        $this->flash('success', __('admin.products.flash_deleted'));
        return $this->redirect('/admin/products');
    }
}
