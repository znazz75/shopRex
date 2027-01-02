<?php

namespace ShopRex\Core\Auth;

use ShopRex\Core\Database;
use ShopRex\Core\Shop;

/**
 * Which shops the signed-in member of staff sees in the back office.
 *
 * Two things decide that: the account (Admin -> Admin Accounts can limit managers and customer
 * service to certain shops) and the choice at the top of every page ("All shops" or one of them).
 * Lists show the shops in ids(); pages that belong to a single shop, such as its settings, use
 * the current shop, which start() sets.
 */
final class AdminShops
{
    /** Where the shop of a record in the address is found: section of the back office => query with one "?" for its id. */
    private const RECORDS = [
        'orders'           => 'SELECT shop_id FROM orders WHERE id = ?',
        'customers'        => 'SELECT shop_id FROM customers WHERE id = ?',
        'quotes'           => 'SELECT shop_id FROM quotes WHERE id = ?',
        'reviews'          => 'SELECT shop_id FROM product_reviews WHERE id = ?',
        'contact-messages' => 'SELECT shop_id FROM contact_messages WHERE id = ?',
        'withdrawals'      => 'SELECT o.shop_id FROM withdrawal_requests w JOIN orders o ON o.id = w.order_id WHERE w.id = ?',
        'rma-tickets'      => 'SELECT o.shop_id FROM rma_tickets t JOIN orders o ON o.id = t.order_id WHERE t.id = ?',
        'products'         => 'SELECT shop_id FROM product_shops WHERE product_id = ?',
        'license-keys'     => 'SELECT shop_id FROM product_shops WHERE product_id = ?',
        'images'           => 'SELECT s.shop_id FROM product_shops s JOIN product_images i ON i.product_id = s.product_id WHERE i.id = ?',
    ];

    /** Pages about exactly one shop. There "All shops" can't be chosen. */
    private const SINGLE = ['settings', 'pages', 'menus', 'newsletter', 'legal-documents', 'email-templates', 'shipping', 'markets', 'maintenance', 'coupons', 'terms'];

    /** Sections whose records can be offered in several shops, or in none. */
    private const SHARED = ['products', 'license-keys', 'images'];

    /**
     * The shops the account may work for, whatever is chosen at the top.
     *
     * @return list<int> Ids
     */
    public static function allowed(): array
    {
        $all = array_map('intval', array_keys(Shop::all()));
        if (self::seesAll()) {
            return $all;
        }
        $admin = AdminAuth::current();
        if (!$admin) {
            return [];
        }
        $stmt = Database::getConnection()->prepare('SELECT shop_id FROM admin_user_shops WHERE admin_id = ?');
        $stmt->execute([$admin['id']]);
        return array_values(array_intersect($all, array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN))));
    }

    /**
     * Whether the account works for every shop. Only then may it change what all shops share.
     *
     * @return bool
     */
    public static function seesAll(): bool
    {
        $admin = AdminAuth::current();
        return $admin !== null && ($admin['role'] === 'super_admin' || !empty($admin['all_shops']));
    }

    /**
     * Whether the account may work for this shop.
     *
     * @param int $shopId Id of the shop
     * @return bool
     */
    public static function may(int $shopId): bool
    {
        return in_array($shopId, self::allowed(), true);
    }

    /**
     * The shop chosen at the top, null for "All shops".
     *
     * @return int|null
     */
    public static function chosen(): ?int
    {
        $chosen = $_SESSION['admin_shop'] ?? null;
        return $chosen !== null && self::may((int)$chosen) ? (int)$chosen : null;
    }

    /**
     * The shops whose records a list shows.
     *
     * @return list<int> Ids
     */
    public static function ids(): array
    {
        $chosen = self::chosen();
        return $chosen !== null ? [$chosen] : self::allowed();
    }

    /**
     * Condition for a WHERE: only records of the shops in ids().
     *
     * @param string $column Column with the id of the shop
     * @return string
     */
    public static function sql(string $column = 'shop_id'): string
    {
        return $column . ' IN (' . (implode(',', self::ids()) ?: '0') . ')';
    }

    /**
     * Condition for a WHERE: only products that are offered in one of the shops in ids(). Somebody
     * who works for all shops also sees products that aren't offered anywhere yet.
     *
     * @param string $id Column with the id of the product
     * @return string
     */
    public static function productSql(string $id = 'p.id'): string
    {
        return self::offeredSql('product_shops', 'product_id', $id);
    }

    /**
     * The same as productSql() for categories.
     *
     * @param string $id Column with the id of the category
     * @return string
     */
    public static function categorySql(string $id = 'c.id'): string
    {
        return self::offeredSql('category_shops', 'category_id', $id);
    }

    /**
     * The condition behind productSql() and categorySql().
     *
     * @param string $table Table that says which shop offers what
     * @param string $key Its column with the id of the product or category
     * @param string $id Column of the query with that id
     * @return string
     */
    private static function offeredSql(string $table, string $key, string $id): string
    {
        if (self::chosen() === null && self::seesAll()) {
            return '1';
        }
        return "EXISTS (SELECT 1 FROM $table in_shop WHERE in_shop.$key = $id AND " . self::sql('in_shop.shop_id') . ')';
    }

    /**
     * Whether the account may change this product or category: at least one of its shops offers it.
     *
     * @param string $what "product" or "category"
     * @param int    $id   Its id
     * @return bool
     */
    public static function mayEdit(string $what, int $id): bool
    {
        return self::seesAll() || (bool)array_intersect(self::offeredIn($what, $id), self::allowed());
    }

    /**
     * Whether the account may delete a product or category: only if it works for every shop that
     * offers it, because it would be gone there as well.
     *
     * @param 'product'|'category' $what Kind of record
     * @param int $id Its id
     * @return bool
     */
    public static function mayDelete(string $what, int $id): bool
    {
        $stmt = Database::getConnection()->prepare("SELECT shop_id FROM {$what}_shops WHERE {$what}_id = ?");
        $stmt->execute([$id]);
        $shops = array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
        return self::seesAll() || ($shops && !array_diff($shops, self::allowed()));
    }

    /**
     * The shops a product or category is offered in.
     *
     * @param 'product'|'category' $what Kind of record
     * @param int $id Its id
     * @return list<int> Ids
     */
    public static function offeredIn(string $what, int $id): array
    {
        $stmt = Database::getConnection()->prepare("SELECT shop_id FROM {$what}_shops WHERE {$what}_id = ?");
        $stmt->execute([$id]);
        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * Saves in which shops a product or category is offered. Shops the account doesn't work for stay
     * as they are, so nobody takes a product out of a shop without seeing it.
     *
     * @param 'product'|'category' $what Kind of record
     * @param list<int|string> $shops Ids that were ticked
     * @param int $id Its id
     * @return void
     */
    public static function offer(string $what, int $id, array $shops): void
    {
        $pdo = Database::getConnection();
        $wanted = array_intersect(self::allowed(), array_map('intval', $shops));
        $now = self::offeredIn($what, $id);
        $add = $pdo->prepare("INSERT IGNORE INTO {$what}_shops ({$what}_id, shop_id) VALUES (?, ?)");
        foreach (array_diff($wanted, $now) as $shop) {
            $add->execute([$id, $shop]);
        }
        $remove = $pdo->prepare("DELETE FROM {$what}_shops WHERE {$what}_id = ? AND shop_id = ?");
        foreach (array_diff(array_intersect($now, self::allowed()), $wanted) as $shop) {
            $remove->execute([$id, $shop]);
        }
    }

    /**
     * Whether a page of the back office is about the current shop only.
     *
     * @param string $path Path of the page, e.g. "/admin/menus"
     * @return bool
     */
    public static function isSingle(string $path): bool
    {
        return in_array(explode('/', $path)[2] ?? '', self::SINGLE, true) || $path === '/admin/orders/create';
    }

    /**
     * Takes over a choice from the address (?shop=2 or ?shop=all) and sets the current shop: the
     * chosen one, otherwise the main shop or the first the account works for.
     *
     * @return void
     */
    public static function start(): void
    {
        if (!AdminAuth::current()) {
            return;
        }
        $wanted = $_GET['shop'] ?? null;
        if ($wanted === 'all') {
            unset($_SESSION['admin_shop']);
        } elseif (is_string($wanted) && ctype_digit($wanted) && self::may((int)$wanted)) {
            $_SESSION['admin_shop'] = (int)$wanted;
        }
        $ids = self::ids();
        // A form says which shop it was opened for, see csrfField().
        $form = $_SERVER['REQUEST_METHOD'] === 'POST' ? (int)(is_scalar($_POST['admin_shop'] ?? null) ? $_POST['admin_shop'] : 0) : 0;
        if ($ids) {
            Shop::use($form && self::may($form) ? $form : $ids[0]);
        }
    }

    /**
     * Checks the record in the address before its page opens, and makes its shop the current one.
     * The router calls this for every page of the back office, so no page can forget it.
     *
     * @param string $pattern Pattern of the route, e.g. /admin/orders/{id}
     * @param array<string, string> $params What the address has in place of the names in the pattern
     * @return bool False if the record belongs to a shop the account doesn't work for
     */
    public static function open(string $pattern, array $params): bool
    {
        $section = explode('/', $pattern)[2] ?? '';
        if (!isset(self::RECORDS[$section], $params['id'])) {
            return true;
        }
        $stmt = Database::getConnection()->prepare(self::RECORDS[$section]);
        $stmt->execute([$params['id']]);
        $shops = array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
        if (!$shops) {
            return self::seesAll() || !in_array($section, self::SHARED, true);
        }
        $open = array_values(array_intersect($shops, self::allowed()));
        if (!$open) {
            return false;
        }
        Shop::use(in_array(Shop::id(), $open, true) ? Shop::id() : $open[0]);
        return true;
    }
}
