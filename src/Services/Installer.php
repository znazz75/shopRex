<?php

namespace ShopRex\Services;

use ShopRex\Core\Shop;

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
    /**
     * True after setUpDatabase() refused a database because a shop is in it.
     *
     * @var bool
     */
    public static bool $foundShop = false;

    /**
     * Language of every message here. install.php sets it to the visitor's; the command line stays
     * English.
     *
     * @var string
     */
    public static string $language = 'en';

    /**
     * A text from lang/, without Services\I18n, which needs the settings in the database.
     *
     * @param string                $key  Key of the text, e.g. "title"
     * @param array<string, string> $vars Values for the placeholders in the text, by name
     * @return string
     */
    public static function text(string $key, array $vars = []): string
    {
        static $strings = [];
        $load = function (string $language) use (&$strings): array {
            return $strings[$language] ??= include dirname(__DIR__, 2) . "/lang/$language.php";
        };
        $text = $load(self::$language)["install.$key"] ?? $load('en')["install.$key"] ?? $key;
        return strtr($text, array_combine(array_map(fn ($name) => '{' . $name . '}', array_keys($vars)), array_map(strval(...), $vars)));
    }

    /**
     * The languages the installer offers: code => name. Each file in lang/ is one.
     *
     * @return array<string, string> The languages in lang/: code => name
     */
    public static function languages(): array
    {
        $languages = [];
        foreach (glob(dirname(__DIR__, 2) . '/lang/*.php') ?: [] as $file) {
            $code = basename($file, '.php');
            $languages[$code] = (include $file)['_meta_name'] ?? $code;
        }
        return $languages;
    }

    /**
     * Checks what the shop needs on this server: PHP version, extensions and folders it may write
     * to. The installer shows the list and only goes on if everything necessary is there.
     *
     * @return array<int, array{label: string, ok: bool, detail: string, optional?: bool}>
     */
    public static function requirements(): array
    {
        // Most checks are about extensions of PHP, so a small function builds their entries.
        $extension = fn (string $name, string $text): array => ['label' => self::text("req_$text"), 'ok' => extension_loaded($name), 'detail' => self::text(extension_loaded($name) ? 'req_enabled' : "req_{$text}_missing")];
        return [
            ['label' => self::text('req_php'), 'ok' => version_compare(PHP_VERSION, '8.1.0', '>='), 'detail' => self::text('req_php_found', ['version' => PHP_VERSION])],
            $extension('pdo_mysql', 'pdo'),
            $extension('curl', 'curl') + ['optional' => true],
            $extension('gd', 'gd'),
            ['label' => self::text('req_writable', ['folder' => 'config/']), 'ok' => is_writable(dirname(SHOPREX_INSTALLED_FILE)), 'detail' => dirname(SHOPREX_INSTALLED_FILE)],
            ['label' => self::text('req_writable', ['folder' => 'uploads/products/']), 'ok' => is_dir(UPLOAD_DIR) ? is_writable(UPLOAD_DIR) : @mkdir(UPLOAD_DIR, 0755, true), 'detail' => dirname(__DIR__, 2) . '/uploads/products'],
        ];
    }

    /**
     * Creates the database if needed, imports the schema (and demo data)
     * and writes config/installed.php.
     *
     * A database that already holds a shop is refused, because two shops
     * would share every order, customer and admin account. $keepData is the
     * explicit "this is my shop, I'm reinstalling it": then only the
     * configuration is written and the database isn't touched at all. An
     * installation that was interrupted before its admin account existed can
     * simply be repeated. $language becomes the shop's default language.
     *
     * @param string $host     Name or address of the database server
     * @param string $port     Port of the database server
     * @param string $name     Name of the database
     * @param string $user     Name of the database user
     * @param string $pass     Password of the database user
     * @param string $siteUrl  Address of the shop, without a slash at the end
     * @param bool   $demo     Whether to add example products
     * @param bool   $keepData Whether to keep the data of an earlier installation
     * @param string $language Language code, e.g. "de"
     * @return array<int|string, string> Error messages; empty on success.
     */
    public static function setUpDatabase(string $host, string $port, string $name, string $user, string $pass, string $siteUrl, bool $demo, bool $keepData = false, string $language = 'en'): array
    {
        $errors = [];
        if ($host === '' || $name === '' || $user === '') {
            $errors[$host === '' ? 'db_host' : ($name === '' ? 'db_name' : 'db_user')] = self::text('err_database');
        }
        // Identifiers can't be bound as PDO parameters, so $name is put
        // directly into CREATE DATABASE/USE below - this whitelist is the
        // only thing between it and SQL injection. Keep it at least this
        // strict (see docs/SECURITY_AUDIT.md finding #9).
        if (!preg_match('/^[A-Za-z0-9_]+$/', $name)) {
            $errors['db_name'] = self::text('err_db_name');
        }
        $siteUrl = (string)Shop::cleanUrl($siteUrl);
        if ($siteUrl === '') {
            $errors['site_url'] = self::text('err_site_url');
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
            if ($keepData) {
                // Before CREATE DATABASE: a typo in the name must not end in a new, empty shop
                $found = $pdo->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = "admin_users"');
                $found->execute([$name]);
                if (!$found->fetchColumn() || $pdo->exec("USE `$name`") === false || !self::hasRows($pdo, 'admin_users')) {
                    return [self::text('err_no_shop', ['name' => $name])];
                }
                if ($pdo->query("SHOW TABLES LIKE 'shops'")->fetchColumn() === false) {
                    return [self::text('err_too_old', ['name' => $name])];
                }
                self::setMainUrl($pdo, $siteUrl);
                return self::writeConfig($host, $port, $name, $user, $pass);
            }
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $pdo->exec("USE `$name`");
            if (self::hasRows($pdo, 'admin_users')) {
                self::$foundShop = true;
                return [self::text('err_used', ['name' => $name])];
            }
            $sqlDir = dirname(__DIR__, 2) . '/sql/';
            // Both files are skipped if an interrupted attempt already got
            // through them - not every row has a key that stops a second copy.
            // number_sequences is the last table schema.sql fills.
            $sqlErrors = self::hasRows($pdo, 'number_sequences') ? [] : self::runSqlFile($pdo, $sqlDir . 'schema.sql');
            if ($demo && !self::hasRows($pdo, 'products')) {
                $sqlErrors = array_merge($sqlErrors, self::runSqlFile($pdo, $sqlDir . 'seed_demo.sql'));
            }
            // A failed statement doesn't throw (see runSqlFile()), so check
            // that the import really produced a usable database.
            if (!$pdo->query("SHOW TABLES LIKE 'admin_users'")->fetchColumn()) {
                return [self::text('err_import', ['reason' => implode(' / ', $sqlErrors ?: [self::text('err_unknown')])])];
            }
            // The files are in English
            if (is_file(dirname(__DIR__, 2) . '/lang/' . basename($language) . '.php')) {
                DefaultLanguage::change($pdo, (string)$pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'default_language'")->fetchColumn(), $language);
            }
            self::setMainUrl($pdo, $siteUrl);
        } catch (\PDOException $e) {
            return [self::text('err_connect', ['reason' => $e->getMessage()])];
        }
        return self::writeConfig($host, $port, $name, $user, $pass);
    }

    /**
     * Writes down the address of the first shop, the main shop.
     *
     * @param \PDO    $pdo     Connection to the database of the shop
     * @param string  $siteUrl Address from cleanUrl()
     * @return void
     */
    private static function setMainUrl(\PDO $pdo, string $siteUrl): void
    {
        $pdo->prepare('UPDATE shops SET url = ? WHERE is_main = 1')->execute([$siteUrl]);
    }

    /**
     * Writes config/installed.php with the access to the database, and returns an error if that
     * fails. From then on the shop counts as installed.
     *
     * @param string $host    Name or address of the database server
     * @param string $port    Port of the database server
     * @param string $name    Name of the database
     * @param string $user    Name of the database user
     * @param string $pass    Password of the database user
     * @return string[] Error messages; empty on success.
     */
    private static function writeConfig(string $host, string $port, string $name, string $user, string $pass): array
    {
        return self::writeInstalledConfigFile($host, $port, $name, $user, $pass)
            ? []
            : [self::text('err_config')];
    }

    /**
     * Whether the table exists and holds anything. $table is never user input.
     *
     * @param \PDO   $pdo   Connection to the database
     * @param string $table Name of the table
     * @return bool
     */
    private static function hasRows(\PDO $pdo, string $table): bool
    {
        return $pdo->query("SHOW TABLES LIKE '$table'")->fetchColumn() !== false
            && $pdo->query("SELECT 1 FROM `$table` LIMIT 1")->fetchColumn() !== false;
    }

    /**
     * Creates the first Super Admin and uses their address as the shop's.
     *
     * @param \PDO   $pdo      Connection to the database
     * @param string $username Name to sign in with
     * @param string $email    Email address
     * @param string $password The password as typed in
     * @return string[] Error messages; empty on success.
     */
    public static function createFirstAdmin(\PDO $pdo, string $username, string $email, string $password): array
    {
        // Check everything first, so that all problems are shown at once.
        $errors = [];
        if ($username === '') {
            $errors['username'] = self::text('err_username');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = self::text('err_email');
        }
        if (strlen($password) < 8) {
            $errors['password'] = self::text('err_password');
        }
        // Only a fingerprint (hash) of the password is stored. Customers need an address to write
        // to, so the shop starts with this one.
        if (!$errors) {
            $pdo->prepare('INSERT INTO admin_users (username, email, password_hash, role, status) VALUES (?, ?, ?, "super_admin", "active")')
                ->execute([$username, $email, password_hash($password, PASSWORD_DEFAULT)]);
            $pdo->prepare('UPDATE settings SET setting_value = ? WHERE setting_key = "shop_email" AND shop_id = (SELECT id FROM shops WHERE is_main = 1)')->execute([$email]);
        }
        return $errors;
    }

    /**
     * (Re)writes config/installed.php - the DB credentials + Site URL that
     * make up an installed site. Shared by install.php, Admin -> Settings and
     * the command line.
     *
     * @param string $host    Name or address of the database server
     * @param string $port    Port of the database server
     * @param string $name    Name of the database
     * @param string $user    Name of the database user
     * @param string $pass    Password of the database user
     * @return bool
     */
    public static function writeInstalledConfigFile(string $host, string $port, string $name, string $user, string $pass): bool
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
            . "define('DB_PASS', " . var_export($pass, true) . ");\n";
        if (file_put_contents(SHOPREX_INSTALLED_FILE, $content) === false) {
            return false;
        }
        // PHP's cache may go on using the previous file for some seconds otherwise
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate(SHOPREX_INSTALLED_FILE, true);
        }
        return true;
    }

    /**
     * Split a .sql file into individual statements, respecting single-quoted
     * string literals (incl. '' escaped quotes) so a semicolon inside a
     * string - e.g. inline CSS in a seeded HTML email template,
     * style="color:#fff;padding:4px;" - never gets mistaken for a statement
     * terminator. A naive explode(';', ...) would silently corrupt exactly
     * that kind of content. Comments are skipped, so an apostrophe or a
     * semicolon in them does no harm.
     *
     * @param string $sql Content of a .sql file
     * @return string[]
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
            if (!$inString && $char === '-' && substr($sql, $i, 3) === '-- ') {
                // A comment: go on at the end of its line.
                $i += strcspn($sql, "\n", $i) - 1;
                continue;
            }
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
     *
     * @param \PDO   $pdo  Connection to the database
     * @param string $path Path of the .sql file
     * @return string[]
     */
    public static function runSqlFile(\PDO $pdo, string $path): array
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
