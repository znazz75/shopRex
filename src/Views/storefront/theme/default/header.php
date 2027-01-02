<?php
/**
 * Default theme package's header slot (Core\ThemeManager::resolve()).
 * Opens the <html>/<head>/<body>, renders the top navbar (brand, main
 * menu, search box, language switcher, account dropdown, cart icon), the
 * test-mode banner, and any queued flash messages - then leaves <main>
 * open for the page body that follows (footer.php closes it).
 *
 * This file is deliberately a plain template -
 * it's required directly by every one of Core\Renderer::render()/slot()/
 * renderSlot() so that every storefront page (and the homepage's slot-only
 * render) shares byte-for-byte identical chrome. Every variable it uses
 * either comes from the global helpers in src/view-helpers.php (safe to
 * call from any view) or is computed fresh right below, in the block
 * before the closing `?>` - nothing here is passed in by a controller
 * except the optional $pageTitle.
 *
 * @var string|null $pageTitle Optional - set by the calling controller's
 *                              render() data array. When present it's
 *                              prefixed onto the <title> tag ahead of the
 *                              shop name; when absent the <title> is just
 *                              the shop name on its own.
 */

use ShopRex\Support\StorefrontMenuRenderer;

// Everything below is derived fresh on every request (no caching beyond
// what the underlying services already do) so the header always reflects
// the current session/settings, even though this file is shared byte-for-
// byte across every page.
$mainMenu = getMenuTree('main'); // Nested tree of active 'main'-location menu items - StorefrontMenuRenderer walks it recursively below.
$customer = currentCustomer(); // Logged-in customer's row (id/first_name/is_test_account/...), or null if a guest.
$theme = getActiveTheme(); // Color-accent theme (accent color + navbar background), independent of the layout-package theme this file itself belongs to - see claude_architecture.md's "Themes" section.
$shopName = getSetting('shop_name', SITE_NAME);
$searchQuery = is_string($_GET['q'] ?? null) ? $_GET['q'] : ''; // Re-read directly from the query string (not routed through Request) so the search box can redisplay whatever was just searched for, on the search-results page itself.
$currentLang = getCurrentLanguage();
$shopOpen = maintenanceMode() === 'off'; // During maintenance, links to closed pages (catalog, search, cart, registration) are left out.
$availableLangs = getEnabledLanguages(); // Only admin-enabled languages - the language switcher must never offer a disabled one (see claude_architecture.md's i18n section).
?>
<!doctype html>
<html lang="<?= e($currentLang) ?>" data-bs-theme="<?= e($theme['bs_theme']) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= isset($pageTitle) ? e($pageTitle) . ' - ' : '' ?><?= e($shopName) ?></title>
  <?= \ShopRex\Support\PageMeta::tags(get_defined_vars(), $shopName) ?>
  <?php if ($favicon = faviconUrl()): ?><link rel="icon" href="<?= e($favicon) ?>"><?php endif; ?>
  <link rel="stylesheet" href="<?= rtrim(SITE_URL, '/') ?>/assets/vendor/bootstrap/bootstrap.min.css">
  <link rel="stylesheet" href="<?= rtrim(SITE_URL, '/') ?>/assets/vendor/bootstrap-icons/bootstrap-icons.min.css">
  <link rel="stylesheet" href="<?= rtrim(SITE_URL, '/') ?>/assets/css/style.css">
  <style>:root{--shop-accent: <?= e($theme['accent']) ?>;}</style>
  <?= themeStylesheetTag() ?>
</head>
<body data-texts="<?= e(json_encode(['error' => __('a11y.error'), 'remove' => __('a11y.remove_file')])) ?>" style="--required-note: '<?= e(__('a11y.required')) ?>';">
<a class="skip-link" href="#main"><?= e(__('a11y.skip')) ?></a>
<script src="<?= rtrim(SITE_URL, '/') ?>/assets/js/accessibility.js"></script>
<header>
  <nav aria-label="<?= e(__('a11y.main_menu')) ?>" class="navbar shop-navbar navbar-expand-lg navbar-dark sticky-top shadow-sm" style="background-color:<?= e($theme['navbar_bg']) ?>;">
    <div class="container">
      <a class="navbar-brand fw-bold" href="<?= rtrim(SITE_URL, '/') ?>/"><?= e($shopName) ?></a>
      <?php // Outside the collapsing menu, so that a phone shows it without opening the menu. ?>
      <?php if ($shopOpen): $cartItemCount = getCartItemCount(); ?>
      <a class="shop-cart text-white order-lg-last ms-auto ms-lg-3 me-3 me-lg-0" href="<?= rtrim(SITE_URL, '/') ?>/cart" aria-label="<?= e(__('nav.cart')) ?><?= $cartItemCount > 0 ? ' (' . $cartItemCount . ')' : '' ?>">
        <i class="bi bi-cart3 fs-5" aria-hidden="true"></i>
        <?php if ($cartItemCount > 0): ?><span class="badge rounded-pill bg-danger"><?= $cartItemCount ?></span><?php endif; ?>
      </a>
      <?php endif; ?>
      <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavCollapse" aria-controls="mainNavCollapse" aria-expanded="false" aria-label="<?= e(__('nav.menu')) ?>">
        <span class="navbar-toggler-icon"></span>
      </button>
      <div class="collapse navbar-collapse" id="mainNavCollapse">
        <ul class="navbar-nav me-auto mb-2 mb-lg-0">
          <?php // Delegates the whole (potentially nested, e.g. category
                // submenus) main menu markup to a static renderer rather than
                // looping here - see Support\StorefrontMenuRenderer. It uses
                // resolveMenuUrl() internally to turn each item's link_type/
                // link_value into an actual href. ?>
          <?php if ($shopOpen) { StorefrontMenuRenderer::renderMain($mainMenu); } ?>
        </ul>
        <?php if ($shopOpen): ?>
        <form class="shop-search d-flex me-lg-2 mb-2 mb-lg-0" role="search" method="get" action="<?= rtrim(SITE_URL, '/') ?>/search">
          <input class="form-control form-control-sm" type="search" name="q" aria-label="<?= e(__('nav.search_placeholder')) ?>" placeholder="<?= e(__('nav.search_placeholder')) ?>" value="<?= e($searchQuery) ?>">
          <button class="btn btn-sm btn-outline-light ms-2" type="submit" aria-label="<?= e(__('common.search')) ?>"><i class="bi bi-search" aria-hidden="true"></i></button>
        </form>
        <?php endif; ?>
        <ul class="navbar-nav align-items-lg-center gap-lg-2 ms-lg-auto">
          <?php // Only show the language dropdown at all when there's more
                // than one enabled language to switch to - a single-language
                // shop doesn't need it cluttering the navbar. ?>
          <?php if (count($availableLangs) > 1): ?>
          <li class="nav-item dropdown">
            <button class="nav-link dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
              <i class="bi bi-globe2" aria-hidden="true"></i> <span class="visually-hidden"><?= e(withColon(__('nav.language'))) ?></span> <?= e(strtoupper($currentLang)) ?>
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
              <?php // languageSwitchUrl() builds a link that re-requests the
                    // current page in a different language (see I18n::switchUrl())
                    // - "active" just highlights whichever one we're on now. ?>
              <?php foreach ($availableLangs as $code => $label): ?>
                <li><a class="dropdown-item<?= $code === $currentLang ? ' active" aria-current="true' : '' ?>" lang="<?= e($code) ?>" hreflang="<?= e($code) ?>" href="<?= e(languageSwitchUrl($code)) ?>"><?= e($label) ?></a></li>
              <?php endforeach; ?>
            </ul>
          </li>
          <?php endif; ?>
          <?php // Country and currency, if the shop has more than one of either (Services\Market) ?>
          <?php $market = \ShopRex\Core\Registry::container()->make(\ShopRex\Services\Market::class); ?>
          <?php if ($shopOpen && (count($market->countries()) > 1 || count($market->currencies()) > 1)): ?>
          <li class="nav-item dropdown">
            <button class="nav-link dropdown-toggle" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
              <i class="bi bi-truck" aria-hidden="true"></i> <span class="visually-hidden"><?= e(withColon(__('nav.region'))) ?></span> <?= e($market->country() . ' / ' . $market->currency()) ?>
            </button>
            <div class="dropdown-menu dropdown-menu-end p-3" style="min-width:16rem;">
              <form method="post" action="<?= rtrim(SITE_URL, '/') ?>/region">
                <?= csrfField() ?>
                <input type="hidden" name="back" value="<?= e((string)($_SERVER['REQUEST_URI'] ?? '')) ?>">
                <?php if (count($market->countries()) > 1): ?>
                <label class="form-label small" for="region_country"><?= e(__('nav.deliver_to')) ?></label>
                <select class="form-select form-select-sm mb-2" id="region_country" name="country">
                  <?php foreach (array_intersect_key(\ShopRex\Services\Countries::all(), $market->countries()) as $code => $name): ?><option value="<?= e($code) ?>" <?= $code === $market->country() ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?>
                </select>
                <?php endif; ?>
                <?php if (count($market->currencies()) > 1): ?>
                <label class="form-label small" for="region_currency"><?= e(__('nav.currency')) ?></label>
                <select class="form-select form-select-sm mb-2" id="region_currency" name="currency">
                  <?php foreach (array_keys($market->currencies()) as $code): ?><option value="<?= e($code) ?>" <?= $code === $market->currency() ? 'selected' : '' ?>><?= e($code . ($market->symbol($code) !== $code ? ' (' . $market->symbol($code) . ')' : '')) ?></option><?php endforeach; ?>
                </select>
                <?php endif; ?>
                <button class="btn btn-sm btn-primary w-100" type="submit"><?= e(__('nav.region_apply')) ?></button>
              </form>
            </div>
          </li>
          <?php endif; ?>
          <li class="nav-item dropdown">
            <button class="nav-link dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
              <?php // Logged-in visitors see their own first name instead of
                    // the generic "Account" label as a quick logged-in cue. ?>
              <i class="bi bi-person-circle" aria-hidden="true"></i> <?= $customer ? e($customer['first_name']) : e(__('nav.account')) ?>
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
              <?php // Swap the whole dropdown's contents based on login state
                    // - logged-in gets account/logout links, guests get
                    // login/register links. ?>
              <?php if ($customer): ?>
                <li><a class="dropdown-item" href="<?= rtrim(SITE_URL, '/') ?>/account"><?= e(__('nav.my_account')) ?></a></li>
                <?php if ($shopOpen): ?><li><a class="dropdown-item" href="<?= rtrim(SITE_URL, '/') ?>/account/wishlist"><?= e(__('wishlist.title')) ?></a></li><?php endif; ?>
                <li><a class="dropdown-item" href="<?= rtrim(SITE_URL, '/') ?>/logout"><?= e(__('nav.logout')) ?></a></li>
              <?php else: ?>
                <li><a class="dropdown-item" href="<?= rtrim(SITE_URL, '/') ?>/login"><?= e(__('nav.login')) ?></a></li>
                <?php if ($shopOpen): ?><li><a class="dropdown-item" href="<?= rtrim(SITE_URL, '/') ?>/register"><?= e(__('nav.create_account')) ?></a></li><?php endif; ?>
              <?php endif; ?>
            </ul>
          </li>
        </ul>
      </div>
    </div>
  </nav>
  <?php // Site-wide reminder banner: shown on every page while a
        // "is_test_account" customer (see claude_architecture.md's "Test accounts"
        // section) is logged in, so they can't forget they're in a mode
        // where orders don't decrement real stock or count in reports. ?>
  <?php if ($customer && !empty($customer['is_test_account'])): ?>
    <div class="bg-warning text-dark text-center small py-1">
      <i class="bi bi-flask me-1" aria-hidden="true"></i><strong><?= e(__('nav.test_mode_title')) ?></strong> &mdash; <?= e(__('nav.test_mode_text')) ?>
    </div>
  <?php endif; ?>
</header>
<main class="container py-4" id="main" tabindex="-1">
  <?php // One-shot flash messages queued by the previous request (e.g. "item
        // added to cart", "order placed", a validation error after a
        // redirect) - getFlashes() both reads AND clears them (FlashBag::pull()),
        // so they show exactly once and won't reappear on a page refresh.
        // Bootstrap's alert color class is picked from the flash's 'type'. ?>
  <?php $flashes = getFlashes(); ?>
  <?php if ($flashes): ?><div class="flashes" tabindex="-1" autofocus><?php endif; ?>
  <?php foreach ($flashes as $flash): ?>
    <div class="alert alert-<?= e($flash['type'] === 'error' ? 'danger' : ($flash['type'] === 'success' ? 'success' : 'info')) ?> alert-dismissible fade show" role="alert">
      <?= e($flash['message']) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="<?= e(__('common.close')) ?>"></button>
    </div>
  <?php endforeach; ?>
  <?php if ($flashes): ?></div><?php endif; ?>
