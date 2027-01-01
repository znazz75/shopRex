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
 * @var array    $categoryPath     Breadcrumb/ancestor chain for the current
 *                                  category (used here just to know which
 *                                  sidebar tree nodes to mark "active"), empty
 *                                  on the home page or a search.
 * @var int|null $categoryId       The category being viewed, or null.
 * @var array    $products         Current page of matching, translated products.
 * @var string   $search           Current ?q= search term, '' if none.
 * @var string   $sort             Current sort key.
 * @var string   $perPage          Current ?per_page= value.
 * @var int      $totalProducts    Total matching products (all pages).
 * @var int      $totalPages       Total pages at the current $perPage.
 * @var int      $page             Current page number.
 * @var array    $paginationParams Extra query params to preserve on page links.
 * @var string   $pageTitle        Heading/<title> text when not searching.
 */

use ShopRex\Support\StorefrontMenuRenderer;
?>
<div class="row g-4">
  <aside class="col-md-3 sidebar-categories">
    <h2 class="h6 text-uppercase text-secondary mb-3"><?= e(__('shop.all_products')) ?></h2>
    <ul class="sidebar-category-tree">
      <?php // "All products" link at the top of the tree - marked active only
            // when we're not inside any category (home page or a search). ?>
      <li><a href="<?= rtrim(SITE_URL, '/') ?>/" class="<?= !$categoryId ? 'active' : '' ?>"><?= e(__('shop.all_products')) ?></a></li>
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
  </aside>

  <div class="col-md-9">
    <?php // getCategoryIntroText() looks up this category's per-language
          // intro blurb (falls back to the shop's default language, then
          // null) - only fetched when actually on a category page. ?>
    <?php if ($categoryId && ($categoryIntroText = getCategoryIntroText($categoryId, getCurrentLanguage()))): ?>
      <div class="category-intro-text mb-3"><?= nl2br(e($categoryIntroText)) ?></div>
    <?php endif; ?>

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-3">
      <?php // Heading differs by mode: a search shows "Search results for
            // <query>", otherwise it's the controller-picked $pageTitle
            // (category name, or "All products" on the home page). ?>
      <h1 class="h3 mb-0"><?= $search !== '' ? e(__('shop.search_results', ['query' => $search])) : e($pageTitle) ?></h1>
      <?php // Filter/sort/per-page controls - plain GET form so the
            // resulting URL is bookmarkable; sort/per-page auto-submit via
            // onchange, the text filter needs the explicit Apply button. ?>
      <form class="d-flex gap-2 flex-wrap" method="get">
        <input type="text" class="form-control form-control-sm" name="q" aria-label="<?= e(__('shop.filter_placeholder')) ?>" placeholder="<?= e(__('shop.filter_placeholder')) ?>" value="<?= e($search) ?>" style="max-width:220px;">
        <select name="sort" aria-label="<?= e(__('shop.sort_label')) ?>" class="form-select form-select-sm" style="max-width:200px;" onchange="this.form.submit()">
          <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>><?= e(__('shop.sort_newest')) ?></option>
          <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>><?= e(__('shop.sort_price_asc')) ?></option>
          <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>><?= e(__('shop.sort_price_desc')) ?></option>
          <option value="name_asc" <?= $sort === 'name_asc' ? 'selected' : '' ?>><?= e(__('shop.sort_name_asc')) ?></option>
          <option value="name_desc" <?= $sort === 'name_desc' ? 'selected' : '' ?>><?= e(__('shop.sort_name_desc')) ?></option>
        </select>
        <select name="per_page" aria-label="<?= e(__('shop.per_page_label')) ?>" class="form-select form-select-sm" style="max-width:130px;" onchange="this.form.submit()">
          <?php // PER_PAGE_OPTIONS (Services\PerPageResolver::OPTIONS) is the
                // fixed allowed list of page sizes; 'all' disables pagination. ?>
          <?php foreach (PER_PAGE_OPTIONS as $opt): ?>
            <option value="<?= e($opt) ?>" <?= $perPage === $opt ? 'selected' : '' ?>><?= $opt === 'all' ? e(__('shop.show_all')) : e(__('shop.per_page', ['n' => $opt])) ?></option>
          <?php endforeach; ?>
        </select>
        <button class="btn btn-sm btn-primary" type="submit"><?= e(__('common.apply')) ?></button>
      </form>
    </div>

    <?php if (empty($products)): ?>
      <p class="text-secondary"><?= e(__('shop.no_products')) ?></p>
    <?php else: ?>
      <p class="text-secondary small">
        <?php // Singular/plural product-count text, then (only if >1 page) a
              // "page X of Y" note, then (only if VAT display is on in
              // Settings) a "prices incl. VAT" note - each optional, joined
              // with a middot. ?>
        <?= $totalProducts === 1 ? e(__('shop.product_count_one')) : e(__('shop.product_count', ['n' => $totalProducts])) ?>
        <?= $totalPages > 1 ? ' &middot; ' . e(__('shop.page_of', ['current' => $page, 'total' => $totalPages])) : '' ?>
        <?= vatIsEnabled() ? ' &middot; ' . e(__('shop.prices_incl_vat')) : '' ?>
      </p>
      <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 g-4">
        <?php foreach ($products as $product): ?>
        <?php require __DIR__ . '/../../product/card.php'; ?>
        <?php endforeach; ?>
      </div>

      <div class="mt-4">
        <?php // Prev/1/2/3/Next page links, preserving q/sort/per_page via
              // $paginationParams so paging doesn't lose the current filter. ?>
        <?php renderPagination($page, $totalPages, $paginationParams); ?>
      </div>
    <?php endif; ?>
  </div>
</div>
