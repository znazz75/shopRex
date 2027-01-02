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
