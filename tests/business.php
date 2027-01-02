<?php
/**
 * End-to-end test over HTTP of everything a shop can switch on for its
 * business: more payment methods, terms to accept, sales abroad, customer
 * groups, companies, quotes, electronic invoices, newsletter, license keys.
 *
 *   SHOPREX_TEST_DB_USER=... SHOPREX_TEST_DB_PASS=... php tests/business.php
 *
 * Works like web.php and can run at the same time.
 */
require __DIR__ . '/http.php';

foreach (['default_language' => 'de', 'shop_name' => 'Müller & Söhne, "Laden"', 'shop_email' => 'laden@example.com', 'paypal_client_id' => 'client', 'paypal_client_secret' => 'secret', 'stripe_secret_key' => 'sk_test_local'] as $key => $value) {
    ok('setting:set', $key, $value);
}
$pdo->exec('UPDATE shipping_methods SET is_active = 0');
$parcel = (string)ok('shipping:create', '--name=Paket', '--tier=50=5')['id'];
$lamp = (int)ok('product:create', '--name=Lampe', '--sku=LAMPE', '--price=20', '--price-mode=gross', '--stock=100', '--status=active')['id'];
$address = ['shipping_name' => 'Anna Zwei', 'shipping_address1' => 'Weg 1', 'shipping_city' => 'Ulm', 'shipping_postal_code' => '12345', 'shipping_country' => 'Deutschland', 'shipping_method_id' => $parcel, 'terms' => '1'];
$boss = browser()->get('/admin/login')->post('/admin/login', ['username' => 'boss', 'password' => 'first-password']);

/**
 * Puts products into a visitor's cart, as the button on the product page does.
 *
 * @param Browser $b        The visitor
 * @param int     $product  Id of the product
 * @param int     $quantity Number of pieces
 * @return void
 */
$add = function (Browser $b, int $product, int $quantity = 1): void {
    $b->get('/product/lampe')->post('/cart/add', ['action' => 'add', 'product_id' => $product, 'quantity' => $quantity]);
};
/**
 * Orders what is in the cart and returns the order.
 *
 * @param Browser               $b      The visitor
 * @param string                $method Payment method
 * @param array<string, string> $more   More form fields
 * @return array<string, mixed>
 */
$checkout = function (Browser $b, string $method, array $more = []) use ($address): array {
    $b->get('/checkout')->post('/checkout', $more + $address + ['email' => 'kunde@example.com', 'payment_method' => $method]);
    return lastOrder();
};
$value = fn (array $order, string $column) => row("SELECT $column v FROM orders WHERE id = {$order['id']}")['v'];
$hook = fn (string $id) => browser()->send('/webhooks/stripe', json_encode(['data' => ['object' => ['id' => $id]]]))->status;

// -------------------------------------------------------- payment methods
$guest = browser();
$add($guest, $lamp);
$offered = function (Browser $b): array {
    preg_match_all('/name="payment_method" value="(\w+)"/', $b->get('/checkout')->body, $m);
    return $m[1];
};
same('a new shop offers what it always did', ['bank_transfer', 'paypal', 'credit_card'], $offered($guest));
$before = (int)row('SELECT COUNT(*) n FROM orders')['n'];
$checkout($guest, 'klarna');
same('a method that is switched off is refused', $before, (int)row('SELECT COUNT(*) n FROM orders')['n']);
foreach (['klarna', 'sepa_debit', 'amazon_pay', 'eps', 'bancontact', 'ideal', 'p24', 'twint', 'cash_on_pickup', 'cash_on_delivery'] as $method) {
    ok('setting:set', "payment_method_{$method}_enabled", '1');
}
ok('setting:set', 'cash_on_delivery_fee', '3.50');
same('TWINT needs francs, cash on pickup a shipping method for it', ['bank_transfer', 'paypal', 'credit_card', 'klarna', 'sepa_debit', 'amazon_pay', 'eps', 'bancontact', 'ideal', 'p24', 'cash_on_delivery'], $offered($guest));
foreach (['credit_card' => 'card', 'klarna' => 'klarna', 'amazon_pay' => 'amazon_pay', 'eps' => 'eps', 'bancontact' => 'bancontact', 'ideal' => 'ideal', 'p24' => 'p24'] as $method => $name) {
    $add($guest, $lamp);
    $order = $checkout($guest, $method);
    $id = basename($guest->location());
    same("$method: Stripe is asked for exactly this", [$method, [$name]], [$order['payment_method'], payment($id)['request']['payment_method_types'] ?? null]);
    payment($id, ['status' => 'complete']);
    $guest->get("/checkout/capture?gateway=$method&order={$order['order_number']}&action=capture&session_id=$id")->follow();
    same("$method: paid", 'paid', $value($order, 'payment_status'));
}
// A direct debit takes days
$add($guest, $lamp);
$order = $checkout($guest, 'sepa_debit');
$id = basename($guest->location());
payment($id, ['status' => 'complete', 'intent' => 'processing']);
$guest->get("/checkout/capture?gateway=sepa_debit&order={$order['order_number']}&action=capture&session_id=$id")->follow();
check('direct debit: under way, no second payment offered', $value($order, 'payment_processing_at') !== null && $value($order, 'payment_status') === 'pending' && $guest->has('von der Bank bearbeitet') && !$guest->has('/pay"'), $guest->body);
$guest->post("/order/{$order['order_number']}/pay");
check('direct debit: a second payment is refused', !str_contains($guest->location(), 'pay.example'), $guest->location());
mails();
payment($id, ['intent' => 'requires_payment_method']);
same('direct debit refused by the bank', [200, null, 'failed', 'pending'], [$hook($id), $value($order, 'payment_processing_at'), $value($order, 'payment_problem'), $value($order, 'payment_status')]);
check('direct debit refused: the shop is told once', str_contains(mailTo('laden@example.com', $order['order_number'])['Text'], 'Lastschrift abgelehnt') && $hook($id) === 200 && mails() === []);
check('direct debit refused: the customer can pay again', $guest->get("/order/{$order['order_number']}")->has('/pay"'));
$guest->post("/order/{$order['order_number']}/pay");
$again = basename($guest->location());
payment($again, ['status' => 'complete', 'intent' => 'processing']);
$hook($again);
$pdo->exec("UPDATE orders SET created_at = NOW() - INTERVAL 20 DAY WHERE id = {$order['id']}");
file_put_contents("$tmp/payments.json", json_encode(array_map(fn ($p) => $p['id'] === $again ? array_diff_key($p, ['intent' => 1]) : $p, json_decode((string)file_get_contents("$tmp/payments.json"), true))));
ok('order:check-payments');
same('direct debit: found after three weeks', ['paid', null, null], [$value($order, 'payment_status'), $value($order, 'payment_processing_at'), $value($order, 'payment_problem')]);

// Cash
$add($guest, $lamp, 2);
$guest->get('/checkout');
check('cash on delivery: fee shown', $guest->has('(+ 3,50'), $guest->body);
$order = $checkout($guest, 'cash_on_delivery');
same('cash on delivery: fee is part of the shipping costs', ['48.50', '8.50'], [$value($order, 'total'), $value($order, 'shipping_cost')]);
check('cash on delivery: instructions', $guest->follow()->has('bei der Zustellung') && str_contains(mailTo('kunde@example.com', $order['order_number'])['Text'], 'bei der Zustellung'));
$collect = (string)ok('shipping:create', '--name=Abholung', '--tier=50=0', '--pickup')['id'];
$add($guest, $lamp);
check('cash on pickup is offered', in_array('cash_on_pickup', $offered($guest), true));
$before = lastOrder()['id'];
$checkout($guest, 'cash_on_pickup', ['shipping_method_id' => $parcel]);
$guest->follow();
check('cash on pickup: not with a parcel', lastOrder()['id'] === $before && $guest->has('nicht möglich'));
$checkout($guest, 'cash_on_delivery', ['shipping_method_id' => $collect]);
same('cash on delivery: not when fetching the goods', $before, lastOrder()['id']);
$order = $checkout($guest, 'cash_on_pickup', ['shipping_method_id' => $collect]);
same('cash on pickup', ['cash_on_pickup', '20.00', 'pending'], [$order['payment_method'], $order['total'], $order['payment_status']]);
check('cash on pickup: the shop can note the money', ok('order:update', $order['order_number'], '--payment-status=paid') !== [] && $value($order, 'payment_status') === 'paid');
$made = ok('order:create', '--email=telefon@example.com', '--item=LAMPE', '--payment=cash_on_delivery', "--shipping-method=$parcel", '--ship-name=T', '--address=W 1', '--postal-code=1', '--city=O', '--country=DE');
same('order by hand with the fee', '8.50', lastOrder()['shipping_cost']);
check('settings page lists all methods', substr_count($boss->get('/admin/settings')->body, 'name="payment_method_') === 13);

// ------------------------------------------------------------------ terms
$page = (string)row("SELECT id FROM pages WHERE slug = 'terms-conditions' AND language = 'de'")['id'];
$pdo->exec("UPDATE pages SET content = '<p>Fassung eins</p>' WHERE id = $page");
$lisa = browser();
$person = ['first_name' => 'Lisa', 'last_name' => 'Muster', 'email' => 'lisa@example.com', 'password' => 'customer-password'];
$lisa->get('/register?lang=de')->post('/register', $person);
check('registering needs the agreement', $lisa->has('Bitte stimmen Sie den AGB zu.') && $lisa->has('name="terms"') && !row("SELECT id FROM customers WHERE email = 'lisa@example.com'"));
$lisa->post('/register', $person + ['terms' => '1'])->follow();
$customer = row("SELECT * FROM customers WHERE email = 'lisa@example.com'");
check('registering: version and time are kept', $customer['terms_version_id'] > 0 && $customer['terms_accepted_at'] !== null, $customer);
$add($lisa, $lamp);
check('checkout: the box is not ticked', preg_match('/<input[^>]*name="terms"[^>]*>/', $lisa->get('/checkout')->body, $m) && !str_contains($m[0], 'checked'));
$before = lastOrder()['id'];
$lisa->post('/checkout', array_diff_key($address, ['terms' => 1]) + ['email' => 'lisa@example.com', 'payment_method' => 'bank_transfer']);
check('no order without the agreement', lastOrder()['id'] === $before && $lisa->follow()->has('Bitte stimmen Sie den AGB zu.'));
$order = $checkout($lisa, 'bank_transfer');
same('the order knows the version', $customer['terms_version_id'], $order['terms_version_id']);
$save = function (string $text, array $more = []) use ($boss, $page): void {
    $form = form($boss, "/admin/pages?edit=$page", 'content');
    $boss->post('/admin/pages', $more + ['content' => $text] + $form)->follow();
};
mails();
$save('<p>Fassung zwei</p>');
same('a correction: no email, nobody has to agree', [0, 0], [(int)row('SELECT COUNT(*) n FROM mail_queue')['n'], (int)row('SELECT must_accept m FROM terms_versions ORDER BY id DESC LIMIT 1')['m']]);
check('a correction: the account stays open', $lisa->get('/account')->status === 200);
$save('<p>Fassung drei</p>', ['terms_must_accept' => '1']);
same('agree again, but no email', 0, (int)row('SELECT COUNT(*) n FROM mail_queue')['n']);
check('the account leads to the new terms', str_ends_with($lisa->get('/account')->location(), '/account/terms') && str_ends_with($lisa->get('/account/profile')->location(), '/account/terms'), $lisa->location());
check('the new terms are shown', $lisa->get('/account/terms')->has('Fassung drei') && $lisa->has('name="terms"'));
check('data and deletion stay possible', $lisa->get('/account/export')->status === 200 && $lisa->get('/account/delete')->status === 200);
check('not without the box', $lisa->get('/account/terms')->post('/account/terms', [])->has('Bitte stimmen Sie den AGB zu.') && str_ends_with($lisa->get('/account')->location(), '/account/terms'));
$lisa->get('/account/terms')->post('/account/terms', ['terms' => '1'])->follow();
check('agreed: the account is open again', $lisa->get('/account')->status === 200 && row("SELECT terms_version_id v FROM customers WHERE email = 'lisa@example.com'")['v'] === row('SELECT MAX(id) v FROM terms_versions')['v']);
ok('customer:create', '--first-name=Tim', '--last-name=Test', '--email=tim@example.com', '--password=customer-password', '--test');
same('on the command line nobody agrees for a customer', null, row("SELECT terms_version_id v FROM customers WHERE id = (SELECT MAX(id) FROM customers)")['v']);
mails();
$save('<p>Fassung vier</p>', ['terms_notify' => '1']);
check('email only if the editor wants it', $boss->has('1 E-Mails warten') && $boss->get('/admin')->has('1 E-Mails warten auf den Versand'), $boss->body);
$save('<p>Fassung vier</p>', ['terms_notify' => '1']);
same('nobody is told twice about a version', 1, (int)row('SELECT COUNT(*) n FROM mail_queue')['n']);
same('sent bit by bit, not to test accounts', ['sent' => 1, 'failed' => 0, 'waiting' => 0], ok('cron:mails', '--limit=50'));
$mail = mailTo('lisa@example.com', 'Neue AGB');
check('email: link and what to do', str_contains($mail['HTML'], '/page/terms-conditions?lang=de') && str_contains($mail['Text'], 'Sie müssen nichts weiter tun.'), $mail['Text']);
check('the version of an old order can still be read', $boss->get('/admin/orders/' . $order['id'])->has('/admin/terms?version=' . $order['terms_version_id']) && $boss->get('/admin/terms?version=' . $order['terms_version_id'])->has('Fassung eins'));
ok('setting:set', 'terms_consent_enabled', '0');
check('can be switched off', !$guest->get('/register')->has('name="terms"'));
ok('setting:set', 'terms_consent_enabled', '1');

// ------------------------------------------------ countries and currencies
/** What the visitor sees as price of the lamp */
$shown = function (Browser $b): string {
    preg_match('~id="priceCurrent">([^<]+)<~', $b->get('/product/lampe?lang=de')->body, $m);
    return str_replace("\u{A0}", ' ', html_entity_decode($m[1] ?? ''));
};
$region = function (Browser $b, string $country, string $currency = 'EUR'): Browser {
    return $b->get('/product/lampe')->post('/region', ['country' => $country, 'currency' => $currency, 'back' => '/product/lampe'])->follow();
};
$rate = (int)row("SELECT tax_rate_id r FROM products WHERE id = $lamp")['r'];
check('the lamp has a tax rate', $rate > 0);
$add($guest, $lamp);
check('a shop that sells at home offers no choice', !$guest->get('/')->has('/region') && $guest->get('/checkout')->has('<input class="form-control" type="text" id="shipping_country"'));
$boss->get('/admin/markets')->post('/admin/markets', ['settings_sent' => '1', 'international_enabled' => '1', 'home_country' => 'DE', 'country_price_mode' => 'gross', 'add_country' => 'CH', 'add_currency' => 'CHF', 'add_currency_rate' => '0,95'])->follow();
same('first country and currency', [1, '0.950000'], [(int)row("SELECT tax_free t FROM countries WHERE code = 'CH'")['t'], row("SELECT rate r FROM currencies WHERE code = 'CHF'")['r']]);
ok('country:set', 'Österreich', "--rate=$rate=20");
ok('country:set', 'FR');
check('the page names countries without shipping', $boss->get('/admin/markets')->has('Dorthin liefert noch keine Versandart: Frankreich, Österreich, Schweiz'), $boss->body);
ok('shipping:update', $parcel, '--countries=DE,AT:3,CH:10');
same('weight prices plus extra charge', ['AT' => '3.00', 'CH' => '10.00', 'DE' => '0.00'], array_column(ok('shipping:show', $parcel)['countries'], 'surcharge', 'country_code'));
check('the form shows it', $boss->get("/admin/shipping?edit=$parcel")->has('name="countries[AT][chosen]" value="1" style="width:auto;" checked') && !$boss->has('name="countries[FR][chosen]" value="1" style="width:auto;" checked'));
$tourist = browser();
same('at home as before', '20,00 €', $shown($tourist));
$region($tourist, 'AT');
same('Austria: same price, other tax', '20,00 €', $shown($tourist));
$add($tourist, $lamp, 2);
check('Austria: shipping with extra charge, 20 % tax', $tourist->get('/checkout')->has('<option value="AT" selected') && str_contains($tourist->body, '8,00') && str_contains($tourist->body, '20 %'), $tourist->status);
$austrian = ['shipping_country' => 'AT'] + $address;
$order = $checkout($tourist, 'bank_transfer', $austrian);
same('Austria: the order', ['48.00', '8.00', '8.00', 'country', 'AT', 'Österreich', 'EUR'], [$order['total'], $order['shipping_cost'], $order['tax_total'], $order['tax_treatment'], $order['shipping_country_code'], $order['shipping_country'], $order['currency']]);
ok('market:set', '--price-mode=net');
same('the price without tax stays', '20,17 €', $shown($tourist));
ok('market:set', '--price-mode=gross');
$region($tourist, 'CH', 'CHF');
same('Switzerland: without tax, in francs', '15,97 CHF', $shown($tourist));
check('and it says so', $tourist->has('Steuerfrei, zzgl. Versand'));
$add($tourist, $lamp, 2);
$swiss = ['shipping_country' => 'CH'] + $address;
$order = $checkout($tourist, 'credit_card', $swiss);
same('Switzerland: the order', ['31.94', '11.97', '0.00', '43.91', 'export', 'CHF', '0.950000'], [$order['subtotal'], $order['shipping_cost'], $order['tax_total'], $order['total'], $order['tax_treatment'], $order['currency'], $order['exchange_rate']]);
$id = basename($tourist->location());
same('Stripe is asked for francs', ['chf', 4391], [payment($id)['request']['line_items'][0]['price_data']['currency'] ?? null, array_sum(array_map(fn ($line) => $line['price_data']['unit_amount'] * ($line['quantity'] ?? 1), payment($id)['request']['line_items']))]);
payment($id, ['status' => 'complete']);
$tourist->get("/checkout/capture?gateway=credit_card&order={$order['order_number']}&action=capture&session_id=$id")->follow();
same('paid in francs', 'paid', $value($order, 'payment_status'));
check('the customer sees francs', $tourist->get("/order/{$order['order_number']}")->has("43,91\u{A0}CHF"), $tourist->status);
check('staff see francs', $boss->get("/admin/orders/{$order['id']}")->has("43,91\u{A0}CHF"));
$revenue = (float)row("SELECT SUM(total / exchange_rate) v FROM orders WHERE payment_status = 'paid' AND is_test_order = 0")['v'];
check('reports are in the shop\'s currency', $boss->get('/admin/finance')->has(number_format($revenue, 2, ',', '.') . "\u{A0}€") && $boss->has('Steuerfrei, Ausfuhr'), $revenue);
// Staff change the order: the exchange rate of that day stays
ok('currency:set', 'CHF', '0.5');
$item = row("SELECT id FROM order_items WHERE order_id = {$order['id']}")['id'];
ok('order:items', $order['order_number'], "--quantity=$item=3");
same('a changed order keeps its rate', ['47.91', 'CHF', '0.950000'], [row("SELECT subtotal v FROM orders WHERE id = {$order['id']}")['v'], $value($order, 'currency'), $value($order, 'exchange_rate')]);
ok('currency:set', 'CHF', '0.95');
// Another country at the checkout: the customer sees the new sums first
$region($tourist, 'DE');
$add($tourist, $lamp);
$before = lastOrder()['id'];
$tourist->get('/checkout')->post('/checkout', $austrian + ['email' => 'kunde@example.com', 'payment_method' => 'bank_transfer', 'customer_notes' => 'Bitte klingeln']);
check('another country: first the new total', lastOrder()['id'] === $before && $tourist->follow()->has('gelten jetzt für dieses Land: Österreich') && $tourist->has('<option value="AT" selected'));
check('what was entered stays', $tourist->has('value="Weg 1"') && $tourist->has('Bitte klingeln'));
$tourist->post('/checkout', ['shipping_country' => 'FR'] + $address + ['email' => 'kunde@example.com', 'payment_method' => 'bank_transfer'])->follow();
$tourist->get('/checkout')->post('/checkout', ['shipping_country' => 'FR'] + $address + ['email' => 'kunde@example.com', 'payment_method' => 'bank_transfer']);
check('no shipping there: no order instead of a free one', lastOrder()['id'] === $before && $tourist->follow()->has('liefern wir nicht: Frankreich'));
$tourist->get('/checkout')->post('/checkout', ['shipping_country' => 'US'] + $address + ['email' => 'kunde@example.com', 'payment_method' => 'bank_transfer']);
same('a country that isn\'t offered', $before, lastOrder()['id']);
foreach (['//evil.example/', 'https://evil.example/', '/\\evil.example'] as $back) {
    $tourist->get('/product/lampe')->post('/region', ['country' => 'DE', 'back' => $back]);
    check("the choice doesn't lead to $back", !str_contains($tourist->location(), 'evil'), $tourist->location());
}
$order = ok('order:create', '--email=a@example.com', "--item=$lamp:1", '--payment=bank_transfer', '--ship-name=A', '--address=Weg 1', '--postal-code=1010', '--city=Wien', '--country=Austria', '--currency=CHF');
same('an order by staff', ['AT', 'country', 'CHF', '19.00'], array_values(row('SELECT shipping_country_code, tax_treatment, currency, subtotal FROM orders ORDER BY id DESC LIMIT 1')));
check('price filter in the visitor\'s currency', $region($tourist, 'CH', 'CHF')->get('/search?q=lampe&price_to=16')->has('/product/lampe') && !$tourist->get('/search?q=lampe&price_to=15')->has('product-card'));
$boss->get('/admin/markets')->post('/admin/markets', ['countries' => ['AT' => ['rates' => [$rate => '120']]]]);
check('a wrong tax rate is refused', $boss->has('muss zwischen 0 und 100 liegen') && row("SELECT rate r FROM country_tax_rates WHERE country_code = 'AT'")['r'] === '20.00');
$helper = browser();
ok('admin:create', '--username=helfer', '--email=helfer@example.com', '--password=helfer-password', '--role=manager');
$helper->get('/admin/login')->post('/admin/login', ['username' => 'helfer', 'password' => 'helfer-password'])->follow();
same('managers can\'t change taxes and currencies', 302, $helper->get('/admin/markets')->status);
ok('setting:set', 'currency', 'USD');
same('another shop currency: the old rates are gone', 0, (int)row('SELECT COUNT(*) n FROM currencies')['n']);
ok('setting:set', 'currency', 'EUR');
ok('country:remove', 'FR');
ok('market:set', '--no-international');
same('switched off: everything as before', '20,00 €', $shown($region($tourist, 'CH')));

// ---------------------------------------------------- business customers
check('nothing of it in a new shop', !$guest->get('/register')->has('is_company') && !$boss->get('/admin')->has('/admin/customer-groups') && !$boss->has('/admin/quotes') && !$boss->get("/admin/products/$lamp/edit")->has('price_tier_price'));
foreach (['companies', 'groups', 'tier_prices', 'net_prices', 'minimums', 'quotes'] as $name) {
    ok('setting:set', "b2b_{$name}_enabled", '1');
}
$boss->get('/admin/customer-groups')->post('/admin/customer-groups', ['name' => 'Händler', 'discount_percent' => '10', 'shows_net' => '1', 'min_order_value' => '50'])->follow();
check('a new group', $boss->has('Händler') && $boss->has("10\u{A0}%"), $boss->body);
$boss->get('/admin/customer-groups')->post('/admin/customer-groups', ['name' => 'Händler', 'discount_percent' => '200']);
check('a group with mistakes', $boss->has('zwischen 0 und 100'));
$boss->post('/admin/customer-groups', ['name' => 'Händler', 'discount_percent' => '2']);
check('two groups with one name', $boss->has('gibt es schon'));
$group = (int)row('SELECT id FROM customer_groups')['id'];
same('managers look after groups and quotes, not after customers', [200, 200, 302], [$helper->get('/admin/customer-groups')->status, $helper->get('/admin/quotes')->status, $helper->get('/admin/customers')->status]);

// A company registers and has to wait
$firm = browser();
$person = ['first_name' => 'Mia', 'last_name' => 'Muster', 'email' => 'mia@example.com', 'password' => 'customer-password', 'terms' => '1', 'is_company' => '1'];
mails();
$firm->get('/register?lang=de')->post('/register', $person + ['company' => '', 'vat_id' => '12']);
check('a company needs its name and a real VAT ID', $firm->has('Namen der Firma') && $firm->has('prüfen Sie die USt-IdNr.') && $firm->has('value="12"'));
$firm->post('/register', $person + ['company' => 'Muster GmbH', 'vat_id' => 'at u 123.456-78', 'buyer_reference' => 'K-17'])->follow();
$mia = row("SELECT * FROM customers WHERE email = 'mia@example.com'");
same('registered, waiting', ['pending', 'Muster GmbH', 'ATU12345678', 'K-17'], [$mia['company_status'], $mia['company'], $mia['vat_id'], $mia['buyer_reference']]);
check('the shop is told', str_contains(mailTo('laden@example.com', 'Neues Firmenkonto: Muster GmbH')['HTML'], "/admin/customers/{$mia['id']}"));
check('staff see who is waiting', $boss->get('/admin/customers')->has('warten: 1') && $boss->get('/admin/customers?pending=1')->has('mia@example.com') && !$boss->has('lisa@example.com'));
$decide = function (array $fields) use ($boss, $mia): void {
    $boss->get("/admin/customers/{$mia['id']}")->post("/admin/customers/{$mia['id']}/company", $fields + form($boss, "/admin/customers/{$mia['id']}", 'company_status'))->follow();
};
$decide(['customer_group_id' => (string)$group]);
same('not approved yet: usual prices', '20,00 €', $shown($firm));
mails();
$decide(['company_status' => 'approved']);
check('approved by email', str_contains(mailTo('mia@example.com', 'freigegeben')['Text'], 'Muster GmbH'));
same('10 % off, without tax', '15,13 €', $shown($firm));
check('it says so', $firm->has('Zzgl. MwSt. und Versand'));
same('others pay the usual price', '20,00 €', $shown($guest));

// Tier prices, minimum quantity, packaging unit
$product = form($boss, "/admin/products/$lamp/edit", 'sku');
$boss->post("/admin/products/$lamp/edit", ['price_tier_group[0]' => (string)$group, 'price_tier_quantity[0]' => '10', 'price_tier_price[0]' => '11,90', 'price_tier_group[1]' => '', 'price_tier_quantity[1]' => '20', 'price_tier_price[1]' => '14', 'min_order_quantity' => '2', 'quantity_step' => '2'] + $product)->follow();
same('tier prices are stored without tax', [['10', '10.0000'], ['20', '11.7647']], array_map(fn ($r) => [(string)$r['min_quantity'], $r['price']], $pdo->query("SELECT min_quantity, price FROM product_tier_prices WHERE product_id = $lamp ORDER BY min_quantity")->fetchAll()));
$tiers = function (Browser $b): array {
    preg_match_all('~<td>ab (\d+)</td><td>([^<]+)<~', $b->get('/product/lampe?lang=de')->body, $m);
    return array_combine($m[1], array_map(fn ($price) => str_replace("\u{A0}", ' ', html_entity_decode($price)), $m[2]));
};
same('dealers see theirs', ['10' => '10,00 €'], array_map(strval(...), $tiers($firm)));
same('everybody sees the other', ['20' => '14,00 €'], $tiers($guest));
$firm->get('/product/lampe')->post('/cart/add', ['action' => 'add', 'product_id' => $lamp, 'quantity' => 1])->follow();
check('one piece becomes the minimum of two', $firm->has('nur in Schritten von 2, mindestens 2 Stück') && $firm->has('value="2"'), $firm->body);
check('too little for the group', $firm->has('Mindestbestellwert beträgt 50,00') && !$firm->has('/checkout"'));
check('and the checkout sends back', str_ends_with($firm->get('/checkout')->location(), '/cart'));
$firm->get('/cart')->post('/cart/update', ['action' => 'update', "quantity[$lamp:0]" => '99'])->follow();
check('99 pieces become 100', $firm->has('value="100"') || $firm->has('nur noch'), $firm->body);
$firm->get('/cart')->post('/cart/update', ['action' => 'update', "quantity[$lamp:0]" => '12'])->follow();
mails();
check('the cart without tax, which is added below', $firm->has('120,00') && $firm->has('Summe ohne MwSt.') && $firm->has('zzgl. MwSt. 19 %'), $firm->body);
$order = $checkout($firm, 'bank_transfer');
same('the order includes tax', ['142.80', '147.80', '23.60', '1', 'Muster GmbH', 'ATU12345678', 'K-17'], [$order['subtotal'], $order['total'], $order['tax_total'], (string)$order['shows_net'], $order['company'], $order['vat_id'], $order['buyer_reference']]);
check('the order page without tax', $firm->get("/order/{$order['order_number']}")->has('120,00') && $firm->has('Summe ohne MwSt.') && $firm->has('147,80'));
$mail = mailTo('mia@example.com', $order['order_number']);
check('the email too', str_contains($mail['HTML'], 'Summe ohne MwSt.') && str_contains($mail['HTML'], '120,00'));
$item = row("SELECT id FROM order_items WHERE order_id = {$order['id']}")['id'];
ok('order:items', $order['order_number'], "--quantity=$item=14");
same('changed by staff: still without cents lost', ['166.60'], [row("SELECT subtotal v FROM orders WHERE id = {$order['id']}")['v']]);

// E-invoices
/** The XML inside a PDF, as an object that answers questions in XPath */
$inside = function (string $pdf): DOMXPath {
    preg_match('~/Type /EmbeddedFile .*?/Length (\d+)>>\nstream\n~', $pdf, $m, PREG_OFFSET_CAPTURE);
    $xml = new DOMDocument();
    $xml->loadXML($m ? substr($pdf, $m[0][1] + strlen($m[0][0]), (int)$m[1][0]) : '<none/>');
    return new DOMXPath($xml);
};
/** Checks the sums of an e-invoice against each other and against the order, as the standard asks for */
$adds = function (string $name, DOMXPath $x, array $order): void {
    $sum = fn (string $path): string => number_format((float)$x->evaluate("sum($path)"), 2, '.', '');
    $one = fn (string $path): string => (string)$x->evaluate("string($path)");
    $head = '//ram:SpecifiedTradeSettlementHeaderMonetarySummation';
    $tax = '//ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax';
    $total = $one("$head/ram:GrandTotalAmount");
    same("$name: the total is that of the order", $order['total'], $total);
    same("$name: lines", $one("$head/ram:LineTotalAmount"), $sum('//ram:SpecifiedTradeSettlementLineMonetarySummation/ram:LineTotalAmount'));
    same("$name: lines - discount + shipping = net", $one("$head/ram:TaxBasisTotalAmount"), number_format((float)$one("$head/ram:LineTotalAmount") - (float)$one("$head/ram:AllowanceTotalAmount") + (float)$one("$head/ram:ChargeTotalAmount"), 2, '.', ''));
    same("$name: net per rate", $one("$head/ram:TaxBasisTotalAmount"), $sum("$tax/ram:BasisAmount"));
    same("$name: net + tax", $total, number_format((float)$one("$head/ram:TaxBasisTotalAmount") + (float)$sum("$tax/ram:CalculatedAmount"), 2, '.', ''));
    foreach ($x->query($tax) as $group) {
        $part = fn (string $tag): string => (string)$x->evaluate("string(ram:$tag)", $group);
        $is = "[ram:%s/ram:CategoryCode='{$part('CategoryCode')}' and ram:%s/ram:RateApplicablePercent='{$part('RateApplicablePercent')}']";
        $goods = (float)$sum('//ram:SpecifiedLineTradeSettlement' . sprintf($is, 'ApplicableTradeTax', 'ApplicableTradeTax') . '/ram:SpecifiedTradeSettlementLineMonetarySummation/ram:LineTotalAmount');
        $extra = fn (string $kind): float => (float)$sum('//ram:SpecifiedTradeAllowanceCharge' . sprintf($is, 'CategoryTradeTax', 'CategoryTradeTax') . "[ram:ChargeIndicator/udt:Indicator='$kind']/ram:ActualAmount");
        same("$name: {$part('CategoryCode')} {$part('RateApplicablePercent')} adds up", $part('BasisAmount'), number_format($goods - $extra('false') + $extra('true'), 2, '.', ''));
        check("$name: {$part('CategoryCode')} {$part('RateApplicablePercent')} tax", abs((float)$part('BasisAmount') * (float)$part('RateApplicablePercent') / 100 - (float)$part('CalculatedAmount')) < 0.03, $part('CalculatedAmount'));
    }
};
$pdo->exec("UPDATE products SET stock_quantity = 1000 WHERE id = $lamp");
$seller = ['einvoice_street' => 'Am Markt 1', 'einvoice_postal_code' => '12345', 'einvoice_city' => 'Musterstadt', 'einvoice_contact' => 'Max & Söhne', 'einvoice_phone' => '030 123456', 'vat_id' => 'DE123456789'];
ok('setting:set', 'einvoice_enabled', '1');
check('the settings say what is missing', $boss->get('/admin/settings')->has('Noch keine E-Rechnungen') && $boss->has('Telefonnummer (E-Rechnung), USt-IdNr., IBAN'), $boss->body);
$add($firm, $lamp, 12);
$order = $checkout($firm, 'bank_transfer');
check('until then the usual invoice', !str_contains($firm->get("/order/{$order['order_number']}/invoice")->body, '/EmbeddedFile'));
foreach ($seller + ['bank_iban' => 'DE89 3704 0044 0532 0130 00'] as $key => $text) {
    ok('setting:set', $key, $text);
}
check('now nothing is missing', !$boss->get('/admin/settings')->has('Noch keine E-Rechnungen'));
ok('coupon:create', '--code=FIRMA', '--type=percent', '--value=7');
$add($firm, $lamp, 14);
$firm->get('/cart')->post('/cart/coupon', ['action' => 'coupon', 'code' => 'FIRMA'])->follow();
$order = $checkout($firm, 'bank_transfer');
check('with a discount', (float)$order['discount_total'] > 0, $order);
$pdf = $firm->get("/order/{$order['order_number']}/invoice")->body;
check('the PDF is one for archives, with the data inside', str_starts_with($pdf, '%PDF-1.7') && str_contains($pdf, '/AFRelationship /Alternative') && str_contains($pdf, '<pdfaid:part>3<') && str_contains($pdf, 'acsp'));
$x = $inside($pdf);
$adds('e-invoice', $x, $order);
same('seller, buyer, account', ['DE123456789', 'Max & Söhne', 'Muster GmbH', 'ATU12345678', 'K-17', 'DE', 'DE89370400440532013000', '58', '19.00'], array_map(fn ($path) => (string)$x->evaluate("string($path)"),
    ["//ram:SellerTradeParty//ram:ID[@schemeID='VA']", '//ram:SellerTradeParty//ram:PersonName', '//ram:BuyerTradeParty/ram:Name', "//ram:BuyerTradeParty//ram:ID[@schemeID='VA']", '//ram:BuyerReference', '//ram:BuyerTradeParty//ram:CountryID', '//ram:IBANID', '//ram:SpecifiedTradeSettlementPaymentMeans/ram:TypeCode', '//ram:SpecifiedLineTradeSettlement//ram:RateApplicablePercent']));
check('no file of its own without a Leitweg-ID', $firm->get("/order/{$order['order_number']}/invoice.xml")->status === 404 && !$firm->get("/order/{$order['order_number']}")->has('invoice.xml'));
ok('customer:update', 'mia@example.com', '--reference=04011000-12345-34');
$add($firm, $lamp, 12);
mails();
$order = $checkout($firm, 'bank_transfer');
check('an authority gets the file', $firm->get("/order/{$order['order_number']}")->has('/invoice.xml') && $boss->get("/admin/orders/{$order['id']}")->has('/invoice.xml'));
$file = $firm->get("/order/{$order['order_number']}/invoice.xml");
check('as XML, and not for others', str_contains($file->headers, 'application/xml') && str_contains($file->body, 'xrechnung_3.0') && $guest->get("/order/{$order['order_number']}/invoice.xml")->status === 403);
$xml = new DOMDocument();
$xml->loadXML($file->body);
$adds('XRechnung', new DOMXPath($xml), $order);
same('by email as well', 2, count(mailTo('mia@example.com', $order['order_number'])['Attachments']));
$item = row("SELECT id FROM order_items WHERE order_id = {$order['id']}")['id'];
ok('order:items', $order['order_number'], "--quantity=$item=14");
$adds('after a change', $inside($firm->get("/order/{$order['order_number']}/invoice")->body), row("SELECT * FROM orders WHERE id = {$order['id']}"));
check('guests get the usual invoice', $add($guest, $lamp) === null && !str_contains($guest->get('/order/' . $checkout($guest, 'bank_transfer')['order_number'] . '/invoice')->body, '/EmbeddedFile'));
ok('customer:update', 'mia@example.com', '--reference=K-17');

// A company in another EU country with a checked VAT ID
ok('market:set', '--international');
ok('country:set', 'AT', "--rate=$rate=20");
$region($firm, 'AT');
$add($firm, $lamp, 12);
check('VAT ID not checked: tax of Austria', $firm->get('/cart')->has('MwSt. 20 %'), $firm->body);
$decide(['vat_id_checked' => '1']);
$order = $checkout($firm, 'bank_transfer', ['shipping_country' => 'AT']);
same('checked: free of tax', ['eu_company', '120.00', '0.00'], [$order['tax_treatment'], $order['subtotal'], $order['tax_total']]);
$pdf = $firm->get("/order/{$order['order_number']}/invoice")->body;
$x = $inside($pdf);
$adds('tax-free', $x, $order);
same('tax-free: the reason', ['K', 'VATEX-EU-IC', 'AT'], array_map(fn ($path) => (string)$x->evaluate("string($path)"), ['//ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax/ram:CategoryCode', '//ram:ExemptionReasonCode', '//ram:ShipToTradeParty//ram:CountryID']));
$region($firm, 'DE');
$firm->get('/account/profile')->post('/account/company', ['company' => 'Muster GmbH', 'vat_id' => 'ATU99999999', 'buyer_reference' => '']);
same('another VAT ID has to be approved again', ['pending', null], array_values(row("SELECT company_status, vat_id_checked_at FROM customers WHERE id = {$mia['id']}")));
ok('customer:update', 'mia@example.com', '--company-status=approved', '--vat-id=ATU12345678', '--vat-checked');

// Quotes
check('a private customer can\'t ask for one', $lisa->get('/login')->post('/login', ['email' => 'lisa@example.com', 'password' => 'customer-password']) && $add($lisa, $lamp, 2) === null && !$lisa->get('/cart')->has('/cart/quote'));
$add($firm, $lamp, 30);
mails();
$firm->get('/cart')->post('/cart/quote', ['message' => 'Was kosten 30 <b>Stück</b>?'])->follow();
$quote = row('SELECT * FROM quotes ORDER BY id DESC LIMIT 1');
check('asked for a quote', $firm->has('Q-0000' . $quote['id']) && $firm->has('Angefragt') && !$firm->has('<b>Stück'), $firm->body);
check('the shop is told', str_contains(mailTo('laden@example.com', 'Angebotsanfrage')['HTML'], "/admin/quotes/{$quote['id']}"));
$firm->get("/account/quotes/{$quote['id']}")->post("/account/quotes/{$quote['id']}", ['action' => 'accept'])->follow();
check('can\'t be ordered before there is a price', $firm->has('nicht mehr bestellt werden'));
$line = row("SELECT id FROM quote_items WHERE quote_id = {$quote['id']}")['id'];
$helper->get("/admin/quotes/{$quote['id']}")->post("/admin/quotes/{$quote['id']}", ['action' => 'send', "price[$line]" => 'viel', 'valid_until' => '2001-01-01']);
check('an offer with mistakes', $helper->has('Preis für Lampe') && $helper->has('nicht in der Vergangenheit'), $helper->body);
mails();
$helper->get("/admin/quotes/{$quote['id']}")->post("/admin/quotes/{$quote['id']}", ['action' => 'send', "price[$line]" => '8,40', 'valid_until' => date('Y-m-d', time() + 864000), 'answer' => 'Gern!'])->follow();
$mail = mailTo('mia@example.com', 'Unser Angebot');
check('the customer is told', str_contains($mail['HTML'], "/account/quotes/{$quote['id']}") && str_contains($mail['Text'], 'Gern!') && str_contains($mail['Text'], 'Gültig bis'));
check('nobody else sees it', str_ends_with($lisa->get("/account/quotes/{$quote['id']}")->location(), '/account/quotes'));
check('the customer sees the price', $firm->get("/account/quotes/{$quote['id']}")->has('8,40'));
$firm->post("/account/quotes/{$quote['id']}", ['action' => 'accept'])->follow();
check('straight to the checkout', $firm->has('252,00') && $firm->has('name="payment_method"'), $firm->body);
check('a coupon doesn\'t go with it, quantities are fixed', !$firm->get('/cart')->has('couponCode') && !$firm->has('name="quantity['));
$order = $checkout($firm, 'bank_transfer');
same('ordered at the offered price', ['299.88', 'accepted', (string)$order['id']], [$order['subtotal'], ...array_map(strval(...), array_values(row("SELECT status, order_id FROM quotes WHERE id = {$quote['id']}")))]);
$firm->get('/account/quotes')->post("/account/quotes/{$quote['id']}", ['action' => 'accept'])->follow();
check('only once', $firm->has('nicht mehr bestellt werden'));
ok('order:items', $order['order_number'], '--quantity=' . row("SELECT id FROM order_items WHERE order_id = {$order['id']}")['id'] . '=20');
same('fewer pieces keep the offered price', '199.92', row("SELECT subtotal v FROM orders WHERE id = {$order['id']}")['v']);
$add($firm, $lamp, 30);
$firm->get('/cart')->post('/cart/quote', [])->follow();
$id = (int)row('SELECT MAX(id) id FROM quotes')['id'];
ok('quote:offer', "Q-0000$id", '--price=' . row("SELECT id FROM quote_items WHERE quote_id = $id")['id'] . '=5');
$pdo->exec("UPDATE quotes SET valid_until = CURDATE() - INTERVAL 1 DAY WHERE id = $id");
check('expired', $firm->get("/account/quotes/$id")->has('Abgelaufen') && !$firm->has('value="accept"'));
ok('quote:reject', (string)$id, '--answer=Leider nein');
same('refused', 'rejected', ok('quote:show', (string)$id)['status']);
// What is stored about a company belongs to its data
$data = json_decode($boss->get("/admin/customers/{$mia['id']}/export")->body, true);
same('the export has it', ['Muster GmbH', 2], [$data['profile']['company'], count($data['quotes'])]);
ok('customer:delete', 'mia@example.com', '--yes');
same('deleting a customer', ['0', null, null], array_map(fn ($v) => $v === null ? null : (string)$v, [row('SELECT COUNT(*) n FROM quotes')['n'], ...array_values(row("SELECT company, vat_id FROM orders WHERE id = {$order['id']}"))]));
foreach (['companies', 'groups', 'tier_prices', 'net_prices', 'minimums', 'quotes'] as $name) {
    ok('setting:set', "b2b_{$name}_enabled", '0');
}
ok('market:set', '--no-international');
check('all switched off again', $tiers($guest) === [] && $shown($guest) === '20,00 €');

// ---------------------------------------------------------- license keys
check('no license keys in a new shop', !$boss->get('/admin')->has('/admin/license-keys') && !$boss->get("/admin/products/$lamp/edit")->has('license_mode'));
ok('setting:set', 'license_keys_enabled', '1');
$fields = ['name' => 'Programm', 'sku' => 'PROG', 'price_input' => '11,90', 'price_entry_mode' => 'gross', 'tax_rate_id' => (string)$rate, 'status' => 'active', 'is_digital' => '1', 'license_mode' => 'pool', 'license_keys' => "KEY-1\n KEY-2 \n\nKEY-1", 'options_json' => '[]'];
$boss->get('/admin/products/create')->post('/admin/products/create', $fields)->follow();
$program = (int)(row("SELECT id FROM products WHERE sku = 'PROG'")['id'] ?? 0);
same('keys are entered together with the product', ['KEY-1', 'KEY-2'], array_column(ok('license:list', 'PROG'), 'license_key'));
check('it can be sold without a file', !$boss->has('noch keine Datei') && $guest->get('/product/programm')->has('max="2"'), $guest->body);
check('managers may look after them', $helper->get("/admin/license-keys/$program")->has('KEY-2') && $helper->get('/admin/license-keys')->has('Programm'));
$buyer = browser();
$add($buyer, $program, 2);
mails();
$order = $checkout($buyer, 'bank_transfer', ['download_consent' => '1']);
check('no key before it is paid', $buyer->get("/order/{$order['order_number']}")->has('sobald') && !$buyer->has('KEY-1'), $buyer->body);
check('but both are taken', $guest->get('/product/programm')->has('Nicht auf Lager') && !$guest->has('max="2"'), $guest->body);
ok('order:update', $order['order_number'], '--payment-status=paid');
$found = array_values(array_filter(mails(), fn ($m) => str_contains($m['Subject'], 'Downloads')));
check('paid: the keys come by email', count($found) === 1 && str_contains($found[0]['Text'], 'KEY-1') && str_contains($found[0]['Text'], 'KEY-2'), $found);
check('and on the page of the order', $buyer->get("/order/{$order['order_number']}")->has('KEY-1') && $buyer->has('KEY-2') && $boss->get("/admin/orders/{$order['id']}")->has('KEY-2'));
$token = row("SELECT download_token t FROM orders WHERE id = {$order['id']}")['t'];
check('and behind the link in the email', $guest->get("/download/$token")->has('KEY-1'));
fails('verkauft', 'license:delete', (string)row("SELECT id FROM product_license_keys WHERE license_key = 'KEY-1'")['id'], '--yes');
// Staff add a piece, but there is no key left
ok('order:items', $order['order_number'], '--quantity=' . row("SELECT id FROM order_items WHERE order_id = {$order['id']}")['id'] . '=3');
check('a missing key is said everywhere', $boss->get('/admin')->has('Offen: Lizenzschlüssel') && $boss->get('/admin/license-keys')->has($order['order_number']) && $buyer->get("/order/{$order['order_number']}")->has('fehlen noch Lizenzschlüssel: 1'), $boss->body);
mails();
$boss->get("/admin/license-keys/$program")->post("/admin/license-keys/$program", ['license_keys' => "KEY-2\nKEY-3\nKEY-4"])->follow();
$found = mails();
check('a new key goes to whoever waits for it', $boss->has('2 neue Schlüssel') && count($found) === 1 && str_contains($found[0]['Text'], 'KEY-3') && !str_contains($found[0]['Text'], 'KEY-4'), $found);
ok('order:cancel', $order['order_number'], '--yes');
check('cancelled: hidden, but never sold again', !$buyer->get("/order/{$order['order_number']}")->has('KEY-1') && $guest->get('/product/programm')->has('max="1"'), $buyer->body);
ok('license:delete', (string)row("SELECT id FROM product_license_keys WHERE license_key = 'KEY-4'")['id'], '--yes');
ok('product:update', 'PROG', '--license=generated');
$add($buyer, $program, 3);
$order = $checkout($buyer, 'bank_transfer', ['download_consent' => '1']);
ok('order:update', $order['order_number'], '--payment-status=paid');
preg_match_all('~<code[^>]*>([A-Z2-9]{5}(?:-[A-Z2-9]{5}){3})</code>~', $buyer->get("/order/{$order['order_number']}")->body, $m);
same('made up by the shop: three different ones', 3, count(array_unique($m[1])));
// Staff make the key with a program of their own, after the order
ok('product:update', 'PROG', '--license=manual');
ok('file:add', 'PROG', $shop . '/VERSION');
check('the product page says that the key comes later', $guest->get('/product/programm')->has('Den Lizenzschlüssel schicken wir'));
$add($buyer, $program, 2);
$late = $checkout($buyer, 'bank_transfer', ['download_consent' => '1']);
$lateItem = (string)row("SELECT id FROM order_items WHERE order_id = {$late['id']}")['id'];
$keyPath = "/admin/orders/{$late['id']}/license-keys";
$boss->get("/admin/orders/{$late['id']}")->post($keyPath, ['item_id' => $lateItem, 'license_keys' => 'X'])->follow();
check('not before it is paid', $boss->has('Downloads dieser Bestellung') && (int)row('SELECT COUNT(*) n FROM product_license_keys WHERE license_key = "X"')['n'] === 0, $boss->body);
mails();
ok('order:update', $late['order_number'], '--payment-status=paid');
$found = array_values(array_filter(mails(), fn ($m) => str_contains($m['Subject'], 'Downloads')));
check('paid: download at once, the key follows', count($found) === 1 && str_contains($found[0]['Text'], 'VERSION') && str_contains($found[0]['Text'], 'fehlen noch Lizenzschlüssel: 2'), $found);
$buyer->get("/order/{$late['order_number']}");
check('the customer sees file and note', $buyer->has('VERSION') && $buyer->has('fehlen noch Lizenzschlüssel: 2'), $buyer->body);
preg_match('~/download/[0-9a-f]+/\d+/\d+~', $buyer->body, $m2);
same('and the file can be downloaded', trim(file_get_contents("$shop/VERSION")), trim($buyer->get($m2[0] ?? '/x')->body));
check('the order waits in the back office', $helper->get('/admin')->has('Offen: Lizenzschlüssel') && $helper->get('/admin/license-keys')->has("/admin/orders/{$late['id']}\""));
$helper->get("/admin/orders/{$late['id']}")->post($keyPath, ['item_id' => $lateItem, 'license_keys' => "A\nB\nC"])->follow();
check('not more than were bought', $helper->has('nicht mehr, als fehlen: 2'));
$helper->post($keyPath, ['item_id' => $lateItem, 'license_keys' => "EIGEN-1\nKEY-1"])->follow();
check('none that somebody has already, and then not the others either', $helper->has('schon an einen Kunden vergeben: KEY-1') && (int)row('SELECT COUNT(*) n FROM product_license_keys WHERE license_key = "EIGEN-1"')['n'] === 0, $helper->body);
mails();
$helper->post($keyPath, ['item_id' => $lateItem, 'license_keys' => ' EIGEN-1 '])->follow();
$mail = mailTo($found[0]['To'][0]['Address'] ?? '', 'Ihr Lizenzschlüssel zur Bestellung ' . $late['order_number']);
check('a manager sends one', $helper->has('an den Kunden geschickt') && str_contains($mail['Text'], 'EIGEN-1') && str_contains($mail['Text'], 'fehlen noch Lizenzschlüssel: 1') && str_contains($mail['HTML'], '/download/'), $mail);
same('the command line too', [$late['order_number']], array_values(ok('license:waiting')));
ok('license:send', $late['order_number'], '--key=EIGEN-2');
check('the customer sees both, nothing is open', $buyer->get("/order/{$late['order_number']}")->has('EIGEN-1') && $buyer->has('EIGEN-2') && !$buyer->has('fehlen noch') && ok('license:waiting') === []);
fails('lacks no license keys', 'license:send', $late['order_number'], '--key=EIGEN-3');
ok('product:delete', 'PROG', '--yes');
check('the customer keeps them when the product is deleted', $buyer->get("/order/{$late['order_number']}")->has('EIGEN-1') && $buyer->has('EIGEN-2'), $buyer->body);

// ------------------------------------------------------------ newsletter
check('no newsletter in a new shop', !$guest->get('/')->has('newsletter_email') && !$boss->get('/admin')->has('/admin/newsletter'));
ok('setting:set', 'newsletter_enabled', '1');
$sub = browser();
mails();
check('the box for the consent is empty', $sub->get('/?lang=de')->has('id="newsletter_footer" name="newsletter_consent" value="1" required>'));
$sub->post('/newsletter', ['email' => 'nele@example.com']);
check('nothing without the consent', $sub->has('setzen Sie das Häkchen') && mails() === [] && (int)row('SELECT COUNT(*) n FROM newsletter_subscribers')['n'] === 0);
$sub->get('/?lang=de')->post('/newsletter', ['email' => 'Nele@example.com', 'newsletter_consent' => '1']);
check('subscribed: look into your inbox', $sub->has('sehen Sie in Ihr Postfach'), $sub->body);
$mail = mailTo('nele@example.com', 'Bitte bestätigen');
preg_match('~/newsletter/([0-9a-f]{32})~', $mail['HTML'], $m);
$link = $m[0] ?? '/x';
check('opening the link does nothing yet', $sub->get($link)->has('Ja, abonnieren') && row('SELECT confirmed_at c FROM newsletter_subscribers')['c'] === null);
check('wrong address', $sub->get('/')->post('/newsletter', ['email' => 'nele'])->has('gültige E-Mail'));
check('needs the form of the page', $sub->post('/newsletter', ['email' => 'x@example.com', 'csrf_token' => 'x'])->status === 403);
$boss->get('/admin/newsletter')->post('/admin/newsletter', ['subject' => 'Erster', 'content' => '<p>Hallo <a href="/shop">Laden</a></p>', 'action' => 'send'])->follow();
check('nobody gets one without confirming', $boss->has('0 E-Mails warten') || $boss->has('an 0 Adressen'), $boss->body);
check('confirmed', $sub->get($link)->post($link, ['action' => 'confirm'])->has('Sie sind angemeldet') && $boss->get('/admin/newsletter')->has('Abonnenten: 1'));
mails();
$sub->get('/')->post('/newsletter', ['email' => 'nele@example.com', 'newsletter_consent' => '1']);
check('a second time: the same answer, no email', $sub->has('sehen Sie in Ihr Postfach') && mails() === []);
same('only managers and above', [200, 302], [$helper->get('/admin/newsletter')->status, browser()->get('/admin/newsletter')->status]);
$helper->get('/admin/newsletter')->post('/admin/newsletter', ['subject' => '', 'content' => '<p></p>']);
check('with mistakes', $helper->has('Betreff mit höchstens') && $helper->has('geben Sie einen Text ein'));
$boss->get('/admin/newsletter')->post('/admin/newsletter', ['subject' => 'Frühling & mehr', 'content' => '<p>Neu: <a href="/shop">Laden</a></p>', 'action' => 'test'])->follow();
$mail = mailTo('boss@example.com', 'Frühling & mehr');
check('a test only to me', $boss->has('an boss@example.com gesendet') && (int)row('SELECT COUNT(*) n FROM mail_queue')['n'] === 0);
$id = (string)row('SELECT MAX(id) id FROM newsletters')['id'];
same('only for English readers: nobody', 0, (function () use ($id) { ok('newsletter:update', $id, '--language=en'); return (int)row("SELECT COUNT(*) n FROM newsletter_subscribers WHERE language = 'en'")['n']; })());
ok('newsletter:update', $id, '--language=');
$boss->get("/admin/newsletter?edit=$id")->post('/admin/newsletter', ['id' => $id, 'seen' => '', 'subject' => 'Frühling & mehr', 'content' => '<p>Neu: <a href="/shop">Laden</a></p>', 'action' => 'send'])->follow();
fails('schon gesendet', 'newsletter:send', $id, '--yes');
same('sent', ['sent' => 1, 'failed' => 0, 'waiting' => 0], ok('cron:mails'));
$mail = mailTo('nele@example.com', 'Frühling & mehr');
check('with full links and the way out', str_contains($mail['HTML'], $base . '/shop"') && str_contains($mail['HTML'], $base . $link), $mail['HTML']);
$headers = mailApi("/message/{$mail['ID']}/headers");
same('and a button for mail programs', ["<$base$link>", 'List-Unsubscribe=One-Click'], [$headers['List-Unsubscribe'][0] ?? '', $headers['List-Unsubscribe-Post'][0] ?? '']);
check('which works without a visit', browser()->send($link, 'List-Unsubscribe=One-Click')->has('Sie sind abgemeldet') && (int)row('SELECT COUNT(*) n FROM newsletter_subscribers')['n'] === 0);
check('twice does no harm', browser()->get($link)->has('gilt nicht mehr'));
$pdo->exec("INSERT INTO newsletter_subscribers (shop_id, email, token, created_at) VALUES (1, 'alt@example.com', REPEAT('a', 32), NOW() - INTERVAL 8 DAY)");
same('who never confirms is forgotten', 1, ok('cron:gdpr')['newsletter_addresses_deleted']);
// In the customer's account
$account = fn (string $email) => row("SELECT confirmed_at IS NOT NULL AS is_on FROM newsletter_subscribers WHERE email = '$email'")['is_on'] ?? null;
$join = function (string $name, array $more = []): object {
    $new = browser()->get('/register?lang=de');
    return $new->post('/register', ['first_name' => $name, 'last_name' => 'Test', 'email' => strtolower($name) . '@example.com', 'password' => 'long-password', 'terms' => '1'] + $more)->follow();
};
check('registering: may be ticked, but need not be', browser()->get('/register')->has('id="newsletter_register" name="newsletter_consent" value="1" >'));
mails();
$olga = $join('Olga');
same('without the tick there is no newsletter', null, $account('olga@example.com'));
check('the account shows it', $olga->get('/account/profile')->has('Sie erhalten den Newsletter nicht'));
$olga->post('/account/newsletter', ['action' => 'subscribe'])->follow();
check('the account wants the consent too', $olga->has('setzen Sie das Häkchen') && $account('olga@example.com') === null);
$paul = $join('Paul', ['newsletter_consent' => '1']);
same('with the tick it still has to be confirmed', 0, (int)$account('paul@example.com'));
$subjects = array_map(fn ($mail) => explode(' ', $mail['Subject'])[0], array_filter(mails(), fn ($mail) => $mail['To'][0]['Address'] === 'paul@example.com'));
sort($subjects);
same('with an email of its own', ['Bitte', 'Willkommen'], $subjects);
$m = ['/newsletter/' . row("SELECT token FROM newsletter_subscribers WHERE email = 'paul@example.com'")['token']];
check('which the account says', $paul->get('/account/profile')->has('erst, wenn Sie den Link darin bestätigen'));
ok('setting:set', 'newsletter_enabled', '0');
check('switched off: nowhere to subscribe', !$paul->get('/account/profile')->has('newsletter_consent') && !browser()->get('/register')->has('newsletter_consent') && !browser()->get('/')->has('newsletter_consent'));
check('nor to confirm', browser()->get($m[0] . '?lang=de')->has('Zurzeit gibt es keinen Newsletter') && browser()->post($m[0] . '?lang=de', ['action' => 'confirm'])->has('Zurzeit gibt es keinen Newsletter') && (int)$account('paul@example.com') === 0);
$olga->get('/account/profile')->post('/account/newsletter', ['action' => 'subscribe', 'newsletter_consent' => '1']);
same('nor with a form from before', null, $account('olga@example.com'));
ok('setting:set', 'newsletter_enabled', '1');
browser()->post($m[0], ['action' => 'confirm']);
check('confirmed in the account', (int)$account('paul@example.com') === 1 && $paul->get('/account/profile')->has('Sie erhalten den Newsletter an paul@example.com'));
// A template without the link for leaving, and a pause
$pdo->exec("CREATE TABLE template_copy AS SELECT * FROM email_templates WHERE template_key = 'newsletter'");
$pdo->exec("UPDATE email_templates SET body_html = '{{newsletter_content}}' WHERE template_key = 'newsletter'");
$id = (string)ok('newsletter:create', '--subject=Sommer', '--content=<p>Warm</p>')['id'];
ok('newsletter:send', $id, '--yes');
ok('setting:set', 'newsletter_enabled', '0');
mails();
same('switched off: what is waiting stays where it is', ['sent' => 0, 'failed' => 0, 'waiting' => 0], ok('cron:mails'));
ok('setting:set', 'newsletter_enabled', '1');
same('and goes out afterwards', 1, ok('cron:mails')['sent']);
$mail = mailTo('paul@example.com', 'Sommer');
check('the link for leaving is there even if the template has none', str_contains($mail['HTML'], $base . $m[0]) && str_contains($mail['HTML'], 'Abmelden'), $mail['HTML']);
$pdo->exec("UPDATE email_templates t JOIN template_copy c ON c.template_key = t.template_key AND c.language = t.language SET t.body_html = c.body_html");
$pdo->exec('DROP TABLE template_copy');
// A new email address takes the newsletter along
$paul->get('/account/profile')->post('/account/email', ['email' => 'paul.neu@example.com', 'current_password' => 'long-password']);
preg_match('~/account/email/confirm\?token=(\w+)~', mailTo('paul.neu@example.com', 'E-Mail-Adresse')['Text'], $c);
browser()->get($c[0])->post('/account/email/confirm', ['token' => $c[1]]);
same('a new address takes it along', [null, 1], [$account('paul@example.com'), (int)$account('paul.neu@example.com')]);
// Leaving: with the link from the email, and in the account even if it is switched off meanwhile
check('the link from the email leads to the button', browser()->get($m[0] . '?lang=de')->has('>Abmelden</button>'));
ok('setting:set', 'newsletter_enabled', '0');
check('and works while it is switched off', browser()->post($m[0] . '?lang=de', ['action' => 'leave'])->has('Sie sind abgemeldet') && $account('paul.neu@example.com') === null);
ok('setting:set', 'newsletter_enabled', '1');
$pdo->exec("INSERT INTO newsletter_subscribers (shop_id, email, token, confirmed_at) VALUES (1, 'olga@example.com', REPEAT('d', 32), NOW())");
$olga->get('/account/profile')->post('/account/newsletter', ['action' => 'leave'])->follow();
check('left in the account', $olga->has('Sie sind abgemeldet') && $olga->has('Sie erhalten den Newsletter nicht') && $account('olga@example.com') === null);
same('not without signing in', 302, browser()->get('/login')->post('/account/newsletter', ['action' => 'leave'])->status);
ok('setting:set', 'newsletter_enabled', '0');
ok('setting:set', 'license_keys_enabled', '0');

// ------------------------------------------------------------- error log
$logFile = "$shop/storage/logs/errors.log";
ok('error:clear', '--yes');
check('no errors: nothing on the dashboard', !$boss->get('/admin')->has('Offen: Fehlerprotokoll') && $boss->get('/admin/error-log')->has('Keine Fehler vermerkt'));
same('not for managers', [302, 302], [$helper->get('/admin/error-log')->status, $helper->get('/admin/error-log/download')->status]);
$pdo->exec('RENAME TABLE contact_messages TO contact_messages_away');
$victim = ['name' => 'Hannelore Geheimrat', 'email' => 'hannelore@example.net', 'subject' => 'Meine Kündigung', 'message' => 'Bitte an DE02 1203 0000 0000 2020 51 überweisen'];
same('a real failure', 500, $guest->get('/contact')->post('/contact?ref=hannelore', $victim)->status);
$pdo->exec('RENAME TABLE contact_messages_away TO contact_messages');
$stored = (string)file_get_contents($logFile);
check('is noted with its place', str_contains($stored, 'contact_messages') && str_contains($stored, 'POST /contact"') && preg_match('~"place":"src/[^"]+:\d+"~', $stored), $stored);
check('without anything about the person', !preg_match('/Hannelore|Geheimrat|example\.net|Kündigung|1203|127\.0\.0\.1|ref=/i', $stored), $stored);
check('nor in the log of the web server', !preg_match('/Hannelore|Geheimrat|example\.net|Kündigung|1203/i', (string)file_get_contents("$tmp/php.log")));
check('shown to the Super Admin', $boss->get('/admin')->has('Offen: Fehlerprotokoll') && $boss->get('/admin/error-log')->has('contact_messages') && $boss->has('mailto:?subject='));
$file = $boss->get('/admin/error-log/download');
check('the file to send', str_contains($file->headers, 'shoprex-errors-') && str_contains($file->body, 'POST /contact') && str_contains($file->body, 'PHP: ' . PHP_VERSION) && str_contains($file->body, 'Stripe: test key'), $file->body);
check('without credentials, addresses and the name of the shop', !preg_match('/sk_test_local|boss|laden@|Müller|Musterbank|127\.0\.0\.1|@example/i', $file->body), $file->body);
ok('error:report', "--output=$tmp/report.txt");
check('the same on the command line', str_contains((string)file_get_contents("$tmp/report.txt"), 'POST /contact') && count(ok('error:list')) === 1);
// Every kind of personal data, directly
$script = <<<'PHP'
require $argv[1] . '/src/Support/ErrorLog.php'; require $argv[1] . '/src/Payment/HttpClient.php';
$_POST = ['a' => ['b' => 'Anna Muster'], 'city' => 'Bonn'];
$clean = ShopRex\Support\ErrorLog::clean(...);
$reason = (new ReflectionMethod(ShopRex\Payment\HttpClient::class, 'reason'));
$personal = (new ReflectionMethod(ShopRex\Payment\HttpClient::class, 'personal'));
$reason->setAccessible(true); $personal->setAccessible(true);
echo json_encode([
    $clean("Duplicate entry 'o'neil@example.com' for key 'email'"), $clean("Incorrect string value: 'Zoë' for column 'city' at row 1"), $clean("Access denied for user 'shop_7'@'localhost' (using password: YES)"),
    $clean('Mail to <eva.k@example.com> from 192.168.1.20 and 2001:db8::1:2:3'), $clean('IBAN DE02120300000000202051, GB82 WEST 1234 5698 7654 32, card 4242 4242 4242 4242'),
    $clean('Key sk_live_abc123, Authorization: Bearer abcdef123456, password=hunter22x'), $clean('Order SR20270102-18C3AA, /v1/checkout/sessions/cs_test_a1b2c3d4e5f6g7h8i9, call +49 228 1234567'),
    $clean('anna muster lives in Bonn'), $clean('Unknown column 'x.license_mode' in src/Models/Cart.php:417, HTTP 400, 2027-01-02 12:30:45'),
    $clean($reason->invoke(null, ['error' => ['type' => 'invalid_request_error', 'code' => 'parameter_invalid', 'param' => 'customer_email', 'message' => 'Kurt Klein is no address']]), $personal->invoke(null, 'customer_email=Kurt+Klein&mode=payment')),
    $clean($reason->invoke(null, ['name' => 'UNPROCESSABLE_ENTITY', 'message' => 'Failed', 'details' => [['field' => '/purchase_units', 'value' => 'Kurt Klein', 'issue' => 'CURRENCY_NOT_SUPPORTED']]])),
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
PHP;
$script = str_replace("'Unknown column 'x.license_mode' in", "'Unknown column x.license_mode in", $script);
same('personal data and keys are taken out, the rest stays', [
    "Duplicate entry '[value]' for key 'email'", "Incorrect string value: '[value]' for column 'city' at row 1", "Access denied for user '[user]' (using password: YES)",
    'Mail to <[email]> from [ip] and [ip]', 'IBAN [bank account], [bank account], card [number]',
    'Key [key], Authorization: Bearer [secret], password [secret]', 'Order [number], /v1/checkout/sessions/[id], call [phone]',
    '[input] lives in [input]', 'Unknown column x.license_mode in src/Models/Cart.php:417, HTTP 400, 2027-01-02 12:30:45',
    'type=invalid_request_error, code=parameter_invalid, param=customer_email, message=[input] is no address',
    'name=UNPROCESSABLE_ENTITY, message=Failed, issue={"field":"/purchase_units","issue":"CURRENCY_NOT_SUPPORTED"}',
], json_decode((string)shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($script) . ' -- ' . escapeshellarg($shop) . ' 2>&1'), true));
// Old entries go, and what is left can be cleared
file_put_contents($logFile, json_encode(['time' => date('Y-m-d H:i:s', time() - 31 * 86400), 'version' => '4.03', 'page' => 'GET /', 'message' => 'old', 'place' => 'x:1', 'trace' => []]) . "\n" . $stored);
same('after 30 days they are deleted', 1, ok('cron:gdpr')['errors_deleted_from_log']);
$boss->get('/admin/error-log')->post('/admin/error-log', [])->follow();
check('cleared', $boss->has('Das Fehlerprotokoll ist leer') && file_get_contents($logFile) === '');

$log = array_filter(explode("\n", (string)@file_get_contents("$tmp/php.log")), fn ($line) => $line !== '' && !preg_match('/needs a look|contact_messages/', $line));
same('no PHP errors logged', [], array_values($log));

echo "\n$passed checks passed, " . count($failed) . " failed.\n";
exit($failed ? 1 : 0);
