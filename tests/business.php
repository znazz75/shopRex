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

$log = array_filter(explode("\n", (string)@file_get_contents("$tmp/php.log")), fn ($line) => $line !== '' && !str_contains($line, 'needs a look'));
same('no PHP errors logged', [], array_values($log));

echo "\n$passed checks passed, " . count($failed) . " failed.\n";
exit($failed ? 1 : 0);
