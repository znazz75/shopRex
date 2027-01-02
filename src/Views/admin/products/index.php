<?php
/**
 * Admin -> Products: the searchable product catalog list. Each row surfaces
 * several derived states via global helper functions (see
 * src/view-helpers.php) rather than raw columns - active discount, VAT
 * gross price, availability window, low-stock flag - so this file is
 * mostly about *when* to show which badge/column, not raw data access.
 *
 * @var array<string, string> $filter q, status, category, stock, sort
 * @var array<int, array<string, mixed>> $products The rows of this page, with Product::listColumnsSql()
 * @var array<int, array<string, mixed>> $categories Flat category tree with 'depth'
 * @var int $page Number of the page being shown
 * @var string $pageTitle Title of the page, also read by the header
 * @var int $pages Number of pages
 * @var string[] $sorts Names of the orders to sort by
 * @var array<int, string> $taxRateNames Id of the tax rate => its name
 * @var int $total Number of entries found
 */
?>
<div class="page-header">
  <h1><?= e(__('admin.products')) ?></h1>
  <div style="display:flex;gap:8px;flex-wrap:wrap;">
    <a class="btn btn-secondary" href="<?= rtrim(SITE_URL, '/') ?>/admin/products/export"><?= e(__('admin.export')) ?></a>
    <a class="btn btn-secondary" href="<?= rtrim(SITE_URL, '/') ?>/admin/products/import"><?= e(__('admin.import')) ?></a>
    <a class="btn" href="<?= rtrim(SITE_URL, '/') ?>/admin/products/create">+ <?= e(__('admin.products.add')) ?></a>
  </div>
</div>

<form class="toolbar" method="get">
  <input type="search" name="q" aria-label="<?= e(__('admin.products.search_placeholder')) ?>" placeholder="<?= e(__('admin.products.search_placeholder')) ?>" value="<?= e($filter['q']) ?>">
  <select name="status" aria-label="<?= e(__('common.status')) ?>">
    <option value=""><?= e(__('admin.list.status_all')) ?></option>
    <?php foreach (['active', 'draft', 'archived'] as $status): ?><option value="<?= $status ?>" <?= $filter['status'] === $status ? 'selected' : '' ?>><?= e(codeLabel($status)) ?></option><?php endforeach; ?>
  </select>
  <select name="category" aria-label="<?= e(__('admin.products.category')) ?>">
    <option value=""><?= e(__('admin.list.category_all')) ?></option>
    <option value="none" <?= $filter['category'] === 'none' ? 'selected' : '' ?>><?= e(__('admin.list.category_none')) ?></option>
    <?php foreach ($categories as $category): ?><option value="<?= (int)$category['id'] ?>" <?= $filter['category'] === (string)$category['id'] ? 'selected' : '' ?>><?= str_repeat('&mdash; ', $category['depth']) . e($category['name']) ?></option><?php endforeach; ?>
  </select>
  <select name="stock" aria-label="<?= e(__('admin.dashboard.stock')) ?>">
    <?php foreach (['', 'low', 'out'] as $key): ?><option value="<?= $key ?>" <?= $filter['stock'] === $key ? 'selected' : '' ?>><?= e(__('admin.list.stock_' . ($key ?: 'all'))) ?></option><?php endforeach; ?>
  </select>
  <select name="sort" aria-label="<?= e(__('shop.sort_label')) ?>">
    <?php foreach ($sorts as $key): ?><option value="<?= $key ?>" <?= $filter['sort'] === $key ? 'selected' : '' ?>><?= e(__('admin.list.sort_' . $key)) ?></option><?php endforeach; ?>
  </select>
  <button class="btn btn-secondary" type="submit"><?= e(__('common.search')) ?></button>
</form>

<?php /* The gross-price and tax-rate columns only make sense when VAT is charged at all (see vatIsEnabled()) - some shops legally don't charge VAT, so those two columns (and their matching <td>s per row below, plus the colspan on the empty-state row) are entirely omitted rather than shown empty. */ ?>
<div class="table-scroll"><table class="data-table data-table-wide" aria-label="<?= e($pageTitle) ?>">
  <thead><tr><th scope="col"><?= srOnly(__('a11y.image')) ?></th><th scope="col"><?= e(__('admin.products.name')) ?></th><th scope="col"><?= e(__('admin.dashboard.sku')) ?></th><th scope="col"><?= e(__('admin.products.category')) ?></th><th scope="col"><?= e(__('admin.products.price_net')) ?></th><?php if (vatIsEnabled()): ?><th scope="col"><?= e(__('admin.products.price_gross')) ?></th><th scope="col"><?= e(__('admin.products.tax')) ?></th><?php endif; ?><th scope="col"><?= e(__('admin.products.discount')) ?></th><th scope="col"><?= e(__('admin.products.availability')) ?></th><th scope="col"><?= e(__('admin.dashboard.stock')) ?></th><th scope="col"><?= e(__('common.status')) ?></th><th scope="col"><?= srOnly(__('a11y.actions')) ?></th></tr></thead>
  <tbody>
  <?php foreach ($products as $p): ?>
    <?php /* getActiveDiscount() returns the discount actually in effect RIGHT NOW (respecting any scheduled start/end dates via Services\DiscountCalculator), or null - a product can have a discount configured but not currently active (e.g. scheduled for the future, or already expired), which is why the badge logic below checks discount_type separately from this. */ ?>
    <?php $discount = getActiveDiscount($p); ?>
    <tr>
      <?php /* getPrimaryImage() prefers an admin-cropped image over the raw upload, and falls back to a placeholder graphic if the product has no image at all - see src/view-helpers.php. */ ?>
      <td><img loading="lazy" <?= primaryImageAttributes($p, '60px') ?> alt=""></td>
      <td><a href="<?= rtrim(SITE_URL, '/') ?>/admin/products/<?= (int)$p['id'] ?>/edit"><?= e($p['name']) ?></a></td>
      <td><?= e($p['sku']) ?></td>
      <td><?= e($p['category_name'] ?? '-') ?></td>
      <td><?= formatPrice(getGrossPrice($p) - \ShopRex\Services\TaxCalculator::contained(getGrossPrice($p), getTaxRatePercent($p))) ?></td>
      <?php if (vatIsEnabled()): ?>
        <?php /* getGrossPrice() adds this product's tax rate on top of the net price stored on it - what the customer would actually pay. */ ?>
        <td><?= formatPrice(getGrossPrice($p)) ?></td>
        <td><?= isset($taxRateNames[$p['tax_rate_id'] ?? 0]) ? e($taxRateNames[$p['tax_rate_id']] . ' (' . formatPercent((float)$p['tax_rate_percent']) . ')') : '&mdash;' ?></td>
      <?php endif; ?>
      <td>
        <?php /* Three possible states: a discount is live right now (green-ish badge with its label); a discount is configured but not currently active, i.e. scheduled/expired (amber badge); or there's no discount at all (dash). */ ?>
        <?php if ($discount): ?>
          <span class="badge badge-processing"><?= e($discount['label']) ?></span>
        <?php elseif ($p['discount_type'] !== 'none'): ?>
          <span class="badge badge-pending"><?= e(__('admin.products.scheduled_expired')) ?></span>
        <?php else: ?>
          &mdash;
        <?php endif; ?>
      </td>
      <td>
        <?php /* A product can have an optional available_from/available_until window (e.g. a seasonal item). isRowCurrentlyAvailable() checks that window against the current time; the elseif then distinguishes "currently active but time-limited" from "no window at all, always available" for the badge text. */ ?>
        <?php if (!\ShopRex\Models\Product::isRowCurrentlyAvailable($p)): ?>
          <span class="badge badge-cancelled"><?= e(__('admin.products.outside_window')) ?></span>
        <?php elseif ($p['available_from'] || $p['available_until']): ?>
          <span class="badge badge-completed"><?= e(__('admin.products.active_windowed')) ?></span>
        <?php else: ?>
          <?= e(__('admin.products.always')) ?>
        <?php endif; ?>
      </td>
      <td><?= $p['is_digital'] ? e(__('admin.products.download')) : ($p['available_stock'] <= $p['stock_threshold'] ? '<span class="badge badge-low">' . (int)$p['available_stock'] . '</span>' : (int)$p['available_stock']) ?></td>
      <td><span class="badge badge-<?= $p['status'] === 'active' ? 'completed' : 'pending' ?>"><?= e(codeLabel($p['status'])) ?></span></td>
      <td>
        <a class="btn btn-sm btn-secondary" href="<?= rtrim(SITE_URL, '/') ?>/admin/products/<?= (int)$p['id'] ?>/edit"><?= e(__('common.edit')) ?><?= srOnly($p['name']) ?></a>
        <form method="post" action="<?= rtrim(SITE_URL, '/') ?>/admin/products/<?= (int)$p['id'] ?>/duplicate" style="display:inline;">
          <?= csrfField() ?>
          <button class="btn btn-sm btn-secondary" type="submit"><?= e(__('admin.products.duplicate')) ?><?= srOnly($p['name']) ?></button>
        </form>
        <form method="post" action="<?= rtrim(SITE_URL, '/') ?>/admin/products/delete" style="display:inline;" data-confirm="<?= e(__($p['is_digital'] ? 'admin.products.confirm_delete_digital' : 'admin.products.confirm_delete')) ?>">
          <?= csrfField() ?>
          <input type="hidden" name="delete_id" value="<?= (int)$p['id'] ?>">
          <button class="btn btn-sm btn-danger" type="submit"><?= e(__('common.delete')) ?><?= srOnly($p['name']) ?></button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php /* colspan must match however many <th> columns are actually rendered above - 12 with the VAT columns shown, 10 without - otherwise the empty-state message wouldn't span the full table width. */ ?>
  <?php if (empty($products)): ?><tr><td colspan="<?= vatIsEnabled() ? 12 : 10 ?>"><?= e(__('admin.products.none_found')) ?></td></tr><?php endif; ?>
  </tbody>
</table></div>
<p style="color:var(--color-muted);"><?= e($total === 1 ? __('shop.product_count_one') : __('shop.product_count', ['n' => $total])) ?></p>
<?php renderPagination($page, $pages, array_filter($filter)); ?>
