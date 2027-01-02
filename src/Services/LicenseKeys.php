<?php

namespace ShopRex\Services;

use ShopRex\Core\Auth\AdminAuth;
use ShopRex\Core\Auth\AdminShops;
use ShopRex\Support\DbLock;

/**
 * License keys for digital products, e.g. serial numbers of programs. Where they come from is up
 * to the product:
 * - "pool": a stock of keys that the shop has entered beforehand
 * - "manual": staff make one for each order, with a program of their own, and enter it there. The
 *   customer can download the files at once and gets the key later
 * - "generated": the shop makes up a new one for each piece sold
 *
 * Keys are given out when the downloads of an order are released, see Downloads::release(): that
 * is as soon as it is paid. A key that was given out once is never sold again, not even if the
 * order is cancelled, since nobody can take it back.
 */
final class LicenseKeys
{
    public const MODES = ['none', 'pool', 'manual', 'generated'];
    /** For generated keys. Without letters and digits that are easily confused, like O and 0. */
    private const CHARACTERS = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /**
     * Stores what it is given, for the functions below.
     *
     * @param \PDO $pdo Connection to the database
     */
    public function __construct(private readonly \PDO $pdo)
    {
    }

    /**
     * SQL for how many keys of a product can still be sold: those nobody has, minus those that
     * belong to orders which aren't paid yet.
     *
     * @param string $productId SQL for the id of the product, e.g. "p.id"
     * @return string
     */
    public static function availableSql(string $productId): string
    {
        return "GREATEST(0, CAST((SELECT COUNT(*) FROM product_license_keys lk WHERE lk.product_id = $productId AND lk.assigned_at IS NULL) AS SIGNED)"
            . " - CAST((SELECT COALESCE(SUM(GREATEST(0, li.quantity - (SELECT COUNT(*) FROM product_license_keys la WHERE la.order_item_id = li.id))), 0)"
            . " FROM order_items li JOIN orders lo ON lo.id = li.order_id WHERE li.product_id = $productId AND li.license_mode = 'pool' AND lo.is_test_order = 0 AND lo.status NOT IN ('cancelled', 'refunded')) AS SIGNED))";
    }

    /**
     * How many keys of a product can still be sold.
     *
     * @param int $productId Id of the product
     * @return int
     */
    public function available(int $productId): int
    {
        return (int)$this->pdo->query('SELECT ' . self::availableSql((string)$productId))->fetchColumn();
    }

    /**
     * All products with license keys, with their numbers.
     *
     * @return array<int, array<string, mixed>> id, name, sku, license_mode, free, assigned, waiting
     */
    public function products(): array
    {
        return $this->pdo->query(
            "SELECT p.id, p.name, p.sku, p.license_mode,
                    (SELECT COUNT(*) FROM product_license_keys k WHERE k.product_id = p.id AND k.assigned_at IS NULL) AS free,
                    (SELECT COUNT(*) FROM product_license_keys k WHERE k.product_id = p.id AND k.assigned_at IS NOT NULL) AS assigned
             FROM products p WHERE (p.license_mode <> 'none' OR EXISTS (SELECT 1 FROM product_license_keys k WHERE k.product_id = p.id)) AND " . AdminShops::productSql() . " ORDER BY p.name, p.id"
        )->fetchAll();
    }

    /**
     * The newest keys of a product, those that can still be sold first.
     *
     * @param int $productId Id of the product
     * @param int $limit     How many at most
     * @return array<int, array<string, mixed>> Rows with order_id and order_number, null for free ones
     */
    public function ofProduct(int $productId, int $limit = 500): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT k.id, k.license_key, k.created_at, k.assigned_at, o.id AS order_id, o.order_number FROM product_license_keys k
             LEFT JOIN order_items i ON i.id = k.order_item_id LEFT JOIN orders o ON o.id = i.order_id
             WHERE k.product_id = ? ORDER BY k.assigned_at IS NOT NULL, k.assigned_at DESC, k.id LIMIT ' . max(1, $limit)
        );
        $stmt->execute([$productId]);
        return $stmt->fetchAll();
    }

    /**
     * Adds keys to the stock. Ones that are there already are left out.
     *
     * @param int    $productId Id of the product
     * @param string $text      One key per line
     * @return int Number of new keys
     * @throws \RuntimeException If one is too long
     */
    public function add(int $productId, string $text): int
    {
        $keys = self::lines($text);
        $stmt = $this->pdo->prepare('INSERT IGNORE INTO product_license_keys (product_id, license_key) VALUES (?, ?)');
        $added = 0;
        foreach ($keys as $key) {
            $stmt->execute([$productId, $key]);
            $added += $stmt->rowCount();
        }
        return $added;
    }

    /**
     * Deletes a key that nobody has bought yet.
     *
     * @param int $productId Id of the product
     * @param int $keyId     Id of the key
     * @return bool False if it has been sold
     */
    public function delete(int $productId, int $keyId): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM product_license_keys WHERE id = ? AND product_id = ? AND assigned_at IS NULL');
        $stmt->execute([$keyId, $productId]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Before a product is deleted: what was sold stays with its order, the rest goes.
     *
     * @param int $productId Id of the product
     * @return void
     */
    public function deleteUnsold(int $productId): void
    {
        $this->pdo->prepare('DELETE FROM product_license_keys WHERE product_id = ? AND assigned_at IS NULL')->execute([$productId]);
    }

    /**
     * Gives an order the keys that it still lacks, one for each piece.
     *
     * @param int $orderId Id of the order
     * @return bool Whether it got any
     */
    public function assign(int $orderId): bool
    {
        // One after the other, so that the same key isn't given out twice and no order gets too many.
        if (!DbLock::take($this->pdo, 'license-keys', 20)) {
            return false;
        }
        $given = 0;
        try {
            $stmt = $this->pdo->prepare(
                "SELECT i.id, i.product_id, i.license_mode, o.is_test_order, i.quantity - (SELECT COUNT(*) FROM product_license_keys k WHERE k.order_item_id = i.id) AS missing
                 FROM order_items i JOIN orders o ON o.id = i.order_id WHERE i.order_id = ? AND i.license_mode IN ('pool', 'generated') AND i.product_id IS NOT NULL"
            );
            $stmt->execute([$orderId]);
            foreach ($stmt->fetchAll() as $item) {
                if ($item['missing'] <= 0) {
                    continue;
                }
                if ($item['license_mode'] === 'pool' && !$item['is_test_order']) {
                    // The oldest keys first
                    $take = $this->pdo->prepare('UPDATE product_license_keys SET order_item_id = ?, assigned_at = NOW() WHERE product_id = ? AND assigned_at IS NULL ORDER BY id LIMIT ' . (int)$item['missing']);
                    $take->execute([$item['id'], $item['product_id']]);
                    $given += $take->rowCount();
                    continue;
                }
                // Made up; a test order doesn't use up real keys either.
                $insert = $this->pdo->prepare('INSERT INTO product_license_keys (product_id, license_key, order_item_id, assigned_at) VALUES (?, ?, ?, NOW())');
                for ($i = 0; $i < $item['missing']; $i++) {
                    $insert->execute([$item['product_id'], ($item['is_test_order'] ? 'TEST-' : '') . self::generate(), $item['id']]);
                    $given++;
                }
            }
        } finally {
            DbLock::release($this->pdo, 'license-keys');
        }
        return $given > 0;
    }

    /**
     * Gives a line of an order the keys that staff have made for it. All or none.
     *
     * @param int    $orderId Id of the order
     * @param int    $itemId  Id of the line in order_items
     * @param string $text    One key per line
     * @return int Number of keys
     * @throws \RuntimeException with a message for the admin
     */
    public function give(int $orderId, int $itemId, string $text): int
    {
        $keys = self::lines($text);
        $stmt = $this->pdo->prepare(
            "SELECT i.product_id, i.quantity - (SELECT COUNT(*) FROM product_license_keys k WHERE k.order_item_id = i.id) AS missing FROM order_items i WHERE i.id = ? AND i.order_id = ? AND i.license_mode <> 'none'"
        );
        if (!DbLock::take($this->pdo, 'license-keys', 20)) {
            throw new \RuntimeException(__('checkout.try_again_later'));
        }
        $this->pdo->beginTransaction();
        try {
            $stmt->execute([$itemId, $orderId]);
            $item = $stmt->fetch();
            if (!$item || !$keys || count($keys) > $item['missing']) {
                throw new \RuntimeException(__('admin.license_keys.wrong_number', ['n' => max(0, (int)($item['missing'] ?? 0))]));
            }
            // A key may already be in the stock of the product. Then it is taken from there.
            $take = $this->pdo->prepare('UPDATE product_license_keys SET order_item_id = ?, assigned_at = NOW() WHERE product_id = ? AND license_key = ? AND assigned_at IS NULL');
            $insert = $this->pdo->prepare('INSERT IGNORE INTO product_license_keys (order_item_id, product_id, license_key, assigned_at) VALUES (?, ?, ?, NOW())');
            foreach ($keys as $key) {
                $values = [$itemId, $item['product_id'], $key];
                $take->execute($values);
                if ($take->rowCount() === 0) {
                    $insert->execute($values);
                    if ($insert->rowCount() === 0) {
                        throw new \RuntimeException(__('admin.license_keys.given_already', ['key' => $key]));
                    }
                }
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        } finally {
            DbLock::release($this->pdo, 'license-keys');
        }
        return count($keys);
    }

    /**
     * Orders that were released but didn't get all their keys: there were none left, or staff have to make them.
     *
     * @param int|null $productId Only those with this product, null for all
     * @return array<int, string> Id of the order => its number, the oldest first
     */
    public function waitingOrders(?int $productId = null): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT DISTINCT o.order_number, o.id FROM order_items i JOIN orders o ON o.id = i.order_id
             WHERE i.license_mode <> 'none' AND i.product_id IS NOT NULL AND (? IS NULL OR i.product_id = ?) AND o.downloads_released_at IS NOT NULL AND o.status NOT IN ('cancelled', 'refunded')
               AND " . (AdminAuth::current() ? AdminShops::sql('o.shop_id') : '1') . "
               AND i.quantity > (SELECT COUNT(*) FROM product_license_keys k WHERE k.order_item_id = i.id) ORDER BY o.id"
        );
        $stmt->execute([$productId, $productId]);
        return array_column($stmt->fetchAll(), 'order_number', 'id');
    }

    /**
     * The keys of an order, for its page and the email.
     *
     * @param int $orderId Id of the order
     * @return array<int, array{id: int, name: string, keys: string[], missing: int}> Per line of the order; missing:
     *     how many are still to come
     */
    public function ofOrder(int $orderId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT i.id, i.product_name, i.option_summary, i.quantity, i.license_mode, k.license_key FROM order_items i
             LEFT JOIN product_license_keys k ON k.order_item_id = i.id WHERE i.order_id = ? AND (i.license_mode <> 'none' OR k.id IS NOT NULL) ORDER BY i.id, k.id"
        );
        $stmt->execute([$orderId]);
        $lines = [];
        foreach ($stmt->fetchAll() as $row) {
            $lines[(int)$row['id']] ??= ['id' => (int)$row['id'], 'name' => $row['product_name'] . ($row['option_summary'] ? " ({$row['option_summary']})" : ''), 'keys' => [], 'missing' => $row['license_mode'] === 'none' ? 0 : (int)$row['quantity']];
            if ($row['license_key'] !== null) {
                $lines[(int)$row['id']]['keys'][] = $row['license_key'];
                $lines[(int)$row['id']]['missing'] = max(0, $lines[(int)$row['id']]['missing'] - 1);
            }
        }
        return array_values($lines);
    }

    /**
     * Splits what was entered into keys.
     *
     * @param string $text One key per line
     * @return string[]
     * @throws \RuntimeException If one is too long
     */
    private static function lines(string $text): array
    {
        $keys = array_unique(array_filter(array_map('trim', preg_split('/\R/u', mb_scrub($text)) ?: []), fn ($key) => $key !== ''));
        if (array_filter($keys, fn ($key) => mb_strlen($key) > 190)) {
            throw new \RuntimeException(__('admin.license_keys.too_long'));
        }
        return $keys;
    }

    /**
     * A new key like "K7PQM-2XH4D-9RTWA-BC6EF". 20 characters out of 32 can't be guessed.
     *
     * @return string
     */
    private static function generate(): string
    {
        $key = '';
        for ($i = 0; $i < 20; $i++) {
            $key .= ($i && $i % 5 === 0 ? '-' : '') . self::CHARACTERS[random_int(0, 31)];
        }
        return $key;
    }
}
