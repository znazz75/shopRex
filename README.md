# shopRex

**English** | [Deutsch](README.de.md) | [Français](README.fr.md) | [Español](README.es.md) | [Nederlands](README.nl.md) | [Polski](README.pl.md)

[![Version](https://img.shields.io/badge/version-5.00-blue.svg)](https://github.com/znazz75/shopRex/releases)
[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](LICENSE)
![PHP](https://img.shields.io/badge/PHP-8.1%2B-777bb4)
![MySQL](https://img.shields.io/badge/MySQL-5.7%2B%20%2F%20MariaDB%2010.3%2B-4479a1)
![No build step](https://img.shields.io/badge/dependencies-zero%20required-brightgreen)

> [!IMPORTANT]
> **No warranty, no guarantee - use at your own risk.** shopRex is published
> free of charge by a private individual, who gives no guarantee and accepts
> no warranty of any kind. You use it at your own risk. See
> [Disclaimer](#disclaimer).

A PHP + MySQL online shop framework — plain PHP (PDO, no Composer
dependencies required to run), OOP with a router/controller/view
structure, meant as a starting point you extend rather than a finished
product. The storefront runs on Bootstrap 5 (+ SortableJS for
sorting, SunEditor for rich text, Cropper.js for
image cropping — all included, see [External libraries](#external-libraries)).
The whole site (storefront and back office) ships in six languages out of the
box (English/German/French/Spanish/Dutch/Polish), lets you enable/disable individual languages
(down to just one, which removes language-switching UI entirely) or add
more, VAT is fully configurable, checkout generates a real PDF invoice,
and it includes a functional right-of-withdrawal flow, RMA/warranty
tickets, a contact form, and legal-document management — see the feature
list below.

## How shopRex compares

Compared with the free basic versions of WooCommerce, PrestaShop, Magento Open
Source and Shopware 6, without extensions. As of January 2027, to the best of
our knowledge. The other systems keep changing, and much can be added to them.

### 1. What shopRex has as well

- **Products** with variants, images, discounts, stock, downloads and license keys
- **Categories** nested as deeply as you like, search, filters and sorting
- **Customer accounts** and guest checkout, wishlist, reviews and coupons
- **Payment** by PayPal, by credit card, Klarna, Amazon Pay, SEPA direct debit and
  more (Stripe), by bank transfer, invoice and cash, with refunds
- **Selling abroad** with tax rates and shipping costs per country, and several
  currencies
- **Business customers** with groups, tier prices, prices without VAT, minimum
  quantities, quotes and **e-invoices** (ZUGFeRD, XRechnung)
- **Newsletter** with confirmed addresses
- **Shipping methods**, also by weight, and several tax rates
- **Order management** with delivery notes and editable emails
- **Staff accounts** with roles
- **Your own pages and menus**, search engine friendly addresses and a sitemap
- **CSV import** of products, **CSV export** of products and orders
- **Several shops** in one installation, with their own domains or subdirectories

### 2. What shopRex has and the others don't

One or the other system may have some of this too, but to our knowledge none
has it in this form out of the box:

- **The whole shop in the terminal:** more than 100 commands, from the order to
  the invoice and the withdrawal, with JSON output if you like - see
  [Command line](#command-line)
- **Test accounts:** orders go through the real checkout, but with a simulated
  payment, without touching the stock or the revenue figures - see
  [Test users](#test-users)
- **Defect reports with a deadline check:** customers report defects with
  photos, and the shop checks the product's statutory or manufacturer warranty
  period
- **Maintenance in two stages:** completely closed, or only selling is paused
  while customers still reach their orders, invoices and withdrawals - see
  [Maintenance](#maintenance)
- **Much of what selling in the EU takes, in one package:** online withdrawal,
  PDF invoice, base price, delivery time, data export and account deletion
- **Nothing underneath:** no CMS, no framework, no Composer, no npm. Copy the
  files, open the installer, done
- **Code to learn from:** every function is explained for beginners, and a
  [guide](docs/CODE_GUIDE.md) leads through the source code

### 3. What shopRex doesn't have

- **Extensions:** no plugin system and no marketplace for plugins and themes.
  You adapt the shop in its source code
- **Interfaces:** no REST or GraphQL API, no ready-made connection to ERP
  systems, marketplaces or shipping carriers
- **Payment providers** other than PayPal and Stripe
- **Exchange rates and VAT ID checks by themselves:** both are done by hand
- **Several warehouses**
- **Marketing:** no reminder of abandoned carts, no product
  recommendations, no gift cards
- **Subscriptions**
- **A page builder:** there is a text editor, but no clicking together of layouts
- **A security audit by outsiders** and experience with very large shops

## Features

**Storefront**
- Modern **Bootstrap 5** layout, **switchable from the back office** (Admin → Settings → 3 built-in themes: Default, Midnight/Dark, Ocean) — see [Frontend theme](#frontend-theme)
- **Six languages (English/German/French/Spanish/Dutch/Polish) out of the box, extensible to any language, and toggleable per-language from the back office** — a language switcher is available in the header whenever more than one language is enabled; see [Languages](#languages)
- Product listing with sorting (newest, price, name), **filters** (price, availability, options such as size and color) and **configurable pagination** (20/50/200/all, persisted per visitor) — see [Pagination](#pagination)
- Categories with **unlimited nesting** (category > subcategory > subcategory > ...), with breadcrumbs, a hover-dropdown nav, and an image and order of their own
- **Site search** across products and categories (`/search`): words in any order, plurals, umlauts, typos, SKUs with or without hyphens, option values — best matches first, with the same sorting and filters as the categories
- Product detail page with option selection (e.g. Size, Color) that shows price, stock, SKU and image of the chosen combination, stock-aware "Add to cart", a **multi-image gallery** (Bootstrap carousel + thumbnails) with a per-image caption, and **time-limited discount badges** with the date range shown — see [Discounts & availability windows](#discounts--availability-windows)
- **Configurable VAT** — all prices include tax, from the product list to the invoice; cart, checkout and invoice state the tax contained, per rate — see [VAT](#vat)
- Session-based shopping cart (add/update/remove, live stock checks) with a **"Continue Shopping" button** that returns to the last product you viewed
- Checkout with **PayPal**, **credit card**, Klarna, Amazon Pay, SEPA direct debit, EPS, Bancontact, iDEAL, Przelewy24 and TWINT (Stripe Checkout), **bank transfer**, invoice, cash on pickup or on delivery - see [Payments](#payments)
- **Country and currency** of the visitor, with the right taxes and shipping costs - see [Selling abroad](#selling-abroad)
- **Terms and conditions** that customers agree to, again when they change if you like
- **Newsletter** with double opt-in - see [Newsletter](#newsletter)
- A **PDF invoice** is generated at checkout, in the customer's language, with a VAT breakdown, emailed as an attachment, and stored in their account — see [Invoices](#invoices)
- **Digital products** — files to download after payment, without stock or shipping, with a link by email, and with **license keys** if you like — see [Digital products](#digital-products)
- **Coupon codes**, a **wishlist**, **reviews** by customers who received the product (shown after approval), and **"Order again"** — see [Coupons and reviews](#coupons-and-reviews)
- **Delivery time** and **base price** (per kg, litre, metre ...) on product, cart and checkout; the **parcel number** links to the carrier
- **Ready for search engines** — descriptions, canonical addresses, language links, structured data, `sitemap.xml`; reduced product images with `srcset`
- Order confirmation page + editable HTML emails for registration, password reset, and every order event — see [Email templates](#email-templates)
- Customer accounts (register/login/order history, own details, password, email address, several addresses) with **self-service data export and account deletion** — see [Data protection (GDPR)](#data-protection-gdpr)
- **Editable CMS pages** — Legal Notice, Privacy Policy, About Us, Copyright ship as editable seed content, plus you can add your own (`/page/{slug}`)
- **Accessible** — made for screen readers, keyboard and enlarged text, after WCAG 2.2 AA — see [Accessibility](#accessibility)
- **Editable main menu and footer submenu**, both nestable, both managed from the back office ([Menus](#menus))
- **Contact form** (rate-limited, honeypot field) with an admin inbox
- **Functional right of withdrawal (Widerrufsrecht)** — a customer can open an eligible order, or enter order number and email address without an account, and submit a self-service withdrawal request (which items, an optional reason), reviewed/approved from the back office; hygiene-flagged items and released downloads are excluded automatically
- **RMA / defect tickets** — report a problem with a specific order item under statutory or manufacturer warranty, with photo attachments; eligibility is computed from the product's configured warranty length and enforced server-side
- **Legal documents** downloadable per type/language (`/legal/{type}`) — cancellation policy, warranty terms, etc. — each either uploaded as a PDF or generated on the fly from typed text in the back office

**Command line** (`bin/shoprex`)
- **Every function of the shop in a terminal**, with JSON output for scripts — see [Command line](#command-line)

**Back office** (`/admin`)
- **Installer-driven setup** — no manual SQL import required, see below
- **Maintenance mode in two variants** with editable texts: completely closed, or closed for shopping while customers can still look after their orders; see [Maintenance](#maintenance)
- **Several shops in one installation** — own domain or subdirectory, customers, orders, pages, emails and settings each; shared products, stock and back office, and staff that only work for some of them; see [Several shops](#several-shops-domains-and-subdirectories)
- **Multiple admin accounts with roles** — Super Admin (full access), Manager (products, orders, content) and Customer service (requests and reviews), with optional **two-factor sign-in**; see [Admin roles](#admin-roles)
- **Test user accounts** for trial runs — orders placed under a test account use a simulated payment, never touch real stock counts, and are excluded from every financial report; see [Test users](#test-users)
- Product management (CRUD, duplicate, filters, options with **surcharges** and **stock, SKU and image per combination**, an image per option, **per-item discount + availability scheduling**, **net/gross price entry with live conversion**, per-product statutory/manufacturer warranty length + battery/hygiene flags) plus a dedicated **image manager**: upload several images at once (location and camera data are removed), caption each one, drag to reorder, pick the primary image, and **crop with Cropper.js** (set the crop box and output width/height; a cropped derivative is generated server-side with GD)
- **CSV export** of products, orders and bookings, and **product import** with a preview — see [CSV files](#csv-files)
- Category management (unlimited nesting, order, image, hiding, the same name in different places; old addresses of renamed categories and products are redirected)
- Inventory management (stock of every product and combination with search and filters, manual adjustments, movement log clearly flagging test-order entries, low-stock alerts)
- **Tax Rates** — multiple VAT rates with one marked default; toggle VAT on/off entirely — see [VAT](#vat)
- **Pages** — rich-text editor (SunEditor) with tables and an HTML view for the CMS pages above
- **Menus** — drag-to-reorder (SortableJS) management of the main nav and footer submenu, with custom-URL/category/page link types and nesting for dropdowns
- **Business customers**, switched on one by one: company accounts, customer groups, tier prices, prices without VAT, minimum quantities, quotes, e-invoices - see [Business customers](#business-customers)
- **Email Templates** — edit the shared header/footer and every email's subject/body, per language, with a token reference — see [Email templates](#email-templates)
- **Settings** — shop details, bank transfer details, default items-per-page, default language, VAT toggle, data-retention period, and the frontend theme switcher
- Financial management (revenue dashboard, revenue by month/payment method, transaction ledger, a **printable annual report** of all paid orders in a chosen year — real orders only) — Super Admin only
- Customer management (list, order history, block/unblock, create test users, **GDPR data export/erasure**) — Super Admin only
- **Order management** — status + payment status updates, customer notifications, invoice download/**resend by email**, test-order badges/filter, **manually create an order** (existing customer or guest, with server-recalculated price/tax/shipping/stock), and **edit an existing order's line items** (even an already-paid/invoiced one — the ledger and invoice both stay in sync, and an audit trail records every change) — all available to Manager and Super Admin. For several orders at once: set the status, print **delivery notes** or a **packing list**. **Cancelling an order** (never a real delete — it restocks every item and keeps the order row for accounting records) and **refunding** through PayPal/Stripe are reserved for Super Admin.
- **Contact Messages** — inbox for the storefront contact form, with status tracking — Super Admin and Customer service
- **Withdrawals** — review/approve/reject self-service withdrawal requests, with an optional customer notification email — Super Admin and Customer service
- **Defect reports** — review defect reports, record resolution notes, with an optional customer notification email — Super Admin and Customer service
- **Legal Documents** — manage the per-type/per-language documents linked above, upload a PDF or generate one from typed text — Super Admin only

## Requirements

- PHP 8.1+ with the `pdo_mysql`, `curl`, `gd` (image cropping), `iconv` and `mbstring` (PDF invoice text encoding) extensions - all bundled/enabled by default on most PHP installs
- MySQL 5.7+ / MariaDB 10.3+
- For emails: the sign-in details of an email account (SMTP), or a server where PHP's `mail()` works
- Apache with `mod_authz_core`/`mod_headers` for the `.htaccess` files this project ships with to take effect (see [Security](#security)) - on nginx, port their rules into your server block instead, since nginx doesn't read `.htaccess`

## Setup

1. **Run it locally** with PHP's built-in server from the project root:
   ```bash
   php -S localhost:8000
   ```
   For real hosting, point your web server's document root at this folder
   **or at a subdirectory of it** (e.g. `https://example.com/shopRex/`) - both
   work with no code changes, see [Several shops, domains and subdirectories](#several-shops-domains-and-subdirectories).
   Make sure `config/`, `lang/`, `sql/`, `src/`, `storage/`, `bin/`, and `tests/` are **not** web-accessible
   (or add a `.htaccess`/nginx rule blocking them) — everything the browser
   needs lives in the project root, `assets/`, `themes/`, and `uploads/`.

2. **Open the site in a browser.** Any page (storefront or admin) redirects
   to the installer, [install.php](install.php), on first run:
   1. **Requirements check** — PHP version, `pdo_mysql`/`curl` extensions, and that `config/` and `uploads/products/` are writable.
   2. **Site & database setup** — the **Site URL** field is prefilled by auto-detecting scheme+host+subdirectory from this very request (correct it if it's wrong, e.g. behind a reverse proxy - see [Several shops, domains and subdirectories](#several-shops-domains-and-subdirectories)); enter your database host, port, name, user, and password. The database is created if it doesn't already exist and the schema is imported automatically (with an optional demo-content checkbox). This writes `config/installed.php` — **not committed to git**, since it holds your DB password.
   3. **Administrator account** — enter the username, email, and password for the first admin. This account is created with the **Super Admin** role.

   Once an admin account exists, `install.php` permanently refuses to run
   again (even if visited directly) so it can't be used to wipe a live shop.
   If you ever need to reconfigure the database connection by hand, edit
   `config/installed.php` directly (or change the address under **Admin →
   Shops** without touching the database connection).

   Storefront: http://localhost:8000/index.php
   Admin: http://localhost:8000/admin/login

   **Reinstalling and keeping the data:** enter the same database. The
   installer stops, because there is already a shop in it, and offers
   "I am reinstalling this shop: keep its data". Once ticked, only
   `config/installed.php` is written; products, customers, orders, settings
   and administrator accounts stay as they are. Copy the old `uploads/`
   and `storage/` folders too (images, invoices, documents). Two different shops each need
   a database of their own. On the command line: `bin/shoprex install
   --keep-data`.

   Without a browser: `bin/shoprex install`, see [Command line](#command-line).

   *(Fully by hand: you can also skip the installer entirely by
   running `mysql -u root -p your_db < sql/schema.sql` yourself and setting
   the `SHOPREX_DB_*` environment variables — see
   `config/config.php`. You'll still need to insert your own `admin_users`
   row in that case.)*

## Several shops, domains and subdirectories

The program works at the root of a domain as well as in a subdirectory, e.g.
`https://example.com/shopRex`. The installer asks for the address; later it is
changed under **Admin → Shops**, where you also add further shops. They share
the folder of the program and the database. To visitors they are separate shops.

**1. Make the address lead to this folder** on the web server:

| New address | What to do |
|---|---|
| Another domain or subdomain | Give it the same document root. For HTTPS it needs a certificate. |
| A folder below an address that leads here already, e.g. `example.com/outlet` if `example.com` is a shop | Nothing |
| Any other folder | In Apache `Alias /outlet /path/to/shopRex`, or a symbolic link to this folder |

**2. Add it under Admin → Shops.** A new shop starts as a copy of another one:
settings, pages, menus, emails and shipping methods, and the same products if
you like. Then choose it at the top of the back office and check its settings,
legal pages and payment accounts.

| Each shop for itself | Shared by all shops |
|---|---|
| Name, design, languages, company details, payment and shipping methods | Products, categories, prices and **stock** |
| Customers, carts, orders, invoices, returns, messages, quotes, reviews | Tax rates, currency, customer groups, countries |
| Pages, menus, emails, coupons, newsletter, legal documents, maintenance | Number ranges, so no invoice number exists twice |

- **Products and categories**: tick in their form in which shops they are
  offered. Texts and prices are the same everywhere; for another price,
  duplicate the product.
- **Back office**: there is one, at the address of the main shop. At the top you
  choose one shop or all of them.
- **Staff**: under **Admin → Admin Accounts** a manager or customer service
  account can be limited to one or more shops. It then sees nothing of the others.
- **Visitors** have a separate account, cart and sign-in in every shop, even on
  the same domain.
- **Command line**: `shop:list`, `shop:create`, `shop:update` and `shop:delete`.
  With `--shop=<name>` any command works for one shop; without it, settings and
  pages are those of the main shop.

An address that begins with `https://` sends every plain HTTP request on to
HTTPS, see [Security](#security).

## Command line

Everything the shop can do is also available in a terminal:

```bash
bin/shoprex                       # all commands
bin/shoprex help product:create   # one command in detail

bin/shoprex product:create --name="T-Shirt" --sku=TS-1 --price=19.90 --price-mode=gross \
    --status=active --option "Size=S,M" --option "Colour=Red,Blue" --variant "S,Red=5"
bin/shoprex product:update TS-1 --price=17.90
bin/shoprex stock:adjust TS-1 10 --variant="M,Blue" --reason=restock
bin/shoprex order:list --status=pending --json
bin/shoprex order:update 42 --status=shipped --notify
bin/shoprex setting:set default_language de
```

| Group | For |
|---|---|
| `product:` `file:` `license:` `image:` `category:` `stock:` | Catalog, translations, options, images, license keys, stock |
| `order:` `quote:` `invoice:` `withdrawal:` `rma:` `finance:` | Orders (by hand or through the checkout), quotes, invoices, withdrawals, defects, annual report |
| `customer:` `group:` `contact:` `admin:` | Customers, customer groups including GDPR export/deletion, messages, back-office accounts |
| `page:` `menu:` `newsletter:` `legal:` `email:` | Pages, menus, newsletter, legal documents, email templates, test email and email log |
| `setting:` `maintenance:` `tax:` `shipping:` `numbering:` | Settings, opening and closing the shop, VAT, shipping methods, number ranges |
| `install` `doctor` `dashboard` `audit:` `error:` `cron:` `route:` | Setup, health check, key figures, audit log, error report, daily jobs, direct access to any page or form |

- **No login.** Whoever can run files in the project folder can read
  `config/installed.php` and thus the database anyway, so the command line
  always has full rights. Changes appear in Admin → Audit Log as
  `cli:<system user>`. The web server never serves `bin/`.
- **Same rules as the website.** Commands run through the same controllers as
  the pages, with the same checks, stock changes and emails.
- **Updates change only what you pass.** Everything else keeps its value.
- **For scripts:** `--json` prints data, errors go to standard error, and the
  exit code is 0 (done), 1 (failed) or 2 (wrong usage). Deleting and
  cancelling ask first; `--yes` skips the question and is required when
  nobody can answer. `--content=@page.html` reads a value from a file, `-`
  from standard input - use the latter for passwords, which would otherwise
  show up in the process list. A value that really starts with `@` is
  written with `@@`.
- **Run it as the web server's user** where files are written (images,
  invoices), otherwise the website may not be able to replace them later:
  `sudo -u www-data bin/shoprex ...`

Setup without a browser:

```bash
SHOPREX_INSTALL_DB_PASS=... SHOPREX_INSTALL_ADMIN_PASS=... bin/shoprex install \
    --db-name=shoprex --db-user=shoprex --url=https://shop.example.com \
    --admin-user=admin --admin-email=admin@example.com
```

## Security

- **CSRF**: every state-changing form/AJAX call is protected by a
  per-session token (`Core\Csrf`, plus a small self-contained
  `csrfField()`/`requireCsrf()`/`verifyCsrf()` copy inside `install.php`
  itself, which can't use the rest of the app's classes this early -
  both read/write the same session key). `verifyCsrf()` requires *both*
  the submitted and the session token to be non-empty before comparing -
  `hash_equals('', '')` returns `true` in PHP, so without that check a
  forged request with no token field could pass whenever the victim's
  session hadn't generated one yet. The session cookie itself is
  `HttpOnly`, `SameSite=Lax`, and `Secure` over HTTPS (`config/config.php`),
  and login/registration
  regenerate the session ID (`regenerateSession()`) to prevent fixation.
- **`.htaccess` hardening** (Apache only, see [Requirements](#requirements)):
  the project root sets `X-Frame-Options`, `X-Content-Type-Options`,
  `Referrer-Policy`, and a `Permissions-Policy` header, and blocks dotfiles;
  `config/`, `lang/`, `sql/`, `src/`, `bin/`, `tests/`, and `storage/` are fully
  denied from direct web access; `uploads/` blocks PHP execution (defense
  in depth against a malicious file upload); invoices in
  `storage/` only ever served through the access-checked
  `/order/{orderNumber}/invoice` route.
- **Force HTTPS**: whenever your shop's address (**Admin → Shops**)
  uses `https://`, every plain-HTTP request is 301-redirected to its HTTPS
  equivalent (`config/config.php`, aware of `X-Forwarded-Proto` behind a
  reverse proxy). Tied to the address's own scheme rather than always-on,
  so a `http://` address - local development, a not-yet-HTTPS staging site
  - is never forced and never redirect-loops. An equivalent, opt-in
  server-level version (commented out by default) is in the root
  `.htaccess` for anyone who'd rather Apache handle it before PHP runs.
- Passwords are hashed with `password_hash()`/`password_verify()`
  (bcrypt); prepared statements are used throughout.

This has not had a full professional security audit - review before
production use, especially file upload handling and admin access control.

## Admin roles

Defined in `Core\Auth\AdminAuth`:

| Role | Access |
|---|---|
| **Super Admin** | Everything: products, categories, inventory, pages, menus, orders (including cancelling one), finance, customers, settings, maintenance, shipping, and managing other admin accounts |
| **Manager** | Products, license keys, customer groups, quotes, coupons, reviews, categories, inventory, pages, menus, and the newsletter, plus **orders** (view, change status, manually create, and edit an order's line items — but not cancel or refund one) — no access to finance, customers, settings, shipping, countries and currencies, or admin accounts |
| **Customer service** | Sees orders without changing them, and handles withdrawals, warranty claims, contact messages and reviews |

Manage admin accounts under **Admin → Admin Accounts** (Super Admin only,
Admin → Admin Accounts): create additional accounts, assign a
role, disable/re-enable, reset passwords, or delete. The system always
keeps at least one active Super Admin — you can't delete, demote, or
disable the last one.

A manager or customer service account can be limited to certain shops, see
[Several shops](#several-shops-domains-and-subdirectories).

Everybody sets up **two-factor sign-in** and changes their own password under
their name at the bottom of the menu. Signing in then also takes a code from
an authenticator app, or one of ten backup codes. If somebody loses both, a
Super Admin switches it off in the admin accounts, or on the server
`bin/shoprex admin:update <name> --reset-two-factor`.

To add a new role, add a label to `AdminAuth::ROLES` and list which
sections/capabilities it grants access to in `AdminAuth::CAPABILITIES` in
that same file; update the `role` column's `ENUM` in `sql/schema.sql` (or
`ALTER TABLE admin_users MODIFY role ENUM(...)` on an existing database)
to match. Note that "orders" and "cancelling an order" are two separate
capabilities (`orders` / `orders_delete`) precisely so a role can be
given one without the other, as Manager is here.

## Frontend theme

**Admin → Settings** has two independent controls, both applying to every
visitor immediately:

### Layout (theme packages)

A layout is a whole alternate page structure, not just colors - e.g. the
built-in **Sidebar Filters** package moves the category tree into a
persistent left sidebar instead of the default top breadcrumb/chip row.
Packages live in `themes/<key>/` and are auto-discovered the same way
`lang/*.php` languages are - **to add one**, create a new
`themes/<key>/theme.json` (`{"name": "...", "description": "..."}`, for
other languages also `"translations": {"de": {"name": "...", ...}}`) and it
appears in Admin → Settings → Layout automatically, no code changes needed.
A package can override any of three template slots by dropping in a file
with the matching name:

| File | Overrides | Falls back to |
|---|---|---|
| `header.php` | Everything from `<html>` through the opening of `<main>` | `src/Views/storefront/theme/default/header.php` |
| `footer.php` | Everything from the close of `<main>` onward | `src/Views/storefront/theme/default/footer.php` |
| `home.php` | The product-listing content (home, category, and in-category-search views) | `src/Views/storefront/theme/default/home.php` |

A package only needs to provide the files it actually changes - the
built-in **Default** package provides none at all (proving the fallback is
transparent), and **Sidebar Filters** only overrides `home.php` plus its own
`style.css` (loaded after `assets/css/style.css`, so it can add layout CSS
or override further without touching the core stylesheet). Note that a
package's *templates* live under `src/Views/storefront/theme/<key>/`
(blocked from direct web access), while its *manifest and static asset*
(`theme.json`, `style.css`) stay in `themes/<key>/` (web-servable) - see
[claude_architecture.md](claude_architecture.md). The resolver is `Core\ThemeManager::resolve()`,
called from `Core\Renderer::render()`/`renderSlot()`; every storefront
controller renders through one of those instead of requiring a header
file directly. This intentionally does **not** include an in-browser
"upload a theme .zip" flow - that would let anyone with admin access upload
and run arbitrary PHP on the server; adding one later is a separate,
security-reviewed change.

### Color accent

Recolors buttons, links, badges, and the navbar within whichever Layout is
active. Three ship out of the box (`src/Support/ColorThemes.php`): **Default** (light), **Midnight** (dark, using
Bootstrap 5.3's native `data-bs-theme="dark"` color mode), and **Ocean**
(light, teal accent). Bootstrap is included ready-made rather than built
from Sass, so component colors are compiled into fixed values instead of
runtime CSS variables — each theme sets a `--shop-accent` custom property
that `assets/css/style.css` uses to recolor the specific Bootstrap classes
this project actually renders (buttons, links, badges, form checks, etc.).
To add one: add a line to that file with a
`bs_theme` (`light`/`dark`), an `accent` hex color, and a `navbar_bg` hex
color — no CSS changes needed unless you want to recolor something beyond
what's already listed in `style.css`.

## Languages

Ships in English, German, French, Spanish, Dutch and Polish across **both** the storefront
and the back office, and is built to take more languages without code
changes to every page:

- `lang/en.php`, `de.php`, `fr.php`, `es.php`, `nl.php` and `pl.php` each return a flat
  `'namespace.key' => 'string'` array (more than 1,900 keys, the same ones in every
  file); `__('key', ['token' => $value])` (`Services\I18n::t()`) looks up
  the current language, falls back to English for anything missing, and
  does `{token}` substitution.
- **Add a language** by dropping a new `lang/xx.php` file with the
  same keys (a `_meta_name` entry sets its display name, e.g. `'Italiano'`)
  - it's auto-detected everywhere a language picker appears, no other
    changes needed. **Admin → Settings → Languages** shows this same
    how-to directly in the back office too.
- **Enable/disable individual languages** from **Admin → Settings →
  Languages** without deleting the underlying file - a language stays
  discovered (still usable for, e.g., formatting an existing order/customer
  that captured it before being disabled) but disappears from every
  switcher, `?lang=`, and the per-language tabs in Pages/Email
  Templates/Categories/Products the moment it's unchecked
  (`Services\I18n::enabledLanguages()`, vs. `::availableLanguages()` for
  "every file that exists"). **Enabling just
  one language removes language-switching UI entirely** - the picker only
  ever renders when more than one is enabled. At least one language always
  stays enabled; saving with none checked re-enables all of them rather
  than locking the site out.
- Visitors and admins can **switch language at any time** via the picker in
  the navbar (storefront) or sidebar (admin) - `?lang=xx` persists to
  `$_SESSION['language']` for the rest of the visit (`getCurrentLanguage()`/
  `languageSwitchUrl()`). Until they pick one, **Admin → Settings → Language**
  sets the default (`default_language`), which must itself be an enabled
  language. Changing it swaps the names of products, categories, menu
  items, shipping methods and tax rates with their translations. The
  installer, itself in every language of `lang/`, asks for it too
  (`bin/shoprex install --language=de`).
- Dates are formatted per-language too (`formatLocalDate()`: `Aug 25, 2026` /
  `25.08.2026` / `25 août 2026`) - PHP's `date()` isn't locale-aware, so a
  language wanting spelled-out (non-English) month names needs its names
  listed by hand there, same as French's; a numeric style like German's
  needs no such list at all. Worth knowing if you add a language of your
  own and its dates come out looking English.
- **Scope note**: this covers the UI chrome (navigation, labels, buttons,
  messages, emails, invoices) in all enabled languages. **Product name, short
  description, description, and option group/value labels** (e.g. "Size" /
  "S, M, L") are translatable too - **Admin → Products → edit** has a
  language tab per available language; a language left blank falls back to
  the product's base/default-language text, per field. Under the hood, the
  `products`/`product_options`/`product_option_values` rows keep holding
  only the default-language content exactly as before; every other
  language lives in a separate `product_translations` /
  `product_option_translations` / `product_option_value_translations` row
  (`Services\TranslationOverlay` overlays the visitor's language onto
  those base rows at display time).
  Search and sorting by name (`Services\ProductListing`) use the translated
  text too. **Category names** and their `intro_text` are translated the
  same way in Admin → Categories. CMS pages (`pages` table) remain
  structured differently again: one whole row per language - see
  Admin → Pages.

## Accessibility

Shop, back office and installer follow the Web Content Accessibility
Guidelines (WCAG) 2.2, level AA. In practice: every function works with the
keyboard, including sorting and cropping; fields, buttons, images and tables
have names; errors lead to their field; colors have enough contrast in all
three color themes; text can be enlarged to 400 %.

What depends on you:

- **Describe your product images** (Product → Images). Screen readers read
  the text out.
- Use headings and lists from the editor in your pages, and links that say
  where they lead.
- New shops have a page "Accessibility" in the footer. **It is a template**:
  check it, complete it, or hide the menu item. In the EU, the European
  Accessibility Act may require such information and an accessible shop.

Known limits: PDF files (invoices, annual report) are not tagged for screen
readers; the page of an order has the same information. The shop was checked
with automatic tests, in a browser and with the keyboard, but not by an
independent expert and not with every screen reader.

## Menus

**Admin → Menus** manages two independent, nestable menus:
- **Main Menu** — rendered as the navbar in the active theme package's `header.php`, with dropdowns for any item that has children.
- **Footer Menu** — rendered as a link list in the active theme package's `footer.php`.

Each item is a **Custom URL**, a **Category** (links to `/category/{slug}`,
including that category's subcategory products), or a **Page** (links to
`/page/{slug}`). Reorder items by dragging the &#10021; handle
(saved right away via `POST /admin/menus/reorder`) — dragging only reorders
siblings, it can never accidentally move an item under a different parent.
Nesting depth is unlimited, same as categories.

## Maintenance

**Admin → Maintenance** (Super Admin only) closes the shop for visitors:

| State | Visitors | Signed-in customers |
|---|---|---|
| **Shop is open** | everything | everything |
| **Closed, customers can sign in** | maintenance page, sign-in, password reset, contact form, pages, legal documents | additionally: order history, order details, paying an open order, invoices, withdrawal, reporting a problem, data export |
| **Completely closed** | maintenance page only | maintenance page only |

- Heading and text can be edited for both variants in every enabled language.
  They are plain text; an empty field brings back the standard text.
- The back office always works, and every page of it shows a reminder while
  the shop is closed. Admins see the closed shop like everyone else. If you
  can't sign in: `bin/shoprex maintenance:set off`.
- Carts are kept. New accounts and deleting an account wait until the shop is
  open again.
- Whoever was paying at PayPal or Stripe when the shop closed still gets the
  payment booked on return, in both variants.
- Closed pages answer with status 503 and `Retry-After`, so that search
  engines come back later. Images and style sheets stay reachable, and the
  daily jobs keep running.
- "Completely closed" also closes the legal notice. If you need one at all
  times, put the details into the text.

## Test users

**Admin → Customers** has a "Create Test User" form (username/email/password
you choose) that creates a customer account with `is_test_account = 1`.
Whoever logs into the storefront with that account sees a persistent
**TEST MODE** banner, and every order they place while logged in:

- uses `Payment\TestGateway`, which makes **no network call to PayPal/Stripe/anywhere**
  and immediately marks the order paid (simulated) - no real money ever moves,
  regardless of which payment method they pick at checkout;
- is still recorded in `inventory_log` (so the trial run is visible and
  auditable in **Admin → Inventory**) but **never decrements real stock** -
  the matching `UPDATE products SET stock_quantity = ...` is skipped entirely;
- is tagged `orders.is_test_order = 1` and, as a result, is **excluded from
  every financial figure**: the finance dashboard's revenue/refund/average-order
  totals and monthly/payment-method breakdowns, the dashboard's revenue and
  order-count cards, and the transaction ledger (test orders never get a
  `transactions` row written for them in the first place).

Test orders still show up in **Admin → Orders** and on the dashboard's
"Recent Orders" (both filterable, both marked with a `TEST` badge) so you can
actually review the trial run - they're just excluded from the numbers that
represent real business activity. Delete a test account (and stop using it)
from **Admin → Customers → [account] → Delete Test User**.

## Pagination

The frontend product grid (home page/category browsing, and the product
results on `/search`) offers **20 / 50 / 200 / Show all** items per page. Once a
visitor picks one, it's written to `$_SESSION['per_page']` and applies to
every listing for the rest of their visit - no need to repeat it in the URL.
Until they pick one, the site uses the default configured in **Admin →
Settings → Product Listings** (`items_per_page_default`, ships as `20`).
Bootstrap pagination controls (`renderPagination()` in
`src/view-helpers.php`, delegating to `Support\Pagination`) appear
whenever there's more than one page.

## Discounts & availability windows

Each product (**Admin → Products → edit → Discount / Availability Window**
fieldsets) can independently have:

- **A discount** - percentage or fixed amount off, optionally bounded by a
  start and/or end date/time. While active it renders as a badge (e.g. "20%
  off" or "Save €3.00") next to the price on both the product grid and the
  product page, with an "Offer valid ..." / "Offer ends ..." line whenever a
  date bound is set (`formatDiscountDateRange()` in `src/view-helpers.php`).
  Sorting by price on the product grid uses the currently-discounted price.
- **An availability window** - `available_from`/`available_until`. Outside
  that window the product is fully hidden: absent from listings/search *and*
  its direct URL 404s, exactly as if it didn't exist
  (`isProductCurrentlyAvailable()`). Use this to schedule a product to go
  live or expire on a specific date without touching its `status`.

## Coupons and reviews

**Admin → Coupons**: per cent, an amount including tax, or free shipping,
optionally with a period, a minimum value, a total number of uses, and once
per customer. The discount is spread over the lines in proportion and each
line's tax is worked out from what remains, so invoice and bookings add up
also with several tax rates. Cancelled orders give the use back.

**Admin → Reviews**: customers can review a product once an order of it has
been shipped, and change their review later. Nothing appears before somebody
has approved it, and the product page says how reviews are checked. Reviews
can be switched off in the settings.

## Digital products

Tick "Digital product" in the product form and choose one or more files right
below, also while creating the product. Replace and delete them later under
"Manage files". Stock, weight and delivery time then don't apply; a cart
with goods as well pays shipping for the goods only. Without a file the
product can't be bought.

- **Release:** as soon as the order is paid, however it was paid, or when you
  set it to shipped or completed yourself (e.g. for customers who pay on
  invoice). The customer gets an email with a secret link, which works without
  an account; the files are also on the page of the order. An order with
  nothing but downloads is completed by itself.
- **Limits:** 10 downloads per file and 365 days by default (**Admin →
  Settings**, 0 = no limit), shown on the product page. On the page of an
  order you see what has been downloaded, and can send the link again or renew
  it; renewing makes the old link invalid. Cancelling or refunding an order in
  full blocks its downloads.
- **Right of withdrawal:** at the checkout the customer has to agree that the
  download is provided at once and that this ends the right of withdrawal. The
  time is stored and confirmed in the email. Orders you enter by hand have no
  such consent, so they can still be withdrawn from.
- **Files** are in `storage/downloads/` and never reachable directly. Big ones
  can be put into `storage/incoming/` by FTP and then chosen in the back
  office, or added with `bin/shoprex file:add`. Replacing a file gives the new
  version to earlier buyers too.

**License keys** are switched on in **Admin → Settings → More functions**, and
then chosen for each digital product. Every piece sold gets a key of its own:

| Where the key comes from | What happens |
|---|---|
| Your own keys, from a stock | Enter them one per line, with the product or under **Admin → License Keys**. Once paid, the customer gets one. No more can be sold than there are. |
| Made by you for each order | For keys from a program of your own. Once paid, the customer can download the files at once and reads that the key follows. The order waits on the dashboard; enter the key on its page, and the shop emails it. |
| Made up by the shop | Random keys like `K7PQM-2XH4D-9RTWA-BC6EF`. The shop has no service at which your program could check them. |

The customer finds the keys in the email, on the page of the order and behind the
download link. A key that was given out is never sold again, not even after a
cancellation.

Not included: streaming. Digital products for consumers in other EU countries can
need the tax rate of their country, see [Selling abroad](#selling-abroad); please
ask your tax adviser.

## CSV files

Products, orders (lists, one line per article) and bookings (**Finance**) can
be saved as CSV. In English the files use commas and points, in all other
languages semicolons and decimal commas; spreadsheets open either directly.

**Admin → Products → CSV import** reads the exported format again. Products
are recognised by `sku`; columns missing in the file stay as they are, and
lines with errors are left out. The preview lists every change before anything
is written. New products without a `tax_rate` column get the default rate.
Options, and the stock of products with options, aren't part of it.

## VAT

**Admin → Settings → VAT** toggles tax on/off for the whole shop
(`vat_enabled`). **Admin → Tax Rates** manages any number of rates (e.g.
"Standard 19%", "Reduced 7%"), one marked default for new products.

- **Product pricing** (Admin → Products → edit → Price & VAT): choose a tax
  rate and enter the price as **either net or gross** - a live JS hint
  shows the other figure as you type, and the server independently
  recomputes and stores the canonical **net** price (never trusts the
  client-side conversion). `products.price_entry_mode` remembers which one
  you last typed into, so the form shows it back the same way next time.
- **Frontend display**: product listings and the product page always show
  the **gross** (tax-included) price (`getGrossPrice()` in
  `src/view-helpers.php`, delegating to `Services\TaxCalculator`), with a
  "Prices include VAT" note.
- **Cart, checkout, orders, emails and invoice** use the same gross prices
  and state the VAT **contained** in the total, one line per rate. Shipping is
  taxed like the goods: with two rates it is split in proportion to their
  value. The net price is stored with four decimals, so that every gross
  price can be met exactly.
- Each `order_items` row captures its `tax_rate_percent`/`tax_amount` at
  checkout time, so historical orders/invoices stay correct even if you
  later edit or delete a tax rate.
- Turning VAT off: prices are shown and charged exactly as entered
  everywhere, no tax added or broken out anywhere.

## Payments

Gateway integration points live in `src/Payment/` (`PayPalGateway.php`/`StripeGateway.php`/`BankTransferGateway.php`/`InvoiceGateway.php`/`TestGateway.php`, behind the shared `PaymentGateway` interface):

- **PayPal** — real Orders v2 REST calls (sandbox by default). Configure
  `PAYPAL_CLIENT_ID`/`PAYPAL_CLIENT_SECRET`/`PAYPAL_MODE` either in
  **Admin → Settings → Payment** (takes priority, stored in the `settings`
  table) or as `config/config.php` constants / `SHOPREX_PAYPAL_*` env vars
  (the fallback default for an unconfigured install). Without valid
  credentials the order is still created and marked "pending" so the rest
  of the flow keeps working for local testing.
- **Credit card** — Stripe Checkout Sessions (test mode by default). Same
  admin-settings-overrides-constants pattern for
  `STRIPE_SECRET_KEY`/`STRIPE_PUBLISHABLE_KEY`. Same pending-order fallback
  applies without real keys.
- **Other methods through Stripe** — Klarna, Amazon Pay, SEPA direct debit, EPS,
  Bancontact, iDEAL, Przelewy24 and TWINT, each with a switch in the settings and
  off at first. They must be switched on in your Stripe account too. Apple Pay and
  Google Pay belong to the credit card. A direct debit takes days; until then the
  order says that the bank is working on it.
- **Cash on pickup** and **cash on delivery** — without a provider, with an
  optional fee. The first one appears with shipping methods marked as pickup, the
  second one with all others.
- **Bank transfer** — no external API. The order is created as "pending",
  the customer is emailed your bank details (**Admin → Settings → Shop
  Details**), and an admin marks the order "paid" in **Admin → Orders** once
  the transfer arrives.

**Notifications (webhooks):** enter the addresses shown under **Admin →
Settings → Payment** at PayPal and Stripe. A payment then counts at once, even
if the customer closes the browser before returning. The shop trusts nothing
in the message: it only takes it as a reason to ask the provider. Without
webhooks `order:check-payments` (see below) does the same on a schedule.

**Refunds:** on the order page (Super Admin), in full or in part, or while
cancelling. If a provider's answer got lost, the refund is marked as open and
blocks further ones until you have looked it up there and settled it.

## Selling abroad

Off at first, under **Admin → Countries & Currencies** (Super Admin):

- **Main country** of the shop and the **countries it delivers to**, each taxed
  like the main country, with tax rates of its own, or tax-free as an export.
- **Prices abroad** either stay the same including tax, or the tax of the country
  is added to the net price.
- **Currencies** with an exchange rate you maintain. The order keeps its tax,
  currency and rate, and the books stay in the shop's own currency.
- **Shipping costs** per method by weight (**Admin → Shipping**), with a list of
  countries and an extra charge for each. Nothing can be ordered to a country that
  no method delivers to.

Companies in other EU countries buy tax-free once you have checked their VAT ID.
Which taxes apply, from which turnover and where to report them, is a question for
your tax adviser.

## Business customers

Each part has its own switch in **Admin → Settings → Business customers**, all off
at first:

- **Company accounts:** customers register with company, VAT ID and a reference for
  invoices. A Super Admin approves or declines them on the customer's page, and the
  customer gets an email. Business prices only apply after that.
- **Customer groups** with a discount (**Admin → Customer Groups**).
- **Tier prices**, for everybody or one group, in the product form.
- **Prices without VAT** for groups that want them; the VAT is added in the cart.
- **Minimum quantities**, packaging units and a minimum order value.
- **Quotes:** customers ask for a price for their cart. Name one under **Admin →
  Quotes**, and the customer orders at it.
- **E-invoices**, see [Invoices](#invoices).

## Newsletter

Switched on in **Admin → Settings → More functions**. Then people can
subscribe at the bottom of every page, when registering and in their account. They
have to tick a box to agree, which is never ticked beforehand, and then confirm with
the link in an email; addresses nobody confirms are deleted after 7 days.

Customers unsubscribe with the link in every newsletter, without signing in, or under
**My Account → My details**. That works even while the newsletter is switched off;
nothing is sent then. If a customer changes the email address of the account, the
newsletter goes to the new one.

Write newsletters under **Admin → Newsletter**, for all subscribers or one
language, send one to yourself first, then to everybody. They go out bit by bit
with `cron:mails` or the button on the dashboard. The link to
unsubscribe is added even if the email template has none, and also works as the button
some mail programs show. Who unsubscribes is deleted from the list.

## Email templates

Enter the SMTP server of your email provider under **Admin → Settings →
Sending Email** (or `bin/shoprex setting:set smtp_host ...`) and send yourself
a test email there. With another server, the password has to be entered again.
Alternatively set `SHOPREX_SMTP_HOST`, `_PORT`, `_ENCRYPTION` (`tls`, `ssl` or
`none`), `_USER` and `_PASS` in the environment. Without any server, PHP's
`mail()` is used.

`Services\Mailer` sends with the included PHPMailer. Every send attempt is
logged to the `email_log` table, and the dashboard shows how many failed in the
last 7 days. An email that can't be sent never stops an order or a
registration. Emails have an HTML and a plain-text version; the sender is
`SHOPREX_MAIL_FROM` or, if that isn't set, the shop email from **Admin →
Settings**.

Every email is `{{_header}}` + a template's body + `{{_footer}}`, all
editable per-language in **Admin → Email Templates**
(Admin → Email Templates) with a `{{token}}`
reference shown while editing each one:

| Template | Sent when |
|---|---|
| `_header` / `_footer` | Wraps every email below (shared branding) |
| `order_confirmation` | An order is placed (checkout) - includes the itemized order table (auto-generated, not part of the editable body) the invoice PDF as an attachment, and the shop's pages "Terms & Conditions" and "Right of Withdrawal" |
| `order_notify_shop` | An order is placed - to the shop, with a link to it and the customer as reply address |
| `order_status_update` | Admin → Orders → an admin ticks "Email the customer" while changing status |
| `registration_welcome` | A customer registers |
| `password_reset` | Forgot-password request (`/forgot-password` / `/reset-password`) |
| `invoice_resend` | Admin → Orders → resend the invoice |
| `payment_problem_notify_shop` | Money arrived for a cancelled order, twice or with the wrong amount - to the shop |
| `download_ready` | The downloads of an order are released, or the link is sent again |
| `license_keys` | License keys are given to an order after its downloads |
| `terms_changed` | The terms and conditions change, if you want that email |
| `newsletter_confirm` / `newsletter` | Somebody subscribes / a newsletter is sent |
| `company_request_notify_shop` / `company_approved` / `company_rejected` | A company registers - to the shop / your decision - to the customer |
| `quote_request_notify_shop` / `quote_offered` / `quote_rejected` | A customer asks for a quote - to the shop / your answer - to the customer |
| `payment_reminder` | A payment reminder, by hand or by the daily job |
| `contact_form_notify_shop` / `contact_form_confirmation` | The contact form is submitted - to the shop / to the sender |
| `withdrawal_request_received` / `withdrawal_request_notify_shop` | A withdrawal is submitted - to the customer / to the shop |
| `withdrawal_request_approved` / `withdrawal_request_rejected` | Admin → Withdrawals → decision with "Email the customer" ticked |
| `rma_ticket_received` / `rma_ticket_notify_shop` | A defect is reported - to the customer / to the shop |
| `rma_ticket_status_update` | Admin → Defect reports → status change with "Email the customer" ticked |
| `account_deletion_warning` | The GDPR inactivity cleanup, 3 months before a dormant account is erased - see [Data protection (GDPR)](#data-protection-gdpr) |

A language with no override for a given key falls back to the English
version (`Mailer::getTemplate()`), so you only need to translate what
you've customized.

## Invoices

A PDF invoice is generated at checkout (`InvoiceGenerator::generateForOrder()`,
called from `Services\CheckoutService::placeOrder()` right after the order
is created) in the order's language, and:

- **emailed** as an attachment on the order confirmation email;
- **stored** under `storage/invoices/` (never web-accessible directly -
  see [Security](#security)) and recorded in the `invoices` table;
- **downloadable** by the customer from their order history
  (`/account`) and by any admin from
  Admin → Orders, both via
  `/order/{orderNumber}/invoice`, which checks the requester
  owns the order or is an admin before streaming the file.

The invoice itself - shop name, invoice/order number, billing address, an
itemized table, and a VAT breakdown grouped by rate when applicable - is
rendered with `Services\SimplePdf`, a thin layer over the included tFPDF with an
embedded font.

**E-invoices** (**Admin → Settings → Business customers**, off at first): the
invoice of a company is then a PDF/A-3 file with its data as XML inside (ZUGFeRD /
Factur-X, profile EN 16931). If the customer's reference for invoices is a
Leitweg-ID, as German authorities have it, there is an XRechnung file as well, in
the email and at `/order/{orderNumber}/invoice.xml`. The settings name what is
still missing, like the address of the shop or an IBAN. The files are made after
the standard and checked by the shop's own tests, but not with the official
validator; try one with your recipient first.

## Data protection (GDPR)

- **Export**: any customer can download everything shopRex holds on them
  (profile, addresses, full order history, license keys, quotes, newsletter, wishlist, reviews) as JSON from **My Account →
  Export My Data** (`/account/export`); an admin can
  do the same for any customer from **Admin → Customers → [customer] →
  Export Data** (Admin → Customers → Export Data).
  Both call the same `Services\GdprService::exportData()`.
- **Deletion ("right to erasure")**: customers can delete their own account
  (password re-entry required, `/account/delete`);
  admins can delete any customer's from **Admin → Customers → [customer] →
  Delete Account (GDPR)**. Both call `Services\GdprService::deleteCustomer()`, which
  hard-deletes the `customers` row (with their addresses, wishlist and reviews) but
  **keeps their orders** with `shipping_name`/address/notes scrubbed - a
  reading of GDPR Art. 17(3)(b), which exempts data needed for a legal
  retention obligation (accounting/tax records). Invoice PDFs already
  generated are **not** retroactively redacted (adjust
  `Services\GdprService::deleteCustomer()` if your jurisdiction's
  retention rules differ from this default).
- **Automated inactivity deletion**: **Admin → Settings → Data Retention**
  sets how many months of inactivity trigger deletion (default 24).
  3 months before that threshold, a customer is emailed a warning
  (`account_deletion_warning` template) - logging in at any point cancels
  it. `Services\GdprService::runInactivityCleanup()` does both steps; run it daily via cron:
  ```bash
  0 3 * * * php /path/to/shopRex/bin/shoprex cron:gdpr
  ```
  Admins can also
  trigger it on demand from **Admin → Settings → Run Cleanup Now**. Test
  accounts (`is_test_account`) are never touched by any of this.
- **Automated payment reminders**: **Admin → Settings → Payment Reminders**
  sets how many days an order can go unpaid before it's eligible for a
  reminder email, plus a toggle for whether that reminder is sent
  automatically or only ever by hand. Only applies to bank transfer /
  pay-on-invoice orders (PayPal/card orders settle via a gateway
  callback). `Services\PaymentReminderService::runAutomaticReminders()`
  is the automatic side (safe to run daily regardless of the toggle, since the
  service itself no-ops when it's off):
  ```bash
  0 4 * * * php /path/to/shopRex/bin/shoprex cron:reminders
  ```
  Online payments have a job of their own: it asks PayPal/Stripe about open
  payments, in case a customer closed the browser right after paying:
  ```bash
  */15 * * * * php /path/to/shopRex/bin/shoprex order:check-payments
  ```
  Emails to many people, such as newsletters or new terms and conditions, are sent
  bit by bit. Without this job there is a button on the dashboard:
  ```bash
  */10 * * * * php /path/to/shopRex/bin/shoprex cron:mails
  ```
  Same HTTP-blocked/CLI-only posture as the GDPR cleanup script above. A
  manager or admin can also send one manually at any time from an order's
  own detail page's **Send Payment Reminder** button, regardless of the
  automatic-send setting - one reminder is sent per order either way (a
  second manual send is still always allowed). Test orders
  (`is_test_order`) are never touched by any of this.

- **Working side by side:** if somebody else changed a record while you had its
  form open, the shop asks before it overwrites the change. Double clicks count
  once. If a payment arrives for a cancelled order, twice or with the wrong
  amount, the dashboard says so and the shop gets an email.
- **Audit log of staff** (**Admin → Audit Log**, Super Admin only): which
  account did what and when, on which record, and whether it worked; also
  exports and attempts to open something not allowed. It records staff only,
  not visitors, failed sign-ins or customers' actions, and no form contents,
  IP addresses or customer names (a customer appears as a number). Entries are
  deleted after 90 days, adjustable from 1 to 365 under **Data Retention**;
  this happens by itself while the back office is used, and with `cron:gdpr`.
  Everybody with an account is told about it on **My account**. If you have
  employees, mention the log in your privacy information for them; where there
  is a works council, it may have a say.

- **Email log**: recipient, subject and result of every email, to find out why
  one didn't arrive (`bin/shoprex email:log`). Entries are deleted after 90
  days, adjustable from 7 to 365, and earlier when the customer is deleted.

## When something goes wrong

**Admin → Error Log** (Super Admin) collects everything that fails in the shop:
errors with their place in the source code, what PayPal or Stripe answered, emails
that were not sent, and the versions and settings one needs to understand them. Read
the report, download it, attach it to an email and send it to whoever looks after the
shop; `bin/shoprex error:report --output=report.txt` does the same. Add what you were
doing when it happened. Wrong results without an error, for example an e-invoice that
the recipient refuses, are not in there: describe those.

- **Data protection:** names, addresses, emails, IP addresses, bank details, order
  numbers, form contents, passwords and keys are taken out before anything is saved,
  here and in the log of the web server. This works with patterns, so read the report
  before you send it.
- Entries are deleted after 30 days, and there is a button to empty the log.
- If the back office doesn't open any more, send the file `storage/logs/errors.log`.
  The web server needs write access to that folder; `bin/shoprex doctor` checks it.

## External libraries

All included in `assets/vendor/` and `src/vendor/`, each with its license - no
Composer/npm build step, and no requests to other servers: Bootstrap, Bootstrap
Icons, Cropper.js, SortableJS, SunEditor, PHPMailer, tFPDF and the DejaVu font.
[docs/LIBRARIES.md](docs/LIBRARIES.md) lists versions, licenses and sources,
and how to update one.

## Project structure

Router-based, not one-physical-file-per-page — see [claude_architecture.md](claude_architecture.md)'s
"Architecture" section for the full breakdown (namespaces, class
responsibilities, why `install.php` is the one file that can't go
through `src/`).

```
install.php           First-run setup wizard (see Setup above) - runs standalone, outside src/,
                       with its own small copies of e()/CSRF; shares src/Services/Installer.php with bin/shoprex
config/                DB + site configuration; installed.php is generated, not committed
lang/en.php, de.php, ...      Translation strings (add a language: drop a new xx.php here)
bin/shoprex            The command line (see Command line) - blocked from web access
src/                   The OOP application - blocked from direct web access (src/.htaccess);
                       reached only through index.php
src/bootstrap.php       Configuration + autoloader + container
src/container.php       Builds the DI Container, binds every Core/Service/Payment class
src/view-helpers.php    Global helper functions (e()/__()/formatPrice()/...) every view calls
src/routes/web.php, admin.php   Route tables - add a page here, one line
src/Core/               Router, Route, Request, Response, Renderer, ThemeManager, Container,
                       Model, Controller/AdminController, Csrf, FlashBag, Session, Auth/*
src/Models/             Product, Category, Cart, Order, Customer, ShippingMethod, TaxRate,
                       MenuItem, Page, CustomerRequest (abstract) + WithdrawalRequest/RmaTicket,
                       ContactMessage, LegalDocument, ...
src/Services/           CategoryTreeService, MenuTreeService, TaxCalculator, DiscountCalculator,
                       TranslationOverlay, CheckoutService, InvoiceGenerator,
                       SimplePdf, Mailer, ImageProcessor, GdprService, RateLimiter,
                       SettingsRepository, I18n, ...
src/Payment/            PaymentGateway/CapturableGateway interfaces + PayPal/CreditCard/
                       BankTransfer/Invoice/Test implementations
src/Controllers/Storefront/, src/Controllers/Admin/   One controller class per page/section
src/Views/storefront/, src/Views/admin/               One view file per page
src/Views/storefront/theme/<key>/   Theme package templates (see Frontend theme below)
src/Cli/                The command line: Application, Input/Output, Kernel (runs requests
                       through the normal controllers), Commands/ (one class per topic)
src/Support/            Presentation-only static renderers (Pagination, menu tree renderers, ...)
assets/                CSS/JS/images; assets/vendor/ holds the libraries
themes/                 Installable layout packages (see Frontend theme below) - themes/default/,
                       themes/sidebar/, and any you add; each is a theme.json + style.css (the
                       PHP templates themselves live under src/Views/storefront/theme/<key>/)
tests/cli.php          End-to-end test in a temporary copy with its own database
tests/accessibility.php  Names, headings, groups and contrast for screen readers and keyboard
tests/business.php     Payment methods, countries, currencies, business customers, e-invoices, newsletter, license keys
tests/catalog.php      Search, filters, categories, options, images and lists over HTTP
tests/parallel.php     Several people at the same moment, double clicks
tests/phpdoc.php       Every function described? (needs no database)
tests/web.php          The same over HTTP: sessions, permissions, checkout, payment, all emails (needs Mailpit)
uploads/products/      Uploaded product images (originals, cropped versions, and smaller copies in thumbs/)
storage/invoices/      Generated invoice PDFs (never web-accessible, see Security)
storage/legal_documents/   Uploaded/generated legal document PDFs
storage/rma/            Photos attached to defect reports
storage/downloads/      Files of digital products
storage/logs/           What went wrong, for Admin → Error Log
storage/incoming/       Put big files for digital products here by FTP
sql/schema.sql         Database structure + default settings/pages/menu/tax rates/email templates/
                       a default shipping method
sql/seed_demo.sql      Optional demo categories/products/menu links (installer checkbox)
```

## Load test

Up to 1,000 visitors at the same time, every tenth visit with an order, on a
two-core server: see [docs/LOAD_TEST.md](docs/LOAD_TEST.md) for the numbers,
the server settings and the limits of the test.

## Notes / known simplifications

- CSRF protection, password hashing (`password_hash`/`password_verify`),
  and prepared statements are used throughout, but this has not had a full
  security audit — review before taking it to production, especially file
  upload handling, the admin panel's access controls, and locking down
  `install.php` (it self-locks once an admin exists, but consider removing
  it entirely after setup).
- CMS page content (`Controllers\Storefront\PageController`) and the
  storefront's rendering of it is **trusted HTML**, not escaped — same
  model as most CMSes (WordPress post/page content, etc.). Anyone who can
  edit Pages (Super Admin or Manager) can inject arbitrary markup/scripts
  into the storefront; treat "who can edit pages" as equivalent to "who
  can edit the site's code."
- Image cropping (`Services\ImageProcessor`) requires the PHP `gd`
  extension; without it, uploads still work but the Crop button will show
  an error instead of generating a cropped derivative.
- "Crop" produces one derivative per image (replacing the previous one on
  re-crop). The smaller copies in `uploads/products/thumbs/` are made from it
  when first needed; the folder can be emptied at any time.
- Test-order detection requires being **logged in** as the test account -
  there's no such thing as a "test guest checkout" (an account is what
  Admin → Customers creates, and `is_test_account` lives on that row).
- The discounted-price formula is intentionally duplicated once in SQL
  (`Services\ProductListing`, for sorting/filtering) and once in PHP (`Services\DiscountCalculator`,
  used both by the `getActiveDiscount()` view-helper shim for display and
  directly by `Models\Cart` for the authoritative price at add-to-cart/
  checkout time) - if you change the discount math, update both.
- **Language coverage**: the storefront/admin UI chrome and all emails are
  fully translated EN/DE/FR/ES/NL/PL, CMS pages support one row per language, and
  product name/short description/description/option labels are
  per-language too (Admin → Products → edit) - see [Languages](#languages).
  Category names and intro texts are too.
- **PDF files** cover all European scripts including Greek and Cyrillic, but
  not e.g. Arabic, Chinese or emojis; that takes another font in
  `Services\SimplePdf`.
- GDPR erasure keeps order/financial records (anonymized) rather than
  deleting them outright, and does not retroactively edit already-generated
  invoice PDFs - see [Data protection (GDPR)](#data-protection-gdpr) for
  the reasoning and where to adjust it if your retention obligations differ.
- `tests/cli.php` (command line), `tests/web.php`, `tests/catalog.php`, `tests/accessibility.php`, `tests/parallel.php` and `tests/business.php`
  (HTTP, emails through Mailpit) test the shop end to end, in a temporary copy with its own
  database - see
  [CONTRIBUTING.md](CONTRIBUTING.md#tests). JavaScript and the real
  PayPal/Stripe calls are not covered.

## Contributing

Bug reports, feature requests, and PRs are welcome - see
[CONTRIBUTING.md](CONTRIBUTING.md) for the development setup, coding
guidelines, and how to report a security issue privately.

New to PHP, MySQL, JavaScript, HTML or CSS? [docs/CODE_GUIDE.md](docs/CODE_GUIDE.md)
follows one page through the code and explains the techniques along the way.

Want to develop shopRex further with your own Claude?
[claude_takeover.md](claude_takeover.md) gets you and Claude started.

## Disclaimer

I publish shopRex as a private individual, free of charge. **I give no
guarantee and accept no warranty of any kind** - neither that it is free of
errors, secure or always available, nor that it suits a particular purpose or
meets the legal requirements for an online shop. **You use it at your own
risk.** Test it thoroughly and make backups before you use it. The terms of
the [MIT license](LICENSE) apply as well.

## License

[MIT](LICENSE) - do whatever you like with it, including commercially;
just keep the copyright notice. The [included libraries](docs/LIBRARIES.md)
have licenses of their own (MIT and LGPL), which also allow commercial use.
