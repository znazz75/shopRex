<?php
/**
 * End-to-end test over HTTP of everything about the products themselves:
 * search, filters, sorting, categories, options and their stock, images,
 * and the lists in the back office.
 *
 *   SHOPREX_TEST_DB_USER=... SHOPREX_TEST_DB_PASS=... php tests/catalog.php
 *
 * Works like web.php and can run at the same time.
 */
require __DIR__ . '/http.php';

ok('setting:set', 'default_language', 'de');
$guest = browser();
$boss = browser()->get('/admin/login')->post('/admin/login', ['username' => 'boss', 'password' => 'first-password']);

// ------------------------------------------- search, filters and sorting
$garden = (string)ok('category:create', '--name=Gartenwelt', '--sort=5', '--intro=Alles fürs Grüne')['id'];
$hoses = (string)ok('category:create', '--name=Schläuche', "--parent=$garden")['id'];
$other = (string)ok('category:create', '--name=Werkstatt')['id'];
$make = fn (string $name, string $sku, string ...$more) => (int)ok('product:create', "--name=$name", "--sku=$sku", '--status=active', ...$more)['id'];
$hose = $make('Gartenschlauch flexibel', 'FL-500', '--price=30', '--tax-rate=', '--stock=3', "--category=$hoses", '--short=Sehr robust');
$bottle = $make('Trinkflasche 100% dicht', 'TF_1', '--price=10', '--tax-rate=', '--stock=0', "--category=$garden");
$make('Trinkflasche 1000 ml', 'TFX1', '--price=12', '--tax-rate=', '--stock=4', "--category=$garden");
$jacket = $make('Regenjacke', 'RJ', '--price=50', '--tax-rate=', "--category=$garden", '--option=Größe=S,XL', '--option=Farbe=Ultramarin,Ocker', '--surcharge=XL=5.50', '--variant=S,Ocker=4', '--variant=XL,Ultramarin=2', '--variant-sku=XL,Ultramarin=RJ-XL-UM');
$names = function (string $path) use ($guest): array {
    $guest->get($path);
    preg_match_all('~<h2 class="h6 mb-1"><a [^>]*>(.*?)</a></h2>~', $guest->body, $m);
    return array_map(fn ($name) => html_entity_decode(trim($name)), $m[1]);
};
$found = fn (string $words, string $more = '') => $names('/search?q=' . rawurlencode($words) . $more);
foreach (['flexibel gartenschlauch', 'Gartenschläuche', 'gartenschlaeuche', 'FL500', 'fl-500', 'robust schlauch', 'Gartenschlach'] as $words) {
    check("search finds \"$words\"", in_array('Gartenschlauch flexibel', $found($words), true), $found($words));
}
check('search says when it corrected a word', $found('Gartenschlach') && $guest->has('Gartenschlauch“'));
same('search: % and _ mean themselves', [['Trinkflasche 100% dicht'], ['Trinkflasche 100% dicht']], [$found('100%'), $found('TF_1')]);
same('search finds options and SKUs of combinations', [['Regenjacke'], ['Regenjacke']], [$found('ultramarin'), $found('RJ-XL-UM')]);
same('search finds by category', ['Gartenschlauch flexibel'], $found('Schläuche'));
check('search finds categories', $guest->get('/search?q=Gartenwelt')->has('/category/gartenwelt"'));
same('search: nothing matches', [], $found('Xylophonbaukasten'));
check('search page: sorting and VAT note like the lists', $guest->get('/search?q=Trinkflasche')->has('name="sort"') && $guest->has('name="per_page"') && $guest->has('value="relevance" selected'));
same('filter: available', ['Trinkflasche 1000 ml'], $found('Trinkflasche', '&available=1'));
same('filter: price', ['Gartenschlauch flexibel'], $names('/category/gartenwelt?price_from=25&price_to=45,00'));
same('filter: option', ['Regenjacke'], $names('/category/gartenwelt?option[]=' . rawurlencode('Farbe:Ocker')));
same('filter: only combinations that are in stock', [], $names('/category/gartenwelt?available=1&option[]=' . rawurlencode('Farbe:Ocker') . '&option[]=' . rawurlencode('Größe:XL')));
same('sorted by price', ['Trinkflasche 100% dicht', 'Trinkflasche 1000 ml', 'Gartenschlauch flexibel', 'Regenjacke'], $names('/category/gartenwelt?sort=price_asc'));
check('nonsense in the filter does no harm', $guest->get('/category/gartenwelt?price_from=abc&price_to[]=1&option=x&option[a][b]=c&available[]=1&sort[]=1&page=-5')->status === 200 && $guest->get('/search?q=Flasche&option[]=x&option[][]=y&page=99999999999999999999')->status === 200);

// paging: every product exactly once, although they all have the same date and price
foreach (range(1, 60) as $i) {
    $pdo->exec("INSERT INTO products (sku, name, slug, price, status, category_id, created_at) VALUES ('MASSE-$i', 'Masse $i', 'masse-$i', 5, 'active', $other, '2027-01-01')");
}
$pdo->exec("INSERT INTO product_shops (product_id, shop_id) SELECT id, 1 FROM products WHERE sku LIKE 'MASSE-%'");
foreach (['newest', 'price_asc', 'price_desc'] as $sort) {
    $seen = [];
    for ($page = 1; $page <= 3; $page++) {
        $seen = [...$seen, ...$names("/category/werkstatt?sort=$sort&per_page=20&page=$page")];
    }
    same("paging by $sort shows every product once", [60, 60], [count($seen), count(array_unique($seen))]);
}

// options on the product page, in the cart and in the order
check('card: price from, available', $names('/search?q=Regenjacke') && $guest->has('ab 50,00') && !$guest->has('Nicht auf Lager'));
$values = array_column($pdo->query("SELECT v.id, v.value, v.product_option_id o FROM product_option_values v JOIN product_options o ON o.id = v.product_option_id WHERE o.product_id = $jacket")->fetchAll(PDO::FETCH_ASSOC), null, 'value');
$key = [(int)$values['XL']['id'], (int)$values['Ultramarin']['id']];
sort($key);
$guest->get('/product/regenjacke');
preg_match('/var variants = (\{.*\});/', $guest->body, $m);
$variant = json_decode($m[1] ?? '{}', true)[implode('-', $key)] ?? [];
same('product page knows price, stock and SKU of a combination', [2, 'RJ-XL-UM', true], [$variant['stock'] ?? null, $variant['sku'] ?? null, str_contains($variant['price'] ?? '', '55,50')]);
$buyer = browser();
$buyer->get('/product/regenjacke')->post('/cart/add', ['action' => 'add', 'product_id' => $jacket, 'quantity' => 1, 'options' => [$values['XL']['o'] => $values['XL']['id'], $values['Ultramarin']['o'] => $values['Ultramarin']['id']]]);
check('cart: surcharge', $buyer->get('/cart')->has('55,50'));

// the product form
$edit = "/admin/products/$jacket/edit";
$form = function () use ($boss, $edit, $jacket): array {
    $boss->get($edit);
    $product = row("SELECT * FROM products WHERE id = $jacket");
    preg_match('/name="options_json"[^>]*value="([^"]*)"|<input[^>]*value="([^"]*)"[^>]*name="options_json"/', $boss->body, $m);
    return ['name' => $product['name'], 'sku' => $product['sku'], 'price_input' => $product['price'], 'price_entry_mode' => 'net', 'tax_rate_id' => '', 'category_id' => $product['category_id'], 'status' => 'active', 'stock_quantity' => 0, 'stock_threshold' => 5,
        'discount_type' => 'none', 'discount_value' => '', 'options_json' => html_entity_decode($m[1] ?? $m[2] ?? '', ENT_QUOTES)];
};
$stocks = fn () => array_map(intval(...), $pdo->query("SELECT GROUP_CONCAT(v.value ORDER BY o.sort_order, o.id SEPARATOR ',') name, pv.stock_quantity FROM product_variants pv JOIN product_variant_values vv ON vv.product_variant_id = pv.id JOIN product_option_values v ON v.id = vv.product_option_value_id JOIN product_options o ON o.id = v.product_option_id WHERE pv.product_id = $jacket GROUP BY pv.id")->fetchAll(PDO::FETCH_KEY_PAIR));
$before = $stocks();
$data = $form();
$options = json_decode($data['options_json'], true);
check('form carries the options', count($options['groups'] ?? []) === 2 && count($options['variants']) === 4, $data['options_json']);
$options['groups'][1]['values'][0]['value'] = 'Marine';
$boss->post($edit, ['options_json' => json_encode($options)] + $data);
check('saved', $boss->status === 302, [$boss->status, preg_match_all('/flash-error">([^<]*)/', $boss->body, $m) ? $m[1] : substr($boss->body, 0, 300)]);
same('renaming a value keeps every stock', ['S,Marine' => 0, 'S,Ocker' => 4, 'XL,Marine' => 2, 'XL,Ocker' => 0], $stocks());
$data = $form();
$boss->post($edit, $data);
same('saving without a change leaves it alone', 2, $stocks()['XL,Marine']);
$pdo->exec("UPDATE product_variants SET stock_quantity = 1 WHERE product_id = $jacket AND sku = 'RJ-XL-UM'");
$boss->post($edit, $data);
same('a sale while the form was open still counts', 1, $stocks()['XL,Marine']);
$data = $form();
$options = json_decode($data['options_json'], true);
$options['variants'][1]['stock'] = 9;
$boss->post($edit, ['name' => '', 'options_json' => json_encode($options)] + $data);
check('an error loses nothing that was typed', $boss->status === 200 && $boss->has('&quot;stock&quot;:9') && $boss->has('&quot;was&quot;:4'), $boss->status);
foreach ([['percent', '120'], ['fixed', '999'], ['percent', '-5']] as [$type, $value]) {
    $boss->post($edit, ['discount_type' => $type, 'discount_value' => $value] + $form());
    check("a discount of $value ($type) is refused", $boss->status === 200 && $boss->has('flash-error') && row("SELECT discount_type t FROM products WHERE id = $jacket")['t'] === 'none');
}
$options['groups'][0]['values'][] = ['id' => null, 'value' => 'xl', 'surcharge' => 0, 'translations' => []];
$boss->post($edit, ['options_json' => json_encode($options)] + $form());
check('the same value twice is refused', $boss->status === 200 && $boss->has('flash-error') && count($stocks()) === 4);
$boss->post($edit, ['options_json' => '{"groups":[{"name":{"a":1},"values":"x"}],"variants":7}'] + $form());
check('nonsense as options does no harm', $boss->status < 500 && count($stocks()) === 4, $boss->status);

// pictures: several at once, without place and camera
$photo = function (string $name) use ($tmp): string {
    $image = imagecreatetruecolor(60, 30);
    imagejpeg($image, $file = "$tmp/$name");
    $exif = "Exif\0\0MM\0*\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01\0\x06\0\0\0\0\0\0GEHEIMER-ORT";
    file_put_contents($file, substr_replace((string)file_get_contents($file), "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif, 2, 0));
    return $file;
};
// images linked to an option or a combination, saved and uploaded with the same form
$data = $form();
$options = json_decode($data['options_json'], true);
$options['groups'][1]['image'] = 'new:1';
$options['variants'][0]['image'] = 'new:0';
$linked = $stocks();
$boss->post($edit, ['options_json' => json_encode($options), 'images[0]' => new CURLFile($photo('eins.jpg')), 'images[1]' => new CURLFile($photo('zwei.jpg'))] + $data);
$new = array_map(intval(...), $pdo->query("SELECT id FROM product_images WHERE product_id = $jacket ORDER BY id DESC LIMIT 2")->fetchAll(PDO::FETCH_COLUMN));
$read = fn () => json_decode($form()['options_json'], true);
same('new images linked to option and combination', [null, $new[0], $new[1], null], [$read()['groups'][0]['image'], $read()['groups'][1]['image'], $read()['variants'][0]['image'], $read()['variants'][1]['image']]);
same('linking leaves the stock alone', $linked, $stocks());
$place = array_search($new[0], array_map(intval(...), $pdo->query("SELECT id FROM product_images WHERE product_id = $jacket ORDER BY is_primary DESC, sort_order")->fetchAll(PDO::FETCH_COLUMN)), true);
same('product page: only this option leads to its image', 1, substr_count($guest->get('/product/regenjacke')->body, ' data-slide="' . $place . '"') * substr_count($guest->body, ' data-slide='));
$boss->post($edit, $form());
same('kept when saving again', $new[0], $read()['groups'][1]['image']);
$foreign = (int)row("SELECT COALESCE(MIN(id), 999999) n FROM product_images WHERE product_id <> $jacket")['n'];
$options = $read();
$options['groups'][0]['image'] = $foreign;
$boss->post($edit, ['options_json' => json_encode($options)] + $form());
same('no image of another product', null, $read()['groups'][0]['image']);
$boss->post('/admin/products/' . $jacket . '/duplicate', ['csrf_token' => $boss->token()]);
$copy = (int)row('SELECT MAX(id) n FROM products')['n'];
check('a copy has its own image at the option', $copy !== $jacket && (int)row("SELECT COUNT(*) n FROM product_options o JOIN product_images i ON i.id = o.image_id AND i.product_id = o.product_id WHERE o.product_id = $copy")['n'] === 1);
foreach ($new as $imageId) {
    $boss->get("/admin/products/$jacket/images")->post("/admin/products/$jacket/images", ['action' => 'delete', 'image_id' => $imageId]);
}
same('deleted image: link gone, option stays', [2, null], [count($read()['groups']), $read()['groups'][1]['image']]);

$boss->get("/admin/products/$jacket/images")->post("/admin/products/$jacket/images", ['action' => 'upload', 'images[0]' => new CURLFile($photo('a.jpg')), 'images[1]' => new CURLFile($photo('b.jpg'))]);
$stored = $pdo->query("SELECT image_path FROM product_images WHERE product_id = $jacket ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
same('two pictures at once', 2, count($stored));
$file = "$shop/uploads/products/" . ($stored[0] ?? 'none');
check('the picture says nothing about its place and stands upright', is_file($file) && !str_contains((string)file_get_contents($file), 'GEHEIMER-ORT') && array_slice(getimagesize($file), 0, 2) === [30, 60], is_file($file) ? getimagesize($file) : null);

// duplicate, renamed address
$boss->get('/admin/products?q=Regenjacke')->post("/admin/products/$jacket/duplicate");
$copy = row('SELECT * FROM products ORDER BY id DESC LIMIT 1');
same('copied as a draft', ['Regenjacke (Kopie)', 'draft', "/admin/products/{$copy['id']}/edit"], [$copy['name'], $copy['status'], substr($boss->location(), strlen($base))]);
ok('product:update', 'RJ', '--name=Wetterjacke');
check('the old address of a product still works', $guest->get('/product/regenjacke')->status === 301 && str_ends_with($guest->location(), '/product/wetterjacke'), $guest->status);
ok('category:update', $garden, '--name=Gartenparadies');
check('and that of a category', $guest->get('/category/gartenwelt')->status === 301 && str_ends_with($guest->location(), '/category/gartenparadies'));

// categories
ok('category:create', '--name=Zubehör Nord', "--parent=$garden");
ok('category:create', '--name=Zubehör Nord', "--parent=$other");
same('the same name in two places', ['werkstatt-zubehor-nord', 'zubehor-nord'], $pdo->query("SELECT slug FROM categories WHERE name = 'Zubehör Nord' ORDER BY slug")->fetchAll(PDO::FETCH_COLUMN));
fails('An dieser Stelle', 'category:create', '--name=Zubehör Nord', "--parent=$other");
$boss->get("/admin/categories?edit=$hoses")->post('/admin/categories', ['id' => $hoses, 'language' => 'de', 'name' => 'Schläuche', 'parent_id' => $garden, 'sort_order' => '-1', 'is_visible' => '1', 'image' => new CURLFile($photo('c.jpg'))]);
$image = row("SELECT image_path i FROM categories WHERE id = $hoses")['i'];
check('picture of a category in its parent', $image && $guest->get('/category/gartenparadies')->has($image) && strpos($guest->body, $image) < strpos($guest->body, 'zubehor-nord'));
ok('category:update', $garden, '--hidden');
same('hidden with everything below', [404, 404], [$guest->get('/category/gartenparadies')->status, $guest->get('/category/schlaeuche')->status]);
check('hidden: not in the sitemap, not found', !$guest->get('/sitemap.xml')->has('schlaeuche') && !$guest->get('/search?q=Gartenparadies')->has('/category/gartenparadies'));
check('but its products are', $found('FL-500') === ['Gartenschlauch flexibel'] && $guest->get('/product/gartenschlauch-flexibel')->status === 200);
ok('category:update', $garden, '--visible');
ok('category:delete', $hoses, '--yes');
check('a deleted category takes its picture with it', !is_file("$shop/uploads/products/$image"));

// lists in the back office
$boss->get('/admin/products?category=' . $other);
same('product list: 50 on a page', [50, true], [substr_count($boss->body, 'name="delete_id"'), $boss->has('page=2')]);
same('product list: second page', 10, substr_count($boss->get("/admin/products?category=$other&page=2")->body, 'name="delete_id"'));
check('product list: finds the SKU of a combination', $boss->get('/admin/products?q=RJ-XL-UM')->has('Wetterjacke') && substr_count($boss->body, 'name="delete_id"') === 1);
check('product list: stock of all combinations', $boss->get('/admin/products?q=RJ-XL-UM')->has('<td>5</td>') || $boss->has('badge-low">5<'));
check('inventory: search and filter', $boss->get('/admin/inventory?q=RJ-XL-UM')->has('XL') && substr_count($boss->body, 'name="change_qty"') === 1 && !$boss->get('/admin/inventory?stock=out&q=FL-500')->has('name="change_qty"'));
$id = row("SELECT id FROM product_variants WHERE sku = 'RJ-XL-UM'")['id'];
$boss->get('/admin/inventory?q=RJ-XL-UM')->post('/admin/inventory/adjust', ['product_id' => $jacket, 'variant_id' => $id, 'change_qty' => '3', 'reason' => 'restock', 'q' => 'RJ-XL-UM', 'page' => 1]);
same('inventory: back to the same search', [4, '/admin/inventory?q=RJ-XL-UM'], [$stocks()['XL,Marine'], substr($boss->location(), strlen($base))]);
file_put_contents("$tmp/rate.csv", "sku;name;price_net\nSATZ-1;Satz;10\nRJ-XL-UM;Falle;10\n");
$boss->get('/admin/products/import')->post('/admin/products/import', ['file' => new CURLFile("$tmp/rate.csv", 'text/csv', 'rate.csv')]);
$boss->post('/admin/products/import', ['confirm' => '1']);
same('import without a tax rate uses the default one', (int)row('SELECT id FROM tax_rates WHERE is_default = 1')['id'], (int)(row("SELECT tax_rate_id i FROM products WHERE sku = 'SATZ-1'")['i'] ?? 0));
same('import refuses the SKU of a combination', [], row("SELECT id FROM products WHERE sku = 'RJ-XL-UM'"));
$pdo->exec("DELETE FROM products WHERE sku LIKE 'MASSE-%'");

$log = array_filter(explode("\n", (string)@file_get_contents("$tmp/php.log")));
same('no PHP errors logged', [], array_values($log));

echo "\n$passed checks passed, " . count($failed) . " failed.\n";
exit($failed ? 1 : 0);
