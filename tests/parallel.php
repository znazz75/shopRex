<?php
/**
 * End-to-end test over HTTP of what happens when several people do something
 * at the same time, or one person does it twice: staff with the same page
 * open, customers paying while their order is changed, double clicks, a daily
 * job started twice.
 *
 *   SHOPREX_TEST_DB_USER=... SHOPREX_TEST_DB_PASS=... php tests/parallel.php
 *
 * Works like web.php and can run at the same time.
 */
require __DIR__ . '/http.php';

foreach (['default_language' => 'de', 'shop_name' => 'Müller & Söhne, "Laden"', 'shop_email' => 'laden@example.com', 'paypal_client_id' => 'c', 'paypal_client_secret' => 's', 'stripe_secret_key' => 'sk_test_local', 'bank_name' => 'Musterbank'] as $key => $value) {
    ok('setting:set', $key, $value);
}

// PHP's own server answers one request at a time, so there are four of them
$ports = [$shopPort];
while (count($ports) < 4) {
    $shopServer($ports[] = freePort(), $sendmail);
}

/**
 * Sends the prepared requests at the same moment. To force the unlucky order,
 * $lock (a SELECT ... FOR UPDATE) holds rows until all of them have got there.
 *
 * @param \CurlHandle[] $requests Requests from Browser::prepare()
 * @param string|null   $lock     SQL that holds back all requests until they have arrived, null for none
 * @return int[] Status of each answer
 */
function atOnce(array $requests, ?string $lock = null): array
{
    global $pdo, $ports;
    // Hold the lock, so that all requests get stuck at the same place.
    if ($lock) {
        $pdo->beginTransaction();
        $pdo->query($lock)->fetchAll();
    }
    // curl_multi sends several requests at once. They go to different servers, because PHP's
    // built-in one answers only one at a time.
    $multi = curl_multi_init();
    foreach ($requests as $i => $request) {
        curl_setopt_array($request, [CURLOPT_FRESH_CONNECT => true, CURLOPT_CONNECT_TO => ["127.0.0.1:{$ports[0]}:127.0.0.1:{$ports[$i % 4]}"]]);
        curl_multi_add_handle($multi, $request);
    }
    // Let go after 0.6 seconds. By then all requests have arrived and are waiting.
    $release = microtime(true) + 0.6;
    do {
        curl_multi_exec($multi, $running);
        curl_multi_select($multi, 0.02);
        if ($pdo->inTransaction() && microtime(true) > $release) {
            $pdo->commit();
        }
    } while ($running || $pdo->inTransaction());
    // Return the status codes, and prepare the requests to be used again.
    return array_map(function ($request) use ($multi) {
        curl_multi_remove_handle($multi, $request);
        curl_setopt($request, CURLOPT_CONNECT_TO, []);
        return curl_getinfo($request, CURLINFO_RESPONSE_CODE);
    }, $requests);
}

/**
 * A double click: the same form of the same browser, twice at the same moment.
 *
 * @param Browser              $browser The browser to use
 * @param string               $path    Path of the page
 * @param array<string, mixed> $data    Form fields with their values
 * @return int[]
 */
function twice(Browser $browser, string $path, array $data): array
{
    $clicks = [];
    for ($i = 0; $i < 2; $i++) {
        $clicks[] = $click = curl_init($GLOBALS['base'] . $path);
        curl_setopt_array($click, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIE => $browser->session(), CURLOPT_POSTFIELDS => http_build_query($data), CURLOPT_TIMEOUT => 30]);
    }
    return atOnce($clicks);
}

/**
 * Opens a page and returns what the browser would send with the form that has this field, hidden ones included.
 *
 * @param Browser $browser The browser to use
 * @param string  $path    Path of the page
 * @param string  $field   Name of a field of the form
 * @return array<string, string>
 */
function form(Browser $browser, string $path, string $field): array
{
    // Look for the form that contains the field and go through all its fields.
    $document = new DOMDocument();
    @$document->loadHTML('<?xml encoding="utf-8">' . $browser->get($path)->body);
    $data = [];
    foreach ((new DOMXPath($document))->query("(//form[.//*[@name='$field']])[1]//*[@name]") as $element) {
        // A browser leaves out files, buttons and boxes that are not ticked.
        $type = $element->getAttribute('type');
        if (in_array($type, ['file', 'submit'], true) || $element->tagName === 'button' || (in_array($type, ['checkbox', 'radio'], true) && !$element->hasAttribute('checked'))) {
            continue;
        }
        // A text area has its value inside, a choice has it in the selected (or else the first)
        // entry.
        $value = $element->tagName === 'textarea' ? $element->textContent : $element->getAttribute('value');
        if ($element->tagName === 'select') {
            $value = null;
            foreach ($element->getElementsByTagName('option') as $option) {
                if ($value === null || $option->hasAttribute('selected')) {
                    $value = $option->getAttribute('value');
                }
            }
        }
        // "x[]" becomes "x[0]", "x[1]" ..., because an array can't contain the same name twice.
        $name = $element->getAttribute('name');
        if (str_ends_with($name, '[]')) {
            $name = substr($name, 0, -2) . '[' . count(array_filter(array_keys($data), fn ($key) => str_starts_with($key, substr($name, 0, -1)))) . ']';
        }
        $data[$name] = (string)$value;
    }
    return $data;
}

/**
 * All rows of a query.
 *
 * @param string $sql The query
 * @return array<int, array<string, mixed>>
 */
function all(string $sql): array
{
    return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * The first value of a query.
 *
 * @param string $sql The query
 * @return mixed
 */
function one(string $sql): mixed
{
    return $GLOBALS['pdo']->query($sql)->fetchColumn();
}

$staff = function (string $name) use ($pdo): Browser {
    $pdo->prepare("INSERT INTO admin_users (username, email, password_hash, role, status) VALUES (?, ?, ?, 'super_admin', 'active')")->execute([$name, "$name@example.com", password_hash('second-password', PASSWORD_DEFAULT)]);
    return browser()->get('/admin/login')->post('/admin/login', ['username' => $name, 'password' => 'second-password'])->follow();
};
[$anna, $ben] = [$staff('anna'), $staff('ben')];
$shipping = (int)one('SELECT id FROM shipping_methods WHERE is_active = 1 ORDER BY id LIMIT 1');
$address = ['shipping_name' => 'Eva Muster', 'shipping_country' => 'Deutschland', 'shipping_address1' => 'Weg 1', 'shipping_postal_code' => '12345', 'shipping_city' => 'Bonn', 'shipping_method_id' => $shipping, 'terms' => '1'];
$product = fn (string $sku, int $stock, string $price = '10') => (int)ok('product:create', "--name=Ware $sku", "--sku=$sku", "--price=$price", '--price-mode=gross', "--stock=$stock", '--weight=1', '--status=active')['id'];
$into = fn (Browser $browser, int $id, int $quantity = 1) => $browser->get('/product/' . one("SELECT slug FROM products WHERE id = $id"))->post('/cart/add', ['action' => 'add', 'product_id' => $id, 'quantity' => $quantity])->follow();
$buy = function (int $id, int $quantity = 1, string $method = 'bank_transfer', ?Browser $browser = null, string $email = 'gast@example.com') use ($into, $address): array {
    $into($browser ??= browser(), $id, $quantity);
    $browser->get('/checkout')->post('/checkout', $address + ['email' => $email, 'payment_method' => $method]);
    return [$browser, lastOrder()];
};
$attempt = fn (array $order) => one("SELECT transaction_id FROM payments WHERE order_id = {$order['id']}");
$webhook = fn (string $id) => browser()->send('/webhooks/stripe', json_encode(['data' => ['object' => ['id' => $id]]]))->status;
$state = fn (array $order) => array_values(row("SELECT status, payment_status, payment_problem FROM orders WHERE id = {$order['id']}"));
$booked = fn (array $order) => (float)one("SELECT COALESCE(SUM(amount), 0) FROM transactions WHERE order_id = {$order['id']}");
$lines = fn (array $order, array $lines) => ['order_item_id' => array_column($lines, 0), 'product_id' => array_column($lines, 1), 'quantity' => array_column($lines, 2), 'option_value_ids' => array_fill(0, count($lines), ''), 'shipping_method_id' => $shipping];
$itemOf = fn (array $order, int $product) => (int)one("SELECT id FROM order_items WHERE order_id = {$order['id']} AND product_id = $product");
$setting = fn (string $key) => one("SELECT setting_value FROM settings WHERE setting_key = '$key'");

// ------------------------------- paying while the order changes
$lamp = $product('LAMPE', 1000);
[$eva, $order] = $buy($lamp, 2, 'paypal');
$id = $attempt($order);
$anna->get("/admin/orders/{$order['id']}")->post("/admin/orders/{$order['id']}/cancel");
payment($id, ['status' => 'APPROVED']); // the customer has just agreed
$eva->get("/checkout/capture?gateway=paypal&order={$order['order_number']}&token=$id")->follow();
same('cancelled while the customer is at PayPal: no money is taken', [['cancelled', 'pending', null], 0, true], [$state($order), payment($id)['captures'] ?? 0, $eva->has('Ihnen wurde nichts berechnet')]);

[, $order] = $buy($lamp, 1, 'credit_card');
$id = $attempt($order);
$anna->get("/admin/orders/{$order['id']}")->post("/admin/orders/{$order['id']}/cancel");
same('cancelling closes the payment page at Stripe', 'expired', payment($id)['status']);
mails();
payment($id, ['status' => 'complete']); // paid in the very same moment
same('paid and cancelled: noted', [200, ['cancelled', 'paid', 'cancelled'], 20.0 - (float)$order['total'] > 0], [$webhook($id), $state($order), true]);
$webhook($id);
$mail = mailTo('laden@example.com', 'Bitte Zahlung zur Bestellung');
check('paid and cancelled: email to the shop says what to do', str_contains($mail['Text'], 'nachdem sie storniert wurde') && str_contains($mail['Text'], $order['order_number']), $mail['Text']);
check('paid and cancelled: shown on dashboard and order page', $anna->get('/admin')->has('nachdem sie storniert wurde') && $anna->get("/admin/orders/{$order['id']}")->has('nachdem sie storniert wurde'));
$anna->post("/admin/orders/{$order['id']}", ['payment_checked' => 'cancelled'] + form($anna, "/admin/orders/{$order['id']}", 'payment_status'));
same('the warning can be removed', [['cancelled', 'paid', null], false], [$state($order), $anna->get('/admin')->has('nachdem sie storniert wurde')]);

[, $order] = $buy($lamp, 1, 'credit_card');
payment($id = $attempt($order), ['status' => 'complete']);
$anna->get("/admin/orders/{$order['id']}")->post("/admin/orders/{$order['id']}/cancel");
$webhook($id);
ok('order:update', $order['order_number'], '--payment-checked');
same('order:update --payment-checked', null, $state($order)[2]);

[$eva, $order] = $buy($lamp, 1, 'credit_card');
$old = $attempt($order);
$anna->get("/admin/orders/{$order['id']}")->post("/admin/orders/{$order['id']}/items", $lines($order, [[$itemOf($order, $lamp), $lamp, 2]]));
same('a changed order closes the payment page with the old total', 'expired', payment($old)['status']);
$eva->get("/order/{$order['order_number']}")->post("/order/{$order['order_number']}/pay");
$new = $attempt($order);
check('and gets a new one', $new !== $old && payment($new)['status'] === 'open');
payment($old, ['status' => 'complete']);
same('the old page was paid after all: seen, not taken for the new total', [200, ['pending', 'pending', 'amount']], [$webhook($old), $state($order)]);
payment($new, ['status' => 'complete']);
$webhook($new);
same('the right amount arrives', ['processing', 'paid', null], $state($order));

[$eva, $order] = $buy($lamp, 1, 'paypal');
$first = $attempt($order);
$pdo->exec("UPDATE payments SET transaction_id = 'x' WHERE order_id = {$order['id']}"); // a later attempt
payment($first, ['status' => 'APPROVED']);
$eva->get("/checkout/capture?gateway=paypal&order={$order['order_number']}&token=$first");
same('the page of an earlier attempt still pays the order', ['processing', 'paid', null], $state($order));
[, $other] = $buy($lamp, 1, 'paypal');
browser()->get("/checkout/capture?gateway=paypal&order={$other['order_number']}&token=$first");
same("another order's payment doesn't", ['pending', 'pending', null], $state($other));

[, $order] = $buy($lamp, 1, 'credit_card');
$second = 'cs_second';
$all = json_decode(file_get_contents("$tmp/payments.json"), true);
$all[$second] = ['id' => $second] + $all[$attempt($order)];
file_put_contents("$tmp/payments.json", json_encode($all));
$pdo->exec("INSERT INTO payment_attempts (transaction_id, order_id) VALUES ('$second', {$order['id']})");
payment($attempt($order), ['status' => 'complete']);
$webhook($attempt($order));
payment($second, ['status' => 'complete']);
$webhook($second);
same('paid twice: booked once, shop is told', [['processing', 'paid', 'twice'], (float)$order['total']], [$state($order), $booked($order)]);

[, $order] = $buy($lamp, 1, 'credit_card');
payment($attempt($order), ['status' => 'expired']);
foreach ([$anna, $ben] as $browser) {
    $browser->get("/order/{$order['order_number']}");
}
atOnce([$anna->prepare("/order/{$order['order_number']}/pay", []), $ben->prepare("/order/{$order['order_number']}/pay", [])]);
same('"Pay now" in two windows: one new payment', 2, (int)one("SELECT COUNT(*) FROM payment_attempts WHERE order_id = {$order['id']}"));

[, $order] = $buy($lamp, 1, 'credit_card');
payment($id = $attempt($order), ['status' => 'complete']);
$anna->get("/admin/orders/{$order['id']}");
$report = curl_init("$base/webhooks/stripe");
curl_setopt_array($report, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POSTFIELDS => json_encode(['data' => ['object' => ['id' => $id]]])]);
atOnce([$anna->prepare("/admin/orders/{$order['id']}/items", $lines($order, [[$itemOf($order, $lamp), $lamp, 2]])), $report], "SELECT id FROM products WHERE id = $lamp FOR UPDATE");
$now = lastOrder();
$problem = $now['payment_problem'];
check('payment arrives while the items are changed: books agree', $now['payment_status'] === 'paid' ? $booked($order) === (float)$now['total'] : $problem === 'amount' && $booked($order) === 0.0, [$now['payment_status'], $problem, $now['total'], $booked($order)]);

// --------------------------------------------- price changes during checkout
$book = $product('BUCH', 500);
$into($eva = browser(), $book);
$data = $address + ['email' => 'preis@example.com', 'payment_method' => 'bank_transfer'] + form($eva, '/checkout', 'payment_method');
ok('product:update', 'BUCH', '--price=99', '--price-mode=gross');
$before = (int)one('SELECT MAX(id) FROM orders');
$eva->post('/checkout', $data)->follow();
check('price changed: nothing ordered, old and new total shown', (int)one('SELECT MAX(id) FROM orders') === $before && $eva->has('Der Gesamtbetrag hat sich inzwischen von'), $eva->status);
$eva->post('/checkout', $address + ['email' => 'preis@example.com', 'payment_method' => 'bank_transfer'] + form($eva, '/checkout', 'payment_method'));
same('ordered knowingly after that', 'preis@example.com', lastOrder()['guest_email']);

// ------------------------------------------------ two people edit one order
$both = function (array $order, string $one, array $dataOne, string $two, array $dataTwo, string $lock) use ($anna, $ben): array {
    $path = "/admin/orders/{$order['id']}";
    $seen = array_intersect_key(form($anna, $path, 'seen'), ['seen' => 1]);
    $ben->get($path);
    return atOnce([$anna->prepare($path . $one, $dataOne + $seen), $ben->prepare($path . $two, $dataTwo + $seen)], $lock);
};
foreach ([false, true] as $compared) { // even without the fingerprint of the page, as from the command line
    $sku = $compared ? 'A' : 'B';
    $id = $product("MENGE$sku", 100);
    [, $order] = $buy($id);
    $change = $lines($order, [[$itemOf($order, $id), $id, 5]]);
    if ($compared) {
        $both($order, '/items', $change, '/items', $change, "SELECT id FROM products WHERE id = $id FOR UPDATE");
    } else {
        $anna->get("/admin/orders/{$order['id']}");
        $ben->get("/admin/orders/{$order['id']}");
        atOnce([$anna->prepare("/admin/orders/{$order['id']}/items", $change), $ben->prepare("/admin/orders/{$order['id']}/items", $change)], "SELECT id FROM products WHERE id = $id FOR UPDATE");
    }
    same('two set the quantity from 1 to 5', 95, stock($id));
}
$gone = $product('WEG', 100);
$into($eva = browser(), $lamp);
[, $order] = $buy($gone, 10, browser: $eva);
$change = $lines($order, [[$itemOf($order, $lamp), $lamp, 1]]);
$both($order, '/items', $change, '/items', $change, "SELECT id FROM products WHERE id = $gone FOR UPDATE");
same('two remove the same item', 100, stock($gone));
check('the slower one is told', str_contains($anna->get('/admin/orders')->body . $ben->get('/admin/orders')->body, 'inzwischen geändert'));
$id = $product('STORNO', 100);
foreach ([['/cancel', '/items'], ['/items', '/cancel']] as $paths) {
    [, $order] = $buy($id, 2);
    $change = ['/cancel' => [], '/items' => $lines($order, [[$itemOf($order, $id), $id, 9]])];
    $both($order, $paths[0], $change[$paths[0]], $paths[1], $change[$paths[1]], "SELECT id FROM products WHERE id = $id FOR UPDATE");
    same('cancelled and changed at the same time: everything back in stock', ['cancelled', 100], [$state($order)[0], stock($id)]);
}

// ------------------------------------------------- pages that were open long
[, $order] = $buy($lamp, 1, 'credit_card');
$page = form($anna, "/admin/orders/{$order['id']}", 'payment_status');
payment($id = $attempt($order), ['status' => 'complete']);
$webhook($id);
$anna->post("/admin/orders/{$order['id']}", ['admin_notes' => 'Klingel defekt'] + $page);
same('a note is saved, the payment that arrived meanwhile stays', [['processing', 'paid', null], 'Klingel defekt', (float)$order['total']], [$state($order), one("SELECT admin_notes FROM orders WHERE id = {$order['id']}"), $booked($order)]);
[, $order] = $buy($lamp, 3);
$page = form($ben, "/admin/orders/{$order['id']}", 'payment_status');
$left = stock($lamp);
$anna->get("/admin/orders/{$order['id']}")->post("/admin/orders/{$order['id']}/cancel");
$ben->post("/admin/orders/{$order['id']}", ['admin_notes' => 'ruft zurück'] + $page);
same('a cancelled order stays cancelled', ['cancelled', $left + 3], [$state($order)[0], stock($lamp)]);
[, $order] = $buy($lamp);
$page = form($ben, "/admin/orders/{$order['id']}", 'payment_status');
$anna->post("/admin/orders/{$order['id']}", ['admin_notes' => 'von Anna'] + form($anna, "/admin/orders/{$order['id']}", 'payment_status'));
$ben->post("/admin/orders/{$order['id']}", ['admin_notes' => 'von Ben', 'status' => 'shipped'] + $page)->follow();
check('both wrote a note: the first stays, the second is shown to its author', one("SELECT admin_notes FROM orders WHERE id = {$order['id']}") === 'von Anna' && $ben->has('Admin-Hinweise') && $ben->has('Ihre Eingabe war: von Ben') && $state($order)[0] === 'pending', $state($order));
ok('order:update', $order['order_number'], '--notes=Kommandozeile');
same('the command line is not compared', 'Kommandozeile', one("SELECT admin_notes FROM orders WHERE id = {$order['id']}"));

$page = form($anna, '/admin/numbering', 'next_value[invoice]');
$buy($lamp);
$buy($lamp);
$counter = (int)one("SELECT next_value FROM number_sequences WHERE type = 'invoice'");
$anna->post('/admin/numbering', ['prefix[invoice]' => 'RG-'] + $page);
same('numbering: the counter runs on', [$counter, 'RG-'], array_values(row("SELECT next_value, prefix FROM number_sequences WHERE type = 'invoice'")));
$page = form($anna, '/admin/numbering', 'next_value[invoice]');
$buy($lamp);
$anna->post('/admin/numbering', ['next_value[invoice]' => '5000'] + $page);
check('numbering: counter edited and used: asks first', $anna->status === 200 && $anna->has('Nächste Nummer') && $anna->has('value="5000"') && $anna->has('inzwischen von jemand anderem'));
$anna->post('/admin/numbering', ['next_value[invoice]' => (string)$counter, 'prefix[invoice]' => 'RG-'] + form($anna, '/admin/numbering', 'next_value[invoice]'));
[, $first] = $buy($lamp);
[, $last] = $buy($lamp);
same('numbering: set back, taken numbers are skipped', [1, 1], [(int)one("SELECT COUNT(*) FROM invoices WHERE order_id = {$first['id']}"), (int)one("SELECT COUNT(*) FROM invoices WHERE order_id = {$last['id']}")]);

$coat = $product('MANTEL', 20);
[$pageA, $pageB] = [form($anna, "/admin/products/$coat/edit", 'sku'), form($ben, "/admin/products/$coat/edit", 'sku')];
$anna->post("/admin/products/$coat/edit", ['price_input' => '25'] + $pageA);
$buy($coat, 3);
$ben->post("/admin/products/$coat/edit", ['name' => 'Mantel, rot'] + $pageB);
check("product: Ben's page is out of date, nothing is saved, input kept", $ben->status === 200 && $ben->has('inzwischen von jemand anderem') && $ben->has('value="Mantel, rot"') && one("SELECT name FROM products WHERE id = $coat") === 'Ware MANTEL');
preg_match('/name="seen" value="(\w+)"/', $ben->body, $match);
$ben->post("/admin/products/$coat/edit", ['name' => 'Mantel, rot', 'seen' => $match[1]] + $pageB);
same('product: saving again overwrites, but not the stock', [302, 'Mantel, rot', 17], [$ben->status, one("SELECT name FROM products WHERE id = $coat"), stock($coat)]);
$page = form($anna, "/admin/products/$coat/edit", 'sku');
$buy($coat, 2);
same('product: a sale alone is no reason to ask', 302, $anna->post("/admin/products/$coat/edit", ['name' => 'Mantel'] + $page)->status);

[$pageA, $pageB] = [form($anna, '/admin/settings', 'shop_email'), form($ben, '/admin/settings', 'shop_email')];
same('settings: nothing about secrets on the page', [true, []], [isset($pageA['seen[shop_email]']), preg_grep('/^seen.*(secret|password)/', array_keys($pageA))]);
$anna->post('/admin/settings', ['bank_bic' => 'BICANNA', 'shop_description' => 'von Anna'] + $pageA);
$ben->post('/admin/settings', ['shop_email' => 'neu@example.com', 'shop_description' => 'von Ben'] + $pageB)->follow();
same('settings: each keeps what they changed, the clash is named', ['BICANNA', 'neu@example.com', 'von Anna', true], [$setting('bank_bic'), $setting('shop_email'), $setting('shop_description'), $ben->has('Alle anderen Änderungen wurden gespeichert')]);
ok('setting:set', 'shop_email', 'laden@example.com');

$ids = ['category' => ok('category:create', '--name=Schirme')['id'], 'coupon' => 0];
ok('coupon:create', '--code=ZEHN', '--type=percent', '--value=10', '--active');
$ids['coupon'] = one("SELECT id FROM coupons WHERE code = 'ZEHN'");
foreach ([
    ['/admin/categories?edit=' . $ids['category'], '/admin/categories', 'name', 'Regenschirme'],
    ['/admin/coupons?edit=' . $ids['coupon'], '/admin/coupons', 'code', 'ELF'],
    ['/admin/tax-rates?edit=' . one('SELECT MIN(id) FROM tax_rates'), '/admin/tax-rates', 'name', 'Voll'],
    ["/admin/shipping?edit=$shipping", '/admin/shipping', 'name', 'Paket'],
    ['/admin/pages?edit=' . one("SELECT id FROM pages WHERE language = 'de' LIMIT 1"), '/admin/pages', 'title', 'Neuer Titel'],
    ['/admin/menus?edit=' . one('SELECT MIN(id) FROM menu_items'), '/admin/menus', 'label', 'Start'],
    ['/admin/admins?edit=' . one("SELECT id FROM admin_users WHERE username = 'boss'"), '/admin/admins', 'email', 'chef@example.com'],
    ['/admin/email-templates?key=order_confirmation&lang=de', '/admin/email-templates', 'subject', 'Danke {{order_number}}'],
    ['/admin/legal-documents?type=terms&lang=de', '/admin/legal-documents', 'title', 'AGB'],
] as [$open, $path, $field, $value]) {
    [$pageA, $pageB] = [form($anna, $open, $field), form($ben, $open, $field)];
    $more = $path === '/admin/legal-documents' ? ['generated_text' => 'Text', 'generate_pdf' => '1'] : [];
    $first = $anna->post($path, [$field => $value] + $more + $pageA)->status;
    $ben->post($path, [$field => $value . 'x'] + $more + $pageB);
    same("$path: the second of two is asked", [true, 302, 200, true], [isset($pageA['seen']), $first, $ben->status, $ben->has('inzwischen von jemand anderem')]);
}
$page = form($ben, '/admin/coupons?edit=' . $ids['coupon'], 'code');
ok('coupon:delete', 'ELF', '--yes');
check('a deleted record is not "saved"', $ben->post('/admin/coupons', $page)->status === 200 && $ben->has('geändert oder gelöscht'));

foreach (['coupons', 'tax-rates', 'shipping', 'pages', 'menus', 'admins', 'categories', 'legal-documents', 'email-templates', 'products/create'] as $page) {
    same("$page: an empty form works too", 200, $anna->get("/admin/$page")->status); // warnings are in the log checked at the end
}

$pdo->exec("INSERT INTO contact_messages (name, email, subject, message) VALUES ('Eva', 'eva@example.com', 'x', 'x')");
$id = (int)$pdo->lastInsertId();
[$pageA, $pageB] = [form($anna, "/admin/contact-messages/$id", 'admin_notes'), form($ben, "/admin/contact-messages/$id", 'admin_notes')];
$anna->post("/admin/contact-messages/$id", ['status' => 'replied'] + $pageA);
$ben->post("/admin/contact-messages/$id", ['admin_notes' => 'angerufen'] + $pageB);
same('message: answered by one, note by the other', ['replied', 'angerufen'], array_values(row("SELECT status, admin_notes FROM contact_messages WHERE id = $id")));

// --------------------------------------------- one section, several changes
$pdo->exec("UPDATE admin_users SET status = 'disabled' WHERE username = 'boss'");
$demote = fn (string $name) => ['id' => one("SELECT id FROM admin_users WHERE username = '$name'"), 'username' => $name, 'email' => "$name@example.com", 'role' => 'manager', 'status' => 'active', 'password' => ''];
$anna->get('/admin/admins');
$ben->get('/admin/admins');
atOnce([$anna->prepare('/admin/admins', $demote('ben')), $ben->prepare('/admin/admins', $demote('anna'))], "SELECT id FROM admin_users WHERE role = 'super_admin' FOR UPDATE");
same('two Super Admins demote each other: one is left', 1, (int)one("SELECT COUNT(*) FROM admin_users WHERE role = 'super_admin' AND status = 'active'"));
$pdo->exec("UPDATE admin_users SET status = 'active', role = 'super_admin'");

$category = fn (string $name, string $parent = '', string $id = '') => ['id' => $id, 'language' => 'de', 'name' => $name, 'parent_id' => $parent, 'sort_order' => '0', 'is_visible' => '1'];
$together = function (array $one, array $two) use ($anna, $ben): array {
    $anna->get('/admin/categories');
    $ben->get('/admin/categories');
    return atOnce([$anna->prepare('/admin/categories', $one), $ben->prepare('/admin/categories', $two)], 'SELECT id FROM categories FOR UPDATE');
};
$status = $together($category('Neu'), $category('Neu'));
sort($status);
same('the same category twice: one is made, the other is told', [[200, 302], 1], [$status, (int)one("SELECT COUNT(*) FROM categories WHERE name = 'Neu'")]);
$together($category('Oben'), $category('Unten'));
$of = fn (string $name) => (string)one("SELECT id FROM categories WHERE name = '$name'");
$status = $together($category('Oben', $of('Unten'), $of('Oben')), $category('Unten', $of('Oben'), $of('Unten')));
sort($status);
same('two categories below each other: no circle', [[200, 302], 1], [$status, (int)one("SELECT COUNT(*) FROM categories WHERE name IN ('Oben', 'Unten') AND parent_id IS NOT NULL")]);
$pdo->exec('DELETE FROM admin_action_log');
for ($i = 0; $i < 4; $i++) {
    $together($category("A$i"), $category("B$i"));
}
same('the audit log names the right record', [8, 8], array_map(intval(...), array_values(row("SELECT COUNT(*) a, COUNT(DISTINCT record_id) b FROM admin_action_log WHERE section = 'categories' AND action = 'create'"))));
imagejpeg(imagecreatetruecolor(300, 300), "$tmp/a.jpg");
$uploads = array_map(function (Browser $browser) use ($coat, $tmp, $base) {
    $browser->get("/admin/products/$coat/images");
    $upload = curl_init("$base/admin/products/$coat/images");
    curl_setopt_array($upload, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIE => $browser->session(), CURLOPT_POSTFIELDS => ['csrf_token' => $browser->token(), 'action' => 'upload', 'images[0]' => new CURLFile("$tmp/a.jpg", 'image/jpeg', 'a.jpg')]]);
    return $upload;
}, [$anna, $ben]);
atOnce($uploads);
same('two upload images: one main image, two places', [2, 1, 2], array_map(intval(...), array_values(row("SELECT COUNT(*) a, SUM(is_primary) b, COUNT(DISTINCT sort_order) c FROM product_images WHERE product_id = $coat"))));

// ------------------------------------------------------------- double clicks
$count = fn (string $table) => (int)one("SELECT COUNT(*) FROM $table");
$into($eva = browser(), $lamp);
$data = $address + ['email' => 'doppelt@example.com', 'payment_method' => 'bank_transfer'] + form($eva, '/checkout', 'payment_method');
$status = twice($eva, '/checkout', $data);
same('order: made once', [[302, 302], 1], [$status, (int)one("SELECT COUNT(*) FROM orders WHERE guest_email = 'doppelt@example.com'")]);
$number = lastOrder()['order_number'];
check('order: both clicks lead to it', str_contains($eva->post('/checkout', $data)->location(), $number), $eva->location());
$data = ['name' => 'Eva', 'email' => 'eva@example.com', 'subject' => 'Frage', 'message' => 'Hallo'] + form($eva, '/contact', 'message');
$before = $count('contact_messages');
twice($eva, '/contact', $data);
same('contact message: sent once', 1, $count('contact_messages') - $before);
$eva->post('/contact', ['message' => 'Noch etwas'] + $data);
same('contact message: a second, different one arrives', 2, $count('contact_messages') - $before);

$data = ['guest_email' => 'telefon@example.com', 'email' => 'telefon@example.com', 'payment_method' => 'bank_transfer', 'payment_status' => 'pending', 'product_id' => [$lamp], 'quantity' => [1], 'option_value_ids' => ['']] + $address;
preg_match('/name="once" value="(\w+)"/', $anna->get('/admin/orders/create')->body, $match);
$before = $count('orders');
twice($anna, '/admin/orders/create', ['csrf_token' => $anna->token(), 'once' => $match[1]] + $data);
same('phone order: made once', 1, $count('orders') - $before);
[, $order] = $buy($lamp, 1, email: 'status@example.com');
mails();
$data = ['status' => 'shipped', 'notify_customer' => '1'] + form($anna, "/admin/orders/{$order['id']}", 'payment_status');
twice($anna, "/admin/orders/{$order['id']}", $data);
mailTo('status@example.com', $order['order_number']);

// ------------------------------------ registration, returns and daily jobs
$data = ['first_name' => 'Eva', 'last_name' => 'Muster', 'email' => 'kundin@example.com', 'password' => 'customer-password', 'password_confirm' => 'customer-password', 'terms' => '1'];
$status = atOnce([browser()->get('/register')->prepare('/register', $data), browser()->get('/register')->prepare('/register', $data)], "SELECT * FROM number_sequences WHERE type = 'customer' FOR UPDATE");
sort($status);
same('the same address registered twice: a message instead of an error page', [[200, 302], 1], [$status, (int)one("SELECT COUNT(*) FROM customers WHERE email = 'kundin@example.com'")]);
$windows = array_map(fn () => browser()->get('/login')->post('/login', ['email' => 'kundin@example.com', 'password' => 'customer-password']), [1, 2]);
[, $order] = $buy($lamp, 1, 'bank_transfer', $windows[0], 'kundin@example.com');
$item = $itemOf($order, $lamp);
$path = "/withdrawal/{$order['order_number']}";
same('withdrawal in two windows: recorded once, no error page', [[302, 302], 1], [
    atOnce(array_map(fn ($window) => $window->get($path)->prepare($path, ['items' => [$item]]), $windows), "SELECT * FROM number_sequences WHERE type = 'withdrawal_request' FOR UPDATE"),
    (int)one("SELECT COUNT(*) FROM withdrawal_requests WHERE order_id = {$order['id']}"),
]);
$pdo->exec("UPDATE orders SET status = 'completed', payment_status = 'paid', shipped_at = NOW() WHERE id = {$order['id']}");
$path = "/account/orders/{$order['order_number']}/rma";
twice($windows[0], $path, ['order_item_id' => $item, 'warranty_claim_type' => 'statutory', 'defect_description' => 'kaputt'] + form($windows[0], $path, 'defect_description'));
same('warranty claim: made once', 1, $count('rma_tickets'));
$id = (int)one('SELECT MAX(id) FROM rma_tickets');
[$pageA, $pageB] = [form($anna, "/admin/rma-tickets/$id", 'resolution_notes'), form($ben, "/admin/rma-tickets/$id", 'resolution_notes')];
$anna->post("/admin/rma-tickets/$id", ['status' => 'approved'] + $pageA);
$ben->post("/admin/rma-tickets/$id", ['resolution_notes' => 'Ersatz'] + $pageB);
same('warranty claim: both changes stay', ['approved', 'Ersatz'], array_values(row("SELECT status, resolution_notes FROM rma_tickets WHERE id = $id")));
$id = (int)one('SELECT MAX(id) FROM withdrawal_requests');
[$pageA, $pageB] = [form($anna, "/admin/withdrawals/$id", 'admin_notes'), form($ben, "/admin/withdrawals/$id", 'admin_notes')];
$anna->post("/admin/withdrawals/$id", ['status' => 'approved'] + $pageA);
$ben->post("/admin/withdrawals/$id", ['status' => 'rejected'] + $pageB)->follow();
check('withdrawal: two different decisions, the first counts', one("SELECT status FROM withdrawal_requests WHERE id = $id") === 'approved' && $ben->has('inzwischen von jemand anderem'));

for ($i = 0; $i < 5; $i++) {
    $buy($lamp, 1, email: "mahnung$i@example.com");
}
$pdo->exec("UPDATE orders SET created_at = NOW() - INTERVAL 20 DAY WHERE guest_email LIKE 'mahnung%'");
ok('setting:set', 'payment_reminder_auto_send', '1');
$job = escapeshellarg(PHP_BINARY) . ' -d ' . escapeshellarg("sendmail_path=$sendmail") . ' ' . escapeshellarg("$shop/bin/shoprex") . ' cron:reminders --json';
shell_exec("($job & $job & wait) 2>&1");
same('daily job started twice: one reminder each', 5, (int)one("SELECT COUNT(*) FROM email_log WHERE template = 'payment_reminder' AND status = 'sent' AND recipient LIKE 'mahnung%'"));
$pdo->query("SELECT GET_LOCK(CONCAT('shoprex_', SHA1(CONCAT(DATABASE(), 'cron-gdpr'))), 0)")->fetchAll();
check('a job that is running is not started again', (ok('cron:gdpr')['already_running'] ?? false) === true);

same('nothing in the error log but the payments', '', implode("\n", array_filter(explode("\n", (string)@file_get_contents("$tmp/php.log")), fn ($line) => $line !== '' && !preg_match('/needs a look/', $line))));

echo "\n$passed checks passed, " . count($failed) . " failed.\n";
exit($failed ? 1 : 0);
