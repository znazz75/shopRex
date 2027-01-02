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
