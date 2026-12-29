<?php

namespace ShopRex\Services;

/**
 * First-time setup: requirements, database import, config/installed.php.
 *
 * Used by install.php and by `bin/shoprex install`, both of which run
 * before there is a configuration, a database or a container - so this
 * class must not depend on anything but config/config.php's constants
 * (install.php requires this file directly, without the autoloader).
 */
final class Installer
{
    /** @return array<int, array{label: string, ok: bool, detail: string}> */
    public static function requirements(): array
    {
        $extension = fn (string $name, string $missing): array => ['ok' => extension_loaded($name), 'detail' => extension_loaded($name) ? 'Enabled' : $missing];
        return [
            ['label' => 'PHP 8.1 or newer', 'ok' => version_compare(PHP_VERSION, '8.1.0', '>='), 'detail' => 'Detected PHP ' . PHP_VERSION],
            ['label' => 'PDO MySQL extension'] + $extension('pdo_mysql', 'Missing - enable pdo_mysql in php.ini'),
            ['label' => 'cURL extension (PayPal/Stripe)'] + $extension('curl', 'Missing - card/PayPal checkout will fall back to pending-only'),
            ['label' => 'GD extension (image cropping)'] + $extension('gd', 'Missing - product image cropping will be unavailable'),
            ['label' => 'config/ folder is writable', 'ok' => is_writable(dirname(SHOPREX_INSTALLED_FILE)), 'detail' => dirname(SHOPREX_INSTALLED_FILE)],
            ['label' => 'uploads/products/ folder is writable', 'ok' => is_dir(UPLOAD_DIR) ? is_writable(UPLOAD_DIR) : @mkdir(UPLOAD_DIR, 0755, true), 'detail' => UPLOAD_DIR],
        ];
    }

    /**
     * Creates the database if needed, imports the schema (and demo data)
     * and writes config/installed.php.
     *
     * @return string[] Error messages; empty on success.
     */
    public static function setUpDatabase(string $host, string $port, string $name, string $user, string $pass, string $siteUrl, bool $demo): array
    {
        $errors = [];
        if ($host === '' || $name === '' || $user === '') {
            $errors[] = 'Host, database name, and database user are required.';
        }
        // Identifiers can't be bound as PDO parameters, so $name is put
        // directly into CREATE DATABASE/USE below - this whitelist is the
        // only thing between it and SQL injection. Keep it at least this
        // strict (see docs/SECURITY_AUDIT.md finding #9).
        if (!preg_match('/^[A-Za-z0-9_]+$/', $name)) {
            $errors[] = 'Database name may only contain letters, numbers, and underscores.';
        }
        if (!preg_match('~^https?://~i', $siteUrl)) {
            $errors[] = 'Site URL is required and must start with http:// or https://.';
        }
        if ($errors) {
            return $errors;
        }
        try {
            $pdo = new \PDO(
                "mysql:host=$host;port=$port;charset=utf8mb4",
                $user,
                $pass,
                [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_TIMEOUT => 5]
            );
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $pdo->exec("USE `$name`");
            $sqlDir = dirname(__DIR__, 2) . '/sql/';
            $sqlErrors = self::runSqlFile($pdo, $sqlDir . 'schema.sql');
            if ($demo) {
                $sqlErrors = array_merge($sqlErrors, self::runSqlFile($pdo, $sqlDir . 'seed_demo.sql'));
            }
            // A failed statement doesn't throw (see runSqlFile()), so check
            // that the import really produced a usable database.
            if (!$pdo->query("SHOW TABLES LIKE 'admin_users'")->fetchColumn()) {
                return ['Schema import failed: ' . implode(' / ', $sqlErrors ?: ['unknown error'])];
            }
        } catch (\PDOException $e) {
            return ['Could not connect: ' . $e->getMessage()];
        }
        return self::writeInstalledConfigFile($host, $port, $name, $user, $pass, $siteUrl)
            ? []
            : ['Database is ready, but config/installed.php could not be written. Check that the config/ folder is writable and try again.'];
    }

    /**
     * Creates the first Super Admin and uses their address as the shop's.
     *
     * @return string[] Error messages; empty on success.
     */
    public static function createFirstAdmin(\PDO $pdo, string $username, string $email, string $password): array
    {
        $errors = [];
        if ($username === '') {
            $errors[] = 'Username is required.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'A valid email address is required.';
        }
        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters.';
        }
        if (!$errors) {
            $pdo->prepare('INSERT INTO admin_users (username, email, password_hash, role, status) VALUES (?, ?, ?, "super_admin", "active")')
                ->execute([$username, $email, password_hash($password, PASSWORD_DEFAULT)]);
            $pdo->prepare('UPDATE settings SET setting_value = ? WHERE setting_key = "shop_email"')->execute([$email]);
        }
        return $errors;
    }

    /**
     * (Re)writes config/installed.php - the DB credentials + Site URL that
     * make up an installed site. Shared by install.php, Admin -> Settings and
     * the command line.
     */
    public static function writeInstalledConfigFile(string $host, string $port, string $name, string $user, string $pass, string $siteUrl): bool
    {
        // var_export() turns each value into valid PHP source representing
        // that exact string (with correct quoting/escaping), so the generated
        // file is safe to write even if e.g. the DB password contains a quote
        // character.
        $content = "<?php\n"
            . "// Generated by install.php / Admin -> Settings on " . date('c') . ".\n"
            . "// Contains your database password - keep this file private (already in .gitignore).\n"
            . "define('DB_HOST', " . var_export($host, true) . ");\n"
            . "define('DB_PORT', " . var_export($port, true) . ");\n"
            . "define('DB_NAME', " . var_export($name, true) . ");\n"
            . "define('DB_USER', " . var_export($user, true) . ");\n"
            . "define('DB_PASS', " . var_export($pass, true) . ");\n"
            . "define('SITE_URL', " . var_export(rtrim($siteUrl, '/'), true) . ");\n";
        return file_put_contents(SHOPREX_INSTALLED_FILE, $content) !== false;
    }

    /**
     * Split a .sql file into individual statements, respecting single-quoted
     * string literals (incl. '' escaped quotes) so a semicolon inside a
     * string - e.g. inline CSS in a seeded HTML email template,
     * style="color:#fff;padding:4px;" - never gets mistaken for a statement
     * terminator. A naive explode(';', ...) would silently corrupt exactly
     * that kind of content.
     */
    private static function splitSqlStatements(string $sql): array
    {
        $statements = [];
        $current = '';
        // Tracks whether the character-by-character scan below is currently
        // "inside" a single-quoted SQL string literal - a semicolon only ends a
        // statement when this is false.
        $inString = false;
        $length = strlen($sql);

        // Walk the SQL text one byte at a time (a tiny hand-rolled state
        // machine) rather than a regex/explode, since correctly handling
        // quoted strings (including escaped '' quotes inside them) needs to
        // track "am I inside a string right now?" as it goes.
        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            $current .= $char;

            if ($char === "'") {
                if ($inString && ($i + 1) < $length && $sql[$i + 1] === "'") {
                    // Escaped '' quote inside a string literal - consume both
                    // characters and stay inside the string.
                    $current .= $sql[$i + 1];
                    $i++;
                } else {
                    // A real (non-escaped) quote toggles in/out of string mode.
                    $inString = !$inString;
                }
            } elseif ($char === ';' && !$inString) {
                // A semicolon outside any string literal really does end a
                // statement - trim stray whitespace/the semicolon itself and
                // start accumulating the next statement from scratch.
                $statements[] = trim($current, "; \t\n\r\0\x0B");
                $current = '';
            }
        }

        // Whatever's left after the loop (a final statement with no trailing
        // semicolon in the file) still counts.
        $tail = trim($current);
        if ($tail !== '') {
            $statements[] = $tail;
        }

        // Drop any accidentally-empty entries (e.g. from consecutive ";;" or
        // blank stretches of the file).
        return array_filter($statements, fn($s) => $s !== '');
    }

    /**
     * Executes every statement in a .sql file ($path) against $pdo - used for
     * both schema.sql (always) and seed_demo.sql (only if the visitor opted
     * into demo content). Returns an array of error messages for any statement
     * that failed for a reason other than "already exists" (see below), so the
     * caller can decide whether the overall import actually succeeded.
     */
    private static function runSqlFile(\PDO $pdo, string $path): array
    {
        $sql = file_get_contents($path);
        // Strip whole-line SQL comments (lines starting with --) before
        // splitting into statements - a comment line is never itself part of a
        // statement, so this keeps splitSqlStatements()'s job simpler.
        $lines = array_filter(explode("\n", $sql), fn($l) => !str_starts_with(ltrim($l), '--'));
        $statements = self::splitSqlStatements(implode("\n", $lines));

        $errors = [];
        foreach ($statements as $statement) {
            if ($statement === '') {
                continue;
            }
            try {
                $pdo->exec($statement);
            } catch (\PDOException $e) {
                // Re-running against an already-provisioned database is common
                // after an interrupted install - ignore "already exists", surface
                // anything else.
                if (!str_contains($e->getMessage(), 'already exists') && !str_contains($e->getMessage(), 'Duplicate')) {
                    $errors[] = $e->getMessage();
                }
            }
        }
        return $errors;
    }
}
