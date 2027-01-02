<?php
/**
 * Can the pages be used with a screen reader or only the keyboard? Checks in
 * the HTML of the shop, the back office and the installer what can be checked
 * without a browser (WCAG 2.2, levels A and AA): names of fields, buttons,
 * links, images and tables, headings, landmarks, references between elements
 * and the contrast of the colors. See "Accessibility" in CONTRIBUTING.md for
 * what has to be tried by hand.
 *
 *   SHOPREX_TEST_DB_USER=... SHOPREX_TEST_DB_PASS=... php tests/accessibility.php
 *
 * Works like web.php and can run at the same time.
 */
require __DIR__ . '/http.php';

// ------------------------------------------------- what every page must have
/**
 * The name a screen reader announces, roughly as the browser works it out.
 *
 * @param DOMElement $node  The element
 * @param DOMXPath   $xpath Searches the page
 * @return string
 */
function accessibleName(DOMElement $node, DOMXPath $xpath): string
{
    // The order is fixed by the standard: first the text of other elements it refers to ...
    if ($node->getAttribute('aria-labelledby') !== '') {
        $name = '';
        foreach (preg_split('/\s+/', trim($node->getAttribute('aria-labelledby'))) as $id) {
            $name .= ' ' . $xpath->query("//*[@id='$id']")->item(0)?->textContent;
        }
        return trim($name);
    }
    // ... then a name given directly ...
    if (trim($node->getAttribute('aria-label')) !== '') {
        return trim($node->getAttribute('aria-label'));
    }
    $name = '';
    // ... then, for form fields, their label ...
    if (in_array($node->nodeName, ['input', 'select', 'textarea'], true)) {
        if (in_array($node->getAttribute('type'), ['submit', 'button'], true)) {
            return trim($node->getAttribute('value'));
        }
        $id = $node->getAttribute('id');
        foreach ($xpath->query(($id !== '' ? "//label[@for='$id'] | " : '') . 'ancestor::label', $node) as $label) {
            $name .= ' ' . textOf($label);
        }
        return trim($name);
    }
    // ... and for everything else its own text, or at last the title.
    return trim(textOf($node)) ?: trim($node->getAttribute('title'));
}

/**
 * Text without what is hidden from screen readers, with the descriptions of images.
 *
 * @param DOMNode $node The element
 * @return string
 */
function textOf(DOMNode $node): string
{
    if ($node instanceof DOMText) {
        return $node->data;
    }
    if (!$node instanceof DOMElement || $node->getAttribute('aria-hidden') === 'true' || in_array($node->nodeName, ['script', 'style', 'select', 'textarea'], true)) {
        return '';
    }
    $text = $node->getAttribute('aria-label') ?: $node->getAttribute('alt');
    if ($text === '') {
        foreach ($node->childNodes as $child) {
            $text .= textOf($child);
        }
    }
    return $text;
}

/**
 * Examines one page and returns everything that would get in the way of somebody who can't see it,
 * uses only the keyboard, or has the page read out.
 *
 * It follows the rules of WCAG 2.2 as far as a program can check them without a browser. Colours
 * and sizes are not among them.
 *
 * @param string $html The whole page
 * @return string[] What is wrong with a page.
 */
function problemsOf(string $html): array
{
    // Load the page as a tree of elements. XPath is the language to search in it: //h1 finds all
    // <h1>.
    $document = new DOMDocument();
    libxml_use_internal_errors(true);
    $document->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    $xpath = new DOMXPath($document);
    $problems = [];
    $all = fn (string $query, ?DOMNode $in = null) => iterator_to_array($xpath->query($query, $in), false);
    $show = fn (DOMElement $node) => mb_substr(preg_replace('/\s+/', ' ', $document->saveHTML($node)), 0, 140);

    // Basics: language, title, one main part with one heading, and a link past the menu
    if ($all('/html[@lang!=""]') === []) {
        $problems[] = 'no language';
    }
    if (trim((string)$xpath->evaluate('string(//title)')) === '') {
        $problems[] = 'no title';
    }
    if (count($all('//main')) !== 1 || count($all('//h1')) !== 1) {
        $problems[] = count($all('//main')) . ' <main>, ' . count($all('//h1')) . ' <h1>';
    }
    if ($all('//nav') && $all('//body/*[1][self::a][@href="#main"]') === []) {
        $problems[] = 'no link that skips the menu';
    }
    // Headings have to go down one level at a time, like the chapters of a book.
    $before = 0;
    foreach ($all('//h1|//h2|//h3|//h4|//h5|//h6') as $heading) {
        $level = (int)$heading->nodeName[1];
        if ($level > $before + 1 && $before) {
            $problems[] = "heading jumps from h$before: " . $show($heading);
        }
        if (trim(textOf($heading)) === '') {
            $problems[] = 'empty heading: ' . $show($heading);
        }
        $before = $level;
    }

    // An id must be unique, and whatever refers to one has to find it.
    $ids = [];
    foreach ($all('//@id') as $id) {
        $ids[$id->value] = ($ids[$id->value] ?? 0) + 1;
    }
    foreach (array_filter($ids, fn ($count) => $count > 1) as $id => $count) {
        $problems[] = "id \"$id\" $count times";
    }
    foreach ($all('//@aria-labelledby|//@aria-describedby|//@aria-controls|//label/@for|//a[starts-with(@href, "#")]/@href') as $reference) {
        foreach (preg_split('/\s+/', trim($reference->value, "# \n")) as $id) {
            if ($id !== '' && !isset($ids[$id])) {
                $problems[] = "$reference->name leads to \"$id\", which doesn't exist";
            }
        }
    }

    // Everything that can be used needs a name that can be read out.
    foreach ($all('//input[not(@type="hidden")]|//select|//textarea|//button|//a[@href]') as $control) {
        if ($control->getAttribute('aria-hidden') !== 'true' && accessibleName($control, $xpath) === '') {
            $problems[] = 'no name: ' . $show($control);
        }
    }
    // Images need a description (an empty one means "only decoration"), and decorative icons must
    // be silent.
    foreach ($all('//img[not(@alt)]') as $image) {
        $problems[] = 'image without alt: ' . $show($image);
    }
    foreach ($all('//i[contains(@class, "bi-")][not(@aria-hidden)]') as $icon) {
        $problems[] = 'icon is read out: ' . $show($icon);
    }
    // Surprises: a new window without notice, something that only works with a mouse, a form that
    // sends itself
    foreach ($all('//a[@target="_blank"]') as $link) {
        if (!str_contains(accessibleName($link, $xpath), __('a11y.new_window'))) {
            $problems[] = 'new window without saying so: ' . $show($link);
        }
    }
    foreach ($all('//a[@href="#" or not(@href)]|//*[@onclick][not(self::a or self::button or self::input)]') as $fake) {
        $problems[] = 'not for the keyboard: ' . $show($fake);
    }
    foreach ($all('//form//select[contains(@onchange, "submit")]') as $select) {
        $problems[] = 'sends the form while choosing: ' . $show($select);
    }
    // Tables need a name, and their headings have to say what they belong to.
    foreach ($all('//table[not(@role="presentation")]') as $table) {
        if (accessibleName($table, $xpath) === '' || ($table->getAttribute('aria-label') === '' && $table->getAttribute('aria-labelledby') === '')) {
            $problems[] = 'table without a name: ' . $show($table);
        }
        foreach ($all('.//th', $table) as $head) {
            if (!$head->hasAttribute('scope') || trim(textOf($head)) === '') {
                $problems[] = 'table heading without text or scope: ' . $show($head);
            }
        }
    }
    // Radio buttons and lists of checkboxes: what are they about?
    $groups = [];
    foreach ($all('//input[@type="radio" or @type="checkbox"]') as $choice) {
        $name = $choice->getAttribute('name');
        if ($choice->getAttribute('type') === 'radio' || (str_ends_with($name, ']') && !$all('ancestor::table', $choice))) {
            $groups[$name][] = $choice;
        }
    }
    foreach ($groups as $name => $choices) {
        if (count($choices) > 1 && !$all('ancestor::fieldset[legend]|ancestor::*[(@role="group" or @role="radiogroup") and (@aria-label or @aria-labelledby)]', $choices[0])) {
            $problems[] = "group \"$name\" without a name";
        }
    }
    return array_values(array_unique($problems));
}

/**
 * A text of the page's language, without starting the shop.
 *
 * @param string $key Key of the text
 * @return string
 */
function __(string $key): string
{
    global $source, $language;
    static $texts = [];
    return ($texts[$language] ??= require "$source/lang/$language.php")[$key];
}

$language = 'de';
$pagesSeen = 0;
$look = function (string $what, Browser $page, int $status = 200) use (&$pagesSeen): void {
    $pagesSeen++;
    check("$what: status", $page->status === $status, $page->status);
    same($what, [], problemsOf($page->body));
};

// The check itself
$faulty = '<html><title> </title><body><nav></nav><h1>A</h1><h3></h3><main><label for="x">X</label><input name="a"><a href="/"><i class="bi bi-x"></i></a><img src="a"><table><tr><th></th></tr></table>'
    . '<a href="/b" target="_blank">B</a><span onclick="x()">C</span><p id="d"></p><p id="d"></p><input type="radio" name="r" aria-label="1"><input type="radio" name="r" aria-label="2"></main></body></html>';
same('problems are noticed', 16, count(problemsOf($faulty)));

// ---------------------------------------------------------------- the shop
ok('setting:set', 'default_language', 'de');
ok('setting:set', 'payment_method_paypal_enabled', '1');
file_put_contents("$tmp/rot.png", (function (): string {
    ob_start();
    imagepng(imagecreatetruecolor(300, 300));
    return (string)ob_get_clean();
})());
$shirt = (int)ok('product:create', '--name=Hemd', '--sku=HEMD', '--price=20', '--status=active', '--stock=9', '--option=Größe=S,M', '--variant=S=5', '--variant=M=3')['id'];
$slug = row("SELECT slug FROM products WHERE id = $shirt")['slug'];
$image = ok('image:add', 'HEMD', "$tmp/rot.png", '--description=Von vorn', '--primary')['id'];
ok('image:add', 'HEMD', "$tmp/rot.png");
ok('coupon:create', '--code=TEST10', '--type=percent', '--value=10', '--active');
$plain = (int)row("SELECT id FROM products WHERE sku = 'CAP-001'")['id']; // one without options, and on sale
$plainSlug = row("SELECT slug FROM products WHERE id = $plain")['slug'];

$guest = browser();
$category = row('SELECT slug FROM categories ORDER BY id LIMIT 1')['slug'];
$public = ['/', '/search?q=hemd', '/search?q=nichtsda', "/category/$category", "/product/$slug", "/product/$plainSlug", '/cart', '/login', '/register', '/forgot-password', '/contact', '/withdrawal', '/page/accessibility', '/page/right-of-withdrawal'];
foreach ($public as $path) {
    $look($path, $guest->get($path));
}
foreach (['/product/nichtda', '/category/nichtda', '/page/nichtda', '/nichtda'] as $path) {
    $look($path, $guest->get($path), 404);
}
foreach (['en', 'es', 'fr', 'nl', 'pl'] as $language) {
    $foreign = browser();
    foreach (['/?lang=' . $language, "/product/$slug", '/contact', '/page/accessibility'] as $path) {
        $look("$path ($language)", $foreign->get($path));
    }
}
$language = 'de';

// Errors lead to their field, and what was typed stays
$look('register with errors', $guest->get('/register')->post('/register', ['first_name' => 'Ada', 'last_name' => '', 'email' => 'x', 'password' => '1']));
foreach (['last_name', 'email', 'password'] as $field) {
    check("register: error leads to $field", $guest->has('<a href="#' . $field . '">') && $guest->has('role="alert"'));
}
check('register: entries stay, except the password', $guest->has('value="Ada"') && !preg_match('/<input[^>]*name="password"[^>]*value=/', $guest->body));
$look('contact with errors', $guest->get('/contact')->post('/contact', ['name' => 'Ada', 'email' => 'x', 'subject' => 'Frage', 'message' => 'Hallo zusammen']));
check('contact: entries stay', $guest->has('value="Frage"') && $guest->has('Hallo zusammen</textarea>'));

// An order, and the account
$customer = browser();
$customer->get('/register')->post('/register', ['first_name' => 'Ada', 'last_name' => 'Lang', 'email' => 'ada@example.com', 'password' => 'long-password', 'terms' => '1'])->follow();
$customer->get("/product/$plainSlug")->post('/cart/add', ['action' => 'add', 'product_id' => $plain, 'quantity' => 1])->follow();
$look('/cart with a product', $customer->get('/cart'));
check('cart: has the product in it', $customer->has('role="columnheader"'));
$look('/checkout', $customer->get('/checkout'));
$look('/checkout with errors', $customer->post('/checkout', [])->follow());
ok('order:checkout', '--customer=ada@example.com', "--item=$plain:1", '--payment=bank_transfer', '--shipping-method=1', '--ship-name=Ada', '--address=Weg 1', '--postal-code=12345', '--city=Bonn', '--country=Deutschland');
$order = lastOrder();
ok('order:update', (string)$order['id'], '--status=shipped', '--payment-status=paid');
$pdo->exec("INSERT INTO wishlist_items (customer_id, product_id) SELECT id, $plain FROM customers WHERE email = 'ada@example.com'");
foreach (['/account', '/account/profile', '/account/address', '/account/wishlist', "/order/$order[order_number]", "/account/orders/$order[order_number]/rma"] as $path) {
    $look($path, $customer->get($path)->follow());
}

// ------------------------------------------------------------- back office
$look('/admin/login', browser()->get('/admin/login'));
$look('/admin/login with an error', browser()->get('/admin/login')->post('/admin/login', ['username' => 'boss', 'password' => 'wrong']));
$look('/admin/forgot-password', browser()->get('/admin/forgot-password'));
ok('shop:create', 'Outlet', "$base/outlet"); // with a second shop, pages have the choice of a shop
$boss = browser()->get('/admin/login')->post('/admin/login', ['username' => 'boss', 'password' => 'first-password']);
ok('contact:create', '--name=Ute', '--email=ute@example.com', '--subject=Frage', '--message=Hallo');
foreach (['b2b_companies', 'b2b_groups', 'b2b_tier_prices', 'b2b_net_prices', 'b2b_minimums', 'b2b_quotes', 'license_keys', 'newsletter'] as $name) {
    ok('setting:set', $name . '_enabled', '1'); // the pages have more fields then
}
ok('group:create', '--name=Dealers');
ok('newsletter:create', '--subject=News', '--content=<p>Hello</p>');
ok('market:set', '--international');
ok('country:set', 'AT');
$pdo->exec("INSERT INTO quotes (shop_id, customer_id) SELECT 1, MIN(id) FROM customers");
$pdo->exec("INSERT INTO quote_items (quote_id, product_id, product_name, sku, quantity, listed_price) SELECT 1, id, name, sku, 2, price FROM products WHERE id = $shirt");
foreach (ok('route:list') as $route) {
    if ($route['method'] === 'GET' && preg_match('~^/admin(/|$)~', $route['path']) && !preg_match('~[{]|login|password|logout|export|download|csv|pdf|backup|step|two-factor~', $route['path'])) {
        $boss->get($route['path'])->follow();
        if (str_contains($boss->headers, 'text/html')) {
            $look($route['path'], $boss);
        }
    }
}
$more = ["/admin/orders/$order[id]", "/admin/products/$shirt/edit", "/admin/products/$shirt/images", "/admin/products/$shirt/files", "/admin/images/$image/crop", '/admin/email-templates?key=_header',
    '/admin/shops', '/admin/shops?edit=2', '/admin/quotes/1', "/admin/license-keys/$shirt", '/admin/newsletter?edit=1', '/admin/error-log', '/admin/customer-groups?edit=1', '/admin/customers/1', '/admin/contact-messages/1', '/admin/menus?edit=1', '/admin/pages?edit=1', '/admin/shipping?edit=1', '/admin/tax-rates?edit=1', '/admin/coupons?edit=1', '/admin/admins?edit=1', '/admin/categories?edit=1'];
foreach ($more as $path) {
    if ($boss->get($path)->status !== 404) {
        $look($path, $boss->follow());
    } else {
        echo "Skipped: $path (no such page).\n";
    }
}
$look('/account/profile with a newsletter', $customer->get('/account/profile'));
$look('/register with a newsletter', browser()->get('/register'));
$look('product with errors', $boss->get('/admin/products/create')->post('/admin/products/create', ['name' => '', 'sku' => '', 'options_json' => '']));
check('product: errors lead to their fields', $boss->has('<a href="#name">') && $boss->has('<a href="#sku">') && $boss->has('<a href="#price_input">'));
foreach (['en', 'es', 'fr', 'nl', 'pl'] as $language) {
    $foreign = browser()->get('/admin/login?lang=' . $language)->post('/admin/login', ['username' => 'boss', 'password' => 'first-password']);
    foreach (['/admin', '/admin/orders', "/admin/products/$shirt/edit"] as $path) {
        $look("$path ($language)", $foreign->get($path));
    }
}
check('enough pages were looked at', $pagesSeen > 70, $pagesSeen);

// ------------------------------------------------------------------ colors
/**
 * Contrast of two colors like #1d4ed8, from 1 to 21.
 *
 * @param string $one One color, e.g. "#1d4ed8"
 * @param string $two The other color
 * @return float
 */
function contrast(string $one, string $two): float
{
    $light = array_map(function (string $color): float {
        $color = ltrim($color, '#');
        $color = strlen($color) === 3 ? preg_replace('/(.)/', '$1$1', $color) : $color;
        [$r, $g, $b] = array_map(function (string $part): float {
            $part = hexdec($part) / 255;
            return $part <= 0.04045 ? $part / 12.92 : (($part + 0.055) / 1.055) ** 2.4;
        }, str_split($color, 2));
        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }, [$one, $two]);
    return (max($light) + 0.05) / (min($light) + 0.05);
}
same('contrast is worked out correctly', [21.0, 1.0, 4.54], [contrast('#000', '#fff'), contrast('#abc', '#aabbcc'), round(contrast('#767676', '#ffffff'), 2)]);
$css = (string)file_get_contents("$source/assets/css/admin.css");
preg_match_all('/--color-([a-z-]+):\s*(#[0-9a-f]{3,6})/i', $css, $found);
$colors = array_combine($found[1], $found[2]);
check('back office: borders of fields can be seen', contrast($colors['control'], '#ffffff') >= 3, contrast($colors['control'], '#ffffff'));
check('back office: small print can be read', contrast($colors['muted'], '#ffffff') >= 4.5, contrast($colors['muted'], '#ffffff'));
$focus = contrast('#ffffff', '#1d4ed8');
check('focus: one of the two rings stands out on every background', $focus >= 3 && str_contains($css, '#1d4ed8') && str_contains((string)file_get_contents("$source/assets/css/style.css"), '#1d4ed8'), $focus);

// --------------------------------------------------------------- installer
$language = 'de';
rename("$shop/config/installed.php", "$tmp/installed.php");
$new = browser();
$look('installer: requirements', $new->get('/install.php?lang=de'));
$look('installer: database', $new->get('/install.php?step=database'));
$look('installer: errors', $new->post('/install.php?step=database', ['db_host' => '127.0.0.1', 'db_name' => 'a-b', 'db_user' => 'x', 'site_url' => 'x']));
check('installer: errors lead to their fields', $new->has('<a href="#db_name">') && $new->has('<a href="#site_url">'));
rename("$tmp/installed.php", "$shop/config/installed.php");

echo "\n$passed checks passed, " . count($failed) . " failed.\n";
exit($failed ? 1 : 0);
