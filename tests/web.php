<?php
/**
 * End-to-end test over HTTP, the way visitors use the shop: sessions,
 * logins, permissions, cart, checkout, online payment and every email.
 *
 *   SHOPREX_TEST_DB_USER=... SHOPREX_TEST_DB_PASS=... php tests/web.php
 *
 * Works on a throwaway copy like cli.php. Emails go through a Mailpit of
 * its own (https://mailpit.axllent.org, "mailpit" must be in the PATH) and
 * are read back from there; nothing leaves this computer. PayPal and
 * Stripe are played by a small local server.
 * SHOPREX_TEST_MAILS=folder also saves every email there, to look at.
 */
require __DIR__ . '/http.php';

// ------------------------------------------------------------- shop setup
foreach (['default_language' => 'de', 'shop_name' => 'Müller & Söhne, "Laden"', 'shop_email' => 'laden@example.com', 'paypal_client_id' => 'client', 'paypal_client_secret' => 'secret', 'stripe_secret_key' => 'sk_test_local', 'bank_name' => 'Musterbank'] as $key => $value) {
    ok('setting:set', $key, $value);
}
ok('shipping:create', '--name=Standard', '--tier=100=5.90', '--sort=0');
$shipping = (int)row("SELECT id FROM shipping_methods WHERE name = 'Standard'")['id'];
$lamp = (int)ok('product:create', '--name=Lampe <b>"Süß" & Co', '--sku=LAMPE', '--price=11.90', '--price-mode=gross', '--stock=10', '--weight=1', '--status=active')['id'];
$lampUrl = '/product/' . row("SELECT slug FROM products WHERE id = $lamp")['slug'];
$hidden = (int)ok('product:create', '--name=Entwurf', '--sku=ENTWURF', '--price=5', '--stock=5', '--status=draft')['id'];
$shirt = (int)ok('product:create', '--name=Hemd', '--sku=HEMD', '--price=20', '--status=active', '--option=Größe=S,M', '--variant=S=1')['id'];
$address = ['shipping_name' => 'Eva Größe', 'shipping_country' => 'Deutschland', 'shipping_address1' => 'Weg 1', 'shipping_address2' => '', 'shipping_postal_code' => '12345', 'shipping_city' => 'Köln', 'shipping_method_id' => $shipping, 'customer_notes' => '', 'terms' => '1'];
ok('setting:set', 'currency_symbol', 'CHF');
mails();

// --------------------------------------------------------------- sessions
$eva = browser()->get('/register');
check('session cookie is protected', (bool)preg_match('/^Set-Cookie: shoprex_\w+=.*HttpOnly; SameSite=Lax/mi', $eva->headers), $eva->headers);
$form = ['first_name' => 'Eva', 'last_name' => "O'Größe", 'email' => 'eva@example.com', 'password' => 'customer-password', 'terms' => '1'];
browser()->post('/register', $form);
same('no registration without the form token', 0, (int)row('SELECT COUNT(*) n FROM customers WHERE email = "eva@example.com"')['n']);
$before = $eva->session();
$eva->post('/register', $form)->follow();
check('registered and signed in', $eva->status === 200 && $eva->get('/account')->has('Größe'), $eva->status);
check('new session id after signing in', $before !== '' && $before !== $eva->session());
$mail = mailTo('eva@example.com', 'Müller & Söhne, "Laden"');
check('welcome: greets by name, links to the account', str_contains($mail['Text'], 'Eva') && str_contains($mail['HTML'], "href=\"$base/account\""), $mail['HTML']);
$fixed = explode('=', $before)[0] . '=' . str_repeat('a', 32);
$victim = browser()->get('/login', [CURLOPT_COOKIE => $fixed]);
check('an unknown session id is not accepted', !str_contains($victim->headers, str_repeat('a', 32)) && $victim->session() !== $fixed && $victim->session() !== '');
$anna = browser()->get('/register');
$anna->post('/register', ['first_name' => 'Anna', 'last_name' => 'Zwei', 'email' => 'anna@example.com', 'password' => 'customer-password', 'terms' => '1']);
mails();

// ------------------------------------------------------------- strange input
$guest = browser();
foreach (["/search?q=%27%20OR%201=1--%20", '/search?q[]=x', '/search?sort=price;DROP&q=a', "/product/x'%20OR%20'1'='1", '/category/%00', '/search?q=%ff%fe', '/?lang[]=de', "/order/x'%22", '/page/../../config', '/search?page=-1&q=a', '/search?page=99999999999999999999'] as $path) {
    $guest->get($path);
    check("no error page: $path", in_array($guest->status, [200, 302, 404], true), $guest->status);
}
check('search text is escaped', !$guest->get('/search?q=%3Cscript%3Ealert(1)%3C/script%3E')->has('<script>alert(1)'));
check('product name is escaped', $guest->get($lampUrl)->has('Lampe &lt;b&gt;&quot;Süß&quot; &amp; Co') && !$guest->has('Lampe <b>'));
same('unknown page', 404, $guest->get('/nowhere')->status);
check('unknown page: with menu and search, not for search engines', $guest->has('id="mainNavCollapse"') && $guest->has('action="' . $GLOBALS['base'] . '/search"') && $guest->has('content="noindex"'));
check('missing picture: short answer without the layout', $guest->get('/uploads/products/thumbs/400/nothing.jpg')->status === 404 && !$guest->has('mainNavCollapse'));
same('wrong method', 405, $guest->get('/cart/add')->status);
same('HEAD', [200, ''], [$guest->get('/', [CURLOPT_NOBODY => true, CURLOPT_CUSTOMREQUEST => 'HEAD'])->status, $guest->body]);
same('hidden product', 404, $guest->get('/product/' . row("SELECT slug FROM products WHERE id = $hidden")['slug'])->status);

// ------------------------------------------------------------------- cart
$add = fn (Browser $b, int $product, int|string $quantity = 1, array $more = []) => $b->get($GLOBALS['lampUrl'])->post('/cart/add', ['action' => 'add', 'product_id' => $product, 'quantity' => $quantity] + $more)->follow();
$inCart = fn (Browser $b, string $text) => $b->get('/cart')->has($text);
$add($guest, $hidden);
check('a draft cannot be bought', !$inCart($guest, 'Entwurf'));
$add($guest, $shirt);
check('a product with options needs a choice', !$inCart($guest, 'Hemd'));
$add($guest, $lamp, 99);
check('not more than in stock', !preg_match('/value="99"/', $guest->get('/cart')->body));
$guest = browser();
$add($guest, $lamp, -5);
check('no negative quantity', !preg_match('/value="-/', $guest->get('/cart')->body));
$guest = browser();
$guest->get($lampUrl)->post('/cart/add', ['action' => 'add', 'product_id' => $lamp, 'quantity' => 2], [CURLOPT_REFERER => 'https://evil.example/x']);
check('no redirect to another site', $guest->location() === '' || str_starts_with($guest->location(), $base) || preg_match('~^/(?!/)~', $guest->location()), $guest->location());
check('cart', $inCart($guest, 'Lampe &lt;b&gt;'));
$guest->post('/checkout', $address + ['csrf_token' => 'x', 'email' => 'gast@example.com', 'payment_method' => 'bank_transfer']);
same('an order needs the form token', 0, (int)row('SELECT COUNT(*) n FROM orders')['n']);

// ----------------------------------------------------- order as a guest
$guest->get('/checkout')->post('/checkout', $address + ['email' => 'kaputt', 'payment_method' => 'bank_transfer']);
same('invalid email address refused', 0, (int)row('SELECT COUNT(*) n FROM orders')['n']);
$guest->get('/checkout')->post('/checkout', $address + ['email' => 'gast@example.com', 'payment_method' => 'geschenkt']);
same('unknown payment method refused', 0, (int)row('SELECT COUNT(*) n FROM orders')['n']);
$guest->get('/checkout')->post('/checkout', $address + ['email' => 'gast@example.com', 'payment_method' => 'bank_transfer', 'total' => '0.01']);
$order = lastOrder();
$number = $order['order_number'] ?? '';
same('order: 2 x 11.90 + 5.90 shipping', [23.8, 5.90, 29.7, 8], [(float)($order['subtotal'] ?? 0), (float)($order['shipping_cost'] ?? 0), (float)($order['total'] ?? 0), stock($lamp)]);
same('VAT contained in goods and shipping: 3.80 + 0.94', [4.74, 0.94], [(float)$order['tax_total'], (float)$order['shipping_tax']]);
$guest->follow();
check('confirmation page', $guest->status === 200 && $guest->has($number) && $guest->has('Vielen Dank für Ihre Bestellung'));
$price = number_format((float)$order['total'], 2, ',', '.') . "\u{A0}CHF";
check('order page: VAT below the total', $guest->has('enthaltene MwSt. 19 %') && $guest->has("4,74\u{A0}CHF"));
check('English writes prices the other way round', $guest->get("/order/$number?lang=en")->has("CHF\u{A0}29.70") && $guest->has('incl. VAT 19%'));
$guest->get("/order/$number?lang=de");
check('thanks only on the first visit, then the page of the order', !$guest->has('Vielen Dank für Ihre Bestellung') && $guest->has(">Bestellung $number</h1>") && !$guest->has('Bestellbestätigung'));
$mails = mails();
$notice = mailTo('laden@example.com', "Neue Bestellung $number von Eva Größe", $mails);
check('the shop hears about a new order: what, where to, and can reply', str_contains($notice['Text'], 'Lampe') && str_contains($notice['Text'], $price) && str_contains($notice['HTML'], '/admin/orders/' . $order['id']) && ($notice['ReplyTo'][0]['Address'] ?? '') === 'gast@example.com' && !str_contains($notice['Text'], 'antworten Sie einfach'), $notice['Text']);
$mail = mailTo('gast@example.com', $number, $mails);
check('confirmation: product, total, bank details', str_contains($mail['Text'], 'Lampe <b>"Süß" & Co') && str_contains($mail['Text'], $price) && str_contains($mail['Text'], 'enthaltene MwSt. 19 %') && str_contains($mail['Text'], 'Musterbank'), $mail['Text']);
check('confirmation: terms, right of withdrawal and who sells', str_contains($mail['Text'], 'Allgemeine Geschäftsbedingungen') && str_contains($mail['Text'], 'Muster-Widerrufsformular') && str_ends_with(trim($mail['Text']), 'laden@example.com'), substr($mail['Text'], -300));
check('confirmation: product name escaped', str_contains($mail['HTML'], 'Lampe &lt;b&gt;'));
$pdf = $mail['Attachments'][0] ?? [];
same('invoice attached', ['application/pdf', true], [$pdf['ContentType'] ?? '', ($pdf['Size'] ?? 0) > 1000]);
$content = (string)@file_get_contents("http://127.0.0.1:$mailPort/api/v1/message/{$mail['ID']}/part/{$pdf['PartID']}");
check('the attachment arrives undamaged', str_starts_with($content, '%PDF-') && $content === file_get_contents("$shop/storage/invoices/" . row("SELECT pdf_path p FROM invoices WHERE order_id = {$order['id']}")['p']));
check('the buyer may download the invoice', $guest->get("/order/$number/invoice")->status === 200 && str_starts_with($guest->body, '%PDF-'));
foreach ([['a stranger', browser()], ['another customer', $anna]] as [$who, $other]) {
    check("$who does not get the invoice", !str_starts_with($other->get("/order/$number/invoice")->body, '%PDF-') && $other->status !== 200, $other->status);
    check("$who does not see the order", !$other->get("/order/$number")->has('Köln'));
}
$guest->get($lampUrl)->post('/checkout', $address + ['email' => 'gast@example.com', 'payment_method' => 'bank_transfer']);
same('the same cart is not ordered twice', 1, (int)row('SELECT COUNT(*) n FROM orders')['n']);

// The last one can only be sold once
[$one, $two] = [browser(), browser()];
$size = (int)row("SELECT v.id FROM product_option_values v JOIN product_options o ON o.id = v.product_option_id WHERE o.product_id = $shirt AND v.value = 'S'")['id'];
$option = (int)row("SELECT id FROM product_options WHERE product_id = $shirt")['id'];
foreach ([$one, $two] as $b) {
    $add($b, $shirt, 1, ['options' => [$option => $size]]);
}
foreach ([$one, $two] as $b) {
    $b->get('/checkout')->post('/checkout', $address + ['email' => 'schnell@example.com', 'payment_method' => 'bank_transfer']);
}
same('the last shirt is sold once', [1, 0], [(int)row("SELECT COUNT(*) n FROM order_items WHERE product_id = $shirt")['n'], (int)row("SELECT stock_quantity s FROM product_variants WHERE product_id = $shirt ORDER BY id LIMIT 1")['s']]);
mails();

// --------------------------------------------------------- online payment
$buy = function (Browser $b, string $method) use ($add, $lamp, $address): array {
    $add($b, $lamp);
    $b->get('/checkout')->post('/checkout', $address + ['email' => 'zahler@example.com', 'payment_method' => $method]);
    return lastOrder();
};
$status = fn (array $order) => row("SELECT payment_status s FROM orders WHERE id = {$order['id']}")['s'];
$payer = browser();
$paid = $buy($payer, 'paypal');
$id = basename($payer->location());
same('PayPal: sent to the payment page with the right amount', ["http://pay.example/$id", $paid['total'], 'EUR'], [$payer->location(), payment($id)['asked'] ?? null, payment($id)['currency'] ?? null]);
$return = "/checkout/capture?gateway=paypal&order={$paid['order_number']}&action=capture&token=";
$payer->get($return . $id);
same('PayPal: not paid yet', 'pending', $status($paid));
$payer->get($return . 'PP999');
same('PayPal: foreign payment id refused', 'pending', $status($paid));
payment($id, ['status' => 'APPROVED']);
$payer->get($return . $id)->follow();
same('PayPal: paid', ['paid', 200], [$status($paid), $payer->status]);
$payer->get($return . $id)->follow();
same('PayPal: returning twice captures and books once', [1, 1], [payment($id)['captures'], (int)row("SELECT COUNT(*) n FROM transactions WHERE order_id = {$paid['id']}")['n']]);

$second = $buy($payer, 'paypal');
$payer->get("/checkout/capture?gateway=paypal&order={$second['order_number']}&action=capture&token=$id");
same('PayPal: an old payment does not pay a new order', 'pending', $status($second));
$secondId = row("SELECT transaction_id t FROM payments WHERE order_id = {$second['id']}")['t'];
payment($secondId, ['status' => 'APPROVED', 'paid' => '0.01']);
$payer->get("/checkout/capture?gateway=paypal&order={$second['order_number']}&action=capture&token=$secondId");
check('PayPal: a wrong amount does not count as paid', $status($second) !== 'paid', $status($second));

$third = $buy($payer, 'paypal');
$payer->get("/order/{$third['order_number']}?payment=cancelled");
check('cancelled payment: order page offers to pay', $payer->status === 200 && $payer->has("/order/{$third['order_number']}/pay"));
$payer->post("/order/{$third['order_number']}/pay");
check('payment can be continued', str_starts_with($payer->location(), 'http://pay.example/PP'), $payer->location());
payment(basename($payer->location()), ['status' => 'APPROVED']);
ok('order:check-payments');
same('paid without returning to the shop: found by order:check-payments', 'paid', $status($third));

$card = $buy($payer, 'credit_card');
$id = basename($payer->location());
same('Stripe: right amount', (int)round($card['total'] * 100), payment($id)['asked'] ?? null);
$return = "/checkout/capture?gateway=credit_card&order={$card['order_number']}&action=capture&session_id=";
$payer->get($return . $id);
same('Stripe: not paid yet', 'pending', $status($card));
payment($id, ['status' => 'complete']);
$payer->get($return . $id)->follow();
same('Stripe: paid', 'paid', $status($card));
$wrong = $buy($payer, 'credit_card');
$id = basename($payer->location());
payment($id, ['status' => 'complete', 'currency' => 'jpy']);
$payer->get("/checkout/capture?gateway=credit_card&order={$wrong['order_number']}&action=capture&session_id=$id");
check('Stripe: another currency does not count as paid', $status($wrong) !== 'paid');

// webhooks
$pdo->exec('UPDATE products SET stock_quantity = stock_quantity + 100');
$hook = fn (string $provider, mixed $message) => browser()->send("/webhooks/$provider", is_string($message) ? $message : json_encode($message))->status;
$hooked = $buy($payer, 'credit_card');
$hookId = basename($payer->location());
same('webhook: a false report changes nothing', [200, 'pending'], [$hook('stripe', ['type' => 'checkout.session.completed', 'data' => ['object' => ['id' => $hookId, 'payment_status' => 'paid']]]), $status($hooked)]);
payment($hookId, ['status' => 'complete']);
same('Stripe webhook', [200, 'paid'], [$hook('stripe', ['data' => ['object' => ['id' => $hookId]]]), $status($hooked)]);
$pp = $buy($payer, 'paypal');
$ppId = basename($payer->location());
payment($ppId, ['status' => 'APPROVED']);
same('PayPal webhook after approval', [200, 'paid'], [$hook('paypal', ['resource' => ['id' => $ppId]]), $status($pp)]);
same('PayPal webhook again: captured once', [200, 1], [$hook('paypal', ['resource' => ['id' => 'CAP', 'supplementary_data' => ['related_ids' => ['order_id' => $ppId]]]]), payment($ppId)['captures']]);
same('webhook: unknown or broken messages', [200, 200, 200, 200], [$hook('paypal', 'x'), $hook('stripe', '[1,2]'), $hook('stripe', ['data' => ['object' => ['id' => ['a']]]]), $hook('paypal', ['resource' => 'text'])]);

same('one confirmation per online order', 7, count(array_filter(mails(), fn ($m) => $m['To'][0]['Address'] === 'zahler@example.com')));

// ------------------------------------------------- customer's own pages
$add($eva, $lamp);
$eva->get('/?lang=fr');
$eva->get('/checkout')->post('/checkout', $address + ['email' => 'eva@example.com', 'payment_method' => 'bank_transfer']);
$own = lastOrder();
$number = $own['order_number'];
same('order in French', 'fr', $own['language']);
$mail = mailTo('eva@example.com', "Votre commande $number chez Müller & Söhne, \"Laden\"");
check('French confirmation', str_contains($mail['Text'], 'Merci pour votre commande') && !preg_match('/Zwischensumme|Subtotal|Menge/', $mail['Text']), $mail['Text']);
$eva->get('/?lang=de');
check('own order visible', $eva->get('/account')->has($number));
check('export', is_array(json_decode($eva->get('/account/export')->body, true)));
foreach (['/withdrawal/%s', '/account/orders/%s/rma'] as $page) {
    check("$page of someone else's order", $anna->get(sprintf($page, $number))->status !== 200 || !$anna->has($number), $anna->status);
}
$pdo->exec("UPDATE orders SET status = 'completed', shipped_at = NOW() WHERE id = {$own['id']}");
$eva->get("/withdrawal/$number")->post("/withdrawal/$number", ['items' => [(int)row("SELECT id FROM order_items WHERE order_id = {$own['id']}")['id']], 'reason' => "Zu groß\n<i>wirklich</i>"]);
$mails = mails();
mailTo('eva@example.com', $number, $mails);
$mail = mailTo('laden@example.com', $number, $mails);
check('withdrawal: shop is told the reason, escaped, and can reply', str_contains($mail['HTML'], '&lt;i&gt;wirklich') && ($mail['ReplyTo'][0]['Address'] ?? '') === 'eva@example.com', $mail);
$item = row("SELECT id FROM order_items WHERE order_id = {$own['id']}")['id'];
$photo = imagecreatetruecolor(200, 100);
imagepng($photo, "$tmp/photo.png");
file_put_contents("$tmp/evil.php", '<?php echo 1;');
$eva->get("/account/orders/$number/rma");
$field = preg_match('/type="file"[^>]*name="(\w+)/', $eva->body, $m) || preg_match('/name="(\w+)[^"]*"[^>]*type="file"/', $eva->body, $m) ? $m[1] : 'photos';
$claim = preg_match('/<option value="(\w+)"[^>]*>[^<]*Gew/', $eva->body, $m) || preg_match('/name="warranty_claim_type"[^>]*value="(\w+)"/', $eva->body, $m) ? $m[1] : 'statutory';
$eva->post("/account/orders/$number/rma", ['order_item_id' => $item, 'warranty_claim_type' => $claim, 'defect_description' => 'Flackert & brummt', $field . '[0]' => new CURLFile("$tmp/photo.png", 'image/png', 'photo.png')]);
$ticket = row('SELECT * FROM rma_tickets ORDER BY id DESC LIMIT 1');
$file = row('SELECT * FROM rma_ticket_attachments ORDER BY id DESC LIMIT 1');
check('warranty ticket with photo', $ticket && $file, $eva->body === '' ? $eva->headers : null);
$mails = mails();
mailTo('eva@example.com', $number, $mails);
check('warranty ticket: shop is told in its language', str_contains(mailTo('laden@example.com', $number, $mails)['Text'], 'Flackert & brummt'));

// ------------------------------------------------------- contact form
$contact = browser()->get('/contact');
$contact->post('/contact', ['name' => "Jörg\r\nBcc: x@evil.example", 'email' => 'joerg@example.com', 'subject' => "Frage {{shop_name}}\r\nBcc: x@evil.example", 'message' => "Hallo {{email}}\nÄÖÜ € ß 😀", 'website' => '']);
$mails = mails();
same('contact: two emails, no added recipients', [2, 0], [count($mails), count(array_filter($mails, fn ($m) => count($m['To']) + count($m['Cc'] ?? []) + count($m['Bcc'] ?? []) !== 1))]);

$mail = mailTo('laden@example.com', 'Jörg', $mails);
check('contact: message arrives unchanged, reply goes to the customer', str_contains($mail['Text'], 'Hallo {{email}}') && str_contains($mail['Text'], 'ÄÖÜ € ß 😀') && $mail['ReplyTo'][0]['Address'] === 'joerg@example.com', $mail['Text']);
mailTo('joerg@example.com', 'Nachricht', $mails);
$contact->get('/contact')->post('/contact', ['name' => 'Bot', 'email' => 'bot@example.com', 'subject' => 'x', 'message' => 'Kauft!', 'website' => 'http://spam.example']);
same('contact: the hidden field stops bots', 0, count(mails()));

// --------------------------------------------------- password and logout
$other = browser();
$other->get('/login')->post('/login', ['email' => 'eva@example.com', 'password' => 'customer-password'])->follow();
check('second device signed in', $other->get('/account')->has($number));
$lost = browser()->get('/forgot-password');
$lost->post('/forgot-password', ['email' => 'niemand@example.com']);
$answer = $lost->follow()->body;
$lost->get('/forgot-password')->post('/forgot-password', ['email' => 'eva@example.com'])->follow();
same('the answer does not tell whether an account exists', preg_replace('/value="[^"]*"/', '', $answer), preg_replace('/value="[^"]*"/', '', $lost->body));
$mail = mailTo('eva@example.com', 'Müller & Söhne, "Laden"');
preg_match('~href="' . preg_quote($base, '~') . '(/reset-password\?token=[^"]+)"~', $mail['HTML'], $m);
$link = html_entity_decode($m[1] ?? '');
check('reset: complete link in both versions', $link !== '' && str_contains($mail['Text'], $base . $link), $mail['Text']);
parse_str((string)parse_url($link, PHP_URL_QUERY), $query);
check('reset: the link is not in the database', !row("SELECT id FROM customers WHERE password_reset_token = " . $pdo->quote($query['token'] ?? '')));
$lost->get('/reset-password?token=' . str_repeat('0', 64));
check('reset: a made-up link does not work', !$lost->has('name="password_confirm"'));
$lost->get($link)->post('/reset-password', ['token' => $query['token'], 'password' => 'brand-new-password', 'password_confirm' => 'brand-new-password'])->follow();
check('reset: new password works', password_verify('brand-new-password', row('SELECT password_hash h FROM customers WHERE email = "eva@example.com"')['h']));
check('reset: signed out everywhere', !$other->get('/account')->has($number) && !$eva->get('/account')->has($number));
check('reset: the link works once', !browser()->get($link)->has('name="password_confirm"'));
$eva->get('/login')->post('/login', ['email' => 'eva@example.com', 'password' => 'brand-new-password'])->follow();
check('signed in with the new password', $eva->get('/account')->has($number));
$pdo->exec("UPDATE customers SET status = 'blocked' WHERE email = 'eva@example.com'");
check('a blocked customer is out at once', !$eva->get('/account')->has($number));
$pdo->exec("UPDATE customers SET status = 'active' WHERE email = 'eva@example.com'");
$eva->get('/login')->post('/login', ['email' => 'eva@example.com', 'password' => 'brand-new-password']);
$eva->get('/logout');
check('signed out', !$eva->get('/account')->has($number));
$thief = browser();
for ($i = 0; $i < 12; $i++) {
    $thief->get('/login')->post('/login', ['email' => 'anna@example.com', 'password' => "guess-$i"]);
}
$thief->get('/login')->post('/login', ['email' => 'anna@example.com', 'password' => 'customer-password'])->follow();
check('guessing passwords is stopped', !$thief->get('/account')->has('anna@example.com'));

// --------------------------------------------------------- administration
$routes = array_filter(ok('route:list'), fn ($r) => str_starts_with($r['path'], '/admin') && !preg_match("~^/admin/(login|logout|forgot-password|reset-password)$~", $r["path"]));
$visitor = browser()->get('/login');
$open = [];
foreach ($routes as $route) {
    $path = preg_replace('/\{\w+\}/', '1', $route['path']);
    $route['method'] === 'GET' ? $visitor->get($path) : $visitor->post($path);
    if ($visitor->status === 200 || ($visitor->status === 302 && !str_contains($visitor->location(), '/admin/login'))) {
        $open[] = "{$route['method']} $path {$visitor->status}";
    }
}
same(count($routes) . ' admin routes need a login', [], $open);
$anna->get('/admin/orders');
check('a customer is no admin', $anna->status !== 200);

ok('admin:create', '--username=helfer', '--email=helfer@example.com', '--password=helper-password');
$boss = browser();
$before = $boss->get('/admin/login')->session();
$boss->post('/admin/login', ['username' => 'boss', 'password' => 'first-password'])->follow();
same('admin signed in, new session id', [200, true], [$boss->get('/admin/orders')->status, $boss->session() !== $before]);
$helper = browser();
$helper->get('/admin/login')->post('/admin/login', ['username' => 'helfer', 'password' => 'helper-password']);
same('manager: orders yes, settings and admins no', [200, 302, 302], [$helper->get('/admin/orders')->status, $helper->get('/admin/settings')->status, $helper->get('/admin/admins')->status]);
$helper->get("/admin/orders/{$own['id']}");
$helper->post("/admin/orders/{$own['id']}", ['status' => 'cancelled', 'payment_status' => 'pending', 'admin_notes' => '']);
same('manager: cannot cancel through the status field', 'completed', row("SELECT status s FROM orders WHERE id = {$own['id']}")['s']);
$boss->get("/admin/orders/{$own['id']}");
$token = $boss->token();
$boss->post("/admin/orders/{$own['id']}", ['csrf_token' => 'wrong', 'status' => 'shipped', 'payment_status' => 'paid', 'admin_notes' => '']);
same('admin: no change without the form token', 'completed', row("SELECT status s FROM orders WHERE id = {$own['id']}")['s']);
$left = stock($lamp);
$boss->get("/admin/orders/{$order['id']}")->post("/admin/orders/{$order['id']}", ['status' => 'shipped', 'payment_status' => 'paid', 'admin_notes' => "Paket 123\n<b>DHL</b>", 'notify_customer' => '1']);
$mail = mailTo('gast@example.com', $order['order_number']);
check('shipping notice: status in German, notes escaped', str_contains($mail['Text'], 'Versendet') && str_contains($mail['HTML'], '&lt;b&gt;DHL') && !preg_match('/\bshipped\b/i', $mail['Text']), $mail['Text']);
$boss->get("/admin/orders/{$own['id']}")->post("/admin/orders/{$own['id']}", ['status' => 'processing', 'payment_status' => 'pending', 'admin_notes' => '', 'notify_customer' => '1']);
$mail = mailTo('eva@example.com', $number);
check('French customer, German admin: status in French', str_contains($mail['Text'], 'Le statut de votre commande'), $mail['Text']);
$boss->get("/admin/orders/{$own['id']}")->post("/admin/orders/{$own['id']}/resend-invoice");
$mail = mailTo('eva@example.com', 'Votre facture');
same('invoice sent again', 'application/pdf', $mail['Attachments'][0]['ContentType'] ?? '');
$boss->get("/admin/orders/{$own['id']}")->post("/admin/orders/{$own['id']}/send-payment-reminder");
mailTo('eva@example.com', 'Rappel de paiement');
$boss->get("/admin/orders/{$own['id']}")->post("/admin/orders/{$own['id']}", ['status' => 'cancelled', 'payment_status' => 'pending', 'admin_notes' => '']);
$boss->get("/admin/orders/{$own['id']}")->post("/admin/orders/{$own['id']}/cancel");
same('cancelling returns the stock once', $left + 1, stock($lamp));
$withdrawal = (int)row('SELECT id FROM withdrawal_requests ORDER BY id DESC LIMIT 1')['id'];
foreach (['approved' => 'acceptée', 'rejected' => 'refusée'] as $decision => $text) {
    $boss->get("/admin/withdrawals/$withdrawal")->post("/admin/withdrawals/$withdrawal", ['status' => $decision, 'admin_notes' => 'Bien à vous', 'notify_customer' => '1']);
    mailTo('eva@example.com', $text);
}
$boss->get("/admin/rma-tickets/{$ticket['id']}")->post("/admin/rma-tickets/{$ticket['id']}", ['status' => 'approved', 'admin_notes' => 'intern', 'resolution_notes' => 'Échange', 'notify_customer' => '1']);
$mail = mailTo('eva@example.com', $number);
check('warranty decision: resolution yes, internal notes no', str_contains($mail['Text'], 'Échange') && !str_contains($mail['Text'], 'intern'));
$photoUrl = "/admin/rma-tickets/{$ticket['id']}/attachments/{$file['id']}";
check('photo: admins see it', $boss->get("/admin/rma-tickets/{$ticket['id']}")->has($photoUrl) && $boss->get($photoUrl)->status === 200 && str_contains($boss->headers, 'image/'), $boss->headers);
check('photo: nobody else does', browser()->get($photoUrl)->status !== 200);
$boss->get("/admin/products/$lamp/edit");
$ids = fn () => $pdo->query("SELECT GROUP_CONCAT(id ORDER BY id) FROM product_variants WHERE product_id = $shirt")->fetchColumn();
$old = $ids();
ok('product:update', 'HEMD', '--price=21');
same('saving a product keeps its variants', $old, $ids());
$boss->get('/admin/pages')->post('/admin/pages', ['id' => '', 'language' => 'de', 'title' => 'Über Größen', 'slug' => '', 'content' => '<p>Größentabelle</p>']);
$slug = row("SELECT slug FROM pages WHERE title = 'Über Größen'")['slug'];
same('page without an address gets one from its title', [true, 200], [$slug !== 'n-a', browser()->get("/page/$slug?lang=de")->status]);
// ----------------------------------- delivery time, base price, parcel number
$honey = ok('product:create', '--name=Honig', '--sku=HONIG', '--price=5', '--price-mode=net', '--stock=20', '--status=active', '--content=250', '--content-unit=g')['id'];
$page = $visitor->get('/product/honig?lang=de');
$kilo = "23,80\u{A0}CHF / 1 kg"; // 250 g for 5.00 net + 19 % = 5.95
check('base price', $page->has("5,95\u{A0}CHF") && $page->has($kilo));
check('usual delivery time', $page->has('Lieferzeit: 2–4 Werktage'));
check('base price in the product list', $visitor->get('/search?q=Honig')->has($kilo));
ok('product:update', 'HONIG', '--delivery-min=1', '--delivery-max=1');
check('own delivery time', $visitor->get('/product/honig')->has('Lieferzeit: 1 Werktag<'));
$add($visitor, $honey);
check('both in the cart, delivery time at the checkout', $visitor->get('/cart')->has("$kilo · Lieferzeit: 1 Werktag") && $visitor->get('/checkout')->has('Lieferzeit: 1 Werktag'));
ok('product:update', 'HONIG', '--name=Honig', '--content=');
check('no base price without a content', !$visitor->get('/product/honig')->has('/ 1 kg') && $visitor->has('1 Werktag<'));
// Battery notice and warranty: product page, cart and checkout
$page = $visitor->get('/product/honig?lang=de');
check('warranty on the product page', $page->has('24 Monate gesetzliche Gewährleistung') && !$page->has('Herstellergarantie') && !$page->has('Batterie.'));
ok('product:update', 'HONIG', '--battery', '--manufacturer-warranty-months=36', '--manufacturer-warranty-notes=Nur mit <Kassenbon>');
$page = $visitor->get('/product/honig');
check('battery notice with the way to return it', $page->has('Dieser Artikel enthält eine Batterie.') && $page->has('/page/battery-return"'));
check("manufacturer's warranty with its notes", $page->has('36 Monate Herstellergarantie') && $page->has('Nur mit &lt;Kassenbon&gt;'));
check('battery notice in the cart and at the checkout', $visitor->get('/cart')->has('Dieser Artikel enthält eine Batterie.') && $visitor->get('/checkout')->has('Dieser Artikel enthält eine Batterie.'));
$pdo->exec("UPDATE pages SET slug = 'battery-moved' WHERE slug = 'battery-return'");
check('no link to a page the shop deleted', $visitor->get('/product/honig')->has('enthält eine Batterie.') && !$visitor->has('So geben Sie sie zurück'));
$pdo->exec("UPDATE pages SET slug = 'battery-return' WHERE slug = 'battery-moved'");
ok('product:update', 'HONIG', '--no-battery', '--manufacturer-warranty-months=', '--manufacturer-warranty-notes=');
$boss->get("/admin/products/$honey/edit");
check('product form shows the fields', $boss->has('name="delivery_days_min"') && $boss->has('name="content_unit"'));
mails();
ok('order:update', $own['order_number'], '--carrier=dhl', '--tracking=00 34"<b>', '--notify');
$mail = mailTo('eva@example.com', $own['order_number']);
check('parcel number in the email, linked', str_contains($mail['HTML'], 'piececode=00%2034%22%3Cb%3E') && !str_contains($mail['HTML'], '<b>"') && str_contains($mail['Text'], 'DHL'), $mail['HTML']);
$eva->get('/login')->post('/login', ['email' => 'eva@example.com', 'password' => 'brand-new-password']);
check('parcel number on the order page', browser()->get("/order/{$own['order_number']}")->status === 403 && $eva->get("/order/{$own['order_number']}")->has('00 34&quot;&lt;b&gt;'));
ok('order:update', $own['order_number'], '--notes=x');
same('other changes keep the parcel number', ['dhl', '00 34"<b>'], array_values(row("SELECT tracking_carrier, tracking_number FROM orders WHERE id = {$own['id']}")));

// ------------------------------------------- bulk actions, papers, CSV
/** Text of a PDF, roughly: everything in brackets. */
$pdfText = function (string $pdf): string { // pages are compressed, text is UTF-16
    preg_match_all('/stream\n(.*?)\nendstream/s', $pdf, $streams);
    $pages = implode("\n", array_filter(array_map(fn ($s) => (string)@gzuncompress($s), $streams[1]), fn ($s) => str_contains($s, ' Tj ET')));
    preg_match_all('/Td \((.*?)\) Tj ET/s', $pages, $lines);
    return implode("\n", array_map(fn ($line) => mb_convert_encoding(strtr($line, ['\\\\' => '\\', '\\(' => '(', '\\)' => ')', '\\r' => "\r"]), 'UTF-8', 'UTF-16BE'), $lines[1]));
};
$two = [$buy($payer, 'paypal'), $buy($payer, 'paypal')];
$gone = row("SELECT id, order_number, status FROM orders WHERE status = 'cancelled' LIMIT 1");
mails();
$ids = array_column($two, 'id');
$boss->get('/admin/orders')->post('/admin/orders/bulk', ['ids' => [...$ids, $gone['id'], 'x', 999999], 'action' => 'shipped', 'notify_customer' => '1', 'status' => 'pending'])->follow();
same('bulk: shipped, emailed, cancelled order left out', ['shipped', 'shipped', 'cancelled', 2], [...array_map(fn ($id) => row("SELECT status s FROM orders WHERE id = $id")['s'], [...$ids, $gone['id']]), count(mails())]);
check('bulk: says which one', $boss->has($gone['order_number']));
check('bulk: shipping date set', (bool)row("SELECT shipped_at s FROM orders WHERE id = $ids[0]")['s']);
$boss->get('/admin/orders')->post('/admin/orders/bulk', ['ids' => $ids, 'action' => 'cancelled']);
same('bulk: no cancelling', 'shipped', row("SELECT status s FROM orders WHERE id = $ids[0]")['s']);
$boss->get('/admin/orders')->post('/admin/orders/bulk', ['ids' => $ids, 'action' => 'delivery']);
$text = $pdfText($boss->body);
check('delivery notes: both orders, no prices', str_starts_with($boss->body, '%PDF') && str_contains($text, $two[0]['order_number']) && str_contains($text, $two[1]['order_number']) && str_contains($text, 'Lampe') && !preg_match('/€|\d[.,]\d\d\b(?!\.)/', $text), $text);
$boss->get('/admin/orders')->post('/admin/orders/bulk', ['ids' => $ids, 'action' => 'packing']);
check('packing list adds up', preg_match('/2 x/', $pdfText($boss->body)) === 1, $pdfText($boss->body));
ok('order:bulk', implode(',', $ids), '--action=completed');
ok('order:bulk', implode(',', $ids), '--action=delivery', "--output=$tmp/note.pdf");
same('completed from the command line', 'completed', row("SELECT status s FROM orders WHERE id = $ids[1]")['s']);

$csv = function (string $text): array {
    $lines = array_map(fn ($l) => str_getcsv($l, ';', '"', ''), explode("\n", trim(substr($text, 3))));
    return array_map(fn ($l) => array_combine($lines[0], $l), array_slice($lines, 1));
};
$pdo->prepare('UPDATE orders SET shipping_name = ? WHERE id = ?')->execute(['=HYPERLINK("http://x")', $ids[0]]);
$boss->get('/admin/orders/export?lang=de');
$rows = array_column($csv($boss->body), null, 'order_number');
same('orders as CSV: comma, no formulas', [str_replace('.', ',', (string)(float)$two[0]['total']), "'=HYPERLINK(\"http://x\")"], [$rows[$two[0]['order_number']]['order_total'] ?? '', $rows[$two[0]['order_number']]['name'] ?? '']);
check('notes of the bookings are in words', !$boss->get('/admin/finance')->has('finance.note.') && !$boss->has('by admin'));
$boss->get('/admin/audit-log');
check('audit log in words, with the order number and a link', !$boss->has('admin.audit_log.') && preg_match('~<a href="[^"]*/admin/orders/\\d+">Bestellungen [A-Z]+\\d+-\\w+: [^<]+</a>~u', $boss->body) === 1 && !$boss->has('<td>super_admin</td>'));
$boss->get('/admin/finance/export');
$sum = array_sum(array_map(fn ($r) => (float)str_replace(',', '.', $r['amount']), $csv($boss->body)));
$parts = array_sum(array_map(fn ($r) => (float)str_replace(',', '.', $r['net_goods']) + (float)str_replace(',', '.', $r['net_shipping']) + (float)str_replace(',', '.', $r['tax']), $csv($boss->body)));
$expected = round((float)row('SELECT SUM(amount) s FROM transactions')['s'], 2);
same('bookings as CSV: complete, and the parts add up', [$expected, $expected], [round($sum, 2), round($parts, 2)]);
same('managers: orders yes, bookings no', [200, 302], [$helper->get('/admin/orders/export')->status, $helper->get('/admin/finance/export')->status]);

$all = $boss->get('/admin/products/export')->body;
file_put_contents("$tmp/all.csv", $all);
$upload = fn (string $text) => $boss->get('/admin/products/import')->post('/admin/products/import', ['file' => new CURLFile((function () use ($text, $tmp) { file_put_contents("$tmp/up.csv", $text); return "$tmp/up.csv"; })(), 'text/csv', 'up.csv')]);
$productsBefore = $pdo->query('SELECT * FROM products ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$upload($all);
check('an exported file changes nothing', $boss->status === 200 && !$boss->has('name="confirm"') && !$boss->has('badge-failed'), $boss->body);
$upload("sku;name;price_net;stock;category;tax_rate;status\nHONIG;Honig <b>Glas</b>;1.234,50;7;;;active\nNEU-1;Neuer Artikel;9,99;3;;;active\nNEU-2;;1;1;;;\nNEU-3;Falsch;abc;-1;gibtsnicht;99;weg\nhonig;Doppelt;1;1;;;active\n");
check('preview: two good lines, three with errors, escaped', substr_count($boss->body, 'badge-failed') === 3 && $boss->has('Honig &lt;b&gt;Glas') && $boss->has('name="confirm"'));
same('the preview changes nothing', $productsBefore, $pdo->query('SELECT * FROM products ORDER BY id')->fetchAll(PDO::FETCH_ASSOC));
$boss->post('/admin/products/import', ['confirm' => '1'])->follow();
same('imported', ['Honig <b>Glas</b>', '1234.50', 7, '9.99'], [...array_values(row("SELECT name, price, stock_quantity FROM products WHERE sku = 'HONIG'")), row("SELECT price p FROM products WHERE sku = 'NEU-1'")['p'] ?? null]);
same('stock change is in the log', 1, (int)row("SELECT COUNT(*) n FROM inventory_log l JOIN products p ON p.id = l.product_id WHERE p.sku = 'NEU-1' AND l.change_qty = 3")['n']);
check('a new product has its page', $visitor->get('/product/neuer-artikel')->status === 200);
$boss->get('/admin/products/import')->post('/admin/products/import', ['confirm' => '1']);
check('confirming again does nothing', $boss->has('flash-error'));
$upload("name;price\nx;1");
check('file without article numbers refused', $boss->has('flash-error') && $boss->has('sku'));
$upload("\xEF\xBB\xBFsku,price_net\r\nNEU-1,\"1,000.25\"\r\n");
$boss->post('/admin/products/import', ['confirm' => '1']);
same('English notation, other columns untouched', ['1000.25', 'Neuer Artikel', 3], array_values(row("SELECT price, name, stock_quantity FROM products WHERE sku = 'NEU-1'")));
mails();

// ------------------------------- coupons, wishlist, reviews, order again
$ruth = browser()->get('/register');
$ruth->post('/register', ['first_name' => 'Ruth', 'last_name' => 'Probe', 'email' => 'ruth@example.com', 'password' => 'customer-password', 'terms' => '1'])->follow();
$book = (int)ok('product:create', '--name=Buch', '--sku=BUCH', '--price=10.70', '--price-mode=gross', '--stock=50', '--status=active', '--tax-rate=' . ok('tax:create', '--name=Sieben', '--rate=7')['id'])['id'];
$pdo->exec("UPDATE products SET stock_quantity = 100 WHERE id = $lamp");
ok('coupon:create', '--code=minus5', '--type=fixed', '--value=5', '--once');
ok('coupon:create', '--code=ZEHN', '--value=10', '--max-uses=1');
ok('coupon:create', '--code=FREI', '--type=shipping', '--min-order=30');
ok('coupon:create', '--code=ALT', '--value=10', '--until=2020-01-01');
ok('coupon:create', '--code=ALLES', '--value=100');
$code = fn (Browser $b, string $code) => $b->get('/cart')->post('/cart/coupon', ['code' => $code])->follow();
$place = function (Browser $b, string $email = 'ruth@example.com', string $method = 'bank_transfer') use ($address): array {
    $b->get('/checkout')->post('/checkout', $address + ['email' => $email, 'payment_method' => $method]);
    return lastOrder();
};
$sums = function (array $o): array { // the order must add up, line by line and as a whole
    $i = row("SELECT SUM(total_price) goods, SUM(discount_amount) off, SUM(tax_amount) tax FROM order_items WHERE order_id = {$o['id']}");
    return [round($i['goods'] - $o['subtotal'], 2), round($i['off'] - $o['discount_total'], 2), round($i['tax'] + $o['shipping_tax'] - $o['tax_total'], 2), round($o['subtotal'] - $o['discount_total'] + $o['shipping_cost'] - $o['total'], 2)];
};
// A VAT rate with decimals is neither cut off nor mixed up with its neighbour
$exact = [];
foreach (['9.99', '49.95', '0.99', '19.90', '1234.56'] as $i => $price) { // every price including VAT can be met
    $id = (int)ok('product:create', "--name=Brutto $i", "--sku=BR-$i", "--price=$price", '--price-mode=gross', '--stock=5', '--status=active')['id'];
    $exact[$price] = browser()->get("/product/brutto-$i?lang=en")->has(number_format((float)$price, 2) . '</span>');
    ok('product:delete', $id, '--yes');
}
same('prices including VAT are kept to the cent', ['9.99' => true, '49.95' => true, '0.99' => true, '19.90' => true, '1234.56' => true], $exact);
ok('product:create', '--name=Rabattstück', '--sku=RAB', '--price=9.99', '--price-mode=gross', '--stock=5', '--status=active', '--discount-type=fixed', '--discount=0.50');
check('a fixed discount takes off exactly what it says', browser()->get('/product/rabattstueck?lang=de')->has("9,49\u{A0}CHF") || browser()->get('/search?q=RAB&lang=de')->has("9,49\u{A0}CHF"));
$rates = browser();
foreach (['5.5' => 'Kaese', '5' => 'Brot'] as $rate => $name) {
    $add($rates, (int)ok('product:create', "--name=$name", "--sku=$name", '--price=100', '--price-mode=net', '--stock=5', '--status=active', '--tax-rate=' . ok('tax:create', "--name=Satz $rate", "--rate=$rate")['id'])['id']);
}
// 105.00 and 105.50, and the 5.90 for shipping are divided among them: 2.94 and 2.96
$shown = fn (string $text) => [preg_match('/\b5 % ?:?[^%]*5,14/u', $text), preg_match('/\b5,5 % ?:?[^%]*5,65/u', $text)];
check('VAT of 5 % and 5.5 %: /cart', $rates->get('/cart')->has('MwSt. 5 %') && $rates->has('MwSt. 5,5 %')); // with the cheapest shipping method
same('VAT of 5 % and 5.5 %: /checkout', [1, 1], $shown(strip_tags($rates->get('/checkout')->body)));
$split = $place($rates, 'satz@example.com');
same('VAT of 5 % and 5.5 %: invoice', [1, 1], $shown(substr($pdfText($rates->get('/order/' . $split['order_number'] . '/invoice')->body), -400)));
mails();
$add($ruth, $lamp);
$add($ruth, $book);
check('coupon: unknown and expired refused', !$code($ruth, 'GIBTSNICHT')->has('GIBTSNICHT') && !$code($ruth, 'ALT')->has('text-success'));
check('coupon: too little in the cart is explained', $code($ruth, 'FREI')->has('30,00') && !$ruth->has('text-success'));
check('coupon: accepted, in small letters too', $code($ruth, ' minus5 ')->has('MINUS5') && $ruth->has('text-success'));
mails();
$first = $place($ruth);
same('coupon: exactly 5.00 less, with two tax rates', round(11.90 + 10.70 - 5, 2), round($first['total'] - $first['shipping_cost'], 2));
same('coupon: the order adds up', [0.0, 0.0, 0.0, 0.0], $sums($first));
$mail = mails()[0] ?? [];
check('coupon: in the confirmation email', str_contains(json_encode($mail, JSON_UNESCAPED_UNICODE), 'MINUS5'), array_keys($mail));
$invoice = $pdfText($ruth->get('/order/' . $first['order_number'] . '/invoice')->body);
check('coupon: on the invoice', str_contains($invoice, 'MINUS5') && str_contains($invoice, number_format((float)$first['total'], 2, ',', '.')), $invoice);
check('coupon: in the admin area', $boss->get('/admin/orders/' . $first['id'])->has('MINUS5'));
$add($ruth, $book);
check('coupon: once per customer', !$code($ruth, 'MINUS5')->has('text-success'));
$code($ruth, '');
$guest = browser();
$add($guest, $book);
$code($guest, 'MINUS5');
$countBefore = (int)row('SELECT COUNT(*) n FROM orders')['n'];
$place($guest, 'ruth@example.com');
same('coupon: nor as a guest with the same address', $countBefore, (int)row('SELECT COUNT(*) n FROM orders')['n']);
check('coupon: says so, and is gone', $guest->follow()->status === 200 && !$guest->get('/cart')->has('MINUS5'));

$code($ruth, 'ZEHN');
$code($guest, 'ZEHN');
$guest->get('/checkout');
$last = $place($ruth);
same('coupon: 10 % of 10.70', [9.63, [0.0, 0.0, 0.0, 0.0]], [round($last['total'] - $last['shipping_cost'], 2), $sums($last)]);
$countBefore = (int)row('SELECT COUNT(*) n FROM orders')['n'];
$guest->post('/checkout', $address + ['email' => 'gast@example.com', 'payment_method' => 'bank_transfer']);
same('coupon: the last one was taken meanwhile', $countBefore, (int)row('SELECT COUNT(*) n FROM orders')['n']);
ok('order:cancel', $last['id'], '--yes');
check('coupon: a cancelled order gives it back', $code($guest, 'ZEHN')->has('text-success'));
$back = $place($guest, 'gast@example.com', 'credit_card');
$session = row("SELECT transaction_id t FROM payments WHERE order_id = {$back['id']}")['t'];
same('coupon: card payment asks for the reduced amount', (int)round($back['total'] * 100), (int)(payment($session)['asked'] ?? 0));

$add($ruth, $lamp);
$add($ruth, $lamp);
$add($ruth, $lamp);
$code($ruth, 'FREI');
$free = $place($ruth);
same('coupon: free shipping', ['0.00', '0.00', 'FREI'], [$free['shipping_cost'], $free['discount_total'], $free['coupon_code']]);
$add($ruth, $book);
$code($ruth, 'ALLES');
$nothing = $place($ruth);
same('coupon: 100 % leaves the shipping', $nothing['shipping_cost'], $nothing['total']);

// An order with a coupon is edited: the discount follows
$line = row("SELECT * FROM order_items WHERE order_id = {$first['id']} AND product_id = $lamp");
ok('order:items', $first['id'], '--remove=' . $line['id']);
$edited = row("SELECT * FROM orders WHERE id = {$first['id']}");
same('coupon: still 5.00 off after editing', [[0.0, 0.0, 0.0, 0.0], round(10.70 - 5, 2)], [$sums($edited), round($edited['total'] - $edited['shipping_cost'], 2)]);

foreach (['code' => 'a b', 'value' => '101', 'min_order_value' => '-1', 'ends_at' => '2027-02-30', 'max_uses' => '0'] as $field => $bad) {
    $boss->get('/admin/coupons')->post('/admin/coupons', [$field => $bad] + ['code' => 'NEU1', 'type' => 'percent', 'value' => '5', 'is_active' => '1']);
    check("coupon form refuses $field = $bad", $boss->has('flash-error') && !row("SELECT 1 x FROM coupons WHERE code = 'NEU1'"));
}
$boss->get('/admin/coupons')->post('/admin/coupons', ['code' => 'zehn', 'type' => 'percent', 'value' => '5']);
check('coupon codes are unique', $boss->has('flash-error'));
$guesser = browser();
$add($guesser, $book);
for ($i = 0; $i < 21; $i++) {
    $guesser->get('/cart')->post('/cart/coupon', ['code' => "RATEN$i"]);
}
check('coupon: no trying out codes', !$code($guesser, 'ALLES')->has('text-success'));
$pdo->exec("DELETE FROM login_attempts WHERE identifier LIKE '%#coupon'");

// Wishlist
$visitor->get('/product/buch')->post('/account/wishlist', ['product_id' => $book]);
check('wishlist needs an account', str_ends_with($visitor->location(), '/login'));
$ruth->get('/product/buch')->post('/account/wishlist', ['product_id' => $book])->follow();
check('wishlist: marked and listed', $ruth->has('bi-heart-fill') && $ruth->get('/account/wishlist')->has('/product/buch'));
$ruth->post('/account/wishlist', ['product_id' => $book, 'remove' => '1', 'back' => 'list'])->follow();
check('wishlist: removed', !$ruth->has('/product/buch'));
$ruth->get('/product/buch')->post('/account/wishlist', ['product_id' => $book]);

// Reviews
$review = fn (Browser $b, array $f) => $b->get('/product/buch')->post('/product/buch/review', $f);
same('review: not before the goods were sent', 403, $review($ruth, ['rating' => 5])->status);
ok('order:update', $first['id'], '--status=shipped');
same('review: not for others', 403, $review($anna, ['rating' => 1])->status);
check('review: form offered', $ruth->get('/product/buch')->has('name="rating"') && !$visitor->get('/product/buch')->has('name="rating"'));
$review($ruth, ['rating' => 9]);
same('review: 1 to 5 stars', null, row('SELECT id FROM product_reviews')['id'] ?? null);
$review($ruth, ['rating' => 4, 'review_text' => 'Gut <script>alert(1)</script>']);
check('review: not shown before it was approved', !$visitor->get('/product/buch')->has('Ruth P.'));
$reviewId = (int)row('SELECT id FROM product_reviews')['id'];
check('review: dashboard counts it', $boss->get('/admin')->has('/admin/reviews'));
$boss->get('/admin/reviews')->post("/admin/reviews/$reviewId", ['decision' => 'approved']);
check('review: shown, escaped, without the full name', $visitor->get('/product/buch')->has('Ruth P.') && $visitor->has('Gut &lt;script&gt;') && !$visitor->has('Ruth Probe'));
check('review: stars in the list', $visitor->get('/search?q=Buch')->has('bi-star-fill'));
$review($ruth, ['rating' => 1, 'review_text' => 'Doch nicht']);
same('review: a changed one waits again', ['pending', 0], [row('SELECT status s FROM product_reviews')['s'], (int)row("SELECT COUNT(*) n FROM product_reviews WHERE status = 'approved' AND product_id = $book")['n']]);
ok('review:approve', $reviewId);
same('review: average', 1.0, (float)row("SELECT AVG(rating) a FROM product_reviews WHERE status = 'approved' AND product_id = $book")['a']);
ok('setting:set', 'reviews_enabled', '0');
check('review: can be switched off', !$visitor->get('/product/buch')->has('id="reviews"') && $review($ruth, ['rating' => 5])->status === 403);
ok('setting:set', 'reviews_enabled', '1');

// Order again
$pdo->exec("UPDATE products SET stock_quantity = 0 WHERE id = $book");
$ruth->get('/order/' . $free['order_number'])->post('/order/' . $free['order_number'] . '/again')->follow();
check('order again: in the cart', $ruth->has('value="3"'));
$ruth->get('/order/' . $nothing['order_number'])->post('/order/' . $nothing['order_number'] . '/again')->follow();
$pdo->exec("UPDATE products SET stock_quantity = 50 WHERE id = $book");
check('order again: says what is sold out', $ruth->has('verfügbar: Buch') || $ruth->has('in part: Buch'), substr($ruth->body, (int)strpos($ruth->body, 'flash'), 300));
same('order again: only your own', 404, $anna->get('/contact')->post('/order/' . $free['order_number'] . '/again')->status);

// Data protection
$data = $ruth->get('/account/export')->body;
check('export: wishlist and review', str_contains($data, 'Doch nicht') && str_contains($data, '"wishlist"') && str_contains($data, 'MINUS5'));
$ruth->get('/account/delete')->post('/account/delete', ['password' => 'customer-password', 'confirm' => '1']);
same('deleted with the customer: review, stars, wishlist', [0, 0, 0], array_map(intval(...), array_values(row("SELECT (SELECT COUNT(*) FROM product_reviews), (SELECT COUNT(*) FROM product_reviews WHERE product_id = $book), (SELECT COUNT(*) FROM wishlist_items)"))));
mails();

// ------------------------------- search engines and smaller images
$meta = function (string $page, string $pattern): array {
    preg_match_all($pattern, browser()->get($page)->body, $m);
    return $m[1];
};
$canonical = '~<link rel="canonical" href="([^"]*)">~';
$big = imagecreatetruecolor(1000, 500);
imagejpeg($big, "$tmp/gross.jpg");
$imageId = ok('image:add', 'BUCH', "$tmp/gross.jpg")['id'];
ok('product:update', $book, '--short=Ein "gutes" Buch & mehr </script><b>');
same('canonical address, also of pages and languages', ["$base/product/buch", "$base/product/buch?lang=en", "$base/"], [
    $meta('/product/buch?x=1', $canonical)[0] ?? '', $meta('/product/buch?lang=en', $canonical)[0] ?? '', $meta('/?sort=price_asc', $canonical)[0] ?? '',
]);
same('description', ['Ein &quot;gutes&quot; Buch &amp; mehr'], $meta('/product/buch', '~<meta name="description" content="([^"]*)">~'));
same('every language is linked', ['de', 'en', 'es', 'fr', 'nl', 'pl'], $meta('/product/buch', '~<link rel="alternate" hreflang="(..)"~'));
$data = array_map(fn ($json) => json_decode($json, true), $meta('/product/buch', '~<script type="application/ld\+json">(.*?)</script>~s'));
same('structured data: product and price', ['Product', 'BreadcrumbList', 'BUCH', '10.70', 'https://schema.org/InStock'], [$data[0]['@type'] ?? '', $data[1]['@type'] ?? '', $data[0]['sku'] ?? '', $data[0]['offers']['price'] ?? '', $data[0]['offers']['availability'] ?? '']);
foreach (['/cart', '/login', '/search?q=Buch', '/?q=Buch', '/product/gibt-es-nicht', '/withdrawal'] as $page) {
    check("not for search engines: $page", $meta($page, '~(<meta name="robots" content="noindex">)~') !== [] && $meta($page, $canonical) === []);
}
$map = simplexml_load_string($visitor->get('/sitemap.xml')->body);
$locations = [];
foreach ($map->url ?? [] as $url) {
    $locations[] = (string)$url->loc;
}
check('sitemap: home page, products, pages', in_array("$base/", $locations, true) && in_array("$base/product/buch", $locations, true) && in_array("$base/page/legal-notice", $locations, true), $locations);
same('sitemap: every address works', [], array_values(array_filter($locations, fn ($url) => $visitor->get(substr($url, strlen($base)))->status !== 200)));
same('sitemap: nothing that is not for sale', (int)row("SELECT COUNT(*) n FROM products WHERE status = 'active' AND (available_from IS NULL OR available_from <= NOW()) AND (available_until IS NULL OR available_until >= NOW())")['n'], count(preg_grep('~/product/~', $locations)));
check('robots.txt', $visitor->get('/robots.txt')->has("Sitemap: $base/sitemap.xml"));
preg_match('~/uploads/products/thumbs/400/([^" ]+)~', $visitor->get('/search?q=Buch')->body, $m);
$thumb = $m[0] ?? '/none';
$size = @getimagesizefromstring($visitor->get($thumb)->body) ?: [0, 0, 'mime' => ''];
same('smaller image: 400 wide, in proportion', [400, 200, 'image/jpeg'], [$size[0], $size[1], $size['mime']]);
check('smaller image: kept as a file', is_file("$shop$thumb"));
same('smaller image: only the sizes offered', 302, $visitor->get(str_replace('/400/', '/401/', $thumb))->status);
same('smaller image: nothing else', [404, 404], [$visitor->get('/uploads/products/thumbs/400/..%2f..%2f..%2fconfig%2fconfig.php')->status, $visitor->get('/uploads/products/thumbs/400/.htaccess')->status]);
ok('image:delete', $imageId, '--yes');
clearstatcache();
check('smaller image: deleted with the image', !is_file("$shop$thumb"));

// ------------------------------- customer service, two-factor, own account
require_once "$shop/src/Support/Totp.php";
require_once "$shop/src/Support/QrCode.php";
same('QR: error correction (example of the standard)', [196, 35, 39, 119, 235, 215, 231, 226, 93, 23], ShopRex\Support\QrCode::errorCorrection([32, 91, 11, 120, 209, 114, 220, 77, 67, 64, 236, 17, 236, 17, 236, 17], 10));
same('TOTP: example of RFC 6238', ['287082', '081804'], [ShopRex\Support\Totp::code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 1), ShopRex\Support\Totp::code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', intdiv(1111111109, 30))]);
ok('admin:create', '--username=service', '--email=service@example.com', '--password=service-password', '--role=support');
$service = browser();
$service->get('/admin/login')->post('/admin/login', ['username' => 'service', 'password' => 'service-password']);
foreach (['' => 200, '/orders' => 200, "/orders/{$own['id']}" => 200, '/withdrawals' => 200, '/rma-tickets' => 200, '/contact-messages' => 200, '/account' => 200, '/orders/create' => 302, '/products' => 302, '/finance' => 302, '/customers' => 302, '/settings' => 302, '/admins' => 302, '/maintenance' => 302] as $path => $expected) {
    same("customer service: /admin$path", $expected, $service->get("/admin$path")->status);
}
$service->get("/admin/orders/{$own['id']}");
$service->get('/admin/orders');
check('customer service: menu with its own groups only', substr_count($service->body, 'class="admin-nav-group"') === 2 && preg_match('~/admin/orders" class="active" aria-current="page">~', $service->body) === 1);
check('customer service: no links to closed pages on the dashboard', !preg_match('~href="[^"]*/admin/(products|settings)~', $service->get('/admin')->body));
$service->get("/admin/orders/{$own['id']}");
check('customer service sees orders without forms to change them', !$service->has('name="payment_status"') && !$service->has('editItemRows') && !$service->has('/cancel"') && !$service->has('/refund"'));
$before = row("SELECT status, payment_status FROM orders WHERE id = {$own['id']}");
foreach (['', '/items', '/cancel', '/refund'] as $part) {
    $service->get("/admin/account")->post("/admin/orders/{$own['id']}$part", ['status' => 'cancelled', 'payment_status' => 'refunded', 'amount' => '1', 'refund_count' => 0]);
}
same('customer service cannot change orders', $before, row("SELECT status, payment_status FROM orders WHERE id = {$own['id']}"));
check('no revenue for customer service', !$service->get('/admin')->has('€'));

$service->get('/admin/account')->post('/admin/account/two-factor', ['action' => 'start', 'current_password' => 'falsch']);
check('two-factor: needs the password', !$service->has('value="confirm"'));
$service->get('/admin/account')->post('/admin/account/two-factor', ['action' => 'start', 'current_password' => 'service-password']);
preg_match('~<code[^>]*>([A-Z2-7 ]+)</code>~', $service->body, $m);
$secret = str_replace(' ', '', $m[1] ?? '');
check('two-factor: key and QR code', strlen($secret) === 32 && $service->has('<svg'));
$code = fn (int $shift = 0) => ShopRex\Support\Totp::code($secret, intdiv(time(), 30) + $shift);
$service->post('/admin/account/two-factor', ['action' => 'confirm', 'code' => $code(9)]);
check('two-factor: wrong code does not turn it on', $service->has('flash-error') && row("SELECT totp_secret s FROM admin_users WHERE username = 'service'")['s'] === null);
$service->post('/admin/account/two-factor', ['action' => 'confirm', 'code' => $code(-1)]);
preg_match_all('~\b[A-Z2-7]{5}-[A-Z2-7]{5}\b~', $service->body, $m);
$recovery = $m[0];
same('two-factor: ten recovery codes', 10, count($recovery));
$signIn = function (string $code) use ($base): array {
    $b = browser();
    $b->get('/admin/login')->post('/admin/login', ['username' => 'service', 'password' => 'service-password']);
    $inside = $b->get('/admin')->status;
    $b->get('/admin/login/code')->post('/admin/login/code', ['code' => $code]);
    return [$inside, $b->get('/admin')->status];
};
same('password alone does not sign in, the code does, and only once', [[302, 200], [302, 302]], [$signIn($now = $code()), $signIn($now)]);
same('recovery code works once', [[302, 200], [302, 302]], [$signIn(strtolower($recovery[0])), $signIn($recovery[0])]);
foreach (range(1, 4) as $i) {
    $signIn('000000');
}
same('guessing codes is stopped', [302, 302], $signIn($recovery[1]));
$pdo->exec('DELETE FROM login_attempts');
same('code page needs the password first', 302, browser()->get('/admin/login/code')->status);

mails();
$forgot = browser();
$forgot->get('/admin/forgot-password?lang=de')->post('/admin/forgot-password', ['email' => 'nobody@example.com']);
same('forgotten password: unknown address, same answer, no email', [true, 0], [$forgot->has('<p>'), count(mails())]);
$forgot->get('/admin/forgot-password')->post('/admin/forgot-password', ['email' => 'service@example.com']);
$mail = mailTo('service@example.com', 'Passwort');
preg_match('~/admin/reset-password\?token=\w+~', $mail['Text'], $link);
$forgot->get($link[0])->post('/admin/reset-password', ['token' => substr($link[0], -64), 'password' => 'service-second', 'password_confirm' => 'anders']);
check('passwords must match', $forgot->has('flash-error'));
$forgot->post('/admin/reset-password', ['token' => substr($link[0], -64), 'password' => 'service-second', 'password_confirm' => 'service-second']);
same('link works once, other sessions end, the code is still needed', [true, 302, 302], [browser()->get($link[0])->has('flash-error'), $service->get('/admin')->status, $forgot->get('/admin/login')->post('/admin/login', ['username' => 'service', 'password' => 'service-second'])->get('/admin')->status]);
$boss->get('/admin/admins?edit=' . row("SELECT id FROM admin_users WHERE username = 'service'")['id']);
check('Super Admin can turn it off', $boss->has('name="reset_two_factor"') && !$boss->has($secret));
ok('admin:update', 'service', '--reset-two-factor');
$service = browser();
$service->get('/admin/login')->post('/admin/login', ['username' => 'service', 'password' => 'service-second']);
same('sign-in without a code again', 200, $service->get('/admin/account')->status);
$service->post('/admin/account/password', ['current_password' => 'service-second', 'new_password' => 'service-third', 'new_password_confirm' => 'service-third']);
same('own password changed, still signed in', [302, 200], [$service->status, $service->get('/admin')->status]);
mails();

// ------------------------------------------- profile, guest withdrawal
$lena = browser();
$lena->get('/register?lang=de')->post('/register', ['first_name' => 'Lena', 'last_name' => 'Alt', 'email' => 'lena@example.com', 'password' => 'lenas-password', 'terms' => '1'])->follow();
mails();
same('profile needs a login', 302, browser()->get('/account/profile')->status);
$lena->get('/account/profile')->post('/account/profile', ['first_name' => '<b>Lena</b>', 'last_name' => 'Neu', 'phone' => '0123'])->follow();
check('details saved and escaped', $lena->has('value="Neu"') && $lena->has('&lt;b&gt;Lena') && !$lena->has('<b>Lena'));
$lena->post('/account/profile', ['first_name' => '', 'last_name' => 'X']);
same('empty name refused', 'Neu', row("SELECT last_name n FROM customers WHERE email = 'lena@example.com'")['n']);
$lena->post('/account/address', ['full_name' => 'Lena Neu', 'address_line1' => 'Gasse 5', 'postal_code' => '54321', 'city' => 'Altort', 'country' => 'Austria'])->follow();
$lenaAddress = (int)row("SELECT id FROM customer_addresses ORDER BY id DESC LIMIT 1")['id'];
$anna->get('/account/profile')->post('/account/address', ['id' => $lenaAddress, 'full_name' => 'Hack', 'address_line1' => 'x', 'postal_code' => '1', 'city' => 'x', 'country' => 'x']);
$anna->post('/account/address/delete', ['id' => $lenaAddress]);
same("someone else's address is safe", ['Lena Neu', 302], [row("SELECT full_name n FROM customer_addresses WHERE id = $lenaAddress")['n'] ?? '', $anna->get("/account/address?id=$lenaAddress")->status]);
$add($lena, $lamp);
check('checkout is filled in', $lena->get('/checkout')->has('value="Gasse 5"') && $lena->has('value="Austria"'));
$lena->post('/checkout', $address + ['email' => 'lena@example.com', 'payment_method' => 'bank_transfer', 'save_address' => '1']);
same('address saved at the checkout', 2, (int)row('SELECT COUNT(*) n FROM customer_addresses a JOIN customers c ON c.id = a.customer_id WHERE c.email = "lena@example.com"')['n']);
mails();
$other = browser()->get('/login');
$other->post('/login', ['email' => 'lena@example.com', 'password' => 'lenas-password']);
$lena->get('/account/profile')->post('/account/password', ['current_password' => 'falsch', 'new_password' => 'lenas-second', 'new_password_confirm' => 'lenas-second']);
check('wrong current password refused', $lena->has('alert-danger') && $other->get('/account')->status === 200);
$lena->post('/account/password', ['current_password' => 'lenas-password', 'new_password' => 'lenas-second', 'new_password_confirm' => 'lenas-second'])->follow();
same('password changed, other devices signed out', [200, 302], [$lena->get('/account')->status, $other->get('/account')->status]);
$lena->get('/account/profile')->post('/account/email', ['email' => 'eva@example.com', 'current_password' => 'lenas-second'])->follow();
same('an address in use gets no email', 0, count(mails()));
$lena->post('/account/email', ['email' => 'lena.neu@example.com', 'current_password' => 'falsch']);
same('email change needs the password', 0, count(mails()));
$lena->get('/account/profile')->post('/account/email', ['email' => 'lena.neu@example.com', 'current_password' => 'lenas-second']);
$mail = mailTo('lena.neu@example.com', 'E-Mail-Adresse');
preg_match('~/account/email/confirm\?token=\w+~', $mail['Text'], $link);
$scanner = browser()->get($link[0]);
same('opening the link changes nothing yet', 1, (int)row("SELECT COUNT(*) n FROM customers WHERE email = 'lena@example.com'")['n']);
$scanner->post('/account/email/confirm', ['token' => substr($link[0], -64)]);
same('confirmed', 1, (int)row("SELECT COUNT(*) n FROM customers WHERE email = 'lena.neu@example.com'")['n']);
mailTo('lena@example.com', 'E-Mail-Adresse');
check('the link works once', browser()->get($link[0])->has('alert-danger'));

$stranger = browser()->get('/?lang=de');
$add($stranger, $lamp);
$stranger->get('/checkout')->post('/checkout', $address + ['email' => 'Gast2@example.com', 'payment_method' => 'bank_transfer']);
$bought = lastOrder();
mails();
$guest2 = browser()->get('/withdrawal?lang=de');
check('withdrawal link on every page', browser()->get('/')->has('/withdrawal"'));
$guest2->post('/withdrawal', ['order_number' => $bought['order_number'], 'email' => 'falsch@example.com']);
check('wrong email address', $guest2->has('alert-danger') && $guest2->get("/withdrawal/{$bought['order_number']}")->status === 302);
$guest2->get('/withdrawal')->post('/withdrawal', ['order_number' => $bought['order_number'], 'email' => 'gast2@example.com'])->follow();
check('order found', $guest2->status === 200 && $guest2->has('Lampe') && $guest2->has('noch nicht versendet'));
check('this does not open the order itself', $guest2->get("/order/{$bought['order_number']}")->status === 403);
$pdo->exec("UPDATE orders SET created_at = NOW() - INTERVAL 60 DAY WHERE id = {$bought['id']}");
$guest2->get("/withdrawal/{$bought['order_number']}")->post("/withdrawal/{$bought['order_number']}", ['items' => [(int)row("SELECT id FROM order_items WHERE order_id = {$bought['id']}")['id']]])->follow();
check('an order that was never shipped can be withdrawn from after 60 days', $guest2->has('übermittelt'), $guest2->body);
$mail = mailTo('Gast2@example.com', $bought['order_number']);
check('confirmation names item, number and time', str_contains($mail['Text'], 'Lampe') && str_contains($mail['Text'], 'WD-') && preg_match('/ist am \d\d\.\d\d\.\d{4} \d\d:\d\d/', $mail['Text']), $mail['Text']);
check('back office shows it', $boss->get('/admin/withdrawals')->status === 200 && $boss->has($bought['order_number']));
mails();
$id = (int)row('SELECT id FROM withdrawal_requests ORDER BY id DESC LIMIT 1')['id'];
$boss->get("/admin/withdrawals/$id")->post("/admin/withdrawals/$id", ['status' => 'approved', 'admin_notes' => '', 'notify_customer' => '1']);
check('guests are addressed by name in the decision', str_contains(mails()[0]['HTML'] ?? '', row("SELECT shipping_name n FROM orders WHERE id = {$bought['id']}")['n']));
$pdo->exec("UPDATE orders SET shipped_at = NOW() - INTERVAL 60 DAY WHERE id = (SELECT id FROM (SELECT MAX(o.id) id FROM orders o JOIN customers c ON c.id = o.customer_id WHERE c.email = 'lena.neu@example.com') x)");
$lenaOrder = row("SELECT o.order_number n FROM orders o JOIN customers c ON c.id = o.customer_id WHERE c.email = 'lena.neu@example.com'")['n'];
check('too late after delivery', $lena->get("/withdrawal/$lenaOrder")->has('alert-warning'));
mails();

// ------------------------------------------------------- database update
file_put_contents("$shop/sql/upgrade-99.01.sql", 'ALTER TABLE products ADD COLUMN test_a INT NULL;');
same('update waiting: shop closed', [503, 503], [browser()->get('/')->status, browser()->get('/cart')->status]);
same('update waiting: signing in works', 200, browser()->get('/admin/login')->status);
$boss->get('/admin/orders');
check('update waiting: administrators are sent to it', str_ends_with($boss->location(), '/admin/update'), $boss->location());
same('update waiting: managers are told', 503, $helper->get('/admin/orders')->status);
$boss->get('/admin/update')->post('/admin/update', ['csrf_token' => 'wrong']);
same('update needs the form token', 503, browser()->get('/')->status);
$boss->get('/admin/update')->post('/admin/update')->follow();
check('update done', $boss->has('99.01') && browser()->get('/')->status === 200);
same('update: not for managers', 302, $helper->get('/admin/update')->status);
unlink("$shop/sql/upgrade-99.01.sql");

// ------------------------------------------------------------ maintenance
$shopRoutes = array_filter(ok('route:list'), fn ($r) => !str_starts_with($r['path'], '/admin'));
/** Opens every shop page, returns those that did not answer with the maintenance page. */
$openPages = function (Browser $b) use ($shopRoutes): array {
    $open = [];
    foreach ($shopRoutes as $route) {
        $path = preg_replace('/\{\w+\}/', 'x', $route['path']);
        $route['method'] === 'GET' ? $b->get($path) : $b->post($path, ['csrf_token' => 'x']);
        if ($b->status !== 503) {
            $open[] = "{$route['method']} {$route['path']}";
        }
    }
    sort($open);
    return $open;
};
$helper->get('/admin/maintenance');
same('maintenance: not for managers', 302, $helper->status);
browser()->post('/admin/maintenance', ['mode' => 'full', 'csrf_token' => 'x']);
$boss->get('/admin/maintenance')->post('/admin/maintenance', ['mode' => 'full', 'csrf_token' => 'wrong']);
same('maintenance: not without login or form token', 200, browser()->get('/')->status);
$boss->get('/admin/maintenance')->post('/admin/maintenance', ['mode' => 'kaputt']);
check('maintenance: unknown state refused', $boss->has('flash-error') && browser()->get('/')->status === 200);
$boss->get('/admin/maintenance')->post('/admin/maintenance', ['mode' => 'full', 'texts' => ['full' => ['de' => ['title' => str_repeat('x', 201)]]]]);
check('maintenance: too long text refused, nothing closed', $boss->has('200') && $boss->has('flash-error') && browser()->get('/')->status === 200);

$shopper = browser();
$add($shopper, $lamp);
$late = $buy($payer, 'paypal');
$lateId = basename($payer->location());
// refunds
$ledger = fn (array $order) => round((float)row("SELECT SUM(amount) s FROM transactions WHERE order_id = {$order['id']}")['s'], 2);
$total = round((float)$pp['total'], 2);
$page = "/admin/orders/{$pp['id']}";
$helper->get($page);
check('managers cannot refund', !$helper->has('name="refund_count"') && $helper->post("$page/refund", ['amount' => '1', 'refund_count' => 0])->status === 302 && !row("SELECT id FROM refunds WHERE order_id = {$pp['id']}"));
$boss->get($page)->post("$page/refund", ['amount' => '5,00', 'reason' => '<b>Kratzer</b>', 'refund_count' => 0]);
same('partial refund', ['paid', round($total - 5, 2), [5.0]], [$status($pp), $ledger($pp), array_values(payment($ppId)['refunds'])]);
$boss->get($page)->post("$page/refund", ['amount' => '5.00', 'refund_count' => 0])->follow();
same('double click pays once', 1, count(payment($ppId)['refunds']));
check('refund shown, reason escaped', $boss->has('&lt;b&gt;Kratzer') && !$boss->has('<b>Kratzer'));
foreach ([(string)$total, '0', '-3', 'abc'] as $bad) {
    $boss->get($page)->post("$page/refund", ['amount' => $bad, 'refund_count' => 1]);
}
same('impossible amounts refused', 1, count(payment($ppId)['refunds']));
$stockBefore = row("SELECT SUM(stock_quantity) n FROM products")['n'];
$boss->get($page)->post("$page/cancel", ['refund' => '1', 'refund_count' => 1])->follow();
same('cancelling refunds the rest', ['refunded', 0.0, $total], [$status($pp), $ledger($pp), round(array_sum(payment($ppId)['refunds']), 2)]);
check('and returns the stock', row("SELECT SUM(stock_quantity) n FROM products")['n'] > $stockBefore);
$page = "/admin/orders/{$hooked['id']}";
$total = round((float)$hooked['total'], 2);
payment($hookId, ['refund_mode' => 'refuse']);
$boss->get($page)->post("$page/cancel", ['refund' => '1', 'refund_count' => 0]);
same('refused refund: order is not cancelled', ['paid', 'failed', $total], [$status($hooked), row("SELECT status s FROM refunds WHERE order_id = {$hooked['id']}")['s'], $ledger($hooked)]);
check('order still open', row("SELECT status s FROM orders WHERE id = {$hooked['id']}")['s'] !== 'cancelled');
payment($hookId, ['refund_mode' => 'lost']);
$boss->get($page)->post("$page/refund", ['amount' => (string)$total, 'refund_count' => 1])->follow();
check('lost answer: pending, can be asked again', $boss->has('value="retry"') && $ledger($hooked) === $total);
$open = row("SELECT id FROM refunds WHERE status = 'pending'")['id'];
$boss->get($page)->post("$page/refund", ['amount' => '1', 'refund_count' => 2]);
payment($hookId, ['refund_mode' => '']);
$boss->get($page)->post("$page/refund/$open", ['action' => 'retry']);
same('asked again: paid back once, booked once', ['refunded', 0.0, [$total]], [$status($hooked), $ledger($hooked), array_values(payment($hookId)['refunds'])]);
$boss->get($page)->post("$page/refund/$open", ['action' => 'completed']);
same('a settled refund stays settled', 0.0, $ledger($hooked));
$last = $buy($payer, 'paypal');
$lastId = basename($payer->location());
payment($lastId, ['status' => 'APPROVED']);
$hook('paypal', ['resource' => ['id' => $lastId]]);
ok('order:refund', $last['order_number'], '--amount=2', '--yes');
$boss->get("/admin/orders/{$last['id']}")->post("/admin/orders/{$last['id']}", ['status' => 'processing', 'payment_status' => 'refunded']);
same('recorded by hand after a partial refund: only the rest is booked', 0.0, $ledger($last));
$settle = $buy($payer, 'credit_card');
$settleId = basename($payer->location());
payment($settleId, ['status' => 'complete', 'refund_mode' => 'lost']);
$hook('stripe', ['data' => ['object' => ['id' => $settleId]]]);
fails('eindeutig', 'order:refund', $settle['order_number'], '--amount=2', '--yes');
ok('order:settle-refund', $settle['order_number'], (string)row("SELECT MAX(id) n FROM refunds")['n'], '--result=failed');
same('recorded as not refunded', ['paid', round((float)$settle['total'], 2)], [$status($settle), $ledger($settle)]);
mails();

// ------------------------------------------------------ digital products
$book = (int)ok('product:create', '--name=Handbuch', '--sku=EBUCH', '--price=10', '--stock=0', '--weight=50', '--status=active', '--digital')['id'];
$bookUrl = '/product/' . row("SELECT slug FROM products WHERE id = $book")['slug'];
$reader = browser();
check('a download without a file cannot be bought', $reader->get($bookUrl)->has('disabled') && !$add($reader, $book)->get('/cart')->has('Handbuch'));
check('the product form warns about that', $boss->get("/admin/products/$book/edit")->has('name="is_digital" value="1" style="width:auto;" checked') && $boss->has("/admin/products/$book/files"));
// The files can be chosen while the product is created
file_put_contents("$tmp/teil1.pdf", 'Teil 1');
file_put_contents("$shop/storage/incoming/Teil 2.zip", 'Teil 2');
$new = ['name' => 'Kurs', 'price_input' => '5', 'price_entry_mode' => 'net', 'status' => 'active', 'files[0]' => new CURLFile("$tmp/teil1.pdf", 'application/pdf', 'Teil 1.pdf'), 'incoming[0]' => 'Teil 2.zip'];
check('new product: offers files for a download', $boss->get('/admin/products/create')->has('name="files[]"') && $boss->has('value="Teil 2.zip"') && $boss->has('id="digitalFiles" style="margin-top:14px;" hidden'));
$boss->post('/admin/products/create', ['sku' => '', 'is_digital' => '1'] + $new);
check('new product: an error asks to choose the files again', $boss->has('noch einmal aus') && !$boss->has('id="digitalFiles" style="margin-top:14px;" hidden') && is_file("$shop/storage/incoming/Teil 2.zip"));
$boss->get('/admin/products/create')->post('/admin/products/create', ['sku' => 'KURS', 'is_digital' => '1'] + $new);
check('new product: saved with its files at once', $boss->follow()->has('Artikel gespeichert') && !$boss->has('hat noch keine Datei') && $boss->has('Teil 1.pdf, Teil 2.zip'), $boss->status);
same('new product: both files are there', ['Teil 1.pdf', 'Teil 2.zip'], $pdo->query("SELECT file_name FROM product_files f JOIN products p ON p.id = f.product_id WHERE p.sku = 'KURS' ORDER BY f.id")->fetchAll(PDO::FETCH_COLUMN));
$boss->get('/admin/products/create')->post('/admin/products/create', ['sku' => 'KEINKURS'] + $new)->follow();
same('not a digital product: no files', 0, (int)row("SELECT COUNT(*) n FROM product_files f JOIN products p ON p.id = f.product_id WHERE p.sku = 'KEINKURS'")['n']);
$pdo->exec("DELETE FROM products WHERE sku IN ('KURS', 'KEINKURS')");

$content = random_bytes(1500000);
file_put_contents("$tmp/book.bin", $content);
$files = "/admin/products/$book/files";
$boss->get($files)->post($files, ['action' => 'upload', 'file' => new CURLFile("$tmp/book.bin", 'application/pdf', 'Größe 1:2 <b>.pdf')])->follow();
$file = row("SELECT * FROM product_files WHERE product_id = $book");
same('file uploaded, name cleaned', ['Größe 1-2 -b-.pdf', 1500000], [$file['file_name'], (int)$file['file_size']]);
check('stored under a name that says nothing', preg_match('/^[0-9a-f]{32}$/', $file['stored_name']) && md5_file("$shop/storage/downloads/{$file['stored_name']}") === md5($content));
same('not reachable from outside', true, str_contains((string)file_get_contents("$shop/storage/.htaccess"), 'Require all denied'));
foreach ([3000000 => 'upload_max_filesize', 9000000 => 'post_max_size'] as $size => $limit) {
    file_put_contents("$tmp/big.bin", str_repeat('x', $size));
    check("more than $limit: a clear message", $boss->get($files)->post($files, ['action' => 'upload', 'file' => new CURLFile("$tmp/big.bin", 'application/zip', 'big.zip')])->follow()->has('Die Datei ist zu groß'), $boss->status);
}
file_put_contents("$tmp/empty.bin", '');
check('an empty file is refused', $boss->get($files)->post($files, ['action' => 'upload', 'file' => new CURLFile("$tmp/empty.bin", 'application/zip', 'e.zip')])->follow()->has('Die Datei ist leer'));
file_put_contents("$shop/storage/incoming/Film.mp4", 'video');
check('a file left by FTP is offered', $boss->get($files)->has('<option>Film.mp4</option>'));
check('only files from that folder', $boss->post($files, ['action' => 'upload', 'incoming' => '../../config/installed.php'])->follow()->has('Bitte eine Datei auswählen') && is_file("$shop/config/installed.php"));
$boss->post($files, ['action' => 'upload', 'incoming' => 'Film.mp4'])->follow();
same('taken from there', [2, false], [(int)row("SELECT COUNT(*) n FROM product_files WHERE product_id = $book")['n'], is_file("$shop/storage/incoming/Film.mp4")]);
same('support cannot manage files', 302, $service->get($files)->status);
check('another product\'s file cannot be deleted', $boss->get("/admin/products/$lamp/files")->post("/admin/products/$lamp/files", ['action' => 'delete', 'file_id' => $file['id']])->follow()->has('gibt es nicht'));

check('product page: files, size and terms, no stock', $reader->get($bookUrl)->has('Größe 1-2 -b-.pdf (1,4 MB)') && $reader->has('bis zu 10 Downloads je Datei · verfügbar für 365 Tage') && !$reader->has('Ausverkauft') && !$reader->has('bi-truck') && !$reader->has('zzgl. Versand') && $reader->has('schema.org/InStock'));
$add($reader, $book);
check('cart: no shipping', $reader->get('/cart')->has('Handbuch') && !$reader->has('Versand</span>') && !$reader->has('Versandkosten</span>'));
$reader->get('/checkout');
check('checkout: consent, not ticked; billing address; no shipping method', preg_match('/<input[^>]*name="download_consent"[^>]*>/', $reader->body, $m) && !str_contains($m[0], 'checked') && $reader->has('Rechnungsadresse') && !$reader->has('name="shipping_method_id"'));
$orders = (int)row('SELECT COUNT(*) n FROM orders')['n'];
$digital = ['email' => 'leser@example.com', 'payment_method' => 'paypal'] + $address;
check('no order without the consent', $reader->post('/checkout', $digital)->follow()->has('Bitte stimmen Sie') && (int)row('SELECT COUNT(*) n FROM orders')['n'] === $orders);
mails();
$reader->get('/checkout')->post('/checkout', $digital + ['download_consent' => '1']);
$order = lastOrder();
same('order: no shipping costs, no stock taken, consent noted', ['0.00', null, 0, true], [$order['shipping_cost'], $order['shipping_method_id'], stock($book), $order['download_consent_at'] !== null]);
$paypal = basename($reader->location());
$mail = mailTo('leser@example.com', 'eingegangen');
check('confirmation: consent in writing, no shipping line, no link yet', str_contains($mail['HTML'], 'ausdrücklich zugestimmt') && !str_contains($mail['HTML'], '>Versand') && !str_contains($mail['HTML'], '/download/'));
check('unpaid: no link on the page', $reader->get("/order/{$order['order_number']}")->has('sobald die Zahlung eingegangen ist') && !$reader->has('/download/'));
check('unpaid: can still be withdrawn from', $reader->get("/withdrawal/{$order['order_number']}")->has('name="items[]"'));
mails();
payment($paypal, ['status' => 'APPROVED']);
$reader->get("/checkout/capture?gateway=paypal&order={$order['order_number']}&action=capture&token=$paypal")->follow();
$hook('paypal', ['resource' => ['id' => $paypal]]);
$order = row("SELECT * FROM orders WHERE id = {$order['id']}");
same('paid: released, completed, withdrawal period begun', ['paid', 'completed', true, true], [$order['payment_status'], $order['status'], $order['shipped_at'] !== null, $order['downloads_until'] > date('Y-m-d', time() + 360 * 86400)]);
$mail = mailTo('leser@example.com', 'Downloads');
$link = "/download/{$order['download_token']}";
check('email with files and link, once', str_contains($mail['HTML'], $link) && str_contains($mail['HTML'], 'Film.mp4'));
$any = browser()->get($link);
check('link works for anybody who has it, without login', $any->status === 200 && $any->has('noindex') && $any->has('noch 10-mal') && str_contains($any->headers, 'no-store'));
$itemId = (int)row("SELECT id FROM order_items WHERE order_id = {$order['id']}")['id'];
$fileUrl = "$link/$itemId/{$file['id']}";
check('the page of the order has it too', $reader->get("/order/{$order['order_number']}")->has($fileUrl));
$any->get($fileUrl);
same('the file arrives unchanged', [200, md5($content), 'application/octet-stream'], [$any->status, md5($any->body), preg_match('/^Content-Type: (\S+)/mi', $any->headers, $m) ? $m[1] : '']);
check('as an attachment with its name', str_contains($any->headers, "filename*=UTF-8''Gr%C3%B6%C3%9Fe%201-2%20-b-.pdf") && str_contains($any->headers, 'nosniff'), $any->headers);
$counted = fn () => (int)(row("SELECT SUM(download_count) n FROM order_downloads WHERE order_item_id = $itemId")['n'] ?? 0);
$any->get($fileUrl, [CURLOPT_NOBODY => true, CURLOPT_CUSTOMREQUEST => 'HEAD']);
same('counted once; asking for the headers only does not count', 1, $counted());
foreach (['wrong token' => '/download/' . str_repeat('0', 32) . "/$itemId/{$file['id']}", 'no token' => "/download/x/$itemId/{$file['id']}"] as $what => $url) {
    same($what, 404, $any->get($url)->status);
}
$foreign = (int)ok('product:create', '--name=Geheim', '--sku=GEHEIM', '--price=10', '--status=active', '--digital')['id'];
file_put_contents("$tmp/secret.txt", 'geheim');
$secret = ok('file:add', 'GEHEIM', "$tmp/secret.txt")['id'];
$otherItem = (int)row("SELECT MIN(id) id FROM order_items WHERE order_id != {$order['id']}")['id'];
foreach ([[$itemId, $secret], [$otherItem, $file['id']], [$otherItem, $secret]] as [$i, $f]) {
    same('only what was bought', '/download/', preg_match('~/download/~', $any->get("$link/$i/$f")->location(), $m) ? $m[0] : '');
}
ok('setting:set', 'download_limit', '2');
same('the limit ends it', [200, 302, 2], [$any->get($fileUrl)->status, $any->get($fileUrl)->status, $counted()]);
check('used up: message, no button', $any->follow()->has('kann nicht mehr heruntergeladen werden') && !$any->has($fileUrl) && $any->has('noch 0-mal'));
$orderPage = "/admin/orders/{$order['id']}";
check('back office: count and consent, nothing about shipping', $boss->get($orderPage)->has('2 / 2') && !$boss->has('Lieferschein') && !$boss->has('Lieferadresse') && $boss->has('Rechnungsadresse') && $boss->has('Der sofortigen Bereitstellung') && $boss->has('Erneuern und senden'));
check('support sees it but cannot renew', $service->get($orderPage)->has('2 / 2') && !$service->has('Erneuern und senden') && $service->get('/admin/account')->post("$orderPage/downloads", ['action' => 'renew'])->status === 302 && row("SELECT download_token t FROM orders WHERE id = {$order['id']}")['t'] === $order['download_token']);
mails();
$boss->post("$orderPage/downloads", ['action' => 'renew'])->follow();
$fresh = '/download/' . row("SELECT download_token t FROM orders WHERE id = {$order['id']}")['t'];
check('renewed: new link by email, the old one is dead', $fresh !== $link && str_contains(mailTo('leser@example.com', 'Downloads')['HTML'], $fresh) && $any->get($link)->status === 404 && $any->get($fresh)->has('noch 2-mal'));
$link = $fresh;
$fileUrl = "$link/$itemId/{$file['id']}";
$twins = [browser(), browser(), browser(), browser()];
foreach ($twins as $twin) {
    $twin->get($fileUrl);
}
same('never more than allowed', 2, $counted());
ok('setting:set', 'download_limit', '0');
same('no limit', 200, $any->get($fileUrl)->status);
$pdo->exec("UPDATE orders SET downloads_until = NOW() - INTERVAL 1 MINUTE WHERE id = {$order['id']}");
check('expired', $any->get($link)->has('abgelaufen') && $any->get($fileUrl)->status === 302 && $boss->get($orderPage)->has('Abgelaufen.'));
ok('setting:set', 'download_days', '0');
ok('order:downloads', $order['order_number'], '--renew');
$data = ok('order:downloads', $order['order_number']);
same('renewed without an end', ['open', '', 2], [$data['state'], $data['until'], count($data['files'])]);
ok('order:downloads', $order['order_number'], '--send');
$link = '/download/' . row("SELECT download_token t FROM orders WHERE id = {$order['id']}")['t'];
$fileUrl = "$link/$itemId/{$file['id']}";
check('withdrawal is excluded after the release', ($page = $reader->get("/withdrawal/{$order['order_number']}"))->has('Nicht widerrufbar') && !$page->has('name="items[]"') && !$page->has('name="reason"'));
$reader->post("/withdrawal/{$order['order_number']}", ['items' => [$itemId]]);
same('also if somebody sends it anyway', 0, (int)row("SELECT COUNT(*) n FROM withdrawal_requests WHERE order_id = {$order['id']}")['n']);

// a new version, and a file that got lost
ok('file:replace', (string)$file['id'], "$tmp/secret.txt");
$new = row("SELECT * FROM product_files WHERE id = {$file['id']}");
same('replaced: customers get the new version, the old file is gone', ['geheim', false], [$any->get($fileUrl)->body, is_file("$shop/storage/downloads/{$file['stored_name']}")]);
rename("$shop/storage/downloads/{$new['stored_name']}", "$tmp/lost");
$before = $counted();
same('file missing: no error page, not counted', [302, $before], [$any->get($fileUrl)->status, $counted()]);
fails('1 problem', 'doctor');
rename("$tmp/lost", "$shop/storage/downloads/{$new['stored_name']}");

// with goods, by bank transfer
ok('setting:set', 'download_limit', '10');
ok('setting:set', 'download_days', '365');
$before = [stock($lamp), row("SELECT COUNT(*) n FROM inventory_log WHERE product_id = $book")['n']];
$mixed = browser();
$add($mixed, $book);
$add($mixed, $lamp);
check('mixed cart: shipping for the goods only, 50 kg of book weigh nothing', $mixed->get('/checkout')->has('5,90') && $mixed->has('name="download_consent"') && $mixed->has('Lieferadresse'));
$mixed->post('/checkout', ['payment_method' => 'bank_transfer', 'download_consent' => '1', 'email' => 'beides@example.com'] + $address);
$both = lastOrder();
same('mixed order: shipping and stock of the goods only', ['5.90', $before[0] - 1, 0], [$both['shipping_cost'], stock($lamp), (int)row("SELECT COUNT(*) n FROM inventory_log WHERE product_id = $book AND reference = '{$both['order_number']}'")['n']]);
mails();
$bothPage = "/admin/orders/{$both['id']}";
$boss->get($bothPage)->post($bothPage, ['status' => 'processing', 'payment_status' => 'paid']);
$both = row("SELECT * FROM orders WHERE id = {$both['id']}");
same('marked as paid by hand: released, still to be sent', ['processing', null, true], [$both['status'], $both['shipped_at'], $both['download_token'] !== null]);
mailTo('beides@example.com', 'Downloads');
$note = $pdfText($boss->get('/admin/orders')->post('/admin/orders/bulk', ['ids' => [$both['id']], 'action' => 'delivery'])->body);
check('delivery note: goods only', str_contains($note, 'LAMPE') && !str_contains($note, 'EBUCH'), $note);
check('nothing to print for downloads alone', $boss->get('/admin/orders')->post('/admin/orders/bulk', ['ids' => [$order['id']], 'action' => 'packing'])->follow()->has('nichts zu versenden'));
$bothLink = "/download/{$both['download_token']}";
$boss->get($bothPage)->post("$bothPage/cancel")->follow();
same('cancelled: stock back, downloads blocked', [$before[0], true], [stock($lamp), $any->get($bothLink)->has('storniert oder erstattet')]);
$blocked = (int)row("SELECT id FROM order_items WHERE order_id = {$both['id']} AND is_digital = 1")['id'];
same('the file too', 302, $any->get("$bothLink/$blocked/{$file['id']}")->status);

// orders by the back office; no consent there, so the right of withdrawal stays
mails();
$byHand = ok('order:create', '--email=hand@example.com', '--item=EBUCH:3', '--payment=invoice', '--ship-name=Hand', '--address=Weg 1', '--postal-code=1', '--city=Ort', '--country=Deutschland', "--shipping-method=$shipping")['id'];
same('by hand: no shipping, not released before payment', ['0.00', null], array_values(row("SELECT shipping_cost, download_token FROM orders WHERE id = $byHand")));
ok('order:update', (string)$byHand, '--status=completed');
mailTo('hand@example.com', 'Downloads');
same('on invoice: released once completed; three pieces, three times as many', [30, 'pending'], [ok('order:downloads', (string)$byHand)['files'][0]['left'], row("SELECT payment_status s FROM orders WHERE id = $byHand")['s']]);
$number = row("SELECT order_number n FROM orders WHERE id = $byHand")['n'];
ok('withdrawal:create', $number);
ok('order:items', (string)$byHand, '--add=LAMPE:1', "--shipping-method=$shipping");
same('goods added: shipping, stock', ['5.90', $before[0] - 1], [row("SELECT shipping_cost c FROM orders WHERE id = $byHand")['c'], stock($lamp)]);
ok('order:items', (string)$byHand, '--remove=' . row("SELECT MAX(id) id FROM order_items WHERE order_id = $byHand")['id']);
same('and removed: none, all back', ['0.00', $before[0]], [row("SELECT shipping_cost c FROM orders WHERE id = $byHand")['c'], stock($lamp)]);

// free of charge: released with the order itself
mails();
$pdo->exec("UPDATE products SET discount_type = 'percent', discount_value = 100 WHERE id = $foreign");
$free = browser();
$add($free, $foreign);
$free->get('/checkout')->post('/checkout', ['payment_method' => 'bank_transfer', 'download_consent' => '1', 'email' => 'gratis@example.com'] + $address)->follow();
$order = lastOrder();
check('free download: at once, on the thank-you page', $order['status'] === 'completed' && $free->has("/download/{$order['download_token']}"), $order);
same('two emails: confirmation, then downloads', ['eingegangen', 'Downloads'], array_map(fn ($m) => preg_match('/eingegangen|Downloads/', $m['Subject'], $x) ? $x[0] : $m['Subject'], array_values(array_filter(mails(), fn ($m) => $m['To'][0]['Address'] === 'gratis@example.com'))));

check('lists: no stock for downloads', !$boss->get('/admin/inventory')->has('>Handbuch<') && !array_filter(ok('product:list', '--low-stock'), fn ($p) => $p['sku'] === 'EBUCH'));
check('deleting the product asks about its buyers', $boss->get('/admin/products')->has('Diesen Artikel mit seinen Dateien löschen?'));
$stored = row("SELECT stored_name s FROM product_files WHERE product_id = $foreign")['s'];
ok('product:delete', 'GEHEIM', '--yes');
same('its files go with it, the order stays readable', [false, true], [is_file("$shop/storage/downloads/$stored"), browser()->get("/download/{$order['download_token']}")->has('zurzeit keine Dateien')]);
mails();

// ----------------------------------------------- audit log: staff only
$pdo->exec('DELETE FROM login_attempts');
$pdo->exec('DELETE FROM admin_action_log');
$logged = function () use ($pdo): array {
    $rows = $pdo->query('SELECT username, section, action, subject, result FROM admin_action_log ORDER BY id')->fetchAll(PDO::FETCH_NUM);
    $pdo->exec('DELETE FROM admin_action_log');
    return array_map(fn ($r) => implode('|', $r), $rows);
};
$clerk = browser();
$clerk->get('/admin/login')->post('/admin/login', ['username' => 'service', 'password' => 'falsch']);
browser()->get('/admin/login')->post('/admin/login', ['username' => 'eva@example.com', 'password' => 'geheim']);
browser()->get('/admin/forgot-password')->post('/admin/forgot-password', ['email' => 'service@example.com']);
$eva->get('/contact')->post('/contact', ['name' => 'Eva', 'email' => 'eva@example.com', 'subject' => 'x', 'message' => 'x', 'website' => '']);
browser()->get('/admin/customers');
same('nobody signed in: nothing in the log', [], $logged());
$clerk->get('/admin/login')->post('/admin/login', ['username' => 'service', 'password' => 'service-third']);
$clerk->get('/admin/customers/1/export');
$clerk->get('/admin/account')->post("/admin/orders/{$own['id']}/cancel");
$clerk->get('/admin/orders');
$clerk->get('/admin/logout');
same('sign-in, what is not allowed, sign-out; looking around is not recorded', ['service|login|login||ok', 'service|customers|export||denied', "service|orders|cancel|{$own['order_number']}|denied", 'service|logout|logout||ok'], $logged());
$boss->get('/admin/categories')->post('/admin/categories', ['name' => 'Probe', 'slug' => '', 'parent_id' => '', 'sort_order' => '0', 'is_active' => '1', 'id' => '']);
$category = (int)row("SELECT id FROM categories WHERE name = 'Probe'")['id'];
$boss->get('/admin/categories')->post('/admin/categories', ['delete_id' => $category]);
same('created and deleted, each with its name', ['boss|categories|create|Probe|ok', 'boss|categories|delete|Probe|ok'], $logged());
$boss->get('/admin/coupons')->post('/admin/coupons', ['code' => '!', 'type' => 'percent', 'value' => '5']);
$boss->get("/admin/orders/{$own['id']}")->post("/admin/orders/{$own['id']}/refund", ['amount' => '99999', 'refund_count' => 0]);
$boss->post("/admin/orders/{$own['id']}", ['status' => 'shipped', 'csrf_token' => 'falsch']);
same('what the shop refused is not a success', ['boss|coupons|create||failed', "boss|orders|refund|{$own['order_number']}|failed", "boss|orders|save|{$own['order_number']}|failed"], $logged());
$customer = (int)row("SELECT id FROM customers WHERE email = 'eva@example.com'")['id'];
$boss->get('/admin/orders/export');
$boss->get("/admin/customers/$customer/export");
$boss->get("/admin/products/$lamp/files")->post("/admin/products/$lamp/files", ['action' => 'eva@example.com']);
$boss->post('/admin/menus/reorder', ['location' => 'main', 'ids' => ['1']]);
$rows = $pdo->query('SELECT * FROM admin_action_log')->fetchAll(PDO::FETCH_ASSOC);
check('exports are recorded, without names, addresses or form contents', array_column($rows, 'action') === ['export', 'export', 'files', 'reorder'] && (int)$rows[1]['record_id'] === $customer && !preg_match('/eva|127\.0|@/i', (string)json_encode($rows)), $rows);
same('only these fields exist', ['id', 'admin_id', 'username', 'role', 'section', 'action', 'record_id', 'subject', 'result', 'created_at'], array_keys($rows[0]));
$page = $boss->get('/admin/audit-log');
check('the page says what is kept and for how long', $page->has('Nach 90 Tagen werden') && $page->has('Kunden Nr. ' . $customer . ': exportiert') && $service->get('/admin/account')->has('Nach 90 Tagen werden'));
check('filters', $boss->get('/admin/audit-log?section=customers&result=ok&from=' . date('Y-m-d', time() - 86400))->has(': exportiert') && !$boss->has('Bestellungen: exportiert') && $boss->get('/admin/audit-log?to=2001-01-01')->has('Noch keine Aktionen') && $boss->get('/admin/audit-log?from=x%27&admin[]=1&result=x')->status === 200);
$logged();
foreach ([89 => 1, 91 => 0] as $age => $left) {
    $pdo->exec("INSERT INTO admin_action_log (username, role, section, action, result, created_at) VALUES ('alt', 'manager', 'orders', 'save', 'ok', NOW() - INTERVAL $age DAY)");
    $boss->get('/admin/audit-log');
    same("entry of $age days ago", $left, (int)row("SELECT COUNT(*) n FROM admin_action_log WHERE username = 'alt'")['n']);
    $logged();
}
ok('setting:set', 'audit_log_days', '30');
$pdo->exec("INSERT INTO admin_action_log (username, role, section, action, result, created_at) VALUES ('alt', 'manager', 'orders', 'save', 'ok', NOW() - INTERVAL 31 DAY)");
same('shorter period, daily job', 1, ok('cron:gdpr')['log_entries_deleted']);
ok('setting:set', 'audit_log_days', '5000');
same('never longer than a year', '365', row("SELECT setting_value v FROM settings WHERE setting_key = 'audit_log_days'")['v']);
ok('setting:set', 'audit_log_days', '90');
mails();

// ------------------------------------------------------------- email log
$entry = fn (int $age, string $to, string $template, ?int $order, string $status) => $pdo->prepare('INSERT INTO email_log (recipient, subject, template, order_id, status, error_message, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW() - INTERVAL ? DAY)')->execute([$to, 'Betreff', $template, $order, $status, $status === 'failed' ? "Unknown $to" : null, $age]);
$left = fn () => $pdo->query("SELECT CONCAT(recipient, '|', subject, '|', template, '|', IFNULL(error_message, '')) FROM email_log WHERE created_at < NOW() - INTERVAL 20 DAY ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
$pdo->exec('DELETE FROM email_log WHERE created_at < NOW() - INTERVAL 20 DAY');
$unpaid = $buy(browser(), 'bank_transfer');
$entry(89, 'gast89@example.com', 'order_confirmation', null, 'sent');
$entry(91, 'gast91@example.com', 'order_confirmation', null, 'sent');
$entry(91, 'gast92@example.com', 'payment_reminder', (int)$unpaid['id'], 'sent');
$entry(91, 'gast93@example.com', 'payment_reminder', (int)$unpaid['id'], 'failed');
browser()->get('/contact')->post('/contact', ['name' => 'Ute', 'email' => 'ute@example.com', 'subject' => 'x', 'message' => 'x', 'website' => '']);
same('sending an email deletes old entries; a failed reminder stays without its contents', ['gast89@example.com|Betreff|order_confirmation|', '||payment_reminder|'], $left());
$pdo->exec("UPDATE orders SET payment_status = 'paid' WHERE id = {$unpaid['id']}");
ok('setting:set', 'email_log_days', '30');
same('daily job: the reminder goes once the order is paid, the shorter period counts', [2, []], [ok('cron:gdpr')['emails_deleted_from_log'], $left()]);
fails('at least 7', 'setting:set', 'email_log_days', '1');
ok('setting:set', 'email_log_days', '90');
check('period in the settings', $boss->get('/admin/settings')->has('name="email_log_days" min="7" max="365" value="90"'));
mails();

$open = $buy($payer, 'paypal');
mails();
$boss->get('/admin/maintenance')->post('/admin/maintenance', ['mode' => 'accounts', 'texts' => ['accounts' => ['de' => ['title' => 'Umbau <b>heute</b>', 'text' => "Zeile 1\r\nZeile 2"]]]])->follow();
check('maintenance: reminder in the back office', $boss->has('Kunden können sich nur anmelden') && $helper->get('/admin/orders')->has('Kunden können sich nur anmelden'));
$visitor = browser()->get('/?lang=de');
same('closed for visitors: 503, come back later', [503, true], [$visitor->status, str_contains($visitor->headers, 'Retry-After: 3600')]);
check('own text, escaped, with line breaks', $visitor->has('Umbau &lt;b&gt;heute&lt;/b&gt;') && preg_match('~Zeile 1<br />\s*Zeile 2~', $visitor->body));
check('no links to closed pages', !preg_match('~href="[^"]*/(cart|register|search|category/|product/)|action="[^"]*/search~', preg_replace('~<footer.*~s', '', $visitor->body)) && $visitor->has('/login'));
check('other languages keep their standard text', $visitor->get('/?lang=fr')->has('Nous revenons bientôt'));
same('only these pages stay open', [
    'GET /account', 'GET /account/address', 'GET /account/email/confirm', 'GET /account/export', 'GET /account/orders/{orderNumber}/rma', 'GET /account/profile', 'GET /account/quotes', 'GET /account/quotes/{id}', 'GET /account/terms', 'GET /checkout/capture', 'GET /contact', 'GET /download/{token}', 'GET /download/{token}/{item}/{file}', 'GET /forgot-password',
    'GET /legal/{type}', 'GET /login', 'GET /logout', 'GET /newsletter/{token}', 'GET /order/{orderNumber}', 'GET /order/{orderNumber}/invoice', 'GET /order/{orderNumber}/invoice.xml', 'GET /page/{slug}', 'GET /reset-password', 'GET /uploads/products/thumbs/{width:\d+}/{file}', 'GET /withdrawal', 'GET /withdrawal/{orderNumber}',
    'POST /account/address', 'POST /account/address/delete', 'POST /account/company', 'POST /account/email', 'POST /account/email/confirm', 'POST /account/newsletter', 'POST /account/orders/{orderNumber}/rma', 'POST /account/password', 'POST /account/profile', 'POST /account/terms', 'POST /contact', 'POST /forgot-password', 'POST /login', 'POST /newsletter/{token}', 'POST /order/{orderNumber}/pay', 'POST /reset-password', 'POST /webhooks/paypal', 'POST /webhooks/stripe', 'POST /withdrawal', 'POST /withdrawal/{orderNumber}',
], $openPages($visitor));
same('unknown address stays unknown', 404, $visitor->get('/nowhere')->status);
$orders = (int)row('SELECT COUNT(*) n FROM orders')['n'];
$shopper->post('/checkout', $address + ['email' => 'zu@example.com', 'payment_method' => 'bank_transfer']);
same('checkout in progress cannot order', [503, $orders], [$shopper->status, (int)row('SELECT COUNT(*) n FROM orders')['n']]);
$visitor->get('/login?lang=de')->post('/login', ['email' => 'eva@example.com', 'password' => 'brand-new-password'])->follow();
check('customer signs in and sees orders with a link', $visitor->status === 200 && $visitor->has("/order/{$own['order_number']}\""), $visitor->status);
check('deleting the account is not offered', !$visitor->has('/account/delete') && $visitor->get('/account/delete')->status === 503);
$visitor->get("/order/{$own['order_number']}");
check('order page', $visitor->status === 200 && $visitor->has('Lampe') && !$visitor->has('Weiter einkaufen'));
same('invoice', '%PDF-', substr($visitor->get("/order/{$own['order_number']}/invoice")->body, 0, 5));
check("someone else's order stays closed", $visitor->get("/order/{$order['order_number']}")->status === 403);
same('legal notice', 200, $visitor->get('/page/legal-notice')->status);
$payer->get("/order/{$open['order_number']}")->post("/order/{$open['order_number']}/pay");
check('an existing order can be paid', str_starts_with($payer->location(), 'http://pay.example/PP'), $payer->location());

$boss->get('/admin/maintenance')->post('/admin/maintenance', ['mode' => 'full'])->follow();
same('completely closed: every page, also for signed-in customers', ['GET /checkout/capture', 'GET /newsletter/{token}', 'POST /newsletter/{token}', 'POST /webhooks/paypal', 'POST /webhooks/stripe'], $openPages($visitor));
same('completely closed: unknown addresses too', 503, $visitor->get('/nowhere')->status);
$closed = browser()->get('/login?lang=de');
check('completely closed: page without theme and foreign files', $closed->status === 503 && $closed->has('Wartungsarbeiten') && $closed->has('laden@example.com') && !$closed->has('/assets/vendor/') && !$closed->has('/login"'), $closed->body);
payment($lateId, ['status' => 'APPROVED']);
$payer->get("/checkout/capture?gateway=paypal&order={$late['order_number']}&action=capture&token=$lateId")->follow();
same('completely closed: money already sent is still booked', ['paid', 503], [$status($late), $payer->status]);
same('back office works, invoices included', [200, 200, '%PDF-'], [$boss->get('/admin/orders')->status, $boss->get("/admin/orders/{$own['id']}")->status, substr($boss->get("/admin/orders/{$own['id']}/invoice")->body, 0, 5)]);
same('admins see the closed shop like everyone else', 503, $boss->get('/')->status);
same('signing in to the back office works', 200, browser()->get('/admin/login')->status);
ok('order:show', $own['order_number']);

ok('maintenance:set', 'off');
$pdo->exec('UPDATE orders SET payment_problem = NULL'); // from the payments above
$boss->get('/admin');
same('open again, cart kept, no reminder', [200, true, false], [browser()->get('/')->status, $shopper->get('/cart')->has('Lampe'), $boss->has('flash-error')]);
$boss->get('/admin/maintenance');
check('texts are kept', $boss->has('Umbau &lt;b&gt;heute&lt;/b&gt;'));
$boss->post('/admin/maintenance', ['mode' => 'off', 'texts' => ['accounts' => ['de' => ['title' => '', 'text' => '']]]])->follow();
check('an empty text brings back the standard text', !$boss->has('Umbau') && $boss->has('kurze Wartungspause'));
mails();

$boss->get('/admin/settings');
$ok = $boss->status;
ok('admin:update', 'boss', '--password=second-password');
check('new password signs the admin out elsewhere', $ok === 200 && $boss->get('/admin/settings')->status !== 200);

// ------------------------------------------- every email in every language
$script = <<<'PHP'
$make = require $argv[1] . '/src/bootstrap.php'; $make(false);
foreach (db()->query('SELECT template_key k, language l FROM email_templates WHERE template_key NOT LIKE "\\_%"') as $t) {
    $vars = [];
    foreach (['customer_name', 'name', 'order_number', 'invoice_number', 'order_date', 'order_total', 'days_since_order', 'status', 'subject', 'message', 'reason', 'product_name', 'warranty_claim_type', 'defect_description', 'deletion_date', 'admin_notes', 'resolution_notes', 'email', 'order_items_table', 'bank_transfer_details', 'request_number', 'submitted_at', 'withdrawal_items', 'customer_email', 'shop_email'] as $v) { $vars[$v] = '#' . $v . '#'; }
    foreach (['account_url', 'reset_link', 'login_url', 'download_url', 'confirm_link', 'order_url', 'terms_url', 'admin_url', 'quote_url', 'confirm_url', 'unsubscribe_url'] as $v) { $vars[$v] = ShopRex\Core\Shop::url() . '/' . $v; }
    $r = ShopRex\Services\Mailer::render($t['k'], $t['l'], $vars);
    ShopRex\Services\Mailer::send($t['k'] . '.' . $t['l'] . '@example.com', $r['subject'], $r['html'], $t['k']);
}
PHP;
echo (string)shell_exec(escapeshellarg(PHP_BINARY) . ' -d ' . escapeshellarg("sendmail_path=$sendmail") . ' -r ' . escapeshellarg($script) . ' -- ' . escapeshellarg($shop) . ' 2>&1');
$all = [];
foreach (mails() as $mail) {
    [$key, $language] = explode('.', explode('@', $mail['To'][0]['Address'])[0]);
    $all[$key][$language] = $mail['Subject'];
}
unset($all['newsletter']); // its subject is whatever somebody wrote
$incomplete = array_filter($all, fn ($languages) => count(array_unique($languages)) < 6);
same(count($all) . ' emails exist in six languages', [30, []], [count($all), $incomplete]);
$html = mailApi('message/' . $mail['ID'] . '/html-check');
check('email programs support the layout (' . round($html['Total']['Supported'] ?? 0) . ' %)', ($html['Total']['Supported'] ?? 0) > 80, $html['Total'] ?? null);

// ------------------------------------------------- orders at the same moment
$cup = (int)ok('product:create', '--name=Tasse', '--sku=TASSE', '--price=5', '--stock=500', '--weight=1', '--status=active')['id'];
ok('stock:adjust', 'LAMPE', '500');
$manyPort = freePort();
putenv('PHP_CLI_SERVER_WORKERS=8');
$shopServer($manyPort, $sendmail);
putenv('PHP_CLI_SERVER_WORKERS');
$before = [stock($lamp), stock($cup), (int)row('SELECT COUNT(*) n FROM orders')['n']];
for ($round = 0; $round < 4; $round++) {
    $multi = curl_multi_init();
    $waiting = [];
    for ($i = 0; $i < 8; $i++) {
        $visitor = new Browser("http://127.0.0.1:$manyPort");
        // The same two products, every other cart the other way round
        foreach ($i % 2 ? [$lamp, $cup] : [$cup, $lamp] as $product) {
            $add($visitor, $product);
        }
        $waiting[] = $visitor->get('/checkout');
        curl_multi_add_handle($multi, $visitor->prepare('/checkout', $address + ['email' => "zugleich$round$i@example.com", 'payment_method' => 'bank_transfer']));
    }
    do {
        curl_multi_exec($multi, $running);
        curl_multi_select($multi, 0.1);
    } while ($running);
    curl_multi_close($multi);
}
same('32 orders for the same products, 8 at a time: none fails', [$before[0] - 32, $before[1] - 32, $before[2] + 32], [stock($lamp), stock($cup), (int)row('SELECT COUNT(*) n FROM orders')['n']]);

mails(); // while the address of the shop is still the one they link to
// ------------------------------------------------- email server is down
$downPort = freePort();
$shopServer($downPort, "$mailpit sendmail -S 127.0.0.1:" . freePort());
$base = "http://127.0.0.1:$downPort";
$late = browser();
$late->get('/register')->post('/register', ['first_name' => 'Ohne', 'last_name' => 'Post', 'email' => 'ohne@example.com', 'password' => 'customer-password', 'terms' => '1']);
check('without email server: registration works', $late->status === 302 && row('SELECT id FROM customers WHERE email = "ohne@example.com"'), $late->status);
$add($late, $lamp);
$late->get('/checkout')->post('/checkout', $address + ['email' => 'ohne@example.com', 'payment_method' => 'bank_transfer']);
check('without email server: order works', $late->status === 302 && lastOrder()['total'] > 0 && str_contains($late->location(), lastOrder()['order_number']), [$late->status, $late->location()]);
$late->get('/contact')->post('/contact', ['name' => 'Ohne', 'email' => 'ohne@example.com', 'subject' => 'x', 'message' => 'Hallo', 'website' => '']);
check('without email server: contact message is kept', $late->status < 500 && row('SELECT id FROM contact_messages WHERE email = "ohne@example.com"'));
$undelivered = row("SELECT COUNT(*) n, MAX(error_message) m FROM email_log WHERE status = 'failed'");
check('failed emails are in the log with a reason', (int)$undelivered['n'] >= 4 && $undelivered['m'] !== '', $undelivered);

// ------------------------------------------------- SMTP (mail() is still broken here)
$boss = browser();
$boss->get('/admin/login')->post('/admin/login', ['username' => 'boss', 'password' => 'second-password']);
$setting = fn (string $key) => $pdo->query("SELECT setting_value FROM settings WHERE setting_key = '$key'")->fetchColumn();
$test = fn () => $boss->get('/admin/settings')->post('/admin/settings/test-email')->get('/admin/settings');
mails();
check('test email without a server: says why not', $test()->has('flash-error') && mails() === []);
foreach (['smtp_host' => '127.0.0.1', 'smtp_port' => (string)$smtpPort, 'smtp_encryption' => 'none', 'smtp_user' => 'laden', 'smtp_password' => 'geheim-smtp'] as $key => $value) {
    ok('setting:set', $key, $value);
}
check('the password is never shown', !str_contains(json_encode(ok('setting:list')), 'geheim-smtp') && !$boss->get('/admin/settings')->has('geheim-smtp'));
check('test email through SMTP', $test()->has('flash-success'), $boss->body);
same('test email arrives at the admin', ['boss@example.com'], array_map(fn ($m) => $m['To'][0]['Address'], mails()));
$add($late, $lamp);
$late->get('/checkout')->post('/checkout', $address + ['email' => 'ohne@example.com', 'payment_method' => 'bank_transfer']);
$mail = array_values(array_filter(mails(), fn ($m) => $m['To'][0]['Address'] === 'ohne@example.com'))[0] ?? [];
same('SMTP: order confirmation with invoice and sender', ['Müller & Söhne, "Laden"', 1], [$mail['From']['Name'] ?? null, count($mail['Attachments'] ?? [])]);
$raw = $mail['HeaderList'] ?? [];
same('SMTP: no program name or version in the email', [false, 'auto-generated'], [isset($raw['X-Mailer']), $raw['Auto-Submitted'][0] ?? null]);
ok('setting:set', 'shop_name', (string)$setting('shop_name'));
same('SMTP: other settings keep the password', 'geheim-smtp', $setting('smtp_password'));
ok('setting:set', 'smtp_encryption', 'tls');
check('SMTP: no fallback to an unencrypted connection', $test()->has('flash-error') && mails() === []);
ok('setting:set', 'smtp_host', 'localhost');
same('SMTP: the password does not go to another server', '', $setting('smtp_password'));
ok('setting:set', 'smtp_port', (string)freePort());
$start = microtime(true);
$add($late, $lamp);
$late->get('/checkout')->post('/checkout', $address + ['email' => 'ohne@example.com', 'payment_method' => 'bank_transfer']);
check('SMTP server is down: order works, and soon', $late->status === 302 && microtime(true) - $start < 12, microtime(true) - $start);
$boss->post('/admin/settings/test-email', ['csrf_token' => 'x']);
check('test email needs the token', $boss->status === 403 || $boss->status === 419 || $boss->status === 400, $boss->status);
ok('setting:set', 'smtp_host', '');

// ------------------------------------------------- texts and sorting
$html = '<div class="box"><table style="width:100%"><tbody><tr><td>Art &amp; Frist</td></tr></tbody></table></div>';
$boss->get('/admin/pages')->post('/admin/pages', ['id' => '', 'language' => 'de', 'title' => 'Tabelle', 'slug' => 'tabelle', 'content' => $html]);
check('a page keeps its HTML, tables included', browser()->get('/page/tabelle')->has($html));
$boss->get('/admin/pages?edit=' . row("SELECT id FROM pages WHERE slug = 'tabelle'")['id']);
check('the editor gets it unchanged', $boss->has('data-editor="') && $boss->has(htmlspecialchars($html, ENT_QUOTES, 'UTF-8')), $boss->status);
$boss->get('/admin/menus');
preg_match('/data-sort-url="([^"]+)" data-sort-fields="([^"]+)"/', $boss->body, $sort);
$fields = json_decode(html_entity_decode($sort[2] ?? '', ENT_QUOTES), true);
$ids = array_column($pdo->query("SELECT id FROM menu_items WHERE location = 'main' AND parent_id IS NULL ORDER BY sort_order, id")->fetchAll(PDO::FETCH_ASSOC), 'id');
$boss->post(substr($sort[1] ?? '', strlen($base)) ?: '/x', $fields + ['ids' => array_reverse($ids)]);
$home = (int)row("SELECT id FROM menu_items WHERE link_type = 'custom' AND link_value = '' ORDER BY id LIMIT 1")['id'];
$entry = ['id' => $home, 'language' => 'en', 'location' => 'main', 'label' => 'Start here', 'link_type' => 'custom', 'link_value' => '', 'is_active' => '1'];
same('menu: the link to the home page can be edited', 302, $boss->get("/admin/menus?edit=$home&lang=en")->post('/admin/menus', $entry)->status);
check('menu: and still leads there', browser()->get('/?lang=en')->has('Start here') && row("SELECT link_value v FROM menu_items WHERE id = $home")['v'] === '');
same('menu: a category or page has to be chosen', 200, $boss->get('/admin/menus')->post('/admin/menus', ['id' => '', 'link_type' => 'page', 'label' => 'X'] + $entry)->status);
same('menu: sorting with what the page sends', [200, array_reverse($ids)], [$boss->status, array_column($pdo->query("SELECT id FROM menu_items WHERE location = 'main' AND parent_id IS NULL ORDER BY sort_order, id")->fetchAll(PDO::FETCH_ASSOC), 'id')]);
$pages = ['/', '/cart', '/admin/pages', '/admin/menus', '/admin/settings', '/admin/email-templates?key=order_confirmation&lang=de', '/admin/products/' . $lamp . '/images'];
same('no page loads anything from other servers', [], array_values(array_filter($pages, fn ($path) => preg_match('~(?:src|href)="(?:https?:)?//(?!127\.0\.0\.1)[^"]*\.(?:js|css|woff2?|png|svg)~', $boss->get($path)->body) || $boss->status !== 200)));
$base = "http://127.0.0.1:$shopPort";
$boss = browser();
$boss->get('/admin/login')->post('/admin/login', ['username' => 'boss', 'password' => 'second-password']);
check('the dashboard warns about them', $boss->get('/admin')->has('nicht gesendet werden konnten: ') && $boss->has('/admin/settings#email"'), $boss->status);

// ------------------------------------------------- everything in one language
$nbsp = "\u{A0}";
$french = browser()->get('/?lang=fr');
$add($french, $lamp);
$pdo->exec("UPDATE products SET stock_quantity = 20 WHERE id = $lamp");
$add($french, $lamp);
$form = fn (int $id) => $boss->get("/admin/shipping?edit=$id");
$tiers = ['up_to_weight_kg' => ['100'], 'tier_price' => ['5.90']];
$form($shipping);
check('shipping: a name for each other language', $boss->has('name="name_translations[en]"') && $boss->has('name="name_translations[fr]"') && !$boss->has('name_translations[de]'));
ok('shipping:update', (string)$shipping, '--name=Livraison <vite>', '--lang=fr');
ok('shipping:update', (string)$shipping, '--name=Parcel', '--lang=en');
ok('shipping:update', (string)$shipping, '--sort=0');
ok('shipping:update', (string)$shipping, '--name=Paketversand');
$names = fn () => $pdo->query("SELECT language, name FROM shipping_method_translations WHERE shipping_method_id = $shipping ORDER BY language")->fetchAll(PDO::FETCH_KEY_PAIR);
same('shipping: other changes keep the translations', ['Paketversand', ['en' => 'Parcel', 'fr' => 'Livraison <vite>']], [row("SELECT name n FROM shipping_methods WHERE id = $shipping")['n'], $names()]);
fails('default language', 'shipping:create', '--name=X', '--lang=fr', '--tier=1=1');
check('checkout: shipping in the language of the visitor', $french->get('/checkout')->has('Livraison &lt;vite&gt;') && !$french->has('Paketversand'), $french->status);
mails();
$french->post('/checkout', ['email' => 'jean@example.com', 'payment_method' => 'bank_transfer', 'shipping_method_id' => $shipping] + $address)->follow();
$order = lastOrder();
same('the order keeps that name', ['fr', 'Livraison <vite>'], [$order['language'], $order['shipping_method_name']]);
check('confirmation: French colons', $french->has("IBAN$nbsp:") && !preg_match('~[a-zé]:\s*<~u', strip_tags($french->body, '<strong><span><br>')), $french->status);
$mail = implode("\n", array_map(fn ($m) => $m['Text'], array_filter(mails(), fn ($m) => $m['To'][0]['Address'] === 'jean@example.com')));
check('email: French shipping name and colons', str_contains($mail, 'Livraison <vite>') && str_contains($mail, "IBAN$nbsp:") && !str_contains($mail, 'IBAN:'), $mail);
$french->get('/order/' . $order['order_number'] . '/invoice');
$text = $pdfText($french->body);
check('invoice: too', str_contains($text, 'Livraison <vite>') && str_contains($text, "Numéro de commande$nbsp: ") && !preg_match('/\pL: /u', $text), $text);
check('product page: a name for the breadcrumb', $french->get('/product/' . row('SELECT slug FROM products WHERE id = 1')['slug'])->has('<nav aria-label="Fil d&#039;Ariane">'));
// An order by hand gets the name in the language of the customer, not of the employee
$pdo->exec("UPDATE customers SET language = 'en' WHERE email = 'anna@example.com'");
ok('order:create', '--customer=anna@example.com', '--item=LAMPE', "--shipping-method=$shipping", '--payment=bank_transfer', '--ship-name=Anna Zwei', '--address=Weg 1', '--postal-code=12345', '--city=Ulm', '--country=Deutschland');
same('order by hand: in the language of the customer', ['en', 'Parcel'], array_values(row('SELECT language, shipping_method_name FROM orders ORDER BY id DESC LIMIT 1')));
mails();
$office = browser();
$office->get('/admin/login')->post('/admin/login', ['username' => 'boss', 'password' => 'second-password']);
$office->get('/admin?lang=fr');
check('back office: in French from top to bottom', $office->has('<span>Administration</span>'));
check('sign-in page: in the language of the visitor', browser()->get('/admin/login?lang=fr')->has('<title>Connexion - ') && !browser()->get('/admin/login')->has('Admin Login'));
check('choosing the shipping of an order: French names', $office->get('/admin/orders/' . $order['id'])->has('Livraison &lt;vite&gt;'));
$rate = (int)row('SELECT id FROM tax_rates WHERE rate = 19.00 ORDER BY id LIMIT 1')['id'];
check('product list: name and number of the tax rate', $office->get('/admin/products?q=LAMPE')->has("Taux normal (19$nbsp%)") && $boss->get('/admin/products?q=LAMPE')->has("Regelsteuersatz (19$nbsp%)") && browser()->get('/')->status === 200);
$boss->get("/admin/tax-rates?edit=$rate")->post('/admin/tax-rates', ['id' => $rate, 'name' => 'Voller Satz', 'rate' => '19', 'is_default' => '1', 'name_translations' => ['en' => 'Full', 'fr' => '', 'de' => 'no', 'xx' => 'no', 'es' => ['no']]]);
same('tax rate: only the other languages are saved', ['de' => 'Regelsteuersatz', 'en' => 'Full', 'es' => null, 'fr' => null, 'nl' => 'Standaardtarief', 'pl' => 'Stawka podstawowa'], $pdo->query("SELECT language, name FROM tax_rate_translations WHERE tax_rate_id = $rate ORDER BY language")->fetchAll(PDO::FETCH_KEY_PAIR));
check('tax rate: without a translation the own name', $office->get('/admin/products?q=LAMPE')->has("Voller Satz (19$nbsp%)"));
$one = browser();
$one->get('/admin/login')->post('/admin/login', ['username' => 'boss', 'password' => 'second-password']);
$one->get("/admin/tax-rates?edit=$rate");
preg_match('/name="seen" value="([^"]+)"/', $one->body, $seen);
ok('tax:update', (string)$rate, '--name=Plein', '--lang=fr');
$one->post('/admin/tax-rates', ['id' => $rate, 'name' => 'Voller Satz', 'rate' => '19', 'is_default' => '1', 'seen' => $seen[1] ?? '', 'name_translations' => ['fr' => 'Autre']]);
check('tax rate: a translation changed meanwhile is noticed', $one->status === 200 && row("SELECT name n FROM tax_rate_translations WHERE tax_rate_id = $rate AND language = 'fr'")['n'] === 'Plein' && $one->has('value="Autre"'), $one->status);

ok('stock:adjust', 'LAMPE', '3', '--reason=restock');
$log = $office->get('/admin/inventory');
check('stock log in words', $log->has('Vente') && $log->has('Manuellement') && !preg_match('/>\s*(sale|restock|adjustment|cancellation|return|manual adjustment|product form|admin\.inventory[^<]*)\s*</', $log->body), $log->status);
$office->get('/admin/settings');
check('color schemes and layouts translated', $office->has('Minuit (sombre)') && $office->has('Filtres dans la barre latérale') && !$office->has('Sidebar Filters') && !$office->has('Ocean (Teal)'));
ok('setting:set', 'smtp_host', '127.0.0.1');
ok('setting:set', 'smtp_port', '1');
$office->get('/admin/settings')->post('/admin/settings/test-email')->follow();
check('a failed test email: the reason in French', $office->has('Connexion au serveur de messagerie impossible.') && !$office->has('SMTP Error'), $office->status);
$pdo->exec("UPDATE settings SET setting_value = '' WHERE setting_key = 'smtp_host'");
$pdo->exec("DELETE FROM email_log WHERE template = 'test' AND status = 'failed'");

$one = $pdo->query("SELECT id FROM orders WHERE order_number = '{$order['order_number']}'")->fetchColumn();
$office->get('/admin/orders')->post('/admin/orders/bulk', ['ids' => [$one], 'action' => 'packing']);
check('packing list for one order: singular', str_contains($pdfText($office->body), "Pour 1 commande$nbsp: {$order['order_number']}"), $pdfText($office->body));
$office->get('/admin/orders')->post('/admin/orders/bulk', ['ids' => [$one], 'action' => 'delivery']);
check('delivery note: shipping in the language of the order', str_contains($pdfText($office->body), 'Livraison <vite>'), $pdfText($office->body));
$address1 = 'vorname.nachname-mit-sehr-langem-namen@abteilung.beispielfirma.example.com';
$pdo->prepare('UPDATE orders SET guest_email = ?, payment_status = "paid", status = "completed" WHERE id = ?')->execute([$address1, $one]);
$office->get('/admin/finance/annual-report?year=' . date('Y'));
check('annual report: the whole address', str_starts_with($office->body, '%PDF') && str_contains(str_replace("\n", '', $pdfText($office->body)), $address1), $office->status . substr($pdfText($office->body), 0, 1500));

// The names follow the default language of the shop, and come back
ok('setting:set', 'default_language', 'fr');
same('default language: names are swapped', ['Livraison <vite>', 'Paketversand', 'Plein', 'Voller Satz'], [row("SELECT name n FROM shipping_methods WHERE id = $shipping")['n'], $names()['de'], row("SELECT name n FROM tax_rates WHERE id = $rate")['n'], row("SELECT name n FROM tax_rate_translations WHERE tax_rate_id = $rate AND language = 'de'")['n']]);
ok('setting:set', 'default_language', 'de');
same('and back', ['Paketversand', 'Livraison <vite>'], [row("SELECT name n FROM shipping_methods WHERE id = $shipping")['n'], $names()['fr']]);

// ------------------------------------------------- shop name, installer
$long = 'Gartenbedarf und Blumenhandel Sonnenblumenweg Nord Inhaberin Eva Mustermann und Tochter';
require_once "$source/src/Services/SimplePdf.php";
require_once "$source/src/vendor/tfpdf/tfpdf.php";
require_once "$source/src/vendor/tfpdf/font/unifont/ttfonts.php";
require_once "$source/src/Services/ArchivePdf.php";
$pdf = new ShopRex\Services\SimplePdf();
check('a long shop name fits on the invoice', count($lines = $pdf->wrapText($long, $pdf->pageWidth() - 100, 18, true)) > 1 && implode(' ', $lines) === $long, $lines);
$lines = $pdf->wrapText('kurz ' . str_repeat('x', 200) . ' Ende', 200, 10);
check('PDF: a word that is too long is broken, nothing gets lost', count($lines) > 3 && str_replace(' ', '', implode('', $lines)) === 'kurz' . str_repeat('x', 200) . 'Ende', $lines);
$words = ['Łukasz Żółć', 'Ελλάδα', 'Київ', 'Größe ½ €', 'a(b)\\c', 'Emoji ?'];
foreach ($words as $i => $word) {
    $pdf->text(50, 700 - 20 * $i, strtr($word, ['Emoji ?' => "Emoji \u{1F600}"]));
}
same('PDF: all European scripts', $words, explode("\n", $pdfText($pdf->output())));
same('PDF: the program folder stays as it was', [], array_values(array_diff(scandir("$shop/src/vendor/tfpdf/font/unifont"), scandir("$source/src/vendor/tfpdf/font/unifont"))));
$pdo->exec("UPDATE settings SET setting_value = 'Laden <Nord>' WHERE setting_key = 'shop_name'");
check('back office shows the name of the shop', $boss->get('/admin')->has('<div class="admin-logo">Laden &lt;Nord&gt; ') && $boss->has('Verwaltung - Laden &lt;Nord&gt;</title>'));
check('so does its login page', browser()->get('/admin/login')->has('Laden &lt;Nord&gt; Verwaltung</h1>'));
$state = fn () => $pdo->query('CHECKSUM TABLE ' . implode(',', $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN)))->fetchAll(PDO::FETCH_ASSOC);
$setup = ['site_url' => $base, 'db_host' => $db['host'], 'db_port' => $db['port'], 'db_name' => $db['name'], 'db_user' => $db['user'], 'db_pass' => $db['pass'], 'install_demo' => '1'];
$new = browser();
check('installer is locked, in German too', browser()->get('/install.php?lang=de')->has('bereits installiert') && browser()->get('/install.php', [CURLOPT_HTTPHEADER => ['Accept-Language: it, fr-CA;q=0.9, en;q=0.5']])->has('<html lang="fr">'));
check('installer is locked', $new->get('/install.php?step=database')->has('already installed') && !$new->has('db_pass'));
rename("$shop/config/installed.php", "$tmp/installed.php");
$before = $state();
check('installer does not offer to keep data at first', $new->get('/install.php?step=database')->has('db_pass') && !$new->has('keep_data'));
$new->post('/install.php?step=database', $setup);
check('installer stops at a database with a shop in it and asks', $new->status === 200 && $new->has('already contains') && $new->has('name="keep_data"') && !is_file("$shop/config/installed.php"), $new->status);
$new->post('/install.php?step=database', ['db_name' => $db['name'] . '_x', 'keep_data' => '1'] + $setup);
check('no empty shop after a typo', $new->has('no shop in the database') && !$pdo->query("SHOW DATABASES LIKE '{$db['name']}_x'")->fetchColumn());
$new->post('/install.php?step=database', ['keep_data' => '1'] + $setup);
check('installer keeps the data once confirmed', str_contains($new->location(), 'step=done&kept=1') && $new->get('/install.php?step=done&kept=1')->has('existing data'), [$new->status, $new->location()]);
same('reinstalling leaves every table alone', $before, $state());
// A completely new shop, set up in the browser in German
rename("$shop/config/installed.php", "$tmp/installed2.php");
$fresh = browser()->get('/install.php?lang=de');
check('new shop: requirements in German', $fresh->has('<html lang="de">') && $fresh->has('Schritt 1 von 3') && $fresh->has('Ordner config/ ist beschreibbar') && !$fresh->has('Enabled') && !preg_match('/install\.\w|req_|\{\w+\}/', str_replace('install.php', '', $fresh->body)));
$fresh->get('/install.php?step=database');
check('new shop: the language stays, and is suggested for the shop', $fresh->has('Name der Datenbank') && $fresh->has('<option value="de" selected>') && $fresh->has('<code>CREATE DATABASE</code>'));
$fresh->post('/install.php?step=database', ['db_name' => 'a-b', 'site_url' => 'x'] + $setup);
check('new shop: errors in German', $fresh->has('nur Buchstaben, Ziffern und Unterstriche') && $fresh->has('muss mit http:// oder https:// beginnen'));
$fresh->post('/install.php?step=database', ['db_name' => $db['name'] . '_web', 'language' => 'de'] + $setup);
check('new shop: database and demo products', str_contains($fresh->location(), 'step=admin') && $fresh->get('/install.php?step=admin')->has('Administratorkonto anlegen'), [$fresh->status, substr($fresh->body, 0, 500)]);
$first = ['username' => 'chefin', 'email' => 'chefin@example.com', 'password' => 'first-password', 'password_confirm' => 'other-password'];
check('new shop: two different passwords', $fresh->post('/install.php?step=admin', $first)->has('stimmen nicht überein'));
$fresh->post('/install.php?step=admin', ['password_confirm' => 'first-password'] + $first);
check('new shop: done', str_contains($fresh->location(), 'step=done') && $fresh->get('/install.php?step=done')->has('Einrichtung ist abgeschlossen'), $fresh->status);
$other = $db['name'] . '_web';
same('new shop: everything in German', ['de', 'Standardversand', 'Regelsteuersatz', 'Klassisches T-Shirt'], array_values(row("SELECT (SELECT setting_value FROM $other.settings WHERE setting_key = 'default_language') a, (SELECT name FROM $other.shipping_methods WHERE id = 1) b, (SELECT name FROM $other.tax_rates WHERE id = 1) c, (SELECT name FROM $other.products WHERE id = 1) d")));
check('new shop: opens, and the first administrator can sign in', browser()->get('/')->has('Klassisches T-Shirt') && browser()->get('/admin/login')->post('/admin/login', ['username' => 'chefin', 'password' => 'first-password'])->status === 302);
$pdo->exec("DROP DATABASE $other");
rename("$tmp/installed2.php", "$shop/config/installed.php");
sleep(3); // the server's OPcache looks for changed files every 2 seconds
check('the old administrator can still sign in', browser()->get('/admin/login')->post('/admin/login', ['username' => 'boss', 'password' => 'second-password'])->status === 302);

$log = array_filter(explode("\n", (string)@file_get_contents("$tmp/php.log")), fn ($l) => $l !== '' && !preg_match('/needs a look|was not sent|v1\/refunds|sendmail|connect|dial tcp|POST Content-Length|is missing in storage\/downloads/i', $l));
same('no PHP errors logged', [], array_values($log));

echo "\n$passed checks passed, " . count($failed) . " failed.\n";
exit($failed ? 1 : 0);
