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
$address = ['shipping_name' => 'Anna Zwei', 'shipping_address1' => 'Weg 1', 'shipping_city' => 'Ulm', 'shipping_postal_code' => '12345', 'shipping_country' => 'Deutschland', 'shipping_method_id' => $parcel];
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

$log = array_filter(explode("\n", (string)@file_get_contents("$tmp/php.log")), fn ($line) => $line !== '' && !str_contains($line, 'needs a look'));
same('no PHP errors logged', [], array_values($log));

echo "\n$passed checks passed, " . count($failed) . " failed.\n";
exit($failed ? 1 : 0);
