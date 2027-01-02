<?php
/**
 * Admin -> Inventory: one row for everything that has a stock of its own (a
 * product without options, or one combination of a product with options),
 * and the latest changes.
 *
 * @var array<int, array<string, mixed>> $items Rows of InventoryAdminController::SELECT
 * @var array{q: string, stock: string, page: int} $filter q, stock, page: kept when a stock is changed
 * @var array<int, array<string, mixed>> $recentLog The latest rows of inventory_log
 * @var int $pages Number of pages
 * @var int $total Number of entries found
 */
$url = rtrim(SITE_URL, '/') . '/admin/inventory';
?>
<div class="page-header"><h1><?= e(__('admin.inventory')) ?></h1></div>

<form class="toolbar" method="get">
  <input type="search" name="q" aria-label="<?= e(__('admin.products.search_placeholder')) ?>" placeholder="<?= e(__('admin.products.search_placeholder')) ?>" value="<?= e($filter['q']) ?>">
  <select name="stock" aria-label="<?= e(__('admin.dashboard.stock')) ?>">
    <?php foreach (['', 'low', 'out'] as $key): ?><option value="<?= $key ?>" <?= $filter['stock'] === $key ? 'selected' : '' ?>><?= e(__('admin.list.stock_' . ($key ?: 'all'))) ?></option><?php endforeach; ?>
  </select>
  <button class="btn btn-secondary" type="submit"><?= e(__('common.search')) ?></button>
</form>

<div class="card">
  <h2 style="margin-top:0;"><?= e(__('admin.inventory.stock_levels')) ?> <small style="color:var(--color-muted);font-weight:normal;">(<?= (int)$total ?>)</small></h2>
  <div class="table-scroll"><table class="data-table" aria-label="<?= e(__('admin.inventory.stock_levels')) ?>">
    <thead><tr><th scope="col"><?= e(__('admin.product')) ?></th><th scope="col"><?= e(__('admin.dashboard.sku')) ?></th><th scope="col"><?= e(__('admin.dashboard.stock')) ?></th><th scope="col"><?= e(__('admin.dashboard.threshold')) ?></th><th scope="col"><?= e(__('admin.inventory.adjust')) ?></th></tr></thead>
    <tbody>
    <?php foreach ($items as $item): ?>
      <tr>
        <td><a href="<?= rtrim(SITE_URL, '/') ?>/admin/products/<?= (int)$item['product_id'] ?>/edit"><?= e($item['name']) ?></a><?= $item['combination'] !== null ? '<br><small style="color:var(--color-muted);">' . e($item['combination']) . '</small>' : '' ?></td>
        <td><?= e($item['sku']) ?></td>
        <td><?= $item['stock_quantity'] <= $item['stock_threshold'] ? '<span class="badge badge-low">' . (int)$item['stock_quantity'] . '</span>' : (int)$item['stock_quantity'] ?></td>
        <td><?= (int)$item['stock_threshold'] ?></td>
        <td>
          <?php /* A difference ("10", "-3"), not the new stock: sales in between still count. */ ?>
          <form class="stock-form" method="post" action="<?= e($url) ?>/adjust">
            <?= csrfField() ?>
            <input type="hidden" name="product_id" value="<?= (int)$item['product_id'] ?>">
            <input type="hidden" name="variant_id" value="<?= (int)$item['variant_id'] ?>">
            <?php foreach ($filter as $name => $value): ?><input type="hidden" name="<?= $name ?>" value="<?= e($value) ?>"><?php endforeach; ?>
            <input type="number" name="change_qty" aria-label="<?= e(__('admin.inventory.qty_placeholder')) ?>" placeholder="<?= e(__('admin.inventory.qty_placeholder')) ?>" required>
            <select name="reason" aria-label="<?= e(__('admin.inventory.reason')) ?>">
              <?php foreach (['restock', 'return', 'adjustment'] as $reason): ?><option value="<?= $reason ?>"><?= e(__('admin.inventory.reason_' . $reason)) ?></option><?php endforeach; ?>
            </select>
            <button class="btn btn-sm" type="submit"><?= e(__('admin.inventory.apply')) ?><?= srOnly($item['name'] . ' ' . $item['combination']) ?></button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$items): ?><tr><td colspan="5"><?= e(__('admin.products.none_found')) ?></td></tr><?php endif; ?>
    </tbody>
  </table></div>
  <?php renderPagination($filter['page'], $pages, array_filter(['q' => $filter['q'], 'stock' => $filter['stock']])); ?>
</div>

<div class="card">
  <h2 style="margin-top:0;"><?= e(__('admin.inventory.recent_movements')) ?></h2>
  <div class="table-scroll"><table class="data-table" aria-label="<?= e(__('admin.inventory.recent_movements')) ?>">
    <thead><tr><th scope="col"><?= e(__('common.date')) ?></th><th scope="col"><?= e(__('admin.product')) ?></th><th scope="col"><?= e(__('admin.inventory.change')) ?></th><th scope="col"><?= e(__('admin.inventory.reason')) ?></th><th scope="col"><?= e(__('admin.inventory.reference')) ?></th></tr></thead>
    <tbody>
    <?php foreach ($recentLog as $log): ?>
      <tr>
        <td><?= e(formatLocalDate($log['created_at'], true)) ?></td>
        <td><?= e($log['product_name']) ?><?= !empty($log['variant_label']) ? '<br><small style="color:var(--color-muted);">' . e($log['variant_label']) . '</small>' : '' ?></td>
        <?php /* Sign-colored delta: red for a decrease, green for an increase; the leading "+" is added manually since PHP doesn't put one on positive numbers by default (negative numbers already come with their own "-"). */ ?>
        <td style="color: <?= $log['change_qty'] < 0 ? 'var(--color-error)' : 'var(--color-success)' ?>;"><?= $log['change_qty'] > 0 ? '+' : '' ?><?= (int)$log['change_qty'] ?></td>
        <td>
          <?= e(__('admin.inventory.reason_' . $log['reason'])) ?>
          <?php /* Test orders are logged here too (for a complete audit trail) but never actually decrement real stock - see claude_architecture.md's "Test accounts" section - this badge flags which log rows came from a test order rather than a real stock change. */ ?>
          <?php if ($log['is_test']): ?> <span class="badge badge-pending" title="<?= e(__('admin.inventory.test_order_title')) ?>"><?= e(__('admin.dashboard.test_badge')) ?></span><?php endif; ?>
        </td>
        <?php /* An order number, or where staff changed the stock */ ?>
        <td><?= e(['manual adjustment' => __('admin.inventory.reference_manual'), 'product form' => __('admin.inventory.reference_product_form')][$log['reference']] ?? $log['reference']) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (empty($recentLog)): ?><tr><td colspan="5"><?= e(__('admin.inventory.none_yet')) ?></td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>
