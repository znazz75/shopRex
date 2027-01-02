<?php

namespace ShopRex\Controllers\Admin;

use ShopRex\Core\Auth\AdminShops;
use ShopRex\Core\Container;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Core\Shop;
use ShopRex\Services\ProductListing;

/**
 * What is in stock across all products, a form to change it, and the latest
 * changes. Editing one product as a whole is ProductEditController's job.
 */
final class InventoryAdminController extends AdminCrudController
{
    /**
     * Raw database handle for this controller's queries against
     * `products`/`product_variants`/`inventory_log`.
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

    /** Everything with a stock of its own: products without options, and each combination of the others. */
    private const SELECT = "SELECT p.id AS product_id, NULL AS variant_id, p.name, p.sku, NULL AS combination, p.stock_quantity, p.stock_threshold
            FROM products p WHERE {shops} AND p.is_digital = 0 AND NOT EXISTS (SELECT 1 FROM product_options WHERE product_id = p.id)
        UNION ALL
        SELECT p.id, pv.id, p.name, COALESCE(pv.sku, p.sku),
               (SELECT GROUP_CONCAT(po.name, ': ', pov.value ORDER BY po.sort_order, po.id SEPARATOR ', ')
                FROM product_variant_values pvv JOIN product_option_values pov ON pov.id = pvv.product_option_value_id JOIN product_options po ON po.id = pov.product_option_id
                WHERE pvv.product_variant_id = pv.id), pv.stock_quantity, p.stock_threshold
            FROM product_variants pv JOIN products p ON p.id = pv.product_id WHERE {shops} AND p.is_digital = 0";

    /**
     * GET /admin/inventory - what is in stock, the least first, and the latest changes. ?q= searches,
     * ?stock=low|out filters, ?per_page=all shows everything.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function index(Request $request): Response
    {
        $filter = self::filter($request->get(...));
        $where = $params = [];
        // Every word has to appear in the name, SKU or combination. The values are passed
        // separately ("?"), so nobody can slip in SQL.
        foreach (ProductListing::words($filter['q']) as $word) {
            $where[] = "CONCAT_WS(' ', name, sku, combination) LIKE ?";
            $params[] = ProductListing::like($word);
        }
        if ($filter['stock'] !== '') {
            $where[] = $filter['stock'] === 'out' ? 'stock_quantity <= 0' : 'stock_quantity <= stock_threshold';
        }
        // SELECT is a list of products and combinations. It is used like a table here, so that both
        // can be searched together.
        $sql = 'FROM (' . strtr(self::SELECT, ['{shops}' => AdminShops::productSql()]) . ') items' . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
        // Count first, to know how many pages there are, and then read only this page.
        $count = $this->pdo->prepare("SELECT COUNT(*) $sql");
        $count->execute($params);
        $total = (int)$count->fetchColumn();
        $all = $request->get('per_page', '') === 'all';
        $pages = $all ? 1 : max(1, (int)ceil($total / self::PER_PAGE));
        $filter['page'] = min($filter['page'], $pages);
        $stmt = $this->pdo->prepare("SELECT * $sql ORDER BY stock_quantity, name, product_id, variant_id" . ($all ? '' : ' LIMIT ' . self::PER_PAGE . ' OFFSET ' . ($filter['page'] - 1) * self::PER_PAGE));
        $stmt->execute($params);
        $items = $stmt->fetchAll();

        // Shows the last 20 stock changes (manual adjustments, sales,
        // etc.) across every product/variant, newest first.
        $recentLog = $this->pdo->query(
            "SELECT il.*, p.name AS product_name, o.shop_id,
                    (SELECT GROUP_CONCAT(po.name, ': ', pov.value SEPARATOR ', ')
                     FROM product_variant_values pvv
                     JOIN product_option_values pov ON pov.id = pvv.product_option_value_id
                     JOIN product_options po ON po.id = pov.product_option_id
                     WHERE pvv.product_variant_id = il.product_variant_id) AS variant_label
             FROM inventory_log il
             JOIN products p ON p.id = il.product_id
             LEFT JOIN orders o ON o.order_number = il.reference
             WHERE " . AdminShops::productSql() . "
             ORDER BY il.created_at DESC, il.id DESC LIMIT 20"
        )->fetchAll();
        // The stock is shared, so orders of other shops change it as well. Whoever doesn't work there
        // learns the shop, but not the number, which would open the order.
        foreach ($recentLog as &$entry) {
            if ($entry['shop_id'] !== null && !AdminShops::may((int)$entry['shop_id'])) {
                $entry['reference'] = Shop::name((int)$entry['shop_id']);
            }
        }
        unset($entry);

        return $this->render('inventory/index', compact('items', 'filter', 'total', 'pages', 'recentLog') + ['pageTitle' => __('admin.inventory')]);
    }

    /**
     * Manually adjusts one product's (or one variant's) stock quantity by a
     * +/- amount and logs it to inventory_log - the only place besides an
     * actual sale/order that stock levels change. GREATEST(0, ...) in the
     * UPDATEs stops a large negative adjustment from ever driving stock
     * below zero.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function adjust(Request $request): Response
    {
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }

        $productId = (int)$request->post('product_id', 0);
        $variantId = (int)$request->post('variant_id', 0);
        $changeQty = (int)$request->post('change_qty', 0);
        $reason = in_array($request->post('reason', ''), ['restock', 'adjustment', 'return'], true) ? $request->post('reason') : 'adjustment';
        $adminId = $this->admin['id'];

        // Nothing to do if no product was picked or the change amount is
        // zero (a zero-quantity "adjustment" wouldn't be a real change).
        if ($productId && !AdminShops::mayEdit('product', $productId)) {
            $this->flash('error', __('admin.shops.not_yours'));
        } elseif ($productId && $changeQty !== 0) {
            // Transaction: the stock update and its audit-log entry must
            // both land or neither should - otherwise a failure between
            // the two would leave stock changed with no record of why.
            $this->pdo->beginTransaction();
            try {
                // Two different tables get the stock update depending on
                // whether this product has variants (see index()'s
                // comment on the same split). "AND product_id = ?" makes
                // sure the variant belongs to the posted product - stops a
                // crafted variant_id from touching another product's stock.
                [$table, $where, $ids] = $variantId
                    ? ['product_variants', 'id = ? AND product_id = ?', [$variantId, $productId]]
                    : ['products', 'id = ?', [$productId]];
                $stockStmt = $this->pdo->prepare("SELECT stock_quantity FROM $table WHERE $where FOR UPDATE");
                $stockStmt->execute($ids);
                $stock = $stockStmt->fetchColumn();
                if ($stock === false) {
                    throw new \RuntimeException(__('admin.inventory.not_found'));
                }
                // Stock never drops below zero, and the log shows what really changed.
                $changeQty = max(-(int)$stock, $changeQty);
                $this->pdo->prepare("UPDATE $table SET stock_quantity = stock_quantity + ? WHERE $where")->execute([$changeQty, ...$ids]);
                $this->pdo->prepare('INSERT INTO inventory_log (product_id, product_variant_id, change_qty, reason, reference, created_by) VALUES (?, ?, ?, ?, "manual adjustment", ?)')
                    ->execute([$productId, $variantId ?: null, $changeQty, $reason, $adminId]);
                $this->pdo->commit();
                $this->flash('success', __('admin.inventory.flash_updated'));
            } catch (\Throwable $e) {
                $this->pdo->rollBack();
                $this->flash('error', __('admin.inventory.update_error', ['message' => $this->reason($e)]));
            }
        }
        $filter = array_filter(self::filter($request->post(...)), fn ($value) => !in_array($value, ['', 1], true));
        return $this->redirect('/admin/inventory' . ($filter ? '?' . http_build_query($filter) : ''));
    }

    /**
     * Reads search text, stock filter and page number, and replaces everything unexpected by the
     * default. Takes a function that returns a value by name, so that it works for an address and
     * for a form alike.
     *
     * @param callable(string): string $value Reads one parameter: gets its name, returns its value
     * @return array{q: string, stock: string, page: int}
     */
    private static function filter(callable $value): array
    {
        $stock = (string)$value('stock', '');
        return ['q' => trim((string)$value('q', '')), 'stock' => in_array($stock, ['low', 'out'], true) ? $stock : '', 'page' => max(1, (int)$value('page', 1))];
    }
}
