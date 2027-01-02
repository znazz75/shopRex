<?php

namespace ShopRex\Support;

/**
 * "One at a time" for work that row locks can't protect, e.g. because it
 * checks several rows or sends emails. A lock held by this connection
 * already is simply taken again, and it ends with the connection at the
 * latest, so a crash never leaves one behind.
 */
final class DbLock
{
    /**
     * Waits up to $seconds; false if somebody else still holds it then.
     *
     * @param \PDO   $pdo     Connection to the database
     * @param string $name    Name of the lock
     * @param int    $seconds How long to wait at most
     * @return bool
     */
    public static function take(\PDO $pdo, string $name, int $seconds): bool
    {
        $stmt = $pdo->prepare('SELECT GET_LOCK(CONCAT("shoprex_", SHA1(CONCAT(DATABASE(), ?))), ?)');
        $stmt->execute([$name, $seconds]);
        return (int)$stmt->fetchColumn() === 1;
    }

    /**
     * Gives the lock back, so that the next one waiting for it can go on.
     *
     * @param \PDO   $pdo  Connection to the database
     * @param string $name Name of the lock
     * @return void
     */
    public static function release(\PDO $pdo, string $name): void
    {
        $pdo->prepare('DO RELEASE_LOCK(CONCAT("shoprex_", SHA1(CONCAT(DATABASE(), ?))))')->execute([$name]);
    }
}
