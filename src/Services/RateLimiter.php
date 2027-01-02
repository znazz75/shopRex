<?php

namespace ShopRex\Services;

/**
 * Limits attempts per address. One instance guards the logins
 * (login_attempts), a second one the contact form (contact_message_attempts).
 *
 * Backed by a DB table rather than the session, since a session resets the
 * moment an attacker starts a fresh one - the whole point is to survive that.
 */
final class RateLimiter
{
    /**
     * Stores what it is given, for the functions below. PHP does that by itself for parameters
     * marked "private" or "public", so there is nothing left to do here.
     *
     * @param \PDO   $pdo   Connection to the database
     * @param string $table Table that holds the attempts
     */
    public function __construct(
        private readonly \PDO $pdo,
        /**
         * Which table stores attempts for this instance - lets the same class
         * be reused for both login throttling and the contact-form rate limit
         * by just pointing it at a different table.
         *
         * @var string
         */
        private readonly string $table = 'login_attempts',
    ) {
    }

    /**
     * "ip|lowercased-account" so a limit on one account/IP pair doesn't
     * lock out every other visitor sharing the same IP (e.g. behind NAT/a
     * corporate proxy) from *other* accounts.
     *
     * @param string $account Name or email address that was typed in
     * @return string
     */
    public function identifierFor(string $account): string
    {
        return ($_SERVER['REMOTE_ADDR'] ?? 'unknown') . '|' . strtolower(trim($account));
    }

    /**
     * Everything one address does, whatever account it tries: the limit per
     * account alone doesn't notice one password being tried on thousands of
     * accounts, or a form being sent with a new email address every time.
     * Callers use a much higher limit here, since many people can share one
     * address. The command line has no address and no such limit.
     *
     * @param string $purpose What is being limited, e.g. "reset"
     * @return string|null
     */
    public function addressIdentifier(string $purpose): ?string
    {
        return PHP_SAPI === 'cli' ? null : ($_SERVER['REMOTE_ADDR'] ?? 'unknown') . '|#' . $purpose;
    }

    /**
     * True once $identifier has racked up $maxAttempts or more failures within the last $windowMinutes
     * - this is the actual "are you locked out right now" check callers make before letting a
     * login/submission through.
     *
     * @param string|null $identifier    Who is trying, from identifierFor() or addressIdentifier()
     * @param int         $maxAttempts   Number of attempts allowed
     * @param int         $windowMinutes Length of the period in minutes
     * @return bool
     */
    public function tooManyAttempts(?string $identifier, int $maxAttempts = 5, int $windowMinutes = 15): bool
    {
        if ($identifier === null) {
            return false;
        }
        // Counts only recent rows (DATE_SUB(NOW(), INTERVAL ? MINUTE)) so the
        // lockout window slides forward automatically - old failures age out
        // without needing a separate cleanup job.
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM {$this->table} WHERE identifier = ? AND created_at > DATE_SUB(NOW(), INTERVAL ? MINUTE)"
        );
        $stmt->execute([mb_substr($identifier, 0, 191), $windowMinutes]);
        return (int)$stmt->fetchColumn() >= $maxAttempts;
    }

    /**
     * Logs one failed attempt for $identifier - called after a bad password/login so it counts toward
     * the tooManyAttempts() threshold.
     *
     * @param string|null $identifier Who is trying, from identifierFor() or addressIdentifier()
     * @return void
     */
    public function recordFailedAttempt(?string $identifier): void
    {
        if ($identifier === null) {
            return;
        }
        $this->pdo->prepare("INSERT INTO {$this->table} (identifier) VALUES (?)")->execute([mb_substr($identifier, 0, 191)]);
        // The rows hold IP and email addresses and no window is longer than an
        // hour, so old ones are removed along the way now and then.
        if (random_int(1, 50) === 1) {
            $this->pdo->exec("DELETE FROM {$this->table} WHERE created_at < NOW() - INTERVAL 1 DAY LIMIT 1000");
        }
    }

    /**
     * Wipes any recorded failures for $identifier - called after a successful login so a legitimate
     * user isn't left partway toward a lockout from earlier typos.
     *
     * @param string $identifier Who is trying, from identifierFor() or addressIdentifier()
     * @return void
     */
    public function clearAttempts(string $identifier): void
    {
        $this->pdo->prepare("DELETE FROM {$this->table} WHERE identifier = ?")->execute([$identifier]);
    }
}
