<?php

namespace ShopRex\Cli\Commands;

use ShopRex\Cli\CliError;
use ShopRex\Cli\Command;
use ShopRex\Cli\Input;
use ShopRex\Cli\Kernel;

/** Products, product images, categories, stock. */
final class CatalogCommands
{
    /** Product options that map 1:1 to a field of the product form. */
    private const PRODUCT_FIELDS = [
        'sku' => 'sku', 'status' => 'status', 'stock' => 'stock_quantity', 'low-stock' => 'stock_threshold',
        'max-per-order' => 'max_order_quantity', 'min-per-order' => 'min_order_quantity', 'quantity-step' => 'quantity_step', 'weight' => 'weight_kg',
        'delivery-min' => 'delivery_days_min', 'delivery-max' => 'delivery_days_max', 'content' => 'content_amount', 'content-unit' => 'content_unit',
        'warranty-months' => 'statutory_warranty_months', 'manufacturer-warranty-months' => 'manufacturer_warranty_months',
        'manufacturer-warranty-notes' => 'manufacturer_warranty_notes', 'battery' => 'contains_battery', 'hygiene' => 'is_hygiene_product', 'digital' => 'is_digital', 'license' => 'license_mode',
        'price' => 'price_input', 'price-mode' => 'price_entry_mode', 'discount-type' => 'discount_type', 'discount' => 'discount_value',
    ];
    private const NUMBERS = ['stock' => true, 'low-stock' => true, 'max-per-order' => true, 'min-per-order' => true, 'quantity-step' => true, 'weight' => false, 'delivery-min' => true, 'delivery-max' => true, 'content' => false, 'warranty-months' => true, 'manufacturer-warranty-months' => true, 'price' => false, 'discount' => false];
    private const DATES = ['discount-from' => 'discount_starts_at', 'discount-until' => 'discount_ends_at', 'available-from' => 'available_from', 'available-until' => 'available_until'];

    private const COUPON = [
        'code=' => 'The code customers enter', 'type=percent|fixed|shipping' => 'Per cent, an amount including tax, or free shipping', 'value=' => 'Per cent or amount',
        'min-order=' => 'Only from this value of goods including tax ("" = any)', 'from=' => 'First day, YYYY-MM-DD ("" = at once)', 'until=' => 'Last day ("" = no end)',
        'max-uses=' => 'For this many orders ("" = any number)', 'once' => 'Only once per customer', 'active' => 'Can be used (--no-active switches it off)',
    ];

    /**
     * The commands for products, coupons, reviews, files, images, categories and stock.
     *
     * Each entry names the command, its arguments and its options, followed by a function that does
     * the work. That function usually submits the same form as the page in the back office. Nothing
     * is carried out here: the list is only read by Application.
     *
     * @return Command[]
     */
    public static function all(): array
    {
        // The options of product:create and product:update, which are the same. See Input for the
        // notation.
        $product = [
            'name=' => 'Product name',
            'short=' => 'Short description',
            'description=' => 'Description',
            'lang=' => 'Language of name, descriptions and option texts (default: the shop\'s)',
            'sku=' => 'SKU',
            'category=' => 'Category id or slug ("" = none)',
            'price=' => 'Price, see --price-mode',
            'price-mode=net|gross' => 'Whether --price is without (net) or with VAT (gross)',
            'tax-rate=' => 'Tax rate id or name ("" = none)',
            'status=active|draft|archived' => 'Only active products are visible in the shop (default: draft)',
            'shops=' => 'Shops that sell it, separated by commas (default: all, or the one of --shop)',
            'stock=' => 'Stock (products without options)',
            'low-stock=' => 'Report low stock from this number',
            'max-per-order=' => 'Maximum quantity per order ("" = unlimited)',
            'min-per-order=' => 'Minimum quantity per order, if minimum quantities are switched on ("" = 1)',
            'quantity-step=' => 'Only sold in multiples of this, e.g. 6 for boxes of six ("" = 1)',
            'tier-price=*' => 'Lower price from a quantity on: "10=8.50", or "Dealers:10=8.50" for a customer group; replaces all present ones ("" = none)',
            'weight=' => 'Weight in kg',
            'delivery-min=' => 'Delivery time in working days, from',
            'delivery-max=' => 'Delivery time in working days, up to',
            'content=' => 'What one piece contains, for the price per kg/l/m/m2',
            'content-unit=' . implode('|', array_keys(\ShopRex\Support\BasePrice::UNITS)) => 'Unit of --content',
            'discount-type=none|percent|fixed' => 'Kind of discount',
            'discount=' => 'Discount value',
            'discount-from=' => 'Start, e.g. "2027-01-31 08:00" ("" = none)',
            'discount-until=' => 'End ("" = none)',
            'available-from=' => 'Visible from ("" = none)',
            'available-until=' => 'Visible until ("" = none)',
            'option=*' => 'Choice for the customer, e.g. "Size=S,M,L" (up to two)',
            'variant=*' => 'Stock of one combination, e.g. "S,Red=5"',
            'surcharge=*' => 'What a value costs extra including tax, e.g. "Size:L=2.50"',
            'variant-sku=*' => 'SKU of its own for one combination, e.g. "S,Red=TS-S-RED" ("S,Red=" = none)',
            'variant-image=*' => 'Image shown for one combination, e.g. "S,Red=12" (see image:list)',
            'clear-options' => 'Remove all options and variants',
            'warranty-months=' => 'Statutory warranty in months',
            'manufacturer-warranty-months=' => 'Manufacturer warranty in months ("" = none)',
            'manufacturer-warranty-notes=' => 'Notes on the manufacturer warranty',
            'battery' => 'Contains a battery',
            'hygiene' => 'Hygiene product (no right of withdrawal)',
            'digital' => 'Sold as a download, see file:add',
            'license=none|pool|manual|generated' => 'License keys for a digital product, if switched on: from a stock (see license:add), made by you for each order (license:send) or made up by the shop',
        ];
        return [
            // Products: list, show, create, change, copy and delete
            new Command('product:list', 'List products', [], ['search=' => 'Part of the name or SKU', 'status=active|draft|archived' => 'Only this status', 'low-stock' => 'Only products at or below their low stock limit'], self::listProducts(...)),
            new Command('product:show', 'Show a product with options, stock, translations and images', ['product'], [], fn (Input $in, Kernel $k) => self::showProduct($k, self::product($k, $in->arg('product'))['id'])),
            new Command('product:create', 'Create a product', [], $product, fn (Input $in, Kernel $k) => self::saveProduct($in, $k, null), help: self::optionHelp()),
            new Command('product:update', 'Change a product - only what you pass', ['product'], $product, fn (Input $in, Kernel $k) => self::saveProduct($in, $k, self::product($k, $in->arg('product'))), help: "<product> is an id or SKU.\n\n" . self::optionHelp()),
            new Command('product:duplicate', 'Copy a product as a draft, without its stock', ['product'], [], function (Input $in, Kernel $k) {
                $result = $k->submit('/admin/products/' . self::product($k, $in->arg('product'))['id'] . '/duplicate');
                $id = $k->lastId('products');
                return $result->report(['id' => $id, 'sku' => $k->find('products', (string)$id, [])['sku']]);
            }),
            new Command('product:delete', 'Delete a product and its images', ['product'], [], function (Input $in, Kernel $k) {
                $id = self::product($k, $in->arg('product'))['id'];
                return $k->submit('/admin/products/delete', ['delete_id' => $id])->report();
            }, 'Delete this product'),

            // Coupons and reviews
            new Command('coupon:list', 'List the coupon codes', [], [], fn (Input $in, Kernel $k) => $k->get('/admin/coupons')['coupons']),
            new Command('coupon:create', 'Create a coupon code', [], self::COUPON, fn (Input $in, Kernel $k) => self::saveCoupon($in, $k, null)),
            new Command('coupon:update', 'Change a coupon code - only what you pass', ['coupon'], self::COUPON, fn (Input $in, Kernel $k) => self::saveCoupon($in, $k, $k->find('coupons', $in->arg('coupon'), ['code']))),
            new Command('coupon:delete', 'Delete a coupon code; orders keep their discount', ['coupon'], [], fn (Input $in, Kernel $k) => $k->submit('/admin/coupons', ['delete_id' => $k->find('coupons', $in->arg('coupon'), ['code'])['id']])->report(), 'Delete this coupon code'),
            new Command('review:list', 'List product reviews', [], ['status=pending|approved|rejected' => 'Only this status'], fn (Input $in, Kernel $k) => $k->get('/admin/reviews', ['status' => (string)$in->get('status', '')])['reviews']),
            new Command('review:approve', 'Show a review in the shop', ['review'], [], fn (Input $in, Kernel $k) => $k->submit('/admin/reviews/' . (int)$in->arg('review'), ['decision' => 'approved'])->report()),
            new Command('review:reject', 'Keep a review out of the shop', ['review'], [], fn (Input $in, Kernel $k) => $k->submit('/admin/reviews/' . (int)$in->arg('review'), ['decision' => 'rejected'])->report()),
            new Command('review:delete', 'Delete a review', ['review'], [], fn (Input $in, Kernel $k) => $k->submit('/admin/reviews/' . (int)$in->arg('review'), ['decision' => 'delete'])->report(), 'Delete this review'),
            // Import and export. The import runs in two steps, like in the browser: first a
            // preview, then a confirmation.
            new Command('product:export', 'Save all products as a CSV file', [], ['output=' => 'File name (default: products.csv)'], fn (Input $in, Kernel $k) => SystemCommands::save($k->request('GET', '/admin/products/export')->orFail()->response->body(), (string)$in->get('output', 'products.csv'))),
            new Command('product:import', 'Create and change products from a CSV file', ['file'], ['dry-run' => 'Only show what would change'], function (Input $in, Kernel $k) {
                $page = $k->submit('/admin/products/import', [], ['file' => Kernel::file($in->arg('file'))]);
                if ($page->data['error'] ?? null) {
                    throw new CliError($page->data['error']);
                }
                $preview = $page->data['preview'];
                $rows = array_map(fn ($row) => ['line' => $row['line'], 'sku' => $row['sku'], 'state' => $row['state'], 'details' => $row['errors'] ? implode(' ', $row['errors']) : implode(', ', array_keys($row['changes']))], $preview['rows']);
                if (!$in->get('dry-run') && $preview['new'] + $preview['changed'] > 0) {
                    $k->submit('/admin/products/import', ['confirm' => '1']);
                }
                return $rows;
            }, help: 'The columns are those of product:export; only "sku" is required. Lines with errors are left out.'),
            // Files that customers of digital products can download
            new Command('file:list', 'List the files customers of a digital product can download', ['product'], [], fn (Input $in, Kernel $k) => self::pick($k->get('/admin/products/' . self::product($k, $in->arg('product'))['id'] . '/files')['files'], ['id', 'file_name', 'file_size', 'created_at', 'downloads'])),
            new Command('file:add', 'Add a file to a digital product', ['product', 'file'], [], function (Input $in, Kernel $k) {
                $result = $k->submit('/admin/products/' . self::product($k, $in->arg('product'))['id'] . '/files', ['action' => 'upload'], ['file' => Kernel::file($in->arg('file'))]);
                return $result->report(['id' => $k->lastId('product_files')]);
            }, help: 'Of any size. See product:update --digital.'),
            new Command('file:replace', 'Put a new version in the place of a file; customers get the new one', ['id', 'file'], [], function (Input $in, Kernel $k) {
                $file = $k->find('product_files', $in->arg('id'));
                return $k->submit("/admin/products/{$file['product_id']}/files", ['action' => 'upload', 'file_id' => $file['id']], ['file' => Kernel::file($in->arg('file'))])->report();
            }),
            new Command('file:delete', 'Delete a file; customers who bought it can no longer download it', ['id'], [], function (Input $in, Kernel $k) {
                $file = $k->find('product_files', $in->arg('id'));
                return $k->submit("/admin/products/{$file['product_id']}/files", ['action' => 'delete', 'file_id' => $file['id']])->report();
            }, 'Delete this file'),
            // License keys of digital products
            new Command('license:list', 'List the license keys of a product', ['product'], [], fn (Input $in, Kernel $k) => $k->get('/admin/license-keys/' . self::product($k, $in->arg('product'))['id'])['keys']),
            new Command('license:products', 'List the products with license keys and how many are left', [], [], fn (Input $in, Kernel $k) => $k->get('/admin/license-keys')['products']),
            new Command('license:add', 'Add license keys to a product; orders waiting for one get it by email', ['product'], ['key=*' => 'A key', 'file=' => 'Text file with one key per line'], function (Input $in, Kernel $k) {
                $keys = implode("\n", (array)$in->get('key', []));
                if ($in->has('file')) {
                    $keys .= "\n" . file_get_contents(Kernel::file((string)$in->get('file'))['tmp_name']);
                }
                if (trim($keys) === '') {
                    throw CliError::usage('Pass --key or --file.');
                }
                return $k->submit('/admin/license-keys/' . self::product($k, $in->arg('product'))['id'], ['license_keys' => $keys])->report();
            }),
            new Command('license:send', 'Enter license keys made for an order and email them to the customer', ['order'], ['key=*' => 'A key', 'item=' => 'Line of the order, if several lack keys'], function (Input $in, Kernel $k) {
                $id = (int)OrderCommands::order($k, $in->arg('order'))['id'];
                $lines = array_filter($k->get("/admin/orders/$id")['licenseKeys'], fn ($line) => $line['missing'] > 0 && (!$in->has('item') || $line['id'] === (int)$in->get('item')));
                if (count($lines) !== 1) {
                    throw new CliError($lines ? 'Several lines lack keys, pass --item: ' . implode(', ', array_map(fn ($line) => "{$line['id']} ({$line['name']})", $lines)) : 'This order lacks no license keys, or it is not paid yet.');
                }
                return $k->submit("/admin/orders/$id/license-keys", ['item_id' => reset($lines)['id'], 'license_keys' => implode("\n", (array)$in->get('key', []))])->report();
            }),
            new Command('license:waiting', 'List the orders that still lack license keys', [], [], fn (Input $in, Kernel $k) => $k->get('/admin/license-keys')['waiting']),
            new Command('license:delete', 'Delete a license key that has not been sold', ['id'], [], function (Input $in, Kernel $k) {
                $key = $k->find('product_license_keys', $in->arg('id'));
                return $k->submit('/admin/license-keys/' . (int)$key['product_id'], ['delete_id' => $key['id']])->report();
            }, 'Delete this license key'),
            // Images of a product
            new Command('image:list', 'List the images of a product', ['product'], [], fn (Input $in, Kernel $k) => self::pick($k->get('/admin/products/' . self::product($k, $in->arg('product'))['id'] . '/images')['images'], ['id', 'image_path', 'cropped_path', 'description', 'sort_order', 'is_primary'])),
            new Command('image:add', 'Add an image (jpg, png, webp, gif)', ['product', 'file'], ['description=' => 'Alternative text', 'primary' => 'Use as main image'], function (Input $in, Kernel $k) {
                $path = '/admin/products/' . self::product($k, $in->arg('product'))['id'] . '/images';
                $result = $k->submit($path, ['action' => 'upload', 'description' => $in->get('description', '')], ['images' => Kernel::file($in->arg('file'))]);
                $id = $k->lastId('product_images');
                if ($in->get('primary')) {
                    $k->submit($path, ['action' => 'set_primary', 'image_id' => $id]);
                }
                return $result->report(['id' => $id]);
            }),
            new Command('image:update', 'Change the description or make it the main image', ['image'], ['description=' => 'Alternative text', 'primary' => 'Use as main image'], function (Input $in, Kernel $k) {
                $image = $k->find('product_images', $in->arg('image'));
                $path = '/admin/products/' . $image['product_id'] . '/images';
                $result = null;
                if ($in->has('description')) {
                    $result = $k->submit($path, ['action' => 'update_description', 'image_id' => $image['id'], 'description' => $in->get('description')]);
                }
                if ($in->get('primary')) {
                    $result = $k->submit($path, ['action' => 'set_primary', 'image_id' => $image['id']]);
                }
                return ($result ?? throw CliError::usage('Pass --description and/or --primary.'))->report();
            }),
            new Command('image:crop', 'Cut an image (the original is kept)', ['image'], ['x=' => 'Left edge in pixels', 'y=' => 'Top edge', 'width=' => 'Width of the section', 'height=' => 'Height of the section', 'target-width=' => 'Width of the result', 'target-height=' => 'Height of the result'], function (Input $in, Kernel $k) {
                $fields = [];
                // Only send what was given; the page knows what to do without the rest.
                foreach (['x' => 'crop_x', 'y' => 'crop_y', 'width' => 'crop_w', 'height' => 'crop_h', 'target-width' => 'target_width', 'target-height' => 'target_height'] as $option => $field) {
                    if ($in->has($option)) {
                        $fields[$field] = Input::number($in->get($option), "--$option");
                    }
                }
                return $k->submit('/admin/images/' . $k->find('product_images', $in->arg('image'))['id'] . '/crop', $fields)->report();
            }),
            new Command('image:sort', 'Set the order of the images', ['product', 'images...'], [], function (Input $in, Kernel $k) {
                $id = self::product($k, $in->arg('product'))['id'];
                $k->submit("/admin/products/$id/images/reorder", ['product_id' => $id, 'ids' => self::completeOrder($in->rest(), array_column($k->rows('SELECT id FROM product_images WHERE product_id = ? ORDER BY sort_order, id', [$id]), 'id'))]);
                return 'Order saved.';
            }, help: 'Images you leave out keep their order after the ones you list.'),
            new Command('image:delete', 'Delete an image', ['image'], [], function (Input $in, Kernel $k) {
                $image = $k->find('product_images', $in->arg('image'));
                return $k->submit('/admin/products/' . $image['product_id'] . '/images', ['action' => 'delete', 'image_id' => $image['id']])->report();
            }, 'Delete this image'),

            // Categories
            new Command('category:list', 'List categories as a tree', [], [], function (Input $in, Kernel $k) {
                $data = $k->get('/admin/categories');
                return array_map(fn ($c) => ['id' => $c['id'], 'name' => str_repeat('  ', (int)($c['depth'] ?? 0)) . $c['name'], 'slug' => $c['slug'], 'parent_id' => $c['parent_id'], 'sort_order' => (int)$c['sort_order'], 'is_visible' => (int)$c['is_visible'], 'products' => $data['counts'][$c['id']] ?? 0], $data['flatTree']);
            }),
            new Command('category:show', 'Show a category with its translations', ['category'], [], function (Input $in, Kernel $k) {
                $category = $k->find('categories', $in->arg('category'), ['slug']);
                return $category + ['translations' => $k->rows('SELECT language, name, intro_text FROM category_translations WHERE category_id = ? ORDER BY language', [$category['id']])];
            }),
            new Command('category:create', 'Create a category', [], self::categoryOptions(), fn (Input $in, Kernel $k) => self::saveCategory($in, $k, null)),
            new Command('category:update', 'Change a category - only what you pass', ['category'], self::categoryOptions(), fn (Input $in, Kernel $k) => self::saveCategory($in, $k, $k->find('categories', $in->arg('category'), ['slug'])), help: '<category> is an id or slug.'),
            new Command('category:delete', 'Delete a category (subcategories move up one level)', ['category'], [], fn (Input $in, Kernel $k) => $k->submit('/admin/categories', ['delete_id' => $k->find('categories', $in->arg('category'), ['slug'])['id']])->report(), 'Delete this category'),

            // Stock
            new Command('stock:list', 'Stock of every product and variant, lowest first', [], ['low' => 'Only at or below the low stock limit'], function (Input $in, Kernel $k) {
                return array_map(fn ($item) => [
                    'product_id' => $item['product_id'], 'variant_id' => $item['variant_id'] ?? '', 'sku' => $item['sku'],
                    'name' => $item['name'] . ($item['combination'] !== null ? ' (' . $item['combination'] . ')' : ''),
                    'stock' => (int)$item['stock_quantity'], 'low_stock' => (int)$item['stock_threshold'],
                ], $k->get('/admin/inventory', ['per_page' => 'all', 'stock' => $in->get('low') ? 'low' : ''])['items']);
            }),
            new Command('stock:adjust', 'Add or remove stock, with a log entry', ['product', 'change'], ['variant=' => 'Variant id or combination, e.g. "S,Red"', 'reason=restock|adjustment|return' => 'Reason (default: adjustment)'], self::adjustStock(...), help: 'Example: bin/shoprex stock:adjust TSHIRT-1 -- -3'),
            new Command('stock:log', 'Latest stock movements', [], ['product=' => 'Only this product', 'limit=' => 'Number of entries (default: 50)'], function (Input $in, Kernel $k) {
                $where = $in->has('product') ? 'WHERE il.product_id = ' . (int)self::product($k, $in->get('product'))['id'] : '';
                return $k->rows("SELECT il.created_at, p.sku, p.name, il.product_variant_id AS variant_id, il.change_qty, il.reason, il.reference, il.is_test FROM inventory_log il JOIN products p ON p.id = il.product_id $where ORDER BY il.created_at DESC, il.id DESC LIMIT " . max(1, (int)$in->get('limit', 50)));
            }),
        ];
    }

    /**
     * Help text about options. <<<'TEXT' ... TEXT is a "nowdoc": a text over
     * several lines, in which PHP replaces nothing.
     *
     * @return string
     */
    private static function optionHelp(): string
    {
        return <<<'TEXT'
        Options and stock per combination:
          --option "Size=S,M" --option "Colour=Red,Blue" --variant "S,Red=5" --variant "M,Blue=2"
        Combinations you don't mention keep their stock (0 if new). A comma that
        belongs to a value is written "\,": --option "Content=1\,5 l,2 l"
        Translate them with the same number of values, in the same order:
          product:update 5 --lang=de --name="T-Shirt" --option "Größe=S,M" --option "Farbe=Rot,Blau"
        TEXT;
    }

    /**
     * The product with this id, SKU or slug; stops with an error if there is none.
     *
     * @param Kernel $k     Runs requests against the shop, see Cli\Kernel
     * @param string $value What was typed in to name it
     * @return array<string, mixed>
     */
    public static function product(Kernel $k, string $value): array
    {
        return $k->find('products', $value, ['sku', 'slug']);
    }

    /**
     * Reduces rows to the interesting columns, in this order.
     *
     * @param array<int, array<string, mixed>> $rows    Rows to work on
     * @param string[]                         $columns Names of the columns
     * @return array<int, array<string, mixed>>
     */
    public static function pick(array $rows, array $columns): array
    {
        return array_map(fn ($row) => array_merge(array_fill_keys($columns, null), array_intersect_key($row, array_flip($columns))), array_values($rows));
    }

    /**
     * The ids to put first, followed by the remaining ones.
     *
     * @param array<int, int|string> $first    Ids to put in front
     * @param int[]                  $existing What is there already
     * @return int[]
     */
    public static function completeOrder(array $first, array $existing): array
    {
        $first = array_map('intval', $first);
        $existing = array_map('intval', $existing);
        if (!$first || array_diff($first, $existing)) {
            throw CliError::usage('Pass ids from this list: ' . implode(', ', $existing));
        }
        return array_values(array_unique([...$first, ...$existing]));
    }

    /**
     * Runs the back office's product list with these filters and keeps the columns
     * that matter in a terminal.
     *
     * @param Input  $in Arguments and options of the command
     * @param Kernel $k  Runs requests against the shop, see Cli\Kernel
     * @return array<int, array<string, mixed>>
     */
    private static function listProducts(Input $in, Kernel $k): array
    {
        $products = $k->get('/admin/products', [
            'per_page' => 'all', 'q' => (string)$in->get('search', ''), 'status' => (string)$in->get('status', ''), 'stock' => $in->get('low-stock') ? 'low' : '',
        ])['products'];
        return self::pick($products, ['id', 'sku', 'name', 'category_name', 'price', 'tax_rate_percent', 'available_stock', 'status']);
    }

    /**
     * Everything about one product. It is read through the product form, so both always show the same.
     *
     * @param Kernel     $k  Runs requests against the shop, see Cli\Kernel
     * @param int|string $id Id of the product
     * @return array<string, mixed>
     */
    private static function showProduct(Kernel $k, int|string $id): array
    {
        $form = $k->get("/admin/products/$id/edit");
        $options = $form['options'];
        return $form['product'] + [
            'options' => array_map(fn ($group) => ['name' => $group['name'], 'image_id' => $group['image'], 'values' => implode(', ', array_map(fn ($v) => self::join([$v['value']]) . ' [' . $v['id'] . ']' . ($v['surcharge'] ? sprintf(' %+.2f', $v['surcharge']) : ''), $group['values']))], $options['groups']),
            'variants' => array_map(fn ($v) => ['combination' => self::combination($options['groups'], $v['values']), 'stock' => $v['stock'], 'sku' => $v['sku'], 'image_id' => $v['image']], $options['variants']),
            'translations' => array_values($form['productTranslations']),
            'files' => $k->rows('SELECT id, file_name, file_size, created_at FROM product_files WHERE product_id = ? ORDER BY id', [$id]),
            'images' => $k->rows('SELECT id, image_path, description, is_primary FROM product_images WHERE product_id = ? ORDER BY sort_order', [$id]),
        ];
    }

    /**
     * Fills in the product form and submits it. $product is null for a new
     * product; otherwise the form starts with the saved values and only what was
     * passed changes.
     *
     * @param Input                     $in      Arguments and options of the command
     * @param Kernel                    $k       Runs requests against the shop, see Cli\Kernel
     * @param array<string, mixed>|null $product Row from the products table, null for a new one
     * @return array{messages: string[], id: int}
     */
    private static function saveProduct(Input $in, Kernel $k, ?array $product): array
    {
        // Names and descriptions exist once per language. A new product starts in the shop's own
        // language, because the others are only translations of it.
        $default = $k->defaultLanguage();
        $lang = $k->checkLanguage((string)$in->get('lang', $default));
        if (!$product && $lang !== $default) {
            throw CliError::usage("Create the product in the shop's default language ($default) first, then add translations with product:update --lang=$lang.");
        }
        // Check numbers here, so that the message can name the option and not the form field.
        foreach (self::NUMBERS as $option => $integer) {
            if ($in->has($option)) {
                Input::number((string)$in->get($option), "--$option", $integer);
            }
        }

        // The form replaces everything, so start from what is there now.
        $fields = $product ? self::productForm($k, (int)$product['id']) : [
            'status' => 'draft', 'stock_quantity' => '0', 'stock_threshold' => '5', 'statutory_warranty_months' => '24',
            'price_entry_mode' => 'net', 'discount_type' => 'none',
        ];
        // Now replace what was passed as an option. In another language, the three texts go to the
        // fields for translations.
        $fields = $in->apply($fields, self::PRODUCT_FIELDS);
        $translated = ['name' => 'name', 'short' => 'short_description', 'description' => 'description'];
        if ($lang === $default) {
            $fields = $in->apply($fields, $translated);
        } else {
            foreach ($translated as $option => $field) {
                if ($in->has($option)) {
                    $fields[$field . '_translations'][$lang] = $in->get($option);
                }
            }
        }
        // The form wants ids, but people prefer names: look them up. An empty value means "none".
        if ($in->has('category')) {
            $fields['category_id'] = $in->get('category') === '' ? '' : $k->find('categories', $in->get('category'), ['slug'])['id'];
        }
        if ($in->has('tax-rate')) {
            $fields['tax_rate_id'] = $in->get('tax-rate') === '' ? '' : $k->find('tax_rates', $in->get('tax-rate'), ['name'])['id'];
        } elseif (!$product) {
            $fields['tax_rate_id'] = $k->rows('SELECT id FROM tax_rates WHERE is_default = 1 LIMIT 1')[0]['id'] ?? '';
        }
        if (!$in->has('discount-type') && $in->has('discount') && ($fields['discount_type'] ?? 'none') === 'none') {
            throw CliError::usage('--discount needs --discount-type=percent or fixed.');
        }
        // Dates may be typed in a short form, see date().
        foreach (self::DATES as $option => $field) {
            if ($in->has($option)) {
                $fields[$field] = self::date((string)$in->get($option), "--$option");
            }
        }
        $fields = self::applyOptions($in, $fields, $lang, $default);
        $fields = self::applyBusiness($in, $k, $fields, $product);
        $fields = self::applyShops($in, $k, $fields);

        // Send the finished form to the page for editing or creating products. It checks everything
        // once more.
        $result = $k->submit($product ? "/admin/products/{$product['id']}/edit" : '/admin/products/create', $fields);
        return $result->report(['id' => (int)($product['id'] ?? $k->lastId('products'))]);
    }

    /**
     * Adds tier prices and minimum quantities to the fields of the product form. These and license
     * keys only work if the shop has switched them on, so without that the command says so.
     *
     * @param Input                     $in      Arguments and options of the command
     * @param Kernel                    $k       Runs requests against the shop, see Cli\Kernel
     * @param array<string, mixed>      $fields  Form fields with their values
     * @param array<string, mixed>|null $product Row from the products table, null for a new one
     * @return array<string, mixed>
     * @throws CliError
     */
    private static function applyBusiness(Input $in, Kernel $k, array $fields, ?array $product): array
    {
        if ($in->anyOf('min-per-order', 'quantity-step')) {
            if (getSetting('b2b_minimums_enabled', '0') !== '1') {
                throw new CliError('Minimum quantities are switched off. See: setting:set b2b_minimums_enabled 1');
            }
            $fields += ['minimums_sent' => '1', 'min_order_quantity' => (string)($product['min_order_quantity'] ?? ''), 'quantity_step' => (string)($product['quantity_step'] ?? '')];
        }
        if ($in->has('license') && $in->get('license') !== 'none' && getSetting('license_keys_enabled', '0') !== '1') {
            throw new CliError('License keys are switched off. See: setting:set license_keys_enabled 1');
        }
        if (!$in->has('tier-price')) {
            return $fields; // not sent, so the present ones stay
        }
        if (getSetting('b2b_tier_prices_enabled', '0') !== '1') {
            throw new CliError('Tier prices are switched off. See: setting:set b2b_tier_prices_enabled 1');
        }
        $fields['tier_prices_sent'] = '1';
        foreach (array_filter((array)$in->get('tier-price')) as $tier) {
            if (!preg_match('/^(?:(.+):)?(\d+)=(.+)$/', $tier, $m)) {
                throw CliError::usage('--tier-price must look like "10=8.50" or "Dealers:10=8.50".');
            }
            $fields['price_tier_group'][] = $m[1] === '' ? '' : $k->find('customer_groups', $m[1], ['name'])['id'];
            $fields['price_tier_quantity'][] = $m[2];
            $fields['price_tier_price'][] = Input::number($m[3], 'Price in --tier-price');
        }
        return $fields;
    }

    /**
     * Current state of a product as the fields its edit form would send.
     *
     * @param Kernel $k  Runs requests against the shop, see Cli\Kernel
     * @param int    $id Id of the product
     * @return array<string, mixed>
     */
    private static function productForm(Kernel $k, int $id): array
    {
        // The page for editing hands all its data to its view, so it is the simplest source.
        $form = $k->get("/admin/products/$id/edit");
        $product = $form['product'];
        $fields = array_map(fn ($v) => (string)$v, array_intersect_key($product, array_flip([
            'name', 'sku', 'category_id', 'short_description', 'description', 'stock_quantity', 'stock_threshold', 'max_order_quantity',
            'weight_kg', 'delivery_days_min', 'delivery_days_max', 'content_amount', 'content_unit', 'status', 'statutory_warranty_months', 'manufacturer_warranty_months', 'manufacturer_warranty_notes',
            'price_entry_mode', 'tax_rate_id', 'discount_type', 'discount_value',
        ])));
        // A ticked box is sent as "1", an empty one not at all.
        $fields['contains_battery'] = $product['contains_battery'] ? '1' : '';
        $fields['is_hygiene_product'] = $product['is_hygiene_product'] ? '1' : '';
        $fields['is_digital'] = $product['is_digital'] ? '1' : '';
        $fields['license_mode'] = $product['license_mode'];
        // The database writes "2027-01-31 08:00:00", a date field in a form "2027-01-31T08:00".
        foreach (self::DATES as $field) {
            $fields[$field] = $product[$field] ? str_replace(' ', 'T', substr($product[$field], 0, 16)) : '';
        }
        // The database holds the net price; the form takes what was typed in.
        $rate = 0.0;
        foreach ($form['taxRates'] as $taxRate) {
            if ((int)$taxRate['id'] === (int)$product['tax_rate_id']) {
                $rate = (float)$taxRate['rate'];
            }
        }
        $fields['price_input'] = $product['price_entry_mode'] === 'gross' ? (string)round((float)$product['price'] * (1 + $rate / 100), 2) : (string)(float)$product['price'];

        // All translations have to be sent along, or the form would delete them.
        foreach ($form['productTranslations'] as $lang => $row) {
            foreach (['name', 'short_description', 'description'] as $field) {
                $fields[$field . '_translations'][$lang] = (string)$row[$field];
            }
        }
        // Options and combinations travel as JSON in one field, see Services\ProductOptions.
        $fields['options_json'] = json_encode($form['options']);
        return $fields;
    }

    /**
     * Translates --option, --variant and the like into the field options_json of
     * the product form (see Services\ProductOptions).
     *
     * @param Input                $in      Arguments and options of the command
     * @param array<string, mixed> $fields  Form fields with their values
     * @param string               $lang    Language code, e.g. "de"
     * @param string               $default The shop's own language
     * @return array<string, mixed>
     */
    private static function applyOptions(Input $in, array $fields, string $lang, string $default): array
    {
        // 1. Start with the present options (or none). $stock remembers each combination by its
        //    name, such as "S,Red".
        $options = $in->get('clear-options') ? [] : json_decode($fields['options_json'] ?? '', true);
        $options = $options ?: ['groups' => [], 'variants' => []];
        $stock = [];
        foreach ($options['variants'] as $variant) {
            $stock[self::combination($options['groups'], $variant['values'])] = $variant;
        }
        // 2. --option="Size=S,M,L": take the name and the values apart.
        if ($in->has('option')) {
            $given = [];
            foreach ($in->get('option') as $option) {
                [$name, $values] = array_pad(explode('=', $option, 2), 2, '');
                $values = array_values(array_filter(self::split($values), fn ($v) => $v !== ''));
                if (trim($name) === '' || !$values) {
                    throw CliError::usage('--option must look like "Size=S,M,L".');
                }
                $given[] = [trim($name), $values];
            }
            // In another language this only translates: the options stay, so there must be just as
            // many names and values.
            if ($lang !== $default) {
                if (!$options['groups']) {
                    throw CliError::usage("This product has no options yet - add them in $default first.");
                }
                if (array_map(fn ($g) => count($g[1]), $given) !== array_map(fn ($g) => count($g['values']), $options['groups'])) {
                    throw CliError::usage('Translate all options, with the same number of values: ' . implode(' / ', array_map(fn ($g) => $g['name'] . '=' . self::join(array_column($g['values'], 'value')), $options['groups'])));
                }
                foreach ($given as $i => [$name, $values]) {
                    $options['groups'][$i]['translations'][$lang] = $name;
                    foreach ($values as $j => $value) {
                        $options['groups'][$i]['values'][$j]['translations'][$lang] = $value;
                    }
                }
            } else {
                // A value is the same one as before if it has the same text.
                $options['groups'] = array_map(function (array $g) use ($options): array {
                    $group = array_column($options['groups'], null, 'name')[$g[0]] ?? ['id' => null, 'name' => $g[0], 'translations' => [], 'values' => []];
                    $known = array_column($group['values'], null, 'value');
                    $group['values'] = array_map(fn ($value) => $known[$value] ?? ['id' => null, 'value' => $value, 'surcharge' => 0, 'translations' => []], $g[1]);
                    return $group;
                }, $given);
            }
        }
        // 3. The other options say something about existing values, so there have to be some.
        foreach (['variant', 'surcharge', 'variant-sku', 'variant-image'] as $name) {
            if (!$options['groups'] && $in->has($name)) {
                throw CliError::usage("--$name needs a product with --option.");
            }
        }
        // 4. --surcharge="Size:L=2.50": find the value and note its extra charge. Without "Size:",
        //    every option that has an "L" gets it.
        foreach ($in->get('surcharge', []) as $surcharge) {
            [$value, $amount] = self::assignment($surcharge, '--surcharge', 'Size:L=2.50');
            [$groupName, $value] = str_contains($value, ':') ? explode(':', $value, 2) : ['', $value];
            $found = false;
            // "&" makes $group the entry itself and not a copy. unset() afterwards ends that;
            // otherwise a later use of the variable would change the last entry.
            foreach ($options['groups'] as &$group) {
                foreach ($group['values'] as &$one) {
                    if (in_array($groupName, ['', $group['name']], true) && $one['value'] === self::split($value)[0]) {
                        $one['surcharge'] = Input::number($amount, "Surcharge \"$surcharge\"");
                        $found = true;
                    }
                }
                unset($one);
            }
            unset($group);
            if (!$found) {
                throw CliError::usage("--surcharge \"$surcharge\": there is no such value.");
            }
        }

        // 5. Build every combination: take each start found so far and add each value of the next
        //    option. Two sizes and three colours give six.
        $variants = [];
        $places = [[]];
        foreach ($options['groups'] as $group) {
            $next = [];
            foreach ($places as $start) {
                foreach (array_keys($group['values']) as $place) {
                    $next[] = [...$start, $place];
                }
            }
            $places = $next;
        }
        // A combination that existed before keeps its stock, SKU and image. A new one starts empty.
        foreach ($options['groups'] ? $places : [] as $values) {
            $name = self::combination($options['groups'], $values);
            $variants[$name] = ['values' => $values] + ($stock[$name] ?? ['stock' => 0, 'was' => null, 'sku' => '', 'image' => null]);
        }
        // 6. --variant, --variant-sku and --variant-image set the stock, SKU and image of single
        //    combinations.
        foreach (['variant' => 'stock', 'variant-sku' => 'sku', 'variant-image' => 'image'] as $name => $column) {
            foreach ($in->get($name, []) as $assignment) {
                [$combination, $value] = self::assignment($assignment, "--$name", array_key_first($variants) . ($column === 'sku' ? '=SKU-1' : '=5'));
                $combination = self::join(self::split($combination));
                if (!isset($variants[$combination])) {
                    throw CliError::usage("--$name \"$assignment\": there is no such combination. Combinations: " . implode(' | ', array_keys($variants)));
                }
                $variants[$combination][$column] = $column === 'sku' ? $value : ($value === '' && $column === 'image' ? null : Input::number($value, "--$name \"$assignment\"", true));
            }
        }
        // 7. Write everything back into the form field.
        $fields['options_json'] = json_encode(['groups' => $options['groups'], 'variants' => array_values($variants)]);
        return $fields;
    }

    /**
     * "S,Red=5" -> ["S,Red", "5"]
     *
     * @param string $text    The text as typed in
     * @param string $option  Name of the option
     * @param string $example Example for the error message
     * @return string[]
     */
    private static function assignment(string $text, string $option, string $example): array
    {
        $at = strrpos($text, '=');
        if (!$at) {
            throw CliError::usage("$option \"$text\" must look like \"$example\".");
        }
        return [trim(substr($text, 0, $at)), trim(substr($text, $at + 1))];
    }

    /**
     * Values separated by commas; "\," is a comma that belongs to the value.
     *
     * @param string $values The values, separated by commas
     * @return string[]
     */
    public static function split(string $values): array
    {
        return array_map(fn ($value) => trim(str_replace('\,', ',', $value)), preg_split('/(?<!\\\\),/', $values));
    }

    /**
     * Joins values with commas. A comma inside a value becomes "\,", so that the
     * text can be split again without mistakes.
     *
     * @param string[] $values The values to join
     * @return string
     */
    public static function join(array $values): string
    {
        return implode(',', array_map(fn ($value) => str_replace(',', '\,', $value), $values));
    }

    /**
     * The name of a combination, e.g. "S,Red". $places holds the position of the
     * chosen value in each group.
     *
     * @param array<int, array<string, mixed>> $groups The options, each with its values
     * @param int[]                            $places Position of the chosen value within each option
     * @return string
     */
    private static function combination(array $groups, array $places): string
    {
        return self::join(array_map(fn ($group, $place) => $group['values'][$place]['value'], $groups, $places));
    }

    /**
     * Any date PHP understands -> what a datetime-local form field sends.
     *
     * @param string $value The date as typed in
     * @param string $what  Name of the option, for the error message
     * @return string
     */
    private static function date(string $value, string $what): string
    {
        if (trim($value) === '') {
            return '';
        }
        $time = strtotime($value);
        return $time ? date('Y-m-d\TH:i', $time) : throw CliError::usage("$what: \"$value\" is not a date like \"2027-01-31 08:00\".");
    }

    /**
     * Adds to or takes from the stock of a product or of one of its combinations,
     * through the back office's inventory page.
     *
     * @param Input  $in Arguments and options of the command
     * @param Kernel $k  Runs requests against the shop, see Cli\Kernel
     * @return array{messages: string[], stock: int}
     */
    private static function adjustStock(Input $in, Kernel $k): array
    {
        // The change may be negative: "-3" takes three pieces away.
        $product = self::product($k, $in->arg('product'));
        $change = (int)Input::number((string)$in->arg('change'), 'The change', true);
        if ($change === 0) {
            throw CliError::usage('The change must not be 0.');
        }
        // A product with options has no stock of its own, only its combinations do. So list them
        // with readable names ...
        $variants = $k->rows('SELECT pv.id, (SELECT GROUP_CONCAT(REPLACE(ov.value, ",", "\\\\,") ORDER BY po.sort_order, po.id SEPARATOR ",") FROM product_variant_values vv JOIN product_option_values ov ON ov.id = vv.product_option_value_id JOIN product_options po ON po.id = ov.product_option_id WHERE vv.product_variant_id = pv.id) AS combination FROM product_variants pv WHERE pv.product_id = ? ORDER BY pv.sort_order', [$product['id']]);
        $variantId = 0;
        if ($variants) {
            // ... and find the one that was meant, by its name or its id.
            $wanted = self::join(self::split((string)$in->get('variant', '')));
            foreach ($variants as $variant) {
                if ($variant['combination'] === $wanted || (string)$variant['id'] === $wanted) {
                    $variantId = (int)$variant['id'];
                }
            }
            if (!$variantId) {
                throw CliError::usage('This product has variants, pass --variant: ' . implode(' | ', array_map(fn ($v) => $v['combination'] . ' [' . $v['id'] . ']', $variants)));
            }
        } elseif ($in->has('variant')) {
            throw CliError::usage('This product has no variants.');
        }
        // Use the form of the page Admin -> Inventory, which also writes the log entry.
        $result = $k->submit('/admin/inventory/adjust', ['product_id' => $product['id'], 'variant_id' => $variantId, 'change_qty' => $change, 'reason' => $in->get('reason', 'adjustment')]);
        // Read the stock again to show the new number.
        $stock = $variantId ? $k->find('product_variants', (string)$variantId) : $k->find('products', (string)$product['id']);
        return $result->report(['stock' => (int)$stock['stock_quantity']]);
    }

    /**
     * The options that category:create and category:update have in common.
     *
     * @return array<string, string>
     */
    private static function categoryOptions(): array
    {
        return [
            'name=' => 'Name', 'intro=' => 'Text above the products',
            'parent=' => 'Parent category, id or slug ("" = top level)', 'lang=' => 'Language of name and intro (default: the shop\'s)',
            'sort=' => 'Order among its neighbours, the smallest number first (default 0, then by name)',
            'hidden' => 'Hide it and everything below it in the shop', 'visible' => 'Show it again',
            'shops=' => 'Shops that show it, separated by commas (default: all, or the one of --shop)',
            'image=' => 'Image file ("" = none)',
        ];
    }

    /**
     * Adds the shops in --shops to the fields of a form. Without the option the form says nothing
     * about them and they stay as they are; something new is then offered in every shop, or in the one
     * of --shop.
     *
     * @param Input                $in     Arguments and options of the command
     * @param Kernel               $k      Runs requests against the shop, see Cli\Kernel
     * @param array<string, mixed> $fields Form fields with their values
     * @return array<string, mixed>
     */
    public static function applyShops(Input $in, Kernel $k, array $fields): array
    {
        if ($in->has('shops')) {
            $names = array_filter(array_map('trim', explode(',', (string)$in->get('shops'))), fn ($name) => $name !== '');
            $fields = ['shops_sent' => '1', 'shops' => array_map(fn ($name) => $k->shop($name)['id'], $names)] + $fields;
        }
        return $fields;
    }

    /**
     * Fills in and submits the category form; $category is null for a new one.
     *
     * @param Input                     $in       Arguments and options of the command
     * @param Kernel                    $k        Runs requests against the shop, see Cli\Kernel
     * @param array<string, mixed>|null $category Row from the categories table, null for a new one
     * @return array{messages: string[], id: int}
     */
    private static function saveCategory(Input $in, Kernel $k, ?array $category): array
    {
        // A new category starts in the shop's own language; other languages are translations of it.
        $default = $k->defaultLanguage();
        $lang = $k->checkLanguage((string)$in->get('lang', $default));
        if (!$category && $lang !== $default) {
            throw CliError::usage("Create the category in the shop's default language ($default) first.");
        }
        $fields = ['language' => $lang];
        // The form always saves all fields, so start with the present values.
        if ($category) {
            $form = $k->get('/admin/categories', ['edit' => $category['id'], 'lang' => $lang]);
            $fields += ['id' => $category['id'], 'name' => $form['nameForLang'], 'sort_order' => (string)$category['sort_order'], 'is_visible' => (string)$category['is_visible'], 'parent_id' => (string)$category['parent_id'], 'intro_text' => $form['introText']];
        }
        $fields = $in->apply($fields, ['name' => 'name', 'intro' => 'intro_text', 'sort' => 'sort_order']);
        // --hidden and --visible are two names for the same box.
        if ($in->get('hidden') || $in->get('visible')) {
            $fields['is_visible'] = $in->get('hidden') ? '0' : '1';
        }
        if ($in->has('parent')) {
            $fields['parent_id'] = $in->get('parent') === '' ? '' : $k->find('categories', $in->get('parent'), ['slug'])['id'];
        }
        // An empty --image= removes the image, a path uploads a new one.
        $image = (string)$in->get('image', '');
        if ($in->has('image') && $image === '') {
            $fields['remove_image'] = '1';
        }
        $fields = self::applyShops($in, $k, $fields);
        $result = $k->submit('/admin/categories', $fields, $image !== '' ? ['image' => Kernel::file($image)] : []);
        return $result->report(['id' => (int)($category['id'] ?? $k->lastId('categories'))]);
    }

    /**
     * Fills in and submits the coupon form; $coupon is null for a new one.
     *
     * @param Input                     $in     Arguments and options of the command
     * @param Kernel                    $k      Runs requests against the shop, see Cli\Kernel
     * @param array<string, mixed>|null $coupon Row from the coupons table, null for a new one
     * @return array{messages: string[], id: int}
     */
    private static function saveCoupon(Input $in, Kernel $k, ?array $coupon): array
    {
        $fields = $coupon ? array_map(strval(...), $coupon) : ['type' => 'percent', 'is_active' => '1'];
        foreach (['once_per_customer', 'is_active'] as $switch) {
            $fields[$switch] = ($fields[$switch] ?? '') === '1' ? '1' : '';
        }
        $result = $k->submit('/admin/coupons', $in->apply($fields, ['code' => 'code', 'type' => 'type', 'value' => 'value', 'min-order' => 'min_order_value', 'from' => 'starts_at', 'until' => 'ends_at', 'max-uses' => 'max_uses', 'once' => 'once_per_customer', 'active' => 'is_active']));
        return $result->report(['id' => (int)($coupon['id'] ?? $k->lastId('coupons'))]);
    }
}
