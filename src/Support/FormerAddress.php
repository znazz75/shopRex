<?php

namespace ShopRex\Support;

/** Remembers the addresses of renamed products and categories, so that old links keep working. */
final class FormerAddress
{
    /**
     * Notes that this address used to belong to the record. REPLACE overwrites an
     * older note about the same address.
     *
     * @param string $type Kind of record, "product" or "category"
     * @param string $slug The former last part of its address
     * @param int    $id   Id of the record
     * @param \PDO   $pdo  Connection to the database
     * @return void
     */
    public static function remember(string $type, string $slug, int $id, \PDO $pdo): void
    {
        $pdo->prepare('REPLACE INTO former_addresses (type, slug, record_id) VALUES (?, ?, ?)')->execute([$type, $slug, $id]);
    }

    /**
     * The current slug behind an old one, or null.
     *
     * @param string $type Kind of record, "product" or "category"
     * @param string $slug The former last part of its address
     * @param \PDO   $pdo  Connection to the database
     * @return string|null
     */
    public static function current(string $type, string $slug, \PDO $pdo): ?string
    {
        $table = ['product' => 'products', 'category' => 'categories'][$type];
        $stmt = $pdo->prepare("SELECT t.slug FROM former_addresses f JOIN $table t ON t.id = f.record_id WHERE f.type = ? AND f.slug = ?");
        $stmt->execute([$type, $slug]);
        $current = $stmt->fetchColumn();
        return $current === false || $current === $slug ? null : $current;
    }

    /**
     * Deletes all former addresses of a record, when it is deleted itself.
     *
     * @param string $type Kind of record, "product" or "category"
     * @param int    $id   Id of the record
     * @param \PDO   $pdo  Connection to the database
     * @return void
     */
    public static function forget(string $type, int $id, \PDO $pdo): void
    {
        $pdo->prepare('DELETE FROM former_addresses WHERE type = ? AND record_id = ?')->execute([$type, $id]);
    }
}
