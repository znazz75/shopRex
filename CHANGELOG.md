# Changelog

All notable changes to shopRex are recorded here, newest first.

Versioning follows this project's own convention (see
[CONTRIBUTING.md](CONTRIBUTING.md#versioning), not semver): each release
raises the version by `0.01`, a whole number marks a new architecture.

## [5.00] - 2027-01-02

**Earlier versions can't be updated to 5.00.** Install it in a new folder with a
new, empty database. Neither databases nor the folder structure of earlier versions
are supported. From 5.00 on, databases are updated with one click again.

### Added

- **Several shops in one installation**, each at its own domain or in its own
  subdirectory, with the same program folder and the same database. Each has its own
  customers, carts, orders, pages, menus, emails, coupons, newsletter, design, languages,
  company details, payment and shipping methods. See the README.
- **Admin → Shops** (Super Admin): add a shop as a copy of another one, change its
  address, switch it off, delete it, or make it the main shop.
- **One back office for all shops**: choose one shop or all of them at the top. Lists say
  which shop an order, customer or message belongs to.
- **Products and categories** are offered in the shops you tick. The stock is shared.
- **Staff for certain shops**: a Manager or Customer service account can be limited to
  one or more shops and then sees nothing of the others.
- Command line: `shop:list`, `shop:create`, `shop:update`, `shop:delete`, the option
  `--shop=` for every command, and `--shops=` for products, categories and accounts. CSV
  files of products have a column `shops`.
- A setting for the language at the first visit, for each shop.
- Load test with three shops and 16 staff at the same time: `docs/LOAD_TEST.md`.

### Changed

- The address of a shop is kept in the database and changed under **Admin → Shops**, no
  longer in `config/installed.php`. The environment variable `SHOPREX_SITE_URL` is gone.
- Every shop and the back office have a sign-in of their own. Staff open invoices in the
  back office, no longer on the pages for customers.

## [4.04] - 2027-01-02

**Updating from 4.03:** copy the new files over the old ones, then start the
update of the database (**Admin → Dashboard** or `bin/shoprex db:update`).

### Added

- **Spanish, Dutch and Polish**: storefront, back office, emails, invoices, country
  names, installer, demo products and README. Prices, percentages and dates are written
  as usual in each language. The editor for pages and emails speaks them too.
- New shops offer all six languages, as chosen under **Admin → Settings**.

### Changed

- Shops that are updated keep offering the languages they had. Tick the new ones under
  **Admin → Settings** if you want them. The update adds emails and menu names, but no
  legal pages: until you write them, visitors see the ones in your default language.

## [4.03] - 2027-01-02

**Updating from 4.02:** copy the new files over the old ones. The web server
needs write access to the new folder `storage/logs/`.

### Added

- **Error Log** in the back office (Super Admin): what went wrong in the shop, in
  one report with everything needed to repair it - errors with their place in the
  source code, answers of PayPal and Stripe, emails that were not sent, versions and
  settings. It can be read, downloaded and sent by email. Also as
  `bin/shoprex error:report`.
- Names, addresses, emails, IP addresses, bank details, order numbers, form contents,
  passwords and keys are taken out before anything is saved, now also in the log of
  the web server. Entries are deleted after 30 days.
- **Newsletter:** whoever subscribes has to agree by ticking a box, and confirms by
  email as before. Customers can also subscribe when registering and in their account,
  and unsubscribe there. All of it only while the newsletter is switched on;
  unsubscribing always works.

### Changed

- While the newsletter is switched off, emails still waiting are not sent, and links to
  confirm do nothing.
- The link to unsubscribe is added even if it was removed from the email template.
- A customer's new email address takes the newsletter along; it used to go to the old one.

- The tests on GitHub only run when somebody starts them there.

## [4.02] - 2027-01-02

**Updating from 4.01:** copy the new files over the old ones, then start the
database update in the back office (or run `bin/shoprex db:update`).

### Added

- **More payment methods**, each with a switch in the settings and off at
  first: Klarna, SEPA direct debit, Amazon Pay, EPS, Bancontact, iDEAL,
  Przelewy24 and TWINT through Stripe, and without a provider cash on pickup and
  cash on delivery with an optional fee. Apple Pay and Google Pay appear by
  themselves together with the credit card.
- A direct debit that the bank is still working on is shown as such: the
  customer isn't asked to pay twice, and the shop is told if the bank refuses it.
- Shipping methods can be marked as pickup.
- **Customers agree to the terms and conditions** with a box that is never
  ticked beforehand, when ordering and when registering. The shop keeps every
  version of the text, and each order knows which one it belongs to.
- **When the terms change**, whoever edits them decides with two separate boxes
  whether customers have to agree again after signing in, and whether they are
  told by email. Without the second box no email is sent.
- Emails to many people wait in a queue and are sent bit by bit, with
  `bin/shoprex cron:mails` or a button on the dashboard.

- **Selling abroad** (Countries & Currencies in the back office, off at first):
  the shop's main country, the countries it delivers to with their own tax
  rates or tax-free as an export, and further currencies with exchange rates the
  shop maintains. Visitors choose country and currency at the top of the page;
  each order keeps its tax, currency and exchange rate.
- Shipping methods have a list of countries with an optional extra charge for
  each, on top of the prices by weight. Nothing can be ordered to a country that
  no method delivers to.
- Finance shows sales by country and tax rate, and the export for the accountant
  has country, tax treatment and exchange rate.

- **Business customers**, in parts that are all off at first and can be switched
  on one by one in the settings:
  - *Company accounts*: customers register with company, VAT ID and a reference
    for invoices. Staff check and approve them; only then their prices apply.
  - *Customer groups* with a discount.
  - *Tier prices* for everybody or one group, entered with each product.
  - *Prices without VAT* for groups that want them: it is added in the cart, in
    emails and on the invoice, without losing cents.
  - *Minimum quantities*, packaging units and a minimum order value.
  - *Quotes*: customers ask for a price for their cart, staff name one, and the
    customer orders at it.
- Companies in other EU countries buy tax-free once staff have checked their
  VAT ID.
- **E-invoices** (off at first): invoices for companies are PDF/A-3 files with
  their data as XML inside (ZUGFeRD / Factur-X, EN 16931). If the customer's
  reference is a Leitweg-ID, there is an XRechnung file as well.

- **License keys** for digital products (off at first): from a stock you enter, made
  by you for each order, or made up by the shop. Customers get them by email, on the
  page of the order and behind the download link. With keys you make for each order,
  the customer downloads at once, the order waits on the dashboard, and the shop
  emails the key as soon as you enter it.
- **Newsletter** (off at first): a form at the bottom of every page, confirmation by
  email, sending to all or to one language, and a link to unsubscribe that mail
  programs also show as a button.

### Changed

- What was entered at the checkout stays if the order can't be placed.
- The credit card now really means the credit card: Stripe no longer adds other
  methods that happen to be switched on in the Stripe account.
- The footer only names payment methods the shop really offers.

## [4.01] - 2027-01-02

The shop, the back office and the installer can be used with a screen reader,
with the keyboard alone, and with enlarged text. The yardstick is WCAG 2.2,
level AA, which the European standard EN 301 549 builds on. Images and files
are easier to add to products, and the source code is explained for beginners.

**Updating from 4.00:** copy the new files over the old ones, then start the
database update in the back office (or run `bin/shoprex db:update`).

### Added

- **A link that skips the menu**, names for all menus, tables, groups, icons
  and buttons, and a clearly visible ring around the element that has the
  keyboard focus.
- **Errors in forms lead to their field**, which is marked. What was typed into
  the contact and registration forms stays, except for the password. Required
  fields are marked with a star.
- **Sorting without a mouse:** menus, product images and the values of options
  have buttons for up and down, next to dragging.
- **Cropping without a mouse:** the area can be typed in as numbers.
- Changes on a page are announced: price and stock of the chosen combination,
  the image shown, the new place in a list, the total at the checkout.
- **A page "Accessibility"** in the footer of new shops, in three languages, as
  a template to check and complete. Existing shops don't get it, since an
  update must not publish a statement nobody has checked.
- **An image for an option**, such as "Color": the product page shows it when a
  customer chooses something for that option. Options and combinations can also
  be linked to images that are uploaded with the same form.
- **Choosing images or files again adds them** to the ones already chosen, and
  each can be taken out again before saving. Before, the second choice replaced
  the first.
- **Files of a digital product** can be chosen right in the product form, also
  while creating it. Before, the product had to be saved without files first.
- `tests/accessibility.php` checks about 100 pages.
- **For developers who are just starting:** every function has a comment on
  what it does and what it is for, and longer ones explain their steps, all in
  English. [docs/CODE_GUIDE.md](docs/CODE_GUIDE.md) follows a page through the
  code and explains the techniques behind it.
- **PHPDoc** for every function, property and view, with the content of arrays,
  and JSDoc in JavaScript: editors like PhpStorm complete code and warn about
  mistakes. `tests/phpdoc.php` finds what is missing.

### Changed

- Lists are filtered and sorted after clicking "Apply", no longer while
  choosing. With the keyboard, every step through a list was a new page.
- Stronger colors for borders of fields, the menu bar, small print and links;
  links in the back office are underlined.
- Font sizes in the back office follow the size set in the browser, and its
  pages fit into a width of 320 pixels. Wide tables scroll on their own.
- Descriptions of product images are saved with a button.
- Animations are left out for visitors who switched them off in their system.

### Fixed

- The Tab key was trapped in the text editor of pages and emails.
- The groups of payment and shipping methods had no name for screen readers.
- Page numbers in the back office were a bare list; they stand in one line now.
- The values of options were cut off on phones.
- A database update whose file the web server may not read was marked as done.
- Long folder names were cut off on the first page of the installer.

## [4.00] - 2027-01-02

**Earlier versions can't be updated to 4.00.** Install it in a new folder with
a new, empty database; neither older databases nor the old folder structure
are supported. From 4.00 on, databases are updated with one click.

### Added

- **Database updates:** after copying new program files, a Super Admin starts
  the update under "Database update", or runs `db:update`. Until then the shop
  shows the maintenance page. `db:status` lists what is waiting.

For customers:

- **My details:** change name, phone number, password and email address (the
  new one has to be confirmed), and keep several addresses to choose from at
  the checkout.
- **Withdrawal without an account:** "Withdraw from contract" in the footer
  asks for order number and email address.
- **Coupon codes, a wishlist, reviews** by customers who received the product,
  and **"Order again"**.
- **Digital products:** download the files after payment, from the page of the
  order or through a link by email, also without an account.
- **Delivery time, base price** (per kg, litre, metre ...) and the **parcel
  number** with a link to the carrier.
- **A better search:** words in any order, plurals, umlauts, typing errors,
  SKUs with or without hyphens, and values of options ("red"). The best matches
  come first, and the results can be sorted like every other list.
- **Filters** in every list: price, only available products, options such as
  size and color.
- **The product page follows the choice of options:** price, SKU, image, and
  which combinations are sold out. Lists say "from" if options cost extra.

For the back office:

- **Options of a product** in a new editor: each value with its translations
  and a surcharge, each combination with stock, SKU and image of its own, up to
  1,000 combinations.
- **Several product images at once**, also while creating the product, and
  **duplicating a product**.
- **Categories:** order, image, hiding, and the same name in different places.
- **Product list and inventory** in pages, with search, filters and sorting.
- **Digital products:** files per product, limits for number and days, and a
  record of what was downloaded. No stock, no shipping; the customer's consent
  about the right of withdrawal is asked for, stored and confirmed.
- **Refunds** through PayPal and Stripe, in full or in part, on their own or
  while cancelling an order.
- **Payment notifications (webhooks)** from PayPal and Stripe. The address is
  shown in the settings.
- **Two-factor sign-in** with an app and backup codes, a page for your own
  password, and "Forgot password" for the back office.
- **A third role, Customer service:** sees orders, handles withdrawals,
  warranty claims, messages and reviews.
- **For several orders at once:** set the status, print delivery notes or a
  packing list.
- **CSV files:** export orders, bookings and products; import products with a
  preview of every change.
- **Coupons** (per cent, amount, free shipping; period, minimum value, number
  of uses) and **approval of reviews**.
- **Email to the shop** for every new order.
- **The installer speaks English, German and French**, like the rest.
- **Language of a new shop** is chosen during installation; menu and sample
  products come in English, German and French. Changing the default language
  later swaps the names with their translations.
- **Shipping methods and tax rates** have a name for each language. An order,
  its emails and its invoice show the one in the customer's language.
- **Address and tax number** of the shop, for invoices and emails.
- **Mail server (SMTP)** in the settings, with a test email. Until now, only
  PHP's `mail()` was available.
- **A better editor** for pages and email templates, with tables, images and an
  HTML view. Existing HTML stays as it is.

For search engines and speed:

- Descriptions, canonical addresses, links between the languages, structured
  data, `sitemap.xml` and `robots.txt`. Cart, account and search results are
  kept out of search engines.
- Lists load small copies of the product images, made when first needed.

All of it also works on the command line.

### Changed

- **Renamed products and categories** keep their old address as a redirect.
- **Photos lose location and camera data** when uploaded.
- **All prices include VAT**, also in cart, orders, emails, invoice and
  reports, which state the VAT contained. Shipping is taxed too. A discount
  applies to the price the customer sees.
- **Checkout:** the button says that the order has to be paid for, with links
  to terms, right of withdrawal and privacy next to it. The confirmation email
  contains terms and right of withdrawal.
- **Prices in the style of the language:** 1,67 € or €1.67.
- **Invoice and annual report** have aligned columns; long names wrap.
- **On phones**, the cart is always in reach and no longer cut off, and the
  menu of the back office opens with a button.
- **Audit log with data protection in mind:** it records only what signed-in
  staff do: who, when, what, on which record and whether it worked. No form
  contents, IP addresses or customer names. Entries are deleted after 90 days
  (1 to 365 in the settings), and everybody with an account can read on "My
  account" what is recorded. New: sign-out, exports, actions that weren't
  allowed, names of products and orders with a link, and filters.
- **The log of sent emails** is deleted after 90 days too (7 to 365 in the
  settings). Before, the addresses of guests stayed for ever.
- **Menu of the back office** in groups, orders first. The audit log and the
  notes of bookings are in words and in the chosen language.
- **"Page not found"** comes with menu and search.
- Thanks for an order appear once; later the page shows the order.
- "RMA tickets" are now called defect reports. Clearer wording in many places.
- **No files from other servers:** all libraries are included, see
  [docs/LIBRARIES.md](docs/LIBRARIES.md). The shop works without internet
  access, and visitors' addresses no longer reach a CDN. The
  Content-Security-Policy allows only the shop's own server.
- **PDF files** with an embedded font: names in Polish, Greek, Cyrillic and so
  on are printed correctly.
- Menus and product images can also be sorted on a touch screen.
- **Everything in one language:** stock log, color schemes, layouts, the
  reasons why an image, invoice or email failed, and the back office's sign-in
  page were partly or only in English. French texts have a space before colons.
- **New folder structure:** `index.php` also serves the back office, language
  files are in `lang/`, all styles and scripts in `assets/`. Invoices, legal
  documents and customers' photos are in `storage/`, which browsers can't
  reach; `uploads/` only holds images.

### Removed

- jQuery, jQuery UI and Quill, replaced by SortableJS and SunEditor.
- `admin/cron/*.php`; use `bin/shoprex cron:gdpr` and `cron:reminders`.
- The description of categories, which was shown nowhere; the intro text stays.
- Special cases for records, carts and paths of earlier versions, unused
  tables, functions and texts, and access rules for Apache 2.2.

### Fixed

- **Battery notice and warranty are shown:** both could be entered for every
  product, but customers never saw them. The product page now names the
  statutory and the manufacturer's warranty with its notes, and that a product
  contains a battery, with a link to the page about returning it. The battery
  notice also appears in the cart and at the checkout.
- **Several people at the same time**, or one person clicking twice:
  - A form of the back office that was open for a while no longer undoes what
    somebody else changed. Products, categories, coupons, pages, templates and
    so on ask before they overwrite; orders, settings, number formats, messages
    and returns only save the fields that were edited.
  - A note saved on an order page could set an order back to "unpaid" that had
    been paid meanwhile, and the number formats could set the invoice counter
    back, so that the next orders got no invoice. Numbers in use are skipped.
  - Two people changing or cancelling the same order moved its stock twice.
  - Customers who pay an order that has just been cancelled are no longer
    charged. If money arrives after all, twice or with the wrong amount, the
    shop gets an email, and the dashboard and the order page say so.
  - Cancelled, changed and paid orders close their payment page at Stripe, and
    a payment on an earlier page is recognized.
  - A price that changes while somebody is at the checkout is shown to them
    before they order.
  - Double clicks no longer create a second phone order, message or warranty
    claim, and daily jobs started twice no longer send reminders twice.
  - Two Super Admins could take each other's role away until none was left, and
    the same category, registration or withdrawal sent twice at once led to an
    error page.
  - The audit log could name the wrong record.
- The menu item "Home" could not be saved: "A link target is required".
- **Gross prices are met exactly:** 9.99 could turn into 9.98.
- Hard to read colors in the dark and the Ocean scheme, and fields and buttons
  without a name for screen readers.
- The annual report cut off long email addresses.
- Customer service saw links on the dashboard it may not open.
- The audit log called refused actions "OK" and deleted records "saved".
- **Stock of combinations got lost** when a value was renamed or a second option
  added, and a form with more than about 330 combinations was cut off.
- **After an error in the product form**, options, stock and translations were
  gone and a gross price was converted again.
- Products with options could be marked as sold out although they weren't.
- Lists sorted by date or price could leave out products between two pages.
- Values with a comma ("1.5 l" in German) were split in two.
- Discounts above 100 % or above the price are refused.
- CSV import: new products without a `tax_rate` column got no VAT.
- **VAT rates with decimals:** a rate like 5.5 % appeared as 5 % in the sums of
  cart, checkout and invoice, and was added to a real 5 %. The amounts charged
  were right.

### For developers

- All tests run on GitHub for every pull request, with the oldest and the
  newest supported PHP version and with MySQL and MariaDB.
- `tests/parallel.php` tests what happens at the same moment.
- A layout can bring its name and description in other languages
  (`translations` in `theme.json`), a color scheme too. Labels followed by a
  colon use `withColon()`, percentages `formatPercent()`.
- A test compares an updated database with a new one, another one the version
  numbers in all places.
- [SECURITY.md](SECURITY.md) says how to report a vulnerability in private.
- The version number is raised per release, no longer per change; all documents
  now say the same.
- Search, filters and sorting are in one place, `src/Services/ProductListing.php`,
  the list itself in `src/Views/storefront/product/list.php`.
- Placing an order, creating an invoice and saving a product are split into
  smaller steps. Color schemes are in one place, `src/Support/ColorThemes.php`.

## [3.18] - 2027-01-01

### Fixed
- A long shop name pushed the cart (on phones: the menu button) off the
  screen. The name now breaks into up to three lines, and whatever doesn't
  fit next to it moves to a second row.
- On invoices and the annual report a very long shop name ran over the edge
  of the page. It now continues on the next line.

No database change. Visitors may have to reload the page once to get the new
stylesheet.

## [3.17] - 2027-01-01

### Added
- Reinstalling without losing data: if the installer finds a shop in the
  database, it asks whether you are reinstalling that shop. After you confirm,
  only the configuration is written and the data stays untouched. On the
  command line: `bin/shoprex install --keep-data`.

### Fixed
- The installer in the browser accepted a database that already belonged to
  another shop. Both shops then shared everything, including the admin
  accounts, and the demo content was added a second time. It now refuses
  unless you confirm, as above.
- Repeating an interrupted installation no longer adds demo content and
  default data twice, and now also works with `bin/shoprex install`.

### Changed
- The back office and its login page show the name of the shop (Admin →
  Settings) instead of "shopRex", so several shops can be told apart.

No database change.

## [3.16] - 2027-01-01

### Added
- **Maintenance** (Admin → Maintenance, Super Admin only): close the shop in
  one of two ways. Either completely, then only the back office works, or so
  that customers can still sign in and look after their existing orders. The
  texts visitors read can be edited in every language. Also as
  `bin/shoprex maintenance:show` and `maintenance:set`.
- The order history in the customer account links to each order, and the
  order page to the right of withdrawal and "Report a problem". Both pages
  existed, but nothing linked to them.

No database change. Own pages added in `src/routes/web.php` are closed during
maintenance unless the route says `->duringMaintenance(...)`.

## [3.15] - 2027-01-01

### Fixed
- Orders for the same product placed at the same moment could fail with
  "please try again later", although enough was in stock (the database ended
  a deadlock by refusing one of them). In a test with 8 orders at a time, 7
  of 32 failed; now none does. The products are reserved first and always in
  the same order, also when an order is created, edited or cancelled in the
  back office.

### Added
- Load test with up to 1,000 visitors, orders and emails:
  `docs/LOAD_TEST.md`, raw numbers in `docs/load-test-3.15.json`.

## [3.14] - 2027-01-01

Tested in Edge, Chrome, Brave, Opera, Vivaldi, Firefox
and WebKit (the engine behind Safari), at desktop and phone size.

### Added
- The back office adapts to phones: the menu becomes a strip at the top,
  forms use one column, and wide tables scroll on their own. Before, every
  page was wider than the screen.
- `claude_takeover.md`: how someone new to the project continues it with
  their own Claude - test shop, working steps, traps and open ideas.

### Fixed
- Product page: no longer slightly wider than a phone's screen.
- Pages: leaving the address (slug) empty now really derives it from the
  title. Before, the page was saved as `/page/n-a`, and a second one was
  refused as a duplicate.
- Back office: form fields use the same font in every browser.
- Admin texts showed `&amp;` instead of `&`.
- The note below the product options said that saving replaces all of them;
  since 3.13 unchanged combinations keep their stock.

### Changed
- The architecture notes moved from `CLAUDE.md` to `claude_architecture.md`.
  `CLAUDE.md` is a short entry point that loads it and `claude_takeover.md`.
- The storefront no longer loads jQuery. The back office loads jQuery and
  jQuery UI from cdn.jsdelivr.net like all other libraries, so
  `code.jquery.com` is no longer contacted or allowed.

## [3.13] - 2026-12-29

Result of a complete audit: security, orders, payment, stock, emails and
speed. **Updating is recommended.**

To update from 3.12: make a backup, replace the program files (including the
new `uploads/rma/.htaccess`), keep `config/installed.php` and the rest of
`uploads/`, then run `sql/upgrade-3.13.sql` once:

```bash
mysql -u USER -p DATABASE < sql/upgrade-3.13.sql
```

It adds indexes and the French emails. Everybody has to sign in again after
the update, and password links sent before it no longer work.

### Security
- **Photos of warranty claims were open to anyone who knew the address.**
  They are only shown in the back office now.
- Links for resetting a password are stored as a hash, no longer readable.
- Changing a password signs the account out on all other devices, and blocked
  customers are out at once.
- A session name per installation, and session ids the shop didn't issue are
  refused. Two shops on one server no longer share logins.
- Guessing passwords is also limited per address, not only per account, and
  the answer takes equally long whether or not the account exists.
- Managers could cancel orders through the status field although only super
  admins may.
- Online payments: currency and the status of the actual payment are checked
  too, not only the amount.
- Error messages of the database are logged instead of shown.
- Documentation and the version number can't be opened in the browser (Apache).
- Too large images and malformed input (arrays, invalid characters) no
  longer cause errors.

### Fixed
- **Customers could not reset their password**: the page behind the emailed
  link always said the link was invalid.
- **Saving a product replaced all of its variants**, which emptied them from
  carts, and undid sales made while the form was open.
- Payments: Stripe could charge a few cents more or less than the order,
  orders with a total of 0 could not be placed, and a cancelled payment
  could not be continued. The order page now has a "Pay now" button.
- Stock: cancelling through the status field didn't return the goods,
  reopening a cancelled order didn't take them again, and swapping items
  didn't move stock. The same applies to the entries in Finance.
- The cart accepted more than was in stock. The availability period and the
  maximum quantity are checked again when ordering.
- Guests could not download the invoice of the order they had just placed.
- Reminders were sent for cancelled orders, and marked as sent when they
  weren't.
- Invoices used the date format of whoever triggered them, and long shipping
  names ran into the amounts.
- The currency symbol from the settings was ignored.
- Deleting a customer kept some of their data (payment details, photos,
  contact messages, email log); the export was missing some.
- Emails: order details were in the admin's language instead of the
  customer's, shop notifications came in the customer's language, long lines could break, and the sender was
  `shop@example.com` unless set in a file.

### Added
- **French emails.** So far, French customers got them in English.
- Emails have a plain-text version, and answers go to the shop.
- The dashboard shows how many emails could not be sent.
- `bin/shoprex order:check-payments` finds online payments of customers who
  did not come back to the shop. Run it regularly, see
  [README](README.md).
- `tests/web.php` tests the shop over HTTP, with every email read back from
  Mailpit.

### Changed
- Fewer database queries on product lists, product pages and in the cart; new
  indexes.
- The address of a product only changes when its name does.
- `.htaccess`: forms may lead to PayPal and Stripe, but nowhere else; HSTS is prepared as a comment.

## [3.12] - 2026-12-29

New feature: a command line for every function of the shop. Plus bug fixes
found while building it. No database changes; to update from 3.11, replace
the program files and keep `config/installed.php` and `uploads/`.

### Added
- **Command line** `bin/shoprex`: products, stock, orders, invoices,
  customers, content, settings, installation, health check and more, with
  `--json` for scripts. It needs no login, because access to the files already
  means full access. Changes are recorded in the audit log as
  `cli:<system user>`. See [Command line](README.md#command-line).
- **Setup without a browser**: `bin/shoprex install`.
- **Automated test** `tests/cli.php`, see
  [CONTRIBUTING.md](CONTRIBUTING.md#tests).
- Ten more emails can be edited in Admin → Email Templates (payment reminder,
  contact form, withdrawals, defect reports).

### Changed
- `install.php`, Admin → Settings and the command line share
  `Services\Installer`.
- PHP 8.1 is now stated and checked as the minimum. The code already
  required it; the README and the installer said 8.0.

### Fixed
- **Customer names were not escaped in emails**, so a name could contain HTML
  such as links.
- **Saving a product removed the surcharges of its option values.**
- **Hidden menu items disappeared from Admin → Menus** too, so they could not
  be made visible again.
- Products with options could be put into the cart without choosing one.
- The email template editor could change the HTML of a template just by
  opening and saving it.
- Emails: no more HTML codes such as `&#039;` in subjects, umlauts in subjects
  and sender names are encoded correctly, dates and statuses appear in the
  customer's language, and replying to a notification reaches the customer.
- Statuses, payment methods and several checkout messages were always shown in
  English. Database errors at checkout are logged instead of shown.
- Deprecation warnings on PHP 8.5.

## [3.11] - 2026-12-29

Bug fixes: wrong prices on some PHP builds and orders without shipping costs.

### Fixed
- **Wrong prices on some PHP builds**: PHP on Linux can define its own global
  `CURRENCY_SYMBOL` constant (an integer for `nl_langinfo()`, seen with PHP
  8.5.4 on Ubuntu). Prices then showed as `2621452,96` instead of `€2,96` and
  every request logged a warning. The constant is now called
  `SHOPREX_CURRENCY_SYMBOL`. Custom code or themes that use the old name need
  the same change.
- **Shipping costs could be skipped**: `Services\CheckoutService::placeOrder()`
  accepted a missing, unknown or deactivated `shipping_method_id` and charged
  no shipping. Such an order is now rejected with a message. Shops without any
  active shipping method can still take orders.

## [3.10] - 2026-08-16

New features: multilingual footer/menu labels, a site favicon setting,
configurable payment reminder emails, and a general admin action audit log.

### Added
- **Multilingual menu labels**: Admin -> Menus' existing per-item form
  gains a per-language tab bar (mirrors the category-name tabs added in
  v3.09) - a menu item's default-language label still lives on
  `menu_items.label` (required, unchanged); every other language is an
  optional translation in the new `menu_item_translations` table, falling
  back to the default label where untranslated. Fixes footer links like
  "Legal Notice"/"Privacy Policy" staying in the default language
  regardless of the visitor's chosen language - the CMS page content
  those links point to was already fully multilingual, only the link
  *label* itself wasn't. `Services\MenuTreeService` gained
  `translatedTree()`/`overlayLabels()`/`translationsForMenuItem()`,
  mirroring `CategoryTreeService`'s v3.09 additions exactly; the admin
  picker (`tree()`) is unchanged, still raw/default-language.
- **Site favicon**: Admin -> Settings -> Branding, a new standalone
  upload form (`.ico`/`.png` only, 1MB cap, extension + content-sniff
  validated same as every other upload in this app). Stored in the new
  `uploads/branding/` directory, referenced via the `favicon_path`
  setting and a new `faviconUrl()` helper, emitted as `<link rel="icon">`
  on both the storefront and admin `<head>`.
- **Payment reminders**: Admin -> Settings -> Payment Reminders configures
  how many days an order can stay unpaid before it's eligible for a
  reminder email, and whether that reminder fires automatically (daily
  cron, `admin/cron/payment_reminders.php`) or only ever by hand. Only
  applies to bank-transfer/pay-on-invoice orders (PayPal/card orders
  settle via gateway callback). New `Services\PaymentReminderService`
  is the single implementation both the cron and the order page's new
  "Send Payment Reminder" button (manager/admin, always available
  regardless of the automatic-send setting) go through; `orders` gained a
  `payment_reminder_sent_at` column so one reminder isn't sent twice by
  the automatic sweep. Admin -> Finance gained a read-only "Overdue
  Unpaid Orders" list for visibility.
- **Admin action audit log**: every mutating (POST) admin request is now
  recorded in the new `admin_action_log` table (who, when, method+path,
  capability, response status) - written from a single choke point in
  `Core\Router::dispatch()` rather than a hand-written call in each of
  the 23 admin controllers, so it automatically covers new admin actions
  added in the future too. New Admin -> Audit Log screen
  (`Controllers\Admin\AuditLogAdminController`), Super Admin only (new
  `audit_log` capability). Deliberately records no POST-body snapshot -
  several admin forms carry plaintext-sensitive fields (a new admin
  password, a payment gateway secret key) this app has no safe way to
  redact.

## [3.09] - 2026-08-16

New feature: multilingual category names.

### Added
- Category *names* are now translatable, mirroring how product names
  already work (`Services\TranslationOverlay`): the `category_translations`
  table (previously only holding per-language `intro_text`) gained a
  `name` column. The default language's name still lives on
  `categories.name`/`slug` (required, drives the URL); every other
  language's name is an optional translation - blank falls back to the
  default name on the storefront, same as an untranslated product name.
- Admin -> Categories' existing per-language tab bar (previously only
  affecting `intro_text`) now also edits the Name field per tab.
- `Services\CategoryTreeService` gained `translatedTree()` (a
  translated-name copy of `tree()`, for storefront consumers),
  `overlayNames()` (the shared per-row translation overlay, mirroring
  `TranslationOverlay::applyToProduct()`), and `translationsForCategory()`
  (every language's name/intro_text for the admin edit form). `tree()`
  itself is unchanged (still raw/default-language names) since every
  existing caller is an admin picker (Categories/Menus/Products) that
  should not show names shifting with the admin's own UI language.
  `path()`/`findBySlug()` (storefront-only callers) now always overlay.
- Storefront category browsing (category page heading/breadcrumbs,
  subcategory chips, product-page breadcrumbs, the sidebar theme's nav
  widget) and search results now show the visitor's language's
  translated category name where one exists.

### Changed
- `sql/schema.sql`: `category_translations` gained the `name` column.
  Existing installs need `ALTER TABLE category_translations ADD COLUMN
  name VARCHAR(150) NULL;` by hand (no migrations system - see
  CLAUDE.md's "No upgrade path from pre-3.00 installs").

## [3.08] - 2026-08-16

Documentation fix - no code changes.

### Fixed
- `README.md`/`README.de.md`'s "Order management" bullet and "Admin
  roles" section were stale since v3.06: they still said order management
  was Super-Admin-only and described a `Manager` role with no order
  access at all, and the German "Admin roles" section still pointed at
  the pre-v2.00 `admin/includes/roles.php` (removed in v3.00). Both now
  correctly describe the current `orders`/`orders_delete` capability
  split - Manager can view/create/edit orders, cancelling one is Super
  Admin only - and reference `Core\Auth\AdminAuth::ROLES`/`::CAPABILITIES`
  by their real names.

## [3.07] - 2026-08-16

New features: resend invoice by email, printable annual report of paid
orders, and VAT ID (+ company legal name/registration number) on invoices.

### Added
- **Admin -> Orders -> [order] -> "Resend Invoice Email"**: re-sends the
  order's already-generated invoice PDF to the customer
  (`Services\Mailer::sendInvoiceEmail()`, new `invoice_resend` email
  template, editable in Admin -> Email Templates). Only shown/reachable
  when the order actually has an invoice yet - printing/downloading the
  invoice was already possible via the existing "Download Invoice" link
  (it opens the PDF inline, printable from any browser/PDF viewer - no
  new code needed for that part).
- **Admin -> Finance -> Annual Report**: a generated PDF
  (`Services\AnnualReportGenerator`, same hand-built `SimplePdf` approach
  `InvoiceGenerator`/`PdfDocumentGenerator` already use) listing every
  paid, non-test order in a chosen year with a grand-total row - a year
  picker on the Finance page downloads/opens it inline for printing.
- **VAT ID on invoices**: `Services\InvoiceGenerator` now prints the
  Company/Legal settings (`company_legal_name`/`vat_id`/
  `company_registration_number` - already configurable in Admin ->
  Settings, but never actually shown anywhere until now) under the shop
  name, whenever at least one is filled in.

## [3.06] - 2026-08-16

New feature: admin order create/edit/cancel, for managers and Super Admin.

### Added
- **Admin -> Orders -> Create**: manually enter an order (e.g. a phone
  order) - existing customer or guest, any number of line items, shipping
  address/method, payment method/status. Price, tax, shipping, and stock
  are all re-derived server-side exactly like the real storefront checkout
  (`Models\Cart::priceLine()`, extracted from `Cart::getItems()` - now a
  single shared implementation for both) - nothing here is trusted from
  the submitted form directly.
- **Admin -> Orders -> [order] -> Edit Line Items**: add/remove/change
  the quantity of any item on an existing order. Allowed on any order
  including already-paid/invoiced ones (a deliberate choice) - a
  `transactions` ledger adjustment entry keeps Finance's reported totals
  internally consistent, and an already-generated invoice PDF is
  regenerated in place (same invoice number - not a compliant credit
  note, documented as a known limitation both in the UI and in code).
  Removing or reducing a line item that already has an RMA ticket or
  withdrawal request against it is blocked, rather than silently
  cascading that history away.
- **Admin -> Orders -> [order] -> Cancel Order**: this project's "delete
  an order" - never a real SQL `DELETE` (an order row stays forever, per
  `Services\GdprService`'s accounting/tax-retention reasoning). Sets
  status to `cancelled`, restores stock for every line, and reverses the
  ledger if the order had been paid. Super Admin only - the one
  irreversible action in this feature; managers can create/edit but not
  cancel (`orders_delete` capability, separate from `orders`).
- New `order_edit_log` table - every create/edit/cancel is recorded (who,
  when, what changed) and shown as an order-history timeline on the order
  detail page.
- New `order_items.product_variant_id`/`option_value_ids` columns - which
  stock pool a line was actually tracked against, needed so a later
  cancel/edit can restock the right one (`Services\OrderStockService`,
  extracted from `CheckoutService::placeOrder()`'s inline stock logic -
  now one shared, oversell-safe implementation for checkout, admin order
  creation, and admin order editing/cancellation alike). NULL on any
  order placed before this column existed; restock for those degrades to
  the plain product stock pool.
- `orders` capability now includes `manager` (was Super Admin only,
  meaning managers couldn't even view orders before this).
- **Order numbers are unaffected** - still date+random, deliberately not
  reused by the manual-order-creation path's number generation (same
  `CheckoutService::generateOrderNumber()`, now `public static` so both
  paths share it) - see `sql/schema.sql`'s `number_sequences` comment for
  why order numbers stay out of the admin-configurable numbering system.

## [3.05] - 2026-08-16

New feature: admin-configurable sequential numbering.

### Added
- **Admin → Numbering**: lets an admin configure the format of the
  sequential numbers issued for customer accounts, invoices, RMA tickets,
  and withdrawal requests - starting value, increment, optional
  prefix/suffix, and an optional date component (raw PHP `date()` tokens,
  e.g. "Y" or "Ym") with an optional "reset the counter when the date
  component changes" toggle. Backed by a new `number_sequences` table and
  `Services\NumberSequenceService`, which allocates numbers atomically
  (`SELECT ... FOR UPDATE`) so concurrent registrations/orders/tickets can
  never collide - proven directly against MySQL with genuinely concurrent
  statements during verification, same methodology as the 3.02/3.03 race
  fixes.
- New `customers.customer_number`, `rma_tickets.rma_number`, and
  `withdrawal_requests.withdrawal_number` columns (nullable - existing
  rows are never backfilled, only new records get a number going forward).
  Shown in the relevant admin list/detail pages and the storefront RMA/
  withdrawal status pages.
- `Services\InvoiceGenerator::generateForOrder()`'s invoice numbers are
  now issued from this same mechanism instead of the old fixed
  `INV-{year}-{order id}` format, while preserving its existing
  "safe to call twice for the same order" guarantee (it now looks up an
  already-issued number for that order first, and only allocates a new
  one if none exists yet).
- **Order numbers are intentionally NOT included** - they keep their
  existing date+random scheme. A sequential/guessable order number would
  reintroduce the brute-forceable guest-order-lookup issue
  `docs/SECURITY_AUDIT.md` finding #4 already fixed.

## [3.04] - 2026-08-16

Manual verification pass for the 3.02/3.03 audit fixes on a local XAMPP
instance - no code changes, this entry records what was verified.

### Verified
- **Checkout / stock decrement**: placed a real order end-to-end
  (storefront cart -> checkout -> bank transfer); `orders`, `order_items`,
  `payments`, and `inventory_log` all wrote correctly and
  `products.stock_quantity` decremented exactly once, confirming the 3.02
  guarded-UPDATE change is a no-op in the normal (non-race) path.
- **Admin order-status save**: saved an order to paid via the admin UI -
  `orders`/`payments`/`transactions` all committed together; re-saving the
  same already-paid order left the ledger at exactly one row (no
  double-count).
- **Admin RMA-status save**: seeded a ticket and saved a status + resolution
  notes change together via the admin UI - both writes committed.
- **Order-confirmation / invoice-download access control** (finding #4):
  confirmed live - a guest's own just-placed order is viewable from the
  same session (200) and denied from an unrelated session (403 "not
  found"); invoice download correctly denies even the owning guest's own
  session (logged-in owner or admin only, by design) and allows admin
  access.
- **Both race fixes reproduced directly against MySQL**: ran genuinely
  concurrent SQL matching the guarded stock-decrement and
  `Order::markPaid()` statements - in each case exactly one of the two
  concurrent UPDATEs affected a row and the other matched zero, with the
  underlying value never going negative/double-counted - proving the fix
  at the database level, not just by code review.
- Re-verified payment-capture amount/identifier binding in both
  `PayPalGateway::capture()` and `CreditCardGateway::capture()`, the
  rate limiter's IP source (`REMOTE_ADDR`, not a spoofable header), and
  `InventoryAdminController::adjust()`'s existing transaction/ownership
  guards - no issues found.

## [3.03] - 2026-08-16

Second batch of fixes from the in-progress security/bug audit.

### Fixed
- **Payment-capture idempotency race** in `Order::markPaid()`: the
  double-ledger-entry guard (docs/SECURITY_AUDIT.md finding #3) was an
  in-memory check only, so two genuinely concurrent `/checkout/capture`
  requests for the same order (two tabs, a double-submitted return-URL hit
  while the gateway API call was still in flight) could both pass it
  before either had written, each inserting its own "sale" row into the
  `transactions` ledger. The `orders` UPDATE is now conditional
  (`AND payment_status != 'paid'`) with a `rowCount()` check, so whichever
  request loses the race cleanly no-ops instead of double-counting revenue.
- Same "sequential-only" transaction gap as `OrderAdminController::save()`
  (fixed in 3.02) also existed in `RmaAdminController::save()` (status
  transition + resolution notes as two unwrapped statements) - now
  transaction-wrapped the same way.

## [3.02] - 2026-08-16

First batch of fixes from a full security/bug audit (in progress).

### Fixed
- **Stock overselling race condition** in `CheckoutService::placeOrder()`:
  the pre-checkout stock check read `stock_quantity` before the order's DB
  transaction opened, then the actual decrement was an unconditional
  `UPDATE ... SET stock_quantity = stock_quantity - ?`. Two concurrent
  checkouts for the last unit of an item could both pass the check and both
  decrement, driving stock negative and overselling. The three
  stock-decrement statements (`products`, `product_variants`,
  `product_option_values`) are now conditional
  (`AND stock_quantity >= ?`) with a `rowCount()` check - a checkout that
  loses the race now cleanly fails with "just sold out" and rolls back,
  instead of succeeding on stock that was already gone.
- **Inconsistent state on a failed admin order-status save**:
  `OrderAdminController::save()` ran the `orders` UPDATE, the `payments`
  UPDATE, and the `transactions` ledger INSERT as separate, unwrapped
  statements - a failure partway through (e.g. the ledger insert) could
  leave an order marked paid/refunded with no matching ledger entry. Now
  wrapped in one transaction with rollback + an admin-facing error flash on
  failure.
- Stale doc comment in `.htaccess` referencing the now-deleted
  `includes/functions.php` for the CSRF check - updated to reference
  `Core\Csrf`.

## [3.01] - 2026-08-15

Fixes the remaining items from the codebase-wide comment sweep's flagged
findings.

### Fixed
- `ProductAdminController::delete()` deleted a product's DB row without
  cleaning up its uploaded image files - every dependent DB row already
  gets cleaned up automatically by `ON DELETE CASCADE` foreign keys, but
  the actual files on disk never do. Now unlinks every attached
  image/cropped-image file first, same as `ProductImageController`'s own
  single-image delete action already did.
- `CartController::update()` called `Cart::getItems()` (which re-hydrates
  the entire cart from the database) once per posted quantity field
  inside its loop, instead of once total - an O(n²) query pattern for a
  cart with n distinct lines. Hoisted the one needed lookup (product id
  per cart-line key) above the loop.
- `RmaController::submit()` and `WithdrawalController::submit()` both
  created their DB record first, then ran photo-upload/notification-email
  steps that could still throw (this app's PDO connection is configured
  to raise an exception on any SQL error) - a failure there would have
  surfaced as an uncaught 500 even though the ticket/request had already
  been saved, leaving the customer with no confirmation it went through.
  Both now wrap those best-effort steps in a try/catch that logs any
  failure but still shows the normal success confirmation, since the
  record itself is the part that actually matters.
- `ImageCropController` only ever persisted the crop *selection*
  rectangle's size (`crop_width`/`crop_height`), never the *output* size
  it was resized to - so reopening the crop tool on an already-cropped
  image pre-filled the "Output Width"/"Output Height" fields with the
  previous selection's pixel size instead of the previous output size.
  Added two new columns (`crop_target_width`/`crop_target_height`) to
  `product_images` to record that separately.

### Investigated, not a bug
- `AuthController::forgotPassword()`'s rate limiter only records a new
  failed attempt when the request *isn't* already throttled, which looks
  at first glance like a throttled request "does nothing" toward
  extending the lockout. Checked against `login()`'s identical pattern in
  the same file and `Services\RateLimiter`'s sliding-window design (age
  out attempts older than the window, no escalating penalty) - this is
  the intentional, consistent behavior everywhere the class is used, not
  a gap specific to the password-reset form.

## [3.00] - 2026-08-15

A sanctioned exception to the `+0.01` versioning convention (like v2.00
before it) - see [CONTRIBUTING.md](CONTRIBUTING.md#versioning). Removes
every remaining `includes/` class, closing out the "deferred polish" gap
v2.00's CLAUDE.md explicitly called out at the time.

### Removed
- **The `includes/` directory no longer contains any PHP class** - only
  `includes/lang/*.php` (language-string data) is left. Every class that
  used to live there and was still `require_once`'d as-is has been ported
  into the `ShopRex\` namespace under `src/Services/` and is now reached
  through the ordinary autoloader:
  - `includes/Mailer.php` → `Services\Mailer`
  - `includes/InvoiceGenerator.php` → `Services\InvoiceGenerator`
  - `includes/SimplePdf.php` → `Services\SimplePdf`
  - `includes/ImageProcessor.php` → `Services\ImageProcessor`
  - `includes/Cart.php` → deleted outright rather than ported -
    `Models\Cart` (built during the original v2.00 rewrite) already fully
    replaced it; the one remaining live caller of the old static class
    (`Cart::count()` in the storefront header's cart badge) was switched
    to a new `getCartItemCount()` view-helper shim.
  - `includes/GdprTools.php`/`GdprCleanup.php` → deleted outright -
    `Services\GdprService` (also already built during v2.00) already
    independently reimplemented everything in both files; the one
    remaining caller (`admin/cron/gdpr_cleanup.php`) now boots the real
    app container and calls `GdprService::runInactivityCleanup()`
    directly instead of requiring the old files.
  - `includes/functions.php`/`i18n.php` → deleted - every function they
    still exported either already had a `src/view-helpers.php` shim
    (used at runtime by the ported classes above, since none of them
    ever actually required `functions.php` themselves) or was needed
    only by `install.php`, which now carries its own small,
    self-contained copies of `e()`/the CSRF helpers/`redirect()`/
    `writeInstalledConfigFile()` - it still can't use the rest of the
    app's classes, since its job is creating the database/config those
    depend on in the first place.
- Every call site updated accordingly (`CheckoutService`, `GdprService`,
  `PdfDocumentGenerator`, and every controller that sends an email or
  crops an image), and every stale `includes/*.php` reference left behind
  in `CLAUDE.md`, `README.md`, `README.de.md`, and assorted code
  docblocks/comments corrected to point at the new locations.

### Changed
- **No upgrade path from any version before 3.00** - this cutover removed
  the last concrete backward-compatibility affordance the app had (the
  three `try/catch` blocks from v2.09). There is no migrations system;
  `sql/schema.sql` is the current-version-only schema. A pre-3.00 site
  must be treated as a fresh install. Starting from 3.00, ordinary
  `+0.01` point releases go back to being the expected, supported
  upgrade path (as they already were between 2.01 and 2.09) - see
  [CONTRIBUTING.md](CONTRIBUTING.md#versioning) for the full policy.

### Verified
- `php -l` on all 34 touched/added PHP files.
- A live, isolated fresh-install run through `install.php`'s full 3-step
  wizard (requirements check → database setup → admin account creation),
  confirming its now-self-contained CSRF/`e()`/`writeInstalledConfigFile()`
  copies work exactly as before.
- A real end-to-end checkout (add to cart → place a bank-transfer order)
  through the live HTTP front controller, confirming `Services\InvoiceGenerator`
  generated and saved a PDF and `Services\Mailer` rendered, logged, and
  attempted to send the order confirmation email - both via the real
  `Services\CheckoutService` call path, not a simulation.
- The storefront cart badge (`getCartItemCount()`) reflecting a real
  added item.
- `admin/cron/gdpr_cleanup.php` running successfully end-to-end through
  the real app container.
- A full storefront + admin route sweep and an Apache error-log check,
  both clean.

## [2.09] - 2026-08-15

### Removed
- `includes/PaymentGateway.php` - confirmed dead code, superseded by
  `src/Payment/*` since the v2.00 rewrite and referenced nowhere else
  (`src/container.php` never loaded it). Updated the remaining stale
  references to it in `CLAUDE.md`, `includes/functions.php`,
  `README.md`, and `README.de.md` to point at `src/Payment/` instead
  (that "Payments"/"Test users" README section had been stale since the
  v2.00 cutover, still describing the pre-rewrite gateway file and the
  removed `checkout_process.php` route).
- Three `try { ... } catch (\Throwable $e) { /* invoices table not
  present yet */ }` blocks (`AccountController::index()`,
  `OrderController::confirmation()`, `Mailer::sendOrderConfirmation()`) -
  defensive tolerance for running the app against a database that
  predates the `invoices` table, which has no other support anywhere in
  the app (no migrations system, no version-upgrade wizard - `sql/schema.sql`
  is the only schema source and always includes it). All three are now
  plain, unconditional queries.
- `TaxRateAdminController`'s injected `TaxCalculator` dependency, which
  was never actually used anywhere in the class.

## [2.08] - 2026-08-15

### Fixed
- `includes/InvoiceGenerator.php` only had `en`/`de` invoice label sets -
  a French order's generated PDF invoice was entirely in English. Added
  a full `fr` label set.
- `includes/Mailer.php`'s order-confirmation email had several hardcoded
  English strings that never went through `__()`: the order-items table's
  column headers ("Item"/"Qty"/"Price") and totals rows ("Subtotal"/
  "Shipping"/"Tax"/"Total"), plus the bank-transfer and pay-by-invoice
  payment instructions block. Both now reuse the exact same translation
  keys as the storefront order confirmation page, so the on-screen page
  and the emailed confirmation say the same thing in the same language.
  Verified via a standalone script that calls both functions directly
  with a French order and checks every label made it into the generated
  PDF/HTML - German re-checked too, to confirm it was unaffected.

## [2.07] - 2026-08-15

### Added
- Thorough, plain-language comments and docblocks across the entire
  codebase (157 files: `src/Core`, `src/Support`, `src/Models`,
  `src/Services`, `src/Payment`, every `Controllers\Storefront`/
  `Controllers\Admin` class, every view under `src/Views/`, `src/bootstrap.php`/
  `container.php`/`view-helpers.php`/`routes/*.php`, the kept legacy
  `includes/*.php` classes, and the three entry points) - every class,
  method, and non-trivial line now explains what it does and why, aimed
  at a newcomer being able to safely extend the app. Comments-only: no
  logic, behavior, or output changed anywhere (verified per-file via
  `php -l` and a full-diff review confirming every removed line was
  itself a comment being expanded).

### Fixed
- Two dead-code findings surfaced while adding these comments were left
  as-is (out of scope for a comments-only pass) but are worth a look:
  `includes/PaymentGateway.php` is unreferenced anywhere (superseded by
  `src/Payment/*`), and `TaxRateAdminController`'s injected
  `TaxCalculator` is never used. Also flagged, not yet fixed: missing
  rate-limit lockout extension in `AuthController::forgotPassword()`,
  an O(n²)-ish re-hydration pattern in `CartController::update()`,
  `RmaController::submit()` creating a ticket before its photo-upload/
  email step, `ProductAdminController::delete()` not guarding against a
  still-referenced product, `includes/InvoiceGenerator.php` having no
  French label set (French orders get an English invoice), hardcoded
  English strings in `includes/Mailer.php`'s order-confirmation email
  (item table + bank-transfer/invoice instructions), and
  `ImageCropController` not persisting the crop tool's chosen output
  dimensions (only the selection rectangle).

## [2.06] - 2026-08-15

### Fixed
- `src/Views/storefront/page/not_found.php` and `category/not_found.php`
  showed a hardcoded English "could not be found" message regardless of
  the storefront's active language, unlike their `product/`/`order/`
  siblings which already went through `__()`. Added `page.not_found_text`/
  `category.not_found_text` keys (en/de/fr) and switched both views to
  use them. Found during a documentation pass over the storefront views.

## [2.05] - 2026-08-15

### Added
- `sql/seed_demo.sql`'s three demo products (and their Size/Color options)
  now carry German and French translations - previously the optional demo
  data had none at all, so installing with it and switching the storefront
  to DE/FR silently fell back to the English text everywhere (working as
  designed via `Services\TranslationOverlay`, but making the trilingual
  feature look untested rather than just untranslated on a fresh demo
  install). Size letters (S/M/L) are left untranslated on purpose - they're
  the same abbreviation in all three languages, so that's the fallback
  behavior in action, not a gap. Category names stay English-only by
  design either way (see `category_translations`' schema comment).

## [2.04] - 2026-08-15

### Added
- The `/legal/{type}` download route (Admin -> Legal Documents' uploaded-
  or-generated PDFs) is now actually linked from the storefront: the
  footer's "Links" column lists every document type currently on offer,
  each pointing at its own `/legal/{type}`. Since `type` is admin-defined
  free text (not a fixed set), the list is built dynamically
  (`Models\LegalDocument::allForLanguage()`) rather than hardcoded -
  same current-language -> shop-default-language -> any fallback as a
  single document's own lookup. Previously the route existed and worked
  but nothing in the UI ever pointed at it.

## [2.03] - 2026-08-15

### Fixed
- A full sweep for links the v2.00 cutover missed (beyond `install.php`'s,
  fixed in 2.02):
  - The seeded "Home" and "Contact" menu items (`sql/schema.sql`, and the
    already-installed database) pointed at `index.php`/`contact.php`
    instead of `/`/`contact` - every fresh install's default nav "Home"
    link 404'd.
  - `PayPalGateway`/`CreditCardGateway`'s `cancel_url` still pointed at
    `/checkout.php?cancelled=1` - cancelling a PayPal or Stripe payment
    and being sent back to the shop hit a 404 instead of the cart.
  - Three admin-facing help strings (all three languages) still described
    the old URL shapes: the Pages slug hint (`/page.php?slug=...` instead
    of `/page/...`), the "test user created" message (`/login.php`
    instead of `/login`), and the custom menu-link URL field's example
    (`index.php`, which - per `MenuTreeService::resolveUrl()` - actually
    resolves to `/index.php` and 404s; now suggests a blank value for the
    homepage instead).
  - `includes/PaymentGateway.php` (the pre-rewrite payment class) still
    has the same stale paths internally, but is confirmed dead code -
    nothing `require`s it since `src/Payment/*` took over - so it was left
    alone rather than edited for its own sake.

## [2.02] - 2026-08-15

### Fixed
- `install.php`'s "already installed" and "setup complete" screens both
  linked to `admin/login.php` and `index.php` - the exact two `.php`-
  suffixed paths the v2.00 cutover removed. `install.php` wasn't rewritten
  as part of that cutover (it's a standalone script that has to run
  before the rest of the app's dependencies exist), so these two
  hardcoded links were missed. Now point at `admin/login` and `./`.

## [2.01] - 2026-08-15

### Fixed
- `detectSiteUrl()` (`config/config.php`, prefills the installer's Site
  URL field) dropped the subdirectory whenever the project root itself
  was reached through a symlinked/junctioned web root - a common local
  setup (e.g. XAMPP's `htdocs/shopRex` pointed at the real project
  directory via a symlink), since it compared `DOCUMENT_ROOT` against a
  PHP-resolved (symlink-following) project path that no longer shared a
  prefix with it. Found by running a genuine fresh install through the
  wizard for the first time since the v2.00 rewrite. Now derived from
  `$_SERVER['SCRIPT_NAME']` instead, which stays correct regardless of
  symlinks.

## [2.00] - 2026-08-14

A full architectural rewrite from procedural PHP to an OOP structure, plus
a new legal/compliance domain (RMA tickets, right of withdrawal, contact
form, legal documents). An explicit, one-time exception to the `+0.01`
versioning convention below - see
[CONTRIBUTING.md](CONTRIBUTING.md#versioning).

### Changed - architecture
- Every top-level `.php` page is gone. `index.php`/`admin/index.php` are
  now thin front controllers dispatching through a hand-rolled `Router`
  (`src/routes/web.php`/`admin.php`) - adding a page is a route
  registration, not a new file. Zero Composer/npm dependencies, same as
  before.
- `includes/functions.php`'s 62 procedural functions are ported into real
  classes under `src/`: `Models\*` (Product, Category, Cart, Order,
  Customer, ShippingMethod, TaxRate, MenuItem, Page, ...),
  `Services\*` (CategoryTreeService, MenuTreeService, TaxCalculator,
  DiscountCalculator, ShippingCalculator, TranslationOverlay, CheckoutService,
  InvoiceService, Mailer, GdprService, RateLimiter, SettingsRepository,
  I18n, PdfDocumentGenerator, ...), `Payment\*Gateway` (PayPal/CreditCard/
  BankTransfer/Invoice/Test, one interface, `capture()` on the two that
  support it), and a matching `Controllers\Storefront\*`/`Controllers\Admin\*`
  pair per page. `includes/functions.php` itself is pruned to the handful
  of functions still needed by `install.php` and the few small,
  already-proper classes kept as-is (`Cart.php`, `Mailer.php`,
  `InvoiceGenerator.php`, `SimplePdf.php`, `ImageProcessor.php`,
  `GdprTools.php`, `GdprCleanup.php`, `PaymentGateway.php`).
- Concrete use of inheritance: `Models\CustomerRequest` (abstract) is the
  shared base for the new `WithdrawalRequest` and `RmaTicket` models -
  common status-transition/approve/reject behavior, subtype-specific
  fields and eligibility rules.
- Storefront and admin theming go through a dedicated `Core\Renderer` +
  `Core\ThemeManager`: a theme *package* (`themes/<key>/theme.json` +
  `style.css`, still web-servable) can override any of
  `header.php`/`footer.php`/`home.php` under
  `src/Views/storefront/theme/<key>/`, falling back to the `default`
  package for whatever it doesn't provide - the same mechanism the
  built-in "Sidebar Filters" package already used, now fully inside the
  OOP view layer instead of a handful of untouched procedural files.
- Clean URLs throughout (`/product/{slug}`, `/category/{slug}`,
  `/admin/orders/{id}`, ...) - no more `?slug=`/`?category=<id>`-style
  query strings or `.php`-suffixed paths anywhere in the app, including
  every internal link generator (nav menus, breadcrumbs, emails, PDFs).
- `.htaccess` gained a rewrite block for the two front controllers, and a
  new `src/.htaccess` blocking all direct access to the `src/` tree
  (matching the existing `config/`/`includes/`/`sql/` posture) - closes an
  info-disclosure gap where an uncaught error hit directly could leak a
  full filesystem path.

### Added
- Contact form (rate-limited, honeypot field), with an admin inbox
  (Admin → Contact Messages).
- Functional, self-service right of withdrawal: a customer can open an
  eligible order and submit a withdrawal request (which items, an
  optional reason); admin reviews/approves/rejects it (Admin →
  Withdrawals) with an optional notification email. Hygiene-flagged items
  are excluded from what can be withdrawn, enforced server-side.
- RMA / defect tickets: a customer can report a problem with a specific
  order item, choosing statutory or manufacturer warranty, with up to 5
  photo attachments; eligibility is computed from the product's
  configured warranty length and the order date, re-verified server-side
  on submission. Admin reviews/resolves tickets (Admin → RMA Tickets)
  with resolution notes and an optional notification email.
- Per-product warranty/battery/hygiene fields (Admin → Products → edit):
  statutory and manufacturer warranty length in months, manufacturer
  warranty notes, "contains a battery" and "hygiene product" flags -
  surfaced on the product page and factored into RMA eligibility and
  withdrawal exclusion.
- Legal documents (Admin → Legal Documents): a document per (type,
  language) either uploaded as a PDF (extension + content-sniffed, same
  posture as product image uploads) or generated on the fly from typed
  text via the existing dependency-free PDF writer - downloadable at
  `/legal/{type}`.
- Company/legal invoice fields (Admin → Settings): legal company name,
  VAT ID, registration number, printed on generated invoices when filled
  in.
- `admin/login`/`admin/logout` are now real routes backed by
  `Controllers\Admin\AdminAuthController` (previously only reachable via
  the standalone procedural `admin/login.php`).

### Fixed
- Admin sidebar nav "active" highlighting, which never worked correctly
  for a detail/edit page (e.g. `/admin/orders/5`) even before this
  rewrite - now correctly highlights the closest-matching section on any
  route depth.
- Admin → Settings' layout/theme-package picker could never actually list
  a non-default theme package, because it read from the wrong
  `ThemeManager` instance - it silently only ever showed "Default".

## [1.01] - 2026-08-14

### Added
- [claude_architecture.md](claude_architecture.md) - guidance for Claude Code (and similar coding
  agents) working in this repository: common commands, the versioning
  convention, and the cross-file architecture notes (bootstrap/page model,
  `getSetting()` caching gotcha, theme resolution, admin RBAC, the i18n
  and product/option translation systems, payment gateway capture
  security, cart stock-scoping security, and settings save patterns).

## [1.00] - 2026-08-14

Initial tagged release - the project in its state at the point versioning
started, covering everything built up to here:

### Added
- Full storefront + back office: product catalog with unlimited category
  nesting, options/variants with per-combination stock, session cart,
  checkout with PayPal/Stripe/bank transfer, PDF invoices, editable CMS
  pages and email templates, GDPR self-service export/erasure, admin
  roles (Super Admin/Manager), test accounts for trial orders, and an
  installer-driven setup - see [README.md](README.md)'s Features list for
  the full rundown.
- Trilingual out of the box (English/German/French) across both the
  storefront and back office, with per-language enable/disable from
  Admin → Settings → Languages (down to a single language, which removes
  language-switching UI entirely) and per-language translation of product
  name/short description/description/option labels from Admin → Products
  → edit.
- CMS page seed content (Legal Notice, Privacy Policy, About Us,
  Copyright) in all three languages.
- [README.de.md](README.de.md) - a German translation of the project
  README.

### Security
- CSRF protection, session hardening (`HttpOnly`/`SameSite=Lax`/`Secure`
  cookies, session-fixation defenses), prepared statements throughout, and
  `.htaccess` hardening (security headers, a CSP, blocked direct access to
  `config/`/`includes/`/`sql/`, blocked PHP execution under `uploads/`).
- See [docs/SECURITY_AUDIT.md](docs/SECURITY_AUDIT.md) for the full audit
  and the fixes it produced: a cart price-manipulation bug, payment
  capture not being bound to its order (and not being idempotent), an
  unauthenticated order-confirmation IDOR, missing login rate limiting,
  and image uploads trusted by extension alone rather than content.
