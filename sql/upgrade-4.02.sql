-- More payment methods: a text instead of a fixed list, so that a new one needs no change here
ALTER TABLE orders MODIFY payment_method VARCHAR(30) NOT NULL;
ALTER TABLE payments MODIFY payment_method VARCHAR(30) NOT NULL;

INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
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

-- A direct debit takes days and can be refused
ALTER TABLE orders
    MODIFY payment_problem ENUM('cancelled','twice','amount','failed') NULL,
    ADD COLUMN payment_processing_at DATETIME NULL AFTER payment_problem;

-- Shipping methods where the customer fetches the goods
ALTER TABLE shipping_methods ADD COLUMN is_pickup TINYINT(1) NOT NULL DEFAULT 0 AFTER extra_weight_step_price;

-- Versions of the terms, and who has agreed to which
CREATE TABLE terms_versions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    text_hash CHAR(64) NOT NULL,                -- of all languages together
    must_accept TINYINT(1) NOT NULL DEFAULT 0,  -- customers with an account have to agree again
    notified_at DATETIME NULL,                  -- when the emails about it were put in the queue
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES admin_users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE terms_version_texts (
    terms_version_id INT UNSIGNED NOT NULL,
    language VARCHAR(5) NOT NULL,
    title VARCHAR(200) NOT NULL,
    content LONGTEXT NOT NULL,
    PRIMARY KEY (terms_version_id, language),
    FOREIGN KEY (terms_version_id) REFERENCES terms_versions(id) ON DELETE CASCADE
) ENGINE=InnoDB;

ALTER TABLE customers
    ADD COLUMN terms_version_id INT UNSIGNED NULL AFTER pending_email_expires_at,
    ADD COLUMN terms_accepted_at DATETIME NULL AFTER terms_version_id,
    ADD FOREIGN KEY (terms_version_id) REFERENCES terms_versions(id) ON DELETE SET NULL;
ALTER TABLE orders
    ADD COLUMN terms_version_id INT UNSIGNED NULL AFTER customer_notes,
    ADD FOREIGN KEY (terms_version_id) REFERENCES terms_versions(id) ON DELETE SET NULL;
INSERT IGNORE INTO settings (setting_key, setting_value) VALUES ('terms_consent_enabled', '1');

-- Emails to many people, sent bit by bit
CREATE TABLE mail_queue (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kind VARCHAR(20) NOT NULL,     -- what it is about, see Services\MailQueue::send()
    ref_id INT UNSIGNED NOT NULL,  -- e.g. id of the version of the terms
    customer_id INT UNSIGNED NULL,
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_mail_queue_customer (kind, ref_id, customer_id),
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT IGNORE INTO email_templates (template_key, language, subject, body_html) VALUES
    ('terms_changed', 'en', 'New terms and conditions at {{shop_name}}',
     '<h2 style="margin-top:0;">Our terms and conditions have changed</h2><p>Hi {{customer_name}}, we have changed our general terms and conditions. You can read the new version here:</p><p><a href="{{terms_url}}">Read the new terms and conditions</a></p><p>{{what_to_do}}</p>'),
    ('terms_changed', 'de', 'Neue AGB bei {{shop_name}}',
     '<h2 style="margin-top:0;">Unsere AGB haben sich geändert</h2><p>Hallo {{customer_name}}, wir haben unsere Allgemeinen Geschäftsbedingungen geändert. Die neue Fassung finden Sie hier:</p><p><a href="{{terms_url}}">Neue AGB lesen</a></p><p>{{what_to_do}}</p>'),
    ('terms_changed', 'fr', 'Nouvelles conditions générales chez {{shop_name}}',
     '<h2 style="margin-top:0;">Nos conditions générales ont changé</h2><p>Bonjour {{customer_name}}, nous avons modifié nos conditions générales de vente. Vous trouverez la nouvelle version ici :</p><p><a href="{{terms_url}}">Lire les nouvelles conditions générales</a></p><p>{{what_to_do}}</p>');

-- Selling abroad: which countries the shop delivers to, what tax applies
-- there, and in which currencies customers can pay - see
-- src/Services/Market.php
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

ALTER TABLE orders
    ADD COLUMN currency VARCHAR(3) NOT NULL DEFAULT '' AFTER total,
    ADD COLUMN exchange_rate DECIMAL(14,6) UNSIGNED NOT NULL DEFAULT 1.000000 AFTER currency,
    ADD COLUMN tax_treatment ENUM('home','country','eu_company','export') NOT NULL DEFAULT 'home' AFTER exchange_rate,
    ADD COLUMN company VARCHAR(150) NULL AFTER tax_treatment,
    ADD COLUMN vat_id VARCHAR(20) NULL AFTER company,
    ADD COLUMN buyer_reference VARCHAR(50) NULL AFTER vat_id;
ALTER TABLE orders
    ADD COLUMN shipping_country_code CHAR(2) NULL AFTER shipping_country;
-- Existing orders are in the currency the shop has now
UPDATE orders SET currency = COALESCE((SELECT UPPER(LEFT(setting_value, 3)) FROM settings WHERE setting_key = 'currency'), 'EUR') WHERE currency = '';

-- Groups of customers with their own prices, e.g. retailers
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

ALTER TABLE customers
    ADD COLUMN company_status ENUM('none','pending','approved','rejected') NOT NULL DEFAULT 'none' AFTER can_pay_on_invoice,
    ADD COLUMN company VARCHAR(150) NULL AFTER company_status,
    ADD COLUMN vat_id VARCHAR(20) NULL AFTER company,
    ADD COLUMN vat_id_checked_at DATETIME NULL AFTER vat_id,
    ADD COLUMN buyer_reference VARCHAR(50) NULL AFTER vat_id_checked_at,
    ADD COLUMN customer_group_id INT UNSIGNED NULL AFTER buyer_reference,
    ADD FOREIGN KEY (customer_group_id) REFERENCES customer_groups(id) ON DELETE SET NULL;
ALTER TABLE products
    ADD COLUMN min_order_quantity INT UNSIGNED NULL AFTER max_order_quantity,
    ADD COLUMN quantity_step INT UNSIGNED NULL AFTER min_order_quantity;

INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
    ('international_enabled', '0'),
    ('home_country', 'DE'),
    ('country_price_mode', 'gross'),
    ('b2b_companies_enabled', '0'),
    ('b2b_groups_enabled', '0'),
    ('b2b_tier_prices_enabled', '0'),
    ('b2b_net_prices_enabled', '0'),
    ('b2b_minimums_enabled', '0'),
    ('b2b_quotes_enabled', '0');
