<?php

namespace ShopRex\Services;

/**
 * Saves a product's options, their values and the stock per combination.
 *
 * Existing rows are updated instead of being deleted and created again:
 * orders, open carts and the inventory log refer to their ids. With new ids
 * a cancelled order couldn't return its goods to the right stock, and every
 * cart holding the product would break whenever an admin saves it.
 */
final class ProductOptionsWriter
{
    public function __construct(private readonly \PDO $pdo)
    {
    }

    /**
     * @param array<int, array{name: string, values: string[], translations: array<string, array{name: string, values: string[]}>}> $groups
     * @param array<int, array{combo: string[], stock: int, was: ?int}> $variants combo = one value per group, in the groups' order
     */
    public function save(int $productId, array $groups, array $variants, int $defaultStock, ?int $adminId): void
    {
        $existing = $this->existingGroups($productId);
        $postedNames = array_column($groups, 'name');
        $keptOptions = [];
        $valueIds = [];

        foreach ($groups as $position => $group) {
            // Found by name; a group at the same place whose name appears
            // nowhere any more has been renamed.
            $optionId = null;
            foreach ($existing as $id => $old) {
                if (!in_array($id, $keptOptions, true) && $old['name'] === $group['name']) {
                    $optionId = $id;
                    break;
                }
            }
            $samePlace = array_keys($existing)[$position] ?? null;
            if ($optionId === null && $samePlace !== null && !in_array($samePlace, $keptOptions, true) && !in_array($existing[$samePlace]['name'], $postedNames, true)) {
                $optionId = $samePlace;
            }
            if ($optionId !== null) {
                $this->run('UPDATE product_options SET name = ?, sort_order = ? WHERE id = ?', [$group['name'], $position, $optionId]);
            } else {
                $this->run('INSERT INTO product_options (product_id, name, sort_order) VALUES (?, ?, ?)', [$productId, $group['name'], $position]);
                $optionId = (int)$this->pdo->lastInsertId();
            }
            $keptOptions[] = $optionId;
            $valueIds[$position] = $this->saveValues($optionId, $group['values'], $existing[$optionId]['values'] ?? [], $defaultStock);
            $this->saveTranslations($optionId, array_values($valueIds[$position]), $group['translations']);
        }

        // Variants first: deleting a value would take its place in them along.
        $this->saveVariants($productId, $valueIds, $variants, $adminId);
        foreach (array_diff(array_keys($existing), $keptOptions) as $id) {
            $this->run('DELETE FROM product_options WHERE id = ?', [$id]); // its values go with it (foreign key)
        }
    }

    /** @return array<int, array{name: string, values: array<string, int>}> */
    private function existingGroups(int $productId): array
    {
        $groups = [];
        $rows = $this->run(
            'SELECT po.id, po.name, ov.id AS value_id, ov.value FROM product_options po
             LEFT JOIN product_option_values ov ON ov.product_option_id = po.id
             WHERE po.product_id = ? ORDER BY po.sort_order, po.id, ov.sort_order, ov.id',
            [$productId]
        )->fetchAll();
        foreach ($rows as $row) {
            $groups[(int)$row['id']] ??= ['name' => $row['name'], 'values' => []];
            if ($row['value_id'] !== null) {
                $groups[(int)$row['id']]['values'][$row['value']] ??= (int)$row['value_id'];
            }
        }
        return $groups;
    }

    /** @return array<string, int> value => id, in the given order */
    private function saveValues(int $optionId, array $values, array $existing, int $defaultStock): array
    {
        $ids = [];
        foreach ($values as $value) {
            if (isset($ids[$value])) {
                continue; // typed twice
            }
            if (isset($existing[$value])) {
                $ids[$value] = $existing[$value];
                $this->run('UPDATE product_option_values SET sort_order = ? WHERE id = ?', [count($ids) - 1, $ids[$value]]);
            } else {
                $this->run('INSERT INTO product_option_values (product_option_id, value, stock_quantity, sort_order) VALUES (?, ?, ?, ?)', [$optionId, $value, $defaultStock, count($ids)]);
                $ids[$value] = (int)$this->pdo->lastInsertId();
            }
        }
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $this->run("DELETE FROM product_option_values WHERE product_option_id = ? AND id NOT IN ($marks)", [$optionId, ...array_values($ids)]);
        return $ids;
    }

    /** @param int[] $valueIds */
    private function saveTranslations(int $optionId, array $valueIds, array $translations): void
    {
        foreach ($translations as $language => $texts) {
            $this->run('DELETE FROM product_option_translations WHERE product_option_id = ? AND language = ?', [$optionId, $language]);
            if ($texts['name'] !== '') {
                $this->run('INSERT INTO product_option_translations (product_option_id, language, name) VALUES (?, ?, ?)', [$optionId, $language, $texts['name']]);
            }
            foreach ($valueIds as $i => $valueId) {
                $this->run('DELETE FROM product_option_value_translations WHERE product_option_value_id = ? AND language = ?', [$valueId, $language]);
                if (($texts['values'][$i] ?? '') !== '') {
                    $this->run('INSERT INTO product_option_value_translations (product_option_value_id, language, value) VALUES (?, ?, ?)', [$valueId, $language, $texts['values'][$i]]);
                }
            }
        }
    }

    private function saveVariants(int $productId, array $valueIds, array $variants, ?int $adminId): void
    {
        $existing = [];
        $rows = $this->run(
            'SELECT pv.id, pv.stock_quantity, GROUP_CONCAT(pvv.product_option_value_id ORDER BY pvv.product_option_value_id) AS value_ids
             FROM product_variants pv LEFT JOIN product_variant_values pvv ON pvv.product_variant_id = pv.id
             WHERE pv.product_id = ? GROUP BY pv.id FOR UPDATE',
            [$productId]
        )->fetchAll();
        foreach ($rows as $row) {
            $existing[(string)$row['value_ids']] ??= $row;
        }

        $kept = [];
        foreach ($variants as $position => $variant) {
            $ids = [];
            foreach ($variant['combo'] as $group => $value) {
                $ids[] = $valueIds[$group][$value] ?? null;
            }
            // Skips combinations left over from values that were just changed.
            if (!$ids || count($ids) !== count($valueIds) || in_array(null, $ids, true)) {
                continue;
            }
            sort($ids);
            $key = implode(',', $ids);
            if (isset($kept[$key])) {
                continue;
            }
            $old = $existing[$key] ?? null;
            if ($old) {
                $kept[$key] = (int)$old['id'];
                $change = self::stockChange($variant['stock'], $variant['was'], (int)$old['stock_quantity']);
                $this->run('UPDATE product_variants SET stock_quantity = stock_quantity + ?, sort_order = ? WHERE id = ?', [$change, $position, $kept[$key]]);
            } else {
                $change = $variant['stock'];
                $this->run('INSERT INTO product_variants (product_id, stock_quantity, sort_order) VALUES (?, ?, ?)', [$productId, $change, $position]);
                $kept[$key] = (int)$this->pdo->lastInsertId();
                foreach ($ids as $id) {
                    $this->run('INSERT INTO product_variant_values (product_variant_id, product_option_value_id) VALUES (?, ?)', [$kept[$key], $id]);
                }
            }
            $this->logStock($productId, $kept[$key], $change, $adminId);
        }
        foreach ($rows as $row) {
            if (!in_array((int)$row['id'], $kept, true)) {
                $this->run('DELETE FROM product_variants WHERE id = ?', [$row['id']]);
            }
        }
    }

    /**
     * How much the form changes a stock figure. $was is what the form showed
     * when it was opened: if somebody bought two pieces since then, saving
     * the untouched number must not bring them back.
     */
    public static function stockChange(int $entered, ?int $was, int $current): int
    {
        return max(-$current, $entered - ($was ?? $current));
    }

    /** Every change of stock leaves a trace in Admin -> Inventory, also one made in the product form. */
    public function logStock(int $productId, ?int $variantId, int $change, ?int $adminId): void
    {
        if ($change !== 0) {
            $this->run(
                'INSERT INTO inventory_log (product_id, product_variant_id, change_qty, reason, reference, created_by) VALUES (?, ?, ?, "adjustment", "product form", ?)',
                [$productId, $variantId, $change, $adminId]
            );
        }
    }

    private function run(string $sql, array $params): \PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }
}
