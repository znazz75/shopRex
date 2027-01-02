<?php
/**
 * Admin's one fixed layout - the opening half of every admin page's HTML
 * (sidebar nav + <html>/<head>/<body> wrapper). Its matching closing half
 * is layout/footer.php. Unlike the storefront, admin has no theme
 * "package" concept (Core\ThemeManager has no package/override mechanism
 * on the admin side - see src/container.php's docblock for the
 * 'ThemeManager.storefront' binding used only by the Settings theme
 * picker, which is a *storefront* concern shown on an admin screen) -
 * every admin page uses this exact same layout file, always.
 *
 * How it gets included: Core\Renderer::render() requires this file (and
 * footer.php) directly around whatever view file a controller renders, so
 * every variable a controller's view extract()-ed into scope is *also*
 * visible in here (that's how $pageTitle below "just works" without being
 * passed explicitly).
 *
 * @var string|null $pageTitle Optional, set by the calling view before this
 *                              file is included; shown in the <title> tag.
 *                              When absent, the title falls back to just
 *                              "Admin - <site name>".
 */
// Who's logged in right now (or null - but this file is only ever reached
// past the login-required capability gate, so in practice it's always set).
$admin = currentAdmin();
// The menu: group => [address => [name, capability, setting that switches it on]]. What the role may not
// open (Core\Auth\AdminAuth::CAPABILITIES) is left out, and so is a group
// without any entry left.
$navGroups = [
    '' => [
        '/admin' => ['admin.dashboard', 'dashboard'],
    ],
    'sales' => [
        '/admin/orders' => ['admin.orders', 'orders_view'],
        '/admin/quotes' => ['admin.quotes', 'quotes', 'b2b_quotes_enabled'],
        '/admin/customers' => ['admin.customers', 'customers'],
        '/admin/customer-groups' => ['admin.customer_groups', 'customer_groups', 'b2b_groups_enabled'],
        '/admin/contact-messages' => ['admin.contact_messages', 'contact_messages'],
        '/admin/withdrawals' => ['admin.withdrawals', 'withdrawals'],
        '/admin/rma-tickets' => ['admin.rma_tickets', 'rma_tickets'],
        '/admin/finance' => ['admin.finance', 'finance'],
    ],
    'range' => [
        '/admin/products' => ['admin.products', 'products'],
        '/admin/categories' => ['admin.categories', 'categories'],
        '/admin/inventory' => ['admin.inventory', 'inventory'],
        '/admin/license-keys' => ['admin.license_keys', 'license_keys', 'license_keys_enabled'],
        '/admin/coupons' => ['admin.coupons', 'coupons'],
        '/admin/reviews' => ['admin.reviews', 'reviews'],
    ],
    'content' => [
        '/admin/pages' => ['admin.pages', 'pages'],
        '/admin/menus' => ['admin.menus', 'menus'],
        '/admin/newsletter' => ['admin.newsletter', 'newsletter', 'newsletter_enabled'],
        '/admin/legal-documents' => ['admin.legal_documents', 'legal_documents'],
        '/admin/email-templates' => ['admin.email_templates', 'settings'],
    ],
    'shop' => [
        '/admin/settings' => ['admin.settings', 'settings'],
        '/admin/shipping' => ['admin.shipping', 'shipping'],
        '/admin/markets' => ['admin.markets', 'markets'],
        '/admin/tax-rates' => ['admin.tax_rates', 'settings'],
        '/admin/numbering' => ['admin.numbering', 'settings'],
        '/admin/maintenance' => ['admin.maintenance', 'maintenance'],
    ],
    'system' => [
        '/admin/shops' => ['admin.shops', 'shops'],
        '/admin/admins' => ['admin.admin_accounts', 'admins'],
        '/admin/audit-log' => ['admin.audit_log', 'audit_log'],
        '/admin/error-log' => ['admin.error_log', 'error_log'],
        '/admin/update' => ['admin.update', 'update'],
    ],
];
$navGroups = array_filter(array_map(fn ($group) => array_filter($group, fn ($item) => adminCan($admin, $item[1]) && (!isset($item[2]) || getSetting($item[2], '0') === '1')), $navGroups));
$navItems = array_merge(...array_values($navGroups));
// Highlights the *closest-matching* nav entry rather than an exact string
// match, since most sections have detail/edit routes one or more segments
// deeper than their list page (e.g. /admin/orders/5) - a plain === would
// never highlight anything once the visitor drills into a record.
//
// currentPath() (defined in src/view-helpers.php) returns the current
// request's URL path with the site's base path stripped off, e.g. on
// "https://example.com/shop/admin/orders/5" it returns "/admin/orders/5"
// even though the site lives in a "/shop" subdirectory - it duplicates
// (rather than reuses) the same stripping logic as Core\Request::path()
// because a plain view template has no Request object in scope, only
// $_SERVER directly.
$requestPath = preg_replace('#^/admin/images/#', '/admin/products/', currentPath()); // pictures belong to the products
$currentNavPath = null;
// Walk every nav link and keep the LONGEST one that is either an exact
// match or a path-prefix of the current URL. Checking every candidate
// (instead of stopping at the first match) matters because, e.g.,
// "/admin/orders" is a prefix of "/admin/orders/5" AND "/admin" is a
// prefix of both - without picking the longest match, the broader
// "/admin" dashboard link could end up highlighted instead of "Orders".
foreach (array_keys($navItems) as $navPath) {
    if ($requestPath === $navPath || str_starts_with($requestPath, $navPath . '/')) {
        if ($currentNavPath === null || strlen($navPath) > strlen($currentNavPath)) {
            $currentNavPath = $navPath;
        }
    }
}
// Current UI language (for the <html lang="..."> attribute) and the list
// of languages an admin has turned on in Settings -> Languages (used just
// below to build the language-switcher links; see claude_architecture.md's i18n
// section for why this is enabledLanguages() and not availableLanguages()
// - only languages the shop owner actually enabled should be switchable).
$currentLang = getCurrentLanguage();
// Whoever runs several shops has to see which one this is.
$shopName = (string)getSetting('shop_name', SITE_NAME) ?: SITE_NAME;
$availableLangs = getEnabledLanguages();
?>
<!doctype html>
<html lang="<?= e($currentLang) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= isset($pageTitle) ? e($pageTitle) . ' - ' : '' ?><?= e(__('admin.area')) ?> - <?= e($shopName) ?></title>
  <?php if ($favicon = faviconUrl()): ?><link rel="icon" href="<?= e($favicon) ?>"><?php endif; ?>
  <link rel="stylesheet" href="<?= assetUrl() ?>/assets/css/admin.css">
</head>
<body data-texts="<?= e(json_encode(['error' => __('a11y.error'), 'up' => __('a11y.move_up'), 'down' => __('a11y.move_down'), 'moved' => __('a11y.moved'), 'remove' => __('a11y.remove_file')])) ?>" style="--required-note: '<?= e(__('a11y.required')) ?>';">
<a class="skip-link" href="#main"><?= e(__('a11y.skip')) ?></a>
<script src="<?= assetUrl() ?>/assets/js/accessibility.js"></script>
<div class="admin-layout">
  <header class="admin-sidebar">
    <div class="admin-logo"><?= e($shopName) ?> <span><?= e(__('admin.area')) ?></span></div>
    <?php /* Phones only: the menu opens below this button, which also names the current section. */ ?>
    <button class="admin-menu-button" type="button" aria-expanded="false" aria-controls="adminMenu">
      <span aria-hidden="true">&#9776;</span> <?= isset($navItems[$currentNavPath]) ? e(withColon(__('nav.menu')) . ' ' . __($navItems[$currentNavPath][0])) : e(__('nav.menu')) ?>
    </button>
    <div class="admin-menu" id="adminMenu">
    <nav aria-label="<?= e(__('a11y.main_menu')) ?>">
      <?php foreach ($navGroups as $group => $items): ?>
        <?php if ($group !== ''): ?><p class="admin-nav-group" id="nav-<?= $group ?>"><?= e(__("admin.nav.$group")) ?></p><?php endif; ?>
        <ul<?= $group !== '' ? ' aria-labelledby="nav-' . $group . '"' : '' ?>>
        <?php foreach ($items as $path => [$label]): ?>
          <li><a href="<?= adminUrl() ?><?= e($path) ?>"<?= $currentNavPath === $path ? ' class="active" aria-current="page"' : '' ?>><?= e(__($label)) ?></a></li>
        <?php endforeach; ?>
        </ul>
      <?php endforeach; ?>
    </nav>
    <?php /* Only bother showing a language switcher when there's more than one enabled language to switch to. */ ?>
    <?php if (count($availableLangs) > 1): ?>
      <div class="admin-user" style="border-top:none;padding-top:0;">
        <div style="margin-bottom:4px;"><?= e(__('nav.language')) ?></div>
        <?php /* languageSwitchUrl() rebuilds the CURRENT admin URL with just the language query/segment swapped, so switching language doesn't navigate away from the page you're on. The $i counter just inserts a " · " separator between links (none before the first one). */ ?>
        <?php $i = 0; foreach ($availableLangs as $code => $label): ?>
          <?= $i++ > 0 ? ' &middot; ' : '' ?><a href="<?= e(languageSwitchUrl($code)) ?>" lang="<?= e($code) ?>" hreflang="<?= e($code) ?>"<?= $code === $currentLang ? ' aria-current="true" style="font-weight:bold;color:#fff;"' : '' ?>><?= e($label) ?></a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <div class="admin-user">
      <?php /* adminRoleLabel() turns the raw role value ('super_admin', 'manager', 'support') into its human-readable display label. */ ?>
      <div><?= e($admin['username'] ?? '') ?> <span>(<?= e(adminRoleLabel($admin['role'] ?? '')) ?>)</span></div>
      <a href="<?= adminUrl() ?>/admin/account"><?= e(__('admin.account')) ?></a> &middot;
      <a href="<?= adminUrl() ?>/admin/logout"><?= e(__('nav.logout')) ?></a>
      &middot; <a href="<?= siteUrl() ?>/" target="_blank"><?= e(__('admin.view_shop')) ?><?= newWindowHint() ?></a>
    </div>
    <div class="admin-user" style="font-size:0.6875rem;">shopRex v<?= e(SHOPREX_VERSION) ?></div>
    </div>
  </header>
  <main class="admin-main" id="main" tabindex="-1">
    <?php /* Which shop: every page shows what belongs to the chosen one. Sent by the button, never by choosing. */ ?>
    <?php $myShops = \ShopRex\Core\Auth\AdminShops::allowed(); ?>
    <?php if (\ShopRex\Core\Shop::several()): ?>
      <?php $isSingle = \ShopRex\Core\Auth\AdminShops::isSingle($requestPath); $chosenShop = $isSingle ? \ShopRex\Core\Shop::id() : \ShopRex\Core\Auth\AdminShops::chosen(); ?>
      <form class="shop-choice" method="get" action="<?= adminUrl() . e($requestPath === '/admin/orders/create' ? $requestPath : ($currentNavPath ?? '/admin')) ?>">
        <?php if (count($myShops) > 1): ?>
          <label for="shopChoice"><?= e(__('admin.shops.shop')) ?></label>
          <select id="shopChoice" name="shop">
            <?php if (!$isSingle): ?><option value="all"><?= e(__('admin.shops.all')) ?></option><?php endif; ?>
            <?php foreach ($myShops as $id): ?><option value="<?= $id ?>"<?= $chosenShop === $id ? ' selected' : '' ?>><?= e(\ShopRex\Core\Shop::name($id)) ?></option><?php endforeach; ?>
          </select>
          <button class="btn btn-sm btn-secondary" type="submit"><?= e(__('admin.shops.choose')) ?></button>
        <?php else: ?>
          <strong><?= e(withColon(__('admin.shops.shop')) . ' ' . implode('', array_map(\ShopRex\Core\Shop::name(...), $myShops))) ?></strong>
        <?php endif; ?>
        <?php if ($isSingle): ?><span><?= e(__('admin.shops.only_this', ['name' => \ShopRex\Core\Shop::name(\ShopRex\Core\Shop::id())])) ?></span><?php endif; ?>
      </form>
    <?php endif; ?>
    <?php /* On every page, so that nobody forgets to open the shop again. */ ?>
    <?php if (($maintenanceMode = maintenanceMode()) !== 'off'): ?>
      <div class="flash flash-error">
        <?= e(__("admin.maintenance.active_$maintenanceMode")) ?>
        <?php if (adminCan($admin, 'maintenance')): ?><a href="<?= adminUrl() ?>/admin/maintenance"><?= e(__('admin.maintenance.change')) ?></a><?php endif; ?>
      </div>
    <?php endif; ?>
    <?php /* getFlashes() both READS and CLEARS (pull()s) the one-shot flash messages queued by Core\FlashBag - e.g. "Product saved." after a redirect. Calling it here means each flash is shown exactly once, then gone even if the page is refreshed. */ ?>
    <?php $flashes = getFlashes(); ?>
    <?php if ($flashes): ?><div class="flashes" role="status" tabindex="-1" autofocus><?php endif; ?>
    <?php foreach ($flashes as $flash): ?>
      <div class="flash flash-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
    <?php endforeach; ?>
    <?php if ($flashes): ?></div><?php endif; ?>
