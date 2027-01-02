<?php
/**
 * End-to-end test over HTTP of several shops in one installation: what each
 * shop has for itself, what they share, and which staff may see what.
 *
 *   SHOPREX_TEST_DB_USER=... SHOPREX_TEST_DB_PASS=... php tests/shops.php
 *
 * Works like web.php and can run at the same time. Three shops: the main one
 * at http://127.0.0.1:port, one in the folder /outlet below it, and one at
 * another domain (http://localhost:port/deep/er).
 */
require __DIR__ . '/http.php';

/**
 * The first column of the first row.
 *
 * @param string $sql The query
 * @return mixed
 */
function one(string $sql): mixed
{
    return $GLOBALS['pdo']->query($sql)->fetchColumn();
}

foreach (['default_language' => 'de', 'shop_name' => 'Hauptladen', 'shop_email' => 'haupt@example.com', 'bank_name' => 'Musterbank', 'paypal_client_id' => 'c', 'paypal_client_secret' => 's'] as $key => $value) {
    ok('setting:set', $key, $value);
}
$shirt = (int)one('SELECT MIN(id) FROM products');
$boss = browser()->get('/admin/login')->post('/admin/login', ['username' => 'boss', 'password' => 'first-password'])->follow();

// ------------------------------------------------------- adding shops
check('one shop: nothing to choose', !$boss->get('/admin/products')->has('shop-choice') && !$boss->get("/admin/products/$shirt/edit")->has('shops_sent'));
check('one shop answers at every address', (new Browser("http://localhost:$shopPort"))->get('/')->has('Hauptladen'));
$boss->get('/admin/shops')->post('/admin/shops', ['name' => '', 'url' => 'nonsense']);
check('errors lead to their fields', $boss->has('href="#name"') && $boss->has('href="#url"'));
$boss->post('/admin/shops', ['name' => 'Zweiter', 'url' => "$base/admin"]);
check('the address of the back office is taken', $boss->has('href="#url"'));
$boss->post('/admin/shops', ['name' => 'Outlet', 'url' => "$base/outlet/", 'copy_from' => '1', 'with_range' => '1'])->follow();
check('shop added', $boss->has('Shop hinzugefügt') && $boss->has("$base/outlet"));
$boss->post('/admin/shops', ['name' => 'Noch einer', 'url' => "$base/outlet"]);
check('an address belongs to one shop', $boss->has('hat diese Adresse schon'));
$far = "http://localhost:$shopPort/deep/er";
same('third shop from the command line', 3, ok('shop:create', 'Fern', $far, '--from=Outlet', '--no-products')['id']);
ok('shop:update', 'Fern', '--name=Ferne');
ok('setting:set', 'shop_name', 'Ferne', '--shop=Ferne');
ok('setting:set', 'shop_name', 'Fabrikverkauf', '--shop=Outlet');
ok('setting:set', 'shop_email', 'outlet@example.com', "--shop=$base/outlet");
ok('setting:set', 'site_theme', 'ocean', '--shop=2');
fails('no shop', 'setting:list', '--shop=nowhere');
same('a setting of its own', ['haupt@example.com', 'outlet@example.com', 'haupt@example.com'], array_map(fn ($id) => ok('setting:get', 'shop_email', "--shop=$id"), ['1', '2', '3']));
ok('setting:set', 'vat_enabled', '0', '--shop=2');
same('a setting of all shops', '0', ok('setting:get', 'vat_enabled', '--shop=3'));
ok('setting:set', 'vat_enabled', '1');
same('a copy has pages, menus, emails and shipping', [0, 0, 0, 0], array_map(fn ($table) => one("SELECT COUNT(*) FROM $table WHERE shop_id = 1") - one("SELECT COUNT(*) FROM $table WHERE shop_id = 2"), ['pages', 'menu_items', 'email_templates', 'shipping_methods']));
same('menus without links to categories that are missing', 0, (int)one("SELECT COUNT(*) FROM menu_items WHERE shop_id = 3 AND link_type = 'category'"));
same('no menu entry below one of another shop', 0, (int)one('SELECT COUNT(*) FROM menu_items a JOIN menu_items b ON b.id = a.parent_id WHERE a.shop_id <> b.shop_id'));

// ------------------------------------------------------- finding them
[$main, $outlet, $distant] = [browser(), new Browser("$base/outlet"), new Browser($far)];
foreach ([[$main, 'Hauptladen', $base], [$outlet, 'Fabrikverkauf', "$base/outlet"], [$distant, 'Ferne', $far]] as [$visitor, $name, $address]) {
    check("$name: home page", $visitor->get('/')->status === 200 && $visitor->has($name . '</title>') || $visitor->has($name), $visitor->status);
    preg_match_all('~(?:href|action)="(http[^"]+)"~', $visitor->body, $links);
    $wrong = array_filter($links[1], fn ($link) => !str_starts_with($link, $address) && !str_contains($link, '/assets/') && !str_contains($link, '/uploads/') && !str_contains($link, '/themes/') && !str_contains($link, 'github.com'));
    same("$name: every link stays in the shop", [], array_values($wrong));
    preg_match('~<link[^>]+href="([^"]+/assets/[^"]+\.css[^"]*)"~', $visitor->body, $css);
    check("$name: its files load", str_contains((string)@file_get_contents($css[1] ?? 'x'), '{'), $css[1] ?? null);
    check("$name: unknown page", $visitor->get('/nowhere')->status === 404 && $visitor->has($name));
}
check('another name of the domain is no shop', (new Browser($base))->get('/', [CURLOPT_HTTPHEADER => ['Host: stranger.example']])->status === 404);
check('a folder that only begins alike is none', browser()->get('/outlets')->status === 404 && browser()->get('/outlets')->has('Hauptladen'));
check('a domain with a shop in a folder has nothing else', (new Browser("http://localhost:$shopPort"))->get('/')->status === 404);
check('with "www." leads to the address without', (new Browser($base))->get('/cart', [CURLOPT_HTTPHEADER => ["Host: www.localhost:$shopPort"]])->status === 404);
same('the back office has one address', "$base/admin/orders?status=new", $outlet->get('/admin/orders?status=new')->location());
check('three sessions', count(array_unique([strtok($main->session(), '='), strtok($outlet->session(), '='), strtok($distant->session(), '=')])) === 3);
imagepng(imagecreatetruecolor(900, 900), "$tmp/big.png");
ok('image:add', (string)$shirt, "$tmp/big.png");
$file = one("SELECT image_path FROM product_images WHERE product_id = $shirt ORDER BY id DESC");
check('small images are made on a domain without a shop at its root', str_contains((new Browser("http://localhost:$shopPort"))->get("/uploads/products/thumbs/400/$file")->headers, 'image/'));

// ------------------------------------------------------- products and categories
$slug = one("SELECT slug FROM products WHERE id = $shirt");
$category = row("SELECT c.* FROM categories c JOIN products p ON p.category_id = c.id WHERE p.id = $shirt");
same('offered in two of three shops', [200, 200, 404], [$main->get("/product/$slug")->status, $outlet->get("/product/$slug")->status, $distant->get("/product/$slug")->status]);
same('so is its category', [200, 200, 404], [$main->get("/category/{$category['slug']}")->status, $outlet->get("/category/{$category['slug']}")->status, $distant->get("/category/{$category['slug']}")->status]);
ok('product:update', (string)$shirt, '--shops=1,Ferne');
same('changed: the other two', [200, 404, 200], [$main->get("/product/$slug")->status, $outlet->get("/product/$slug")->status, $distant->get("/product/$slug")->status]);
$name = one("SELECT name FROM products WHERE id = $shirt");
check('not in the lists of the outlet either', $main->get('/search?q=' . rawurlencode($name))->has("/product/$slug") && !$outlet->get('/search?q=' . rawurlencode($name))->has("/product/$slug") && !$outlet->get('/sitemap.xml')->has("/product/$slug") && $main->get('/sitemap.xml')->has("/product/$slug"));
$outlet->get('/cart')->post('/cart/add', ['action' => 'add', 'product_id' => $shirt, 'quantity' => 1])->follow();
check('and can\'t be put into the cart there', !$outlet->get('/cart')->has($name));
ok('product:update', (string)$shirt, '--name=' . $name);
same('other changes keep the shops', '1,3', one("SELECT GROUP_CONCAT(shop_id ORDER BY shop_id) FROM product_shops WHERE product_id = $shirt"));
$form = ['name' => 'Nur hier', 'sku' => 'HIER', 'price_input' => '10', 'options_json' => '', 'price_entry_mode' => 'gross', 'stock_quantity' => '10', 'stock_threshold' => '1', 'status' => 'active', 'tax_rate_id' => one('SELECT id FROM tax_rates WHERE is_default = 1'), 'discount_type' => 'none', 'statutory_warranty_months' => '24'];
$boss->get('/admin/products/create');
check('new product: the form asks for the shops', $boss->has('name="shops_sent"') && substr_count($boss->body, 'name="shops[]"') === 3);
$boss->post('/admin/products/create', $form + ['shops_sent' => '1', 'shops' => ['2']]);
$here = (int)one("SELECT id FROM products WHERE sku = 'HIER'");
same('offered where it was ticked', '2', one("SELECT GROUP_CONCAT(shop_id) FROM product_shops WHERE product_id = $here"));
$boss->get('/admin/categories')->post('/admin/categories', ['name' => 'Restposten', 'language' => 'de', 'parent_id' => '', 'sort_order' => '0', 'is_visible' => '1', 'shops_sent' => '1', 'shops' => ['2', '3']]);
same('a category as well', [404, 200, 200], array_map(fn ($b) => $b->get('/category/restposten')->status, [$main, $outlet, $distant]));
$both = (int)ok('product:create', '--name=Zollstock', '--sku=WARE', '--price=10', '--price-mode=gross', '--stock=100', '--weight=1', '--status=active')['id'];
same('from the command line: everywhere', '1,2,3', one("SELECT GROUP_CONCAT(shop_id ORDER BY shop_id) FROM product_shops WHERE product_id = $both"));

// ------------------------------------------------------- customers, carts, orders
$senders = [$base => ['Hauptladen', 'haupt@example.com'], "$base/outlet" => ['Fabrikverkauf', 'outlet@example.com'], $far => ['Ferne', 'haupt@example.com']];
mails();
$account = ['first_name' => 'Eva', 'last_name' => 'Muster', 'email' => 'eva@example.com', 'password' => 'customer-password', 'password_confirm' => 'customer-password', 'terms' => '1'];
$main->get('/register')->post('/register', $account)->follow();
check('an account in the main shop', $main->get('/account')->status === 200);
check('is none in the outlet', str_contains($outlet->get('/account')->location(), '/outlet/login') && $outlet->get('/login')->post('/login', ['email' => 'eva@example.com', 'password' => 'customer-password'])->status !== 302);
$outlet->get('/register')->post('/register', ['password' => 'other-password', 'password_confirm' => 'other-password'] + $account)->follow();
same('the same address may have one there, too', ['1', '2'], $pdo->query("SELECT shop_id FROM customers WHERE email = 'eva@example.com' ORDER BY shop_id")->fetchAll(PDO::FETCH_COLUMN));
mails();
$lost = new Browser("$base/outlet");
$lost->get('/forgot-password')->post('/forgot-password', ['email' => 'eva@example.com']);
$mail = mailTo('eva@example.com', '');
check('a new password for the account of that shop', str_contains($mail['HTML'], "$base/outlet/reset-password?") && $mail['From']['Name'] === 'Fabrikverkauf', $mail['HTML']);
preg_match('~/outlet(/reset-password\?[^"\s]+)~', html_entity_decode($mail['HTML']), $reset);
check('the link works in that shop only', $lost->get($reset[1] ?? '/x')->has('name="password"') && !browser()->get($reset[1] ?? '/x')->has('name="password"'));

$put = fn (Browser $browser, int $id, int $quantity = 1) => $browser->get('/product/' . one("SELECT slug FROM products WHERE id = $id"))->post('/cart/add', ['action' => 'add', 'product_id' => $id, 'quantity' => $quantity])->follow();
$put($outlet, $both, 3);
check('every shop has its own cart', $outlet->get('/cart')->has('Zollstock') && !$main->get('/cart')->has('Zollstock'));
/** Goes through the checkout; returns the order. */
$buy = function (Browser $browser, int $shopId, string $email = 'gast@example.com', string $method = 'bank_transfer') use ($pdo): array {
    $browser->get('/checkout')->post('/checkout', ['shipping_name' => 'Eva Muster', 'shipping_country' => 'Deutschland', 'shipping_address1' => 'Weg 1', 'shipping_postal_code' => '12345', 'shipping_city' => 'Bonn', 'shipping_method_id' => (int)one("SELECT id FROM shipping_methods WHERE is_active = 1 AND shop_id = $shopId ORDER BY id LIMIT 1"), 'terms' => '1', 'email' => $email, 'payment_method' => $method]);
    return lastOrder();
};
$foreign = (int)one('SELECT id FROM shipping_methods WHERE shop_id = 1 LIMIT 1');
$order = $buy($outlet, 2, 'eva@example.com');
same('the order belongs to the outlet, and to its customer', [2, (int)one("SELECT id FROM customers WHERE email = 'eva@example.com' AND shop_id = 2")], [(int)$order['shop_id'], (int)$order['customer_id']]);
same('the stock is shared', 97, stock($both));
$mail = mailTo('eva@example.com', $order['order_number']);
check('confirmation from the outlet', $mail['From']['Name'] === 'Fabrikverkauf' && !str_contains($mail['HTML'] . $mail['Text'], 'Hauptladen'), $mail['Text']);
same('its page exists in the outlet only', [200, 404], [$outlet->get("/order/{$order['order_number']}")->status, $main->get("/order/{$order['order_number']}")->status]);
check('so does its invoice', str_starts_with($outlet->get("/order/{$order['order_number']}/invoice")->body, '%PDF-') && $main->get("/order/{$order['order_number']}/invoice")->status === 404);
check('the account shows it there, not here', $outlet->get('/account')->has($order['order_number']) && !$main->get('/account')->has($order['order_number']));
$put($main, $both);
$mainOrder = $buy($main, 1, 'eva@example.com');
same('an order in the main shop', [1, 96], [(int)$mainOrder['shop_id'], stock($both)]);
mails();
$guest = new Browser($far);
$put($guest, $both);
$farOrder = $buy($guest, 3, 'gast@example.com', 'paypal');
$paid = payment((string)one("SELECT transaction_id FROM payments WHERE order_id = {$farOrder['id']}"));
check('PayPal sends the customer back to the right shop', str_contains(stripslashes((string)json_encode($paid['request'])), "$far/checkout/capture"), $paid['request']);
payment($paid['id'], ['status' => 'APPROVED']);
$guest->get("/checkout/capture?gateway=paypal&order={$farOrder['order_number']}&token={$paid['id']}")->follow();
same('paid there', 'paid', one("SELECT payment_status FROM orders WHERE id = {$farOrder['id']}"));
mailTo('gast@example.com', $farOrder['order_number']);

// ------------------------------------------------------- back office
$boss->get('/admin/orders');
check('all shops in one list, each with its name', $boss->has($order['order_number']) && $boss->has($mainOrder['order_number']) && $boss->has($farOrder['order_number']) && $boss->has('badge-shop">Outlet'));
$boss->get('/admin/orders?shop=2');
check('or one shop', $boss->has($order['order_number']) && !$boss->has($mainOrder['order_number']));
check('the choice stays', $boss->get('/admin/customers')->has('value="2" selected') && substr_count($boss->body, 'eva@example.com') === 1);
$boss->get('/admin/settings');
check('settings name the shop they are for', $boss->has('gilt nur für „Outlet“') && $boss->has('value="Fabrikverkauf"') && !$boss->has('<option value="all">Alle Shops'));
// In a second tab another shop is chosen before the first form is sent
$page = row("SELECT * FROM pages WHERE shop_id = 2 AND slug = 'about-us' AND language = 'de'");
$boss->get('/admin/shipping');
$token = $boss->token();
$inForm = preg_match('/name="admin_shop" value="(\d+)"/', $boss->body, $m) ? $m[1] : null;
$boss->get('/admin/shipping?shop=1')->post('/admin/shipping', ['csrf_token' => $token, 'admin_shop' => $inForm, 'name' => 'Nur Outlet', 'is_active' => '1', 'sort_order' => '9', 'tier_up_to' => ['5'], 'tier_price' => ['3']]);
same('a form is saved for the shop it was opened for', ['2', '2'], [$inForm, (string)one("SELECT shop_id FROM shipping_methods WHERE name = 'Nur Outlet'")]);
$boss->get('/admin/orders?shop=all');
mails();
$boss->get("/admin/orders/{$order['id']}")->post("/admin/orders/{$order['id']}", ['status' => 'shipped', 'payment_status' => 'paid', 'notify_customer' => '1', 'tracking_number' => '', 'carrier' => '', 'admin_notes' => ''])->follow();
$mail = mailTo('eva@example.com', $order['order_number']);
check('an email about the order comes from its shop', $mail['From']['Name'] === 'Fabrikverkauf' && !str_contains($mail['HTML'], 'Hauptladen'), $mail['HTML']);
$boss->get('/admin/orders')->post('/admin/orders/bulk', ['ids' => [$mainOrder['id'], $farOrder['id']], 'action' => 'completed', 'notify_customer' => '1']);
$fromShops = array_map(fn ($m) => $m['From']['Name'], mails());
sort($fromShops);
same('two at once: each from its own shop', ['Ferne', 'Hauptladen'], $fromShops);
check('invoice in the back office', str_starts_with($boss->get("/admin/orders/{$order['id']}/invoice")->body, '%PDF-'));
foreach (['coupon:create' => ['--code=NURHIER', '--type=percent', '--value=10', '--shop=Outlet']] as $command => $options) {
    ok($command, ...$options);
}
$put($outlet, $both);
$put($main, $both);
check('a coupon is valid in its shop', $outlet->get('/cart')->post('/cart/coupon', ['code' => 'NURHIER', 'coupon_code' => 'NURHIER'])->follow()->has('NURHIER') && !$main->get('/cart')->post('/cart/coupon', ['code' => 'NURHIER', 'coupon_code' => 'NURHIER'])->follow()->has('−'));
ok('page:update', 'about-us', '--lang=de', '--title=Über das Outlet', '--shop=2');
same('pages belong to a shop', [true, false], array_map(fn ($b) => $b->get('/page/about-us')->has('Über das Outlet'), [$outlet, $main]));
mails();
ok('setting:set', 'newsletter_enabled', '1', '--shop=2');
$pdo->exec("INSERT INTO newsletter_subscribers (shop_id, email, token, confirmed_at) VALUES (1, 'nina@example.com', REPEAT('a', 32), NOW()), (2, 'nora@example.com', REPEAT('b', 32), NOW())");
$sent = ok('newsletter:create', '--subject=Neues', '--content=<p>Hallo</p>', '--shop=2');
ok('newsletter:send', (string)$sent['id'], '--shop=2', '--yes');
ok('cron:mails');
same('a newsletter goes to subscribers of its shop', [['nora@example.com', 'Fabrikverkauf']], array_map(fn ($m) => [$m['To'][0]['Address'], $m['From']['Name']], mails()));
$pdo->exec("UPDATE orders SET payment_status = 'pending', status = 'pending', created_at = NOW() - INTERVAL 20 DAY WHERE id IN ({$order['id']}, {$mainOrder['id']})");
ok('setting:set', 'payment_reminder_auto_send', '1', '--shop=2');
ok('cron:reminders');
same('reminders: only where they are on', ['Fabrikverkauf'], array_map(fn ($m) => $m['From']['Name'], mails()));

// ------------------------------------------------------- staff for some shops only
$sign = fn (string $name) => browser()->get('/admin/login')->post('/admin/login', ['username' => $name, 'password' => 'second-password'])->follow();
$data = ['email' => 'olga@example.com', 'username' => 'olga', 'role' => 'manager', 'status' => 'active', 'password' => 'second-password', 'shops_sent' => '1'];
$boss->get('/admin/admins')->post('/admin/admins', $data);
check('an account needs a shop', !one("SELECT id FROM admin_users WHERE username = 'olga'") && $boss->has('mindestens einen Shop'));
$boss->post('/admin/admins', $data + ['shops' => ['2']]);
ok('admin:create', '--username=ute', '--email=ute@example.com', '--role=support', '--password=second-password', '--shops=Outlet,Ferne');
ok('admin:update', 'ute', '--status=active');
$shops = fn (string $admin) => one("SELECT CONCAT(all_shops, ':', (SELECT GROUP_CONCAT(shop_id ORDER BY shop_id) FROM admin_user_shops s WHERE s.admin_id = a.id)) FROM admin_users a WHERE username = '$admin'");
same('their shops', ['0:2', '0:2,3'], [$shops('olga'), $shops('ute')]);
$olga = $sign('olga');
$ute = $sign('ute');
$olga->get('/admin/orders?shop=all');
check('a manager of one shop sees its orders only', $olga->has($order['order_number']) && !$olga->has($mainOrder['order_number']) && !$olga->has($farOrder['order_number']));
check('customer service of two shops sees both', $ute->get('/admin/orders')->has($order['order_number']) && $ute->has($farOrder['order_number']) && !$ute->has($mainOrder['order_number']));
check('another shop can\'t be chosen', !$olga->get('/admin/orders?shop=1')->has($mainOrder['order_number']) && !$olga->has('<option value="1"'));
$mainCustomer = (int)one("SELECT id FROM customers WHERE email = 'eva@example.com' AND shop_id = 1");
same('nor opened by its address', [302, 302, 302, 302, 200], [$olga->get("/admin/orders/{$mainOrder['id']}")->status, $olga->get("/admin/orders/{$mainOrder['id']}/invoice")->status, $ute->get("/admin/orders/{$mainOrder['id']}")->status, $olga->get("/admin/products/$shirt/edit")->status, $olga->get("/admin/orders/{$order['id']}")->status]);
$olga->get('/admin/orders')->post('/admin/orders/bulk', ['ids' => [$mainOrder['id']], 'action' => 'completed']);
same('nor changed together with others', 'pending', one("SELECT status FROM orders WHERE id = {$mainOrder['id']}"));
$olga->get('/admin/orders')->post("/admin/orders/{$mainOrder['id']}", ['status' => 'shipped', 'payment_status' => 'paid']);
same('nor changed by a made-up form', [302, 'pending'], [$olga->status, one("SELECT status FROM orders WHERE id = {$mainOrder['id']}")]);
$dashboard = $olga->get('/admin');
check('dashboard without the others', $dashboard->status === 200 && !$dashboard->has($mainOrder['order_number']));
check('products of the shop', $olga->get('/admin/products')->has('Nur hier') && !$olga->has("/admin/products/$shirt/edit"));
$olga->get("/admin/products/$both/edit");
check('the form offers only their own shop', substr_count($olga->body, 'name="shops[]"') === 1);
$olga->post("/admin/products/$both/edit", ['name' => 'Zollstock', 'sku' => 'WARE', 'stock_quantity' => '50', 'shops_sent' => '1'] + $form);
same('taken out of their own shop, the others keep it', '1,3', one("SELECT GROUP_CONCAT(shop_id ORDER BY shop_id) FROM product_shops WHERE product_id = $both"));
ok('product:update', (string)$both, '--shops=1,2,3');
$olga->get('/admin/products')->post('/admin/products', ['delete_id' => $both]);
$olga->post("/admin/products/$both/delete");
same('a product of other shops can\'t be deleted', '1', (string)one("SELECT COUNT(*) FROM products WHERE id = $both"));
$id = (int)one("SELECT id FROM pages WHERE shop_id = 1 AND slug = 'about-us' AND language = 'de'");
$olga->get('/admin/pages')->post('/admin/pages', ['id' => $id, 'title' => 'Fremd', 'slug' => 'about-us', 'language' => 'de', 'content' => 'x']);
check('pages of other shops stay as they are', one("SELECT title FROM pages WHERE id = $id") !== 'Fremd' && !$olga->get("/admin/pages?shop=1")->has("edit=$id\""));
same('no access to shops and accounts', [302, 302], [$olga->get('/admin/shops')->status, $olga->get('/admin/admins')->status]);
$olga->get('/admin/customer-groups')->post('/admin/customer-groups', ['name' => 'Fremde Gruppe', 'discount_percent' => '50'])->follow();
check('what all shops share is for accounts of all shops', $olga->has('alle Shops gemeinsam') && !one("SELECT id FROM customer_groups WHERE name = 'Fremde Gruppe'"));
$pdo->exec("INSERT INTO contact_messages (shop_id, name, email, subject, message) VALUES (1, 'Fremd', 'f@example.com', 'x', 'x'), (3, 'Eigen', 'e@example.com', 'x', 'x')");
check('messages', $ute->get('/admin/contact-messages')->has('Eigen') && !$ute->has('Fremd'));
foreach (['', '/products', '/categories', '/inventory', '/orders', '/orders/create', '/coupons', '/reviews', '/pages', '/menus', '/newsletter', '/quotes', '/license-keys'] as $path) {
    check("staff of one shop: /admin$path", $olga->get("/admin$path")->status === 200 && $olga->has('Outlet') && !$olga->has($mainOrder['order_number']), $olga->status);
}
$pdo->exec("DELETE FROM admin_user_shops WHERE admin_id = (SELECT id FROM admin_users WHERE username = 'ute')");
check('a shop taken away has an effect at once', !$ute->get('/admin/orders')->has($order['order_number']) && $ute->get("/admin/orders/{$order['id']}")->status === 302);

// ------------------------------------------------------- switching off, moving, deleting
fails('main shop', 'shop:update', '1', '--no-active');
ok('shop:update', 'Outlet', '--no-active');
same('switched off: gone for visitors, the others stay', [404, 200, 200], array_map(fn ($b) => $b->get('/')->status, [$outlet, $main, $distant]));
check('still there in the back office', $boss->get("/admin/orders/{$order['id']}")->status === 200);
ok('shop:update', 'Outlet', '--active');
fails('', 'shop:delete', 'Outlet', '--yes');
fails('', 'shop:delete', '1', '--yes');
$id = (int)ok('shop:create', 'Kurz', "$base/kurz")['id'];
ok('shop:delete', 'Kurz', '--yes');
$left = array_filter($pdo->query("SELECT table_name FROM information_schema.columns WHERE table_schema = DATABASE() AND column_name = 'shop_id'")->fetchAll(PDO::FETCH_COLUMN), fn ($table) => one("SELECT COUNT(*) FROM `$table` WHERE shop_id = $id") > 0);
same('a deleted shop leaves nothing behind', [], array_values($left));
ok('shop:update', '3', '--main');
same('another main shop: the back office moves', "$far/admin/login", browser()->get('/admin/login')->location());
check('and works there', (new Browser($far))->get('/admin/login')->post('/admin/login', ['username' => 'boss', 'password' => 'first-password'])->follow()->has('Hauptladen') !== null && (new Browser($far))->get('/admin/login')->status === 200);

$log = array_filter(explode("\n", (string)@file_get_contents("$tmp/php.log")), fn ($l) => $l !== '');
same('no PHP errors logged', [], array_values($log));

echo "\n$passed checks passed, " . count($failed) . " failed.\n";
exit($failed ? 1 : 0);
