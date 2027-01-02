<?php

/**
 * Global helper functions for the views, which are plain PHP files without
 * access to the container. Each one delegates to a Services/Models class;
 * put logic there, not here. See claude_architecture.md, "View helpers".
 */

use ShopRex\Core\Csrf;
use ShopRex\Core\FlashBag;
use ShopRex\Core\FormOnce;
use ShopRex\Core\Registry;
use ShopRex\Core\Renderer;
use ShopRex\Models\Cart;
use ShopRex\Services\CategoryTreeService;
use ShopRex\Services\DiscountCalculator;
use ShopRex\Services\FormState;
use ShopRex\Services\I18n;
use ShopRex\Services\Market;
use ShopRex\Services\MenuTreeService;
use ShopRex\Services\SettingsRepository;
use ShopRex\Services\TaxCalculator;

require_once __DIR__ . '/error-list.php';

/**
 * HTML-escapes a value for safe output in a template (prevents XSS from user-supplied strings like
 * a product name or search term) - short name ('e' for "escape") because it's used constantly
 * throughout every view.
 *
 * @param string|null $value Text that may contain anything
 * @return string
 */
function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * A price as the current language writes it, e.g. "1.234,56 €" in German - see Services\I18n::formatPrice().
 *
 * @param float       $amount   The amount
 * @param string|null $currency What the amount is in, e.g. "CHF"; empty for the shop's own currency, null for the one the
 *     visitor has chosen (in the back office that is the shop's own)
 * @return string
 */
function formatPrice(float $amount, ?string $currency = null): string
{
    $market = Registry::container()->make(Market::class);
    return I18n::formatPrice($amount, $market->symbol($currency ?? $market->currency()));
}

/**
 * An amount in the currency the visitor has chosen.
 *
 * @param float $amount In the shop's own currency
 * @return float
 */
function convertPrice(float $amount): float
{
    return Registry::container()->make(Market::class)->convert($amount);
}

/**
 * The price of a product as this visitor sees it: in their currency, and with the tax of their
 * country, or without tax for companies that want it so.
 *
 * @param array<string, mixed> $product   Row from the products table
 * @param float                $homeGross Price from getGrossPrice(), plus extra charges of options
 * @return string
 */
function productPrice(array $product, float $homeGross): string
{
    return formatPrice(Registry::container()->make(TaxCalculator::class)->shownPrice($product, $homeGross));
}

/**
 * What to say about tax next to a price, e.g. "incl. VAT, plus shipping".
 *
 * @param bool $isDigital Whether it is a download, for which no shipping is added
 * @return string Empty if the shop charges no tax at all
 */
function taxNote(bool $isDigital = false): string
{
    if (!vatIsEnabled()) {
        return '';
    }
    $market = Registry::container()->make(Market::class);
    $key = $market->isTaxFree() ? 'tax_free' : ($market->showsNet() ? 'plus_vat' : 'incl_vat');
    return __($isDigital ? "product.price_$key" : "shop.prices_$key");
}

/**
 * The tax of an order as lines: contained in the total and below it, or for buyers who see prices
 * without tax above the total and added to the net sum.
 *
 * @param array<string, mixed> $sums     From ShownSums
 * @param string|null          $currency What the amounts are in, see formatPrice()
 * @return array<string, string> Label => formatted amount
 */
function taxLines(array $sums, ?string $currency = null): array
{
    $lines = $sums['net'] ? [__('cart.net_total') => formatPrice($sums['net_total'], $currency)] : [];
    foreach ($sums['taxes'] as $rate => $tax) {
        $lines[__($sums['net'] ? 'cart.vat_added' : 'cart.vat_amount', ['rate' => formatTaxRateNumber((float)$rate)])] = formatPrice($tax, $currency);
    }
    return $lines;
}

/**
 * Why there is no tax on an order that goes abroad.
 *
 * @param string $treatment From Market::taxTreatment(), or the column tax_treatment of an order
 * @return string Empty if there is tax
 */
function taxFreeNote(string $treatment): string
{
    return in_array($treatment, ['eu_company', 'export'], true) ? __("tax_treatment.$treatment") : '';
}

/**
 * The state of a quote in words.
 *
 * @param array<string, mixed> $quote Row from the quotes table plus is_expired
 * @return string
 */
function quoteStatus(array $quote): string
{
    return __('quote.status_' . ($quote['status'] === 'offered' && $quote['is_expired'] ? 'expired' : $quote['status']));
}

/**
 * Five stars, filled up to $rating in halves.
 *
 * @param float $rating Number of stars
 * @return string
 */
function ratingStars(float $rating): string
{
    $html = '';
    for ($i = 1; $i <= 5; $i++) {
        $html .= '<i class="bi bi-star' . ($rating >= $i - 0.25 ? '-fill' : ($rating >= $i - 0.75 ? '-half' : '')) . '" aria-hidden="true"></i>';
    }
    return '<span class="text-warning text-nowrap" role="img" aria-label="' . e(__('review.stars', ['n' => str_replace('.', getCurrentLanguage() === 'en' ? '.' : ',', (string)round($rating, 1))])) . '">' . $html . '</span>';
}

/**
 * Looks up a translated string by its 'namespace.key' for the current language, with token
 * substitution (see Services\I18n::t()) - the main entry point templates use for every piece of
 * user-facing text.
 *
 * @param string               $key  Key of the text, e.g. "cart.title"
 * @param array<string, mixed> $vars Values for the placeholders in the text, by name
 * @return string
 */
function __(string $key, array $vars = []): string
{
    return I18n::t($key, $vars);
}

/**
 * Readable, translated name of an internal code such as an order status or payment method
 * ('bank_transfer' -> "Bank transfer") - see Services\I18n::label().
 *
 * @param string|null $code The internal code, e.g. "shipped"
 * @return string
 */
function codeLabel(?string $code): string
{
    return I18n::label((string)$code);
}

/**
 * Returns the current request's active language code (e.g. 'en' or 'de').
 *
 * @return string
 */
function getCurrentLanguage(): string
{
    return I18n::current();
}

/**
 * Builds the URL that switches the site to language $code while staying on the current page - used
 * by the language-picker links in the header.
 *
 * @param string $code Code of the language to switch to
 * @return string
 */
function languageSwitchUrl(string $code): string
{
    return I18n::switchUrl($code);
}

/**
 * Echoes/returns the hidden CSRF input field for the current session - see Core\Csrf::field().
 * Every form in the app that submits via POST should include this.
 *
 * @return string
 */
function csrfField(): string
{
    $field = Registry::container()->make(Csrf::class)->field();
    // A form of the back office belongs to the shop it was opened for, even if another one is chosen
    // in a second tab before it is sent. See AdminShops::start().
    return $field . (currentAdmin() && str_starts_with(currentPath() . '/', '/admin/') ? '<input type="hidden" name="admin_shop" value="' . \ShopRex\Core\Shop::id() . '">' : '');
}

/**
 * Check boxes for the shops that offer a product or a category. Shops the account doesn't work for
 * are left out and stay as they are. With a single shop there is nothing to choose.
 *
 * @param int[] $chosen Ids of the shops that offer it
 * @return string HTML
 */
function shopChoice(array $chosen): string
{
    $shops = \ShopRex\Core\Auth\AdminShops::allowed();
    if (!\ShopRex\Core\Shop::several()) {
        return '';
    }
    $html = '<fieldset class="form-group"><legend>' . e(__('admin.shops.offered_in')) . '</legend><input type="hidden" name="shops_sent" value="1">';
    foreach ($shops as $id) {
        $html .= '<label style="display:inline-block;margin-right:16px;font-weight:normal;"><input type="checkbox" name="shops[]" value="' . $id . '" style="width:auto;"' . (in_array($id, $chosen, true) ? ' checked' : '') . '> ' . e(\ShopRex\Core\Shop::name($id)) . '</label>';
    }
    return $html . '<small style="display:block;color:var(--color-muted);">' . e(__('admin.shops.offered_hint')) . '</small></fieldset>';
}

/**
 * Names of the shops a row of a list belongs to, as small labels. Nothing with a single shop.
 *
 * @param int|string|null $ids One id, or several separated by commas
 * @return string HTML
 */
function shopTags(int|string|null $ids): string
{
    if (!\ShopRex\Core\Shop::several()) {
        return '';
    }
    $names = array_filter(array_map(fn ($id) => \ShopRex\Core\Shop::name((int)$id), explode(',', (string)$ids)));
    return implode(' ', array_map(fn ($name) => '<span class="badge badge-shop">' . e($name) . '</span>', $names)) ?: '<span class="badge badge-pending">' . e(__('admin.shops.nowhere')) . '</span>';
}

/**
 * Hidden field that makes a double click on "submit" count once - see Core\FormOnce. Part of
 * csrfField() in the back office.
 *
 * @return string
 */
function onceField(): string
{
    return Registry::container()->make(FormOnce::class)->field();
}

/**
 * Hidden fingerprint of the record a form shows - see Services\FormState. Nothing for a new record.
 *
 * @param string          $what   Kind of record, see Services\FormState
 * @param int|string|null ...$key Id of the record, null for a new one
 * @return string
 */
function seenField(string $what, int|string|null ...$key): string
{
    return $key[0] ? '<input type="hidden" name="seen" value="' . Registry::container()->make(FormState::class)->of($what, ...array_map(fn ($part) => is_numeric($part) ? (int)$part : $part, $key)) . '">' : '';
}

/**
 * The same for a form whose fields are independent of each other: one fingerprint per field.
 *
 * @param array<string, mixed> $values The saved values, by field
 * @param string               $name   Name of the hidden form field
 * @return string
 */
function seenFields(array $values, string $name = 'seen'): string
{
    $html = '';
    foreach (FormState::fields($values) as $field => $hash) {
        $html .= '<input type="hidden" name="' . e($name . '[' . $field . ']') . '" value="' . $hash . '">';
    }
    return $html;
}

/**
 * Returns the raw CSRF token string (not wrapped in an <input> tag) - used where the token is
 * needed outside a plain HTML form, e.g. an AJAX request header.
 *
 * @return string
 */
function csrfToken(): string
{
    return Registry::container()->make(Csrf::class)->token();
}

/**
 * Echoes/returns the active theme package's <link rel="stylesheet"> tag, if it has its own
 * style.css - see Core\ThemeManager::stylesheetTag().
 *
 * @return string
 */
function themeStylesheetTag(): string
{
    return Registry::container()->make(Renderer::class)->theme()->stylesheetTag();
}

/**
 * Reads one admin-configurable setting by key (e.g. 'site_name'), or $default if it was never set
 * - see Services\SettingsRepository::get().
 *
 * @param string      $key     Name of the setting
 * @param string|null $default Used if there is no such value
 * @return string|null
 */
function getSetting(string $key, ?string $default = null): ?string
{
    return Registry::container()->make(SettingsRepository::class)->get($key, $default);
}

/**
 * 'off', 'accounts' (customers can only sign in) or 'full' - see Services\Maintenance.
 *
 * @return string
 */
function maintenanceMode(): string
{
    return Registry::container()->make(\ShopRex\Services\Maintenance::class)->mode();
}

/**
 * Returns the languages an admin has actually enabled (not every language file that merely exists
 * on disk) - see claude_architecture.md's i18n section for why this distinction matters for
 * anything user-facing.
 *
 * @return array<string, string>
 */
function getEnabledLanguages(): array
{
    return I18n::enabledLanguages();
}

/**
 * Retrieves and clears the queued one-shot flash messages for this request - see
 * Core\FlashBag::pull(). Templates call this once, near the top of the page, to display any
 * pending success/error banners.
 *
 * @return array<int, array{type: string, message: string}>
 */
function getFlashes(): array
{
    return Registry::container()->make(FlashBag::class)->pull();
}

/**
 * The site favicon's full URL (Admin -> Settings -> Branding), or null if none has been uploaded
 * yet - used by both the storefront and admin <head> templates so a single setting keeps them in
 * sync.
 *
 * @return string|null
 */
function faviconUrl(): ?string
{
    $filename = Registry::container()->make(SettingsRepository::class)->get('favicon_path');
    return $filename ? assetUrl() . '/uploads/branding/' . $filename : null;
}

/**
 * Returns the nested menu-item tree (parents with a 'children' array) for one menu $location (e.g.
 * 'header'/'footer'), as configured under Admin -> Menus - labels are overlaid with the visitor's
 * current language, falling back to the default-language label where untranslated.
 *
 * @param string $location Which menu: "main" or "footer"
 * @return array<int, array<string, mixed>>
 */
function getMenuTree(string $location): array
{
    return Registry::container()->make(MenuTreeService::class)->translatedTree($location);
}

/**
 * Turns a menu item row into the actual URL it should link to, based on its configured link type
 * (product/category/page/custom URL/...).
 *
 * @param array<string, mixed> $item Row from the menu_items table
 * @return string
 */
function resolveMenuUrl(array $item): string
{
    return Registry::container()->make(MenuTreeService::class)->resolveUrl($item);
}

/**
 * Returns the currently logged-in customer's DB row, or null if nobody is logged in - see
 * Core\Auth\CustomerAuth::current().
 *
 * @return array<string, mixed>|null
 */
function currentCustomer(): ?array
{
    return \ShopRex\Core\Auth\CustomerAuth::current();
}

/**
 * The chosen colour scheme (Support\ColorThemes) - not to be confused with
 * ThemeManager's *layout packages*.
 *
 * @return array{label: array<string, string>, bs_theme: string, accent: string, navbar_bg: string}
 */
function getActiveTheme(): array
{
    return \ShopRex\Support\ColorThemes::get((string)getSetting('site_theme', 'default'));
}

/**
 * Total line-item quantity currently in the visitor's session cart - the small red badge number on
 * the storefront nav's cart icon.
 *
 * @return int
 */
function getCartItemCount(): int
{
    return Registry::container()->make(Cart::class)->count();
}

/**
 * Returns the full nested category tree (parents with a 'children' array), with each name
 * translated into the visitor's current language - as used for the storefront's main navigation.
 *
 * @return array<int, array<string, mixed>>
 */
function getCategoryTree(): array
{
    return Registry::container()->make(CategoryTreeService::class)->translatedTree();
}

/**
 * Builds the clean /category/{slug}-style URL for a given category row.
 *
 * @param array<string, mixed> $category Row from the categories table
 * @return string
 */
function getCategoryUrl(array $category): string
{
    return Registry::container()->make(CategoryTreeService::class)->urlFor($category);
}

/**
 * Returns the per-language intro/description text for one category, or null if none is set for
 * that language - see claude_architecture.md's note that category *names* aren't translated this
 * way, only intro_text is.
 *
 * @param int    $categoryId Id of the category
 * @param string $lang       Language code
 * @return string|null
 */
function getCategoryIntroText(int $categoryId, string $lang): ?string
{
    return Registry::container()->make(CategoryTreeService::class)->introText($categoryId, $lang);
}

/**
 * Every legal document type currently on offer, one row (type + best-language title) each - see
 * Models\LegalDocument::allForLanguage().
 *
 * @return array<int, array{type: string, title: string}>
 */
function getLegalDocuments(): array
{
    $settings = Registry::container()->make(SettingsRepository::class);
    return \ShopRex\Models\LegalDocument::allForLanguage(
        Registry::container()->make(\PDO::class),
        I18n::current(),
        $settings->get('default_language', 'en')
    );
}

/**
 * Builds the download URL (/legal/{type}) for one legal document type - urlencode()'d since $type
 * is admin-defined free text and could contain characters that aren't safe unescaped in a URL path
 * segment.
 *
 * @param string $type Kind of document, e.g. "terms"
 * @return string
 */
function getLegalDocumentUrl(string $type): string
{
    return siteUrl() . '/legal/' . urlencode($type);
}

/**
 * Returns the currently-active discount for a product (if any is running right now), or null - see
 * Services\DiscountCalculator::activeFor().
 *
 * @param array<string, mixed> $product Row from the products table
 * @return array{type: string, value: float, label: string, starts_at: string|null, ends_at: string|null}|null
 */
function getActiveDiscount(array $product): ?array
{
    return Registry::container()->make(DiscountCalculator::class)->activeFor($product);
}

/**
 * Returns the VAT/tax percentage that applies to this product (e.g. 19.0) - see
 * Services\TaxCalculator::percentFor().
 *
 * @param array<string, mixed> $product Row from the products table
 * @return float
 */
function getTaxRatePercent(array $product): float
{
    return Registry::container()->make(TaxCalculator::class)->percentFor($product);
}

/**
 * Returns the product's price including tax (what the customer actually pays) - see
 * Services\TaxCalculator::grossPrice().
 *
 * @param array<string, mixed> $product Row from the products table
 * @return float
 */
function getGrossPrice(array $product): float
{
    return Registry::container()->make(TaxCalculator::class)->grossPrice($product);
}

/**
 * True if the shop is configured to charge/display VAT at all - some shops (e.g.
 * small-business/Kleinunternehmer in Germany) legally don't.
 *
 * @return bool
 */
function vatIsEnabled(): bool
{
    return Registry::container()->make(TaxCalculator::class)->vatEnabled();
}

/**
 * Resolves the image URL to show for a product: prefers an admin-cropped version if one exists,
 * falls back to the uploaded original, and finally to a generic placeholder graphic if the product
 * has no image at all.
 *
 * @param array<string, mixed> $product Row from the products table
 * @return string
 */
function getPrimaryImage(array $product): string
{
    // A cropped version (made via Admin -> Products' image cropper) is
    // the intentionally-framed one an admin chose, so prefer it over
    // the raw upload whenever it exists.
    if (!empty($product['primary_cropped_image'])) {
        return uploadUrl() . $product['primary_cropped_image'];
    }
    if (!empty($product['primary_image'])) {
        return uploadUrl() . $product['primary_image'];
    }
    // No image at all - show a placeholder rather than a broken <img>.
    return assetUrl() . '/assets/img/placeholder.svg';
}

/**
 * The attributes of an <img> for a list of products, with smaller copies of the image (see Support\Thumbnails).
 *
 * @param array<string, mixed> $product Row from the products table
 * @param string               $sizes   Value of the sizes attribute: how wide the image is shown
 * @return string
 */
function primaryImageAttributes(array $product, string $sizes): string
{
    $file = $product['primary_cropped_image'] ?: $product['primary_image'];
    return $file ? \ShopRex\Support\Thumbnails::attributes($file, $sizes) : 'src="' . e(getPrimaryImage($product)) . '"';
}

/**
 * Formats a discount's start/end dates into a human-readable label (e.g. "Aug 1 - Aug 15"), or
 * null if the discount has no date restriction.
 *
 * @param array{type: string, value: float, label: string, starts_at: string|null, ends_at: string|null} $discount
 *     The discount, as returned by activeFor()
 * @return string|null
 */
function formatDiscountDateRange(array $discount): ?string
{
    return Registry::container()->make(DiscountCalculator::class)->dateRangeLabel($discount);
}

if (!defined('PER_PAGE_OPTIONS')) {
    // Exposes the fixed list of selectable "items per page" values (see
    // Services\PerPageResolver::OPTIONS) as a plain global constant, since
    // templates rendering a "results per page" dropdown have no service
    // instance in scope to call a method on.
    define('PER_PAGE_OPTIONS', \ShopRex\Services\PerPageResolver::OPTIONS);
}

/**
 * The shared database connection.
 *
 * @return PDO
 */
function db(): PDO
{
    return \ShopRex\Core\Database::getConnection();
}

/**
 * Formats a raw datetime string for display in the current (or explicitly given) language -
 * handles the non-English month-name spelling PHP's own date() can't do, see
 * Services\I18n::formatLocalDate().
 *
 * @param string      $datetime Date and time as MySQL stores them
 * @param bool        $withTime Whether to add the time of day
 * @param string|null $lang     Language code, null for the visitor's
 * @return string
 */
function formatLocalDate(string $datetime, bool $withTime = false, ?string $lang = null): string
{
    return I18n::formatLocalDate($datetime, $withTime, $lang);
}

/**
 * Formats a raw tax rate float (e.g. 19.0) as a display string, trimming a trailing ".0" where the
 * rate is a whole number - see Services\TaxCalculator::formatRateNumber().
 *
 * @param float $rate Tax rate in percent
 * @return string
 */
function formatTaxRateNumber(float $rate): string
{
    return Registry::container()->make(TaxCalculator::class)->formatRateNumber($rate);
}

/**
 * "19 %", in English "19%".
 *
 * @param float       $percent Percentage, e.g. 19.0
 * @param string|null $lang    Language code, null for the visitor's
 * @return string
 */
function formatPercent(float $percent, ?string $lang = null): string
{
    return I18n::formatPercent($percent, $lang);
}

/**
 * A label with its colon: "Date:", in French "Date :" with a space that never becomes a line break.
 *
 * @param string      $label The text in front of the colon
 * @param string|null $lang  Language code, null for the visitor's
 * @return string
 */
function withColon(string $label, ?string $lang = null): string
{
    return I18n::withColon($label, $lang);
}

/**
 * Returns the currently logged-in admin's DB row, or null if nobody is logged in - see
 * Core\Auth\AdminAuth::current().
 *
 * @return array<string, mixed>|null
 */
function currentAdmin(): ?array
{
    return \ShopRex\Core\Auth\AdminAuth::current();
}

/**
 * Checks whether a given (already-fetched) $admin row's role is allowed to use $capability - a
 * template-friendly variant of AdminAuth::can() that takes the admin row directly instead of
 * re-looking it up.
 *
 * @param array<string, mixed>|null $admin      Row from the admin_users table, null if nobody is signed in
 * @param string                    $capability Name of the permission, see Core\Auth\AdminAuth
 * @return bool
 */
function adminCan(?array $admin, string $capability): bool
{
    if (!$admin) {
        return false;
    }
    // Unknown capability defaults to an empty allow-list ("nobody") -
    // same fail-closed behavior as AdminAuth::can(), see that method's
    // comment for why.
    $allowedRoles = \ShopRex\Core\Auth\AdminAuth::CAPABILITIES[$capability] ?? [];
    return in_array($admin['role'], $allowedRoles, true);
}

/**
 * Returns the display label for an admin role string - see Core\Auth\AdminAuth::roleLabel().
 *
 * @param string $role Internal name of the role, e.g. "manager"
 * @return string
 */
function adminRoleLabel(string $role): string
{
    return \ShopRex\Core\Auth\AdminAuth::roleLabel($role);
}

/**
 * Path of the requested page within the shop, e.g. to highlight its entry in the menu.
 *
 * @return string
 */
function currentPath(): string
{
    return \ShopRex\Core\Request::currentPath();
}

/**
 * Address of the current shop without a slash at the end. Every link to a page of the shop starts
 * with it, also in emails. In the back office the current shop is the one being edited.
 *
 * @return string
 */
function siteUrl(): string
{
    return \ShopRex\Core\Shop::url();
}

/**
 * Address below which the back office is found: that of the main shop. Every link to /admin starts
 * with it.
 *
 * @return string
 */
function adminUrl(): string
{
    return rtrim((string)\ShopRex\Core\Shop::main()['url'], '/');
}

/**
 * Address of the folder with the files of the program, for everything in assets/, themes/ and
 * uploads/. A shop like example.com/outlet needs no folder of its own on the server, so its files
 * are loaded from where index.php is.
 *
 * @return string
 */
function assetUrl(): string
{
    if (PHP_SAPI === 'cli') {
        return siteUrl();
    }
    $isAdmin = str_starts_with(currentPath() . '/', '/admin/');
    return \ShopRex\Core\Shop::origin($isAdmin ? adminUrl() : siteUrl()) . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php')), '/');
}

/**
 * Address of the folder with the product images, with a slash at the end.
 *
 * @return string
 */
function uploadUrl(): string
{
    return assetUrl() . '/uploads/products/';
}

/**
 * Echoes the pagination control markup for a listing page - see Support\Pagination::render().
 *
 * @param int                  $currentPage Number of the page being shown, from 1
 * @param int                  $totalPages  Number of pages
 * @param array<string, mixed> $queryParams The other parameters of the address, to keep them in the links
 * @return void
 */
function renderPagination(int $currentPage, int $totalPages, array $queryParams): void
{
    \ShopRex\Support\Pagination::render($currentPage, $totalPages, $queryParams);
}

/**
 * "€12.50 / 1 kg" for a products row, or '' if there is no such price.
 *
 * @param array<string, mixed> $product    Row from the products table
 * @param float                $grossPrice Price including tax, as from getGrossPrice()
 * @param bool                 $isFinal    Whether it is already what this buyer pays, as in the cart
 * @return string
 */
function basePriceText(array $product, float $grossPrice, bool $isFinal = false): string
{
    $base = \ShopRex\Support\BasePrice::of($product, $grossPrice);
    return $base ? ($isFinal ? formatPrice($base[0]) : productPrice($product, $base[0])) . ' / 1 ' . $base[1] : '';
}

/**
 * "Delivery time: 2-4 working days" for a products row, or '' if the shop doesn't name one.
 *
 * @param array<string, mixed> $product Row from the products table
 * @return string
 */
function deliveryTimeText(array $product): string
{
    if (!empty($product['is_digital'])) {
        return __('product.download');
    }
    $own = ($product['delivery_days_max'] ?? null) !== null || ($product['delivery_days_min'] ?? null) !== null;
    $min = (int)($own ? $product['delivery_days_min'] : getSetting('delivery_days_min', '2'));
    $max = (int)($own ? $product['delivery_days_max'] : getSetting('delivery_days_max', '4'));
    $max = max($min, $max);
    return $max > 0 ? __('product.delivery_time' . ($max === 1 ? '_one' : ''), ['days' => $min && $min < $max ? $min . '–' . $max : $max]) : '';
}

/**
 * Whether any of these cart lines or order items has to be sent; false if all are downloads.
 *
 * @param array<int, array<string, mixed>> $items Lines of the cart or rows from the order_items table
 * @return bool
 */
function needsShipping(array $items): bool
{
    foreach ($items as $item) {
        if (empty($item['is_digital'])) {
            return true;
        }
    }
    return false;
}

/**
 * A size from php.ini ("8M") in bytes; ini_parse_quantity() only exists since PHP 8.2.
 *
 * @param string $setting Name of the setting
 * @return int
 */
function iniBytes(string $setting): int
{
    $value = trim((string)ini_get($setting));
    return (int)$value * (['k' => 1024, 'm' => 1024 ** 2, 'g' => 1024 ** 3][strtolower(substr($value, -1))] ?? 1);
}

/**
 * 3355443 -> "3,2 MB"
 *
 * @param int $bytes Size in bytes
 * @return string
 */
function formatFileSize(int $bytes): string
{
    $units = \ShopRex\Services\I18n::current() === 'fr' ? ['o', 'Ko', 'Mo', 'Go', 'To'] : ['B', 'KB', 'MB', 'GB', 'TB'];
    for ($i = 0, $size = (float)$bytes; $size >= 1000 && $i < 4; $i++) {
        $size /= 1024;
    }
    return number_format($size, $i && $size < 100 ? 1 : 0, \ShopRex\Services\I18n::current() === 'en' ? '.' : ',', '') . ' ' . $units[$i];
}

/**
 * Text for screen readers only, e.g. which row a "Delete" button belongs to. Starts with a space.
 *
 * @param string|null $text Text to be read out
 * @return string
 */
function srOnly(?string $text): string
{
    return '<span class="visually-hidden"> ' . e($text) . '</span>';
}

/**
 * Goes into every link with target="_blank": an arrow to see, words to hear.
 *
 * @return string
 */
function newWindowHint(): string
{
    return '<span aria-hidden="true">&nbsp;&#8599;</span>' . srOnly(__('a11y.new_window'));
}
