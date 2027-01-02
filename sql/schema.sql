-- ============================================================
-- shopRex - basic PHP/MySQL online shop framework
-- Database schema (structure + defaults only - no admin account,
-- no demo content; both are created by the install wizard).
--
-- You normally never run this by hand - visit install.php in a
-- browser and it is imported for you. Manual import (advanced/
-- unattended setups only):
--   mysql -u root -p your_db_name < sql/schema.sql
--   mysql -u root -p your_db_name < sql/seed_demo.sql   (optional demo content)
-- ============================================================

-- ------------------------------------------------------------
-- The shops. One installation runs any number of them: each has its own
-- address, a domain and/or a folder, and with it its own customers, orders,
-- pages, menus, emails, shipping methods, coupons and settings (shop_id in
-- those tables). Products and categories belong to all shops together;
-- product_shops and category_shops say where they are offered.
-- ------------------------------------------------------------
CREATE TABLE shops (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    -- Its name in the back office; customers see the setting shop_name
    name VARCHAR(100) NOT NULL UNIQUE,
    -- Without a slash at the end, e.g. https://example.com/outlet
    url VARCHAR(190) NOT NULL UNIQUE,
    -- The back office is reached at the address of this one
    is_main TINYINT(1) NOT NULL DEFAULT 0,
    -- 0 = switched off: its address answers "not found"
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO shops (id, name, url, is_main) VALUES (1, 'shopRex', 'http://localhost', 1);

-- ------------------------------------------------------------
-- Categories (unlimited nesting via self-referencing parent_id)
-- ------------------------------------------------------------
CREATE TABLE categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    parent_id INT UNSIGNED NULL,
    name VARCHAR(150) NOT NULL,
    slug VARCHAR(160) NOT NULL UNIQUE,
    image_path VARCHAR(255) NULL, -- in uploads/products/, like product images
    -- Order among its siblings; equal numbers are sorted by name.
    sort_order INT NOT NULL DEFAULT 0,
    -- 0 hides it and everything below it from menus and lists. Its products
    -- can still be found.
    is_visible TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (parent_id) REFERENCES categories(id) ON DELETE SET NULL,
    INDEX idx_categories_parent (parent_id)
) ENGINE=InnoDB;

-- Per-language overrides for a category - one row per (category_id,
-- language), same pattern the `pages` table uses for (slug, language).
-- `name` mirrors products.name/product_translations.name: categories.name
-- always holds the shop's DEFAULT-language name (unchanged, still what
-- drives the slug); this table holds every OTHER language's name, and is
-- looked up with a fallback to the default name when a translation hasn't
-- been entered yet - see Services\CategoryTreeService::overlayNames() and
-- Services\TranslationOverlay::applyToProduct() for the equivalent product
-- logic this mirrors. `intro_text` is the older field here (an optional
-- blurb shown above the product grid when browsing this category) and
-- keeps its own separate fallback-to-nothing behavior (blank is a valid
-- "no intro text" state, unlike name which always falls back to the
-- default-language name rather than ever rendering blank).
CREATE TABLE category_translations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id INT UNSIGNED NOT NULL,
    language VARCHAR(5) NOT NULL,
    name VARCHAR(150) NULL,
    intro_text TEXT NULL,
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE,
    UNIQUE KEY uniq_category_lang (category_id, language)
) ENGINE=InnoDB;

-- Addresses that products and categories had before they were renamed. Links
-- to them are redirected (Support\FormerAddress).
CREATE TABLE former_addresses (
    type ENUM('product','category') NOT NULL,
    slug VARCHAR(220) NOT NULL,
    record_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (type, slug),
    INDEX idx_former_addresses_record (type, record_id)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- VAT / tax rates (Admin -> Settings -> "Enable VAT", Admin -> Tax Rates).
-- When vat_enabled=0 (settings table), rates are ignored everywhere and
-- prices are shown/charged as entered, tax-free.
-- ------------------------------------------------------------
CREATE TABLE tax_rates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    rate DECIMAL(5,2) NOT NULL,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO tax_rates (id, name, rate, is_default) VALUES
    (1, 'Standard', 19.00, 1),
    (2, 'Reduced', 7.00, 0);

-- Names in the other languages, like menu_item_translations
CREATE TABLE tax_rate_translations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tax_rate_id INT UNSIGNED NOT NULL,
    language VARCHAR(5) NOT NULL,
    name VARCHAR(150) NULL,
    FOREIGN KEY (tax_rate_id) REFERENCES tax_rates(id) ON DELETE CASCADE,
    UNIQUE KEY uniq_tax_rate_lang (tax_rate_id, language)
) ENGINE=InnoDB;

INSERT INTO tax_rate_translations (tax_rate_id, language, name) VALUES
    (1, 'de', 'Regelsteuersatz'), (1, 'fr', 'Taux normal'),
    (1, 'es', 'Tipo general'), (1, 'nl', 'Standaardtarief'), (1, 'pl', 'Stawka podstawowa'),
    (2, 'de', 'Ermäßigter Steuersatz'), (2, 'fr', 'Taux réduit'),
    (2, 'es', 'Tipo reducido'), (2, 'nl', 'Verlaagd tarief'), (2, 'pl', 'Stawka obniżona');

-- ------------------------------------------------------------
-- Products
-- ------------------------------------------------------------
-- discount_* configures an optional promotional price, active only within
-- discount_starts_at/discount_ends_at when set (NULL on either side means
-- unbounded in that direction). available_from/available_until control
-- whether the product is visible/reachable at all (outside that window it
-- behaves as if it didn't exist, same as status != 'active') - use this to
-- schedule a product to go live or expire on a specific date.
CREATE TABLE products (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id INT UNSIGNED NULL,
    sku VARCHAR(64) NOT NULL UNIQUE,
    name VARCHAR(200) NOT NULL,
    slug VARCHAR(220) NOT NULL UNIQUE,
    short_description VARCHAR(500) NULL,
    description TEXT NULL,
    price DECIMAL(12,4) NOT NULL DEFAULT 0.0000,
    discount_type ENUM('none','percent','fixed') NOT NULL DEFAULT 'none',
    discount_value DECIMAL(10,2) NULL,
    discount_starts_at DATETIME NULL,
    discount_ends_at DATETIME NULL,
    available_from DATETIME NULL,
    available_until DATETIME NULL,
    -- Four decimals, so that every price including tax can be met: with two,
    -- 9.99 at 19 % would come out as 9.98. discount_value is a per cent
    -- value or an amount including tax.
    -- price is always stored NET (before tax) - the canonical value used
    -- everywhere in calculations. price_entry_mode only remembers which
    -- field the admin last typed into (Admin -> Products -> edit), so the
    -- form can show it back to them the way they expect.
    tax_rate_id INT UNSIGNED NULL,
    price_entry_mode ENUM('net','gross') NOT NULL DEFAULT 'net',
    -- What the cheapest and the dearest choice of options add to the price,
    -- including tax; kept up to date by Services\ProductOptions.
    surcharge_from DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    surcharge_to DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    -- Only counts for a product without options, see product_variants.
    stock_quantity INT NOT NULL DEFAULT 0,
    stock_threshold INT NOT NULL DEFAULT 5,
    -- NULL = no cap beyond whatever stock allows (Admin -> Products -> edit).
    max_order_quantity INT UNSIGNED NULL,
    -- At least this many, and only in steps of this many (packaging unit)
    min_order_quantity INT UNSIGNED NULL,
    quantity_step INT UNSIGNED NULL,
    weight_kg DECIMAL(8,2) NULL,
    -- Working days; NULL = the shop's usual delivery time (settings).
    delivery_days_min SMALLINT UNSIGNED NULL,
    delivery_days_max SMALLINT UNSIGNED NULL,
    -- What one piece contains, for the price per kg/l/m/m2 (Support\BasePrice).
    content_amount DECIMAL(10,3) UNSIGNED NULL,
    content_unit ENUM('g','kg','ml','l','cm','m','m2') NULL,
    status ENUM('active','draft','archived') NOT NULL DEFAULT 'active',
    -- Warranty/battery/hygiene disclosure fields (Admin -> Products
    -- -> edit). statutory_warranty_months defaults to the EU minimum (24) -
    -- the app doesn't enforce jurisdiction-specific legal minimums, this is
    -- an editable starting default like the rest of the seeded legal
    -- content (see the `pages` seed rows below). manufacturer_warranty_months
    -- NULL = no manufacturer warranty offered beyond the statutory one.
    statutory_warranty_months INT UNSIGNED NOT NULL DEFAULT 24,
    manufacturer_warranty_months INT UNSIGNED NULL,
    manufacturer_warranty_notes VARCHAR(500) NULL,
    -- Take-back notice for batteries: on the product page (with a link to the
    -- 'battery-return' page below), in the cart and at the checkout.
    contains_battery TINYINT(1) NOT NULL DEFAULT 0,
    -- Excludes this item from the withdrawal flow once unsealed, for
    -- health/hygiene reasons (Art. 16(e) Consumer Rights Directive /
    -- §312g Abs. 2 Nr. 3 BGB) - enforced server-side in
    -- Controllers\Storefront\WithdrawalController, not just hidden client-side.
    is_hygiene_product TINYINT(1) NOT NULL DEFAULT 0,
    -- Sold as a download (product_files below): no stock, no shipping
    is_digital TINYINT(1) NOT NULL DEFAULT 0,
    license_mode VARCHAR(10) NOT NULL DEFAULT 'none', -- or 'pool', 'manual', 'generated', see Services\LicenseKeys
    -- Kept up to date by Services\Reviews: approved reviews only
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL,
    FOREIGN KEY (tax_rate_id) REFERENCES tax_rates(id) ON DELETE SET NULL,
    INDEX idx_products_status (status),
    INDEX idx_products_price (price)
) ENGINE=InnoDB;

-- Per-language overrides for name/short_description/description - only
-- ever holds languages OTHER than the site's default language; the
-- default-language content lives on the products row itself (same
-- "base table = default language, translation table = everything else"
-- split used for category_translations.intro_text). A NULL/blank field
-- here falls back to the products column of the same name - see
-- applyProductTranslation() in src/Services/. One row per
-- (product, language).
CREATE TABLE product_translations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id INT UNSIGNED NOT NULL,
    language VARCHAR(5) NOT NULL,
    name VARCHAR(200) NULL,
    short_description VARCHAR(500) NULL,
    description TEXT NULL,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    UNIQUE KEY uniq_product_lang (product_id, language)
) ENGINE=InnoDB;

-- What customers of a digital product may download (Services\Downloads).
-- The file is storage/downloads/<stored_name>, file_name what it is called
-- for the customer.
CREATE TABLE product_files (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id INT UNSIGNED NOT NULL,
    file_name VARCHAR(150) NOT NULL,
    stored_name CHAR(32) NOT NULL UNIQUE,
    file_size BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- image_path is always the original upload; cropped_path (if set) is a
-- generated derivative in the exact crop_w x crop_h dimensions chosen in
-- the back office and is what the frontend gallery/thumbnails display.
CREATE TABLE product_images (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id INT UNSIGNED NOT NULL,
    image_path VARCHAR(255) NOT NULL,
    cropped_path VARCHAR(255) NULL,
    description VARCHAR(255) NULL,
    -- The crop SELECTION rectangle (in the original image's own pixel
    -- coordinates) - what the admin dragged out in the Cropper.js widget.
    crop_x INT UNSIGNED NULL,
    crop_y INT UNSIGNED NULL,
    crop_width INT UNSIGNED NULL,
    crop_height INT UNSIGNED NULL,
    -- The chosen OUTPUT/target size the selection above was resized to -
    -- a deliberately separate pair of columns from crop_width/crop_height
    -- above (which stays the *selection* size, not the size it was scaled
    -- to), so Controllers\Admin\ImageCropController can pre-fill the
    -- "Output Width/Height" fields with what was actually used last time
    -- when an admin reopens the crop tool, instead of the selection size.
    crop_target_width INT UNSIGNED NULL,
    crop_target_height INT UNSIGNED NULL,
    sort_order INT NOT NULL DEFAULT 0,
    is_primary TINYINT(1) NOT NULL DEFAULT 0,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Product options, e.g. "Size", "Color"
CREATE TABLE product_options (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id INT UNSIGNED NOT NULL,
    name VARCHAR(100) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    image_id INT UNSIGNED NULL,  -- shown when something is chosen for this option
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (image_id) REFERENCES product_images(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Values for each option, e.g. "S","M","L" or "Red","Blue"
CREATE TABLE product_option_values (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_option_id INT UNSIGNED NOT NULL,
    value VARCHAR(100) NOT NULL,
    price_modifier DECIMAL(10,2) NOT NULL DEFAULT 0.00, -- surcharge including tax
    sort_order INT NOT NULL DEFAULT 0,
    FOREIGN KEY (product_option_id) REFERENCES product_options(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Per-language override for an option group's name (e.g. "Size" -> "Größe").
-- Rewritten on every product save (Services\ProductOptions): the form
-- submits the fields of every language each time, not just the active tab, so
-- translations survive a save that only changed the price.
CREATE TABLE product_option_translations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_option_id INT UNSIGNED NOT NULL,
    language VARCHAR(5) NOT NULL,
    name VARCHAR(100) NOT NULL,
    FOREIGN KEY (product_option_id) REFERENCES product_options(id) ON DELETE CASCADE,
    UNIQUE KEY uniq_option_lang (product_option_id, language)
) ENGINE=InnoDB;

-- Per-language override for one option value (e.g. "Red" -> "Rot").
CREATE TABLE product_option_value_translations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_option_value_id INT UNSIGNED NOT NULL,
    language VARCHAR(5) NOT NULL,
    value VARCHAR(100) NOT NULL,
    FOREIGN KEY (product_option_value_id) REFERENCES product_option_values(id) ON DELETE CASCADE,
    UNIQUE KEY uniq_value_lang (product_option_value_id, language)
) ENGINE=InnoDB;

-- A "variant" is one full combination of option values (one value from
-- every option group the product has) - this is the real stock-tracking
-- unit once a product has any options, replacing the old "stock per single
-- option value, take the min() across the chosen ones" approximation (see
-- src/Models/Cart.php). A single-option-group product (e.g. just "Size") gets
-- one variant per size, so "individual option" and "combination" share the
-- same mechanism instead of two parallel ones.
CREATE TABLE product_variants (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id INT UNSIGNED NOT NULL,
    stock_quantity INT NOT NULL DEFAULT 0,
    sku VARCHAR(64) NULL UNIQUE, -- NULL = that of the product
    image_id INT UNSIGNED NULL,  -- shown when this combination is chosen
    sort_order INT NOT NULL DEFAULT 0,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (image_id) REFERENCES product_images(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Join table: which option value(s) make up each variant. A product with
-- two option groups (Size, Color) has two rows per variant here (one per
-- group); a product with one option group has one row per variant.
CREATE TABLE product_variant_values (
    product_variant_id INT UNSIGNED NOT NULL,
    product_option_value_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (product_variant_id, product_option_value_id),
    FOREIGN KEY (product_variant_id) REFERENCES product_variants(id) ON DELETE CASCADE,
    FOREIGN KEY (product_option_value_id) REFERENCES product_option_values(id) ON DELETE CASCADE,
    INDEX idx_product_variant_values_value (product_option_value_id)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Customers
-- ------------------------------------------------------------
-- is_test_account customers (created via Admin -> Customers -> Test Users)
-- can place trial orders that behave like the real checkout flow but never
-- touch stock counts, never call a real payment gateway, and are excluded
-- from financial reporting. See orders.is_test_order.
-- language is the customer's preferred language at signup (their session
-- language then) - used to pick which language emails/invoices are sent in.
-- password_reset_*/last_login_at back the forgot-password flow and the
-- GDPR inactivity automation (see bin/shoprex cron:gdpr).
CREATE TABLE customers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    shop_id INT UNSIGNED NOT NULL DEFAULT 1, -- the shop it belongs to
    -- Format: Admin -> Numbering (Services\NumberSequenceService).
    customer_number VARCHAR(50) NOT NULL UNIQUE,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    email VARCHAR(190) NOT NULL, -- once per shop, so the same person can be a customer of several
    password_hash VARCHAR(255) NOT NULL,
    phone VARCHAR(40) NULL,
    language VARCHAR(5) NOT NULL DEFAULT 'en',
    status ENUM('active','blocked') NOT NULL DEFAULT 'active',
    is_test_account TINYINT(1) NOT NULL DEFAULT 0,
    -- Grants this one customer the "purchase on invoice" payment method at
    -- checkout (Admin -> Customers -> [customer] -> Payment). Off by
    -- default for everyone - an explicit per-customer trust decision, not a
    -- site-wide payment option (see payment_method ENUM on orders/payments).
    can_pay_on_invoice TINYINT(1) NOT NULL DEFAULT 0,
    -- Companies (Services\Companies). pending: registered, waiting for staff
    company_status ENUM('none','pending','approved','rejected') NOT NULL DEFAULT 'none',
    company VARCHAR(150) NULL,
    vat_id VARCHAR(20) NULL,
    vat_id_checked_at DATETIME NULL,  -- when it was confirmed to be valid
    buyer_reference VARCHAR(50) NULL, -- on electronic invoices, e.g. the Leitweg-ID of an authority
    customer_group_id INT UNSIGNED NULL,
    password_reset_token VARCHAR(64) NULL,
    password_reset_expires_at DATETIME NULL,
    -- A new address counts only once the link sent to it was opened.
    pending_email VARCHAR(190) NULL,
    pending_email_token VARCHAR(64) NULL,
    pending_email_expires_at DATETIME NULL,
    -- Version of the terms this customer has agreed to last, and when (terms_versions)
    terms_version_id INT UNSIGNED NULL,
    terms_accepted_at DATETIME NULL,
    last_login_at DATETIME NULL,
    deletion_warning_sent_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_customer_email (shop_id, email),
    INDEX idx_customers_reset_token (password_reset_token),
    FOREIGN KEY (shop_id) REFERENCES shops(id)
) ENGINE=InnoDB;

-- Addresses a customer saved to choose from at the checkout (Services\AddressBook).
-- Orders keep a copy of their own, so changing one here doesn't change old orders.
CREATE TABLE customer_addresses (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id INT UNSIGNED NOT NULL,
    full_name VARCHAR(150) NOT NULL,
    address_line1 VARCHAR(200) NOT NULL,
    address_line2 VARCHAR(200) NULL,
    city VARCHAR(100) NOT NULL,
    postal_code VARCHAR(20) NOT NULL,
    country VARCHAR(100) NOT NULL,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Admin users (back office). Roles are enforced in application code
-- (see src/Core/Auth/AdminAuth.php):
--   super_admin - full access, incl. managing other admin accounts
--   manager     - products, stock, pages and orders, no settings or finance
--   support     - sees orders, handles withdrawals, claims and messages
-- The exact list: src/Core/Auth/AdminAuth.php.
-- The first super_admin is created by the install wizard, not here.
-- ------------------------------------------------------------
CREATE TABLE admin_users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL UNIQUE,
    email VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('super_admin','manager','support') NOT NULL DEFAULT 'manager',
    -- 1 = works for every shop, also for future ones; 0 = only for those in
    -- admin_user_shops. A Super Admin always works for all of them.
    all_shops TINYINT(1) NOT NULL DEFAULT 1,
    status ENUM('active','disabled') NOT NULL DEFAULT 'active',
    -- Two-factor sign-in (Services\TwoFactor); NULL = off. The last used time
    -- step makes every code work only once; recovery codes are stored hashed.
    totp_secret VARCHAR(64) NULL,
    totp_last_step INT UNSIGNED NULL,
    totp_recovery TEXT NULL,
    password_reset_token VARCHAR(64) NULL,
    password_reset_expires_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_login DATETIME NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Every version of the terms (the page "terms-conditions"), so that the shop
-- can show what a customer agreed to - see src/Services/Terms.php
-- ------------------------------------------------------------
CREATE TABLE terms_versions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    shop_id INT UNSIGNED NOT NULL DEFAULT 1, -- the shop it belongs to
    text_hash CHAR(64) NOT NULL,                -- of all languages together
    must_accept TINYINT(1) NOT NULL DEFAULT 0,  -- customers with an account have to agree again
    notified_at DATETIME NULL,                  -- when the emails about it were put in the queue
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES admin_users(id) ON DELETE SET NULL,
    FOREIGN KEY (shop_id) REFERENCES shops(id)
) ENGINE=InnoDB;

CREATE TABLE terms_version_texts (
    terms_version_id INT UNSIGNED NOT NULL,
    language VARCHAR(5) NOT NULL,
    title VARCHAR(200) NOT NULL,
    content LONGTEXT NOT NULL,
    PRIMARY KEY (terms_version_id, language),
    FOREIGN KEY (terms_version_id) REFERENCES terms_versions(id) ON DELETE CASCADE
) ENGINE=InnoDB;
ALTER TABLE customers ADD FOREIGN KEY (terms_version_id) REFERENCES terms_versions(id) ON DELETE SET NULL;

-- The newsletter, see Services\Newsletter
CREATE TABLE newsletter_subscribers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    shop_id INT UNSIGNED NOT NULL DEFAULT 1, -- the shop it belongs to
    email VARCHAR(190) NOT NULL,
    language VARCHAR(5) NOT NULL DEFAULT 'en',
    token CHAR(32) NOT NULL UNIQUE, -- in the links for confirming and leaving
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    confirmed_at DATETIME NULL,     -- only who has confirmed gets a newsletter
    FOREIGN KEY (shop_id) REFERENCES shops(id),
    UNIQUE KEY uniq_subscriber_email (shop_id, email)
) ENGINE=InnoDB;

CREATE TABLE newsletters (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    shop_id INT UNSIGNED NOT NULL DEFAULT 1, -- the shop it belongs to
    subject VARCHAR(200) NOT NULL,
    language VARCHAR(5) NULL,       -- for subscribers of this language; none: for all
    content MEDIUMTEXT NOT NULL,
    recipients INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    sent_at DATETIME NULL,          -- none: a draft
    FOREIGN KEY (shop_id) REFERENCES shops(id)
) ENGINE=InnoDB;

-- Emails to many people, sent bit by bit - see src/Services/MailQueue.php
CREATE TABLE mail_queue (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kind VARCHAR(20) NOT NULL,     -- what it is about, see Services\MailQueue::send()
    ref_id INT UNSIGNED NOT NULL,  -- e.g. id of the version of the terms
    customer_id INT UNSIGNED NULL,
    subscriber_id INT UNSIGNED NULL, -- instead of a customer, for the newsletter
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_mail_queue_customer (kind, ref_id, customer_id),
    UNIQUE KEY uniq_mail_queue_subscriber (kind, ref_id, subscriber_id),
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    FOREIGN KEY (subscriber_id) REFERENCES newsletter_subscribers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Brute-force throttle for logins, registrations and password resets.
-- One row per failed attempt; see isRateLimited()/recordFailedLoginAttempt()/
-- clearLoginAttempts() in src/Services/. Rows aren't pruned
-- automatically - they age out of every check's time window on their own,
-- but an admin can safely TRUNCATE this table at any time.
-- ------------------------------------------------------------
CREATE TABLE login_attempts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    identifier VARCHAR(191) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_login_attempts_identifier_created (identifier, created_at),
    INDEX idx_login_attempts_created (created_at)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Shipping methods/providers (Admin -> Shipping). A customer picks one of
-- the active methods at checkout; its cost is computed from
-- shipping_weight_tiers against the cart's total weight (sum of each line's
-- products.weight_kg * quantity, NULL weight treated as 0), unless a free
-- shipping condition on the method itself is met first. See
-- Cart::calculateShippingForMethod() in src/Models/Cart.php for the exact
-- algorithm, including how weight beyond the highest tier is handled.
-- ------------------------------------------------------------
CREATE TABLE shipping_methods (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    shop_id INT UNSIGNED NOT NULL DEFAULT 1, -- the shop it belongs to
    name VARCHAR(150) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0,
    -- Free shipping if EITHER condition is met (NULL = that condition is unused).
    free_shipping_min_order_value DECIMAL(10,2) NULL,
    free_shipping_min_quantity INT UNSIGNED NULL,
    -- Once the cart's weight exceeds every tier below, keep adding
    -- extra_weight_step_price on top for every extra_weight_step_kg (or part
    -- thereof) over the top tier's up_to_weight_kg. NULL = no tier above the
    -- highest one defined; heaviest tier's price is used no matter how much
    -- further over it the cart goes.
    extra_weight_step_kg DECIMAL(8,2) NULL,
    extra_weight_step_price DECIMAL(10,2) NULL,
    -- The customer fetches the goods: nothing is sent, and cash on pickup is possible
    is_pickup TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (shop_id) REFERENCES shops(id)
) ENGINE=InnoDB;

-- Weight brackets for a shipping method, e.g. (up_to_weight_kg=2, price=3.90),
-- (up_to_weight_kg=5, price=5.90) - a cart weighing up to 2kg pays 3.90,
-- over 2kg and up to 5kg pays 5.90, and so on; ordered by up_to_weight_kg.
CREATE TABLE shipping_weight_tiers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    shipping_method_id INT UNSIGNED NOT NULL,
    up_to_weight_kg DECIMAL(8,2) NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    FOREIGN KEY (shipping_method_id) REFERENCES shipping_methods(id) ON DELETE CASCADE,
    INDEX idx_shipping_weight_tiers_method (shipping_method_id)
) ENGINE=InnoDB;

-- Shipping method of a new shop: one tier covering any realistic weight.
INSERT INTO shipping_methods (id, name, is_active, sort_order, free_shipping_min_order_value) VALUES
    (1, 'Standard Shipping', 1, 1, 50.00);

-- Names in the other languages, like menu_item_translations. An order keeps
-- the name in its own language (orders.shipping_method_name).
CREATE TABLE shipping_method_translations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    shipping_method_id INT UNSIGNED NOT NULL,
    language VARCHAR(5) NOT NULL,
    name VARCHAR(150) NULL,
    FOREIGN KEY (shipping_method_id) REFERENCES shipping_methods(id) ON DELETE CASCADE,
    UNIQUE KEY uniq_shipping_method_lang (shipping_method_id, language)
) ENGINE=InnoDB;

INSERT INTO shipping_method_translations (shipping_method_id, language, name) VALUES
    (1, 'de', 'Standardversand'), (1, 'fr', 'Livraison standard'),
    (1, 'es', 'Envío estándar'), (1, 'nl', 'Standaardverzending'), (1, 'pl', 'Wysyłka standardowa');
INSERT INTO shipping_weight_tiers (shipping_method_id, up_to_weight_kg, price, sort_order) VALUES
    (1, 1000.00, 4.90, 1);

-- ------------------------------------------------------------
-- Orders
-- ------------------------------------------------------------
CREATE TABLE orders (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    shop_id INT UNSIGNED NOT NULL DEFAULT 1, -- the shop it belongs to
    order_number VARCHAR(32) NOT NULL UNIQUE,
    customer_id INT UNSIGNED NULL,
    guest_email VARCHAR(190) NULL,
    status ENUM('pending','processing','paid','shipped','completed','cancelled','refunded') NOT NULL DEFAULT 'pending',
    -- 'invoice' (Admin -> Settings -> Payment) is only ever offered to a
    -- customer whose account has customers.can_pay_on_invoice = 1 - see
    -- Services\CheckoutService, which re-check that server-side
    -- rather than trusting the submitted payment_method.
    payment_method VARCHAR(30) NOT NULL, -- key of Payment\PaymentMethods::ALL
    payment_status ENUM('pending','paid','failed','refunded') NOT NULL DEFAULT 'pending',
    -- Placed by an is_test_account customer: no real gateway call was made,
    -- stock was not decremented, and this order is excluded from every
    -- financial report (Admin -> Finance and the dashboard).
    is_test_order TINYINT(1) NOT NULL DEFAULT 0,
    language VARCHAR(5) NOT NULL DEFAULT 'en',
    -- All amounts include tax: total = subtotal - discount_total +
    -- shipping_cost. tax_total is the tax contained in total, shipping_tax
    -- the part of it that belongs to shipping_cost.
    subtotal DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    shipping_cost DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    shipping_tax DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    -- Snapshot of the chosen method's name at order time (like order_items.product_name) -
    -- so a later-renamed/deleted method doesn't corrupt past orders' display.
    shipping_method_id INT UNSIGNED NULL,
    shipping_method_name VARCHAR(150) NULL,
    -- The coupon as it was when the order was placed (see Services\Coupons);
    -- tax_total is what remains after discount_total.
    coupon_code VARCHAR(40) NULL,
    coupon_type ENUM('percent','fixed','shipping') NULL,
    coupon_value DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    discount_total DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    tax_total DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    total DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    -- What the amounts are in, and how much of it one unit of the shop's own
    -- currency was worth. Reports divide by it.
    currency VARCHAR(3) NOT NULL DEFAULT '', -- empty: the shop's own
    exchange_rate DECIMAL(14,6) UNSIGNED NOT NULL DEFAULT 1.000000,
    shows_net TINYINT(1) NOT NULL DEFAULT 0, -- buyer sees prices without tax
    tax_treatment ENUM('home','country','eu_company','export') NOT NULL DEFAULT 'home', -- see Services\Market::taxTreatment()
    -- The company that ordered, as it was then
    company VARCHAR(150) NULL,
    vat_id VARCHAR(20) NULL,
    buyer_reference VARCHAR(50) NULL,
    shipping_name VARCHAR(150) NULL,
    shipping_address1 VARCHAR(200) NULL,
    shipping_address2 VARCHAR(200) NULL,
    shipping_city VARCHAR(100) NULL,
    shipping_state VARCHAR(100) NULL,
    shipping_postal_code VARCHAR(20) NULL,
    shipping_country VARCHAR(100) NULL,
    shipping_country_code CHAR(2) NULL, -- e.g. AT, if it is known
    billing_same_as_shipping TINYINT(1) NOT NULL DEFAULT 1,
    billing_name VARCHAR(150) NULL,
    billing_address1 VARCHAR(200) NULL,
    billing_address2 VARCHAR(200) NULL,
    billing_city VARCHAR(100) NULL,
    billing_state VARCHAR(100) NULL,
    billing_postal_code VARCHAR(20) NULL,
    billing_country VARCHAR(100) NULL,
    customer_notes VARCHAR(500) NULL,
    terms_version_id INT UNSIGNED NULL, -- which version the customer agreed to
    admin_notes VARCHAR(500) NULL,
    -- Stamped the first time an admin transitions this order to
    -- 'shipped' (Admin -> Orders). Models\WithdrawalRequest::calculateDeadline()
    -- uses this (no deadline before the goods were sent) as a proxy
    -- for delivery date, since the app doesn't track real carrier
    -- delivery confirmation.
    shipped_at DATETIME NULL,
    -- Money arrived that doesn't fit the order (Services\CheckoutService::ask()):
    -- after it was cancelled, a second time, or not the right amount
    -- or a direct debit was refused although the goods may be on their way
    payment_problem ENUM('cancelled','twice','amount','failed') NULL,
    -- The customer has paid, but the bank takes days (direct debit): don't ask again
    payment_processing_at DATETIME NULL,
    tracking_carrier VARCHAR(20) NULL, -- key of Models\Order::CARRIERS
    tracking_number VARCHAR(100) NULL,
    -- Digital products (Services\Downloads). download_consent_at: when the
    -- customer agreed that the download starts at once and that this ends
    -- their right of withdrawal. The token is the secret part of the
    -- download address; downloads_until NULL = for ever.
    download_consent_at DATETIME NULL,
    downloads_released_at DATETIME NULL,
    downloads_until DATETIME NULL,
    download_token CHAR(32) NULL UNIQUE,
    -- Services\PaymentReminderService. Stamped on every reminder
    -- send (manual or automatic) - one reminder per order, not recurring;
    -- also what stops the automatic sweep from re-sending one a manager
    -- already sent by hand.
    payment_reminder_sent_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (terms_version_id) REFERENCES terms_versions(id) ON DELETE SET NULL,
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
    FOREIGN KEY (shipping_method_id) REFERENCES shipping_methods(id) ON DELETE SET NULL,
    INDEX idx_orders_shop (shop_id, created_at),
    INDEX idx_orders_status (status),
    INDEX idx_orders_payment_status (payment_status),
    INDEX idx_orders_is_test (is_test_order),
    INDEX idx_orders_coupon (coupon_code),
    INDEX idx_orders_created (created_at),
    FOREIGN KEY (shop_id) REFERENCES shops(id)
) ENGINE=InnoDB;

-- unit_price/total_price include tax - tax_rate_percent and
-- tax_amount are captured at checkout time (from the product's tax rate at
-- that moment) so historical orders/invoices stay correct even if a tax
-- rate is later edited or deleted. Grouping by tax_rate_percent gives the
-- per-rate VAT breakdown shown on the invoice (see src/Services/InvoiceGenerator.php).
CREATE TABLE order_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NULL,
    product_name VARCHAR(200) NOT NULL,
    option_summary VARCHAR(255) NULL,
    sku VARCHAR(64) NULL,
    -- Which stock pool this line was actually tracked against at the time
    -- it was sold - a product_variants row, or none for a product without
    -- options. Services\OrderStockService restocks the same one.
    product_variant_id INT UNSIGNED NULL,
    option_value_ids VARCHAR(255) NULL,
    is_digital TINYINT(1) NOT NULL DEFAULT 0, -- as it was when sold
    license_mode VARCHAR(10) NOT NULL DEFAULT 'none', -- the same
    quantity INT NOT NULL DEFAULT 1,
    unit_price DECIMAL(10,2) NOT NULL,
    total_price DECIMAL(10,2) NOT NULL,
    tax_rate_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    -- Share of the coupon, tax_amount is what remains after it
    discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    tax_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL,
    FOREIGN KEY (product_variant_id) REFERENCES product_variants(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Selling abroad: which countries the shop delivers to, what tax applies
-- there, and in which currencies customers can pay - see
-- src/Services/Market.php
-- ------------------------------------------------------------
CREATE TABLE countries (
    code CHAR(2) NOT NULL PRIMARY KEY,
    tax_free TINYINT(1) NOT NULL DEFAULT 0 -- export, e.g. to Switzerland
) ENGINE=InnoDB;

-- No row: the rate of the shop's own country applies
CREATE TABLE country_tax_rates (
    country_code CHAR(2) NOT NULL,
    tax_rate_id INT UNSIGNED NOT NULL,
    rate DECIMAL(5,2) NOT NULL,
    PRIMARY KEY (country_code, tax_rate_id),
    FOREIGN KEY (country_code) REFERENCES countries(code) ON DELETE CASCADE,
    FOREIGN KEY (tax_rate_id) REFERENCES tax_rates(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE currencies (
    code CHAR(3) NOT NULL PRIMARY KEY,
    rate DECIMAL(14,6) UNSIGNED NOT NULL, -- how much of it one unit of the shop's currency is worth
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Where a shipping method delivers to. No row: only to the shop's own country
CREATE TABLE shipping_method_countries (
    shipping_method_id INT UNSIGNED NOT NULL,
    country_code CHAR(2) NOT NULL,
    surcharge DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    PRIMARY KEY (shipping_method_id, country_code),
    FOREIGN KEY (shipping_method_id) REFERENCES shipping_methods(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Groups of customers with their own prices, e.g. retailers
-- ------------------------------------------------------------
CREATE TABLE customer_groups (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,
    discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00, -- off the normal price
    shows_net TINYINT(1) NOT NULL DEFAULT 0,  -- sees prices without tax
    min_order_value DECIMAL(10,2) NULL,       -- goods, as the group sees them (with or without tax)
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Lower prices from a quantity on, for everybody (NULL) or for one group
CREATE TABLE product_tier_prices (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id INT UNSIGNED NOT NULL,
    customer_group_id INT UNSIGNED NULL,
    min_quantity INT UNSIGNED NOT NULL DEFAULT 1,
    price DECIMAL(12,4) NOT NULL, -- without tax, like products.price
    INDEX idx_tier_prices (product_id, min_quantity),
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (customer_group_id) REFERENCES customer_groups(id) ON DELETE CASCADE
) ENGINE=InnoDB;
ALTER TABLE customers ADD FOREIGN KEY (customer_group_id) REFERENCES customer_groups(id) ON DELETE SET NULL;

-- How often each file of a digital product was downloaded, per item of an order
-- (Services\Downloads stops at the limit from the settings).
CREATE TABLE order_downloads (
    order_item_id INT UNSIGNED NOT NULL,
    product_file_id INT UNSIGNED NOT NULL,
    download_count INT UNSIGNED NOT NULL DEFAULT 0,
    last_download_at DATETIME NULL,
    PRIMARY KEY (order_item_id, product_file_id),
    FOREIGN KEY (order_item_id) REFERENCES order_items(id) ON DELETE CASCADE,
    FOREIGN KEY (product_file_id) REFERENCES product_files(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- License keys of digital products, see Services\LicenseKeys
CREATE TABLE product_license_keys (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id INT UNSIGNED NULL, -- none if the product was deleted after the key was sold
    license_key VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    order_item_id INT UNSIGNED NULL,
    assigned_at DATETIME NULL,    -- once given out, a key is never sold again
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_product_license_key (product_id, license_key),
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL,
    FOREIGN KEY (order_item_id) REFERENCES order_items(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Payments (financial management)
-- ------------------------------------------------------------
CREATE TABLE payments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id INT UNSIGNED NOT NULL,
    -- 'invoice' (Admin -> Settings -> Payment) is only ever offered to a
    -- customer whose account has customers.can_pay_on_invoice = 1 - see
    -- Services\CheckoutService, which re-check that server-side
    -- rather than trusting the submitted payment_method.
    payment_method VARCHAR(30) NOT NULL, -- key of Payment\PaymentMethods::ALL
    transaction_id VARCHAR(190) NULL,
    amount DECIMAL(10,2) NOT NULL,
    currency VARCHAR(10) NOT NULL DEFAULT 'EUR',
    status ENUM('pending','completed','failed','refunded') NOT NULL DEFAULT 'pending',
    gateway_response TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    INDEX idx_payments_transaction (transaction_id)
) ENGINE=InnoDB;

-- Every payment ever started at PayPal/Stripe. payments.transaction_id is the
-- newest or the paid one; the customer may still have the page of an earlier
-- one open.
CREATE TABLE payment_attempts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    transaction_id VARCHAR(190) NOT NULL UNIQUE,
    order_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Money sent back through PayPal/Stripe (Services\RefundService). The row is
-- written before the provider is asked: "pending" means the answer is unknown.
CREATE TABLE refunds (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id INT UNSIGNED NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    status ENUM('pending','completed','failed') NOT NULL DEFAULT 'pending',
    reason VARCHAR(255) NULL,
    provider_id VARCHAR(190) NULL,
    message VARCHAR(255) NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES admin_users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Simple ledger of manual/refund transactions for the finance back office
CREATE TABLE transactions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id INT UNSIGNED NULL,
    type ENUM('sale','refund','adjustment') NOT NULL DEFAULT 'sale',
    amount DECIMAL(10,2) NOT NULL,
    note VARCHAR(255) NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL,
    FOREIGN KEY (created_by) REFERENCES admin_users(id) ON DELETE SET NULL,
    INDEX idx_transactions_created (created_at)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Inventory management log (every stock change is recorded).
-- is_test rows are written for trial orders placed by an is_test_account
-- customer so the event is still visible here for review, but - critically -
-- no matching UPDATE products SET stock_quantity=... was ever run for them,
-- so they never affect real stock counts.
-- ------------------------------------------------------------
CREATE TABLE inventory_log (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id INT UNSIGNED NOT NULL,
    product_variant_id INT UNSIGNED NULL,
    change_qty INT NOT NULL,
    reason ENUM('restock','sale','return','adjustment','cancellation') NOT NULL,
    reference VARCHAR(190) NULL,
    is_test TINYINT(1) NOT NULL DEFAULT 0,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (product_variant_id) REFERENCES product_variants(id) ON DELETE SET NULL,
    FOREIGN KEY (created_by) REFERENCES admin_users(id) ON DELETE SET NULL,
    INDEX idx_inventory_log_created (created_at),
    INDEX idx_inventory_log_reference (reference)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Admin order create/edit/cancel audit trail (Services\OrderEditingService).
-- The order row itself is never SQL-DELETEd (see Services\GdprService's
-- accounting/tax-retention reasoning) - "delete" in the admin UI means
-- cancel + restock, logged here like every other order edit. This table
-- exists specifically because line-item edits are allowed on orders that
-- are already paid/invoiced, which can retroactively change what Finance/
-- Dashboard report - this is what keeps that honest: the live totals can
-- change, but who changed them and why stays on the record.
-- ------------------------------------------------------------
CREATE TABLE order_edit_log (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id INT UNSIGNED NOT NULL,
    admin_id INT UNSIGNED NULL,
    action ENUM('created','items_edited','cancelled','refunded') NOT NULL,
    summary TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (admin_id) REFERENCES admin_users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- What signed-in staff do in the back office (Services\AuditLogService, which
-- also says what must not be stored here: nothing about visitors, no names of
-- customers, no form contents, no IP address). Entries are deleted after
-- settings.audit_log_days. username/role are kept as they were, so an entry
-- stays readable when the account has been deleted in the meantime.
-- section/action are the words of the address, e.g. orders/cancel; subject is
-- an order number, SKU or the like.
-- ------------------------------------------------------------
CREATE TABLE admin_action_log (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    admin_id INT UNSIGNED NULL,
    username VARCHAR(150) NOT NULL,
    role VARCHAR(20) NOT NULL,
    section VARCHAR(40) NOT NULL,
    action VARCHAR(40) NOT NULL,
    record_id INT UNSIGNED NULL,
    subject VARCHAR(150) NULL,
    result ENUM('ok','failed','denied') NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (admin_id) REFERENCES admin_users(id) ON DELETE SET NULL,
    INDEX idx_admin_action_log_created_at (created_at)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Email notification log. Holds email addresses: entries are deleted after
-- settings.email_log_days (Services\Mailer::purgeLog()).
-- ------------------------------------------------------------
CREATE TABLE email_log (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    shop_id INT UNSIGNED NULL, -- the shop that sent it
    recipient VARCHAR(190) NOT NULL,
    subject VARCHAR(255) NOT NULL,
    template VARCHAR(100) NOT NULL,
    order_id INT UNSIGNED NULL,
    status ENUM('sent','failed') NOT NULL DEFAULT 'sent',
    error_message VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL,
    INDEX idx_email_log_status (status, created_at),
    INDEX idx_email_log_recipient (recipient),
    INDEX idx_email_log_created (created_at),
    FOREIGN KEY (shop_id) REFERENCES shops(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Editable email templates (Admin -> Email Templates). template_key '_header'
-- and '_footer' are the shared wrapper every email is rendered inside;
-- the rest (order_confirmation, order_status_update, registration_welcome,
-- password_reset, account_deletion_warning) are the per-email body text.
-- Each exists once per language; Mailer::renderTemplate() falls back to
-- English if the visitor's language has no override for a given key.
-- Body text supports {{token}} placeholders, documented per template
-- under Admin -> Email Templates.
-- ------------------------------------------------------------
CREATE TABLE email_templates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    shop_id INT UNSIGNED NOT NULL DEFAULT 1, -- the shop it belongs to
    template_key VARCHAR(50) NOT NULL,
    language VARCHAR(5) NOT NULL,
    subject VARCHAR(255) NULL,
    body_html LONGTEXT NULL,
    is_customized TINYINT(1) NOT NULL DEFAULT 0, -- somebody saved a text of their own
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_template_lang (shop_id, template_key, language),
    FOREIGN KEY (shop_id) REFERENCES shops(id)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Generated PDF invoices (one per order, created at checkout - see
-- src/Services/InvoiceGenerator.php). Accessible to the owning customer
-- and to admins through /order/{orderNumber}/invoice.
-- ------------------------------------------------------------
CREATE TABLE invoices (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id INT UNSIGNED NOT NULL UNIQUE,
    invoice_number VARCHAR(32) NOT NULL UNIQUE,
    language VARCHAR(5) NOT NULL DEFAULT 'en',
    pdf_path VARCHAR(255) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Site settings (key/value store used by the back office)
-- ------------------------------------------------------------
CREATE TABLE settings (
    shop_id INT UNSIGNED NOT NULL DEFAULT 1, -- 0 = applies to all shops, see SettingsRepository::COMMON
    setting_key VARCHAR(100) NOT NULL,
    setting_value TEXT NULL,
    PRIMARY KEY (shop_id, setting_key)
) ENGINE=InnoDB;

INSERT INTO settings (setting_key, setting_value) VALUES
    -- Newest change to the tables; raise it together with sql/upgrade-X.XX.sql
    ('db_version', '5.00'),
    ('shop_name', 'shopRex'),
    ('shop_email', 'shop@example.com'),
    ('currency', 'EUR'),
    ('currency_symbol', '€'),
    ('flat_shipping_cost', '4.90'),
    ('free_shipping_threshold', '50.00'),
    ('bank_account_holder', 'shopRex GmbH'),
    ('bank_iban', 'DE00 0000 0000 0000 0000 00'),
    ('bank_bic', 'XXXXXXXX'),
    ('bank_name', 'Musterbank'),
    ('site_theme', 'default'),
    ('items_per_page_default', '20'),
    ('default_language', 'en'),
    ('vat_enabled', '1'),
    -- Customers tick a box for the terms when they order or register
    ('terms_consent_enabled', '1'),
    -- Selling abroad, and functions for companies: all off until the shop needs them
    ('international_enabled', '0'),
    ('home_country', 'DE'),
    ('country_price_mode', 'gross'),
    ('b2b_companies_enabled', '0'),
    ('b2b_groups_enabled', '0'),
    ('b2b_tier_prices_enabled', '0'),
    ('b2b_net_prices_enabled', '0'),
    ('b2b_minimums_enabled', '0'),
    ('b2b_quotes_enabled', '0'),
    -- E-invoices for companies, and what has to be in them
    ('einvoice_enabled', '0'), ('einvoice_street', ''), ('einvoice_postal_code', ''), ('einvoice_city', ''), ('einvoice_contact', ''), ('einvoice_phone', ''),
    ('gdpr_inactivity_months', '24'),
    -- Days until entries of the audit log are deleted (1-365)
    ('audit_log_days', '90'),
    -- The same for the log of emails (7-365)
    ('email_log_days', '90'),
    -- Services\PaymentReminderService. Days-unpaid threshold before
    -- an order becomes eligible for a reminder; auto_send is off by
    -- default (a manager still always has the manual "Send Reminder Now"
    -- button on an order regardless of this setting).
    ('payment_reminder_days', '7'),
    ('payment_reminder_auto_send', '0'),
    -- Which payment methods the checkout offers at all (Admin -> Settings
    -- -> Payment). 'invoice' has no on/off switch here - it's controlled
    -- entirely per-customer instead (customers.can_pay_on_invoice).
    ('payment_method_paypal_enabled', '1'),
    ('payment_method_credit_card_enabled', '1'),
    ('payment_method_bank_transfer_enabled', '1'),
    ('payment_method_klarna_enabled', '0'),
    ('payment_method_sepa_debit_enabled', '0'),
    ('payment_method_amazon_pay_enabled', '0'),
    ('payment_method_eps_enabled', '0'),
    ('payment_method_bancontact_enabled', '0'),
    ('payment_method_ideal_enabled', '0'),
    ('payment_method_p24_enabled', '0'),
    ('payment_method_twint_enabled', '0'),
    ('payment_method_cash_on_pickup_enabled', '0'),
    ('payment_method_cash_on_delivery_enabled', '0'),
    ('cash_on_delivery_fee', '0.00');

-- ------------------------------------------------------------
-- Editable CMS pages (Legal Notice, Privacy Policy, About Us, Copyright, ...)
-- is_system pages can have their content edited but not their slug/deleted,
-- since the footer and legal requirements depend on those slugs existing.
-- ------------------------------------------------------------
-- Each slug can have one row per language (e.g. 'legal-notice'/'en' and
-- 'legal-notice'/'de') - Models\Page looks up by slug+visitor language, falling
-- back to the site default language, then to any row for that slug, so a
-- missing translation degrades gracefully instead of 404ing.
CREATE TABLE pages (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    shop_id INT UNSIGNED NOT NULL DEFAULT 1, -- the shop it belongs to
    slug VARCHAR(160) NOT NULL,
    language VARCHAR(5) NOT NULL DEFAULT 'en',
    title VARCHAR(200) NOT NULL,
    content LONGTEXT NULL,
    is_system TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_page_slug_lang (shop_id, slug, language),
    FOREIGN KEY (shop_id) REFERENCES shops(id)
) ENGINE=InnoDB;

INSERT INTO pages (slug, language, title, content, is_system) VALUES
    ('legal-notice', 'en', 'Legal Notice',
     '<p><strong>Placeholder content - replace with your actual legal notice / Impressum before going live.</strong></p>
      <p>Company name<br>Street address<br>Postal code, City<br>Country</p>
      <p>Represented by: ...<br>Contact: shop@example.com</p>
      <p>Commercial register: ...<br>VAT ID: ...</p>', 1),
    ('legal-notice', 'de', 'Impressum',
     '<p><strong>Platzhalterinhalt - vor dem Livegang durch Ihr tatsächliches Impressum ersetzen.</strong></p>
      <p>Firmenname<br>Straße und Hausnummer<br>Postleitzahl, Ort<br>Land</p>
      <p>Vertreten durch: ...<br>Kontakt: shop@example.com</p>
      <p>Handelsregister: ...<br>USt-IdNr.: ...</p>', 1),
    ('privacy-policy', 'en', 'Privacy Policy',
     '<p><strong>Placeholder content - replace with your actual privacy policy before going live.</strong></p>
      <p>Describe what personal data you collect (e.g. name, address, email, order history,
      payment details), why you collect it, how long you keep it, which third parties
      (payment providers, shipping carriers, email service) receive it, and how customers
      can exercise their rights (access, correction, deletion).</p>', 1),
    ('privacy-policy', 'de', 'Datenschutzerklärung',
     '<p><strong>Platzhalterinhalt - vor dem Livegang durch Ihre tatsächliche Datenschutzerklärung ersetzen.</strong></p>
      <p>Beschreiben Sie, welche personenbezogenen Daten Sie erheben (z. B. Name, Adresse, E-Mail,
      Bestellverlauf, Zahlungsdaten), warum Sie sie erheben, wie lange Sie sie speichern, welche
      Dritten (Zahlungsdienstleister, Versanddienstleister, E-Mail-Dienst) sie erhalten, und wie
      Kunden ihre Rechte (Auskunft, Berichtigung, Löschung) wahrnehmen können.</p>', 1),
    ('about-us', 'en', 'About Us',
     '<p>Tell your customers who you are, what you sell, and why they should trust you.
      Replace this placeholder with your own story.</p>', 1),
    ('about-us', 'de', 'Über uns',
     '<p>Erzählen Sie Ihren Kunden, wer Sie sind, was Sie verkaufen und warum sie Ihnen vertrauen sollten.
      Ersetzen Sie diesen Platzhalter durch Ihre eigene Geschichte.</p>', 1),
    ('copyright', 'en', 'Copyright',
     '<p>All content on this website - including text, images, logos, and product photography -
      is the property of this shop or its licensors and may not be reproduced, distributed,
      or used without prior written permission. Replace this placeholder with your own
      copyright statement.</p>', 1),
    ('copyright', 'de', 'Urheberrecht',
     '<p>Alle Inhalte dieser Website - einschließlich Text, Bilder, Logos und Produktfotografie -
      sind Eigentum dieses Shops oder seiner Lizenzgeber und dürfen ohne vorherige schriftliche
      Genehmigung weder vervielfältigt noch verbreitet oder verwendet werden. Ersetzen Sie diesen
      Platzhalter durch Ihre eigene Urheberrechtserklärung.</p>', 1),
    ('legal-notice', 'fr', 'Mentions légales',
     '<p><strong>Contenu provisoire - à remplacer par vos véritables mentions légales avant la mise en ligne.</strong></p>
      <p>Raison sociale<br>Adresse<br>Code postal, Ville<br>Pays</p>
      <p>Représenté par : ...<br>Contact : shop@example.com</p>
      <p>RCS : ...<br>N° TVA intracommunautaire : ...</p>', 1),
    ('privacy-policy', 'fr', 'Politique de confidentialité',
     '<p><strong>Contenu provisoire - à remplacer par votre véritable politique de confidentialité avant la mise en ligne.</strong></p>
      <p>Décrivez quelles données personnelles vous collectez (par ex. nom, adresse, e-mail, historique
      des commandes, coordonnées de paiement), pourquoi vous les collectez, pendant combien de temps
      vous les conservez, quels tiers (prestataires de paiement, transporteurs, service d''e-mail) les
      reçoivent, et comment les clients peuvent exercer leurs droits (accès, rectification,
      suppression).</p>', 1),
    ('about-us', 'fr', 'À propos de nous',
     '<p>Dites à vos clients qui vous êtes, ce que vous vendez et pourquoi ils devraient vous faire
      confiance. Remplacez ce contenu provisoire par votre propre histoire.</p>', 1),
    ('copyright', 'fr', 'Droits d''auteur',
     '<p>Tout le contenu de ce site - textes, images, logos et photographies de produits compris -
      est la propriété de cette boutique ou de ses concédants et ne peut être reproduit, distribué
      ou utilisé sans autorisation écrite préalable. Remplacez ce contenu provisoire par votre
      propre mention de droits d''auteur.</p>', 1);

-- ------------------------------------------------------------
-- Default email templates (Admin -> Email Templates). '_header'/'_footer'
-- wrap every email; the rest are per-email body text. {{tokens}} are
-- replaced by Mailer::renderTemplate() - the same page lists
-- the tokens of each template.
-- ------------------------------------------------------------
INSERT INTO email_templates (template_key, language, subject, body_html) VALUES
    ('_header', 'en', NULL, '<div style="background:#1f2937;color:#fff;padding:20px 24px;"><h1 style="margin:0;font-size:20px;">{{shop_name}}</h1></div><div style="padding:24px;">'),
    ('_header', 'de', NULL, '<div style="background:#1f2937;color:#fff;padding:20px 24px;"><h1 style="margin:0;font-size:20px;">{{shop_name}}</h1></div><div style="padding:24px;">'),
    ('_footer', 'en', NULL, '<p style="margin-top:24px;color:#666;font-size:13px;">If you have any questions, just reply to this email.</p><p style="margin-top:12px;color:#666;font-size:12px;">{{shop_details}}</p></div>'),
    ('_footer', 'de', NULL, '<p style="margin-top:24px;color:#666;font-size:13px;">Bei Fragen antworten Sie einfach auf diese E-Mail.</p><p style="margin-top:12px;color:#666;font-size:12px;">{{shop_details}}</p></div>'),

    ('order_confirmation', 'en', 'Your {{shop_name}} order {{order_number}} has been received',
     '<h2 style="margin-top:0;">Thanks for your order, {{customer_name}}!</h2><p>We''ve received order <strong>{{order_number}}</strong> and will process it shortly. We''ll email you as soon as there is news.</p>{{order_items_table}}{{bank_transfer_details}}{{legal_info}}'),
    ('order_confirmation', 'de', 'Ihre Bestellung {{order_number}} bei {{shop_name}} ist eingegangen',
     '<h2 style="margin-top:0;">Vielen Dank für Ihre Bestellung, {{customer_name}}!</h2><p>Wir haben Ihre Bestellung <strong>{{order_number}}</strong> erhalten und werden sie in Kürze bearbeiten. Sobald es etwas Neues gibt, erhalten Sie eine weitere E-Mail.</p>{{order_items_table}}{{bank_transfer_details}}{{legal_info}}'),

    ('order_notify_shop', 'en', 'New order {{order_number}} from {{customer_name}}',
     '<h2 style="margin-top:0;">New order</h2><p><a href="{{order_url}}">{{order_number}}</a></p><p>{{shipping_address}}<br>{{customer_email}}</p><p><strong>Payment:</strong> {{payment_method}}</p>{{customer_notes}}{{order_items_table}}'),
    ('order_notify_shop', 'de', 'Neue Bestellung {{order_number}} von {{customer_name}}',
     '<h2 style="margin-top:0;">Neue Bestellung</h2><p><a href="{{order_url}}">{{order_number}}</a></p><p>{{shipping_address}}<br>{{customer_email}}</p><p><strong>Zahlung:</strong> {{payment_method}}</p>{{customer_notes}}{{order_items_table}}'),
    ('order_notify_shop', 'fr', 'Nouvelle commande {{order_number}} de {{customer_name}}',
     '<h2 style="margin-top:0;">Nouvelle commande</h2><p><a href="{{order_url}}">{{order_number}}</a></p><p>{{shipping_address}}<br>{{customer_email}}</p><p><strong>Paiement:</strong> {{payment_method}}</p>{{customer_notes}}{{order_items_table}}'),

    -- Services\CheckoutService::reportProblem()
    ('payment_problem_notify_shop', 'en', 'Please check the payment of order {{order_number}}',
     '<h2 style="margin-top:0;">Please check this payment</h2><p>{{problem}}</p><p>Order: <a href="{{order_url}}">{{order_number}}</a></p>'),
    ('payment_problem_notify_shop', 'de', 'Bitte Zahlung zur Bestellung {{order_number}} prüfen',
     '<h2 style="margin-top:0;">Bitte prüfen Sie diese Zahlung</h2><p>{{problem}}</p><p>Bestellung: <a href="{{order_url}}">{{order_number}}</a></p>'),
    ('payment_problem_notify_shop', 'fr', 'Veuillez vérifier le paiement de la commande {{order_number}}',
     '<h2 style="margin-top:0;">Veuillez vérifier ce paiement</h2><p>{{problem}}</p><p>Commande : <a href="{{order_url}}">{{order_number}}</a></p>'),

    -- Services\Downloads::send()
    ('download_ready', 'en', 'Your downloads from {{shop_name}} order {{order_number}}',
     '<h2 style="margin-top:0;">Your downloads are ready, {{customer_name}}</h2><p>Here are the files of your order <strong>{{order_number}}</strong>:</p>{{download_files}}<p><a href="{{download_url}}">Go to your downloads</a></p><p style="color:#666;font-size:13px;">{{download_terms}}</p><p style="color:#666;font-size:13px;">This link is meant for you only. Please do not pass it on.</p>'),
    ('download_ready', 'de', 'Ihre Downloads zur Bestellung {{order_number}} bei {{shop_name}}',
     '<h2 style="margin-top:0;">Ihre Downloads sind bereit, {{customer_name}}</h2><p>Hier sind die Dateien Ihrer Bestellung <strong>{{order_number}}</strong>:</p>{{download_files}}<p><a href="{{download_url}}">Zu Ihren Downloads</a></p><p style="color:#666;font-size:13px;">{{download_terms}}</p><p style="color:#666;font-size:13px;">Dieser Link ist nur für Sie bestimmt. Bitte geben Sie ihn nicht weiter.</p>'),
    ('download_ready', 'fr', 'Vos téléchargements de la commande {{order_number}} chez {{shop_name}}',
     '<h2 style="margin-top:0;">Vos téléchargements sont prêts, {{customer_name}}</h2><p>Voici les fichiers de votre commande <strong>{{order_number}}</strong> :</p>{{download_files}}<p><a href="{{download_url}}">Accéder à vos téléchargements</a></p><p style="color:#666;font-size:13px;">{{download_terms}}</p><p style="color:#666;font-size:13px;">Ce lien vous est personnel. Merci de ne pas le transmettre.</p>'),

    ('invoice_resend', 'en', 'Your invoice for {{shop_name}} order {{order_number}}',
     '<h2 style="margin-top:0;">Here is your invoice, {{customer_name}}</h2><p>As requested, please find attached invoice <strong>{{invoice_number}}</strong> for order <strong>{{order_number}}</strong>.</p>'),
    ('invoice_resend', 'de', 'Ihre Rechnung zur Bestellung {{order_number}} bei {{shop_name}}',
     '<h2 style="margin-top:0;">Hier ist Ihre Rechnung, {{customer_name}}</h2><p>Wie gewünscht finden Sie anbei die Rechnung <strong>{{invoice_number}}</strong> zu Ihrer Bestellung <strong>{{order_number}}</strong>.</p>'),

    -- Services\PaymentReminderService / Mailer::sendPaymentReminder().
    ('payment_reminder', 'en', 'Payment reminder: your {{shop_name}} order {{order_number}}',
     '<h2 style="margin-top:0;">Payment still pending, {{customer_name}}</h2><p>Order <strong>{{order_number}}</strong> from {{order_date}} (total <strong>{{order_total}}</strong>) has not been marked as paid yet. Days since the order: {{days_since_order}}. Please arrange payment at your earliest convenience, or get in touch if you have already paid.</p>'),
    ('payment_reminder', 'de', 'Zahlungserinnerung: Ihre Bestellung {{order_number}} bei {{shop_name}}',
     '<h2 style="margin-top:0;">Zahlung steht noch aus, {{customer_name}}</h2><p>Bestellung <strong>{{order_number}}</strong> vom {{order_date}} (Gesamtbetrag <strong>{{order_total}}</strong>) wurde bisher nicht als bezahlt vermerkt. Tage seit der Bestellung: {{days_since_order}}. Bitte veranlassen Sie die Zahlung zeitnah, oder melden Sie sich bei uns, falls Sie bereits bezahlt haben.</p>'),

    ('order_status_update', 'en', 'Update on your {{shop_name}} order {{order_number}}',
     '<h2 style="margin-top:0;">Your order status has changed</h2><p>Order <strong>{{order_number}}</strong> is now:</p><p style="font-size:18px;font-weight:bold;text-transform:uppercase;color:#1f2937;">{{status}}</p>{{tracking}}{{admin_notes}}'),
    ('order_status_update', 'de', 'Neues zu Ihrer Bestellung {{order_number}} bei {{shop_name}}',
     '<h2 style="margin-top:0;">Ihr Bestellstatus hat sich geändert</h2><p>Bestellung <strong>{{order_number}}</strong> hat jetzt den Status:</p><p style="font-size:18px;font-weight:bold;text-transform:uppercase;color:#1f2937;">{{status}}</p>{{tracking}}{{admin_notes}}'),

    ('registration_welcome', 'en', 'Welcome to {{shop_name}}, {{customer_name}}!',
     '<h2 style="margin-top:0;">Welcome, {{customer_name}}!</h2><p>Your account at {{shop_name}} has been created. You can now sign in anytime to check your order history and account details.</p><p><a href="{{account_url}}">Go to your account</a></p>'),
    ('registration_welcome', 'de', 'Willkommen bei {{shop_name}}, {{customer_name}}!',
     '<h2 style="margin-top:0;">Willkommen, {{customer_name}}!</h2><p>Ihr Konto bei {{shop_name}} wurde erstellt. Sie können sich jederzeit anmelden, um Ihren Bestellverlauf und Ihre Kontodaten einzusehen.</p><p><a href="{{account_url}}">Zu meinem Konto</a></p>'),

    ('password_reset', 'en', 'Reset your {{shop_name}} password',
     '<h2 style="margin-top:0;">Password reset requested</h2><p>Hi {{customer_name}}, click the link below to choose a new password. This link expires in 1 hour.</p><p><a href="{{reset_link}}">Reset my password</a></p><p style="color:#666;font-size:13px;">If you didn''t request this, you can safely ignore this email.</p>'),
    ('password_reset', 'de', 'Setzen Sie Ihr Passwort bei {{shop_name}} zurück',
     '<h2 style="margin-top:0;">Passwort zurücksetzen angefordert</h2><p>Hallo {{customer_name}}, klicken Sie auf den folgenden Link, um ein neues Passwort zu wählen. Dieser Link ist 1 Stunde gültig.</p><p><a href="{{reset_link}}">Mein Passwort zurücksetzen</a></p><p style="color:#666;font-size:13px;">Falls Sie dies nicht angefordert haben, können Sie diese E-Mail ignorieren.</p>'),

    ('account_deletion_warning', 'en', 'Your {{shop_name}} account will be deleted soon',
     '<h2 style="margin-top:0;">Your account is scheduled for deletion</h2><p>Hi {{customer_name}}, your account has been inactive for a while. In line with our data retention policy, it will be automatically deleted on <strong>{{deletion_date}}</strong> unless you sign in before then. Orders are kept without your personal details, as the law requires.</p><p><a href="{{login_url}}">Sign in to keep your account</a></p>'),
    ('account_deletion_warning', 'de', 'Ihr Konto bei {{shop_name}} wird bald gelöscht',
     '<h2 style="margin-top:0;">Ihr Konto wird demnächst gelöscht</h2><p>Hallo {{customer_name}}, Ihr Konto war längere Zeit inaktiv. Gemäß unserer Datenaufbewahrungsrichtlinie wird es am <strong>{{deletion_date}}</strong> automatisch gelöscht, sofern Sie sich nicht vorher anmelden. Bestellungen bleiben ohne Ihre persönlichen Daten erhalten, wie es das Gesetz verlangt.</p><p><a href="{{login_url}}">Jetzt anmelden, um Ihr Konto zu behalten</a></p>');

-- ------------------------------------------------------------
-- Main navigation and footer submenu (both editable in the back office).
-- link_type/link_value together decide the URL:
--   custom   -> link_value is used verbatim as the href
--   category -> link_value is a categories.id
--   page     -> link_value is a pages.slug
-- parent_id nests items (dropdown in the main menu, grouped column in the footer).
-- ------------------------------------------------------------
CREATE TABLE menu_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    shop_id INT UNSIGNED NOT NULL DEFAULT 1, -- the shop it belongs to
    location ENUM('main','footer') NOT NULL,
    parent_id INT UNSIGNED NULL,
    label VARCHAR(150) NOT NULL,
    link_type ENUM('custom','category','page') NOT NULL DEFAULT 'custom',
    link_value VARCHAR(255) NOT NULL DEFAULT '',
    open_new_tab TINYINT(1) NOT NULL DEFAULT 0,
    sort_order INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    FOREIGN KEY (parent_id) REFERENCES menu_items(id) ON DELETE CASCADE,
    FOREIGN KEY (shop_id) REFERENCES shops(id)
) ENGINE=InnoDB;

INSERT INTO menu_items (location, label, link_type, link_value, sort_order) VALUES
    ('main', 'Home', 'custom', '', 1),
    ('main', 'About Us', 'page', 'about-us', 2),
    ('footer', 'About Us', 'page', 'about-us', 1),
    ('footer', 'Legal Notice', 'page', 'legal-notice', 2),
    ('footer', 'Privacy Policy', 'page', 'privacy-policy', 3),
    ('footer', 'Copyright', 'page', 'copyright', 4),
    ('footer', 'Contact', 'custom', 'contact', 5),
    ('footer', 'Terms & Conditions', 'page', 'terms-conditions', 6),
    ('footer', 'Right of Withdrawal', 'page', 'right-of-withdrawal', 7),
    ('footer', 'Accessibility', 'page', 'accessibility', 8);

-- ------------------------------------------------------------
-- Per-language menu item labels (mirrors category_translations
-- and product_translations): the
-- default-language label always lives on menu_items.label itself; every
-- other language's label is an optional row here, falling back to the
-- default label where untranslated. See Services\MenuTreeService's
-- translatedTree()/overlayLabels()/translationsForMenuItem().
-- ------------------------------------------------------------
CREATE TABLE menu_item_translations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    menu_item_id INT UNSIGNED NOT NULL,
    language VARCHAR(5) NOT NULL,
    label VARCHAR(150) NULL,
    FOREIGN KEY (menu_item_id) REFERENCES menu_items(id) ON DELETE CASCADE,
    UNIQUE KEY uniq_menu_item_lang (menu_item_id, language)
) ENGINE=InnoDB;

INSERT INTO menu_item_translations (menu_item_id, language, label) VALUES
    (1, 'de', 'Startseite'), (1, 'fr', 'Accueil'),
    (1, 'es', 'Inicio'), (1, 'nl', 'Startpagina'), (1, 'pl', 'Strona główna'),
    (2, 'de', 'Über uns'), (2, 'fr', 'À propos de nous'),
    (2, 'es', 'Sobre nosotros'), (2, 'nl', 'Over ons'), (2, 'pl', 'O nas'),
    (3, 'de', 'Über uns'), (3, 'fr', 'À propos de nous'),
    (3, 'es', 'Sobre nosotros'), (3, 'nl', 'Over ons'), (3, 'pl', 'O nas'),
    (4, 'de', 'Impressum'), (4, 'fr', 'Mentions légales'),
    (4, 'es', 'Aviso legal'), (4, 'nl', 'Juridische informatie'), (4, 'pl', 'Informacje prawne'),
    (5, 'de', 'Datenschutz'), (5, 'fr', 'Confidentialité'),
    (5, 'es', 'Privacidad'), (5, 'nl', 'Privacy'), (5, 'pl', 'Prywatność'),
    (6, 'de', 'Urheberrecht'), (6, 'fr', 'Droits d''auteur'),
    (6, 'es', 'Derechos de autor'), (6, 'nl', 'Auteursrecht'), (6, 'pl', 'Prawa autorskie'),
    (7, 'de', 'Kontakt'), (7, 'fr', 'Contact'),
    (7, 'es', 'Contacto'), (7, 'nl', 'Contact'), (7, 'pl', 'Kontakt'),
    (8, 'de', 'AGB'), (8, 'fr', 'CGV'),
    (8, 'es', 'Condiciones generales'), (8, 'nl', 'Algemene voorwaarden'), (8, 'pl', 'Regulamin'),
    (9, 'de', 'Widerrufsrecht'), (9, 'fr', 'Droit de rétractation'),
    (9, 'es', 'Derecho de desistimiento'), (9, 'nl', 'Herroepingsrecht'), (9, 'pl', 'Prawo odstąpienia od umowy'),
    (10, 'de', 'Barrierefreiheit'), (10, 'fr', 'Accessibilité'),
    (10, 'es', 'Accesibilidad'), (10, 'nl', 'Toegankelijkheid'), (10, 'pl', 'Dostępność');

-- ================================================================
-- Legal/compliance features. See
-- CHANGELOG.md and claude_architecture.md for the full architecture writeup.
-- ================================================================

-- ------------------------------------------------------------
-- New settings (Admin -> Settings -> Company / Legal, and -> Withdrawal).
-- Company fields are blank by default and only appear on invoices/legal
-- pages once filled in (see Services\CheckoutService's InvoiceGenerator
-- call and the 'legal-notice'/'right-of-withdrawal' pages) - same
-- graceful-degradation pattern as the existing bank_* settings.
-- ------------------------------------------------------------
INSERT INTO settings (setting_key, setting_value) VALUES
    ('vat_id', ''),
    ('company_registration_number', ''),
    ('company_legal_name', ''),
    ('company_address', ''),
    -- Filled in at the checkout; empty: see checkout.default_country in lang/
    ('default_country', ''),
    ('tax_number', ''),
    -- Right-of-withdrawal deadline = shipped_at (or created_at if never
    -- shipped) + assumed_delivery_days_after_shipment + withdrawal_period_days.
    -- See Models\WithdrawalRequest::calculateDeadline()'s docblock for why
    -- this is a pragmatic proxy, not a claim of exact legal precision.
    ('withdrawal_period_days', '14'),
    ('assumed_delivery_days_after_shipment', '3'),
    -- Usual delivery time in working days; a product can have its own.
    ('delivery_days_min', '2'),
    ('delivery_days_max', '4'),
    -- Digital products: downloads per file and piece bought, and for how
    -- many days after payment; 0 = no limit.
    ('download_limit', '10'),
    ('download_days', '365'),
    ('reviews_enabled', '1'),
    -- Shown by search engines for the home page (one or two sentences)
    ('shop_description', '');

-- The page about accessibility: a template as well, since only the seller knows
-- the barriers of the shop's own content.
INSERT INTO pages (slug, language, title, content, is_system) VALUES
    ('accessibility', 'en', 'Accessibility',
     '<p><strong>Starting template - check it against your shop and complete it before going live. Sellers to
      consumers in the EU may be required by law to publish such information.</strong></p>
      <p>We want everybody to be able to use this shop, also with a screen reader, only with the keyboard, or with
      enlarged text. We follow the Web Content Accessibility Guidelines (WCAG) 2.2, level AA.</p>
      <h2>What you can rely on</h2>
      <ul><li>Every function can be reached with the keyboard, and you can see where you are.</li>
      <li>Headings, form fields, tables and buttons have names that screen readers announce.</li>
      <li>Errors in forms are described in words and lead to the field.</li>
      <li>Text can be enlarged to 400 percent and has sufficient contrast.</li></ul>
      <h2>What does not work yet</h2>
      <p>PDF files such as invoices are not tagged for screen readers. The page of the order has the same
      information. List further barriers here, for example in your images, texts or videos.</p>
      <h2>Tell us about barriers</h2>
      <p>Did something not work? Write to us through the contact page, and we will help you and improve it.</p>
      <p>Market surveillance authority responsible: ...<br>Last checked on: ...</p>', 1),
    ('accessibility', 'de', 'Barrierefreiheit',
     '<p><strong>Vorlage - vor dem Livegang mit Ihrem Shop abgleichen und ergänzen. Wer in der EU an Verbraucher
      verkauft, kann gesetzlich zu solchen Angaben verpflichtet sein.</strong></p>
      <p>Alle sollen diesen Shop benutzen können, auch mit einem Screenreader, nur mit der Tastatur oder mit
      vergrößerter Schrift. Wir richten uns nach den Web Content Accessibility Guidelines (WCAG) 2.2, Stufe AA.</p>
      <h2>Worauf Sie sich verlassen können</h2>
      <ul><li>Alle Funktionen sind mit der Tastatur erreichbar, und Sie sehen, wo Sie gerade sind.</li>
      <li>Überschriften, Formularfelder, Tabellen und Knöpfe haben Namen, die Screenreader vorlesen.</li>
      <li>Fehler in Formularen werden in Worten beschrieben und führen zum Feld.</li>
      <li>Texte lassen sich auf 400 Prozent vergrößern und haben ausreichend Kontrast.</li></ul>
      <h2>Was noch nicht geht</h2>
      <p>PDF-Dateien wie Rechnungen sind nicht für Screenreader aufbereitet. Die Seite der Bestellung enthält
      dieselben Angaben. Nennen Sie hier weitere Barrieren, zum Beispiel in Ihren Bildern, Texten oder Videos.</p>
      <h2>Barrieren melden</h2>
      <p>Etwas hat nicht funktioniert? Schreiben Sie uns über die Kontaktseite. Wir helfen Ihnen und bessern nach.</p>
      <p>Zuständige Marktüberwachungsbehörde: ...<br>Zuletzt geprüft am: ...</p>', 1),
    ('accessibility', 'fr', 'Accessibilité',
     '<p><strong>Modèle - à vérifier et à compléter pour votre boutique avant la mise en ligne. Dans l''UE, la loi
      peut obliger les vendeurs à publier ces informations pour les consommateurs.</strong></p>
      <p>Tout le monde doit pouvoir utiliser cette boutique, y compris avec un lecteur d''écran, uniquement au
      clavier ou avec un texte agrandi. Nous suivons les Web Content Accessibility Guidelines (WCAG) 2.2, niveau AA.</p>
      <h2>Ce sur quoi vous pouvez compter</h2>
      <ul><li>Toutes les fonctions sont accessibles au clavier, et vous voyez où vous vous trouvez.</li>
      <li>Les titres, champs, tableaux et boutons portent des noms que les lecteurs d''écran annoncent.</li>
      <li>Les erreurs de formulaire sont décrites par des mots et mènent au champ concerné.</li>
      <li>Le texte peut être agrandi jusqu''à 400 % et son contraste est suffisant.</li></ul>
      <h2>Ce qui ne fonctionne pas encore</h2>
      <p>Les fichiers PDF, comme les factures, ne sont pas balisés pour les lecteurs d''écran. La page de la commande
      contient les mêmes informations. Indiquez ici d''autres obstacles, par exemple dans vos images, textes ou vidéos.</p>
      <h2>Signaler un obstacle</h2>
      <p>Quelque chose n''a pas fonctionné ? Écrivez-nous depuis la page de contact : nous vous aiderons et nous
      corrigerons le problème.</p>
      <p>Autorité de surveillance du marché compétente : ...<br>Dernière vérification : ...</p>', 1);

-- ------------------------------------------------------------
-- New CMS pages (placeholder-labeled the same way as legal-notice/
-- privacy-policy above - a starting template, not certified legal advice).
-- right-of-withdrawal carries genuine EU-model structure/text (the 14-day
-- right, how to exercise it, the model cancellation form, the hygiene-
-- goods exception) since that much is fairly standardized boilerplate,
-- but still needs the shop's real name/address/contact filled in before
-- going live.
-- ------------------------------------------------------------
INSERT INTO pages (slug, language, title, content, is_system) VALUES
    ('terms-conditions', 'en', 'Terms & Conditions',
     '<p><strong>Placeholder content - replace with your actual Terms &amp; Conditions before going live.</strong></p>
      <p>A typical shop''s terms cover: contract formation (when an order becomes binding), prices and payment
      methods, delivery terms and timelines, retention of title until payment is received, warranty/liability terms,
      and how disputes are resolved. Have this reviewed by a qualified professional for your jurisdiction.</p>', 1),
    ('terms-conditions', 'de', 'Allgemeine Geschäftsbedingungen',
     '<p><strong>Platzhalterinhalt - vor dem Livegang durch Ihre tatsächlichen AGB ersetzen.</strong></p>
      <p>Typische AGB umfassen: Vertragsschluss (wann eine Bestellung verbindlich wird), Preise und Zahlungsarten,
      Lieferbedingungen und -fristen, Eigentumsvorbehalt bis zur vollständigen Zahlung, Gewährleistung/Haftung, sowie
      die Beilegung von Streitigkeiten. Lassen Sie dies von einer fachkundigen Person für Ihre Rechtsordnung prüfen.</p>', 1),
    ('terms-conditions', 'fr', 'Conditions générales de vente',
     '<p><strong>Contenu provisoire - à remplacer par vos véritables conditions générales de vente avant la mise en ligne.</strong></p>
      <p>Des CGV type couvrent : la formation du contrat (quand une commande devient contraignante), les prix et
      moyens de paiement, les conditions et délais de livraison, la réserve de propriété jusqu''au paiement complet,
      la garantie/responsabilité, et le règlement des litiges. Faites relire ce contenu par un professionnel qualifié
      pour votre juridiction.</p>', 1),

    ('right-of-withdrawal', 'en', 'Right of Withdrawal',
     '<p><strong>Template content based on the standard EU model instructions - replace the bracketed details with
      your own and have it reviewed before going live.</strong></p>
      <h2>Right of Withdrawal</h2>
      <p>You have the right to withdraw from this contract within 14 days without giving any reason. The withdrawal
      period will expire 14 days from the day on which you (or a third party you named) acquire physical possession
      of the goods. To exercise the right of withdrawal, you must inform us ([Company name], [Address], [Email]) of
      your decision by a clear statement (e.g. a letter sent by post or email), or by using the withdrawal request
      form available from your account order history. To meet the withdrawal deadline, it is sufficient for you to
      send your communication concerning your exercise of the right of withdrawal before the withdrawal period has
      expired.</p>
      <h2>Effects of Withdrawal</h2>
      <p>If you withdraw from this contract, we will reimburse all payments received from you, including delivery
      costs (except for supplementary costs from choosing a delivery type other than the least expensive standard
      delivery we offer), without undue delay and in any event not later than 14 days from the day on which we are
      informed of your decision to withdraw. You will have to bear the direct cost of returning the goods.</p>
      <h2>Exceptions</h2>
      <p>The right of withdrawal does not apply to goods that are not suitable for return due to health protection
      or hygiene reasons once unsealed after delivery (products flagged as such are marked at checkout and in your
      order history).</p>
      <p>For digital content that is not supplied on a physical medium (downloads), the right of withdrawal expires
      once we have begun performance of the contract, if you have expressly agreed to this beginning before the end of
      the withdrawal period and have acknowledged that you thereby lose your right of withdrawal.</p>
      <h2>Model Withdrawal Form</h2>
      <p>(complete and submit this form only if you wish to withdraw from the contract) - or use the withdrawal
      request form linked from your order in your account.<br>
      To [Company name, Address, Email]:<br>
      I/We hereby give notice that I/We withdraw from my/our contract of sale of the following goods:
      [description of goods], ordered on [date], received on [date].<br>
      Name of consumer(s), address, date.</p>', 1),
    ('right-of-withdrawal', 'de', 'Widerrufsrecht',
     '<p><strong>Vorlage auf Basis der EU-Muster-Widerrufsbelehrung - Angaben in Klammern durch Ihre eigenen ersetzen
      und vor dem Livegang prüfen lassen.</strong></p>
      <h2>Widerrufsrecht</h2>
      <p>Sie haben das Recht, binnen vierzehn Tagen ohne Angabe von Gründen diesen Vertrag zu widerrufen. Die
      Widerrufsfrist beträgt vierzehn Tage ab dem Tag, an dem Sie oder ein von Ihnen benannter Dritter die Waren in
      Besitz genommen haben. Um Ihr Widerrufsrecht auszuüben, müssen Sie uns ([Firmenname], [Adresse], [E-Mail])
      mittels einer eindeutigen Erklärung (z. B. Brief oder E-Mail) über Ihren Entschluss informieren, oder das
      Widerrufsformular in Ihrem Kundenkonto bei der jeweiligen Bestellung nutzen. Zur Wahrung der Widerrufsfrist
      reicht es aus, dass Sie die Mitteilung vor Ablauf der Widerrufsfrist absenden.</p>
      <h2>Folgen des Widerrufs</h2>
      <p>Wenn Sie diesen Vertrag widerrufen, erstatten wir Ihnen alle Zahlungen, die wir von Ihnen erhalten haben,
      einschließlich der Lieferkosten (mit Ausnahme der zusätzlichen Kosten, die sich daraus ergeben, dass Sie eine
      andere Art der Lieferung als die von uns angebotene, günstigste Standardlieferung gewählt haben), unverzüglich
      und spätestens binnen vierzehn Tagen ab dem Tag, an dem die Mitteilung über Ihren Widerruf bei uns eingegangen
      ist. Sie tragen die unmittelbaren Kosten der Rücksendung der Waren.</p>
      <h2>Ausnahmen</h2>
      <p>Das Widerrufsrecht besteht nicht bei Waren, die aus Gründen des Gesundheitsschutzes oder der Hygiene nicht
      zur Rückgabe geeignet sind, wenn ihre Versiegelung nach der Lieferung entfernt wurde (entsprechend
      gekennzeichnete Produkte werden beim Checkout und in Ihrer Bestellhistorie markiert).</p>
      <p>Bei digitalen Inhalten, die nicht auf einem körperlichen Datenträger geliefert werden (Downloads), erlischt
      das Widerrufsrecht, sobald wir mit der Ausführung des Vertrags begonnen haben, wenn Sie ausdrücklich zugestimmt
      haben, dass wir vor Ablauf der Widerrufsfrist damit beginnen, und bestätigt haben, dass Sie dadurch Ihr
      Widerrufsrecht verlieren.</p>
      <h2>Muster-Widerrufsformular</h2>
      <p>(wenn Sie den Vertrag widerrufen wollen, füllen Sie dieses Formular aus und senden Sie es zurück) - oder
      nutzen Sie das Widerrufsformular bei Ihrer Bestellung im Kundenkonto.<br>
      An [Firmenname, Adresse, E-Mail]:<br>
      Hiermit widerrufe(n) ich/wir den von mir/uns abgeschlossenen Vertrag über den Kauf der folgenden Waren:
      [Bezeichnung der Waren], bestellt am [Datum], erhalten am [Datum].<br>
      Name der Verbraucher, Anschrift, Datum.</p>', 1),
    ('right-of-withdrawal', 'fr', 'Droit de rétractation',
     '<p><strong>Modèle basé sur les instructions types de l''UE - remplacez les mentions entre crochets par les
      vôtres et faites relire ce contenu avant la mise en ligne.</strong></p>
      <h2>Droit de rétractation</h2>
      <p>Vous disposez d''un délai de 14 jours pour exercer votre droit de rétractation sans avoir à justifier de
      motifs. Le délai de rétractation expire 14 jours après le jour où vous (ou un tiers que vous avez désigné)
      prenez physiquement possession des biens. Pour exercer ce droit, vous devez nous notifier ([Raison sociale],
      [Adresse], [E-mail]) votre décision au moyen d''une déclaration dénuée d''ambiguïté (lettre ou e-mail), ou en
      utilisant le formulaire de rétractation disponible depuis votre compte client. Pour respecter le délai, il
      suffit que vous transmettiez votre communication avant l''expiration du délai de rétractation.</p>
      <h2>Effets de la rétractation</h2>
      <p>En cas de rétractation, nous vous remboursons tous les paiements reçus, y compris les frais de livraison
      (à l''exception des frais supplémentaires découlant du choix d''un mode de livraison autre que le mode standard
      le moins coûteux que nous proposons), sans retard excessif et au plus tard 14 jours à compter du jour où nous
      sommes informés de votre décision de rétractation. Les frais directs de renvoi des biens restent à votre
      charge.</p>
      <h2>Exceptions</h2>
      <p>Le droit de rétractation ne s''applique pas aux biens descellés après livraison qui ne peuvent être renvoyés
      pour des raisons d''hygiène ou de protection de la santé (les produits concernés sont signalés lors du
      paiement et dans votre historique de commandes).</p>
      <p>Pour les contenus numériques qui ne sont pas fournis sur un support matériel (téléchargements), le droit de
      rétractation s''éteint dès que nous avons commencé l''exécution du contrat, si vous avez expressément accepté
      qu''elle commence avant la fin du délai de rétractation et reconnu que vous perdez ainsi ce droit.</p>
      <h2>Formulaire type de rétractation</h2>
      <p>(veuillez compléter et renvoyer ce formulaire uniquement si vous souhaitez vous rétracter) - ou utilisez le
      formulaire de rétractation lié à votre commande dans votre compte.<br>
      À l''attention de [Raison sociale, Adresse, E-mail] :<br>
      Je/nous vous notifie/notifions par la présente ma/notre rétractation du contrat portant sur la vente du bien
      suivant : [désignation du bien], commandé le [date], reçu le [date].<br>
      Nom du/des consommateur(s), adresse, date.</p>', 1),

    ('battery-return', 'en', 'Battery Take-Back',
     '<p><strong>Placeholder content - replace with your actual battery take-back arrangements before going live.</strong></p>
      <p>Products marked as containing a battery can be returned free of charge, separately from any other waste,
      either to [our stores/collection point address] or to any public battery collection point near you. Batteries
      must not be disposed of with household waste - the crossed-out wheeled bin symbol on the battery or its
      packaging indicates this. Returning used batteries helps prevent environmental harm from the substances they
      contain.</p>', 1),
    ('battery-return', 'de', 'Batterie-Rücknahme',
     '<p><strong>Platzhalterinhalt - vor dem Livegang durch Ihre tatsächlichen Rücknahmeregelungen ersetzen.</strong></p>
      <p>Produkte, die als batteriehaltig gekennzeichnet sind, können unentgeltlich getrennt vom sonstigen Abfall
      zurückgegeben werden - entweder an [unsere Verkaufsstelle/Sammeladresse] oder an jeder öffentlichen
      Batteriesammelstelle in Ihrer Nähe. Batterien dürfen nicht mit dem Hausmüll entsorgt werden - das Symbol der
      durchgestrichenen Mülltonne auf der Batterie oder deren Verpackung weist darauf hin. Die Rückgabe gebrauchter
      Batterien hilft, Umweltschäden durch die enthaltenen Stoffe zu vermeiden.</p>', 1),
    ('battery-return', 'fr', 'Reprise des piles et batteries',
     '<p><strong>Contenu provisoire - à remplacer par vos véritables modalités de reprise avant la mise en ligne.</strong></p>
      <p>Les produits signalés comme contenant une pile ou une batterie peuvent être rapportés gratuitement,
      séparément des autres déchets, soit à [notre magasin/point de collecte] soit à tout point de collecte public
      près de chez vous. Les piles et batteries ne doivent pas être jetées avec les ordures ménagères - le symbole
      de la poubelle barrée figurant sur la pile ou son emballage l''indique. Le retour des piles usagées contribue
      à prévenir les dommages environnementaux causés par les substances qu''elles contiennent.</p>', 1);

-- ------------------------------------------------------------
-- New email templates (Admin -> Email Templates). Seeded en/de only -
-- same fallback-to-English-for-fr gap the existing keys already have
-- (see lang/fr.php vs. the email_templates table, unrelated
-- mechanisms - Mailer::getTemplate() falls back to 'en' when a language
-- has no override for a key, so this isn't a regression).
-- ------------------------------------------------------------
INSERT INTO email_templates (template_key, language, subject, body_html) VALUES
    ('contact_form_notify_shop', 'en', 'New contact message from {{name}}',
     '<h2 style="margin-top:0;">New contact form submission</h2><p><strong>From:</strong> {{name}} ({{email}})</p><p><strong>Subject:</strong> {{subject}}</p><p>{{message}}</p>'),
    ('contact_form_notify_shop', 'de', 'Neue Kontaktnachricht von {{name}}',
     '<h2 style="margin-top:0;">Neue Kontaktformular-Nachricht</h2><p><strong>Von:</strong> {{name}} ({{email}})</p><p><strong>Betreff:</strong> {{subject}}</p><p>{{message}}</p>'),
    ('contact_form_confirmation', 'en', 'We received your message - {{shop_name}}',
     '<h2 style="margin-top:0;">Thanks for reaching out, {{name}}!</h2><p>We''ve received your message and will get back to you as soon as possible.</p>'),
    ('contact_form_confirmation', 'de', 'Wir haben Ihre Nachricht erhalten - {{shop_name}}',
     '<h2 style="margin-top:0;">Danke für Ihre Nachricht, {{name}}!</h2><p>Wir haben Ihre Nachricht erhalten und melden uns so schnell wie möglich bei Ihnen.</p>'),

    ('withdrawal_request_received', 'en', 'We received your withdrawal request for order {{order_number}}',
     '<h2 style="margin-top:0;">Withdrawal received</h2><p>Hi {{customer_name}}, we have received your withdrawal from order <strong>{{order_number}}</strong> on {{submitted_at}}. It covers:</p>{{withdrawal_items}}<p>Reason given: {{reason}}</p><p>Your withdrawal has the number {{request_number}}. We will get back to you shortly about the return and the refund.</p>'),
    ('withdrawal_request_received', 'de', 'Wir haben Ihren Widerruf zu Bestellung {{order_number}} erhalten',
     '<h2 style="margin-top:0;">Widerruf erhalten</h2><p>Hallo {{customer_name}}, Ihr Widerruf zur Bestellung <strong>{{order_number}}</strong> ist am {{submitted_at}} bei uns eingegangen. Er umfasst:</p>{{withdrawal_items}}<p>Angegebener Grund: {{reason}}</p><p>Ihr Widerruf hat die Nummer {{request_number}}. Wegen Rücksendung und Erstattung melden wir uns in Kürze bei Ihnen.</p>'),
    ('withdrawal_request_notify_shop', 'en', 'Withdrawal request for order {{order_number}}',
     '<h2 style="margin-top:0;">New withdrawal</h2><p>Order <strong>{{order_number}}</strong>, withdrawal {{request_number}} from {{customer_name}} ({{customer_email}}), received on {{submitted_at}}:</p>{{withdrawal_items}}<p>Reason given: {{reason}}</p>'),
    ('withdrawal_request_notify_shop', 'de', 'Widerruf zu Bestellung {{order_number}}',
     '<h2 style="margin-top:0;">Neuer Widerruf</h2><p>Bestellung <strong>{{order_number}}</strong>, Widerruf {{request_number}} von {{customer_name}} ({{customer_email}}), eingegangen am {{submitted_at}}:</p>{{withdrawal_items}}<p>Angegebener Grund: {{reason}}</p>'),
    ('withdrawal_request_approved', 'en', 'Your withdrawal request for order {{order_number}} was approved',
     '<h2 style="margin-top:0;">Withdrawal approved</h2><p>Hi {{customer_name}}, your withdrawal for order <strong>{{order_number}}</strong> has been approved. {{admin_notes}}</p>'),
    ('withdrawal_request_approved', 'de', 'Ihr Widerruf zu Bestellung {{order_number}} wurde genehmigt',
     '<h2 style="margin-top:0;">Widerruf genehmigt</h2><p>Hallo {{customer_name}}, Ihr Widerruf zur Bestellung <strong>{{order_number}}</strong> wurde genehmigt. {{admin_notes}}</p>'),
    ('withdrawal_request_rejected', 'en', 'Your withdrawal request for order {{order_number}} was rejected',
     '<h2 style="margin-top:0;">Withdrawal rejected</h2><p>Hi {{customer_name}}, your withdrawal for order <strong>{{order_number}}</strong> was rejected. {{admin_notes}}</p>'),
    ('withdrawal_request_rejected', 'de', 'Ihr Widerruf zu Bestellung {{order_number}} wurde abgelehnt',
     '<h2 style="margin-top:0;">Widerruf abgelehnt</h2><p>Hallo {{customer_name}}, Ihr Widerruf zur Bestellung <strong>{{order_number}}</strong> wurde abgelehnt. {{admin_notes}}</p>'),

    ('rma_ticket_received', 'en', 'We received your defect report for order {{order_number}}',
     '<h2 style="margin-top:0;">Defect report received</h2><p>Hi {{customer_name}}, we''ve received your report for <strong>{{product_name}}</strong> from order {{order_number}}. We''ll review it and get back to you.</p>'),
    ('rma_ticket_received', 'de', 'Wir haben Ihre Mängelmeldung zu Bestellung {{order_number}} erhalten',
     '<h2 style="margin-top:0;">Mängelmeldung erhalten</h2><p>Hallo {{customer_name}}, wir haben Ihre Meldung zu <strong>{{product_name}}</strong> aus Bestellung {{order_number}} erhalten und melden uns bei Ihnen.</p>'),
    ('rma_ticket_notify_shop', 'en', 'Defect report for order {{order_number}}',
     '<h2 style="margin-top:0;">New defect report</h2><p>Order <strong>{{order_number}}</strong>, product: {{product_name}}, claim type: {{warranty_claim_type}}</p><p>{{defect_description}}</p>'),
    ('rma_ticket_notify_shop', 'de', 'Mängelmeldung zu Bestellung {{order_number}}',
     '<h2 style="margin-top:0;">Neue Mängelmeldung</h2><p>Bestellung <strong>{{order_number}}</strong>, Artikel: {{product_name}}, Anspruch: {{warranty_claim_type}}</p><p>{{defect_description}}</p>'),
    ('rma_ticket_status_update', 'en', 'Update on your defect report for order {{order_number}}',
     '<h2 style="margin-top:0;">News on your defect report</h2><p>Your report for order <strong>{{order_number}}</strong> now has the status:</p><p style="font-size:18px;font-weight:bold;text-transform:uppercase;">{{status}}</p>{{resolution_notes}}'),
    ('rma_ticket_status_update', 'de', 'Neues zu Ihrer Mängelmeldung für Bestellung {{order_number}}',
     '<h2 style="margin-top:0;">Neues zu Ihrer Mängelmeldung</h2><p>Ihre Meldung zu Bestellung <strong>{{order_number}}</strong> hat jetzt den Status:</p><p style="font-size:18px;font-weight:bold;text-transform:uppercase;">{{status}}</p>{{resolution_notes}}');

-- French versions of all emails.
INSERT INTO email_templates (template_key, language, subject, body_html) VALUES
    ('_header', 'fr', NULL,
     '<div style="background:#1f2937;color:#fff;padding:20px 24px;"><h1 style="margin:0;font-size:20px;">{{shop_name}}</h1></div><div style="padding:24px;">'),
    ('_footer', 'fr', NULL,
     '<p style="margin-top:24px;color:#666;font-size:13px;">Pour toute question, répondez simplement à cet e-mail.</p><p style="margin-top:12px;color:#666;font-size:12px;">{{shop_details}}</p></div>'),
    ('order_confirmation', 'fr', 'Votre commande {{order_number}} chez {{shop_name}} a bien été reçue',
     '<h2 style="margin-top:0;">Merci pour votre commande, {{customer_name}} !</h2><p>Nous avons reçu votre commande <strong>{{order_number}}</strong> et la traiterons rapidement. Nous vous écrirons dès qu''il y aura du nouveau.</p>{{order_items_table}}{{bank_transfer_details}}{{legal_info}}'),
    ('invoice_resend', 'fr', 'Votre facture pour la commande {{order_number}} chez {{shop_name}}',
     '<h2 style="margin-top:0;">Voici votre facture, {{customer_name}}</h2><p>Comme demandé, vous trouverez ci-joint la facture <strong>{{invoice_number}}</strong> de votre commande <strong>{{order_number}}</strong>.</p>'),
    ('payment_reminder', 'fr', 'Rappel de paiement : votre commande {{order_number}} chez {{shop_name}}',
     '<h2 style="margin-top:0;">Paiement en attente, {{customer_name}}</h2><p>La commande <strong>{{order_number}}</strong> du {{order_date}} (montant total <strong>{{order_total}}</strong>) n''est pas encore enregistrée comme payée. Jours écoulés depuis la commande : {{days_since_order}}. Merci d''effectuer le paiement dès que possible, ou de nous contacter si vous avez déjà payé.</p>'),
    ('order_status_update', 'fr', 'Des nouvelles de votre commande {{order_number}} chez {{shop_name}}',
     '<h2 style="margin-top:0;">Le statut de votre commande a changé</h2><p>La commande <strong>{{order_number}}</strong> a maintenant le statut :</p><p style="font-size:18px;font-weight:bold;text-transform:uppercase;color:#1f2937;">{{status}}</p>{{tracking}}{{admin_notes}}'),
    ('registration_welcome', 'fr', 'Bienvenue chez {{shop_name}}, {{customer_name}} !',
     '<h2 style="margin-top:0;">Bienvenue, {{customer_name}} !</h2><p>Votre compte chez {{shop_name}} a été créé. Vous pouvez vous connecter à tout moment pour consulter vos commandes et les données de votre compte.</p><p><a href="{{account_url}}">Accéder à mon compte</a></p>'),
    ('password_reset', 'fr', 'Réinitialisez votre mot de passe chez {{shop_name}}',
     '<h2 style="margin-top:0;">Réinitialisation du mot de passe</h2><p>Bonjour {{customer_name}}, cliquez sur le lien ci-dessous pour choisir un nouveau mot de passe. Ce lien est valable 1 heure.</p><p><a href="{{reset_link}}">Réinitialiser mon mot de passe</a></p><p style="color:#666;font-size:13px;">Si vous n''êtes pas à l''origine de cette demande, vous pouvez ignorer cet e-mail.</p>'),
    ('account_deletion_warning', 'fr', 'Votre compte chez {{shop_name}} sera bientôt supprimé',
     '<h2 style="margin-top:0;">La suppression de votre compte est prévue</h2><p>Bonjour {{customer_name}}, votre compte est inactif depuis longtemps. Conformément à notre politique de conservation des données, il sera supprimé automatiquement le <strong>{{deletion_date}}</strong>, sauf si vous vous connectez d''ici là. Les commandes sont conservées sans vos données personnelles, comme la loi l''exige.</p><p><a href="{{login_url}}">Me connecter pour conserver mon compte</a></p>'),
    ('contact_form_notify_shop', 'fr', 'Nouveau message de {{name}}',
     '<h2 style="margin-top:0;">Nouveau message du formulaire de contact</h2><p><strong>De :</strong> {{name}} ({{email}})</p><p><strong>Objet :</strong> {{subject}}</p><p>{{message}}</p>'),
    ('contact_form_confirmation', 'fr', 'Nous avons reçu votre message - {{shop_name}}',
     '<h2 style="margin-top:0;">Merci pour votre message, {{name}} !</h2><p>Nous avons bien reçu votre message et vous répondrons dès que possible.</p>'),
    ('withdrawal_request_received', 'fr', 'Nous avons reçu votre rétractation pour la commande {{order_number}}',
     '<h2 style="margin-top:0;">Rétractation reçue</h2><p>Bonjour {{customer_name}}, nous avons reçu votre rétractation pour la commande <strong>{{order_number}}</strong> le {{submitted_at}}. Elle concerne :</p>{{withdrawal_items}}<p>Motif indiqué : {{reason}}</p><p>Votre rétractation porte le numéro {{request_number}}. Nous reviendrons vers vous rapidement au sujet du retour et du remboursement.</p>'),
    ('withdrawal_request_notify_shop', 'fr', 'Rétractation pour la commande {{order_number}}',
     '<h2 style="margin-top:0;">Nouvelle rétractation</h2><p>Commande <strong>{{order_number}}</strong>, rétractation {{request_number}} de {{customer_name}} ({{customer_email}}), reçue le {{submitted_at}} :</p>{{withdrawal_items}}<p>Motif indiqué : {{reason}}</p>'),
    ('withdrawal_request_approved', 'fr', 'Votre rétractation pour la commande {{order_number}} a été acceptée',
     '<h2 style="margin-top:0;">Rétractation acceptée</h2><p>Bonjour {{customer_name}}, votre rétractation pour la commande <strong>{{order_number}}</strong> a été acceptée. {{admin_notes}}</p>'),
    ('withdrawal_request_rejected', 'fr', 'Votre rétractation pour la commande {{order_number}} a été refusée',
     '<h2 style="margin-top:0;">Rétractation refusée</h2><p>Bonjour {{customer_name}}, votre rétractation pour la commande <strong>{{order_number}}</strong> a été refusée. {{admin_notes}}</p>'),
    ('rma_ticket_received', 'fr', 'Nous avons reçu votre signalement pour la commande {{order_number}}',
     '<h2 style="margin-top:0;">Signalement de défaut reçu</h2><p>Bonjour {{customer_name}}, nous avons reçu votre signalement concernant <strong>{{product_name}}</strong> de la commande {{order_number}}. Nous l''examinerons et reviendrons vers vous.</p>'),
    ('rma_ticket_notify_shop', 'fr', 'Défaut signalé pour la commande {{order_number}}',
     '<h2 style="margin-top:0;">Nouveau ticket SAV</h2><p>Commande <strong>{{order_number}}</strong>, produit : {{product_name}}, type de garantie : {{warranty_claim_type}}</p><p>{{defect_description}}</p>'),
    ('rma_ticket_status_update', 'fr', 'Des nouvelles de votre signalement pour la commande {{order_number}}',
     '<h2 style="margin-top:0;">Le statut de votre ticket SAV a changé</h2><p>Commande <strong>{{order_number}}</strong>, nouveau statut :</p><p style="font-size:18px;font-weight:bold;text-transform:uppercase;">{{status}}</p>{{resolution_notes}}');

-- ------------------------------------------------------------
-- Contact form (Controllers\Storefront\ContactController). Rate-limited
-- via Services\RateLimiter bound to contact_message_attempts (same class,
-- shape, and purpose as login_attempts - see that table's comment).
-- ------------------------------------------------------------
CREATE TABLE contact_messages (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    shop_id INT UNSIGNED NOT NULL DEFAULT 1, -- the shop it belongs to
    name VARCHAR(150) NOT NULL,
    email VARCHAR(190) NOT NULL,
    subject VARCHAR(200) NULL,
    message TEXT NOT NULL,
    order_number VARCHAR(32) NULL,
    customer_id INT UNSIGNED NULL,
    ip_address VARCHAR(45) NULL,
    status ENUM('new','read','replied','closed') NOT NULL DEFAULT 'new',
    admin_notes VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
    INDEX idx_contact_messages_status (status),
    INDEX idx_contact_messages_email (email),
    FOREIGN KEY (shop_id) REFERENCES shops(id)
) ENGINE=InnoDB;

-- Recent uses of the contact form, to slow down whoever sends too many
-- (Services\RateLimiter). identifier says who, without naming the person.
CREATE TABLE contact_message_attempts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    identifier VARCHAR(255) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_contact_attempts_identifier (identifier, created_at),
    INDEX idx_contact_attempts_created (created_at)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Right of withdrawal (Widerrufsrecht) - functional self-service flow,
-- not just the disclosure page above. withdrawal_request_items lets a
-- request cover a subset of an order's items, since is_hygiene_product
-- items must be excludable individually (see products.is_hygiene_product).
-- Models\WithdrawalRequest extends the shared Models\CustomerRequest base
-- it has in common with Models\RmaTicket below.
-- ------------------------------------------------------------
CREATE TABLE withdrawal_requests (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    -- Format: Admin -> Numbering (Services\NumberSequenceService).
    withdrawal_number VARCHAR(50) NOT NULL UNIQUE,
    order_id INT UNSIGNED NOT NULL,
    customer_id INT UNSIGNED NULL,
    reason TEXT NULL,
    status ENUM('submitted','under_review','approved','rejected','refunded','cancelled') NOT NULL DEFAULT 'submitted',
    requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    -- Snapshotted at submission time (see Models\WithdrawalRequest::calculateDeadline())
    -- rather than recomputed later, so a later change to the
    -- withdrawal_period_days/assumed_delivery_days_after_shipment settings
    -- never retroactively moves an already-submitted request's deadline.
    -- NULL if the order hadn't been shipped yet.
    deadline_at DATETIME NULL,
    admin_notes VARCHAR(500) NULL,
    processed_by INT UNSIGNED NULL,
    processed_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
    FOREIGN KEY (processed_by) REFERENCES admin_users(id) ON DELETE SET NULL,
    UNIQUE KEY uniq_withdrawal_order (order_id),
    INDEX idx_withdrawal_status (status)
) ENGINE=InnoDB;

-- Which items of the order a withdrawal is about, one row per item
CREATE TABLE withdrawal_request_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    withdrawal_request_id INT UNSIGNED NOT NULL,
    order_item_id INT UNSIGNED NOT NULL,
    FOREIGN KEY (withdrawal_request_id) REFERENCES withdrawal_requests(id) ON DELETE CASCADE,
    FOREIGN KEY (order_item_id) REFERENCES order_items(id) ON DELETE CASCADE,
    UNIQUE KEY uniq_withdrawal_item (withdrawal_request_id, order_item_id)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- RMA / defect tickets - warranty-based returns, distinct from the no-
-- reason-needed withdrawal right above (different legal basis, different
-- (much longer) time window - see products.statutory_warranty_months/
-- manufacturer_warranty_months and Models\RmaTicket::isEligible()).
-- Item-level (order_item_id), not order-level, since a defect claim is
-- always about one specific product.
-- ------------------------------------------------------------
CREATE TABLE rma_tickets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    -- Format: Admin -> Numbering (Services\NumberSequenceService).
    rma_number VARCHAR(50) NOT NULL UNIQUE,
    order_id INT UNSIGNED NOT NULL,
    order_item_id INT UNSIGNED NOT NULL,
    customer_id INT UNSIGNED NULL,
    defect_description TEXT NOT NULL,
    warranty_claim_type ENUM('statutory','manufacturer') NOT NULL DEFAULT 'statutory',
    status ENUM('submitted','under_review','awaiting_return','approved','rejected','repaired','replaced','refunded','closed') NOT NULL DEFAULT 'submitted',
    resolution_notes VARCHAR(500) NULL,
    admin_notes VARCHAR(500) NULL,
    requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    processed_by INT UNSIGNED NULL,
    processed_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (order_item_id) REFERENCES order_items(id) ON DELETE CASCADE,
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
    FOREIGN KEY (processed_by) REFERENCES admin_users(id) ON DELETE SET NULL,
    INDEX idx_rma_status (status)
) ENGINE=InnoDB;

-- Defect photo evidence - up to 5 per ticket (enforced in
-- Controllers\Storefront\RmaController), validated the same
-- extension-whitelist-plus-real-content-check way as
-- product images (see docs/SECURITY_AUDIT.md finding #6).
CREATE TABLE rma_ticket_attachments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    rma_ticket_id INT UNSIGNED NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (rma_ticket_id) REFERENCES rma_tickets(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Legal documents (Admin -> Legal Documents) - either an uploaded PDF or
-- one generated on the fly from admin-typed text via
-- Services\PdfDocumentGenerator (built on the same SimplePdf writer
-- InvoiceGenerator already uses - no new dependency). `type` is a free
-- string key (not an ENUM) so a new document type never needs a schema
-- change - 'cancellation_policy' and 'warranty_terms' are just the two
-- the admin UI suggests out of the box.
-- ------------------------------------------------------------
CREATE TABLE legal_documents (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    shop_id INT UNSIGNED NOT NULL DEFAULT 1, -- the shop it belongs to
    type VARCHAR(60) NOT NULL,
    language VARCHAR(5) NOT NULL DEFAULT 'en',
    title VARCHAR(200) NOT NULL,
    source_mode ENUM('uploaded','generated') NOT NULL,
    file_path VARCHAR(255) NULL,
    generated_text LONGTEXT NULL,
    generated_pdf_path VARCHAR(255) NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_legal_doc_type_lang (shop_id, type, language),
    FOREIGN KEY (shop_id) REFERENCES shops(id)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Admin -> Numbering (Services\NumberSequenceService) - one row per
-- document type, all four seeded below since `type` is a fixed,
-- code-defined set (not admin-creatable) rather than an open list like
-- legal_documents.type above. Deliberately does NOT include order numbers
-- (orders.order_number) - those stay date+random on purpose, since a
-- sequential/guessable order number would reintroduce the brute-forceable
-- guest-order-lookup issue docs/SECURITY_AUDIT.md finding #4 fixed.
-- ------------------------------------------------------------
CREATE TABLE number_sequences (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    type VARCHAR(30) NOT NULL UNIQUE,
    prefix VARCHAR(20) NOT NULL DEFAULT '',
    suffix VARCHAR(20) NOT NULL DEFAULT '',
    -- Raw PHP date() format tokens (e.g. "Y", "Ym"); '' means no date
    -- component at all. Non-letter characters (e.g. "-") aren't reserved
    -- date() tokens, so an admin can bake a literal separator straight
    -- into this without any escaping - see Services\NumberSequenceService.
    date_format VARCHAR(20) NOT NULL DEFAULT '',
    padding TINYINT UNSIGNED NOT NULL DEFAULT 6,
    start_value INT UNSIGNED NOT NULL DEFAULT 1,
    increment INT UNSIGNED NOT NULL DEFAULT 1,
    -- The live counter - the next number that will actually be issued.
    -- Admin-editable (e.g. to skip ahead past existing numbers), unlike
    -- start_value which only matters again on the next reset.
    next_value INT UNSIGNED NOT NULL DEFAULT 1,
    -- Only meaningful when date_format isn't '' - see
    -- Services\NumberSequenceService::next() for the reset logic.
    reset_on_date_change TINYINT(1) NOT NULL DEFAULT 0,
    -- The date_format output as of the last-issued number, used to detect
    -- a period rollover (e.g. year change) worth resetting on.
    current_period_key VARCHAR(20) NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO number_sequences (type, prefix, suffix, date_format, padding, start_value, increment, next_value) VALUES
    ('customer', 'C-', '', '', 6, 1, 1, 1),
    ('invoice', 'INV-', '', 'Y', 6, 1, 1, 1),
    ('rma_ticket', 'RMA-', '', '', 5, 1, 1, 1),
    ('withdrawal_request', 'WD-', '', '', 5, 1, 1, 1);

-- Coupon codes (Services\Coupons). How often one was used is counted from the orders.
CREATE TABLE coupons (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    shop_id INT UNSIGNED NOT NULL DEFAULT 1, -- the shop it belongs to
    code VARCHAR(40) NOT NULL,
    type ENUM('percent','fixed','shipping') NOT NULL,
    value DECIMAL(10,2) NOT NULL DEFAULT 0.00, -- per cent, or an amount including tax
    min_order_value DECIMAL(10,2) NULL, -- goods including tax
    starts_at DATE NULL,
    ends_at DATE NULL, -- last day
    max_uses INT UNSIGNED NULL,
    once_per_customer TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (shop_id) REFERENCES shops(id),
    UNIQUE KEY uniq_coupon_code (shop_id, code)
) ENGINE=InnoDB;

-- Wishlists: a pair of customer and product, which can only exist once
CREATE TABLE wishlist_items (
    customer_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (customer_id, product_id),
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- One review per customer and product, shown once approved (Services\Reviews).
CREATE TABLE product_reviews (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    shop_id INT UNSIGNED NOT NULL DEFAULT 1, -- the shop it belongs to
    product_id INT UNSIGNED NOT NULL,
    customer_id INT UNSIGNED NOT NULL,
    author_name VARCHAR(110) NOT NULL,
    rating TINYINT UNSIGNED NOT NULL,
    review_text VARCHAR(2000) NOT NULL DEFAULT '',
    status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_review (product_id, customer_id),
    INDEX idx_review_status (status),
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    FOREIGN KEY (shop_id) REFERENCES shops(id)
) ENGINE=InnoDB;

-- Changing the email address of an account (Controllers\Storefront\ProfileController).
INSERT INTO email_templates (template_key, language, subject, body_html) VALUES
    ('email_change_confirm', 'en', 'Confirm your new email address',
     '<h2 style="margin-top:0;">Confirm your new email address</h2><p>Hi {{customer_name}}, please confirm that this is the new email address of your account at {{shop_name}}. The link is valid for 24 hours.</p><p style="text-align:center;margin:24px 0;"><a href="{{confirm_link}}" style="background:#2563eb;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;">Confirm address</a></p><p>If you did not ask for this, ignore this email. Nothing changes.</p>'),
    ('email_change_confirm', 'de', 'Bestätigen Sie Ihre neue E-Mail-Adresse',
     '<h2 style="margin-top:0;">Bestätigen Sie Ihre neue E-Mail-Adresse</h2><p>Hallo {{customer_name}}, bitte bestätigen Sie, dass dies die neue E-Mail-Adresse Ihres Kontos bei {{shop_name}} ist. Der Link gilt 24 Stunden.</p><p style="text-align:center;margin:24px 0;"><a href="{{confirm_link}}" style="background:#2563eb;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;">Adresse bestätigen</a></p><p>Haben Sie das nicht veranlasst, ignorieren Sie diese E-Mail. Es ändert sich nichts.</p>'),
    ('email_change_confirm', 'fr', 'Confirmez votre nouvelle adresse e-mail',
     '<h2 style="margin-top:0;">Confirmez votre nouvelle adresse e-mail</h2><p>Bonjour {{customer_name}}, veuillez confirmer que ceci est la nouvelle adresse e-mail de votre compte chez {{shop_name}}. Le lien est valable 24 heures.</p><p style="text-align:center;margin:24px 0;"><a href="{{confirm_link}}" style="background:#2563eb;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;">Confirmer l''adresse</a></p><p>Si vous n''êtes pas à l''origine de cette demande, ignorez cet e-mail. Rien ne change.</p>'),
    ('email_changed', 'en', 'The email address of your account was changed',
     '<h2 style="margin-top:0;">The email address of your account was changed</h2><p>Hi {{customer_name}}, your account at {{shop_name}} now uses a different email address. This address no longer works for signing in.</p><p>If this wasn''t you, please contact us at once: {{shop_email}}</p>'),
    ('email_changed', 'de', 'Die E-Mail-Adresse Ihres Kontos wurde geändert',
     '<h2 style="margin-top:0;">Die E-Mail-Adresse Ihres Kontos wurde geändert</h2><p>Hallo {{customer_name}}, Ihr Konto bei {{shop_name}} verwendet jetzt eine andere E-Mail-Adresse. Mit dieser Adresse können Sie sich nicht mehr anmelden.</p><p>Waren Sie das nicht, melden Sie sich bitte sofort bei uns: {{shop_email}}</p>'),
    ('email_changed', 'fr', 'L''adresse e-mail de votre compte a été modifiée',
     '<h2 style="margin-top:0;">L''adresse e-mail de votre compte a été modifiée</h2><p>Bonjour {{customer_name}}, votre compte chez {{shop_name}} utilise désormais une autre adresse e-mail. Cette adresse ne permet plus de se connecter.</p><p>Si ce n''était pas vous, contactez-nous immédiatement : {{shop_email}}</p>');

-- ------------------------------------------------------------
-- Emails added later, in all languages
-- ------------------------------------------------------------
INSERT IGNORE INTO email_templates (template_key, language, subject, body_html) VALUES
    ('terms_changed', 'en', 'New terms and conditions at {{shop_name}}',
     '<h2 style="margin-top:0;">Our terms and conditions have changed</h2><p>Hi {{customer_name}}, we have changed our general terms and conditions. You can read the new version here:</p><p><a href="{{terms_url}}">Read the new terms and conditions</a></p><p>{{what_to_do}}</p>'),
    ('terms_changed', 'de', 'Neue AGB bei {{shop_name}}',
     '<h2 style="margin-top:0;">Unsere AGB haben sich geändert</h2><p>Hallo {{customer_name}}, wir haben unsere Allgemeinen Geschäftsbedingungen geändert. Die neue Fassung finden Sie hier:</p><p><a href="{{terms_url}}">Neue AGB lesen</a></p><p>{{what_to_do}}</p>'),
    ('terms_changed', 'fr', 'Nouvelles conditions générales chez {{shop_name}}',
     '<h2 style="margin-top:0;">Nos conditions générales ont changé</h2><p>Bonjour {{customer_name}}, nous avons modifié nos conditions générales de vente. Vous trouverez la nouvelle version ici :</p><p><a href="{{terms_url}}">Lire les nouvelles conditions générales</a></p><p>{{what_to_do}}</p>');

-- Quotes: a customer asks for a price for the cart, the shop names one - see
-- Services\Quotes. Prices are without tax, in the currency of the shop.
CREATE TABLE quotes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    shop_id INT UNSIGNED NOT NULL DEFAULT 1, -- the shop it belongs to
    customer_id INT UNSIGNED NOT NULL,
    status ENUM('requested','offered','rejected','declined','accepted') NOT NULL DEFAULT 'requested',
    message TEXT NULL,        -- from the customer
    answer TEXT NULL,         -- from the shop
    valid_until DATE NULL,    -- last day
    order_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    answered_at DATETIME NULL,
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL,
    FOREIGN KEY (shop_id) REFERENCES shops(id)
) ENGINE=InnoDB;

CREATE TABLE quote_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    quote_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NULL,
    option_value_ids VARCHAR(255) NULL,
    product_name VARCHAR(200) NOT NULL,
    sku VARCHAR(64) NULL,
    option_summary VARCHAR(255) NULL,
    quantity INT NOT NULL,
    listed_price DECIMAL(12,4) NOT NULL, -- for one piece, when it was requested
    price DECIMAL(12,4) NULL,            -- offered
    FOREIGN KEY (quote_id) REFERENCES quotes(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB;

INSERT IGNORE INTO email_templates (template_key, language, subject, body_html) VALUES
    ('company_request_notify_shop', 'en', 'New company account: {{company}}',
     '<h2 style="margin-top:0;">A company wants to register</h2><p>{{customer_name}} has registered for a company. Please check the details and approve the account.</p><p>Company: {{company}}<br>VAT ID: {{vat_id}}</p><p style="text-align:center;margin:24px 0;"><a href="{{admin_url}}" style="display:inline-block;background:#111827;color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none;">Check the company</a></p>'),
    ('company_request_notify_shop', 'de', 'Neues Firmenkonto: {{company}}',
     '<h2 style="margin-top:0;">Eine Firma möchte sich registrieren</h2><p>{{customer_name}} hat sich für eine Firma registriert. Bitte prüfen Sie die Angaben und geben Sie das Konto frei.</p><p>Firma: {{company}}<br>USt-IdNr.: {{vat_id}}</p><p style="text-align:center;margin:24px 0;"><a href="{{admin_url}}" style="display:inline-block;background:#111827;color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none;">Firma prüfen</a></p>'),
    ('company_request_notify_shop', 'fr', 'Nouveau compte entreprise : {{company}}',
     '<h2 style="margin-top:0;">Une entreprise souhaite s''inscrire</h2><p>{{customer_name}} s''est inscrit pour une entreprise. Veuillez vérifier les informations et valider le compte.</p><p>Entreprise : {{company}}<br>N° de TVA : {{vat_id}}</p><p style="text-align:center;margin:24px 0;"><a href="{{admin_url}}" style="display:inline-block;background:#111827;color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none;">Vérifier l''entreprise</a></p>'),
    ('company_approved', 'en', 'Your company account at {{shop_name}} is approved',
     '<h2 style="margin-top:0;">Your company account is approved</h2><p>Hi {{customer_name}}, we have approved the account for {{company}}. Your prices apply from now on as soon as you are signed in.</p><p style="text-align:center;margin:24px 0;"><a href="{{login_url}}" style="display:inline-block;background:#111827;color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none;">Sign in</a></p>'),
    ('company_approved', 'de', 'Ihr Firmenkonto bei {{shop_name}} ist freigegeben',
     '<h2 style="margin-top:0;">Ihr Firmenkonto ist freigegeben</h2><p>Hallo {{customer_name}}, wir haben das Konto für {{company}} freigegeben. Ihre Preise gelten ab sofort, sobald Sie angemeldet sind.</p><p style="text-align:center;margin:24px 0;"><a href="{{login_url}}" style="display:inline-block;background:#111827;color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none;">Anmelden</a></p>'),
    ('company_approved', 'fr', 'Votre compte entreprise chez {{shop_name}} est validé',
     '<h2 style="margin-top:0;">Votre compte entreprise est validé</h2><p>Bonjour {{customer_name}}, nous avons validé le compte de {{company}}. Vos prix s''appliquent dès maintenant lorsque vous êtes connecté.</p><p style="text-align:center;margin:24px 0;"><a href="{{login_url}}" style="display:inline-block;background:#111827;color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none;">Se connecter</a></p>'),
    ('company_rejected', 'en', 'Your company account at {{shop_name}}',
     '<h2 style="margin-top:0;">We could not approve your company account</h2><p>Hi {{customer_name}}, unfortunately we could not approve the account for {{company}}. You can still order as a private customer. If you have any questions, just reply to this email.</p>'),
    ('company_rejected', 'de', 'Ihr Firmenkonto bei {{shop_name}}',
     '<h2 style="margin-top:0;">Wir konnten Ihr Firmenkonto nicht freigeben</h2><p>Hallo {{customer_name}}, leider konnten wir das Konto für {{company}} nicht freigeben. Sie können weiterhin als Privatkunde bestellen. Bei Fragen antworten Sie einfach auf diese E-Mail.</p>'),
    ('company_rejected', 'fr', 'Votre compte entreprise chez {{shop_name}}',
     '<h2 style="margin-top:0;">Nous n''avons pas pu valider votre compte entreprise</h2><p>Bonjour {{customer_name}}, nous n''avons malheureusement pas pu valider le compte de {{company}}. Vous pouvez toujours commander en tant que particulier. Pour toute question, répondez simplement à cet e-mail.</p>'),
    ('quote_request_notify_shop', 'en', 'Quote request {{quote_number}}',
     '<h2 style="margin-top:0;">A customer asks for a quote</h2><p>{{customer_name}} asks for a quote ({{quote_number}}).</p><p>{{message}}</p><p style="text-align:center;margin:24px 0;"><a href="{{admin_url}}" style="display:inline-block;background:#111827;color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none;">Answer the request</a></p>'),
    ('quote_request_notify_shop', 'de', 'Angebotsanfrage {{quote_number}}',
     '<h2 style="margin-top:0;">Ein Kunde fragt ein Angebot an</h2><p>{{customer_name}} bittet um ein Angebot ({{quote_number}}).</p><p>{{message}}</p><p style="text-align:center;margin:24px 0;"><a href="{{admin_url}}" style="display:inline-block;background:#111827;color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none;">Anfrage beantworten</a></p>'),
    ('quote_request_notify_shop', 'fr', 'Demande de devis {{quote_number}}',
     '<h2 style="margin-top:0;">Un client demande un devis</h2><p>{{customer_name}} demande un devis ({{quote_number}}).</p><p>{{message}}</p><p style="text-align:center;margin:24px 0;"><a href="{{admin_url}}" style="display:inline-block;background:#111827;color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none;">Répondre à la demande</a></p>'),
    ('quote_offered', 'en', 'Our quote {{quote_number}}',
     '<h2 style="margin-top:0;">Our quote for you</h2><p>Hi {{customer_name}}, here is our quote {{quote_number}}. {{valid_until}}</p><p>{{answer}}</p><p style="text-align:center;margin:24px 0;"><a href="{{quote_url}}" style="display:inline-block;background:#111827;color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none;">View and order</a></p>'),
    ('quote_offered', 'de', 'Unser Angebot {{quote_number}}',
     '<h2 style="margin-top:0;">Unser Angebot für Sie</h2><p>Hallo {{customer_name}}, hier ist unser Angebot {{quote_number}}. {{valid_until}}</p><p>{{answer}}</p><p style="text-align:center;margin:24px 0;"><a href="{{quote_url}}" style="display:inline-block;background:#111827;color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none;">Ansehen und bestellen</a></p>'),
    ('quote_offered', 'fr', 'Notre devis {{quote_number}}',
     '<h2 style="margin-top:0;">Notre devis pour vous</h2><p>Bonjour {{customer_name}}, voici notre devis {{quote_number}}. {{valid_until}}</p><p>{{answer}}</p><p style="text-align:center;margin:24px 0;"><a href="{{quote_url}}" style="display:inline-block;background:#111827;color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none;">Voir et commander</a></p>'),
    ('quote_rejected', 'en', 'Your quote request {{quote_number}}',
     '<h2 style="margin-top:0;">We can''t make you an offer</h2><p>Hi {{customer_name}}, unfortunately we can''t make you an offer for your request {{quote_number}}.</p><p>{{answer}}</p>'),
    ('quote_rejected', 'de', 'Ihre Angebotsanfrage {{quote_number}}',
     '<h2 style="margin-top:0;">Wir können Ihnen kein Angebot machen</h2><p>Hallo {{customer_name}}, leider können wir Ihnen zu Ihrer Anfrage {{quote_number}} kein Angebot machen.</p><p>{{answer}}</p>'),
    ('quote_rejected', 'fr', 'Votre demande de devis {{quote_number}}',
     '<h2 style="margin-top:0;">Nous ne pouvons pas vous faire d''offre</h2><p>Bonjour {{customer_name}}, nous ne pouvons malheureusement pas vous faire d''offre pour votre demande {{quote_number}}.</p><p>{{answer}}</p>');

-- License keys and newsletter
INSERT IGNORE INTO settings (setting_key, setting_value) VALUES ('license_keys_enabled', '0'), ('newsletter_enabled', '0');

INSERT IGNORE INTO email_templates (template_key, language, subject, body_html) VALUES
    ('license_keys', 'en', 'Your license key for order {{order_number}}',
     '<h2 style="margin-top:0;">Here is your license key</h2><p>Hi {{customer_name}}, this is the license key for your order {{order_number}}. Please keep it in a safe place.</p>{{license_keys}}<p style="text-align:center;margin:24px 0;"><a href="{{download_url}}" style="background:#2563eb;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;">Go to your downloads</a></p>'),
    ('license_keys', 'de', 'Ihr Lizenzschlüssel zur Bestellung {{order_number}}',
     '<h2 style="margin-top:0;">Hier ist Ihr Lizenzschlüssel</h2><p>Hallo {{customer_name}}, hier kommt der Lizenzschlüssel zu Ihrer Bestellung {{order_number}}. Bitte bewahren Sie ihn gut auf.</p>{{license_keys}}<p style="text-align:center;margin:24px 0;"><a href="{{download_url}}" style="background:#2563eb;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;">Zu Ihren Downloads</a></p>'),
    ('license_keys', 'fr', 'Votre clé de licence pour la commande {{order_number}}',
     '<h2 style="margin-top:0;">Voici votre clé de licence</h2><p>Bonjour {{customer_name}}, voici la clé de licence de votre commande {{order_number}}. Conservez-la bien.</p>{{license_keys}}<p style="text-align:center;margin:24px 0;"><a href="{{download_url}}" style="background:#2563eb;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;">Vers vos téléchargements</a></p>'),
    ('newsletter_confirm', 'en', 'Please confirm: newsletter of {{shop_name}}',
     '<h2 style="margin-top:0;">One more click</h2><p>Somebody entered this address for our newsletter. If that was you, please confirm it:</p><p style="text-align:center;margin:24px 0;"><a href="{{confirm_url}}" style="background:#2563eb;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;">Confirm</a></p><p>Otherwise just ignore this email. You will not hear from us then, and the address is deleted.</p>'),
    ('newsletter_confirm', 'de', 'Bitte bestätigen: Newsletter von {{shop_name}}',
     '<h2 style="margin-top:0;">Noch ein Klick</h2><p>Diese Adresse wurde für unseren Newsletter eingetragen. Waren Sie das, bestätigen Sie es bitte:</p><p style="text-align:center;margin:24px 0;"><a href="{{confirm_url}}" style="background:#2563eb;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;">Bestätigen</a></p><p>Falls nicht, ignorieren Sie diese E-Mail einfach. Sie hören dann nichts weiter von uns, und die Adresse wird gelöscht.</p>'),
    ('newsletter_confirm', 'fr', 'Veuillez confirmer : newsletter de {{shop_name}}',
     '<h2 style="margin-top:0;">Encore un clic</h2><p>Cette adresse a été inscrite à notre newsletter. Si c''était vous, veuillez le confirmer :</p><p style="text-align:center;margin:24px 0;"><a href="{{confirm_url}}" style="background:#2563eb;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;">Confirmer</a></p><p>Sinon, ignorez simplement cet e-mail. Vous ne recevrez rien d''autre de notre part et l''adresse sera supprimée.</p>'),
    ('newsletter', 'en', '{{newsletter_subject}}',
     '{{newsletter_content}}<p style="color:#666;font-size:12px;border-top:1px solid #e5e7eb;margin-top:32px;padding-top:12px;">You get this email because you subscribed to our newsletter. <a href="{{unsubscribe_url}}">Unsubscribe</a></p>'),
    ('newsletter', 'de', '{{newsletter_subject}}',
     '{{newsletter_content}}<p style="color:#666;font-size:12px;border-top:1px solid #e5e7eb;margin-top:32px;padding-top:12px;">Sie erhalten diese E-Mail, weil Sie unseren Newsletter abonniert haben. <a href="{{unsubscribe_url}}">Abmelden</a></p>'),
    ('newsletter', 'fr', '{{newsletter_subject}}',
     '{{newsletter_content}}<p style="color:#666;font-size:12px;border-top:1px solid #e5e7eb;margin-top:32px;padding-top:12px;">Vous recevez cet e-mail car vous êtes abonné à notre newsletter. <a href="{{unsubscribe_url}}">Se désabonner</a></p>');

-- ------------------------------------------------------------
-- Spanish, Dutch and Polish: emails and page templates
-- ------------------------------------------------------------
INSERT IGNORE INTO email_templates (template_key, language, subject, body_html) VALUES
    ('_header', 'es', NULL,
     '<div style="background:#1f2937;color:#fff;padding:20px 24px;"><h1 style="margin:0;font-size:20px;">{{shop_name}}</h1></div><div style="padding:24px;">'),
    ('_footer', 'es', NULL,
     '<p style="margin-top:24px;color:#666;font-size:13px;">Si tiene alguna pregunta, responda simplemente a este correo.</p><p style="margin-top:12px;color:#666;font-size:12px;">{{shop_details}}</p></div>'),
    ('order_confirmation', 'es', 'Hemos recibido su pedido {{order_number}} en {{shop_name}}',
     '<h2 style="margin-top:0;">¡Gracias por su pedido, {{customer_name}}!</h2><p>Hemos recibido su pedido <strong>{{order_number}}</strong> y lo tramitaremos en breve. Le escribiremos en cuanto haya novedades.</p>{{order_items_table}}{{bank_transfer_details}}{{legal_info}}'),
    ('order_notify_shop', 'es', 'Nuevo pedido {{order_number}} de {{customer_name}}',
     '<h2 style="margin-top:0;">Nuevo pedido</h2><p><a href="{{order_url}}">{{order_number}}</a></p><p>{{shipping_address}}<br>{{customer_email}}</p><p><strong>Pago:</strong> {{payment_method}}</p>{{customer_notes}}{{order_items_table}}'),
    ('payment_problem_notify_shop', 'es', 'Compruebe el pago del pedido {{order_number}}',
     '<h2 style="margin-top:0;">Compruebe este pago</h2><p>{{problem}}</p><p>Pedido: <a href="{{order_url}}">{{order_number}}</a></p>'),
    ('download_ready', 'es', 'Sus descargas del pedido {{order_number}} en {{shop_name}}',
     '<h2 style="margin-top:0;">Sus descargas están listas, {{customer_name}}</h2><p>Estos son los archivos de su pedido <strong>{{order_number}}</strong>:</p>{{download_files}}<p><a href="{{download_url}}">Ir a sus descargas</a></p><p style="color:#666;font-size:13px;">{{download_terms}}</p><p style="color:#666;font-size:13px;">Este enlace es solo para usted. No lo comparta con nadie.</p>'),
    ('invoice_resend', 'es', 'Su factura del pedido {{order_number}} en {{shop_name}}',
     '<h2 style="margin-top:0;">Aquí tiene su factura, {{customer_name}}</h2><p>Como ha solicitado, adjuntamos la factura <strong>{{invoice_number}}</strong> de su pedido <strong>{{order_number}}</strong>.</p>'),
    ('payment_reminder', 'es', 'Recordatorio de pago: su pedido {{order_number}} en {{shop_name}}',
     '<h2 style="margin-top:0;">Pago pendiente, {{customer_name}}</h2><p>El pedido <strong>{{order_number}}</strong> del {{order_date}} (importe total <strong>{{order_total}}</strong>) todavía no consta como pagado. Días transcurridos desde el pedido: {{days_since_order}}. Realice el pago lo antes posible o póngase en contacto con nosotros si ya ha pagado.</p>'),
    ('order_status_update', 'es', 'Novedades sobre su pedido {{order_number}} en {{shop_name}}',
     '<h2 style="margin-top:0;">El estado de su pedido ha cambiado</h2><p>El pedido <strong>{{order_number}}</strong> tiene ahora el estado:</p><p style="font-size:18px;font-weight:bold;text-transform:uppercase;color:#1f2937;">{{status}}</p>{{tracking}}{{admin_notes}}'),
    ('registration_welcome', 'es', 'Le damos la bienvenida a {{shop_name}}, {{customer_name}}',
     '<h2 style="margin-top:0;">¡Hola, {{customer_name}}!</h2><p>Su cuenta en {{shop_name}} se ha creado. Puede iniciar sesión en cualquier momento para ver sus pedidos y los datos de su cuenta.</p><p><a href="{{account_url}}">Ir a mi cuenta</a></p>'),
    ('password_reset', 'es', 'Restablezca su contraseña en {{shop_name}}',
     '<h2 style="margin-top:0;">Restablecer la contraseña</h2><p>Hola, {{customer_name}}: haga clic en el enlace de abajo para elegir una contraseña nueva. El enlace es válido durante 1 hora.</p><p><a href="{{reset_link}}">Restablecer mi contraseña</a></p><p style="color:#666;font-size:13px;">Si no lo ha solicitado, puede ignorar este correo.</p>'),
    ('account_deletion_warning', 'es', 'Su cuenta en {{shop_name}} se eliminará pronto',
     '<h2 style="margin-top:0;">Está prevista la eliminación de su cuenta</h2><p>Hola, {{customer_name}}: su cuenta lleva mucho tiempo inactiva. Según nuestra política de conservación de datos, se eliminará automáticamente el <strong>{{deletion_date}}</strong>, a menos que inicie sesión antes. Los pedidos se conservan sin sus datos personales, como exige la ley.</p><p><a href="{{login_url}}">Iniciar sesión para conservar mi cuenta</a></p>'),
    ('contact_form_notify_shop', 'es', 'Nuevo mensaje de {{name}}',
     '<h2 style="margin-top:0;">Nuevo mensaje del formulario de contacto</h2><p><strong>De:</strong> {{name}} ({{email}})</p><p><strong>Asunto:</strong> {{subject}}</p><p>{{message}}</p>'),
    ('contact_form_confirmation', 'es', 'Hemos recibido su mensaje - {{shop_name}}',
     '<h2 style="margin-top:0;">¡Gracias por escribirnos, {{name}}!</h2><p>Hemos recibido su mensaje y le responderemos lo antes posible.</p>'),
    ('withdrawal_request_received', 'es', 'Hemos recibido su desistimiento del pedido {{order_number}}',
     '<h2 style="margin-top:0;">Desistimiento recibido</h2><p>Hola, {{customer_name}}: hemos recibido su desistimiento del pedido <strong>{{order_number}}</strong> el {{submitted_at}}. Afecta a:</p>{{withdrawal_items}}<p>Motivo indicado: {{reason}}</p><p>Su desistimiento tiene el número {{request_number}}. En breve le escribiremos sobre la devolución y el reembolso.</p>'),
    ('withdrawal_request_notify_shop', 'es', 'Desistimiento del pedido {{order_number}}',
     '<h2 style="margin-top:0;">Nuevo desistimiento</h2><p>Pedido <strong>{{order_number}}</strong>, desistimiento {{request_number}} de {{customer_name}} ({{customer_email}}), recibido el {{submitted_at}}:</p>{{withdrawal_items}}<p>Motivo indicado: {{reason}}</p>'),
    ('withdrawal_request_approved', 'es', 'Su desistimiento del pedido {{order_number}} se ha aceptado',
     '<h2 style="margin-top:0;">Desistimiento aceptado</h2><p>Hola, {{customer_name}}: su desistimiento del pedido <strong>{{order_number}}</strong> se ha aceptado. {{admin_notes}}</p>'),
    ('withdrawal_request_rejected', 'es', 'Su desistimiento del pedido {{order_number}} se ha rechazado',
     '<h2 style="margin-top:0;">Desistimiento rechazado</h2><p>Hola, {{customer_name}}: su desistimiento del pedido <strong>{{order_number}}</strong> se ha rechazado. {{admin_notes}}</p>'),
    ('rma_ticket_received', 'es', 'Hemos recibido su reclamación del pedido {{order_number}}',
     '<h2 style="margin-top:0;">Reclamación recibida</h2><p>Hola, {{customer_name}}: hemos recibido su reclamación sobre <strong>{{product_name}}</strong> del pedido {{order_number}}. La revisaremos y le responderemos.</p>'),
    ('rma_ticket_notify_shop', 'es', 'Reclamación del pedido {{order_number}}',
     '<h2 style="margin-top:0;">Nueva reclamación</h2><p>Pedido <strong>{{order_number}}</strong>, producto: {{product_name}}, tipo de garantía: {{warranty_claim_type}}</p><p>{{defect_description}}</p>'),
    ('rma_ticket_status_update', 'es', 'Novedades sobre su reclamación del pedido {{order_number}}',
     '<h2 style="margin-top:0;">Novedades sobre su reclamación</h2><p>Su reclamación del pedido <strong>{{order_number}}</strong> tiene ahora el estado:</p><p style="font-size:18px;font-weight:bold;text-transform:uppercase;">{{status}}</p>{{resolution_notes}}'),
    ('email_change_confirm', 'es', 'Confirme su nueva dirección de correo',
     '<h2 style="margin-top:0;">Confirme su nueva dirección de correo</h2><p>Hola, {{customer_name}}: confirme que esta es la nueva dirección de correo de su cuenta en {{shop_name}}. El enlace es válido durante 24 horas.</p><p style="text-align:center;margin:24px 0;"><a href="{{confirm_link}}" style="background:#2563eb;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;">Confirmar la dirección</a></p><p>Si no lo ha solicitado, ignore este correo. No cambiará nada.</p>'),
    ('email_changed', 'es', 'La dirección de correo de su cuenta ha cambiado',
     '<h2 style="margin-top:0;">La dirección de correo de su cuenta ha cambiado</h2><p>Hola, {{customer_name}}: su cuenta en {{shop_name}} usa ahora otra dirección de correo. Con esta dirección ya no se puede iniciar sesión.</p><p>Si no ha sido usted, póngase en contacto con nosotros de inmediato: {{shop_email}}</p>'),
    ('terms_changed', 'es', 'Nuevas condiciones generales en {{shop_name}}',
     '<h2 style="margin-top:0;">Nuestras condiciones generales han cambiado</h2><p>Hola, {{customer_name}}: hemos modificado nuestras condiciones generales. Puede leer la nueva versión aquí:</p><p><a href="{{terms_url}}">Leer las nuevas condiciones generales</a></p><p>{{what_to_do}}</p>'),
    ('company_request_notify_shop', 'es', 'Nueva cuenta de empresa: {{company}}',
     '<h2 style="margin-top:0;">Una empresa quiere registrarse</h2><p>{{customer_name}} se ha registrado para una empresa. Compruebe los datos y apruebe la cuenta.</p><p>Empresa: {{company}}<br>NIF-IVA: {{vat_id}}</p><p style="text-align:center;margin:24px 0;"><a href="{{admin_url}}" style="display:inline-block;background:#111827;color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none;">Comprobar la empresa</a></p>'),
    ('company_approved', 'es', 'Su cuenta de empresa en {{shop_name}} está aprobada',
     '<h2 style="margin-top:0;">Su cuenta de empresa está aprobada</h2><p>Hola, {{customer_name}}: hemos aprobado la cuenta de {{company}}. Sus precios se aplican desde ahora en cuanto inicie sesión.</p><p style="text-align:center;margin:24px 0;"><a href="{{login_url}}" style="display:inline-block;background:#111827;color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none;">Iniciar sesión</a></p>'),
    ('company_rejected', 'es', 'Su cuenta de empresa en {{shop_name}}',
     '<h2 style="margin-top:0;">No hemos podido aprobar su cuenta de empresa</h2><p>Hola, {{customer_name}}: lamentablemente no hemos podido aprobar la cuenta de {{company}}. Puede seguir comprando como cliente particular. Si tiene alguna pregunta, responda simplemente a este correo.</p>'),
    ('quote_request_notify_shop', 'es', 'Solicitud de presupuesto {{quote_number}}',
     '<h2 style="margin-top:0;">Un cliente pide un presupuesto</h2><p>{{customer_name}} pide un presupuesto ({{quote_number}}).</p><p>{{message}}</p><p style="text-align:center;margin:24px 0;"><a href="{{admin_url}}" style="display:inline-block;background:#111827;color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none;">Responder a la solicitud</a></p>'),
    ('quote_offered', 'es', 'Nuestro presupuesto {{quote_number}}',
     '<h2 style="margin-top:0;">Nuestro presupuesto para usted</h2><p>Hola, {{customer_name}}: aquí tiene nuestro presupuesto {{quote_number}}. {{valid_until}}</p><p>{{answer}}</p><p style="text-align:center;margin:24px 0;"><a href="{{quote_url}}" style="display:inline-block;background:#111827;color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none;">Ver y pedir</a></p>'),
    ('quote_rejected', 'es', 'Su solicitud de presupuesto {{quote_number}}',
     '<h2 style="margin-top:0;">No podemos hacerle una oferta</h2><p>Hola, {{customer_name}}: lamentablemente no podemos hacerle una oferta para su solicitud {{quote_number}}.</p><p>{{answer}}</p>'),
    ('license_keys', 'es', 'Su clave de licencia del pedido {{order_number}}',
     '<h2 style="margin-top:0;">Aquí tiene su clave de licencia</h2><p>Hola, {{customer_name}}: esta es la clave de licencia de su pedido {{order_number}}. Guárdela en un lugar seguro.</p>{{license_keys}}<p style="text-align:center;margin:24px 0;"><a href="{{download_url}}" style="background:#2563eb;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;">Ir a sus descargas</a></p>'),
    ('newsletter_confirm', 'es', 'Confirme, por favor: boletín de {{shop_name}}',
     '<h2 style="margin-top:0;">Solo un clic más</h2><p>Alguien ha introducido esta dirección para nuestro boletín. Si ha sido usted, confírmelo:</p><p style="text-align:center;margin:24px 0;"><a href="{{confirm_url}}" style="background:#2563eb;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;">Confirmar</a></p><p>Si no, ignore este correo. No volveremos a escribirle y la dirección se eliminará.</p>'),
    ('newsletter', 'es', '{{newsletter_subject}}',
     '{{newsletter_content}}<p style="color:#666;font-size:12px;border-top:1px solid #e5e7eb;margin-top:32px;padding-top:12px;">Recibe este correo porque se ha suscrito a nuestro boletín. <a href="{{unsubscribe_url}}">Darse de baja</a></p>'),
    ('_header', 'nl', NULL,
     '<div style="background:#1f2937;color:#fff;padding:20px 24px;"><h1 style="margin:0;font-size:20px;">{{shop_name}}</h1></div><div style="padding:24px;">'),
    ('_footer', 'nl', NULL,
     '<p style="margin-top:24px;color:#666;font-size:13px;">Hebt u vragen, beantwoord dan gewoon deze e-mail.</p><p style="margin-top:12px;color:#666;font-size:12px;">{{shop_details}}</p></div>'),
    ('order_confirmation', 'nl', 'Uw bestelling {{order_number}} bij {{shop_name}} is ontvangen',
     '<h2 style="margin-top:0;">Bedankt voor uw bestelling, {{customer_name}}!</h2><p>Wij hebben uw bestelling <strong>{{order_number}}</strong> ontvangen en verwerken ze binnenkort. Zodra er nieuws is, sturen wij u een e-mail.</p>{{order_items_table}}{{bank_transfer_details}}{{legal_info}}'),
    ('order_notify_shop', 'nl', 'Nieuwe bestelling {{order_number}} van {{customer_name}}',
     '<h2 style="margin-top:0;">Nieuwe bestelling</h2><p><a href="{{order_url}}">{{order_number}}</a></p><p>{{shipping_address}}<br>{{customer_email}}</p><p><strong>Betaling:</strong> {{payment_method}}</p>{{customer_notes}}{{order_items_table}}'),
    ('payment_problem_notify_shop', 'nl', 'Controleer de betaling van bestelling {{order_number}}',
     '<h2 style="margin-top:0;">Controleer deze betaling</h2><p>{{problem}}</p><p>Bestelling: <a href="{{order_url}}">{{order_number}}</a></p>'),
    ('download_ready', 'nl', 'Uw downloads van bestelling {{order_number}} bij {{shop_name}}',
     '<h2 style="margin-top:0;">Uw downloads staan klaar, {{customer_name}}</h2><p>Hier zijn de bestanden van uw bestelling <strong>{{order_number}}</strong>:</p>{{download_files}}<p><a href="{{download_url}}">Naar uw downloads</a></p><p style="color:#666;font-size:13px;">{{download_terms}}</p><p style="color:#666;font-size:13px;">Deze link is alleen voor u bestemd. Geef hem niet door aan anderen.</p>'),
    ('invoice_resend', 'nl', 'Uw factuur voor bestelling {{order_number}} bij {{shop_name}}',
     '<h2 style="margin-top:0;">Hier is uw factuur, {{customer_name}}</h2><p>Zoals gevraagd vindt u in de bijlage factuur <strong>{{invoice_number}}</strong> voor uw bestelling <strong>{{order_number}}</strong>.</p>'),
    ('payment_reminder', 'nl', 'Betalingsherinnering: uw bestelling {{order_number}} bij {{shop_name}}',
     '<h2 style="margin-top:0;">Betaling openstaand, {{customer_name}}</h2><p>Bestelling <strong>{{order_number}}</strong> van {{order_date}} (totaalbedrag <strong>{{order_total}}</strong>) staat nog niet als betaald geregistreerd. Dagen sinds de bestelling: {{days_since_order}}. Betaal zo snel mogelijk, of neem contact met ons op als u al hebt betaald.</p>'),
    ('order_status_update', 'nl', 'Nieuws over uw bestelling {{order_number}} bij {{shop_name}}',
     '<h2 style="margin-top:0;">De status van uw bestelling is gewijzigd</h2><p>Bestelling <strong>{{order_number}}</strong> heeft nu de status:</p><p style="font-size:18px;font-weight:bold;text-transform:uppercase;color:#1f2937;">{{status}}</p>{{tracking}}{{admin_notes}}'),
    ('registration_welcome', 'nl', 'Welkom bij {{shop_name}}, {{customer_name}}!',
     '<h2 style="margin-top:0;">Welkom, {{customer_name}}!</h2><p>Uw account bij {{shop_name}} is aangemaakt. U kunt op elk moment inloggen om uw bestellingen en accountgegevens te bekijken.</p><p><a href="{{account_url}}">Naar mijn account</a></p>'),
    ('password_reset', 'nl', 'Stel uw wachtwoord bij {{shop_name}} opnieuw in',
     '<h2 style="margin-top:0;">Wachtwoord opnieuw instellen</h2><p>Hallo {{customer_name}}, klik op de link hieronder om een nieuw wachtwoord te kiezen. De link is 1 uur geldig.</p><p><a href="{{reset_link}}">Mijn wachtwoord opnieuw instellen</a></p><p style="color:#666;font-size:13px;">Hebt u dit niet aangevraagd, dan kunt u deze e-mail negeren.</p>'),
    ('account_deletion_warning', 'nl', 'Uw account bij {{shop_name}} wordt binnenkort verwijderd',
     '<h2 style="margin-top:0;">Uw account wordt binnenkort verwijderd</h2><p>Hallo {{customer_name}}, uw account is al lange tijd niet gebruikt. Volgens ons bewaarbeleid wordt het op <strong>{{deletion_date}}</strong> automatisch verwijderd, tenzij u voor die tijd inlogt. Bestellingen worden zonder uw persoonsgegevens bewaard, zoals de wet vereist.</p><p><a href="{{login_url}}">Inloggen om mijn account te behouden</a></p>'),
    ('contact_form_notify_shop', 'nl', 'Nieuw bericht van {{name}}',
     '<h2 style="margin-top:0;">Nieuw bericht via het contactformulier</h2><p><strong>Van:</strong> {{name}} ({{email}})</p><p><strong>Onderwerp:</strong> {{subject}}</p><p>{{message}}</p>'),
    ('contact_form_confirmation', 'nl', 'Wij hebben uw bericht ontvangen - {{shop_name}}',
     '<h2 style="margin-top:0;">Bedankt voor uw bericht, {{name}}!</h2><p>Wij hebben uw bericht ontvangen en antwoorden u zo snel mogelijk.</p>'),
    ('withdrawal_request_received', 'nl', 'Wij hebben uw herroeping van bestelling {{order_number}} ontvangen',
     '<h2 style="margin-top:0;">Herroeping ontvangen</h2><p>Hallo {{customer_name}}, wij hebben uw herroeping van bestelling <strong>{{order_number}}</strong> ontvangen op {{submitted_at}}. Ze betreft:</p>{{withdrawal_items}}<p>Opgegeven reden: {{reason}}</p><p>Uw herroeping heeft nummer {{request_number}}. Wij nemen binnenkort contact met u op over de retourzending en de terugbetaling.</p>'),
    ('withdrawal_request_notify_shop', 'nl', 'Herroeping van bestelling {{order_number}}',
     '<h2 style="margin-top:0;">Nieuwe herroeping</h2><p>Bestelling <strong>{{order_number}}</strong>, herroeping {{request_number}} van {{customer_name}} ({{customer_email}}), ontvangen op {{submitted_at}}:</p>{{withdrawal_items}}<p>Opgegeven reden: {{reason}}</p>'),
    ('withdrawal_request_approved', 'nl', 'Uw herroeping van bestelling {{order_number}} is goedgekeurd',
     '<h2 style="margin-top:0;">Herroeping goedgekeurd</h2><p>Hallo {{customer_name}}, uw herroeping van bestelling <strong>{{order_number}}</strong> is goedgekeurd. {{admin_notes}}</p>'),
    ('withdrawal_request_rejected', 'nl', 'Uw herroeping van bestelling {{order_number}} is afgewezen',
     '<h2 style="margin-top:0;">Herroeping afgewezen</h2><p>Hallo {{customer_name}}, uw herroeping van bestelling <strong>{{order_number}}</strong> is afgewezen. {{admin_notes}}</p>'),
    ('rma_ticket_received', 'nl', 'Wij hebben uw garantiemelding voor bestelling {{order_number}} ontvangen',
     '<h2 style="margin-top:0;">Garantiemelding ontvangen</h2><p>Hallo {{customer_name}}, wij hebben uw melding over <strong>{{product_name}}</strong> uit bestelling {{order_number}} ontvangen. Wij bekijken ze en nemen contact met u op.</p>'),
    ('rma_ticket_notify_shop', 'nl', 'Garantiemelding voor bestelling {{order_number}}',
     '<h2 style="margin-top:0;">Nieuwe garantiemelding</h2><p>Bestelling <strong>{{order_number}}</strong>, product: {{product_name}}, soort aanspraak: {{warranty_claim_type}}</p><p>{{defect_description}}</p>'),
    ('rma_ticket_status_update', 'nl', 'Nieuws over uw garantiemelding voor bestelling {{order_number}}',
     '<h2 style="margin-top:0;">Nieuws over uw garantiemelding</h2><p>Uw melding voor bestelling <strong>{{order_number}}</strong> heeft nu de status:</p><p style="font-size:18px;font-weight:bold;text-transform:uppercase;">{{status}}</p>{{resolution_notes}}'),
    ('email_change_confirm', 'nl', 'Bevestig uw nieuwe e-mailadres',
     '<h2 style="margin-top:0;">Bevestig uw nieuwe e-mailadres</h2><p>Hallo {{customer_name}}, bevestig dat dit het nieuwe e-mailadres van uw account bij {{shop_name}} is. De link is 24 uur geldig.</p><p style="text-align:center;margin:24px 0;"><a href="{{confirm_link}}" style="background:#2563eb;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;">Adres bevestigen</a></p><p>Hebt u dit niet aangevraagd, negeer deze e-mail dan. Er verandert niets.</p>'),
    ('email_changed', 'nl', 'Het e-mailadres van uw account is gewijzigd',
     '<h2 style="margin-top:0;">Het e-mailadres van uw account is gewijzigd</h2><p>Hallo {{customer_name}}, uw account bij {{shop_name}} gebruikt nu een ander e-mailadres. Met dit adres kunt u niet meer inloggen.</p><p>Was u dit niet, neem dan direct contact met ons op: {{shop_email}}</p>'),
    ('terms_changed', 'nl', 'Nieuwe algemene voorwaarden bij {{shop_name}}',
     '<h2 style="margin-top:0;">Onze algemene voorwaarden zijn gewijzigd</h2><p>Hallo {{customer_name}}, wij hebben onze algemene voorwaarden gewijzigd. U kunt de nieuwe versie hier lezen:</p><p><a href="{{terms_url}}">Nieuwe algemene voorwaarden lezen</a></p><p>{{what_to_do}}</p>'),
    ('company_request_notify_shop', 'nl', 'Nieuw bedrijfsaccount: {{company}}',
     '<h2 style="margin-top:0;">Een bedrijf wil zich registreren</h2><p>{{customer_name}} heeft zich voor een bedrijf geregistreerd. Controleer de gegevens en keur het account goed.</p><p>Bedrijf: {{company}}<br>Btw-nummer: {{vat_id}}</p><p style="text-align:center;margin:24px 0;"><a href="{{admin_url}}" style="display:inline-block;background:#111827;color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none;">Bedrijf controleren</a></p>'),
    ('company_approved', 'nl', 'Uw bedrijfsaccount bij {{shop_name}} is goedgekeurd',
     '<h2 style="margin-top:0;">Uw bedrijfsaccount is goedgekeurd</h2><p>Hallo {{customer_name}}, wij hebben het account voor {{company}} goedgekeurd. Uw prijzen gelden vanaf nu zodra u bent ingelogd.</p><p style="text-align:center;margin:24px 0;"><a href="{{login_url}}" style="display:inline-block;background:#111827;color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none;">Inloggen</a></p>'),
    ('company_rejected', 'nl', 'Uw bedrijfsaccount bij {{shop_name}}',
     '<h2 style="margin-top:0;">Wij konden uw bedrijfsaccount niet goedkeuren</h2><p>Hallo {{customer_name}}, helaas konden wij het account voor {{company}} niet goedkeuren. U kunt nog steeds als particuliere klant bestellen. Hebt u vragen, beantwoord dan gewoon deze e-mail.</p>'),
    ('quote_request_notify_shop', 'nl', 'Offerteaanvraag {{quote_number}}',
     '<h2 style="margin-top:0;">Een klant vraagt een offerte aan</h2><p>{{customer_name}} vraagt een offerte aan ({{quote_number}}).</p><p>{{message}}</p><p style="text-align:center;margin:24px 0;"><a href="{{admin_url}}" style="display:inline-block;background:#111827;color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none;">Aanvraag beantwoorden</a></p>'),
    ('quote_offered', 'nl', 'Onze offerte {{quote_number}}',
     '<h2 style="margin-top:0;">Onze offerte voor u</h2><p>Hallo {{customer_name}}, hier is onze offerte {{quote_number}}. {{valid_until}}</p><p>{{answer}}</p><p style="text-align:center;margin:24px 0;"><a href="{{quote_url}}" style="display:inline-block;background:#111827;color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none;">Bekijken en bestellen</a></p>'),
    ('quote_rejected', 'nl', 'Uw offerteaanvraag {{quote_number}}',
     '<h2 style="margin-top:0;">Wij kunnen u geen offerte doen</h2><p>Hallo {{customer_name}}, helaas kunnen wij u voor uw aanvraag {{quote_number}} geen offerte doen.</p><p>{{answer}}</p>'),
    ('license_keys', 'nl', 'Uw licentiesleutel voor bestelling {{order_number}}',
     '<h2 style="margin-top:0;">Hier is uw licentiesleutel</h2><p>Hallo {{customer_name}}, dit is de licentiesleutel voor uw bestelling {{order_number}}. Bewaar hem goed.</p>{{license_keys}}<p style="text-align:center;margin:24px 0;"><a href="{{download_url}}" style="background:#2563eb;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;">Naar uw downloads</a></p>'),
    ('newsletter_confirm', 'nl', 'Graag bevestigen: nieuwsbrief van {{shop_name}}',
     '<h2 style="margin-top:0;">Nog één klik</h2><p>Iemand heeft dit adres voor onze nieuwsbrief opgegeven. Was u dat, bevestig het dan:</p><p style="text-align:center;margin:24px 0;"><a href="{{confirm_url}}" style="background:#2563eb;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;">Bevestigen</a></p><p>Zo niet, negeer deze e-mail dan gewoon. U hoort dan niets meer van ons en het adres wordt verwijderd.</p>'),
    ('newsletter', 'nl', '{{newsletter_subject}}',
     '{{newsletter_content}}<p style="color:#666;font-size:12px;border-top:1px solid #e5e7eb;margin-top:32px;padding-top:12px;">U ontvangt deze e-mail omdat u zich voor onze nieuwsbrief hebt aangemeld. <a href="{{unsubscribe_url}}">Afmelden</a></p>'),
    ('_header', 'pl', NULL,
     '<div style="background:#1f2937;color:#fff;padding:20px 24px;"><h1 style="margin:0;font-size:20px;">{{shop_name}}</h1></div><div style="padding:24px;">'),
    ('_footer', 'pl', NULL,
     '<p style="margin-top:24px;color:#666;font-size:13px;">W razie pytań po prostu odpowiedz na tego e-maila.</p><p style="margin-top:12px;color:#666;font-size:12px;">{{shop_details}}</p></div>'),
    ('order_confirmation', 'pl', 'Otrzymaliśmy Twoje zamówienie {{order_number}} w {{shop_name}}',
     '<h2 style="margin-top:0;">Dziękujemy za zamówienie, {{customer_name}}!</h2><p>Otrzymaliśmy zamówienie <strong>{{order_number}}</strong> i wkrótce je zrealizujemy. Napiszemy, gdy tylko będzie coś nowego.</p>{{order_items_table}}{{bank_transfer_details}}{{legal_info}}'),
    ('order_notify_shop', 'pl', 'Nowe zamówienie {{order_number}} – {{customer_name}}',
     '<h2 style="margin-top:0;">Nowe zamówienie</h2><p><a href="{{order_url}}">{{order_number}}</a></p><p>{{shipping_address}}<br>{{customer_email}}</p><p><strong>Płatność:</strong> {{payment_method}}</p>{{customer_notes}}{{order_items_table}}'),
    ('payment_problem_notify_shop', 'pl', 'Sprawdź płatność za zamówienie {{order_number}}',
     '<h2 style="margin-top:0;">Sprawdź tę płatność</h2><p>{{problem}}</p><p>Zamówienie: <a href="{{order_url}}">{{order_number}}</a></p>'),
    ('download_ready', 'pl', 'Twoje pliki z zamówienia {{order_number}} w {{shop_name}}',
     '<h2 style="margin-top:0;">Twoje pliki są gotowe, {{customer_name}}</h2><p>Oto pliki z zamówienia <strong>{{order_number}}</strong>:</p>{{download_files}}<p><a href="{{download_url}}">Przejdź do plików</a></p><p style="color:#666;font-size:13px;">{{download_terms}}</p><p style="color:#666;font-size:13px;">Ten link jest przeznaczony tylko dla Ciebie. Nie przekazuj go nikomu.</p>'),
    ('invoice_resend', 'pl', 'Faktura do zamówienia {{order_number}} w {{shop_name}}',
     '<h2 style="margin-top:0;">Oto Twoja faktura, {{customer_name}}</h2><p>Zgodnie z prośbą w załączniku przesyłamy fakturę <strong>{{invoice_number}}</strong> do zamówienia <strong>{{order_number}}</strong>.</p>'),
    ('payment_reminder', 'pl', 'Przypomnienie o płatności: zamówienie {{order_number}} w {{shop_name}}',
     '<h2 style="margin-top:0;">Oczekujemy na płatność, {{customer_name}}</h2><p>Zamówienie <strong>{{order_number}}</strong> z dnia {{order_date}} (łączna kwota <strong>{{order_total}}</strong>) nie jest jeszcze oznaczone jako opłacone. Liczba dni od złożenia zamówienia: {{days_since_order}}. Prosimy o jak najszybszą płatność lub o kontakt, jeśli została już wykonana.</p>'),
    ('order_status_update', 'pl', 'Aktualizacja zamówienia {{order_number}} w {{shop_name}}',
     '<h2 style="margin-top:0;">Status Twojego zamówienia się zmienił</h2><p>Zamówienie <strong>{{order_number}}</strong> ma teraz status:</p><p style="font-size:18px;font-weight:bold;text-transform:uppercase;color:#1f2937;">{{status}}</p>{{tracking}}{{admin_notes}}'),
    ('registration_welcome', 'pl', 'Witamy w {{shop_name}}, {{customer_name}}!',
     '<h2 style="margin-top:0;">Witamy, {{customer_name}}!</h2><p>Twoje konto w {{shop_name}} zostało utworzone. W każdej chwili możesz się zalogować, aby zobaczyć swoje zamówienia i dane konta.</p><p><a href="{{account_url}}">Przejdź do konta</a></p>'),
    ('password_reset', 'pl', 'Zresetuj hasło w {{shop_name}}',
     '<h2 style="margin-top:0;">Resetowanie hasła</h2><p>Cześć {{customer_name}}, kliknij poniższy link, aby wybrać nowe hasło. Link jest ważny 1 godzinę.</p><p><a href="{{reset_link}}">Zresetuj hasło</a></p><p style="color:#666;font-size:13px;">Jeśli to nie Twoja prośba, zignoruj tego e-maila.</p>'),
    ('account_deletion_warning', 'pl', 'Twoje konto w {{shop_name}} zostanie wkrótce usunięte',
     '<h2 style="margin-top:0;">Planujemy usunięcie Twojego konta</h2><p>Cześć {{customer_name}}, Twoje konto jest od dawna nieaktywne. Zgodnie z naszymi zasadami przechowywania danych zostanie automatycznie usunięte <strong>{{deletion_date}}</strong>, chyba że wcześniej się zalogujesz. Zamówienia przechowujemy bez Twoich danych osobowych, zgodnie z wymogami prawa.</p><p><a href="{{login_url}}">Zaloguj się, aby zachować konto</a></p>'),
    ('contact_form_notify_shop', 'pl', 'Nowa wiadomość: {{name}}',
     '<h2 style="margin-top:0;">Nowa wiadomość z formularza kontaktowego</h2><p><strong>Od:</strong> {{name}} ({{email}})</p><p><strong>Temat:</strong> {{subject}}</p><p>{{message}}</p>'),
    ('contact_form_confirmation', 'pl', 'Otrzymaliśmy Twoją wiadomość - {{shop_name}}',
     '<h2 style="margin-top:0;">Dziękujemy za wiadomość, {{name}}!</h2><p>Otrzymaliśmy Twoją wiadomość i odpowiemy najszybciej, jak to możliwe.</p>'),
    ('withdrawal_request_received', 'pl', 'Otrzymaliśmy odstąpienie od umowy dotyczące zamówienia {{order_number}}',
     '<h2 style="margin-top:0;">Otrzymaliśmy odstąpienie od umowy</h2><p>Cześć {{customer_name}}, otrzymaliśmy Twoje odstąpienie od umowy dotyczące zamówienia <strong>{{order_number}}</strong> dnia {{submitted_at}}. Obejmuje ono:</p>{{withdrawal_items}}<p>Podany powód: {{reason}}</p><p>Twoje odstąpienie ma numer {{request_number}}. Wkrótce napiszemy w sprawie zwrotu towaru i pieniędzy.</p>'),
    ('withdrawal_request_notify_shop', 'pl', 'Odstąpienie od umowy dotyczące zamówienia {{order_number}}',
     '<h2 style="margin-top:0;">Nowe odstąpienie od umowy</h2><p>Zamówienie <strong>{{order_number}}</strong>, odstąpienie {{request_number}}, {{customer_name}} ({{customer_email}}), otrzymano {{submitted_at}}:</p>{{withdrawal_items}}<p>Podany powód: {{reason}}</p>'),
    ('withdrawal_request_approved', 'pl', 'Odstąpienie od umowy dotyczące zamówienia {{order_number}} zostało uznane',
     '<h2 style="margin-top:0;">Odstąpienie uznane</h2><p>Cześć {{customer_name}}, Twoje odstąpienie od umowy dotyczące zamówienia <strong>{{order_number}}</strong> zostało uznane. {{admin_notes}}</p>'),
    ('withdrawal_request_rejected', 'pl', 'Odstąpienie od umowy dotyczące zamówienia {{order_number}} zostało odrzucone',
     '<h2 style="margin-top:0;">Odstąpienie odrzucone</h2><p>Cześć {{customer_name}}, Twoje odstąpienie od umowy dotyczące zamówienia <strong>{{order_number}}</strong> zostało odrzucone. {{admin_notes}}</p>'),
    ('rma_ticket_received', 'pl', 'Otrzymaliśmy reklamację dotyczącą zamówienia {{order_number}}',
     '<h2 style="margin-top:0;">Otrzymaliśmy reklamację</h2><p>Cześć {{customer_name}}, otrzymaliśmy Twoje zgłoszenie dotyczące <strong>{{product_name}}</strong> z zamówienia {{order_number}}. Sprawdzimy je i odpowiemy.</p>'),
    ('rma_ticket_notify_shop', 'pl', 'Reklamacja dotycząca zamówienia {{order_number}}',
     '<h2 style="margin-top:0;">Nowa reklamacja</h2><p>Zamówienie <strong>{{order_number}}</strong>, produkt: {{product_name}}, rodzaj roszczenia: {{warranty_claim_type}}</p><p>{{defect_description}}</p>'),
    ('rma_ticket_status_update', 'pl', 'Aktualizacja reklamacji dotyczącej zamówienia {{order_number}}',
     '<h2 style="margin-top:0;">Aktualizacja Twojej reklamacji</h2><p>Twoja reklamacja dotycząca zamówienia <strong>{{order_number}}</strong> ma teraz status:</p><p style="font-size:18px;font-weight:bold;text-transform:uppercase;">{{status}}</p>{{resolution_notes}}'),
    ('email_change_confirm', 'pl', 'Potwierdź nowy adres e-mail',
     '<h2 style="margin-top:0;">Potwierdź nowy adres e-mail</h2><p>Cześć {{customer_name}}, potwierdź, że to nowy adres e-mail Twojego konta w {{shop_name}}. Link jest ważny 24 godziny.</p><p style="text-align:center;margin:24px 0;"><a href="{{confirm_link}}" style="background:#2563eb;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;">Potwierdź adres</a></p><p>Jeśli to nie Twoja prośba, zignoruj tego e-maila. Nic się nie zmieni.</p>'),
    ('email_changed', 'pl', 'Adres e-mail Twojego konta został zmieniony',
     '<h2 style="margin-top:0;">Adres e-mail Twojego konta został zmieniony</h2><p>Cześć {{customer_name}}, Twoje konto w {{shop_name}} używa teraz innego adresu e-mail. Tym adresem nie można się już zalogować.</p><p>Jeśli to nie Twoja zmiana, natychmiast się z nami skontaktuj: {{shop_email}}</p>'),
    ('terms_changed', 'pl', 'Nowy regulamin w {{shop_name}}',
     '<h2 style="margin-top:0;">Zmieniliśmy regulamin</h2><p>Cześć {{customer_name}}, zmieniliśmy nasz regulamin. Nową wersję znajdziesz tutaj:</p><p><a href="{{terms_url}}">Przeczytaj nowy regulamin</a></p><p>{{what_to_do}}</p>'),
    ('company_request_notify_shop', 'pl', 'Nowe konto firmowe: {{company}}',
     '<h2 style="margin-top:0;">Firma chce się zarejestrować</h2><p>{{customer_name}} – nowa rejestracja w imieniu firmy. Sprawdź dane i zatwierdź konto.</p><p>Firma: {{company}}<br>Numer VAT UE: {{vat_id}}</p><p style="text-align:center;margin:24px 0;"><a href="{{admin_url}}" style="display:inline-block;background:#111827;color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none;">Sprawdź firmę</a></p>'),
    ('company_approved', 'pl', 'Twoje konto firmowe w {{shop_name}} zostało zatwierdzone',
     '<h2 style="margin-top:0;">Twoje konto firmowe zostało zatwierdzone</h2><p>Cześć {{customer_name}}, zatwierdziliśmy konto firmy {{company}}. Twoje ceny obowiązują od teraz, gdy tylko się zalogujesz.</p><p style="text-align:center;margin:24px 0;"><a href="{{login_url}}" style="display:inline-block;background:#111827;color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none;">Zaloguj się</a></p>'),
    ('company_rejected', 'pl', 'Twoje konto firmowe w {{shop_name}}',
     '<h2 style="margin-top:0;">Nie mogliśmy zatwierdzić Twojego konta firmowego</h2><p>Cześć {{customer_name}}, niestety nie mogliśmy zatwierdzić konta firmy {{company}}. Nadal możesz zamawiać jako klient prywatny. W razie pytań po prostu odpowiedz na tego e-maila.</p>'),
    ('quote_request_notify_shop', 'pl', 'Zapytanie o ofertę {{quote_number}}',
     '<h2 style="margin-top:0;">Klient prosi o ofertę</h2><p>{{customer_name}} prosi o ofertę ({{quote_number}}).</p><p>{{message}}</p><p style="text-align:center;margin:24px 0;"><a href="{{admin_url}}" style="display:inline-block;background:#111827;color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none;">Odpowiedz na zapytanie</a></p>'),
    ('quote_offered', 'pl', 'Nasza oferta {{quote_number}}',
     '<h2 style="margin-top:0;">Nasza oferta dla Ciebie</h2><p>Cześć {{customer_name}}, oto nasza oferta {{quote_number}}. {{valid_until}}</p><p>{{answer}}</p><p style="text-align:center;margin:24px 0;"><a href="{{quote_url}}" style="display:inline-block;background:#111827;color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none;">Zobacz i zamów</a></p>'),
    ('quote_rejected', 'pl', 'Twoje zapytanie o ofertę {{quote_number}}',
     '<h2 style="margin-top:0;">Nie możemy przedstawić oferty</h2><p>Cześć {{customer_name}}, niestety nie możemy przedstawić oferty na Twoje zapytanie {{quote_number}}.</p><p>{{answer}}</p>'),
    ('license_keys', 'pl', 'Klucz licencyjny do zamówienia {{order_number}}',
     '<h2 style="margin-top:0;">Oto Twój klucz licencyjny</h2><p>Cześć {{customer_name}}, oto klucz licencyjny do zamówienia {{order_number}}. Przechowuj go w bezpiecznym miejscu.</p>{{license_keys}}<p style="text-align:center;margin:24px 0;"><a href="{{download_url}}" style="background:#2563eb;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;">Przejdź do plików</a></p>'),
    ('newsletter_confirm', 'pl', 'Potwierdź: newsletter {{shop_name}}',
     '<h2 style="margin-top:0;">Jeszcze jedno kliknięcie</h2><p>Ktoś podał ten adres do naszego newslettera. Jeśli to Ty, potwierdź:</p><p style="text-align:center;margin:24px 0;"><a href="{{confirm_url}}" style="background:#2563eb;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;">Potwierdź</a></p><p>W przeciwnym razie zignoruj tego e-maila. Nie napiszemy więcej, a adres zostanie usunięty.</p>'),
    ('newsletter', 'pl', '{{newsletter_subject}}',
     '{{newsletter_content}}<p style="color:#666;font-size:12px;border-top:1px solid #e5e7eb;margin-top:32px;padding-top:12px;">Otrzymujesz tego e-maila, ponieważ subskrybujesz nasz newsletter. <a href="{{unsubscribe_url}}">Wypisz się</a></p>');

INSERT INTO pages (slug, language, title, content, is_system) VALUES
    ('legal-notice', 'es', 'Aviso legal',
     '<p><strong>Contenido provisional: sustitúyalo por su aviso legal real antes de abrir la tienda.</strong></p>
      <p>Nombre de la empresa<br>Calle y número<br>Código postal, localidad<br>País</p>
      <p>Representada por: ...<br>Contacto: shop@example.com</p>
      <p>Registro mercantil: ...<br>NIF-IVA: ...</p>', 1),
    ('privacy-policy', 'es', 'Política de privacidad',
     '<p><strong>Contenido provisional: sustitúyalo por su política de privacidad real antes de abrir la tienda.</strong></p>
      <p>Describa qué datos personales recoge (p. ej. nombre, dirección, correo, historial de pedidos, datos de
      pago), por qué los recoge, cuánto tiempo los conserva, qué terceros (proveedores de pago, transportistas,
      servicio de correo) los reciben y cómo pueden los clientes ejercer sus derechos (acceso, rectificación,
      supresión).</p>', 1),
    ('about-us', 'es', 'Sobre nosotros',
     '<p>Cuente a sus clientes quién es, qué vende y por qué deberían confiar en usted.
      Sustituya este texto provisional por su propia historia.</p>', 1),
    ('copyright', 'es', 'Derechos de autor',
     '<p>Todo el contenido de este sitio web, incluidos textos, imágenes, logotipos y fotografías de productos,
      es propiedad de esta tienda o de sus licenciantes y no se puede reproducir, distribuir ni utilizar sin
      autorización previa por escrito. Sustituya este texto provisional por su propia declaración de derechos de
      autor.</p>', 1),
    ('accessibility', 'es', 'Accesibilidad',
     '<p><strong>Plantilla: compruébela con su tienda y complétela antes de abrirla. En la UE, la ley puede obligar a
      quienes venden a consumidores a publicar esta información.</strong></p>
      <p>Queremos que todo el mundo pueda usar esta tienda, también con un lector de pantalla, solo con el teclado o
      con el texto ampliado. Seguimos las Pautas de Accesibilidad para el Contenido Web (WCAG) 2.2, nivel AA.</p>
      <h2>Con qué puede contar</h2>
      <ul><li>Todas las funciones se pueden usar con el teclado y siempre se ve dónde está.</li>
      <li>Los títulos, campos, tablas y botones tienen nombres que anuncian los lectores de pantalla.</li>
      <li>Los errores de los formularios se describen con palabras y llevan al campo.</li>
      <li>El texto se puede ampliar al 400 por ciento y tiene suficiente contraste.</li></ul>
      <h2>Qué no funciona todavía</h2>
      <p>Los archivos PDF, como las facturas, no están etiquetados para lectores de pantalla. La página del pedido
      contiene la misma información. Indique aquí otras barreras, por ejemplo en sus imágenes, textos o vídeos.</p>
      <h2>Infórmenos de las barreras</h2>
      <p>¿Algo no ha funcionado? Escríbanos desde la página de contacto: le ayudaremos y lo mejoraremos.</p>
      <p>Autoridad de vigilancia del mercado competente: ...<br>Última comprobación: ...</p>', 1),
    ('terms-conditions', 'es', 'Condiciones generales',
     '<p><strong>Contenido provisional: sustitúyalo por sus condiciones generales reales antes de abrir la tienda.</strong></p>
      <p>Las condiciones de una tienda suelen tratar: la celebración del contrato (cuándo un pedido es vinculante),
      los precios y formas de pago, las condiciones y plazos de entrega, la reserva de dominio hasta el pago, la
      garantía y la responsabilidad, y la resolución de conflictos. Haga que las revise un profesional cualificado
      en su país.</p>', 1),
    ('right-of-withdrawal', 'es', 'Derecho de desistimiento',
     '<p><strong>Plantilla basada en el modelo de instrucciones de la UE: sustituya los datos entre corchetes por los
      suyos y haga revisar el texto antes de abrir la tienda.</strong></p>
      <h2>Derecho de desistimiento</h2>
      <p>Tiene derecho a desistir del presente contrato en un plazo de 14 días sin necesidad de justificación. El
      plazo de desistimiento expirará a los 14 días del día en que usted (o un tercero por usted indicado) adquiera
      la posesión material de los bienes. Para ejercer el derecho de desistimiento, deberá notificarnos ([Nombre de
      la empresa], [Dirección], [Correo]) su decisión a través de una declaración inequívoca (por ejemplo, una carta
      enviada por correo postal o un correo electrónico), o utilizar el formulario de desistimiento disponible en el
      historial de pedidos de su cuenta. Para cumplir el plazo de desistimiento, basta con que envíe la comunicación
      antes de que venza el plazo correspondiente.</p>
      <h2>Consecuencias del desistimiento</h2>
      <p>En caso de desistimiento, le devolveremos todos los pagos recibidos de usted, incluidos los gastos de
      entrega (con la excepción de los gastos adicionales resultantes de la elección de una modalidad de entrega
      diferente a la modalidad menos costosa de entrega ordinaria que ofrezcamos), sin ninguna demora indebida y, en
      todo caso, a más tardar 14 días a partir de la fecha en la que se nos informe de su decisión de desistir.
      Deberá usted asumir el coste directo de devolución de los bienes.</p>
      <h2>Excepciones</h2>
      <p>El derecho de desistimiento no se aplica a los bienes que no sean aptos para ser devueltos por razones de
      protección de la salud o de higiene y que se hayan desprecintado tras la entrega (estos productos están
      señalados en la caja y en su historial de pedidos).</p>
      <p>En el caso de contenidos digitales que no se suministren en un soporte material (descargas), el derecho de
      desistimiento se extingue cuando hayamos comenzado la ejecución del contrato, si usted ha aceptado
      expresamente que comience antes de que termine el plazo de desistimiento y ha reconocido que con ello pierde
      ese derecho.</p>
      <h2>Modelo de formulario de desistimiento</h2>
      <p>(solo debe cumplimentar y enviar el presente formulario si desea desistir del contrato) - o use el
      formulario de desistimiento enlazado desde el pedido en su cuenta.<br>
      A la atención de [Nombre de la empresa, Dirección, Correo]:<br>
      Por la presente le comunico/comunicamos que desisto de mi/desistimos de nuestro contrato de venta del
      siguiente bien: [descripción], pedido el [fecha], recibido el [fecha].<br>
      Nombre del consumidor o de los consumidores, domicilio, fecha.</p>', 1),
    ('battery-return', 'es', 'Devolución de pilas y baterías',
     '<p><strong>Contenido provisional: sustitúyalo por su sistema real de recogida de pilas antes de abrir la tienda.</strong></p>
      <p>Los productos señalados como portadores de una pila o batería se pueden devolver gratuitamente, separados de
      los demás residuos, en [dirección de nuestra tienda/punto de recogida] o en cualquier punto público de recogida
      de pilas cercano. Las pilas y baterías no se deben tirar a la basura doméstica: así lo indica el símbolo del
      contenedor tachado en la pila o en su embalaje. Devolver las pilas usadas ayuda a evitar los daños que sus
      sustancias pueden causar al medio ambiente.</p>', 1),
    ('legal-notice', 'nl', 'Juridische informatie',
     '<p><strong>Voorlopige inhoud - vervang deze door uw eigen juridische informatie voordat u live gaat.</strong></p>
      <p>Bedrijfsnaam<br>Straat en huisnummer<br>Postcode, plaats<br>Land</p>
      <p>Vertegenwoordigd door: ...<br>Contact: shop@example.com</p>
      <p>Handelsregister: ...<br>Btw-nummer: ...</p>', 1),
    ('privacy-policy', 'nl', 'Privacyverklaring',
     '<p><strong>Voorlopige inhoud - vervang deze door uw eigen privacyverklaring voordat u live gaat.</strong></p>
      <p>Beschrijf welke persoonsgegevens u verzamelt (bijv. naam, adres, e-mail, bestelgeschiedenis,
      betaalgegevens), waarom u ze verzamelt, hoe lang u ze bewaart, welke derden (betaalproviders, vervoerders,
      e-maildienst) ze ontvangen en hoe klanten hun rechten (inzage, correctie, verwijdering) kunnen
      uitoefenen.</p>', 1),
    ('about-us', 'nl', 'Over ons',
     '<p>Vertel uw klanten wie u bent, wat u verkoopt en waarom ze u kunnen vertrouwen.
      Vervang deze voorlopige tekst door uw eigen verhaal.</p>', 1),
    ('copyright', 'nl', 'Auteursrecht',
     '<p>Alle inhoud van deze website - waaronder teksten, afbeeldingen, logo''s en productfoto''s - is eigendom
      van deze winkel of haar licentiegevers en mag niet zonder voorafgaande schriftelijke toestemming worden
      gereproduceerd, verspreid of gebruikt. Vervang deze voorlopige tekst door uw eigen
      auteursrechtverklaring.</p>', 1),
    ('accessibility', 'nl', 'Toegankelijkheid',
     '<p><strong>Sjabloon - controleer deze tekst voor uw winkel en vul hem aan voordat u live gaat. In de EU kunnen
      verkopers aan consumenten wettelijk verplicht zijn deze informatie te publiceren.</strong></p>
      <p>Iedereen moet deze winkel kunnen gebruiken, ook met een schermlezer, alleen met het toetsenbord of met
      vergrote tekst. Wij volgen de Web Content Accessibility Guidelines (WCAG) 2.2, niveau AA.</p>
      <h2>Waarop u kunt rekenen</h2>
      <ul><li>Elke functie is met het toetsenbord bereikbaar en u ziet waar u bent.</li>
      <li>Koppen, formuliervelden, tabellen en knoppen hebben namen die schermlezers voorlezen.</li>
      <li>Fouten in formulieren worden in woorden beschreven en leiden naar het veld.</li>
      <li>Tekst kan tot 400 procent worden vergroot en heeft voldoende contrast.</li></ul>
      <h2>Wat nog niet werkt</h2>
      <p>Pdf-bestanden zoals facturen zijn niet gelabeld voor schermlezers. Op de pagina van de bestelling staat
      dezelfde informatie. Noem hier andere drempels, bijvoorbeeld in uw afbeeldingen, teksten of video''s.</p>
      <h2>Meld drempels aan ons</h2>
      <p>Werkte er iets niet? Schrijf ons via de contactpagina, dan helpen wij u en verbeteren wij het.</p>
      <p>Verantwoordelijke markttoezichthouder: ...<br>Laatst gecontroleerd op: ...</p>', 1),
    ('terms-conditions', 'nl', 'Algemene voorwaarden',
     '<p><strong>Voorlopige inhoud - vervang deze door uw eigen algemene voorwaarden voordat u live gaat.</strong></p>
      <p>De voorwaarden van een winkel behandelen meestal: het tot stand komen van de overeenkomst (wanneer een
      bestelling bindend wordt), prijzen en betaalmethoden, leveringsvoorwaarden en levertijden,
      eigendomsvoorbehoud tot de betaling is ontvangen, garantie en aansprakelijkheid, en het oplossen van
      geschillen. Laat ze controleren door een deskundige in uw rechtsgebied.</p>', 1),
    ('right-of-withdrawal', 'nl', 'Herroepingsrecht',
     '<p><strong>Sjabloon op basis van de modelinstructies van de EU - vervang de gegevens tussen haakjes door uw eigen
      gegevens en laat de tekst controleren voordat u live gaat.</strong></p>
      <h2>Herroepingsrecht</h2>
      <p>U hebt het recht om binnen een termijn van 14 dagen zonder opgave van redenen de overeenkomst te herroepen.
      De herroepingstermijn verstrijkt 14 dagen na de dag waarop u (of een door u aangewezen derde) de goederen
      fysiek in bezit krijgt. Om het herroepingsrecht uit te oefenen, moet u ons ([Bedrijfsnaam], [Adres], [E-mail])
      via een ondubbelzinnige verklaring (bijv. schriftelijk per post of e-mail) op de hoogte stellen van uw
      beslissing, of het herroepingsformulier gebruiken bij de bestellingen in uw account. Om de herroepingstermijn
      na te leven volstaat het om uw mededeling te verzenden voordat de herroepingstermijn is verstreken.</p>
      <h2>Gevolgen van de herroeping</h2>
      <p>Als u de overeenkomst herroept, ontvangt u alle betalingen die u tot op dat moment hebt gedaan, inclusief
      leveringskosten (met uitzondering van eventuele extra kosten ten gevolge van uw keuze voor een andere wijze
      van levering dan de door ons geboden goedkoopste standaardlevering) onverwijld en in ieder geval niet later
      dan 14 dagen nadat wij op de hoogte zijn gesteld van uw beslissing van ons terug. De directe kosten van het
      terugzenden van de goederen komen voor uw rekening.</p>
      <h2>Uitzonderingen</h2>
      <p>Het herroepingsrecht geldt niet voor goederen die om redenen van gezondheidsbescherming of hygiëne niet
      geschikt zijn om te worden teruggezonden en waarvan de verzegeling na de levering is verbroken (zulke
      producten zijn bij het afrekenen en in uw bestelgeschiedenis gemarkeerd).</p>
      <p>Voor digitale inhoud die niet op een materiële drager wordt geleverd (downloads), vervalt het
      herroepingsrecht zodra wij met de uitvoering van de overeenkomst zijn begonnen, als u er uitdrukkelijk mee
      hebt ingestemd dat dit voor het einde van de herroepingstermijn gebeurt en hebt erkend dat u daarmee uw
      herroepingsrecht verliest.</p>
      <h2>Modelformulier voor herroeping</h2>
      <p>(dit formulier alleen invullen en terugzenden als u de overeenkomst wilt herroepen) - of gebruik het
      herroepingsformulier bij de bestelling in uw account.<br>
      Aan [Bedrijfsnaam, Adres, E-mail]:<br>
      Ik/Wij deel/delen u hierbij mede dat ik/wij onze overeenkomst betreffende de verkoop van de volgende goederen
      herroep/herroepen: [omschrijving van de goederen], besteld op [datum], ontvangen op [datum].<br>
      Naam/namen consument(en), adres, datum.</p>', 1),
    ('battery-return', 'nl', 'Terugname van batterijen',
     '<p><strong>Voorlopige inhoud - vervang deze door uw eigen regeling voor batterijen voordat u live gaat.</strong></p>
      <p>Producten die zijn gemarkeerd met een batterij of accu kunnen gratis worden ingeleverd, gescheiden van ander
      afval, bij [adres van onze winkel/ons inzamelpunt] of bij elk openbaar inzamelpunt voor batterijen in uw buurt.
      Batterijen horen niet bij het huisvuil - dat geeft het symbool van de doorgestreepte afvalbak op de batterij
      of de verpakking aan. Door gebruikte batterijen in te leveren helpt u milieuschade door de stoffen erin te
      voorkomen.</p>', 1),
    ('legal-notice', 'pl', 'Informacje prawne',
     '<p><strong>Treść tymczasowa - przed uruchomieniem sklepu zastąp ją prawdziwymi danymi sprzedawcy.</strong></p>
      <p>Nazwa firmy<br>Ulica i numer<br>Kod pocztowy, miejscowość<br>Kraj</p>
      <p>Reprezentowana przez: ...<br>Kontakt: shop@example.com</p>
      <p>Rejestr handlowy: ...<br>Numer VAT UE: ...</p>', 1),
    ('privacy-policy', 'pl', 'Polityka prywatności',
     '<p><strong>Treść tymczasowa - przed uruchomieniem sklepu zastąp ją prawdziwą polityką prywatności.</strong></p>
      <p>Opisz, jakie dane osobowe zbierasz (np. imię i nazwisko, adres, e-mail, historia zamówień, dane
      płatności), w jakim celu, jak długo je przechowujesz, jakie podmioty trzecie (dostawcy płatności, firmy
      kurierskie, usługa e-mail) je otrzymują oraz jak klienci mogą korzystać ze swoich praw (dostęp,
      sprostowanie, usunięcie).</p>', 1),
    ('about-us', 'pl', 'O nas',
     '<p>Opowiedz klientom, kim jesteś, co sprzedajesz i dlaczego warto Ci zaufać.
      Zastąp ten tymczasowy tekst własną historią.</p>', 1),
    ('copyright', 'pl', 'Prawa autorskie',
     '<p>Wszystkie treści na tej stronie - w tym teksty, obrazy, logotypy i zdjęcia produktów - są własnością
      tego sklepu lub jego licencjodawców i nie mogą być powielane, rozpowszechniane ani wykorzystywane bez
      uprzedniej pisemnej zgody. Zastąp ten tymczasowy tekst własną informacją o prawach autorskich.</p>', 1),
    ('accessibility', 'pl', 'Dostępność',
     '<p><strong>Szablon - przed uruchomieniem sklepu sprawdź go i uzupełnij. W UE prawo może zobowiązywać sprzedawców
      do publikowania takich informacji dla konsumentów.</strong></p>
      <p>Chcemy, aby każdy mógł korzystać z tego sklepu, także z czytnikiem ekranu, samą klawiaturą lub
      z powiększonym tekstem. Stosujemy wytyczne Web Content Accessibility Guidelines (WCAG) 2.2, poziom AA.</p>
      <h2>Na co możesz liczyć</h2>
      <ul><li>Każda funkcja jest dostępna z klawiatury i widać, gdzie się znajdujesz.</li>
      <li>Nagłówki, pola formularzy, tabele i przyciski mają nazwy odczytywane przez czytniki ekranu.</li>
      <li>Błędy w formularzach są opisane słowami i prowadzą do właściwego pola.</li>
      <li>Tekst można powiększyć do 400 procent i ma wystarczający kontrast.</li></ul>
      <h2>Co jeszcze nie działa</h2>
      <p>Pliki PDF, np. faktury, nie są oznaczone dla czytników ekranu. Strona zamówienia zawiera te same
      informacje. Wymień tu inne bariery, na przykład w zdjęciach, tekstach lub filmach.</p>
      <h2>Powiedz nam o barierach</h2>
      <p>Coś nie zadziałało? Napisz do nas przez stronę kontaktową, a pomożemy i to poprawimy.</p>
      <p>Właściwy organ nadzoru rynku: ...<br>Ostatnie sprawdzenie: ...</p>', 1),
    ('terms-conditions', 'pl', 'Regulamin',
     '<p><strong>Treść tymczasowa - przed uruchomieniem sklepu zastąp ją prawdziwym regulaminem.</strong></p>
      <p>Regulamin sklepu zwykle obejmuje: zawarcie umowy (kiedy zamówienie staje się wiążące), ceny i metody
      płatności, warunki i terminy dostawy, zastrzeżenie własności do chwili zapłaty, gwarancję
      i odpowiedzialność oraz rozstrzyganie sporów. Zleć jego sprawdzenie osobie znającej prawo w Twoim
      kraju.</p>', 1),
    ('right-of-withdrawal', 'pl', 'Prawo odstąpienia od umowy',
     '<p><strong>Szablon oparty na wzorze pouczenia UE - zastąp dane w nawiasach własnymi i zleć sprawdzenie tekstu przed
      uruchomieniem sklepu.</strong></p>
      <h2>Prawo odstąpienia od umowy</h2>
      <p>Mają Państwo prawo odstąpić od niniejszej umowy w terminie 14 dni bez podania jakiejkolwiek przyczyny.
      Termin do odstąpienia od umowy wygasa po upływie 14 dni od dnia, w którym weszli Państwo w posiadanie rzeczy
      lub w którym osoba trzecia wskazana przez Państwa weszła w posiadanie rzeczy. Aby skorzystać z prawa
      odstąpienia od umowy, muszą Państwo poinformować nas ([Nazwa firmy], [Adres], [E-mail]) o swojej decyzji
      w drodze jednoznacznego oświadczenia (na przykład pismo wysłane pocztą lub pocztą elektroniczną) albo skorzystać
      z formularza odstąpienia dostępnego w historii zamówień na koncie. Aby zachować termin do odstąpienia od umowy,
      wystarczy, aby wysłali Państwo informację dotyczącą wykonania przysługującego Państwu prawa odstąpienia przed
      upływem terminu do odstąpienia od umowy.</p>
      <h2>Skutki odstąpienia od umowy</h2>
      <p>W przypadku odstąpienia od niniejszej umowy zwracamy Państwu wszystkie otrzymane od Państwa płatności, w tym
      koszty dostarczenia rzeczy (z wyjątkiem dodatkowych kosztów wynikających z wybranego przez Państwa sposobu
      dostarczenia innego niż najtańszy zwykły sposób dostarczenia oferowany przez nas), niezwłocznie, a w każdym
      przypadku nie później niż 14 dni od dnia, w którym zostaliśmy poinformowani o Państwa decyzji. Bezpośrednie
      koszty zwrotu rzeczy ponoszą Państwo.</p>
      <h2>Wyjątki</h2>
      <p>Prawo odstąpienia nie dotyczy rzeczy, których ze względu na ochronę zdrowia lub ze względów higienicznych nie
      można zwrócić po otwarciu zapieczętowanego opakowania po dostarczeniu (takie produkty są oznaczone w kasie
      i w historii zamówień).</p>
      <p>W przypadku treści cyfrowych niedostarczanych na nośniku materialnym (pliki do pobrania) prawo odstąpienia
      wygasa z chwilą rozpoczęcia przez nas wykonywania umowy, jeżeli wyraźnie zgodzili się Państwo na jego
      rozpoczęcie przed upływem terminu do odstąpienia i przyjęli do wiadomości utratę tego prawa.</p>
      <h2>Wzór formularza odstąpienia od umowy</h2>
      <p>(formularz ten należy wypełnić i odesłać tylko w przypadku chęci odstąpienia od umowy) - lub skorzystaj
      z formularza odstąpienia przy zamówieniu na swoim koncie.<br>
      Adresat: [Nazwa firmy, Adres, E-mail]:<br>
      Ja/My niniejszym informuję/informujemy o moim/naszym odstąpieniu od umowy sprzedaży następujących rzeczy:
      [opis rzeczy], zamówionych dnia [data], odebranych dnia [data].<br>
      Imię i nazwisko konsumenta(-ów), adres, data.</p>', 1),
    ('battery-return', 'pl', 'Zwrot baterii',
     '<p><strong>Treść tymczasowa - przed uruchomieniem sklepu zastąp ją rzeczywistymi zasadami zwrotu baterii.</strong></p>
      <p>Produkty oznaczone jako zawierające baterię lub akumulator można bezpłatnie oddać, oddzielnie od innych
      odpadów, w [adres naszego sklepu/punktu zbiórki] lub w dowolnym publicznym punkcie zbiórki baterii w okolicy.
      Baterii nie wolno wyrzucać do odpadów domowych - informuje o tym symbol przekreślonego kosza na baterii lub
      opakowaniu. Oddawanie zużytych baterii pomaga zapobiegać szkodom dla środowiska powodowanym przez zawarte
      w nich substancje.</p>', 1);

-- ------------------------------------------------------------
-- In which shops a category or product is offered. The rating of a product
-- is the one of the shop's own customers (Services\Reviews).
-- ------------------------------------------------------------
CREATE TABLE category_shops (
    category_id INT UNSIGNED NOT NULL,
    shop_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (category_id, shop_id),
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE,
    FOREIGN KEY (shop_id) REFERENCES shops(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE product_shops (
    product_id INT UNSIGNED NOT NULL,
    shop_id INT UNSIGNED NOT NULL,
    rating_average DECIMAL(3,2) NULL,
    rating_count INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (product_id, shop_id),
    INDEX idx_product_shops_shop (shop_id, product_id),
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (shop_id) REFERENCES shops(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- The shops a manager or somebody from customer service works for, when it
-- isn't all of them (admin_users.all_shops = 0).
-- ------------------------------------------------------------
CREATE TABLE admin_user_shops (
    admin_id INT UNSIGNED NOT NULL,
    shop_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (admin_id, shop_id),
    FOREIGN KEY (admin_id) REFERENCES admin_users(id) ON DELETE CASCADE,
    FOREIGN KEY (shop_id) REFERENCES shops(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- These settings apply to all shops (Services\SettingsRepository::COMMON)
UPDATE settings SET shop_id = 0 WHERE setting_key IN ('db_version', 'default_language', 'currency', 'currency_symbol', 'vat_enabled', 'gdpr_inactivity_months', 'audit_log_days', 'email_log_days', 'license_keys_enabled');

-- The rows above belong to the first shop. From here on every row has to say
-- which shop it is for, so that none ends up in the first one by mistake.
ALTER TABLE customers ALTER COLUMN shop_id DROP DEFAULT;
ALTER TABLE orders ALTER COLUMN shop_id DROP DEFAULT;
ALTER TABLE pages ALTER COLUMN shop_id DROP DEFAULT;
ALTER TABLE menu_items ALTER COLUMN shop_id DROP DEFAULT;
ALTER TABLE email_templates ALTER COLUMN shop_id DROP DEFAULT;
ALTER TABLE coupons ALTER COLUMN shop_id DROP DEFAULT;
ALTER TABLE newsletter_subscribers ALTER COLUMN shop_id DROP DEFAULT;
ALTER TABLE newsletters ALTER COLUMN shop_id DROP DEFAULT;
ALTER TABLE contact_messages ALTER COLUMN shop_id DROP DEFAULT;
ALTER TABLE legal_documents ALTER COLUMN shop_id DROP DEFAULT;
ALTER TABLE terms_versions ALTER COLUMN shop_id DROP DEFAULT;
ALTER TABLE shipping_methods ALTER COLUMN shop_id DROP DEFAULT;
ALTER TABLE product_reviews ALTER COLUMN shop_id DROP DEFAULT;
ALTER TABLE quotes ALTER COLUMN shop_id DROP DEFAULT;
ALTER TABLE settings ALTER COLUMN shop_id DROP DEFAULT;
