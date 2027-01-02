<?php

namespace ShopRex\Core;

use PDO;
use PDOException;

/**
 * PDO database connection (singleton).
 */

final class Database
{
    /** @var PDO|null */
    private static ?PDO $instance = null;

    /**
     * The one connection of this request. It is opened when somebody asks for it
     * the first time and reused from then on ("singleton"), because connecting
     * takes time.
     *
     * @return PDO
     */
    public static function getConnection(): PDO
    {
        if (self::$instance === null) {
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                DB_HOST,
                DB_PORT,
                DB_NAME
            );

            try {
                self::$instance = new PDO($dsn, DB_USER, DB_PASS, [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]);
                // MySQL's NOW() and PHP's date() are compared with each other all
                // over the shop (discounts, availability, reset links), so both
                // must use the same clock - config.php sets PHP's time zone.
                self::$instance->exec("SET time_zone = '" . date('P') . "'");
            } catch (PDOException $e) {
                \ShopRex\Support\ErrorLog::write('Database connection failed', $e);
                if (PHP_SAPI !== 'cli') {
                    // Not 200: search engines and monitoring must not take this for a page.
                    http_response_code(503);
                    header('Retry-After: 300');
                }
                die('Database connection failed. Please check config/config.php and try again.');
            }
        }

        return self::$instance;
    }
}
