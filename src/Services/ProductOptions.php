<?php

namespace ShopRex\Services;

use ShopRex\Models\Product;

/**
 * A product's choices (e.g. size and colour), what each of them costs extra,
 * and the combinations of them with their stock, SKU and image.
 *
 * Both the product form and the command line describe them like this:
 *
 *   groups:   [{id, name, image, translations: {de: ...}, values: [{id, value, surcharge, translations: {de: ...}}]}]
 *   variants: [{values: [1, 0], stock, was, sku, image}]   values: one position per group
 *
 * An image is the id of a saved one, or "new:0" for the first file uploaded
 * with the same form, see withNewImages().
 *
 * Rows are kept wherever possible, and recognised by their id: renaming
 * "Red" must not touch its stock, and carts and orders refer to these ids.
 */
final class ProductOptions
{
    public const MAX_GROUPS = 2;
    public const MAX_VARIANTS = 1000;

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
     * What is saved, in the shape described above.
     *
     * @param int $productId Id of the product
     * @return array{groups: array<int, array<string, mixed>>, variants: array<int, array<string, mixed>>}
     */
    public function load(int $productId): array
    {
        // 1. Options and their values come from one query, a row for each value. $places remembers
        //    where each value has gone: number of the option, and place in it.
        $groups = $places = [];
        $rows = $this->run(
            'SELECT po.id, po.name, po.image_id, ov.id AS value_id, ov.value, ov.price_modifier FROM product_options po
             LEFT JOIN product_option_values ov ON ov.product_option_id = po.id
             WHERE po.product_id = ? ORDER BY po.sort_order, po.id, ov.sort_order, ov.id',
            [$productId]
        )->fetchAll();
        foreach ($rows as $row) {
            $groups[$row['id']] ??= ['id' => (int)$row['id'], 'name' => $row['name'], 'image' => $row['image_id'] !== null ? (int)$row['image_id'] : null, 'translations' => [], 'values' => []];
            if ($row['value_id'] !== null) {
                $places[$row['value_id']] = [array_search($row['id'], array_keys($groups)), count($groups[$row['id']]['values'])];
                $groups[$row['id']]['values'][] = ['id' => (int)$row['value_id'], 'value' => $row['value'], 'surcharge' => (float)$row['price_modifier'], 'translations' => []];
            }
        }
        // 2. Translations of the option names and of the values
        $names = $this->run('SELECT t.* FROM product_option_translations t JOIN product_options o ON o.id = t.product_option_id WHERE o.product_id = ?', [$productId]);
        foreach ($names as $row) {
            $groups[$row['product_option_id']]['translations'][$row['language']] = $row['name'];
        }
        $groups = array_values($groups);
        $texts = $this->run('SELECT t.* FROM product_option_value_translations t JOIN product_option_values v ON v.id = t.product_option_value_id JOIN product_options o ON o.id = v.product_option_id WHERE o.product_id = ?', [$productId]);
        foreach ($texts as $row) {
            [$group, $place] = $places[$row['product_option_value_id']];
            $groups[$group]['values'][$place]['translations'][$row['language']] = $row['value'];
        }

        // 3. Combinations. Their values are given by place and not by id, because a new value has
        //    no id yet.
        $variants = [];
        foreach ($this->variantRows($productId) as $row) {
            $chosen = [];
            foreach (explode(',', (string)$row['value_ids']) as $valueId) {
                if (isset($places[$valueId])) {
                    $chosen[$places[$valueId][0]] = $places[$valueId][1];
                }
            }
            ksort($chosen);
            // Skip a combination that lacks a value, e.g. after an interrupted change.
            if (count($chosen) === count($groups)) {
                $variants[] = ['values' => array_values($chosen), 'stock' => (int)$row['stock_quantity'], 'was' => (int)$row['stock_quantity'], 'sku' => (string)$row['sku'], 'image' => $row['image_id'] !== null ? (int)$row['image_id'] : null];
            }
        }
        return ['groups' => $groups, 'variants' => $variants];
    }

    /**
     * Reads what a form sent; whatever doesn't have the expected shape is left out.
     *
     * @param string $json The content of the hidden form field options_json
     * @return array{groups: array<int, array<string, mixed>>, variants: array<int, array<string, mixed>>}
     */
    public static function read(string $json): array
    {
        // Small helpers that turn whatever was sent into the expected type
        $data = json_decode($json, true);
        $text = fn ($value) => is_scalar($value) ? trim((string)$value) : '';
        $list = fn ($value) => is_array($value) ? $value : [];
        $id = fn ($value) => is_numeric($value) && $value > 0 ? (int)$value : null;
        // "new:0" stands for the first image that is uploaded with this form; it has no id yet.
        $image = fn ($value) => is_string($value) && preg_match('/^new:\d{1,3}$/', $value) ? $value : $id($value);
        $texts = fn ($value) => array_filter(array_map($text, $list($value)), fn ($t) => $t !== '');

        // The options with their values. -1 marks a surcharge that is not a number; problems()
        // reports it.
        $groups = [];
        foreach ($list($data['groups'] ?? null) as $group) {
            $values = [];
            foreach ($list($group['values'] ?? null) as $value) {
                $surcharge = str_replace(',', '.', $text($value['surcharge'] ?? ''));
                $values[] = ['id' => $id($value['id'] ?? null), 'value' => $text($value['value'] ?? ''), 'surcharge' => $surcharge === '' ? 0.0 : (is_numeric($surcharge) ? round((float)$surcharge, 2) : -1.0), 'translations' => $texts($value['translations'] ?? null)];
            }
            $groups[] = ['id' => $id($group['id'] ?? null), 'name' => $text($group['name'] ?? ''), 'image' => $image($group['image'] ?? null), 'translations' => $texts($group['translations'] ?? null), 'values' => $values];
        }
        // The combinations. "was" is the stock the form showed, see stockChange().
        $variants = [];
        foreach ($list($data['variants'] ?? null) as $variant) {
            $variants[] = [
                'values' => array_map(fn ($place) => is_numeric($place) ? (int)$place : -1, array_values($list($variant['values'] ?? null))),
                'stock' => max(0, min(99999999, (int)$text($variant['stock'] ?? ''))),
                'was' => is_numeric($variant['was'] ?? null) ? (int)$variant['was'] : null,
                'sku' => $text($variant['sku'] ?? ''),
                'image' => $image($variant['image'] ?? null),
            ];
        }
        return ['groups' => $groups, 'variants' => $variants];
    }

    /**
     * Checks options and combinations before saving, and returns a message for each problem. An
     * empty list means that save() may be called.
     *
     * @param array{groups: array<int, array<string, mixed>>, variants: array<int, array<string, mixed>>} $options
     *     Options and combinations, see the class description
     * @param int|null $productId Id of the product
     * @param string $productSku Article number of the product itself
     * @return string[] What keeps these options from being saved.
     */
    public function problems(array $options, ?int $productId, string $productSku): array
    {
        $errors = $names = [];
        // Every option multiplies the number of combinations: 3 sizes and 4 colours make 12.
        $combinations = 1;
        foreach ($options['groups'] as $group) {
            $texts = array_column($group['values'], 'value');
            $combinations *= max(1, count($texts));
            $names[] = $group['name'];
            if ($group['name'] === '' || !$texts || in_array('', $texts, true)) {
                $errors[] = __('admin.product_edit.option_incomplete');
            }
            if ($twice = self::twice($texts)) {
                $errors[] = __('admin.product_edit.option_twice', ['value' => $twice]);
            }
            foreach ($group['values'] as $value) {
                if ($value['surcharge'] < 0 || $value['surcharge'] > 99999999) {
                    $errors[] = __('admin.product_edit.bad_surcharge', ['value' => $value['value']]);
                }
            }
            // All texts of this option, translations included, must fit into their column.
            $lengths = array_map('mb_strlen', [$group['name'], ...$texts, ...array_values($group['translations']), ...array_merge(...array_map(fn ($v) => array_values($v['translations']), $group['values']))]);
            if (max($lengths) > 100) {
                $errors[] = __('admin.product_edit.option_too_long');
            }
        }
        if ($twice = self::twice($names)) {
            $errors[] = __('admin.product_edit.option_twice', ['value' => $twice]);
        }
        if (count($options['groups']) > self::MAX_GROUPS || $combinations > self::MAX_VARIANTS) {
            $errors[] = __('admin.product_edit.too_many_variants', ['n' => self::MAX_VARIANTS]);
        }

        // No SKU twice, neither in the form nor in the whole shop.
        $skus = array_filter(array_column($options['variants'], 'sku'), fn ($sku) => $sku !== '');
        if ($twice = self::twice([...$skus, $productSku])) {
            $errors[] = __('admin.product_edit.sku_taken', ['sku' => $twice]);
        }
        foreach ($skus as $sku) {
            if (mb_strlen($sku) > 64 || Product::skuIsTaken($sku, $productId, $this->pdo)) {
                $errors[] = __(mb_strlen($sku) > 64 ? 'validation.input_too_long' : 'admin.product_edit.sku_taken', ['sku' => $sku]);
            }
        }
        return array_values(array_unique($errors));
    }

    /**
     * The first text that appears twice ("Red" and "red" would look like a mistake to customers).
     *
     * @param string[] $texts The texts to compare
     * @return string|null
     */
    private static function twice(array $texts): ?string
    {
        $seen = [];
        foreach ($texts as $text) {
            $key = mb_strtolower($text);
            if ($text !== '' && isset($seen[$key])) {
                return $text;
            }
            $seen[$key] = true;
        }
        return null;
    }

    /**
     * Saves options without problems(). Call it in a transaction.
     *
     * @param int $productId Id of the product
     * @param array{groups: array<int, array<string, mixed>>, variants: array<int, array<string, mixed>>} $options
     *     Options and combinations, see the class description
     * @param int|null $adminId Id of the admin who does it, null for the system itself
     * @return void
     */
    public function save(int $productId, array $options, ?int $adminId): void
    {
        // Compare with what is saved. matched() finds out which option is which, even if the order
        // or a name has changed.
        $existing = array_column($this->load($productId)['groups'], null, 'id');
        $images = $this->imageIds($productId);
        // Save the options and their values; $from and $to are the smallest and the largest extra
        // charge altogether.
        $kept = $valueIds = [];
        $from = $to = 0.0;
        foreach (self::matched($options['groups'], $existing, 'name') as $position => $group) {
            $id = $group['id'];
            $columns = [$group['name'], self::known($group['image'] ?? null, $images), $position];
            if ($id !== null) {
                $this->run('UPDATE product_options SET name = ?, image_id = ?, sort_order = ? WHERE id = ?', [...$columns, $id]);
            } else {
                $this->run('INSERT INTO product_options (name, image_id, sort_order, product_id) VALUES (?, ?, ?, ?)', [...$columns, $productId]);
                $id = (int)$this->pdo->lastInsertId();
            }
            $kept[] = $id;
            $valueIds[$position] = $this->saveValues($id, $group['values'], array_column($existing[$id]['values'] ?? [], null, 'id'));
            $this->saveTranslations('product_option', 'name', $id, $group['translations']);
            $surcharges = array_column($group['values'], 'surcharge');
            $from += min($surcharges);
            $to += max($surcharges);
        }
        // Kept with the product, so that a list can show "from ..." without adding it up every
        // time.
        $this->run('UPDATE products SET surcharge_from = ?, surcharge_to = ? WHERE id = ?', [$from, $to, $productId]);

        // Variants first: deleting a value would take its place in them along.
        $this->saveVariants($productId, $valueIds, $options['variants'], $adminId);
        foreach ($valueIds as $position => $ids) {
            $marks = implode(',', array_fill(0, count($ids), '?'));
            $this->run("DELETE FROM product_option_values WHERE product_option_id = ? AND id NOT IN ($marks)", [$kept[$position], ...$ids]);
        }
        // Delete options that are no longer there.
        foreach (array_diff(array_keys($existing), $kept) as $id) {
            $this->run('DELETE FROM product_options WHERE id = ?', [$id]); // its values go with it (foreign key)
        }
    }

    /**
     * Links images uploaded together with the form, which only get their id
     * after the options are saved.
     *
     * @param int $productId Id of the product
     * @param array{groups: array<int, array<string, mixed>>, variants: array<int, array<string, mixed>>} $options
     *     As given to save()
     * @param array<int, int> $ids Number of the file => id of its image
     * @return void
     */
    public function withNewImages(int $productId, array $options, array $ids): void
    {
        $find = fn ($image) => is_string($image) ? $ids[(int)substr($image, 4)] ?? null : null;
        $saved = $this->load($productId)['groups'];
        foreach ($options['groups'] as $position => $group) {
            if ($image = $find($group['image'] ?? null)) {
                $this->run('UPDATE product_options SET image_id = ? WHERE id = ?', [$image, $saved[$position]['id']]);
            }
        }
        $variants = array_column($this->variantRows($productId), 'id', 'value_ids');
        foreach ($options['variants'] as $variant) {
            $chosen = array_map(fn ($place, $group) => $saved[$group]['values'][$place]['id'] ?? 0, $variant['values'], array_keys($variant['values']));
            sort($chosen);
            if (($image = $find($variant['image'])) && isset($variants[implode(',', $chosen)])) {
                $this->run('UPDATE product_variants SET image_id = ? WHERE id = ?', [$image, $variants[implode(',', $chosen)]]);
            }
        }
    }

    /**
     * The ids of all images of a product. Used to check that an option only gets an image of its
     * own product.
     *
     * @param int $productId Id of the product
     * @return int[] The images of a product
     */
    private function imageIds(int $productId): array
    {
        return array_map('intval', $this->run('SELECT id FROM product_images WHERE product_id = ?', [$productId])->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * The image's id, or null if it isn't one of these.
     *
     * @param int|string|null $image  Id of an image, as sent
     * @param int[]           $images Ids of the product's images
     * @return int|null
     */
    private static function known(int|string|null $image, array $images): ?int
    {
        return is_numeric($image) && in_array((int)$image, $images, true) ? (int)$image : null;
    }

    /**
     * Gives each row the id of the saved row it stands for: the one it names, else the one with the same text.
     *
     * @param array<int, array<string, mixed>> $rows     The rows that were sent
     * @param array<int, array<string, mixed>> $existing The rows that are saved
     * @param string                           $text     Name of the field with the text: "name" or "value"
     * @return array<int, array<string, mixed>>
     */
    private static function matched(array $rows, array $existing, string $text): array
    {
        foreach ($rows as &$row) {
            $row['id'] = isset($existing[$row['id'] ?? 0]) ? $row['id'] : null;
        }
        unset($row);
        $used = array_filter(array_column($rows, 'id'));
        foreach ($rows as &$row) {
            foreach ($row['id'] === null ? $existing : [] as $id => $old) {
                if (!in_array($id, $used, true) && $old[$text] === $row[$text]) {
                    $used[] = $row['id'] = $id;
                    break;
                }
            }
        }
        unset($row);
        return $rows;
    }

    /**
     * Saves the values of one option and returns their ids in the given order.
     *
     * @param int                              $optionId Id of the option
     * @param array<int, array<string, mixed>> $values   The values of the option
     * @param array<int, array<string, mixed>> $existing The values that are saved
     * @return int[] Their ids, in the given order
     */
    private function saveValues(int $optionId, array $values, array $existing): array
    {
        $ids = [];
        foreach (self::matched($values, $existing, 'value') as $place => $value) {
            $columns = [$value['value'], $value['surcharge'], $place];
            if ($value['id'] !== null) {
                $this->run('UPDATE product_option_values SET value = ?, price_modifier = ?, sort_order = ? WHERE id = ?', [...$columns, $value['id']]);
                $ids[] = $value['id'];
            } else {
                $this->run('INSERT INTO product_option_values (value, price_modifier, sort_order, product_option_id) VALUES (?, ?, ?, ?)', [...$columns, $optionId]);
                $ids[] = (int)$this->pdo->lastInsertId();
            }
            $this->saveTranslations('product_option_value', 'value', end($ids), $value['translations']);
        }
        return $ids;
    }

    /**
     * Replaces all translations of an option or value. $table and $column come
     * from the code, the texts from the form.
     *
     * @param string                $table  Name of the table
     * @param string                $column Name of the column
     * @param int                   $id     Id of the option or value
     * @param array<string, string> $texts  The texts, by language code
     * @return void
     */
    private function saveTranslations(string $table, string $column, int $id, array $texts): void
    {
        $this->run("DELETE FROM {$table}_translations WHERE {$table}_id = ?", [$id]);
        foreach (array_intersect_key($texts, I18n::availableLanguages()) as $language => $text) {
            $this->run("INSERT INTO {$table}_translations ({$table}_id, language, $column) VALUES (?, ?, ?)", [$id, $language, $text]);
        }
    }

    /**
     * The saved combinations; value_ids lists the ids of their values, e.g. "3,7".
     * $lock is "FOR UPDATE" when they are about to be changed.
     *
     * @param int    $productId Id of the product
     * @param string $lock      "FOR UPDATE" to keep others from changing them, or ""
     * @return array<int, array<string, mixed>>
     */
    private function variantRows(int $productId, string $lock = ''): array
    {
        return $this->run(
            "SELECT pv.id, pv.stock_quantity, pv.sku, pv.image_id, GROUP_CONCAT(pvv.product_option_value_id ORDER BY pvv.product_option_value_id) AS value_ids
             FROM product_variants pv LEFT JOIN product_variant_values pvv ON pvv.product_variant_id = pv.id
             WHERE pv.product_id = ? GROUP BY pv.id ORDER BY MIN(pv.sort_order), pv.id $lock",
            [$productId]
        )->fetchAll();
    }

    /**
     * Brings the combinations in line with the options: new ones are added, existing ones changed,
     * and those no longer possible are deleted.
     *
     * @param int                              $productId Id of the product
     * @param array<int, int[]>                $valueIds  Ids of the values per group
     * @param array<int, array<string, mixed>> $variants  The combinations with stock and article number
     * @param int|null                         $adminId   Id of the admin who does it, null for the system itself
     * @return void
     */
    private function saveVariants(int $productId, array $valueIds, array $variants, ?int $adminId): void
    {
        // Lock the present combinations, so that nobody sells one in between.
        $rows = $this->variantRows($productId, 'FOR UPDATE');
        $existing = array_column($rows, null, 'value_ids');
        $images = $this->imageIds($productId);
        // What the form says about each combination, by its places, e.g. "0-2"
        $given = [];
        foreach ($variants as $variant) {
            $given[implode('-', $variant['values'])] ??= $variant;
        }
        // So that two variants can swap their SKUs
        $this->run('UPDATE product_variants SET sku = NULL WHERE product_id = ?', [$productId]);

        // Build every combination: take each start found so far and add each value of the next
        // option.
        $combinations = $valueIds ? [[]] : [];
        foreach ($valueIds as $ids) {
            $next = [];
            foreach ($combinations as $combination) {
                foreach (array_keys($ids) as $place) {
                    $next[] = [...$combination, $place];
                }
            }
            $combinations = $next;
        }
        $kept = [];
        // Save one after the other. The sorted ids of its values show whether a combination existed
        // before.
        foreach ($combinations as $position => $places) {
            $ids = array_map(fn ($place, $group) => $valueIds[$group][$place], $places, array_keys($places));
            sort($ids);
            $old = $existing[implode(',', $ids)] ?? null;
            // Nothing said about it (e.g. a page without JavaScript): leave it as it is
            $new = $given[implode('-', $places)] ?? ['stock' => (int)($old['stock_quantity'] ?? 0), 'was' => null, 'sku' => (string)($old['sku'] ?? ''), 'image' => $old['image_id'] ?? null];
            $columns = [$new['sku'] !== '' ? $new['sku'] : null, self::known($new['image'], $images), $position];
            if ($old) {
                // Stock is changed by the difference, so that a sale made while the form was open
                // still counts.
                $id = (int)$old['id'];
                $change = self::stockChange($new['stock'], $new['was'], (int)$old['stock_quantity']);
                $this->run('UPDATE product_variants SET sku = ?, image_id = ?, sort_order = ?, stock_quantity = stock_quantity + ? WHERE id = ?', [...$columns, $change, $id]);
            } else {
                $change = $new['stock'];
                $this->run('INSERT INTO product_variants (sku, image_id, sort_order, stock_quantity, product_id) VALUES (?, ?, ?, ?, ?)', [...$columns, $change, $productId]);
                $id = (int)$this->pdo->lastInsertId();
                foreach ($ids as $valueId) {
                    $this->run('INSERT INTO product_variant_values (product_variant_id, product_option_value_id) VALUES (?, ?)', [$id, $valueId]);
                }
            }
            $kept[] = $id;
            $this->logStock($productId, $id, $change, $adminId);
        }
        // Delete what is no longer possible and write its stock to the log as taken out.
        foreach ($rows as $row) {
            if (!in_array((int)$row['id'], $kept, true)) {
                $this->logStock($productId, null, -(int)$row['stock_quantity'], $adminId);
                $this->run('DELETE FROM product_variants WHERE id = ?', [$row['id']]);
            }
        }
    }

    /**
     * What to add to the current stock. A sale since the form was opened
     * ($was: the number it showed) is not undone; without $was, the entered
     * number counts. Stock never drops below zero.
     *
     * @param int      $entered Number typed in
     * @param int|null $was     Number the form showed when it was opened, null for a new combination
     * @param int      $current What is saved at the moment
     * @return int
     */
    public static function stockChange(int $entered, ?int $was, int $current): int
    {
        return max(-$current, $entered - ($was ?? $current));
    }

    /**
     * Every change of stock leaves a trace in Admin -> Inventory, also one made in the product form.
     *
     * @param int      $productId Id of the product
     * @param int|null $variantId Id of the combination, null for the product itself
     * @param int      $change    How many more or, with a minus, fewer
     * @param int|null $adminId   Id of the admin who does it, null for the system itself
     * @return void
     */
    public function logStock(int $productId, ?int $variantId, int $change, ?int $adminId): void
    {
        if ($change !== 0) {
            $this->run(
                'INSERT INTO inventory_log (product_id, product_variant_id, change_qty, reason, reference, created_by) VALUES (?, ?, ?, "adjustment", "product form", ?)',
                [$productId, $variantId, $change, $adminId]
            );
        }
    }

    /**
     * Prepares and runs a query. The values are sent separately, so none of them
     * can change what the SQL means (SQL injection).
     *
     * @param string            $sql    SQL with ? in place of the values
     * @param array<int, mixed> $params Values for the ? in $sql, in the same order
     * @return \PDOStatement
     */
    private function run(string $sql, array $params): \PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }
}
