<?php

namespace ShopRex\Services;

use ShopRex\Core\Auth\AdminShops;
use ShopRex\Models\Product;
use ShopRex\Support\BasePrice;
use ShopRex\Support\Csv;
use ShopRex\Support\FormerAddress;
use ShopRex\Support\Slugger;

/**
 * Products as a CSV file. The export can be changed in a spreadsheet and
 * imported again: a known article number changes that product, a new one
 * creates a product, and columns left out of the file stay as they are.
 */
final class ProductCsv
{
    /** Column => column of the products table ('' = needs its own treatment). */
    public const COLUMNS = [
        'sku' => 'sku', 'name' => 'name', 'category' => '', 'status' => 'status', 'price_net' => 'price', 'tax_rate' => '', 'stock' => '',
        'low_stock' => 'stock_threshold', 'max_per_order' => 'max_order_quantity', 'weight_kg' => 'weight_kg',
        'delivery_days_min' => 'delivery_days_min', 'delivery_days_max' => 'delivery_days_max', 'content_amount' => 'content_amount', 'content_unit' => 'content_unit',
        'short_description' => 'short_description', 'description' => 'description', 'shops' => '',
    ];
    /** Number columns: whole numbers only, empty allowed (= not set). */
    private const NUMBERS = ['price_net' => [false, false], 'stock' => [true, false], 'low_stock' => [true, false], 'max_per_order' => [true, true], 'weight_kg' => [false, true], 'delivery_days_min' => [true, true], 'delivery_days_max' => [true, true], 'content_amount' => [false, true]];
    public const MAX_ROWS = 5000;

    /**
     * Stores what it is given, for the functions below. PHP does that by itself for parameters
     * marked "private" or "public", so there is nothing left to do here.
     *
     * @param \PDO $pdo Connection to the database
     */
    public function __construct(private readonly \PDO $pdo)
    {
    }

    /**
     * All products as CSV text, with the same columns that the import understands.
     *
     * @return string
     */
    public function export(): string
    {
        $rows = $this->pdo->query('SELECT p.*, c.slug AS category, t.rate AS tax_rate, (SELECT GROUP_CONCAT(s.shop_id ORDER BY s.shop_id SEPARATOR "|") FROM product_shops s WHERE s.product_id = p.id) AS shops, EXISTS(SELECT 1 FROM product_variants v WHERE v.product_id = p.id) AS has_variants
            FROM products p LEFT JOIN categories c ON c.id = p.category_id LEFT JOIN tax_rates t ON t.id = p.tax_rate_id WHERE ' . AdminShops::productSql() . ' ORDER BY p.sku')->fetchAll();
        return Csv::write(array_keys(self::COLUMNS), array_map(fn ($p) => array_map(function ($column) use ($p) {
            $value = match ($column) {
                'category', 'tax_rate', 'shops' => $p[$column],
                'stock' => $p['has_variants'] ? null : $p['stock_quantity'], // counted per combination
                default => $p[self::COLUMNS[$column]],
            };
            return $value !== null && (isset(self::NUMBERS[$column]) || $column === 'tax_rate') ? (float)$value : $value;
        }, array_keys(self::COLUMNS)), $rows));
    }

    /**
     * Checks a file without changing anything.
     *
     * @param string $content Content of the CSV file
     * @return array{rows: array<int, array<string, mixed>>, new: int, changed: int, same: int, errors: int} Each
     *     row: line, sku, name, state (new, changed, same, error), changes [column => [old, new]], errors
     * @throws \RuntimeException if the file as a whole can't be used
     */
    public function preview(string $content): array
    {
        // 1. Read the file. Unknown columns are ignored, only "sku" is required.
        [$header, $rows] = Csv::read($content);
        $columns = array_values(array_intersect($header, array_keys(self::COLUMNS)));
        if (!in_array('sku', $columns, true)) {
            throw new \RuntimeException(__('admin.import.no_sku'));
        }
        if (count($rows) > self::MAX_ROWS) {
            throw new \RuntimeException(__('admin.import.too_many', ['n' => self::MAX_ROWS]));
        }
        // 2. Load everything to compare with once, instead of asking the database for each line.
        $categories = $rates = $known = $seen = [];
        foreach ($this->pdo->query('SELECT id, slug, name FROM categories') as $c) {
            $categories += [mb_strtolower($c['slug']) => (int)$c['id'], mb_strtolower($c['name']) => (int)$c['id']];
        }
        foreach ($this->pdo->query('SELECT id, rate FROM tax_rates ORDER BY id') as $rate) {
            $rates += [(string)(float)$rate['rate'] => (int)$rate['id']];
        }
        foreach ($this->pdo->query('SELECT p.*, t.rate AS tax_rate, (SELECT GROUP_CONCAT(s.shop_id ORDER BY s.shop_id SEPARATOR "|") FROM product_shops s WHERE s.product_id = p.id) AS shops, EXISTS(SELECT 1 FROM product_variants v WHERE v.product_id = p.id) AS has_variants FROM products p LEFT JOIN tax_rates t ON t.id = p.tax_rate_id') as $p) {
            $known[mb_strtolower($p['sku'])] = $p;
        }
        $defaultRate = (int)$this->pdo->query('SELECT id FROM tax_rates ORDER BY is_default DESC, id LIMIT 1')->fetchColumn() ?: null;
        // 3. Go through the lines and find out what each would do.
        $result = ['rows' => [], 'new' => 0, 'changed' => 0, 'same' => 0, 'errors' => 0];
        foreach ($rows as $i => $row) {
            $key = mb_strtolower($row['sku']);
            $product = $known[$key] ?? null;
            [$values, $errors] = $this->values(array_intersect_key($row, array_flip($columns)), $product, $categories, $rates);
            if (!$product && !in_array('tax_rate', $columns, true)) {
                $values['tax_rate_id'] = $defaultRate;
            }
            if (!$product) {
                $values += ['shops' => implode('|', AdminShops::ids())];
            } elseif (!AdminShops::seesAll() && !array_intersect(explode('|', (string)$product['shops']), AdminShops::allowed())) {
                $errors[] = __('admin.shops.not_yours'); // a product of shops this account doesn't work for
            }
            if (!$product && Product::skuIsTaken($row['sku'], null, $this->pdo)) {
                $errors[] = __('admin.product_edit.sku_taken', ['sku' => $row['sku']]);
            }
            // The same SKU twice in one file: which line should count?
            if (isset($seen[$key])) {
                $errors[] = __('admin.import.twice');
            }
            $seen[$key] = true;
            // Only fields that differ count as changes. Decimal numbers are compared with a little
            // tolerance, because they are not stored exactly.
            $changes = [];
            foreach ($values as $column => $new) {
                $old = $product[$column] ?? null;
                if (!$product || (is_float($new) || is_int($new) ? $old === null || abs((float)$old - $new) > 0.0001 : (string)$old !== (string)$new)) {
                    $changes[$column] = [$old, $new];
                }
            }
            // Line 1 holds the column names and counting starts at 0, so the first row is line 2.
            $state = $errors ? 'error' : (!$product ? 'new' : ($changes ? 'changed' : 'same'));
            $result[$errors ? 'errors' : $state]++;
            $result['rows'][] = ['line' => $i + 2, 'id' => $product ? (int)$product['id'] : null, 'sku' => $row['sku'], 'name' => $row['name'] ?? $product['name'] ?? '', 'state' => $state, 'changes' => $changes, 'errors' => $errors];
        }
        return $result;
    }

    /**
     * Turns the texts of one line into values for the database and checks them. Returns both the
     * values and the problems, so that the preview can show all of them.
     *
     * @param array<string, string>     $row        One line of the file: column => text
     * @param array<string, mixed>|null $product    Row from the products table, null for a new one
     * @param array<string, int>        $categories Name of the category => id
     * @param array<int|string, int>    $rates      Percentage => id of the tax rate
     * @return array{0: array<string, mixed>, 1: string[]} Values by table column, and what is wrong with them.
     */
    private function values(array $row, ?array $product, array $categories, array $rates): array
    {
        $values = $errors = [];
        foreach ($row as $column => $text) {
            // Numbers: some have to be whole, some may be empty.
            if (isset(self::NUMBERS[$column])) {
                [$whole, $optional] = self::NUMBERS[$column];
                // With options, the stock belongs to the combinations and can't be set here.
                if ($column === 'stock' && ($text === '' || !empty($product['has_variants']))) {
                    continue;
                }
                $number = $text === '' && $optional ? null : Csv::number($text);
                if (!($text === '' && $optional) && ($number === null || $number < 0 || $number > 9999999 || ($whole && floor($number) !== $number) || ($column === 'price_net' && $number < 0.01))) {
                    $errors[] = __('admin.import.bad_value', ['column' => $column, 'value' => $text]);
                    continue;
                }
                $values[$column === 'stock' ? 'stock_quantity' : self::COLUMNS[$column]] = $number === null ? null : ($whole ? (int)$number : round($number, ['content_amount' => 3, 'price_net' => 4][$column] ?? 2));
            } elseif ($column === 'category') {
                // A category by its name or address. "false" marks one that doesn't exist, see
                // below.
                $values['category_id'] = $text === '' ? null : ($categories[mb_strtolower($text)] ?? false);
            } elseif ($column === 'shops') {
                $shops = array_map('intval', preg_split('/\D+/', $text, -1, PREG_SPLIT_NO_EMPTY) ?: []);
                sort($shops);
                if (array_diff($shops, AdminShops::allowed(), array_map('intval', explode('|', (string)($product['shops'] ?? ''))))) {
                    $errors[] = __('admin.import.bad_value', ['column' => $column, 'value' => mb_substr($text, 0, 40)]);
                    continue;
                }
                $values['shops'] = implode('|', array_unique($shops));
            } elseif ($column === 'tax_rate') {
                // Several tax rates can have the same percentage. If it is the product's own one,
                // keep it.
                $number = Csv::number($text);
                $same = $product && $product['tax_rate'] !== null && $number !== null && abs((float)$product['tax_rate'] - $number) < 0.001;
                $values['tax_rate_id'] = $text === '' ? null : ($same ? (int)$product['tax_rate_id'] : ($rates[(string)$number] ?? false));
            } else {
                // Everything else is text, with a maximum length and sometimes only certain words
                // allowed.
                $limit = ['sku' => 64, 'name' => 200, 'short_description' => 500, 'description' => 20000][$column] ?? 20;
                $allowed = ['status' => ['active', 'draft', 'archived'], 'content_unit' => ['', ...array_keys(BasePrice::UNITS)]][$column] ?? null;
                if (mb_strlen($text) > $limit || (in_array($column, ['sku', 'name'], true) && $text === '') || ($allowed && !in_array($text, $allowed, true))) {
                    $errors[] = __('admin.import.bad_value', ['column' => $column, 'value' => mb_substr($text, 0, 40)]);
                    continue;
                }
                $values[self::COLUMNS[$column]] = $text === '' && $column === 'content_unit' ? null : $text;
            }
        }
        foreach (['category_id' => 'category', 'tax_rate_id' => 'tax_rate'] as $column => $name) {
            if (($values[$column] ?? null) === false) {
                $errors[] = __('admin.import.bad_value', ['column' => $name, 'value' => $row[$name]]);
            }
        }
        // A new product needs at least a name and a price.
        if (!$product && (!isset($values['name']) || !isset($values['price'])) && !$errors) {
            $errors[] = __('admin.import.new_needs');
        }
        return [$values, $errors];
    }

    /**
     * Imports every row without errors.
     *
     * @param string   $content Content of the CSV file
     * @param int|null $adminId Id of the admin who does it, null for the system itself
     * @return array{rows: array<int, array<string, mixed>>, new: int, changed: int, same: int, errors: int} The
     *     preview it is based on.
     */
    public function import(string $content, ?int $adminId): array
    {
        $writer = new ProductOptions($this->pdo);
        $this->pdo->beginTransaction();
        try {
            // Lock all products, then check the file again: something may have changed since the
            // preview.
            $this->pdo->query('SELECT id FROM products FOR UPDATE')->fetchAll(); // no sale in between
            $result = $this->preview($content);
            foreach ($result['rows'] as $row) {
                $set = array_map(fn ($change) => $change[1], $row['changes']);
                $shops = $set['shops'] ?? null; // in a table of its own
                unset($set['shops']);
                if (!in_array($row['state'], ['new', 'changed'], true)) {
                    continue;
                }
                // A new name also means a new address. The old one is remembered and leads to the
                // new one.
                if (isset($set['name'])) {
                    $set['slug'] = Product::freeSlug(Slugger::slug($set['name']), $row['id'], $this->pdo);
                    $renamed = $row['id'] ? $this->pdo->query('SELECT slug FROM products WHERE id = ' . (int)$row['id'])->fetchColumn() : $set['slug'];
                    if ($renamed !== $set['slug']) {
                        FormerAddress::remember('product', $renamed, $row['id'], $this->pdo);
                    }
                }
                if ($row['state'] === 'new') {
                    $set += ['status' => 'draft'];
                    $this->pdo->prepare('INSERT INTO products (' . implode(', ', array_keys($set)) . ') VALUES (' . implode(', ', array_fill(0, count($set), '?')) . ')')->execute(array_values($set));
                    $id = (int)$this->pdo->lastInsertId();
                } else {
                    $id = $row['id'];
                }
                if ($row['state'] === 'changed' && $set) {
                    $this->pdo->prepare('UPDATE products SET ' . implode(', ', array_map(fn ($c) => "$c = ?", array_keys($set))) . ' WHERE id = ?')->execute([...array_values($set), $id]);
                }
                // Every change of stock goes into the log.
                if ($shops !== null) {
                    AdminShops::offer('product', $id, explode('|', $shops));
                }
                if (isset($row['changes']['stock_quantity'])) {
                    $writer->logStock($id, null, $set['stock_quantity'] - (int)$row['changes']['stock_quantity'][0], $adminId);
                }
            }
            $this->pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }
}
