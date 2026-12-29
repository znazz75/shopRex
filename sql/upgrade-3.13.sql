-- ============================================================
-- shopRex - database changes from 3.12 to 3.13
--
-- Only for shops installed with 3.12 or earlier; a new installation
-- already contains all of this. Run it once, after a backup:
--   mysql -u USER -p DATABASE < sql/upgrade-3.13.sql
-- No columns change and no shop data is deleted. 3.13 also works without it,
-- just slower with many orders and with English emails for French orders.
-- ============================================================
ALTER TABLE login_attempts
    ADD INDEX idx_login_attempts_created (created_at);
ALTER TABLE contact_message_attempts
    ADD INDEX idx_contact_attempts_created (created_at);
ALTER TABLE orders
    ADD INDEX idx_orders_created (created_at);
ALTER TABLE transactions
    ADD INDEX idx_transactions_created (created_at);
ALTER TABLE inventory_log
    ADD INDEX idx_inventory_log_created (created_at),
    ADD INDEX idx_inventory_log_reference (reference);
ALTER TABLE email_log
    ADD INDEX idx_email_log_status (status, created_at),
    ADD INDEX idx_email_log_recipient (recipient);
ALTER TABLE contact_messages
    ADD INDEX idx_contact_messages_email (email);

-- Links for resetting a password are stored as a hash now, so links sent
-- before the update no longer work. Customers can simply request a new one.
UPDATE customers SET password_reset_token = NULL, password_reset_expires_at = NULL WHERE password_reset_token IS NOT NULL;

-- The warning said the order history is deleted too; orders are kept
-- without personal details. Only changes the original sentence.
UPDATE email_templates SET body_html = REPLACE(body_html, 'it - along with your order history - will be automatically deleted on <strong>{{deletion_date}}</strong> unless you sign in before then.', 'it will be automatically deleted on <strong>{{deletion_date}}</strong> unless you sign in before then. Orders are kept without your personal details, as the law requires.') WHERE template_key = 'account_deletion_warning' AND language = 'en';
UPDATE email_templates SET body_html = REPLACE(body_html, 'wird es zusammen mit Ihrem Bestellverlauf am <strong>{{deletion_date}}</strong> automatisch gelöscht, sofern Sie sich nicht vorher anmelden.', 'wird es am <strong>{{deletion_date}}</strong> automatisch gelöscht, sofern Sie sich nicht vorher anmelden. Bestellungen bleiben ohne Ihre persönlichen Daten erhalten, wie es das Gesetz verlangt.') WHERE template_key = 'account_deletion_warning' AND language = 'de';

-- French versions of all emails. A version you already wrote yourself in
-- Admin -> Email Templates stays (INSERT IGNORE).
INSERT IGNORE INTO email_templates (template_key, language, subject, body_html) VALUES
    ('_header', 'fr', NULL,
     '<div style="background:#1f2937;color:#fff;padding:20px 24px;"><h1 style="margin:0;font-size:20px;">{{shop_name}}</h1></div><div style="padding:24px;">'),
    ('_footer', 'fr', NULL,
     '<p style="margin-top:24px;color:#666;font-size:13px;">Pour toute question, répondez simplement à cet e-mail.</p></div>'),
    ('order_confirmation', 'fr', 'Votre commande {{shop_name}} {{order_number}} a bien été reçue',
     '<h2 style="margin-top:0;">Merci pour votre commande, {{customer_name}} !</h2><p>Nous avons reçu votre commande <strong>{{order_number}}</strong> et la traiterons rapidement. Vous recevrez un autre e-mail dès son expédition.</p>{{order_items_table}}{{bank_transfer_details}}'),
    ('invoice_resend', 'fr', 'Votre facture pour la commande {{shop_name}} {{order_number}}',
     '<h2 style="margin-top:0;">Voici votre facture, {{customer_name}}</h2><p>Comme demandé, vous trouverez ci-joint la facture <strong>{{invoice_number}}</strong> de votre commande <strong>{{order_number}}</strong>.</p>'),
    ('payment_reminder', 'fr', 'Rappel de paiement : votre commande {{shop_name}} {{order_number}}',
     '<h2 style="margin-top:0;">Paiement en attente, {{customer_name}}</h2><p>La commande <strong>{{order_number}}</strong> du {{order_date}} (montant total <strong>{{order_total}}</strong>) n''est pas encore enregistrée comme payée - cela fait maintenant {{days_since_order}} jour(s). Merci d''effectuer le paiement dès que possible, ou de nous contacter si vous avez déjà payé.</p>'),
    ('order_status_update', 'fr', 'Des nouvelles de votre commande {{shop_name}} {{order_number}}',
     '<h2 style="margin-top:0;">Le statut de votre commande a changé</h2><p>La commande <strong>{{order_number}}</strong> a maintenant le statut :</p><p style="font-size:18px;font-weight:bold;text-transform:uppercase;color:#1f2937;">{{status}}</p>{{admin_notes}}'),
    ('registration_welcome', 'fr', 'Bienvenue chez {{shop_name}}, {{customer_name}} !',
     '<h2 style="margin-top:0;">Bienvenue, {{customer_name}} !</h2><p>Votre compte chez {{shop_name}} a été créé. Vous pouvez vous connecter à tout moment pour consulter vos commandes et les données de votre compte.</p><p><a href="{{account_url}}">Accéder à mon compte</a></p>'),
    ('password_reset', 'fr', 'Réinitialisez votre mot de passe {{shop_name}}',
     '<h2 style="margin-top:0;">Réinitialisation du mot de passe</h2><p>Bonjour {{customer_name}}, cliquez sur le lien ci-dessous pour choisir un nouveau mot de passe. Ce lien est valable 1 heure.</p><p><a href="{{reset_link}}">Réinitialiser mon mot de passe</a></p><p style="color:#666;font-size:13px;">Si vous n''êtes pas à l''origine de cette demande, vous pouvez ignorer cet e-mail.</p>'),
    ('account_deletion_warning', 'fr', 'Votre compte {{shop_name}} sera bientôt supprimé',
     '<h2 style="margin-top:0;">La suppression de votre compte est prévue</h2><p>Bonjour {{customer_name}}, votre compte est inactif depuis longtemps. Conformément à notre politique de conservation des données, il sera supprimé automatiquement le <strong>{{deletion_date}}</strong>, sauf si vous vous connectez d''ici là. Les commandes sont conservées sans vos données personnelles, comme la loi l''exige.</p><p><a href="{{login_url}}">Me connecter pour conserver mon compte</a></p>'),
    ('contact_form_notify_shop', 'fr', 'Nouveau message de {{name}}',
     '<h2 style="margin-top:0;">Nouveau message du formulaire de contact</h2><p><strong>De :</strong> {{name}} ({{email}})</p><p><strong>Objet :</strong> {{subject}}</p><p>{{message}}</p>'),
    ('contact_form_confirmation', 'fr', 'Nous avons reçu votre message - {{shop_name}}',
     '<h2 style="margin-top:0;">Merci pour votre message, {{name}} !</h2><p>Nous avons bien reçu votre message et vous répondrons dès que possible.</p>'),
    ('withdrawal_request_received', 'fr', 'Nous avons reçu votre rétractation pour la commande {{order_number}}',
     '<h2 style="margin-top:0;">Rétractation reçue</h2><p>Bonjour {{customer_name}}, nous avons reçu votre demande de rétractation pour la commande <strong>{{order_number}}</strong>. Nous l''examinerons et reviendrons vers vous rapidement.</p>'),
    ('withdrawal_request_notify_shop', 'fr', 'Rétractation pour la commande {{order_number}}',
     '<h2 style="margin-top:0;">Nouvelle rétractation</h2><p>Commande <strong>{{order_number}}</strong> - motif indiqué : {{reason}}</p>'),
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
