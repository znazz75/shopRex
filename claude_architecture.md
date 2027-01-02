# shopRex architecture, for Claude

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

Loaded in every session through [CLAUDE.md](CLAUDE.md).

New to this project? Read [claude_takeover.md](claude_takeover.md) once:
local test shop, where a change goes, and traps others already fell into.

## What this is

shopRex is a plain-PHP + MySQL online shop framework — OOP, PDO-based,
**zero Composer/npm dependencies to run**. It's a starting point meant to
be extended, not a finished product (see README.md's "Notes / known
simplifications" for what's deliberately left simple). Storefront + admin
back office, six languages (EN/DE/FR/ES/NL/PL) out of the box, PayPal/Stripe/bank
transfer checkout with PDF invoices, plus a legal/compliance domain
(contact form, right of withdrawal, RMA/warranty tickets, legal document
management).

## Commands

There is no build step or package manager.

- **Run locally**: `php -S localhost:8000` from the project root, or serve
  it under Apache (XAMPP/MAMP/etc. — required for `.htaccess` security
  rules, including the front-controller rewrite, to take effect; nginx
  needs those rules ported into the server block manually, they don't
  apply automatically).
- **Lint a file after editing it**: `php -l path/to/file.php` — do this on
  every PHP file you touch.
- **Test**: `SHOPREX_TEST_DB_USER=... SHOPREX_TEST_DB_PASS=... php tests/cli.php`
  (about 30 seconds). Installs a temporary copy with its own database, runs
  every CLI command against the real controllers and renders the pages. It
  fails if a command isn't covered or the language files differ, so extend it
  with every change.
- **Comments**: `php tests/phpdoc.php` (no database) fails if a function or
  property lacks PHPDoc, a function its description, an array its content, or a
  long function comments inside. English, one sentence a
  beginner understands; docs/CODE_GUIDE.md explains the basics.
- **Test over HTTP**: `php tests/web.php` with the same variables (about 30
  seconds, needs `mailpit` in the PATH): sessions, permissions, cart,
  checkout, mocked PayPal/Stripe and every email. `php tests/catalog.php`
  (5 seconds): search, filters, categories, options, images, product lists.
  `php tests/parallel.php` (20 seconds): several people at the same moment,
  double clicks, forms that are out of date. `php tests/accessibility.php`
  (5 seconds): the HTML of about 100 pages. `php tests/shops.php` (15 seconds): several
  shops in one installation, and staff limited to some of them.
  Shared setup is in `tests/shop.php` and `tests/http.php`; run all seven next
  to each other.
- **Drive the shop without a browser**: `bin/shoprex` (`help` lists all
  commands, `--json` for parsing, `route:call` for any page or form).
- **Database**: either let `install.php` create/import it on first run
  (the normal path), or manually: `mysql -u root -p your_db < sql/schema.sql`
  (+ optionally `sql/seed_demo.sql` for sample categories/products), then
  set the `SHOPREX_DB_*` env vars or write
  `config/installed.php` by hand, enter the address in the table `shops`, and insert your
  own `admin_users` row.
- **Verifying a change actually works** means clicking through it in a
  browser end-to-end (storefront and/or `/admin`) — the test above does not
  cover layout, JavaScript or the real PayPal/Stripe calls.

## Versioning

Every change gets an entry in `CHANGELOG.md` under the version that isn't
published yet. The version number is raised by `0.01` per **release**, not per
change; where it is kept and how a release is made: `CONTRIBUTING.md`,
"Versioning".

## Architecture

**Router, not physical files.** `index.php` is the front controller for the
storefront and, below `/admin`, for the back office. It builds a `Container`
(`src/container.php` via `src/bootstrap.php`), registers one of the route
tables (`src/routes/web.php`/`admin.php`) and hands off to `Core\App::run()`.
Every other request either serves a real file as-is (uploads, assets, theme
assets — see the root `.htaccess`'s rewrite block) or
is dispatched by `Core\Router` to a `Controllers\Storefront\*`/
`Controllers\Admin\*` action. Adding a page is one `$router->get(...)`/
`->post(...)` line, not a new file. Clean URLs only (`/product/{slug}`,
`/category/{slug}`, `/admin/orders/{id}`, ...) — no `.php`-suffixed paths
or `?slug=`/`?category=<id>`-style query strings anywhere, including
internally-generated links (nav, breadcrumbs, emails, PDFs, redirects).

**The command line is a second entry point, not a second implementation.**
`bin/shoprex` → `src/Cli/run.php` → `Cli\Application`, which holds the
commands in `src/Cli/Commands/*`. A command calls `Cli\Kernel::get()`/
`submit()`, which sends a request through the real Router and controllers.
`Cli\DataRenderer` replaces the Renderer there and keeps a view's data
instead of producing HTML; flash messages and `$errors` become the
command's output or error. Rules when adding or changing things:
- Put business rules in controllers/services, never in a command. A new
  admin function needs a command as well, plus a test.
- Forms replace the whole record. An update command therefore starts with all
  current values and changes only the options that were given
  (`Input::apply()`). **A new form field must be added there too, or the CLI
  will clear it.**
- Several controllers silently ignore unknown ids or values. Commands look
  records up with `Kernel::find()` and use choice lists (`'status=a|b'`).
- There are no permission checks: `AdminAuth::actAsCli()` signs in a virtual
  Super Admin with `id => null`, so admin ids passed to services are `?int`.
- Uploaded files are stored with `Support\Upload::move()`, never
  `move_uploaded_file()` directly, which only works for real HTTP uploads.

**`src/` layout**: `Core/` (Router, Route, Request, Response, Renderer,
ThemeManager, Container, Model, Controller/AdminController, Csrf,
FlashBag, Session, `Auth/AdminAuth`, `Auth/CustomerAuth`), `Models/`
(Product, Category, Cart, Order, Customer, ShippingMethod, TaxRate,
MenuItem, Page, `CustomerRequest` abstract base + `WithdrawalRequest`/
`RmaTicket`, ContactMessage, LegalDocument, ...), `Services/`
(CategoryTreeService, MenuTreeService, TaxCalculator, DiscountCalculator,
TranslationOverlay, CheckoutService, InvoiceGenerator,
Mailer, SimplePdf, ImageProcessor, GdprService, RateLimiter,
SettingsRepository, I18n, PdfDocumentGenerator, PerPageResolver, ...),
`Payment/` (`PaymentGateway`
interface, `CapturableGateway` interface, PayPal/CreditCard/BankTransfer/
Invoice/Test implementations, `PaymentGatewayFactory`), `Controllers/
Storefront/` + `Controllers/Admin/`, `Views/storefront/` + `Views/admin/`
(one `.php` per page, `extract()`-into-scope templates, via the global helpers in `view-helpers.php`),
`Support/` (presentation-only static renderers: `Pagination`,
`StorefrontMenuRenderer`, `MenuAdminTreeRenderer`, `Slugger`), `routes/`
(`web.php`, `admin.php`). A hand-rolled PSR-4-ish autoloader
(`spl_autoload_register` in `src/bootstrap.php`) maps `ShopRex\Foo\Bar` to
`src/Foo/Bar.php` — no Composer. **`src/` is blocked from direct web
access** (`src/.htaccess`, same posture as `config/`/`lang/`/`storage/`/`sql/`)
since every file in it assumes it's reached through the front
controller/autoloader, not requested directly.

**`Core\Model`** is a lightweight ActiveRecord (`find()`, `save()`,
`delete()`, `fill()`/`toRow()` for snake_case↔camelCase), not a query
builder — concrete models keep bespoke, prepared-SQL finder methods,
matching this project's existing "no framework magic" style. Admin CRUD
controllers mostly work with plain arrays from `fetchAll()` rather than
hydrated models (matches the original's own patterns; only where a real
object's behavior earns its keep — Order, Cart, CustomerRequest — is one
used).

**`Core\Auth\AdminAuth`**: three roles, `super_admin` (everything),
`manager` (products/license keys/customer groups/quotes/coupons/reviews/categories/
inventory/pages/menus/newsletter, and orders
except cancelling and refunding) and `support` (sees orders; withdrawals, warranty
claims, messages, reviews).
`AdminAuth::CAPABILITIES` maps a capability string to which roles have
it; a route's `->capability('x')` is the gate the `Router` checks before
dispatch (redirects to `/admin/login` or "no access" otherwise) —
`AdminController`'s constructor re-checks login as defense-in-depth in
case a route is ever registered without `->capability()`. Adding a
role/capability means editing that one class plus the `role` column's
`ENUM` in `sql/schema.sql`.

**Themes** (`themes/<key>/`): a *layout package* (structurally different
storefront, not just colors) is still auto-discovered by the presence of
`theme.json`, and its web-servable static asset (`style.css`) still lives
here — but its PHP templates (`header.php`/`footer.php`/`home.php`) live
under `src/Views/storefront/theme/<key>/` instead (blocked from direct
access, like the rest of `src/`), falling back to `.../theme/default/`
for whatever a package doesn't override. Resolved per-request by
`Core\ThemeManager::resolve()`, called from `Core\Renderer::render()`/
`renderSlot()` — every storefront controller renders through one of
those rather than requiring a header file directly. Admin has one fixed
layout (`src/Views/admin/layout/`), no package mechanism — but Admin →
Settings' theme-package picker still needs the *storefront's*
`ThemeManager` even on an admin request, so `src/container.php` binds a
second, always-storefront-flavored instance as `'ThemeManager.storefront'`
(don't resolve `ThemeManager::class` for that picker on an admin
controller — it's the fixed-layout, no-packages instance there). This is
independent of the color schemes in `Support\ColorThemes` (just recolors CSS variables
within whichever layout is active). Same auto-discovery pattern is used
for languages (`lang/*.php`, see below).

**View helpers** (`src/view-helpers.php`, required once from
`src/bootstrap.php`): every view (`src/Views/**/*.php`) is a plain `extract()`-into-scope template calling
global functions like `e()`, `__()`, `formatPrice()`, `csrfField()`,
`getSetting()`, `getCategoryUrl()`, `resolveMenuUrl()`, `currentCustomer()`,
`renderPagination()`, etc. — these delegate to the real `Services`/`Models`
classes (e.g. `getSetting()` → `Registry::container()->make(SettingsRepository::class)->get(...)`).
Add a new one here rather than reaching into `Registry::container()`
directly from a view.

**Folders**: `uploads/` holds what browsers may load directly (product images,
branding), `storage/` what only the shop may hand out after checking who asks
(invoices, legal documents, customers' photos). Both belong in a backup,
together with `config/installed.php` and the database. `install.php` is the one deliberate
exception to "everything goes through `src/`": it still can't use the
`src/` autoloader/Container, because its whole job (creating
`config/installed.php` and the database those depend on) has to work
*before* any of that machinery has anything to connect to — so it keeps
its own small copies of `e()`/the CSRF helpers/`redirect()`. The setup
itself (requirements, schema import, `config/installed.php`, first admin)
is `Services\Installer`, which depends on nothing but `config/config.php`;
`install.php` requires that one file directly, `bin/shoprex install` and
`SettingsAdminController` use it through the autoloader.

**Database versions**: `sql/schema.sql` is the complete schema for a new
shop and seeds the setting `db_version`. Later changes additionally ship as
`sql/upgrade-X.XX.sql`, which `Services\Migrator` applies in order (Admin →
Database update, or `bin/shoprex db:update`). While one is waiting,
`Maintenance::guard()` closes the storefront, `index.php` lets only
signing in and the update page through, and the command line runs only
commands marked `standalone`. Databases from before 5.00 have no
table `shops` and are refused: such a site needs a fresh install; see CONTRIBUTING.md, "Versioning".

**i18n** (`Services\I18n::boot()`/`::t()`/`::current()`, backed by
`lang/{en,de,fr,es,nl,pl}.php`): each lang file returns a flat
`'namespace.key' => 'string'` array (kept in exact key-set sync across
all six — check with a quick `array_diff` of `array_keys()` before
considering an i18n change done), `__('key', ['token' => $val])` looks up
the current language and falls back to English. Two distinct language
sets matter:
- `I18n::availableLanguages()` — every `lang/*.php` file that
  exists on disk.
- `I18n::enabledLanguages()` — the subset an admin has actually enabled
  (Admin → Settings → Languages, backed by the `enabled_languages`
  setting); this is what `I18n::current()`, every language picker, and
  the per-language tabs in Pages/Email Templates/Categories/Products all
  use. **Use `enabledLanguages()`, not `availableLanguages()`, for
  anything user-facing** — the latter is only for the settings screen
  that lets you re-enable a currently-disabled language.

Non-English month names for `formatLocalDate()` are spelled out by hand
per-language (PHP's `date()` isn't locale-aware) — see the `de`/`fr`
branches in `Services\I18n.php` for the pattern to follow when adding one.

**Product/option translation** (`Services\TranslationOverlay`) is a
separate mechanism from the UI-chrome i18n above: `products`/
`product_options`/`product_option_values` always hold the
*default-language* content; every other language lives in a sibling
`product_translations`/`product_option_translations`/
`product_option_value_translations` row, overlaid at read time.
`Models\Cart` injects `TranslationOverlay` directly to re-derive a
translated name/description for whatever's already in `$_SESSION['cart']`
on every read. Translations are rewritten on every save, so the form submits
the texts of *every* language each time (tabs are just hidden) — don't
"optimize" that away or translations will vanish on the next edit.
The same class serves the names of shipping methods and tax rates
(`applyToNames()`, `saveNames()`); these keep languages that weren't sent.
`orders.shipping_method_name` is stored in the order's language.

**Writing texts:** a label followed by a colon goes through `withColon()`
(French has a space there), a percentage through `formatPercent()`. Messages
staff can get to see come from `lang/`, exceptions included; in a controller
`$this->reason($e)` shows our own messages and hides SQL. `Services\Installer`
and `install.php` run before there is a database, so they read `lang/` through
`Installer::text()` (keys `install.*`) instead of `__()`; `bin/shoprex` stays
English.

**Options and combinations** (`Services\ProductOptions`, editor in
`assets/js/product-options.js`): the form sends one JSON field,
`options_json`, whose format is described in the class; single fields would
hit PHP's `max_input_vars`. Groups, values and combinations are matched by id,
then by text, so renaming keeps stock and carts stay valid. Stock is applied
as a difference (`was`), so sales made while the form was open count.
Surcharges are gross and never negative; their range is kept in
`products.surcharge_from/to` for sorting and "from" prices. What can be bought
is `Product::availableStockSql()`, never `products.stock_quantity` alone. SKUs
are unique across products and combinations (`Product::skuIsTaken()`).

**Lists in the shop** (`Services\ProductListing`): search, filters, sorting and
paging for the home page, categories and `/search`; the shared view is
`product/list.php`. Every ORDER BY ends with `p.id`, otherwise pages overlap.
Values for LIKE go through `ProductListing::like()`.

**Categories** (`Services\CategoryTreeService`): `tree()` is everything, for
the back office; `translatedTree()`/`findBySlug()`/`path()` leave out hidden
categories and everything below. Slugs follow the name; the old one is kept in
`former_addresses` (`Support\FormerAddress`, also for products) and redirected.

**Uploaded images** go through `Services\ProductImages` and
`Support\ImageCleaner`, which turns photos upright and removes EXIF/GPS.

CMS pages (`pages` table) use a third pattern again — one
whole row per (slug, language).

**Payment gateways** (`Payment\*`): one `PaymentGateway` interface
(`start()`), a `CapturableGateway` interface (`check()`, `close()`) implemented
only by PayPal/CreditCard, plus `TestGateway` for `is_test_account`
customers (no network calls, auto-completes).
`Controllers\Storefront\CheckoutController::capture()` (`GET
/checkout/capture`) is the PayPal/Stripe return-URL handler — the id in the
URL only counts if it is one of that order's `payment_attempts`, and the
amount has to match the order total before anything is marked paid; don't
reintroduce trusting the URL directly, see `docs/SECURITY_AUDIT.md`
finding #2 for why. Everything that asks a provider goes through
`Services\CheckoutService::ask()`: it takes no money for a cancelled or paid
order and sets `orders.payment_problem` (email, dashboard, order page) if some
arrived anyway.

**Cart** (`Models\Cart`, instance-based, held in the `Container`):
session-based (`$_SESSION['cart']`), rehydrated from the DB on every
read so prices/stock are always current. Stock for a product with
options is tracked per exact combination (`product_variants`/
`product_variant_values`), not per single option value. When resolving an
option value's price modifier, the query **must** scope by
`product_option_id`'s `product_id` — an unscoped lookup lets a crafted
option-value ID from a *different* product apply its price modifier here
(was CVE-shaped, see `docs/SECURITY_AUDIT.md` finding #1).

**Test accounts** (`is_test_account` on `customers`): orders placed while
logged in as one use `TestGateway`, are logged to `inventory_log` but
never decrement real stock, and are tagged `is_test_order = 1` —
excluded from every financial figure in `Controllers\Admin\FinanceAdminController`
and the dashboard. Created via Admin → Customers → Create Test User.

**Settings** live in the `settings` key/value table, read via
`Services\SettingsRepository::get($key, $default)` (a single shared
instance, cache invalidated on write — this fixes what used to be a
function-local-static `getSetting()`'s same-request staleness gotcha *by
construction*). Not every setting has a seeded row in
`sql/schema.sql` (e.g. `enabled_languages`, `site_theme_package`,
`company_legal_name`/`vat_id`/`company_registration_number`) — those use
`SettingsRepository::upsert()` rather than `::update()` when saving;
check `Controllers\Admin\SettingsAdminController` for which pattern an
existing setting uses before copying it.

**Sequential numbering** (Admin → Numbering): `Services\NumberSequenceService::next($type)`
allocates admin-configurable, formatted numbers for `customer`,
`invoice`, `rma_ticket`, and `withdrawal_request` — one row per type in
the `number_sequences` table (prefix/suffix/optional PHP `date()`-format
date component/zero-padding/start value/increment/live counter/optional
reset-on-date-change), all four seeded in `sql/schema.sql` since `type`
is a fixed, code-defined set rather than something `Controllers\Admin\NumberingAdminController`
lets an admin create or delete. `next()` allocates atomically via
`SELECT ... FOR UPDATE` inside its own transaction (same pattern as the
stock-decrement and payment-capture-idempotency fixes in `Services\CheckoutService`/
`Models\Order::markPaid()` — a number allocated but never used just
leaves a gap, not a collision, which is standard/accepted for sequence
generators). New records only — turning this on does **not** backfill
existing customers/invoices/RMA tickets/withdrawal requests, which keep
showing a blank/dash number. **Order numbers are deliberately excluded**
and keep their existing date+random scheme (`Services\CheckoutService::generateOrderNumber()`)
— they're used as a bearer-token-like guest-access identifier, and
`docs/SECURITY_AUDIT.md` finding #4 specifically fixed order numbers
being brute-forceable, so making them sequential/guessable would
reintroduce that. `Services\InvoiceGenerator::generateForOrder()`'s
"safe to call twice for the same order" contract still holds even though
invoice numbers are no longer purely deterministic from the order id: it
checks for an already-issued number for that `order_id` first and only
calls `next('invoice')` when there isn't one yet.

**Admin order create/edit/cancel**: `Services\OrderEditingService`
lets a manager or Super Admin manually create an order, edit an existing
order's line items, or cancel one — `orders` capability now includes
`manager` (was Super Admin only); cancelling is gated by a separate
`orders_delete` capability, Super Admin only. "Cancel" is this project's
"delete an order" — **never a real SQL `DELETE`**, consistent with
`Services\GdprService`'s accounting/tax-retention reasoning for why an
order row is never removed: it sets `status = 'cancelled'` and restores
stock. Every create/edit/cancel is logged to `order_edit_log` (who, when,
what changed) and shown on the order detail page — this is what keeps
line-item edits on an already-paid/invoiced order honest, since that's
explicitly allowed here (a `transactions` `'adjustment'` ledger row keeps
Finance's live totals internally consistent, and an already-generated
invoice is regenerated in place via `InvoiceGenerator` — **same invoice
number, not a compliant credit note**, a known/documented limitation, not
a bug). Removing/reducing a line item that already has an RMA ticket or
withdrawal request against it is blocked (`order_items.id` cascade-deletes
from both those child tables — silently letting that happen would lose
return/withdrawal history). `Models\Cart::priceLine()` (extracted from
`getItems()`'s per-line logic) and `Services\OrderStockService` (extracted
from `CheckoutService::placeOrder()`'s inline stock block) are the shared,
single implementations of "price a line item" and "apply/reverse an
order's stock impact" that checkout, admin order creation, and admin
order editing/cancellation all now go through — not parallel copies of
the same security/stock-accuracy-critical logic. `order_items` gained
`product_variant_id`/`option_value_ids` columns (which stock pool a line
was actually tracked against — needed so cancel/edit can restock the
right one; `NULL` on pre-existing orders, which degrades to the plain
product stock pool). Order numbers are untouched by any of this — see the
Sequential numbering paragraph above for why they stay out of scope.

**Invoice resend / annual report / VAT ID**: `Services\Mailer::sendInvoiceEmail()`
re-sends an order's already-generated invoice PDF (new `invoice_resend`
email template) — deliberately avoids `renderOrderItemsTable()`/any other
`__()`-based helper, since `__()` reads `Services\I18n::current()` (the
*admin's own* browsing language on an admin-triggered request), not the
order's language; every token value passed into `Mailer::render()` here is
a plain already-known string instead, so only `render()`'s own explicit
`$language` argument decides the wording. `Services\AnnualReportGenerator`
(with `SimplePdf`, like `InvoicePdf` and `PdfDocumentGenerator`) builds a PDF of every paid,
non-test order in one year for `FinanceAdminController::annualReport()` —
unlike an invoice, it's never saved to disk/a DB row, just regenerated
fresh per request, and unlike invoice/email text it's fine to use `__()`
directly since it's always generated live inside an admin's own request.
`Support\ShopDetails` lists who runs the shop (`company_legal_name`,
`company_address`, `tax_number`, `vat_id`, ...) for the invoice and the
footer of the emails; empty settings are left out.

**Amounts**: only `products.price` is net (four decimals). Everything else -
cart, `orders`, `order_items`, coupons, invoices - includes tax.
`Services\TaxCalculator` is the only place that calculates it: `breakdown()`
for a cart, `ofOrder()` for a stored order, `contained()` for one amount.

**Default language**: products, categories, options, menu items, shipping methods and
tax rates carry
their text in it, the `*_translations` tables hold the others.
`Services\DefaultLanguage::change()` swaps them.

**Texts in tables** that are shown to people are language keys
(`transactions.note`: `finance.note.*`), translated when shown.

**Error pages**: `Core\ErrorPage` puts a 4xx of the shop into the normal
layout (`storefront/error.php`); a 5xx and the back office get a page without
any dependency.

**Legal/compliance domain**: `Models\CustomerRequest`
(abstract) is the shared base for `WithdrawalRequest` (order-level, fixed
window from `Models\WithdrawalRequest::calculateDeadline()`, hygiene
items excluded per-item via `withdrawal_request_items`) and `RmaTicket`
(item-level, warranty-length-based eligibility via
`RmaTicket::isEligible()`, up to 5 photo attachments) — common
`approve()`/`reject()`/`transitionTo()` behavior, subtype-specific fields
and eligibility rules. Both are customer-submitted (storefront
`WithdrawalController`/`RmaController`) and admin-reviewed
(`Controllers\Admin\WithdrawalAdminController`/`RmaAdminController`).
`Models\ContactMessage` backs the contact form (rate-limited via a
second `Services\RateLimiter` instance bound to `contact_message_attempts`,
same class/table pattern as login throttling). `Models\LegalDocument`
(Admin → Legal Documents) is either an uploaded PDF (extension +
content-sniffed, same posture as product image uploads — see
`docs/SECURITY_AUDIT.md` finding #6) or one generated from typed text via
`Services\PdfDocumentGenerator` (with `SimplePdf`), downloadable at `/legal/{type}`.

## Several shops

One installation serves any number of shops (table `shops`), each with its own address.

- `Core\Shop` finds the shop from domain and folder, once, in `src/bootstrap.php`:
  `Shop::id()`, `Shop::url()`, `Shop::name()`. `Shop::during($id, fn)` does something
  for another shop, e.g. sends an email about its order; jobs for all shops loop over
  `Shop::all()` with it. Never cache something per request without `Shop::id()` in the key.
- **Its own** (column `shop_id`): customers, carts, orders, quotes, reviews, messages, pages,
  menus, email templates, shipping methods, coupons, newsletters, legal documents, terms and
  most settings. **Shared**: products, categories, stock, tax rates, customer groups,
  countries, currencies, number ranges and the settings in `SettingsRepository::COMMON`.
- `product_shops` and `category_shops` say what is offered where. In the shop use
  `Product::inShopSql()`, and for an order number from the address `Order::inShop()`.
- **Back office**: only at the address of the main shop. `Core\Auth\AdminShops` knows the
  shop chosen at the top and what an account may see (`admin_user_shops`). Lists use
  `AdminShops::sql()` or `productSql()`. Opening a record checks the permission and makes
  its shop the current one: a new section with `{id}` needs a line in `AdminShops::RECORDS`,
  a page about one shop only a place in `SINGLE`.
- Something all shops share may only be changed by accounts with `AdminShops::seesAll()`.
- Every shop has a session of its own, and so has the back office. In the storefront
  there are no staff.
- `tests/shops.php` covers all of this. On the command line `--shop=` chooses the shop.

## Several people at the same time

`tests/parallel.php` covers all of this.

- **Orders**: lock the order row first, then read it, then lock the products
  (`OrderEditingService`, `OrderAdminController::change()`). Never the other
  way round, or two requests block each other. Never write a status that was
  read before the lock.
- **Sections of the back office**: `Core\Router::lockFor()` lets POSTs to the
  same section run one after the other (`Support\DbLock`, MySQL `GET_LOCK`), so
  a check like "name still free" holds until the write. Orders are excluded:
  they lock rows. Slow actions (emails) need an exception there.
- **Forms open for a while** (`Services\FormState`): `seenField('coupon', $id)`
  in the view and `$this->outdated('coupon', $id)` among the errors refuse an
  overwrite once; `seenFields($values)` and `$this->merge()` are for
  independent fields and write only the edited ones. A new edit form needs one
  of the two. Without `seen` (command line) nothing is compared. Never put
  secrets into `seenFields()`.
- **Double clicks** (`Core\FormOnce`): part of `csrfField()` in the back office,
  `onceField()` in shop forms. It repeats the first answer if that was a
  redirect, so a successful POST must redirect.
- **Daily jobs** take a `DbLock` with a timeout of 0.

## Money: refunds, notifications, coupons

- `Services\RefundService` is the only place that sends money back. It writes a
  row in `refunds` **before** asking the provider; an unclear answer leaves it
  `pending`, which blocks further refunds until somebody settles it.
- `WebhookController` never believes a notification. Its content only says which
  payment to look at; `CheckoutService::paymentReported()` then asks the provider.
- `Services\Coupons::apply()` spreads a discount over the lines. Always true:
  `total = subtotal - discount_total + shipping_cost` (`tax_total` is contained), and
  `order_items.tax_amount` is the tax **after** the discount. The order keeps the
  coupon's type and value, so editing it works even after the coupon is gone.
- `Services\TwoFactor`: between password and code nobody is signed in; the session
  only remembers who is halfway.

## Digital products

`Services\Downloads` is the only place that knows the files and decides who
may have them.

- `products.is_digital` says what the product is now, `order_items.is_digital`
  what was sold. Stock, shipping (`needsShipping()`, `Cart::parcel()`) and
  delivery notes of an order follow the latter.
- `release()` opens the downloads and sends the email, exactly once. Call it
  after anything that may make an order paid, shipped or completed, outside of
  the transaction. What may be downloaded is decided again on every request
  (`state()`), so a refund needs no extra step.
- The token in `/download/{token}` is the whole access check. Never print it
  where others than the buyer see it, and renew it rather than reuse it.
- `Response::download()` sends a file piece by piece and closes the session
  first. Don't read files of customers into memory.
- `WithdrawalRequest::EXCLUSION` is the one rule for what can't be withdrawn
  from; a download is excluded only with consent *and* after its release.

**License keys** (`Services\LicenseKeys`, `products.license_mode`, copied to
`order_items`): "pool" keys come from a stock, "manual" ones are entered by staff on
the page of the order, "generated" ones are made up. `release()` calls `assign()`;
what is missing then shows up in `waitingOrders()`. Selling from a stock takes the
`DbLock` "license-sale" before the transaction, giving keys out takes "license-keys".

## Countries, currencies and business customers

All of it is off in a new shop, and then nothing may look different.

- `Services\Market` knows country, currency and tax treatment of the visitor. Prices
  are stored net in the shop's currency and converted at the very end. An order
  keeps `currency`, `exchange_rate`, `tax_treatment` and `shows_net`; everything
  about an existing order reads those, never the visitor's.
- `Cart::priceLine()` is the one place where a price is made: product, options,
  discount, customer group, tier price, quote.
- A setting that switches a function on goes into `SettingsAdminController::B2B` or
  `EXTRAS`, `SettingCommands::SWITCHES` and both SQL files; the menu entry names it as
  third value.
- `Services\EInvoice` writes the XML, `Services\ArchivePdf` puts it into a PDF/A-3.
  The sums are those of the order; the rounding of each line is explained there.
- `Services\MailQueue` sends to many people. A new kind needs a branch in `send()`.
- `Services\Newsletter`: nobody is on the list without `confirmed_at`. The token in
  the link is the whole proof, so its POST has no CSRF check (mail programs send it).

## Audit log

`Services\AuditLogService`, called from `Router::dispatch()`. Its docblock
lists what must not get in: it is about signed-in staff only, without form
contents, IP addresses or names of customers. An action counts as failed when
the page shows errors (`errors`, `error`) or only an error message was added,
so report errors that way. Mark pages that hand out data with `->audited()`.

## Error log

`Support\ErrorLog::write('What failed', $e)` instead of `error_log()`, everywhere.
It removes personal data, writes to `storage/logs/errors.log` and to PHP's log, and
`Services\ErrorReport` makes the file an admin sends. Never put a name, number or
address of a customer into the message; pass what may turn up in it as `$hide`. A new
kind of personal data needs a pattern in `clean()` and a line in `tests/business.php`.

## Accessibility

WCAG 2.2, level AA, for shop, back office and installer.

- `errorList($errors)` (`src/error-list.php`) shows the errors of a form and
  takes the focus. Use the id of the field as the key
  (`$errors['email'] = ...`), then the error links to it.
- `srOnly()` adds text only screen readers get: "Delete" in a row needs the
  name of the row. `newWindowHint()` goes into every `target="_blank"` link.
- `assets/js/file-choice.js`: every `<input type="file" multiple>` collects files
  over several choices. Loaded before `admin.js`, whose size check runs after it.
- `assets/js/accessibility.js` is loaded right after `<body>`.
  `shopRex.announce(text)` has a change read out, `shopRex.moveButtons()` adds
  up and down to anything that can be dragged. Its texts are in
  `<body data-texts>`.
- Tables have an `aria-label`, `scope` on every `<th>`, and a
  `.table-scroll` (back office) or `.table-responsive` (shop) around them.
- Required fields get their star from CSS: `<label>` directly before the field.
- No form is sent by choosing something (`onchange`), and nothing takes the
  focus ring away.

## Search engines and images

`Support\PageMeta::tags()` runs in the storefront header. Everything that isn't in
its `PUBLIC_PAGES` gets `noindex`; a new public page belongs there and in
`FileController::sitemap()`. Pages pass `metaDescription`, `metaImage`,
`structuredData` or `noIndex` as view data. Product images in lists use
`primaryImageAttributes()`; the copies are made by `Support\Thumbnails` on first use.
Whoever deletes or replaces an image calls `Thumbnails::forget()`.

## Maintenance

`Services\Maintenance` decides what is open. `index.php` passes it to
`Router::guard()`, which runs before every storefront route, but not for the back office and the command line, so
they are never locked out. **A storefront route
is closed unless it has `->duringMaintenance(...)`** in `src/routes/web.php`.
Mark a new page only if it shows or sells no goods, creates no account and
does nothing irreversible. Links to closed pages are hidden with
`maintenanceMode() === 'off'` in the views. Texts are settings
(`maintenance_<mode>_<title|text>_<language>`); an empty value means the
standard text from `lang/`.

## Security posture

CSRF (`Core\Csrf` for the OOP stack; `install.php` keeps its own small,
self-contained `csrfField()`/`requireCsrf()`/`verifyCsrf()` copies, since
it runs before the `src/` autoloader can be used — both read/write the
same `$_SESSION['csrf_token']` key), prepared statements throughout, bcrypt
password hashing, session-fixation defenses on login (`Session::regenerate()`
+ `Csrf::rotate()`), and `.htaccess` hardening (CSP + security headers,
blocked direct access to `config/`/`lang/`/`storage/`/`sql/`/`src/`/`bin/`/`tests/`, blocked PHP
execution under `uploads/`, front-controller rewrite) are already in
place — see README.md's "Security" section for specifics.
`docs/SECURITY_AUDIT.md` has the full audit and what it fixed; treat that
file as required reading before touching cart pricing, payment capture,
order confirmation access control, or file uploads, since those are
exactly the areas that have already had real bugs found and fixed once.

CMS page content (`Controllers\Storefront\PageController`) is rendered as
**trusted, unescaped HTML** by design (same model as WordPress page
content) — anyone who can edit Pages (Super Admin or Manager) can inject
markup/scripts into the storefront. This is a documented, intentional
trust boundary, not a bug to fix.
