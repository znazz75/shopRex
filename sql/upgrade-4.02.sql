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
-- (the newsletter comes first because the queue refers to it)
CREATE TABLE newsletter_subscribers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(190) NOT NULL UNIQUE,
    language VARCHAR(5) NOT NULL DEFAULT 'en',
    token CHAR(32) NOT NULL UNIQUE, -- in the links for confirming and leaving
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    confirmed_at DATETIME NULL      -- only who has confirmed gets a newsletter
) ENGINE=InnoDB;

CREATE TABLE newsletters (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    subject VARCHAR(200) NOT NULL,
    language VARCHAR(5) NULL,       -- for subscribers of this language; none: for all
    content MEDIUMTEXT NOT NULL,
    recipients INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    sent_at DATETIME NULL           -- none: a draft
) ENGINE=InnoDB;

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
    ADD COLUMN shows_net TINYINT(1) NOT NULL DEFAULT 0 AFTER exchange_rate,
    ADD COLUMN tax_treatment ENUM('home','country','eu_company','export') NOT NULL DEFAULT 'home' AFTER shows_net,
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
    ('b2b_quotes_enabled', '0'),
    -- E-invoices for companies, and what has to be in them
    ('einvoice_enabled', '0'), ('einvoice_street', ''), ('einvoice_postal_code', ''), ('einvoice_city', ''), ('einvoice_contact', ''), ('einvoice_phone', '');

-- Quotes: a customer asks for a price for the cart, the shop names one - see
-- Services\Quotes. Prices are without tax, in the currency of the shop.
CREATE TABLE quotes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id INT UNSIGNED NOT NULL,
    status ENUM('requested','offered','rejected','declined','accepted') NOT NULL DEFAULT 'requested',
    message TEXT NULL,        -- from the customer
    answer TEXT NULL,         -- from the shop
    valid_until DATE NULL,    -- last day
    order_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    answered_at DATETIME NULL,
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL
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

-- License keys of digital products
ALTER TABLE products ADD COLUMN license_mode VARCHAR(10) NOT NULL DEFAULT 'none' AFTER is_digital;
ALTER TABLE order_items ADD COLUMN license_mode VARCHAR(10) NOT NULL DEFAULT 'none' AFTER is_digital;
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
