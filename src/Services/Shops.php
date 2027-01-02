<?php

namespace ShopRex\Services;

use ShopRex\Core\Shop;

/**
 * Adds, changes and deletes shops (Admin -> Shops). Core\Shop is the part that finds out which one a
 * request is for.
 */
final class Shops
{
    /** Tables with rows nobody may lose: a shop that has any of them can only be switched off. */
    private const KEEP = ['orders', 'customers', 'quotes', 'contact_messages', 'newsletter_subscribers'];

    /** Tables with what a shop consists of, in the order in which it can be deleted. */
    private const OWN = ['menu_items', 'pages', 'email_templates', 'shipping_methods', 'coupons', 'newsletters', 'legal_documents', 'terms_versions', 'product_reviews', 'settings'];

    /** What belongs to a copied row: table => [its table with details, column with the id] */
    private const DETAILS = [
        'menu_items' => [['menu_item_translations', 'menu_item_id']],
        'shipping_methods' => [['shipping_method_translations', 'shipping_method_id'], ['shipping_weight_tiers', 'shipping_method_id'], ['shipping_method_countries', 'shipping_method_id']],
    ];

    /**
     * Gets the database connection.
     *
     * @param \PDO $pdo Connection to the database
     */
    public function __construct(private readonly \PDO $pdo)
    {
    }

    /**
     * Checks what was typed in for a shop.
     *
     * @param int|null $id   Id of the shop, null for a new one
     * @param string   $name Its name in the back office
     * @param string   $url  Its address
     * @return array<string, string> Messages by field, empty if everything is right
     */
    public function errors(?int $id, string $name, string $url): array
    {
        $errors = [];
        $clean = Shop::cleanUrl($url);
        if ($name === '' || mb_strlen($name) > 100) {
            $errors['name'] = __('admin.shops.name_required');
        }
        if ($clean === null || strlen($clean) > 190) {
            $errors['url'] = __('admin.shops.url_invalid');
        }
        foreach (Shop::all() as $shop) {
            if ((int)$shop['id'] === $id) {
                continue;
            }
            if (mb_strtolower($shop['name']) === mb_strtolower($name)) {
                $errors['name'] = __('admin.shops.name_taken');
            }
            // http and https are the same address: one leads to the other
            if ($clean !== null && preg_replace('~^https?://~', '', $shop['url']) === preg_replace('~^https?://~', '', $clean)) {
                $errors['url'] = __('admin.shops.url_taken');
            }
        }
        return $errors;
    }

    /**
     * Adds a shop that starts as a copy of another one: its settings, pages, menus, emails and
     * shipping methods. Customers, orders and everything else begin empty.
     *
     * @param string $name      Its name in the back office, also the name customers see at first
     * @param string $url       Its address, checked by errors()
     * @param int    $from      Id of the shop to copy
     * @param bool   $withRange Whether it offers the same products and categories from the start
     * @return int Id of the new shop
     */
    public function create(string $name, string $url, int $from, bool $withRange): int
    {
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('INSERT INTO shops (name, url) VALUES (?, ?)')->execute([$name, Shop::cleanUrl($url)]);
            $id = (int)$this->pdo->lastInsertId();
            $this->pdo->prepare('INSERT INTO settings (shop_id, setting_key, setting_value) SELECT ?, setting_key, setting_value FROM settings WHERE shop_id = ?')->execute([$id, $from]);
            $this->pdo->prepare("INSERT INTO settings (shop_id, setting_key, setting_value) VALUES (?, 'shop_name', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)")->execute([$id, $name]);
            // Files belong to one shop only, or deleting one would take it away from the other.
            $this->pdo->prepare("DELETE FROM settings WHERE shop_id = ? AND setting_key = 'favicon_path'")->execute([$id]);
            foreach (['pages', 'email_templates', 'shipping_methods'] as $table) {
                $this->copy($table, 'shop_id = ?', $from, $id);
            }
            // A link to a category leads nowhere in a shop without categories.
            $this->copy('menu_items', 'shop_id = ?' . ($withRange ? '' : " AND link_type <> 'category'"), $from, $id);
            if ($withRange) {
                $this->pdo->prepare('INSERT INTO category_shops (category_id, shop_id) SELECT category_id, ? FROM category_shops WHERE shop_id = ?')->execute([$id, $from]);
                $this->pdo->prepare('INSERT INTO product_shops (product_id, shop_id) SELECT product_id, ? FROM product_shops WHERE shop_id = ?')->execute([$id, $from]);
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
        Shop::forget();
        return $id;
    }

    /**
     * Copies rows of one shop to another, with their translations and other details.
     *
     * @param string $table Name of the table
     * @param string $where Condition with one "?" for the id of the shop
     * @param int    $from  Id of the shop that has the rows
     * @param int    $to    Id of the shop that gets a copy
     * @return void
     */
    private function copy(string $table, string $where, int $from, int $to): void
    {
        $stmt = $this->pdo->prepare("SELECT * FROM $table WHERE $where ORDER BY id");
        $stmt->execute([$from]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        $newIds = [];
        foreach ($rows as $row) {
            $old = $row['id'];
            unset($row['id']);
            $newIds[$old] = $this->insert($table, ['shop_id' => $to] + $row);
            foreach (self::DETAILS[$table] ?? [] as [$details, $column]) {
                $stmt = $this->pdo->prepare("SELECT * FROM $details WHERE $column = ?");
                $stmt->execute([$old]);
                foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $detail) {
                    unset($detail['id']);
                    $this->insert($details, [$column => $newIds[$old]] + $detail);
                }
            }
        }
        // Entries of a menu can be below others, whose ids are new, too.
        if ($table === 'menu_items') {
            $move = $this->pdo->prepare('UPDATE menu_items SET parent_id = ? WHERE id = ?');
            foreach ($rows as $row) {
                $move->execute([$newIds[$row['parent_id'] ?? 0] ?? null, $newIds[$row['id']]]);
            }
        }
    }

    /**
     * Writes one row. The names of table and columns come from the database, never from a form.
     *
     * @param string               $table Name of the table
     * @param array<string, mixed> $row   Values by column
     * @return int Its id
     */
    private function insert(string $table, array $row): int
    {
        $this->pdo->prepare("INSERT INTO $table (" . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
        return (int)$this->pdo->lastInsertId();
    }

    /**
     * Changes a shop.
     *
     * @param int    $id       Id of the shop
     * @param string $name     Its name in the back office
     * @param string $url      Its address, checked by errors()
     * @param bool   $isActive Whether visitors can open it. The main shop always stays on.
     * @param bool   $isMain   Whether it becomes the main shop, whose address leads to the back office
     * @return void
     */
    public function update(int $id, string $name, string $url, bool $isActive, bool $isMain): void
    {
        $wasMain = (int)Shop::main()['id'] === $id;
        $this->pdo->prepare('UPDATE shops SET name = ?, url = ?, is_active = ? WHERE id = ?')->execute([$name, Shop::cleanUrl($url), $isActive || $isMain || $wasMain ? 1 : 0, $id]);
        if ($isMain && !$wasMain) {
            $this->pdo->prepare('UPDATE shops SET is_main = (id = ?)')->execute([$id]);
        }
        Shop::forget();
    }

    /**
     * Whether a shop can be deleted: not the main shop, and not one that customers have used.
     *
     * @param int $id Id of the shop
     * @return bool
     */
    public function mayDelete(int $id): bool
    {
        if ((int)Shop::main()['id'] === $id) {
            return false;
        }
        foreach (self::KEEP as $table) {
            if ($this->pdo->query("SELECT 1 FROM $table WHERE shop_id = $id LIMIT 1")->fetchColumn()) {
                return false;
            }
        }
        return true;
    }

    /**
     * Deletes a shop with its settings, pages and menus. Products and categories stay, they belong
     * to all shops.
     *
     * @param int $id Id of the shop, for which mayDelete() is true
     * @return void
     */
    public function delete(int $id): void
    {
        $files = Shop::during($id, fn () => [
            [dirname(__DIR__, 2) . '/uploads/branding/', (string)getSetting('favicon_path', '')],
            ...array_merge(...array_map(
                fn ($row) => [[dirname(__DIR__, 2) . '/storage/legal_documents/', (string)$row['file_path']], [dirname(__DIR__, 2) . '/storage/legal_documents/', (string)$row['generated_pdf_path']]],
                $this->pdo->query("SELECT file_path, generated_pdf_path FROM legal_documents WHERE shop_id = $id")->fetchAll()
            )),
        ]);
        $this->pdo->beginTransaction();
        try {
            // Entries below others first have to lose their place, or the order of deleting matters.
            $this->pdo->exec("UPDATE menu_items SET parent_id = NULL WHERE shop_id = $id");
            foreach (self::OWN as $table) {
                $this->pdo->exec("DELETE FROM $table WHERE shop_id = $id");
            }
            $this->pdo->exec("UPDATE email_log SET shop_id = NULL WHERE shop_id = $id");
            $this->pdo->exec("DELETE FROM shops WHERE id = $id AND is_main = 0");
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
        Shop::forget();
        foreach ($files as [$folder, $file]) {
            if ($file !== '' && is_file($folder . basename($file))) {
                unlink($folder . basename($file));
            }
        }
    }
}
