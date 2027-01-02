# Taking over shopRex with Claude

For anyone who wants to develop shopRex further with their own Claude,
without knowing the author or the project's history. You need nothing but
this folder.

- **You (human):** read "Start here", then let Claude do the rest.
- **Claude:** read this file and
  [claude_architecture.md](claude_architecture.md) completely before you
  change anything. The second one describes how the code is built; this one
  adds how to get going, how to work, and which mistakes were already made.

Claude Code loads [CLAUDE.md](CLAUDE.md) in every session, and that file brings
both along. With another assistant, tell it to read them.

Describes version 5.00 (January 2027). If the code disagrees with this
file, the code is right: fix the file.

## Start here

Open a terminal in this folder, start `claude` and send this:

> Set up a local test shop as described in claude_takeover.md, run all
> tests, and tell me in plain words what works, what doesn't, and what you
> need from me. Don't change any code yet.

Afterwards just describe what you want, one thing at a time, for example:
"Customers should be able to buy gift cards. Show me your plan first."

**What only you can decide or provide:** a database user for development,
PayPal/Stripe *sandbox* keys if you touch online payments, your own GitHub
repository, and everything legal (terms, privacy, tax, invoices). Give Claude
test credentials only, never those of a real shop, and never let it
experiment on a shop that has real orders.

**License:** MIT. You may change, sell and republish it; keep the
[LICENSE](LICENSE) file with its copyright line. There is no warranty and no
promise of support, see the [disclaimer](README.md#disclaimer).

## What you are getting

An online shop in plain PHP and MySQL: storefront, back office and command
line, in English, German, French, Spanish, Dutch and Polish. No framework, no Composer, no npm, no
build step: edit a file, reload the page.

| Question | Where |
|---|---|
| What can it do, how is it configured? | [README.md](README.md) |
| How is it built, which rules apply? | [claude_architecture.md](claude_architecture.md) |
| What is deliberately simple or missing? | [README, known simplifications](README.md#notes--known-simplifications) |
| What changed when, and why? | [CHANGELOG.md](CHANGELOG.md) |
| Which security holes existed? | [docs/SECURITY_AUDIT.md](docs/SECURITY_AUDIT.md), [docs/AUDIT-3.13.de.md](docs/AUDIT-3.13.de.md) (German) |
| Style, versions, releases | [CONTRIBUTING.md](CONTRIBUTING.md) |

Condition at 5.00: all seven automatic tests pass (PHP 8.5, MySQL 8.4, Linux).
Storefront and back office were checked in Edge, Chrome, Brave, Opera,
Vivaldi, Firefox and WebKit at desktop and phone size.

**Not tested:** real payments (PayPal and Stripe only against a stand-in),
e-invoices with the official validator, a real iPhone, nginx, and the oldest versions named in the requirements. No
outside professional has audited the security.

## Local test shop

Needs PHP 8.1+ with `pdo_mysql`, `curl`, `gd`, `iconv` and `mbstring`, plus
MySQL or MariaDB. The tests need a Unix shell: on Windows use WSL. The HTTP
test also needs [Mailpit](https://mailpit.axllent.org) in the `PATH`.

Create a database user that may only touch the development databases. The
tests create and drop databases called `shoprex_test_...`:

```sql
CREATE USER 'shoprex_dev'@'localhost' IDENTIFIED BY 'choose-a-password';
GRANT ALL ON `shoprex\_dev`.* TO 'shoprex_dev'@'localhost';
GRANT ALL ON `shoprex\_test\_%`.* TO 'shoprex_dev'@'localhost';
```

Install with sample products and start it:

```bash
export SHOPREX_INSTALL_DB_PASS='choose-a-password'
export SHOPREX_INSTALL_ADMIN_PASS='another-password'
php bin/shoprex install --db-name=shoprex_dev --db-user=shoprex_dev \
  --url=http://localhost:8000 --demo \
  --admin-user=dev --admin-email=dev@example.com
php bin/shoprex doctor
php -S localhost:8000
```

Shop: <http://localhost:8000/>, back office: <http://localhost:8000/admin/login>.

- The configuration lands in `config/installed.php`. It contains the database
  password and is ignored by git. Never commit it.
- To start over, drop the database and delete `config/installed.php`.
- Nothing may be sent to real people: start Mailpit and run the server with
  `php -d sendmail_path="mailpit sendmail" -S localhost:8000`. Emails then
  show up at <http://localhost:8025>.
- PHP's own server ignores `.htaccess`, so blocked folders and security
  headers can only be checked under Apache. Never use it for a public shop.

Run the tests before the first change, so that you know a later failure is
yours:

```bash
export SHOPREX_TEST_DB_USER=shoprex_dev SHOPREX_TEST_DB_PASS='choose-a-password'
php tests/cli.php
php tests/web.php
php tests/catalog.php
php tests/accessibility.php
php tests/parallel.php
php tests/business.php
php tests/shops.php
```

They work on a throwaway copy with its own database and never touch your
shop. They are independent and can run at the same time.

## How to work on it

1. **Look first.** Find the route in `src/routes/web.php` or
   `src/routes/admin.php` and follow it: controller, service or model, view.
2. **Write the failing check** in `tests/cli.php`, `tests/web.php`,
   `tests/catalog.php`, `tests/accessibility.php`, `tests/parallel.php`, `tests/business.php` or `tests/shops.php`, then the change. Confirm that the check really fails without it.
3. `php -l` on every PHP file you touched, then all tests.
4. **Look at it in a browser**, on desktop and at about 375 px width. The
   tests do not see layout or JavaScript.
5. Add a `CHANGELOG.md` entry under the version that isn't published yet, and
   update README.md *and* its five translations if behavior changed. The version number
   is only raised for a release, see [CONTRIBUTING.md](CONTRIBUTING.md#versioning).

`bin/shoprex` is the fastest way to inspect and prepare things: `help` lists
all commands, `--json` prints data, `route:list` shows every page and
`route:call` opens any of them. It has full rights and asks for no login, so
treat access to it like access to the database.

### Where a change goes

| You want | Touch |
|---|---|
| a new page | one line in `src/routes/`, a controller method, a view in `src/Views/`; add `->duringMaintenance()` only if it may stay open while the shop is closed |
| a new back-office area | additionally `->capability()` on the route, `CAPABILITIES` in `src/Core/Auth/AdminAuth.php`, the menu in `src/Views/admin/layout/header.php`, a command in `src/Cli/Commands/` |
| a new form field | form, controller, `sql/schema.sql`, **and** the matching command (see traps) |
| a text | all six files in `lang/`, always with the same keys |
| a language | a new `lang/xx.php` with the same keys |
| another colour scheme | one line in `src/Support/ColorThemes.php` |
| another look | a theme, see [README, Frontend theme](README.md#frontend-theme) |
| a payment method | a class in `src/Payment/`, registered in `PaymentGatewayFactory` |
| prices, cart | `src/Models/Cart.php`; discounts also exist in SQL, see traps |
| stock | `src/Services/OrderStockService.php`, never a second copy of the logic |
| a library | its own folder with license in `assets/vendor/` (browser) or `src/vendor/` (PHP, plus a line in `src/bootstrap.php`), and a line in `docs/LIBRARIES.md`; the Content-Security-Policy in `.htaccess` blocks other servers |

### Database changes

Change `sql/schema.sql` for new shops **and** add `sql/upgrade-X.XX.sql` with
the same change for existing ones; raise `db_version` in `schema.sql` to that
number. `Services\Migrator` runs the files (Admin → Database update,
`db:update`). They must be repeatable: one change per `ALTER TABLE`,
`INSERT IGNORE` for rows. Settings have a `shop_id`: 0 for those of all shops,
otherwise one row per shop. There is no upgrade yet, because databases from before
5.00 can't be used. With the first one, let `tests/cli.php` apply it to the schema of
the published 5.00 and compare the result with a new installation.

## Traps

Each of these has already caused a real bug or cost time.

**In the shop**
- A hidden text (`visually-hidden`) inside a box that scrolls makes the whole
  page wider unless the box has `position: relative`.
- A `<legend>` only names its `<fieldset>` as its direct child, not inside a
  `<div>`.
- Forms replace the whole record. A field missing in an update command in
  `src/Cli/Commands/` is *cleared* whenever someone uses that command.
- The product form always submits the texts of all languages, hidden tabs
  included. Leave some out and those translations are deleted.
- Saving a product must keep the ids of unchanged variants, because carts
  refer to them (`ProductOptions`).
- The discount formula exists twice, in PHP (`DiscountCalculator`) and in SQL
  (`ProductListing::price()`). Change both.
- Emails and invoices use the language of the *order*. `__()` uses the
  language of whoever is clicking, which is wrong in an email an admin sends.
- An order is never deleted, only cancelled, and its stock is returned once.
- Whoever changes stock calls `OrderStockService::lock()` first in the
  transaction, before writing `order_items`. Otherwise simultaneous orders
  for the same product block each other and one fails.
- Order numbers are random on purpose: guests open their order with them.
  Don't make them sequential.
- Language files hold plain text. `e()` escapes it, so writing `&amp;` there
  shows up as `&amp;` on the page.
- Every link starts with `siteUrl()` (the current shop) or `adminUrl()` (the back
  office), every file with `assetUrl()`. A hard-coded `/` breaks shops that live in a
  subfolder, `siteUrl()` in the back office leads to the wrong shop.
- There are several shops. A query on a table with `shop_id` needs it in its WHERE
  (see claude_architecture.md), or one shop shows what belongs to another.
- The back office and every shop have sessions of their own: in the storefront nobody
  is signed in as staff.
- Logins, registrations and password resets are limited per address. Repeated
  test runs run into that; in a development shop empty `login_attempts`.

**In browser tests** (Playwright works well; it is not part of the project)
- After clicking a submit button, wait for the navigation itself.
  `waitForLoadState` may return at once, and the next step cancels the form.
- In Firefox, `fill` can append to number fields (1 becomes 13). Select the
  content and type instead.

## Never do this without asking

- Send data to PayPal, Stripe or real email addresses.
- Run tests, `install` or SQL against a shop with real orders.
- Weaken what the audits fixed: prices and payment amounts are always
  recalculated on the server, every form has a CSRF token, every query uses
  prepared statements, every output goes through `e()`. The one deliberate
  exception is the text of CMS pages, which is trusted HTML.
- Add a required Composer or npm package. Doing without them is a core
  decision; change it only if the owner of your version wants to.
- Push, publish or delete anything outside this folder.

Read both audit reports before changing payment, cart prices, access to
orders, logins or uploads.

## Making it your own

- **Your own repository:** fork on GitHub, or start from the release archive
  with `git init`. The links in the README and CONTRIBUTING assume GitHub.
- **Giving something back:** see [CONTRIBUTING.md](CONTRIBUTING.md). Small,
  separate pull requests.
- **Own name and versions:** the shop name is a setting in the back office.
  If you publish your own edition, rename it and describe your version scheme
  in CONTRIBUTING.md, so the two can't be confused.
- **Publishing:** tests pass, version and changelog are updated, tag
  `vX.XX`, push the tag, then create a release from it. Mention in
  the release text if the database has to be updated.
- **Keep the handover alive:** rules for the code belong in
  claude_architecture.md, lessons learned under "Traps" here.

## Ideas that are open

Known gaps, no promises and no particular order: category names in several
languages, invoice corrections as separate credit notes (today an invoice is
regenerated under the same number), and scripts other than Western European in
PDFs.

## Checklist for the first session

- [ ] README.md, claude_architecture.md and this file read
- [ ] Own database user created, test shop runs at localhost
- [ ] All tests pass **before** any change
- [ ] Emails arrive in Mailpit, not at real addresses
- [ ] Own branch or repository ready
- [ ] First small change made, tested, looked at in the browser, committed
