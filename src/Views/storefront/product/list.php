<?php
/**
 * Products with sorting, filters and paging - in both designs' home.php and
 * on the search page. Everything but $columns comes from
 * Services\ProductListing::load().
 *
 * @var string      $columns Bootstrap classes for the number of columns
 * @var bool        $ownField Whether the page has a search field of its own
 * @var string|null $corrected The words used instead, if nothing was found for $search
 * @var array<string, mixed> $filters The chosen filters, see Services\ProductListing::filters()
 * @var array<string, array{label: string, values: array<string, string>}> $optionFilters Options to filter by, each with its label and values
 * @var int $page Number of the page being shown
 * @var array<string, mixed> $paginationParams Parameters of the address to keep in the links
 * @var int $perPage Number of products per page
 * @var array<int, array<string, mixed>> $products The products to show
 * @var string $search What was searched for, "" for nothing
 * @var string $sort How the list is sorted
 * @var string[] $sorts Names of the orders to sort by
 * @var int $totalPages Number of pages
 * @var int $totalProducts Number of products found
 */
$hidden = $ownField ? array_intersect_key($paginationParams, ['q' => 1]) : [];
$resetUrl = '?' . http_build_query(array_intersect_key($paginationParams, ['q' => 1, 'sort' => 1]));
?>
<form class="product-filter mb-3" method="get">
  <?php foreach ($hidden as $name => $value): ?><input type="hidden" name="<?= e($name) ?>" value="<?= e($value) ?>"><?php endforeach; ?>
  <div class="d-flex flex-wrap gap-2 align-items-center">
    <select name="sort" aria-label="<?= e(__('shop.sort_label')) ?>" class="form-select form-select-sm w-auto">
      <?php foreach ($sorts as $key): ?><option value="<?= $key ?>" <?= $sort === $key ? 'selected' : '' ?>><?= e(__('shop.sort_' . $key)) ?></option><?php endforeach; ?>
    </select>
    <select name="per_page" aria-label="<?= e(__('shop.per_page_label')) ?>" class="form-select form-select-sm w-auto">
      <?php foreach (PER_PAGE_OPTIONS as $opt): ?><option value="<?= e($opt) ?>" <?= $perPage === $opt ? 'selected' : '' ?>><?= $opt === 'all' ? e(__('shop.show_all')) : e(__('shop.per_page', ['n' => $opt])) ?></option><?php endforeach; ?>
    </select>
    <button class="btn btn-sm btn-outline-secondary" type="submit"><?= e(__('common.apply')) ?></button>
    <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#productFilter" aria-controls="productFilter" aria-expanded="<?= $filters['active'] ? 'true' : 'false' ?>"><i class="bi bi-funnel me-1" aria-hidden="true"></i><?= e($filters['active'] ? __('shop.filter_active', ['n' => $filters['active']]) : __('shop.filter')) ?></button>
    <?php if ($filters['active']): ?><a class="small" href="<?= e($resetUrl) ?>"><?= e(__('shop.filter_reset')) ?></a><?php endif; ?>
  </div>
  <div class="collapse<?= $filters['active'] ? ' show' : '' ?>" id="productFilter">
    <div class="d-flex flex-wrap gap-3 align-items-end border rounded p-3 mt-2">
      <?php if (!$ownField): ?>
        <div><label class="form-label small mb-1" for="filter_q"><?= e(__('shop.filter_text')) ?></label><input type="search" class="form-control form-control-sm" id="filter_q" name="q" value="<?= e($search) ?>"></div>
      <?php endif; ?>
      <div>
        <div class="form-label small mb-1" id="price_label"><?= e(__('shop.filter_price', ['currency' => \ShopRex\Core\Registry::container()->make(\ShopRex\Services\Market::class)->currency()])) ?></div>
        <div class="d-flex gap-1 align-items-center" role="group" aria-labelledby="price_label">
          <input type="number" min="0" step="0.01" class="form-control form-control-sm" style="width:90px;" id="price_from" name="price_from" value="<?= e($filters['price_from'] ?? '') ?>" placeholder="<?= e(__('shop.filter_from')) ?>" aria-label="<?= e(__('shop.filter_from')) ?>">
          –
          <input type="number" min="0" step="0.01" class="form-control form-control-sm" style="width:90px;" name="price_to" value="<?= e($filters['price_to'] ?? '') ?>" placeholder="<?= e(__('shop.filter_to')) ?>" aria-label="<?= e(__('shop.filter_to')) ?>">
        </div>
      </div>
      <?php foreach ($optionFilters as $name => $option): $id = 'option_' . md5((string)$name); ?>
        <div>
          <label class="form-label small mb-1" for="<?= $id ?>"><?= e($option['label']) ?></label>
          <select class="form-select form-select-sm" id="<?= $id ?>" name="option[]">
            <option value=""><?= e(__('shop.filter_any')) ?></option>
            <?php foreach ($option['values'] as $value => $label): ?><option value="<?= e($name . ':' . $value) ?>" <?= ($filters['options'][$name] ?? null) === (string)$value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
          </select>
        </div>
      <?php endforeach; ?>
      <div class="form-check mb-1"><input class="form-check-input" type="checkbox" id="available" name="available" value="1" <?= $filters['available'] ? 'checked' : '' ?>><label class="form-check-label small" for="available"><?= e(__('shop.filter_available')) ?></label></div>
      <button class="btn btn-sm btn-primary" type="submit"><?= e(__('common.apply')) ?></button>
    </div>
  </div>
</form>

<?php if ($corrected !== null): ?><p class="alert alert-info py-2"><?= e(__('search.corrected', ['query' => $search, 'other' => $corrected])) ?></p><?php endif; ?>

<?php if (!$products): ?>
  <p class="text-secondary"><?= e(__('shop.no_products')) ?></p>
<?php else: ?>
  <p class="text-secondary small">
    <?= $totalProducts === 1 ? e(__('shop.product_count_one')) : e(__('shop.product_count', ['n' => $totalProducts])) ?>
    <?= $totalPages > 1 ? ' &middot; ' . e(__('shop.page_of', ['current' => $page, 'total' => $totalPages])) : '' ?>
    <?= taxNote() !== '' ? ' &middot; ' . e(taxNote()) : '' ?>
  </p>
  <div class="row <?= e($columns) ?> g-4">
    <?php foreach ($products as $product): ?>
      <?php require __DIR__ . '/card.php'; ?>
    <?php endforeach; ?>
  </div>
  <div class="mt-4"><?php renderPagination($page, $totalPages, $paginationParams); ?></div>
<?php endif; ?>
