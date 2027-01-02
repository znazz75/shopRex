<?php
/**
 * End-to-end test of the command line - and through it of the controllers
 * and services behind the web pages.
 *
 *   SHOPREX_TEST_DB_USER=... SHOPREX_TEST_DB_PASS=... php tests/cli.php
 *
 * Copies the project to a temporary folder, installs it into a new
 * database named shoprex_test_<random>, and removes both at the end. The
 * shop you run this from is never touched, and emails are written to files
 * instead of being sent. The database user must be allowed to create and
 * drop databases with that prefix.
 * Optional: SHOPREX_TEST_DB_HOST (127.0.0.1), SHOPREX_TEST_DB_PORT (3306).
 */
require __DIR__ . '/shop.php';

/**
 * Emails since the last call, decoded enough to search in.
 *
 * @return string[]
 */
function mails(): array
{
    global $tmp;
    $mails = [];
    foreach (glob("$tmp/mail/*") as $file) {
        [$head, $body] = explode("\n\n", str_replace("\r\n", "\n", (string)file_get_contents($file)), 2);
        $mails[] = preg_replace_callback('/^Subject: (.+(?:\n[ \t].+)*)/m', fn ($m) => 'Subject: ' . iconv_mime_decode($m[1], 0, 'UTF-8'), $head) . "\n\n" . quoted_printable_decode($body);
        unlink($file);
    }
    return $mails;
}

// ------------------------------------------------------------------ setup
fails('not installed yet', 'product:list');
same('doctor reports a missing installation', 1, run(['doctor'])[0]);
same('version works before installation', trim((string)file_get_contents("$source/VERSION")), ok('version')['shopRex'] ?? null);
$install = ['install', '--db-host=' . $db['host'], '--db-port=' . $db['port'], '--db-name=' . $db['name'], '--db-user=' . $db['user'], '--url=http://localhost/shop', '--admin-user=boss', '--admin-email=boss@example.com', '--demo'];
$secrets = ['SHOPREX_INSTALL_DB_PASS' => $db['pass'], 'SHOPREX_INSTALL_ADMIN_PASS' => 'first-password'];
fails('--admin-pass', ...$install);
$result = run($install, env: $secrets);
check('install', $result[0] === 0, $result);
if ($result[0] !== 0) {
    exit(1);
}
$pdo = new PDO("mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset=utf8mb4", $db['user'], $db['pass']);
fails('already installed', ...$install);
rename("$shop/config/installed.php", "$tmp/installed.php");
[$code, , $err] = run($install, env: $secrets);
check('install refuses a database that is already in use', $code === 1 && str_contains($err, 'already contains'), $err);
// Reinstalling with the data of the shop
$state = fn () => $pdo->query('CHECKSUM TABLE ' . implode(',', $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN)))->fetchAll(PDO::FETCH_ASSOC);
$before = $state();
$keep = ['install', '--db-host=' . $db['host'], '--db-port=' . $db['port'], '--db-user=' . $db['user'], '--url=http://localhost/shop', '--keep-data'];
[$code, , $err] = run([...$keep, '--db-name=' . $db['name'] . '_x'], env: $secrets);
check('--keep-data does not start an empty shop after a typo', $code === 1 && str_contains($err, 'no shop') && !$pdo->query("SHOW DATABASES LIKE '{$db['name']}_x'")->fetchColumn(), $err);
check('--keep-data and --demo exclude each other', run([...$keep, '--db-name=' . $db['name'], '--demo'], env: $secrets)[0] !== 0);
$result = run([...$keep, '--db-name=' . $db['name']], env: $secrets);
check('reinstall with --keep-data', $result[0] === 0 && is_file("$shop/config/installed.php"), $result);
same('--keep-data leaves every table alone', $before, $state());
// An installation interrupted before its first administrator can be repeated
$rows = fn () => array_map(fn ($t) => (int)$pdo->query("SELECT COUNT(*) FROM $t")->fetchColumn(), ['product_variants', 'menu_items', 'shipping_weight_tiers', 'admin_users']);
$counts = $rows();
$pdo->exec('DELETE FROM admin_users');
unlink("$shop/config/installed.php");
$result = run($install, env: $secrets);
check('an interrupted installation can be repeated', $result[0] === 0, $result);
same('and nothing is there twice', $counts, $rows());
rename("$tmp/installed.php", "$shop/config/installed.php");
ok('doctor');
check('help lists the commands', str_contains(run(['help'], json: false)[1], 'product:create'));
fails('Did you mean: product:list', 'product:lst');
fails('Unknown option --foo', 'product:list', '--foo');
fails('Too many arguments', 'version', 'x');

// --------------------------------------------------------------- settings
$menu = fn () => array_column(ok('menu:list'), 'label');
check('English starter texts', in_array('Home', $menu(), true));
ok('setting:set', 'default_language', 'de');
same('the starter texts follow the default language', [true, 'Klassisches T-Shirt', 'Größe', 'Standardversand', 'Kleidung'], [in_array('Startseite', $menu(), true), row('SELECT name FROM products WHERE id = 1')['name'], row('SELECT name FROM product_options WHERE id = 1')['name'], row('SELECT name FROM shipping_methods WHERE id = 1')['name'], row('SELECT name FROM categories WHERE id = 1')['name']]);
ok('setting:set', 'default_language', 'en');
same('and back again, nothing lost', ['Classic T-Shirt', 'Klassisches T-Shirt', 'Standard Shipping'], [row('SELECT name FROM products WHERE id = 1')['name'], row("SELECT name FROM product_translations WHERE product_id = 1 AND language = 'de'")['name'], row('SELECT name FROM shipping_methods WHERE id = 1')['name']]);
ok('setting:set', 'default_language', 'de');
same('messages follow the shop language', true, str_contains(json_encode(ok('setting:set', 'shop_name', "Müller's Laden"), JSON_UNESCAPED_UNICODE), 'gespeichert'));
same('one setting leaves the others alone', 'Musterbank', ok('setting:get', 'bank_name'));
same('switches stay on', '1', ok('setting:get', 'payment_method_paypal_enabled'));
ok('setting:set', 'payment_method_paypal_enabled', '0');
same('switch off', '0', ok('setting:get', 'payment_method_paypal_enabled'));
ok('setting:set', 'stripe_secret_key', 'sk_test_example');
ok('setting:set', 'withdrawal_period_days', '30');
ok('setting:set', 'site_theme', 'ocean');
same('secret survives other changes', 'sk_test_example', ok('setting:get', 'stripe_secret_key'));
$list = array_column(ok('setting:list'), 'value', 'key');
same('secrets are masked', '********', $list['stripe_secret_key']);
same('secrets on request', 'sk_test_example', array_column(ok('setting:list', '--show-secrets'), 'value', 'key')['stripe_secret_key']);
ok('setting:set', 'stripe_secret_key', '');
same('secret removed', '', ok('setting:get', 'stripe_secret_key'));
fails('must be one of', 'setting:set', 'site_theme', 'pink');
fails('at least 4', 'setting:set', 'gdpr_inactivity_months', '1');
fails('Unknown setting', 'setting:set', 'nonsense', '1');
fails('must stay enabled', 'setting:set', 'enabled_languages', 'en');
ok('setting:set', 'site_url', 'http://localhost/shop2');
same('site_url saved', 'http://localhost/shop2', ok('setting:get', 'site_url'));
ok('setting:set', 'site_url', 'http://localhost/shop');
fails('http', 'setting:set', 'site_url', 'nonsense');

$image = imagecreatetruecolor(300, 200);
imagefill($image, 0, 0, imagecolorallocate($image, 200, 30, 30));
imagepng($image, "$tmp/red.png");
file_put_contents("$tmp/fake.png", 'no image');
ok('setting:favicon', "$tmp/red.png");
check('the original file is kept', is_file("$tmp/red.png"));
check('favicon stored', is_file("$shop/uploads/branding/" . row("SELECT setting_value v FROM settings WHERE setting_key = 'favicon_path'")['v']));

// --------------------------------------------- tax, shipping, numbering
$tax = ok('tax:create', '--name=Test 20', '--rate=20')['id'];
ok('tax:update', 'Test 20', '--rate=25');
same('tax keeps its name', ['Test 20', '25.00'], array_values(row("SELECT name, rate FROM tax_rates WHERE id = $tax")));
fails('must be the default', 'tax:update', (string)row('SELECT id FROM tax_rates WHERE is_default = 1')['id'], '--no-default');
fails('number like', 'tax:create', '--name=X', '--rate=abc');
same('one default rate', 1, count(array_filter(ok('tax:list'), fn ($r) => $r['is_default'])));
$ship = ok('shipping:create', '--name=Express', '--tier=2=9.90', '--tier=10=14.90', '--free-from=500')['id'];
ok('shipping:update', 'Express', '--name=Express mail', '--lang=en');
ok('tax:update', 'Test 20', '--name=Test rate', '--lang=en');
fails('default language', 'tax:create', '--name=X', '--rate=1', '--lang=en');
same('names in other languages', [[['language' => 'en', 'name' => 'Express mail']], 'Test rate'], [ok('shipping:show', 'Express')['translations'], row("SELECT name FROM tax_rate_translations WHERE tax_rate_id = $tax")['name']]);
ok('shipping:update', 'Express', '--extra-kg=5', '--extra-price=3', '--sort=7');
$method = ok('shipping:show', (string)$ship);
same('shipping tiers kept', ['2.00', '10.00'], array_map(fn ($t) => number_format((float)$t['up_to_weight_kg'], 2), $method['tiers']));
same('shipping values', [500.0, 7, 1], [(float)$method['free_shipping_min_order_value'], (int)$method['sort_order'], (int)$method['is_active']]);
check('shipping:list', count(ok('shipping:list')) >= 2);
same('changing prices keeps the translations', 1, count(ok('shipping:show', 'Express')['translations']));
$old = ok('shipping:create', '--name=Old', '--tier=1=1', '--no-active')['id'];
same('inactive method', '0', (string)row("SELECT is_active FROM shipping_methods WHERE id = $old")['is_active']);
fails('--yes', 'shipping:delete', 'Old');
ok('shipping:delete', 'Old', '--yes');
fails('Nothing found', 'shipping:show', 'Old');
ok('numbering:update', 'invoice', '--prefix=RE-', '--date-format=Y', '--padding=4', '--next=7', '--reset');
$numbers = array_column(ok('numbering:list'), null, 'type');
same('numbering changed', ['RE-', 7, 1], [$numbers['invoice']['prefix'], (int)$numbers['invoice']['next_value'], (int)$numbers['invoice']['reset_on_date_change']]);
check('other number ranges unchanged', $numbers['customer']['prefix'] !== 'RE-');
fails('must be one of', 'numbering:update', 'order', '--next=1');

// ---------------------------------------------------- categories, products
$category = ok('category:create', '--name=Gartenmöbel', '--intro=Schön draußen')['id'];
ok('category:update', (string)$category, '--lang=en', '--name=Garden furniture');
ok('category:update', (string)$category, '--sort=7', '--hidden', "--image=$tmp/red.png");
$shown = ok('category:show', (string)$category);
same('category keeps its name', ['Gartenmöbel', 7, 0, true], [$shown['name'], (int)$shown['sort_order'], (int)$shown['is_visible'], (string)$shown['image_path'] !== '']);
ok('category:update', (string)$category, '--visible', '--image=');
same('category shown again, image gone', [1, null, 7], array_values(row("SELECT is_visible, image_path, sort_order FROM categories WHERE id = $category")));
same('category translation', 'Garden furniture', array_column($shown['translations'], 'name', 'language')['en']);
same('intro kept', 'Schön draußen', array_column($shown['translations'], 'intro_text', 'language')['de']);
$sub = ok('category:create', '--name=Stühle', "--parent=$category")['id'];
fails('', 'category:update', (string)$category, "--parent=$sub");
fails('is not enabled', 'category:update', (string)$category, '--lang=xx', '--name=X');
check('category:list shows the tree', in_array('  Stühle', array_column(ok('category:list'), 'name'), true));

$chair = ok('product:create', '--name=Klappstuhl', '--sku=STUHL-1', "--category=$sub", '--price=119', '--price-mode=gross', '--stock=10', '--weight=4.5', '--status=active', '--max-per-order=6', '--short=Kurz')['id'];
$net = row("SELECT price FROM products WHERE id = $chair")['price'];
same('gross price is stored without VAT', 100.0, (float)$net);
ok('product:update', 'STUHL-1', '--lang=en', '--name=Folding chair');
ok('product:update', 'STUHL-1', '--discount-type=percent', '--discount=10', '--discount-until=2099-12-31 23:59', '--battery');
$shown = ok('product:show', 'STUHL-1');
same('product keeps everything else', ['Klappstuhl', $net, 'gross', 10, 6, 'Kurz', 'active', $sub], [$shown['name'], $shown['price'], $shown['price_entry_mode'], (int)$shown['stock_quantity'], (int)$shown['max_order_quantity'], $shown['short_description'], $shown['status'], (int)$shown['category_id']]);
same('new values', ['percent', '2099-12-31 23:59:00', 1], [$shown['discount_type'], $shown['discount_ends_at'], (int)$shown['contains_battery']]);
same('product translation', 'Folding chair', $shown['translations'][0]['name'] ?? null);
ok('product:update', 'STUHL-1', '--discount-type=none', '--max-per-order=');
same('fields can be cleared', [null, null], array_values(row("SELECT max_order_quantity, discount_value FROM products WHERE id = $chair")));
fails('number like', 'product:update', 'STUHL-1', '--price=billig');
fails('must be one of', 'product:update', 'STUHL-1', '--status=aktiv');
fails('is not a date', 'product:update', 'STUHL-1', '--available-from=irgendwann');
fails('Nothing found', 'product:update', 'GIBTSNICHT', '--price=1');
fails('SKU', 'product:create', '--name=Ohne Nummer', '--price=1');
fails('--discount-type', 'product:update', 'STUHL-1', '--discount=5');

$shirt = ok('product:create', '--name=Hemd', '--sku=HEMD', '--price=20', '--status=active', '--option=Größe=S,M', '--option=Farbe=Rot,Blau', '--variant=S,Rot=5', '--variant=M,Blau=2', '--weight=0.2')['id'];
$stock = fn () => array_column(ok('product:show', 'HEMD')['variants'], 'stock', 'combination');
same('variants', ['S,Rot' => 5, 'S,Blau' => 0, 'M,Rot' => 0, 'M,Blau' => 2], $stock());
ok('product:update', 'HEMD', '--surcharge=Größe:M=3.50', '--variant-sku=S,Rot=HEMD-S-ROT');
fails('no such value', 'product:update', 'HEMD', '--surcharge=XXL=1');
fails('ab 0', 'product:update', 'HEMD', '--surcharge=M=-3');
ok('product:update', 'HEMD', '--lang=en', '--name=Shirt', '--option=Size=S,M', '--option=Colour=Red,Blue');
ok('product:update', 'HEMD', '--variant=S,Blau=4', '--price=25');
same('one variant changed, the others kept', ['S,Rot' => 5, 'S,Blau' => 4, 'M,Rot' => 0, 'M,Blau' => 2], $stock());
same('option translations survive', 'Red', row("SELECT t.value FROM product_option_value_translations t JOIN product_option_values v ON v.id = t.product_option_value_id JOIN product_options o ON o.id = v.product_option_id WHERE o.product_id = $shirt AND v.value = 'Rot'")['value'] ?? null);
same('surcharge survives', '3.50', row("SELECT ov.price_modifier p FROM product_option_values ov JOIN product_options po ON po.id = ov.product_option_id WHERE po.product_id = $shirt AND ov.value = 'M'")['p']);
ok('product:update', 'HEMD', '--option=Größe=S,M,L', '--option=Farbe=Rot,Blau', '--variant=L,Rot=1');
same('a new value keeps the old stock', [5, 1, 0], [$stock()['S,Rot'], $stock()['L,Rot'], $stock()['L,Blau']]);
same('SKU of a combination survives', 'HEMD-S-ROT', array_column(ok('product:show', 'HEMD')['variants'], 'sku', 'combination')['S,Rot']);
fails('HEMD-S-ROT', 'product:create', '--name=Anderes', '--sku=HEMD-S-ROT', '--price=1');
fails('Combinations', 'product:update', 'HEMD', '--variant=XL,Rot=1');
$image = (string)ok('image:add', 'HEMD', "$tmp/red.png")['id'];
ok('product:update', 'HEMD', "--variant-image=S,Rot=$image");
ok('product:create', '--name=Saft', '--sku=SAFT', '--price=2', '--option=Inhalt=1\\,5 l,2 l', '--variant=1\\,5 l=8');
same('a value with a comma', ['1\\,5 l' => 8, '2 l' => 0], array_column(ok('product:show', 'SAFT')['variants'], 'stock', 'combination'));
same('and its stock', 9, ok('stock:adjust', 'SAFT', '1', '--variant=1\\,5 l')['stock']);
ok('product:delete', 'SAFT', '--yes');
$copy = ok('product:duplicate', 'HEMD');
$shown = ok('product:show', $copy['sku']);
same('a copy', ['draft', 'Shirt', 0, ''], [$shown['status'], $shown['translations'][0]['name'], array_sum(array_column($shown['variants'], 'stock')), implode('', array_column($shown['variants'], 'sku'))]);
check('a copy has its own images', count($shown['images']) === 1 && $shown['images'][0]['id'] != $image && $shown['variants'][0]['image_id'] == $shown['images'][0]['id'] && $shown['images'][0]['image_path'] !== ok('product:show', 'HEMD')['images'][0]['image_path']);
ok('product:delete', $copy['sku'], '--yes');
fails('same number of values', 'product:update', 'HEMD', '--lang=en', '--option=Size=S');
same('low stock filter', true, in_array('HEMD', array_column(ok('stock:list', '--low'), 'sku'), true));

ok('stock:adjust', 'STUHL-1', '5', '--reason=restock');
same('stock added', 13, ok('stock:adjust', 'STUHL-1', '--', '-2')['stock']);
same('variant stock', 7, ok('stock:adjust', 'HEMD', '2', '--variant=S,Rot')['stock']);
fails('pass --variant', 'stock:adjust', 'HEMD', '2');
fails('whole number', 'stock:adjust', 'STUHL-1', 'viel');
same('stock log', [-2, 5, 10], array_map('intval', array_column(ok('stock:log', '--product=STUHL-1'), 'change_qty')));

$first = ok('image:add', 'STUHL-1', "$tmp/red.png", '--description=Vorne')['id'];
$second = ok('image:add', 'STUHL-1', "$tmp/red.png", '--primary')['id'];
$images = array_column(ok('image:list', 'STUHL-1'), null, 'id');
same('main image', [0, 1], [(int)$images[$first]['is_primary'], (int)$images[$second]['is_primary']]);
fails('', 'image:add', 'STUHL-1', "$tmp/fake.png");
fails('Cannot read', 'image:add', 'STUHL-1', "$tmp/none.png");
ok('product:create', '--name=Anleitung', '--sku=DATEI', '--price=3', '--digital', '--status=active');
fails('Cannot read', 'file:add', 'DATEI', "$tmp/none.png");
$download = (string)ok('file:add', 'DATEI', "$tmp/red.png")['id'];
ok('file:replace', $download, "$tmp/fake.png");
same('files of a digital product', ['fake.png'], array_column(ok('file:list', 'DATEI'), 'file_name'));
same('shown with the product', [1, 1], [(int)ok('product:show', 'DATEI')['is_digital'], count(ok('product:show', 'DATEI')['files'])]);
ok('product:update', 'DATEI', '--price=4');
same('stays digital when something else changes', '1', (string)ok('product:show', 'DATEI')['is_digital']);
fails('sofortigen Bereitstellung', 'order:checkout', '--email=datei@example.com', '--item=DATEI', '--payment=bank_transfer', '--ship-name=D', '--address=W 1', '--postal-code=1', '--city=O', '--country=DE');
$bought = (string)ok('order:checkout', '--email=datei@example.com', '--item=DATEI', '--payment=bank_transfer', '--ship-name=D', '--address=W 1', '--postal-code=1', '--city=O', '--country=DE', '--download-consent')['id'];
same('downloads wait for the payment', 'waiting', ok('order:downloads', $bought)['state']);
fails('nicht freigegeben', 'order:downloads', $bought, '--send');
ok('order:cancel', $bought, '--yes');
ok('file:delete', $download, '--yes');
ok('product:delete', 'DATEI', '--yes');

ok('image:crop', (string)$first, '--x=10', '--y=10', '--width=100', '--height=80', '--target-width=50', '--target-height=40');
$crop = row("SELECT cropped_path p FROM product_images WHERE id = $first")['p'];
same('crop size', [50, 40], array_slice((array)getimagesize("$shop/uploads/products/$crop"), 0, 2));
ok('image:sort', 'STUHL-1', (string)$second);
same('image order', [$second, $first], array_map('intval', array_column(ok('image:list', 'STUHL-1'), 'id')));
fails('from this list', 'image:sort', 'STUHL-1', '99999');
ok('image:update', (string)$first, '--description=Hinten');
ok('image:delete', (string)$second, '--yes');
check('image file deleted', !is_file("$shop/uploads/products/{$images[$second]['image_path']}"));

// ------------------------------------------------------ content
$page = ok('page:create', '--title=Über den Laden', '--content=-')['id'];
[$code] = run(['page:update', (string)$page, '--content=-'], '<p>Text "mit" Sonderzeichen</p>');
same('text from standard input', '<p>Text "mit" Sonderzeichen</p>', row("SELECT content FROM pages WHERE id = $page")['content']);
file_put_contents("$tmp/page.html", '<p>Aus Datei</p>');
ok('page:update', (string)$page, "--content=@$tmp/page.html");
$slug = ok('page:show', (string)$page)['slug'];
ok('page:create', '--lang=en', '--title=About', "--slug=$slug", '--content=x');
same('page by slug and language', ['About', 'Über den Laden'], [ok('page:show', $slug, '--lang=en')['title'], ok('page:show', $slug)['title']]);
fails('', 'page:delete', 'legal-notice', '--yes');
check('page:list', count(ok('page:list', '--lang=de')) > 3);
$item = ok('menu:create', '--label=Laden', "--link=page:$slug")['id'];
ok('menu:update', (string)$item, '--lang=en', '--label=Shop');
ok('menu:update', (string)$item, '--no-active');
same('menu item', ['Laden', 'page', $slug, 0], [...array_values(row("SELECT label, link_type, link_value FROM menu_items WHERE id = $item")), (int)row("SELECT is_active FROM menu_items WHERE id = $item")['is_active']]);
same('menu translation', 'Shop', row("SELECT label FROM menu_item_translations WHERE menu_item_id = $item AND language = 'en'")['label']);
ok('menu:sort', (string)$item);
same('menu order', $item, (int)ok('menu:list', '--location=main')[0]['id']);
fails('no page', 'menu:create', '--label=X', '--link=page:nix');
ok('menu:delete', (string)$item, '--yes');
file_put_contents("$tmp/terms.txt", "Erste Zeile\nZweite Zeile äöü");
$legal = ok('legal:save', 'agb', '--title=AGB', "--text=@$tmp/terms.txt")['id'];
ok('legal:save', 'agb', '--title=Unsere AGB');
$document = ok('legal:show', (string)$legal);
same('legal document keeps its text', ['Unsere AGB', "Erste Zeile\nZweite Zeile äöü"], [$document['title'], $document['generated_text']]);
$pdf = "$shop/storage/legal_documents/" . $document['generated_pdf_path'];
check('legal PDF', str_starts_with((string)file_get_contents($pdf), '%PDF-'));
copy($pdf, "$tmp/own.pdf");
ok('legal:save', 'agb', "--file=$tmp/own.pdf");
same('uploaded document', 'uploaded', ok('legal:list')[0]['source_mode']);
ok('legal:delete', (string)$legal, '--yes');

$templates = ok('email:templates');
same('every seeded template can be edited', [], array_diff($pdo->query('SELECT DISTINCT template_key FROM email_templates')->fetchAll(PDO::FETCH_COLUMN), array_column($templates, 'key')));
$before = ok('email:template', 'order_status_update');
ok('email:template-save', 'order_status_update', '--subject=Neues zu {{order_number}}');
$after = ok('email:template', 'order_status_update');
same('template keeps its text', ['Neues zu {{order_number}}', $before['body_html']], [$after['subject'], $after['body_html']]);
fails('', 'email:template', 'nonsense');
mails();
ok('email:test', 'someone@example.com');
same('test email', 1, count(mails()));
fails('valid email', 'email:test', 'nobody');

// -------------------------------------------------- database updates
require_once "$source/src/Services/Installer.php";
require_once "$source/src/Services/SettingsRepository.php";
require_once "$source/src/Services/Migrator.php";
/** A new database from this schema, updated with the files in $upgrades; returns its tables and the keys of its seeded rows. */
$build = function (string $suffix, string $schema, ?string $upgrades = null) use ($db, $tmp): array {
    $name = $db['name'] . $suffix;
    $pdo = new PDO("mysql:host={$db['host']};port={$db['port']};charset=utf8mb4", $db['user'], $db['pass']);
    $pdo->exec("DROP DATABASE IF EXISTS `$name`");
    $pdo->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `$name`");
    file_put_contents("$tmp/schema.sql", $schema);
    $errors = ShopRex\Services\Installer::runSqlFile($pdo, "$tmp/schema.sql");
    if ($upgrades !== null) {
        $errors = [...$errors, ...(new ShopRex\Services\Migrator($pdo, new ShopRex\Services\SettingsRepository($pdo), $upgrades))->run()['errors']];
    }
    $all = fn (string $sql) => $pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN);
    return [
        'errors'  => $errors,
        'columns' => $all("SELECT CONCAT_WS(' ', table_name, column_name, column_type, is_nullable, COALESCE(column_default, 'NULL'), extra) FROM information_schema.columns WHERE table_schema = '$name' ORDER BY 1"),
        'indexes' => $all("SELECT CONCAT_WS(' ', table_name, MAX(non_unique), GROUP_CONCAT(column_name ORDER BY seq_in_index)) FROM information_schema.statistics WHERE table_schema = '$name' GROUP BY table_name, index_name ORDER BY 1"),
        'keys'    => $all("SELECT CONCAT_WS(' ', k.table_name, k.column_name, k.referenced_table_name, k.referenced_column_name, r.delete_rule) FROM information_schema.key_column_usage k JOIN information_schema.referential_constraints r ON r.constraint_schema = k.constraint_schema AND r.constraint_name = k.constraint_name WHERE k.table_schema = '$name' ORDER BY 1"),
        'rows'    => $all("SELECT CONCAT('setting ', setting_key) k FROM settings UNION SELECT CONCAT('template ', template_key, ' ', language) FROM email_templates UNION SELECT CONCAT('page ', slug, ' ', language) FROM pages UNION SELECT CONCAT('number ', type) FROM number_sequences ORDER BY 1"),
    ];
};
/** What differs between an updated and a new database. */
$differences = fn (array $a, array $b) => array_filter(array_map(fn ($key) => [...array_diff($a[$key], $b[$key]), ...array_diff($b[$key], $a[$key])], array_combine(array_keys($a), array_keys($a))));
$schema = (string)file_get_contents("$source/sql/schema.sql");
$new = $build('_new', $schema);
same('a new database has no errors', [[], true], [$new['errors'], count($new['columns']) > 300]);
// The check itself: a shop that lacks a column and a setting, with and without the update for it
$older = str_replace('    contains_battery TINYINT(1) NOT NULL DEFAULT 0,', '', $schema);
mkdir("$tmp/upgrades");
same('a missing update is noticed', ['products contains_battery tinyint(1) NO 0 '], $differences($build('_old', $older, "$tmp/upgrades"), $new)['columns'] ?? []);
file_put_contents("$tmp/upgrades/upgrade-99.01.sql", 'ALTER TABLE products ADD COLUMN contains_battery TINYINT(1) NOT NULL DEFAULT 0;');
same('with the update both are the same', [], $differences($build('_old', $older, "$tmp/upgrades"), $new));
same('no errors noted', [], ok('error:list'));
ok('error:report', "--output=$tmp/errors.txt");
check('the report names version and settings', str_contains((string)file_get_contents("$tmp/errors.txt"), 'shopRex: ' . ok('version')['shopRex']));
ok('error:clear', '--yes');

// The real thing: a shop installed with 4.00, updated with the files in sql/
$published = (string)shell_exec('git -C ' . escapeshellarg($source) . ' show v4.00:sql/schema.sql 2>/dev/null');
if ($published !== '') {
    // Except for the page about accessibility: an update doesn't publish a statement nobody has checked
    // or a legal text in a further language. It writes down the languages the shop has had so far.
    $notUpdated = ['page accessibility de', 'page accessibility en', 'page accessibility fr'];
    foreach (['es', 'nl', 'pl'] as $l) {
        foreach (['about-us', 'accessibility', 'battery-return', 'copyright', 'legal-notice', 'privacy-policy', 'right-of-withdrawal', 'terms-conditions'] as $legal) {
            $notUpdated[] = "page $legal $l";
        }
    }
    sort($notUpdated);
    array_unshift($notUpdated, 'setting enabled_languages');
    same('an updated 4.00 equals a new shop', ['rows' => $notUpdated], $differences($build('_old', $published, "$source/sql"), $new));
} else {
    echo "Skipped: updating a shop from 4.00 (needs git and the tag v4.00).\n";
}

same('a new shop is up to date', ['4.04', []], [ok('db:status')['database'], ok('db:status')['waiting']]);
ok('db:update');
file_put_contents("$shop/sql/upgrade-99.01.sql", "-- test\nALTER TABLE products ADD COLUMN test_a INT NULL;\nALTER TABLE products ADD COLUMN test_b INT NULL;");
file_put_contents("$shop/sql/upgrade-99.02.sql", "INSERT IGNORE INTO settings (setting_key, setting_value) VALUES ('test_setting', 'a;b''c');");
file_put_contents("$shop/sql/upgrade-3.99.sql", 'DROP TABLE products;');
$pdo->exec('ALTER TABLE products ADD COLUMN test_a INT NULL'); // left over from an interrupted attempt
same('waiting updates, oldest first', ['99.01', '99.02'], ok('db:status')['waiting']);
fails('db:update', 'product:list');
same('doctor reports it', 1, run(['doctor'])[0]);
ok('db:update');
same('applied', [[], '99.02'], [ok('db:status')['waiting'], ok('db:status')['database']]);
same('with its content', ["a;b'c", 1], [$pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'test_setting'")->fetchColumn(), $pdo->query("SHOW COLUMNS FROM products LIKE 'test_b'")->rowCount()]);
file_put_contents("$shop/sql/upgrade-99.03.sql", 'ALTER TABLE no_such_table ADD COLUMN x INT;');
fails('no_such_table', 'db:update');
same('a failed update stays waiting', ['99.03'], ok('db:status')['waiting']);
unlink("$shop/sql/upgrade-99.03.sql");
file_put_contents("$shop/sql/upgrade-99.04.sql", 'SELECT 1;');
chmod("$shop/sql/upgrade-99.04.sql", 0);
if (!is_readable("$shop/sql/upgrade-99.04.sql")) { // root reads everything
    fails('upgrade-99.04.sql', 'db:update');
    same('an unreadable update stays waiting', ['99.04'], ok('db:status')['waiting']);
}
array_map('unlink', glob("$shop/sql/upgrade-*.sql"));
$pdo->exec("DELETE FROM settings WHERE setting_key = 'db_version'");
fails('4.00', 'db:update');
fails('db:update', 'product:list');
$pdo->exec("INSERT INTO settings VALUES ('db_version', '4.01')");
$pdo->exec("DELETE FROM settings WHERE setting_key = 'test_setting'");
$pdo->exec('ALTER TABLE products DROP COLUMN test_a, DROP COLUMN test_b');
ok('product:list');

// ------------------------------------------------------ maintenance
same('shop is open', 'off', ok('maintenance:show')['mode']);
ok('maintenance:set', 'full', '--lang=en', '--title=Moving house', "--text=Line 1\nLine 2");
$shown = ok('maintenance:show');
same('closed with own text', ['full', 'Moving house', "Line 1\nLine 2"], [$shown['mode'], ...array_values($shown['texts']['full']['en'])]);
check('other texts stay as they were', $shown['texts']['full']['de']['title'] === 'Wir sind bald wieder da');
fails('must be one of', 'maintenance:set', 'vielleicht');
fails('belong to', 'maintenance:set', 'off', '--title=X');
fails('maintenance:set', 'setting:set', 'maintenance_mode', 'full');
ok('maintenance:set', 'accounts');
check('the command line is never locked out', array_key_exists('items', ok('route:call', 'GET', '/cart')));
ok('maintenance:set', 'full', '--lang=en', '--title=', '--text=');
same('standard text again', 'We will be back soon', ok('maintenance:show')['texts']['full']['en']['title']);
ok('maintenance:set', 'off');

// ------------------------------------------------------ customers
$customer = ok('customer:create', '--first-name=<b>Eva</b>', "--last-name=O'Neil", '--email=eva@example.com', '--password=customer-password')['id'];
$mail = implode(mails());
check('welcome email, name escaped', str_contains($mail, '&lt;b&gt;Eva') && !str_contains(explode('text/html', $mail, 2)[1] ?? '<b>Eva</b>', '<b>Eva</b>'), $mail);
check('no HTML entities in the subject', (bool)preg_match("/^Subject: .*Müller's Laden.*<b>Eva<\/b>/m", $mail), $mail);
fails('', 'customer:create', '--first-name=A', '--last-name=B', '--email=eva@example.com');
$tester = ok('customer:create', '--test', '--first-name=Tim', '--last-name=Test', '--email=tim@example.com')['id'];
ok('customer:update', 'eva@example.com', '--invoice');
same('purchase on invoice', 1, (int)ok('customer:show', 'eva@example.com')['can_pay_on_invoice']);
check('no password hash in the output', !array_key_exists('password_hash', ok('customer:show', (string)$customer)));
ok('customer:reset-password', 'eva@example.com');
check('reset link', str_contains(implode(mails()), 'http://localhost/shop/reset-password?token='));
ok('customer:update', 'eva@example.com', '--status=blocked', '--no-invoice');
fails('Not sent', 'customer:reset-password', 'eva@example.com');
ok('customer:update', 'eva@example.com', '--status=active', '--invoice', '--password=another-password');
check('password changed', password_verify('another-password', row("SELECT password_hash h FROM customers WHERE id = $customer")['h']));
same('customer:list', 1, count(ok('customer:list', '--search=eva@')));

// ------------------------------------------------------ orders
$address = ["--ship-name=<a href='http://evil.example'>Eva</a>", '--address=Weg 1', '--postal-code=12345', '--city=Ort', '--country=Deutschland'];
mails();
$stockBefore = (int)row("SELECT stock_quantity s FROM products WHERE id = $chair")['s'];
$order = ok('order:checkout', '--customer=eva@example.com', '--item=STUHL-1:2', '--item=HEMD:1:M,Blau', '--payment=bank_transfer', '--shipping-method=Express', ...$address);
$mail = mails();
same('order confirmation, and a notice to the shop', 2, count($mail));
usort($mail, fn ($a, $b) => str_contains($b, 'application/pdf') <=> str_contains($a, 'application/pdf'));
check('no injected link', !str_contains(explode('text/html', $mail[0], 2)[1] ?? '', "<a href='http://evil.example'>"));
check('invoice attached', str_contains($mail[0], 'application/pdf'));
same('total: 2 x 119 + 29.75 + 3.50 for the option + shipping', round(238 + 25 * (1 + (float)row("SELECT COALESCE((SELECT rate FROM tax_rates WHERE id = p.tax_rate_id), 0) r FROM products p WHERE id = $shirt")['r'] / 100) + 3.5 + 14.9, 2), (float)$order['total']);
same('stock reduced', $stockBefore - 2, (int)row("SELECT stock_quantity s FROM products WHERE id = $chair")['s']);
same('variant stock reduced', 1, $stock()['M,Blau']);
$number = $order['order_number'];
$shown = ok('order:show', $number);
same('order items', 2, count($shown['items']));
same('order language', 'de', $shown['language']);
check('invoice number from the number range', str_starts_with($shown['invoice'], 'RE-' . date('Y')), $shown['invoice']);
fails('Choose the options', 'order:checkout', '--email=x@example.com', '--item=HEMD:1', '--payment=bank_transfer', ...$address);
fails('Lager', 'order:checkout', '--email=x@example.com', '--item=HEMD:3:M,Blau', '--payment=bank_transfer', '--shipping-method=Express', ...$address);
fails('auf Lager', 'order:checkout', '--email=x@example.com', '--item=STUHL-1:500', '--payment=bank_transfer', '--shipping-method=Express', ...$address);
fails('Pflichtfelder', 'order:checkout', '--email=x@example.com', '--item=STUHL-1', '--payment=paypal', '--shipping-method=Express', ...$address);
fails('Lieferadresse', 'order:checkout', '--email=x@example.com', '--item=STUHL-1', '--payment=bank_transfer', '--shipping-method=Express');
fails('Versandart', 'order:checkout', '--email=x@example.com', '--item=STUHL-1', '--payment=bank_transfer', ...$address);
$guest = ok('order:checkout', '--email=guest@example.com', '--item=STUHL-1', '--payment=bank_transfer', '--shipping-method=Express', '--locale=en', ...$address);
same('guest order in English', 'en', ok('order:show', $guest['order_number'])['language']);
$test = ok('order:checkout', '--customer=tim@example.com', '--item=STUHL-1', '--payment=bank_transfer', '--shipping-method=Express', ...$address);
same('test order costs no stock', $stockBefore - 3, (int)row("SELECT stock_quantity s FROM products WHERE id = $chair")['s']);
same('test order', [$test['id']], array_map('intval', array_column(ok('order:list', '--type=test'), 'id')));

$manual = ok('order:create', '--email=phone@example.com', '--item=STUHL-1:1', '--payment=invoice', '--paid', '--notes=Telefon', ...$address);
same('manual order', ['paid', 'Telefon', 'phone@example.com'], [ok('order:show', (string)$manual['id'])['payment_status'], ok('order:show', (string)$manual['id'])['admin_notes'], ok('order:show', (string)$manual['id'])['customer_email']]);
$itemId = (string)ok('order:show', (string)$manual['id'])['items'][0]['id'];
ok('order:items', (string)$manual['id'], "--quantity=$itemId=3", '--add=HEMD:1:S,Rot');
same('items edited', [3, 1], array_map('intval', array_column(ok('order:show', (string)$manual['id'])['items'], 'quantity')));
ok('order:items', (string)$manual['id'], '--remove=' . ok('order:show', (string)$manual['id'])['items'][1]['id']);
fails('has no item', 'order:items', (string)$manual['id'], '--remove=99999');
$history = ok('order:show', (string)$manual['id'])['history'];
same('history', 3, count($history));
fails('--yes', 'order:cancel', (string)$manual['id']);
fails('', 'order:refund', (string)$manual['id'], '--amount=1', '--yes');
fails('', 'order:settle-refund', (string)$manual['id'], '1');
ok('order:cancel', (string)$manual['id'], '--yes');
same('cancelled, stock returned', ['cancelled', $stockBefore - 3], [ok('order:show', (string)$manual['id'])['status'], (int)row("SELECT stock_quantity s FROM products WHERE id = $chair")['s']]);

mails();
ok('order:remind', $number);
$mail = implode(mails());
check('reminder with a German date', str_contains($mail, date('d.m.Y')) && !str_contains($mail, date('Y-m-d')), $mail);
ok('order:update', $number, '--status=shipped', '--payment-status=paid', '--notes=Paket 1', '--notify');
$mail = implode(mails());
check('status in German', str_contains($mail, 'Versendet') && !str_contains($mail, '>shipped<'), $mail);
check('own subject used', str_contains($mail, "Subject: Neues zu $number"), $mail);
ok('order:update', $number, '--notes=Paket 2');
same('order keeps its status', ['shipped', 'paid', 'Paket 2'], array_values(row("SELECT status, payment_status, admin_notes FROM orders WHERE order_number = '$number'")));
fails('', 'order:remind', $number);
fails('Nothing to change', 'order:update', $number);
same('order:list by status', [$number], array_column(ok('order:list', '--status=shipped'), 'order_number'));
same('order:list by customer', [$number], array_column(ok('order:list', '--customer=eva@example.com'), 'order_number'));
ok('invoice:save', $number, "--output=$tmp/invoice.pdf");
check('invoice file', str_starts_with((string)file_get_contents("$tmp/invoice.pdf"), '%PDF-'));
ok('invoice:send', $number);
check('invoice sent again', str_contains(implode(mails()), 'application/pdf'));
check('invoice:list', count(ok('invoice:list')) >= 2);
$finance = ok('finance:show');
same('revenue without test orders', (float)$order['total'], round((float)$finance['totalRevenue'] - array_sum(array_map(fn ($o) => $o['status'] === 'cancelled' && $o['payment_status'] === 'paid' ? (float)$o['total'] : 0, ok('order:list', '--type=real'))), 2));
ok('finance:report', "--output=$tmp/report.pdf");
check('annual report', str_starts_with((string)file_get_contents("$tmp/report.pdf"), '%PDF-'));

// ------------------------------------- contact, withdrawal, warranty
mails();
$message = ok('contact:create', '--name=Gast', '--email=gast@example.com', '--message=Hallo')['id'];
$mail = mails();
same('two contact emails', 2, count($mail));
same('the shop can reply to the customer', 1, count(array_filter($mail, fn ($m) => str_contains($m, 'Reply-To: gast@example.com'))));
check('no English placeholder', !str_contains(implode($mail), 'no subject'));
fails('', 'contact:create', '--name=Gast', '--email=kaputt', '--message=Hallo');
ok('contact:update', (string)$message, '--status=replied', '--notes=Erledigt');
same('contact message', ['replied', 'Erledigt'], [ok('contact:show', (string)$message)['status'], ok('contact:show', (string)$message)['admin_notes']]);
same('contact:list', 1, count(ok('contact:list', '--status=replied')));
$withdrawal = ok('withdrawal:create', $number)['id'];
$mail = mails();
same('withdrawal: shop can reply', 1, count(array_filter($mail, fn ($m) => str_contains($m, 'Reply-To: eva@example.com'))));
fails('', 'withdrawal:create', $number);
$couponId = ok('coupon:create', '--code=CLI5', '--value=5', '--min-order=20', '--max-uses=3')['id'];
ok('coupon:update', 'CLI5', '--no-active', '--until=2030-12-31', '--min-order=');
same('coupon changed, the rest kept', ['5.00', null, '2030-12-31', 3, 0], array_values(row("SELECT value, min_order_value, ends_at, max_uses, is_active FROM coupons WHERE id = $couponId")));
same('coupon:list', ['CLI5'], array_column(ok('coupon:list'), 'code'));
ok('coupon:delete', 'CLI5', '--yes');
same('coupon gone', 0, (int)row('SELECT COUNT(*) n FROM coupons')['n']);
$reviewer = (int)row('SELECT id FROM customers ORDER BY id LIMIT 1')['id'];
$pdo->exec("INSERT INTO product_reviews (product_id, customer_id, author_name, rating) SELECT MIN(id), $reviewer, 'T.', 3 FROM products");
$reviewId = ok('review:list', '--status=pending')[0]['id'];
ok('review:approve', $reviewId);
same('review counted', 1, (int)row('SELECT SUM(rating_count) n FROM products')['n']);
ok('review:reject', $reviewId);
same('review not counted', 0, (int)row('SELECT SUM(rating_count) n FROM products')['n']);
ok('review:delete', $reviewId, '--yes');
same('no reviews left', [], ok('review:list'));
ok('order:export', "--output=$tmp/orders.csv");
ok('finance:export', "--output=$tmp/bookings.csv");
ok('order:bulk', $guest['order_number'], '--action=packing', "--output=$tmp/packing.pdf");
ok('product:export', "--output=$tmp/products.csv");
check('files written', str_contains((string)file_get_contents("$tmp/orders.csv"), $guest['order_number']) && str_starts_with((string)file_get_contents("$tmp/packing.pdf"), '%PDF') && filesize("$tmp/bookings.csv") > 50);
same('importing the export changes nothing', ['same'], array_values(array_unique(array_column(ok('product:import', "$tmp/products.csv"), 'state'))));
file_put_contents("$tmp/new.csv", "sku,name,price_net\nCSV-1,Aus der Datei,2.50\nCSV-2,,\n");
same('dry run', ['new', 'error'], array_column(ok('product:import', "$tmp/new.csv", '--dry-run'), 'state'));
same('nothing imported yet', null, row("SELECT id FROM products WHERE sku = 'CSV-1'") ?: null);
ok('product:import', "$tmp/new.csv");
same('imported as a draft', ['Aus der Datei', '2.50', 'draft'], array_values(row("SELECT name, price, status FROM products WHERE sku = 'CSV-1'")));
ok('withdrawal:create', $guest['order_number'], '--reason=Zu groß');
check('guests get a confirmation with items and number', (bool)array_filter(mails(), fn ($m) => str_contains($m, 'WD-') && str_contains($m, 'Zu groß') && preg_match('/- \d+ x /', $m)));
ok('customer:update', 'eva@example.com', "--last-name=O'Neil-Kunz", '--phone=0123');
same('details changed', ['<b>Eva</b>', "O'Neil-Kunz", '0123'], array_values(row("SELECT first_name, last_name, phone FROM customers WHERE email = 'eva@example.com'")));
$address = ['--address1=Weg 1', '--postal-code=12345', '--city=Ort', '--country=Germany'];
ok('address:save', 'eva@example.com', '--name=Eva', ...$address);
ok('address:save', 'eva@example.com', '--name=Eva', ...$address);
same('the same address is stored once and is the default', [1, 1], [count(ok('address:list', 'eva@example.com')), ok('address:list', 'eva@example.com')[0]['is_default']]);
ok('address:save', 'eva@example.com', '--name=Büro', '--default', ...$address);
$addresses = ok('address:list', 'eva@example.com');
same('new default first', ['Büro', 1, 0], [$addresses[0]['full_name'], $addresses[0]['is_default'], $addresses[1]['is_default']]);
ok('address:save', 'eva@example.com', '--id=' . $addresses[1]['id'], '--city=Neustadt');
same('only the city changed', ['Eva', 'Neustadt'], [ok('address:list', 'eva@example.com')[1]['full_name'], ok('address:list', 'eva@example.com')[1]['city']]);
fails('', 'address:save', 'eva@example.com', '--name=Nur Name');
ok('address:delete', 'eva@example.com', (string)$addresses[0]['id'], '--yes');
same('another one becomes the default', [1, 1], [count(ok('address:list', 'eva@example.com')), ok('address:list', 'eva@example.com')[0]['is_default']]);
ok('withdrawal:update', (string)$withdrawal, '--status=approved', '--notes=In Ordnung', '--notify');
check('withdrawal approved by email', str_contains(implode(mails()), 'genehmigt'));
same('withdrawal', ['approved', 'In Ordnung', 2], [ok('withdrawal:show', (string)$withdrawal)['status'], ok('withdrawal:show', (string)$withdrawal)['admin_notes'], count(ok('withdrawal:show', (string)$withdrawal)['items'])]);
same('withdrawal:list', 1, count(ok('withdrawal:list', '--status=approved')));
$itemId = (string)ok('order:show', $number)['items'][0]['id'];
$ticket = ok('rma:create', $number, $itemId, '--description=Bein ab', "--photo=$tmp/red.png", "--photo=$tmp/fake.png");
same('only the real photo is stored', 1, $ticket['photos']);
check('claim type in German', str_contains(implode(mails()), 'Gesetzliche Gewährleistung'));
fails('', 'rma:create', $number, '99999', '--description=X');
ok('rma:update', (string)$ticket['id'], '--status=awaiting_return', '--resolution=Bitte einsenden', '--notify');
check('ticket status in German', str_contains(implode(mails()), 'Rücksendung erwartet'));
same('ticket', ['awaiting_return', 'Bitte einsenden'], [ok('rma:show', (string)$ticket['id'])['status'], ok('rma:show', (string)$ticket['id'])['resolution_notes']]);
same('rma:list', 1, count(ok('rma:list')));
fails('', 'order:items', $number, "--remove=$itemId", '--add=STUHL-1');

// --------------------------------------------- accounts, jobs, routes
$manager = ok('admin:create', '--username=helfer', '--email=helfer@example.com', '--password=helper-password')['id'];
ok('admin:update', 'helfer', '--status=disabled');
same('admin', ['helfer', 'manager', 'disabled'], array_values(row("SELECT username, role, status FROM admin_users WHERE id = $manager")));
run(['admin:update', 'boss', '--password=-'], "second-password\n");
check('forgotten password', password_verify('second-password', row("SELECT password_hash h FROM admin_users WHERE username = 'boss'")['h']));
fails('', 'admin:delete', 'boss', '--yes');
ok('admin:delete', 'helfer', '--yes');
same('admin:list', ['boss'], array_column(ok('admin:list'), 'username'));
check('audit log names the command line', str_starts_with((string)(ok('audit:list')[0]['username'] ?? ''), 'cli'));
$figures = ok('dashboard');
same('dashboard', 1, $figures['testOrderCount']);
ok('page:update', 'terms-conditions', '--content=<p>Neue Fassung</p>', '--lang=de', '--terms-accept');
same('no email without --terms-notify', 0, ok('cron:mails')['sent']);
$versions = ok('terms:list');
same('version of the terms: agree again', 1, (int)$versions[0]['must_accept']);
check('its text', str_contains((string)json_encode(ok('terms:show', (string)$versions[0]['id'])), 'Neue Fassung'));
fails('no such version', 'terms:show', '99999');
fails('switched off', 'product:update', 'STUHL-1', '--tier-price=10=99');
fails('switched off', 'product:update', 'STUHL-1', '--license=pool');
ok('setting:set', 'license_keys_enabled', '1');
ok('product:update', 'STUHL-1', '--digital', '--license=pool');
file_put_contents("$tmp/keys.txt", "B-1\r\nB-2\r\n");
fails('lacks no license keys', 'license:send', (string)row('SELECT MAX(id) id FROM orders')['id'], '--key=A-1');
same('no order lacks a key', [], ok('license:waiting'));
ok('license:add', 'STUHL-1', '--key=A-1', "--file=$tmp/keys.txt");
fails('--key', 'license:add', 'STUHL-1');
same('license keys', ['A-1', 'B-1', 'B-2'], array_column(ok('license:list', 'STUHL-1'), 'license_key'));
ok('license:delete', (string)ok('license:list', 'STUHL-1')[0]['id'], '--yes');
same('two are left', 2, (int)ok('license:products')[0]['free']);
ok('product:update', 'STUHL-1', '--no-digital', '--license=none');
ok('setting:set', 'license_keys_enabled', '0');
ok('setting:set', 'newsletter_enabled', '1');
$pdo->exec("INSERT INTO newsletter_subscribers (email, language, token, confirmed_at) VALUES ('nele@example.com', 'de', REPEAT('b', 32), NOW()), ('ole@example.com', 'en', REPEAT('c', 32), NOW())");
same('subscribers', ['de' => 1, 'en' => 1], ok('newsletter:subscribers'));
$id = (string)ok('newsletter:create', '--subject=Neu', '--content=<p>Hallo</p>', '--language=de')['id'];
ok('newsletter:update', $id, '--subject=Neues');
ok('newsletter:test', $id, 'test@example.com');
ok('newsletter:send', $id, '--yes');
same('only to readers of German', ['Neues', 1, 1], (fn ($n) => [$n['subject'], (int)$n['recipients'], (int)$n['waiting']])(ok('newsletter:list')[0]));
ok('newsletter:unsubscribe', 'nele@example.com');
same('who leaves gets nothing any more', 0, (int)ok('newsletter:list')[0]['waiting']);
ok('newsletter:delete', $id, '--yes');
ok('newsletter:unsubscribe', 'ole@example.com');
ok('setting:set', 'newsletter_enabled', '0');
foreach (['companies', 'groups', 'tier_prices', 'minimums', 'quotes'] as $name) {
    ok('setting:set', "b2b_{$name}_enabled", '1');
}
$group = ok('group:create', '--name=Händler', '--discount=5', '--net')['id'];
ok('group:update', 'Händler', '--min-order=50');
same('a customer group', ['Händler', '5.00', 1, '50.00'], (fn ($g) => [$g['name'], $g['discount_percent'], (int)$g['shows_net'], $g['min_order_value']])(ok('group:list')[0]));
ok('product:update', 'STUHL-1', '--tier-price=10=99', '--tier-price=Händler:5=95', '--min-per-order=2', '--quantity-step=2');
ok('product:update', 'STUHL-1', '--price=119'); // doesn't touch them
same('tier prices and quantities', [2, 2, 2], [(int)$pdo->query('SELECT COUNT(*) FROM product_tier_prices')->fetchColumn(), ...array_map('intval', $pdo->query("SELECT min_order_quantity, quantity_step FROM products WHERE sku = 'STUHL-1'")->fetch(PDO::FETCH_NUM))]);
ok('product:update', 'STUHL-1', '--tier-price=', '--min-per-order=', '--quantity-step=');
same('removed', 0, (int)$pdo->query('SELECT COUNT(*) FROM product_tier_prices')->fetchColumn());
same('no quotes', [], ok('quote:list'));
$pdo->exec('INSERT INTO quotes (customer_id) SELECT MIN(id) FROM customers');
$quote = (string)$pdo->lastInsertId();
$pdo->exec("INSERT INTO quote_items (quote_id, product_id, product_name, sku, quantity, listed_price) SELECT $quote, id, name, sku, 2, price FROM products WHERE sku = 'STUHL-1'");
ok('quote:offer', $quote, '--price=' . ok('quote:show', $quote)['items'][0]['id'] . '=8.50', '--answer=Gern');
same('offered', ['offered', '8.5000'], (fn ($q) => [$q['status'], $q['items'][0]['price']])(ok('quote:show', $quote)));
ok('quote:reject', $quote);
fails('', 'quote:show', 'Q-00099');
ok('group:delete', 'Händler', '--yes');
foreach (['companies', 'groups', 'tier_prices', 'minimums', 'quotes'] as $name) {
    ok('setting:set', "b2b_{$name}_enabled", '0');
}
ok('market:set', '--international', '--home=DE', '--price-mode=net');
ok('country:set', 'Austria', '--no-tax-free');
ok('currency:set', 'CHF', '0.95');
fails('Unknown country', 'country:set', 'Atlantis');
fails('', 'currency:set', 'XXX', '1');
same('countries and currencies', [true, 'DE', 'net', ['AT'], ['CHF']], (fn ($m) => [$m['international'], $m['home'], $m['price_mode'], array_keys($m['countries']), array_column($m['currencies'], 'code')])(ok('market:show')));
ok('country:remove', 'AT');
ok('currency:remove', 'CHF');
ok('market:set', '--no-international', '--price-mode=gross');
same('reminders are off', false, ok('cron:reminders')['enabled']);
ok('setting:set', 'payment_reminder_auto_send', '1');
$pdo->exec("UPDATE orders SET created_at = NOW() - INTERVAL 20 DAY WHERE order_number = '{$guest['order_number']}'");
mails();
same('one reminder', 1, ok('cron:reminders')['sent']);
check('reminder in English', str_contains(implode(mails()), 'Payment reminder'));
$pdo->exec("UPDATE customers SET created_at = NOW() - INTERVAL 5 YEAR, last_login_at = NULL WHERE email = 'eva@example.com'");
$pdo->exec("UPDATE orders SET created_at = NOW() - INTERVAL 4 YEAR WHERE customer_id = $customer");
same('audit log: this area, newest first, in words that can be filtered', ['products', 'ok'], array_values(array_intersect_key(ok('audit:list', '--section=products', '--result=ok')[0], ['section' => 1, 'result' => 1])));
fails('at least 1', 'setting:set', 'audit_log_days', '0');
same('inactive customer warned', 1, ok('cron:gdpr')['warned']);
check('customer:export', ok('customer:export', 'eva@example.com')['orders'][0]['order_number'] === $number);
ok('customer:delete', 'tim@example.com', '--yes');
ok('customer:delete', 'eva@example.com', '--yes');
same('order kept without personal data', 'Deleted Customer', row("SELECT shipping_name n FROM orders WHERE order_number = '$number'")['n']);
check('email log', count(ok('email:log')) > 5);
same('no online payments are open', 0, count(ok('order:check-payments', '--days=30')['orders'] ?? []));
same('no failed emails', [], ok('email:log', '--failed'));
same('search through a route', ['HEMD'], array_column(ok('route:call', 'GET', '/search', '--data=q=Hemd')['products'] ?? [], 'sku'));
fails('404', 'route:call', 'GET', '/nowhere');
ok('route:call', 'POST', '/admin/categories', '--data=name=Direkt');
check('category through a route', (bool)row("SELECT id FROM categories WHERE name = 'Direkt'"));
ok('category:delete', 'direkt', '--yes');
ok('category:delete', (string)$category, '--yes');
ok('product:delete', 'STUHL-1', '--yes');
fails('Nothing found', 'product:show', 'STUHL-1');
ok('page:delete', $slug, '--yes');
ok('tax:delete', 'Test 20', '--yes');

// Every page must also still render as HTML, which the CLI itself skips
$render = <<<'PHP'
$_SERVER['REQUEST_URI'] = '/shop/'; $make = require $argv[1] . '/src/bootstrap.php';
ShopRex\Core\Auth\AdminAuth::actAsCli();
set_error_handler(function ($n, $m, $f, $l) { echo "$m in $f:$l\n"; });
foreach (json_decode($argv[2], true) as $path) {
    $admin = str_starts_with($path, '/admin');
    $c = $make($admin); $r = new ShopRex\Core\Router($c);
    (require $argv[1] . '/src/routes/' . ($admin ? 'admin' : 'web') . '.php')($r, $c);
    $_SERVER['REQUEST_URI'] = '/shop' . $path; $_GET = []; parse_str((string)parse_url($path, PHP_URL_QUERY), $_GET);
    $response = $r->dispatch(new ShopRex\Core\Request($c->make(ShopRex\Core\Session::class)));
    if ($response->status() !== 200 || $response->body() === '' || preg_match('/<b>(Warning|Notice|Deprecated|Fatal error)<\/b>/', $response->body())) { echo $path . ' -> ' . $response->status() . "\n"; }
}
PHP;
$pages = ['/', '/product/hemd', '/search?q=hemd', '/cart', '/login', '/register', '/contact', '/page/legal-notice', "/order/$number"];
foreach (ok('route:list') as $route) {
    if ($route['method'] === 'GET' && str_starts_with($route['path'], '/admin') && !str_contains($route['path'], '{') && !str_contains($route['path'], 'log')) {
        $pages[] = $route['path'];
    }
}
array_push($pages, '/admin/audit-log', "/admin/orders/{$order['id']}", "/admin/products/$shirt/edit", "/admin/products/$shirt/images", "/admin/products/$shirt/files", '/admin/email-templates?key=_header', '/admin/email-templates?key=payment_reminder', "/admin/withdrawals/$withdrawal", "/admin/rma-tickets/{$ticket['id']}", "/admin/contact-messages/$message");
$html = shell_exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=1 -r ' . escapeshellarg($render) . ' -- ' . escapeshellarg($shop) . ' ' . escapeshellarg((string)json_encode($pages)) . ' 2>&1');
check(count($pages) . ' pages render', trim((string)$html) === '', $html);

preg_match_all('/^  ([a-z]+(?::[a-z-]+)?)  /m', run(['help'], json: false)[1], $commands);
$listed = (string)file_get_contents("$source/docs/LIBRARIES.md");
foreach (glob("$source/{assets,src}/vendor/*", GLOB_BRACE | GLOB_ONLYDIR) as $library) {
    check('library has a license and is listed: ' . basename($library), is_file("$library/LICENSE") && str_contains($listed, '| `' . basename($library) . '` |'));
}
same('every command was used', [], array_values(array_diff($commands[1], array_keys($covered))));
preg_match_all("/__\\('([a-z_]+\\.[a-z0-9_.]*[a-z0-9])'/", implode(array_map(fn ($f) => file_get_contents($f->getPathname()), array_filter(iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$source/src", FilesystemIterator::SKIP_DOTS))), fn ($f) => $f->getExtension() === 'php'))), $used);
same('every text used exists', [], array_values(array_diff(array_unique($used[1]), array_keys(require "$source/lang/en.php"))));
preg_match_all('~/(assets/[a-z0-9_./-]+\.[a-z]+)~', implode(array_map(fn ($f) => file_get_contents($f->getPathname()), array_filter(iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$source/src", FilesystemIterator::SKIP_DOTS))), fn ($f) => $f->getExtension() === 'php'))) . file_get_contents("$source/install.php"), $files);
same('every style and script used exists', [], array_values(array_filter(array_unique($files[1]), fn ($f) => !is_file("$source/$f"))));
// Every language has every text, with the same placeholders
$english = require "$source/lang/en.php";
$placeholders = function (string $text): array {
    preg_match_all('/\{\w+\}|%\w+%/', $text, $m);
    $found = array_unique($m[0]);
    sort($found);
    return $found;
};
foreach (glob("$source/lang/*.php") as $file) {
    $texts = require $file;
    same('languages have the same texts: ' . basename($file, '.php'), [[], [], []], [
        array_values(array_diff(array_keys($english), array_keys($texts))), array_values(array_diff(array_keys($texts), array_keys($english))),
        array_keys(array_filter(array_intersect_key($texts, $english), fn ($text, $key) => $placeholders($text) !== $placeholders($english[$key]), ARRAY_FILTER_USE_BOTH)),
    ]);
}
$version = trim((string)file_get_contents("$source/VERSION"));
$named = fn (string $file, string $pattern) => preg_match($pattern, (string)file_get_contents("$source/$file"), $m) ? $m[1] : null;
$readmes = glob("$source/README*.md");
same('the same version everywhere', array_fill(0, 2 + count($readmes), $version), [
    $named('config/config.php', "/'SHOPREX_VERSION', '([^']+)'/"), $named('CHANGELOG.md', '/^## \[([^]]+)\]/m'),
    ...array_map(fn ($file) => $named(basename($file), '~badge/version-([0-9.]+)-~'), $readmes),
]);
$log = is_file("$tmp/php.log") ? (string)file_get_contents("$tmp/php.log") : '';
same('no PHP errors logged', '', $log);

echo "\n$passed checks passed, " . count($failed) . " failed.\n";
exit($failed ? 1 : 0);
