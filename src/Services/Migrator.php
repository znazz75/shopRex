<?php

namespace ShopRex\Services;

/**
 * Brings the database of an existing shop up to the version of its files.
 *
 * Every release that changes the database ships sql/upgrade-X.XX.sql; the
 * setting "db_version" remembers the newest one that was applied. New shops
 * get the current value from sql/schema.sql. Databases from before 5.00 have
 * no such setting and are not supported. While a file is waiting, the
 * storefront stays closed (Maintenance::guard()) and the back office only
 * shows Admin -> Database update, because the code already expects the new
 * columns.
 *
 * An upgrade may be repeated at any time: "already exists"/"duplicate" is
 * ignored, so write one change per ALTER TABLE and use INSERT IGNORE.
 */
final class Migrator
{
    public const SETTING = 'db_version';

    /** @var string[]|null Cached per request. */
    private ?array $pending = null;

    /**
     * Stores what it is given, for the functions below. PHP does that by itself for parameters
     * marked "private" or "public", so there is nothing left to do here.
     *
     * @param \PDO               $pdo      Connection to the database
     * @param SettingsRepository $settings The shop's settings
     * @param string             $folder   Folder with the upgrade files
     */
    public function __construct(
        private readonly \PDO $pdo,
        private readonly SettingsRepository $settings,
        /** @var string */
        private readonly string $folder = __DIR__ . '/../../sql',
    ) {
    }

    /**
     * Version of the database; '' for shops from before 5.00, which can't be updated.
     *
     * @return string
     */
    public function current(): string
    {
        return (string)$this->settings->get(self::SETTING, '');
    }

    /**
     * False if this database is too old for these program files.
     *
     * @return bool
     */
    public function supported(): bool
    {
        return $this->current() !== '';
    }

    /**
     * True if the shop can run: right database, nothing waiting.
     *
     * @return bool
     */
    public function ready(): bool
    {
        return $this->supported() && !$this->pending();
    }

    /**
     * The versions whose changes the database does not have yet, oldest first. As long as there are
     * any, the shop is not ready.
     *
     * @return string[] Versions whose upgrade file still has to run, oldest first.
     */
    public function pending(): array
    {
        if ($this->pending === null) {
            $current = $this->current();
            $this->pending = $current === '' ? [] : array_values(array_filter($this->available(), fn (string $v) => version_compare($v, $current, '>')));
        }
        return $this->pending;
    }

    /**
     * All versions there is an upgrade file for, oldest first. sql/upgrade-4.01.sql gives "4.01".
     *
     * @return string[]
     */
    public function available(): array
    {
        $versions = array_map(fn (string $file) => substr(basename($file, '.sql'), strlen('upgrade-')), glob($this->folder . '/upgrade-*.sql') ?: []);
        usort($versions, 'version_compare');
        return $versions;
    }

    /**
     * Runs everything that is waiting. Stops at the first file with an
     * error; the files before it stay applied.
     *
     * @return array{applied: string[], errors: string[]}
     */
    public function run(): array
    {
        // Too old for the files that are there, so nothing is tried.
        if (!$this->supported()) {
            return ['applied' => [], 'errors' => [__('admin.update.too_old')]];
        }
        // A lock in the database: if somebody else is running the update at this moment, stop.
        $lock = $this->pdo->query("SELECT GET_LOCK(CONCAT('shoprex_upgrade_', DATABASE()), 0)");
        if ((int)$lock->fetchColumn() !== 1) {
            return ['applied' => [], 'errors' => [__('admin.update.running')]];
        }
        $applied = [];
        $errors = [];
        try {
            foreach ($this->pending() as $version) {
                $file = $this->folder . "/upgrade-$version.sql";
                if (!is_readable($file)) { // or it would count as applied
                    $errors = [__('admin.update.unreadable', ['file' => 'sql/' . basename($file)])];
                    break;
                }
                if ($errors = Installer::runSqlFile($this->pdo, $file)) {
                    break;
                }
                // Note each version right after its file. If a later one fails, the next attempt
                // starts there.
                $this->settings->upsert(self::SETTING, $version);
                $applied[] = $version;
            }
        } finally {
            // In any case: look again next time, and release the lock.
            $this->pending = null;
            $this->pdo->query("SELECT RELEASE_LOCK(CONCAT('shoprex_upgrade_', DATABASE()))")->fetchColumn();
        }
        return ['applied' => $applied, 'errors' => $errors];
    }
}
