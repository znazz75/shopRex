<?php
/**
 * Default product-listing content (home page, a category, and search-
 * within-category views all share this one route/template, via
 * Controllers\Storefront\CatalogController). This is the "home.php"
 * template slot a theme package (src/Views/storefront/theme/<key>/home.php)
 * can override for a structurally different layout - see
 * Core\ThemeManager::resolve(). Every variable used below ($categoryPath,
 * $categoryId, $subcategories, $products, etc.) is set by CatalogController
 * before this file is required.
 *
 * All three "modes" (plain home page, a category page, a search) go
 * through the exact same query/render code in CatalogController::listing()
 * - what differs is just which of these variables end up non-empty:
 * $categoryId/$categoryPath/$subcategories are empty on the home page and
 * on a search, $search is '' outside of a search. The markup below reads
 * those combinations rather than being told outright "which mode" it's in.
 *
 * @var array<int, array<string, mixed>> $categoryPath Breadcrumb trail (root-to-current) when
 *                                viewing a category; empty on the home
 *                                page or a search.
 * @var int|null $categoryId The category being viewed, or null on the
 *                                home page/a search.
 * @var array<int, array<string, mixed>> $subcategories Direct child categories of $categoryId (for
 *                                the row of category "chip" links); empty
 *                                when not on a category page, or the
 *                                category has no children.
 * The list itself, with sorting and filters, is product/list.php; its
 * variables come from Services\ProductListing.
 * @var string $pageTitle Title of the page, also read by the header
 * @var string $search What was searched for, "" for nothing
 */
?>
<?php // Breadcrumb trail is only shown when browsing into a category - the
      // home page and search results have no category context to trace. ?>
<?php if ($categoryPath): ?>
  <nav aria-label="<?= e(__('common.breadcrumb')) ?>">
    <ol class="breadcrumb">
      <li class="breadcrumb-item"><a href="<?= rtrim(SITE_URL, '/') ?>/"><?= e(__('shop.all_products')) ?></a></li>
      <?php // Every ancestor is a link except the last one (the category
            // we're actually on), which is shown as plain, non-clickable
            // "active" breadcrumb text instead. ?>
      <?php foreach ($categoryPath as $i => $crumb): ?>
        <?php if ($i === array_key_last($categoryPath)): ?>
          <li class="breadcrumb-item active" aria-current="page"><?= e($crumb['name']) ?></li>
        <?php else: ?>
          <li class="breadcrumb-item"><a href="<?= e(getCategoryUrl($crumb)) ?>"><?= e($crumb['name']) ?></a></li>
        <?php endif; ?>
      <?php endforeach; ?>
    </ol>
  </nav>
<?php endif; ?>

<?php // getCategoryIntroText() looks up this category's per-language intro
      // blurb (falls back to the shop's default language, then null if
      // there isn't one at all in either) - assigned inline in the `if` so
      // it's only fetched when we're actually on a category page. ?>
<?php if ($categoryId && ($categoryIntroText = getCategoryIntroText($categoryId, getCurrentLanguage()))): ?>
  <div class="category-intro-text mb-3"><?= nl2br(e($categoryIntroText)) ?></div>
<?php endif; ?>

<h1 class="h3 mb-3"><?= $search !== '' ? e(__('shop.search_results', ['query' => $search])) : e($pageTitle) ?></h1>
<?php // The subcategories, to go on from here without a menu ?>
<?php if (!empty($subcategories)): ?>
  <div class="subcategory-chips d-flex flex-wrap align-items-center gap-2 mb-4">
    <?php foreach ($subcategories as $sub): ?>
      <a class="btn btn-sm btn-outline-secondary<?= $sub['image_path'] ? ' with-image' : '' ?>" href="<?= e(getCategoryUrl($sub)) ?>"><?php if ($sub['image_path']): ?><img src="<?= e(UPLOAD_URL . 'thumbs/200/' . rawurlencode($sub['image_path'])) ?>" alt="" loading="lazy"><?php endif; ?><?= e($sub['name']) ?></a>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php $columns = 'row-cols-2 row-cols-md-3 row-cols-lg-4'; $ownField = false; require __DIR__ . '/../../product/list.php'; ?>
