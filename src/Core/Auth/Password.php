<?php

namespace ShopRex\Core\Auth;

/** The two password details both logins (customers and admins) have in common. */
final class Password
{
    /** A bcrypt hash of a random value nobody knows, compared against when there is no account. */
    private const NOBODY = '$2y$12$THiBL8KKh4blbMMuirrUhu5DiiHkNbC3V.ME0CorERGvNkc7O59ZO';

    /** True if the password matches. Takes the same time without a hash (= no such account), so nobody can measure which accounts exist. */
    public static function verify(string $password, ?string $hash): bool
    {
        return password_verify($password, $hash ?? self::NOBODY) && $hash !== null;
    }

    /** Re-hashes the password after a successful login if PHP's recommended algorithm or cost has moved on. Returns the hash that is now stored. */
    public static function upgrade(\PDO $pdo, string $table, array $account, string $password): string
    {
        if (!password_needs_rehash($account['password_hash'], PASSWORD_DEFAULT)) {
            return $account['password_hash'];
        }
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $pdo->prepare("UPDATE $table SET password_hash = ? WHERE id = ?")->execute([$hash, $account['id']]);
        return $hash;
    }
}
