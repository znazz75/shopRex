-- Spanish, Dutch and Polish. A shop that never chose its languages keeps the three it had;
-- the new ones are switched on under Admin -> Settings.
INSERT INTO settings (setting_key, setting_value) VALUES ('enabled_languages', 'en,de,fr')
    ON DUPLICATE KEY UPDATE setting_value = IF(TRIM(COALESCE(setting_value, '')) = '', VALUES(setting_value), setting_value);

-- Names the shop came with, recognised by their German text. Renamed ones are left alone.
INSERT IGNORE INTO tax_rate_translations (tax_rate_id, language, name)
    SELECT known.id, new.language, new.text FROM (
        SELECT id, name AS german FROM tax_rates
        UNION SELECT tax_rate_id, name FROM tax_rate_translations WHERE language = 'de'
    ) known JOIN (
        SELECT 'Regelsteuersatz' AS german, 'es' AS language, 'Tipo general' AS text
        UNION ALL SELECT 'Regelsteuersatz', 'nl', 'Standaardtarief'
        UNION ALL SELECT 'Regelsteuersatz', 'pl', 'Stawka podstawowa'
        UNION ALL SELECT 'Ermäßigter Steuersatz', 'es', 'Tipo reducido'
        UNION ALL SELECT 'Ermäßigter Steuersatz', 'nl', 'Verlaagd tarief'
        UNION ALL SELECT 'Ermäßigter Steuersatz', 'pl', 'Stawka obniżona'
    ) new ON new.german = known.german;
INSERT IGNORE INTO shipping_method_translations (shipping_method_id, language, name)
    SELECT known.id, new.language, new.text FROM (
        SELECT id, name AS german FROM shipping_methods
        UNION SELECT shipping_method_id, name FROM shipping_method_translations WHERE language = 'de'
    ) known JOIN (
        SELECT 'Standardversand' AS german, 'es' AS language, 'Envío estándar' AS text
        UNION ALL SELECT 'Standardversand', 'nl', 'Standaardverzending'
        UNION ALL SELECT 'Standardversand', 'pl', 'Wysyłka standardowa'
    ) new ON new.german = known.german;
INSERT IGNORE INTO menu_item_translations (menu_item_id, language, label)
    SELECT known.id, new.language, new.text FROM (
        SELECT id, label AS german FROM menu_items
        UNION SELECT menu_item_id, label FROM menu_item_translations WHERE language = 'de'
    ) known JOIN (
        SELECT 'Startseite' AS german, 'es' AS language, 'Inicio' AS text
        UNION ALL SELECT 'Startseite', 'nl', 'Startpagina'
        UNION ALL SELECT 'Startseite', 'pl', 'Strona główna'
        UNION ALL SELECT 'Über uns', 'es', 'Sobre nosotros'
        UNION ALL SELECT 'Über uns', 'nl', 'Over ons'
        UNION ALL SELECT 'Über uns', 'pl', 'O nas'
        UNION ALL SELECT 'Impressum', 'es', 'Aviso legal'
        UNION ALL SELECT 'Impressum', 'nl', 'Juridische informatie'
        UNION ALL SELECT 'Impressum', 'pl', 'Informacje prawne'
        UNION ALL SELECT 'Datenschutz', 'es', 'Privacidad'
        UNION ALL SELECT 'Datenschutz', 'nl', 'Privacy'
        UNION ALL SELECT 'Datenschutz', 'pl', 'Prywatność'
        UNION ALL SELECT 'Urheberrecht', 'es', 'Derechos de autor'
        UNION ALL SELECT 'Urheberrecht', 'nl', 'Auteursrecht'
        UNION ALL SELECT 'Urheberrecht', 'pl', 'Prawa autorskie'
        UNION ALL SELECT 'Kontakt', 'es', 'Contacto'
        UNION ALL SELECT 'Kontakt', 'nl', 'Contact'
        UNION ALL SELECT 'Kontakt', 'pl', 'Kontakt'
        UNION ALL SELECT 'AGB', 'es', 'Condiciones generales'
        UNION ALL SELECT 'AGB', 'nl', 'Algemene voorwaarden'
        UNION ALL SELECT 'AGB', 'pl', 'Regulamin'
        UNION ALL SELECT 'Widerrufsrecht', 'es', 'Derecho de desistimiento'
        UNION ALL SELECT 'Widerrufsrecht', 'nl', 'Herroepingsrecht'
        UNION ALL SELECT 'Widerrufsrecht', 'pl', 'Prawo odstąpienia od umowy'
        UNION ALL SELECT 'Barrierefreiheit', 'es', 'Accesibilidad'
        UNION ALL SELECT 'Barrierefreiheit', 'nl', 'Toegankelijkheid'
        UNION ALL SELECT 'Barrierefreiheit', 'pl', 'Dostępność'
    ) new ON new.german = known.german;

-- The templates of the legal pages are not added here: with a page missing, visitors see the one in
-- the default language, and the shop's own text is better than an unfinished template.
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
