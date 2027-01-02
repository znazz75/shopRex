<?php
/**
 * "Sidebar Filters" theme package's override of the home.php template slot
 * (see .../theme/default/home.php for the default this replaces, and
 * Core\ThemeManager::resolve() for how it's selected). Structurally
 * different from the default: a persistent category tree in a left
 * sidebar instead of a top breadcrumb + subcategory-chip row. Every
 * variable used below is set by Controllers\Storefront\CatalogController
 * before this file is required.
 *
 * Like the default theme's home.php, this one template handles the home
 * page, a category page, and search results - see that file's docblock
 * for the full explanation of how the variables combine to distinguish
 * those three cases (this file follows exactly the same rules; the
 * only structural difference is the sidebar in place of the breadcrumb).
 *
 * @var array<int, array<string, mixed>> $categoryPath Breadcrumb/ancestor chain for the current
 *                                  category (used here just to know which
 *                                  sidebar tree nodes to mark "active"), empty
 *                                  on the home page or a search.
 * @var int|null $categoryId The category being viewed, or null.
 * The list itself, with sorting and filters, is product/list.php; its
 * variables come from Services\ProductListing.
 * @var string $pageTitle Title of the page, also read by the header
 * @var string $search What was searched for, "" for nothing
 */

use ShopRex\Support\StorefrontMenuRenderer;
?>
<div class="row g-4">
  <nav class="col-md-3 sidebar-categories" aria-labelledby="sidebar-title">
    <h2 class="h6 text-uppercase text-secondary mb-3" id="sidebar-title"><?= e(__('shop.all_products')) ?></h2>
    <ul class="sidebar-category-tree">
      <?php // "All products" link at the top of the tree - marked active only
            // when we're not inside any category (home page or a search). ?>
      <li><a href="<?= rtrim(SITE_URL, '/') ?>/" <?= !$categoryId ? 'class="active" aria-current="page"' : '' ?>><?= e(__('shop.all_products')) ?></a></li>
    </ul>
    <?php
    // The full category tree, rendered recursively by a static helper
    // (mirrors how the main nav menu delegates to StorefrontMenuRenderer).
    // $activeChainIds is every ancestor ID of the current category (plus
    // itself) so the renderer can expand/highlight the whole active branch,
    // not just the exact leaf being viewed.
    $activeChainIds = array_map(fn ($c) => (int)$c['id'], $categoryPath);
    StorefrontMenuRenderer::renderSidebarCategoryTree(getCategoryTree(), $categoryId, $activeChainIds);
    ?>
  </nav>

  <div class="col-md-9">
    <?php // getCategoryIntroText() looks up this category's per-language
          // intro blurb (falls back to the shop's default language, then
          // null) - only fetched when actually on a category page. ?>
    <?php if ($categoryId && ($categoryIntroText = getCategoryIntroText($categoryId, getCurrentLanguage()))): ?>
      <div class="category-intro-text mb-3"><?= nl2br(e($categoryIntroText)) ?></div>
    <?php endif; ?>

    <h1 class="h3 mb-3"><?= $search !== '' ? e(__('shop.search_results', ['query' => $search])) : e($pageTitle) ?></h1>
    <?php $columns = 'row-cols-1 row-cols-sm-2 row-cols-lg-3'; $ownField = false; require __DIR__ . '/../../product/list.php'; ?>
  </div>
</div>
