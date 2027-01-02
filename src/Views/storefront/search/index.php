<?php
/**
 * Storefront global search results page: the products of every category, and
 * categories whose name fits. Rendered by
 * Controllers\Storefront\SearchController::index() at /search?q=....
 * Just the body; Core\Renderer::render() wraps it with the theme's
 * header.php/footer.php.
 *
 * @var string $query The search term; '' = nothing searched yet.
 * @var array<int, array<string, mixed>> $categories Visible categories whose name fits.
 *
 * The products come from Services\ProductListing, see product/list.php.
 * @var array<string, mixed> $filters The chosen filters, see Services\ProductListing::filters()
 * @var int $totalProducts Number of products found
 */
?>

<h1 class="h3 mb-4">
  <?= $query !== '' ? e(__('shop.search_results', ['query' => $query])) : e(__('search.title')) ?>
</h1>

<form class="d-flex gap-2 mb-4" method="get" style="max-width:420px;">
  <input class="form-control" type="search" name="q" aria-label="<?= e(__('nav.search_placeholder')) ?>" placeholder="<?= e(__('nav.search_placeholder')) ?>" value="<?= e($query) ?>">
  <button class="btn btn-primary" type="submit" aria-label="<?= e(__('common.search')) ?>"><i class="bi bi-search" aria-hidden="true"></i></button>
</form>

<?php // Three-way branch: (1) no search performed yet - just a prompt to
      // type something; (2) searched but nothing matched in either
      // categories or products - an explicit "no results" notice; (3) got
      // at least one kind of match - show whichever of categories/products
      // actually has results. ?>
<?php if ($query === ''): ?>
  <p class="text-secondary"><?= e(__('search.prompt')) ?></p>
<?php elseif (!$categories && !$totalProducts && !$filters['active']): ?>
  <div class="alert alert-info"><?= e(__('search.no_results', ['query' => $query])) ?></div>
<?php else: ?>

  <?php // Matching categories shown first, as quick-link chips (not a full
        // category listing - just enough to route the visitor to the right
        // one) - only rendered when there's at least one match. ?>
  <?php if (!empty($categories)): ?>
    <h2 class="h5"><?= e(__('search.categories_count', ['n' => count($categories)])) ?></h2>
    <div class="d-flex flex-wrap gap-2 mb-4">
      <?php foreach ($categories as $cat): ?>
        <a class="btn btn-outline-secondary" href="<?= e(getCategoryUrl($cat)) ?>">
          <i class="bi bi-tag me-1" aria-hidden="true"></i><?= e($cat['name']) ?>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if ($totalProducts || $filters['active']): ?>
    <?php $columns = 'row-cols-2 row-cols-md-3 row-cols-lg-4'; $ownField = true; require __DIR__ . '/../product/list.php'; ?>
  <?php else: ?>
    <p class="text-secondary"><?= e(__('search.no_products_hint')) ?></p>
  <?php endif; ?>

<?php endif; ?>
