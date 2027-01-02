<?php

namespace ShopRex\Services;

use ShopRex\Support\Totp;

/** Two-factor sign-in of back-office accounts: app codes and one-time recovery codes. */
final class TwoFactor
{
    /**
     * @param \PDO $pdo Connection to the database
     */
    public function __construct(private readonly \PDO $pdo)
    {
    }

    /**
     * Checks an app code or a recovery code and uses it up.
     *
     * @param int    $adminId Id of the admin who does it
     * @param string $code    The code as typed in
     * @return bool
     */
    public function accept(int $adminId, string $code): bool
    {
        $code = strtoupper((string)preg_replace('/[^a-zA-Z0-9]/', '', $code));
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('SELECT totp_secret, totp_last_step, totp_recovery FROM admin_users WHERE id = ? FOR UPDATE');
            $stmt->execute([$adminId]);
            $row = $stmt->fetch();
            $ok = false;
            if ($row && $row['totp_secret'] !== null) {
                $recovery = json_decode((string)$row['totp_recovery'], true) ?: [];
                if ($step = Totp::verify($row['totp_secret'], $code, (int)$row['totp_last_step'])) {
                    $ok = true;
                    $this->pdo->prepare('UPDATE admin_users SET totp_last_step = ? WHERE id = ?')->execute([$step, $adminId]);
                } elseif (in_array($hash = hash('sha256', $code), $recovery, true)) {
                    $ok = true;
                    $this->pdo->prepare('UPDATE admin_users SET totp_recovery = ? WHERE id = ?')->execute([json_encode(array_values(array_diff($recovery, [$hash]))), $adminId]);
                }
            }
            $this->pdo->commit();
            return $ok;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Switches it on.
     *
     * @param int    $adminId  Id of the admin who does it
     * @param string $secret   The secret shared with the authenticator app
     * @param int    $usedStep Time step of the code just used, so that it can't be used again
     * @return string[] Recovery codes, shown only this once.
     */
    public function enable(int $adminId, string $secret, int $usedStep): array
    {
        $this->pdo->prepare('UPDATE admin_users SET totp_secret = ?, totp_last_step = ? WHERE id = ?')->execute([$secret, $usedStep, $adminId]);
        return $this->newRecoveryCodes($adminId);
    }

    /**
     * @param int $adminId Id of the admin who does it
     * @return string[]
     */
    public function newRecoveryCodes(int $adminId): array
    {
        $codes = array_map(fn () => substr(Totp::newSecret(), 0, 10), range(1, 10));
        $this->pdo->prepare('UPDATE admin_users SET totp_recovery = ? WHERE id = ?')->execute([json_encode(array_map(fn ($c) => hash('sha256', $c), $codes)), $adminId]);
        return array_map(fn ($c) => substr($c, 0, 5) . '-' . substr($c, 5), $codes);
    }

    /**
     * Switches the second step off and deletes the secret and the recovery codes.
     *
     * @param int $adminId Id of the admin who does it
     * @return void
     */
    public function disable(int $adminId): void
    {
        $this->pdo->prepare('UPDATE admin_users SET totp_secret = NULL, totp_last_step = NULL, totp_recovery = NULL WHERE id = ?')->execute([$adminId]);
    }
}
