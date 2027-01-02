<?php

namespace ShopRex\Services;

use ShopRex\Core\Shop;
use ShopRex\Models\Order;
use ShopRex\Support\Upload;

/**
 * Digital products: the files of a product and who may download them.
 *
 * An order with such products gets a secret address (orders.download_token)
 * as soon as it is paid, or sent/completed by hand, see release(). Whoever
 * has the address may download; a guest has no other proof of the purchase.
 * The files are in storage/downloads/ under random names, never web-accessible.
 */
final class Downloads
{
    private const DIR = __DIR__ . '/../../storage/downloads/';
    /** For files too big to upload in the browser: put them here by FTP, then choose them in the back office. */
    private const INCOMING = __DIR__ . '/../../storage/incoming/';

    /**
     * Stores what it is given, for the functions below. PHP does that by itself for parameters
     * marked "private" or "public", so there is nothing left to do here.
     *
     * @param \PDO               $pdo      Connection to the database
     * @param SettingsRepository $settings The shop's settings
     * @param LicenseKeys        $keys     License keys that are delivered together with the downloads
     */
    public function __construct(private readonly \PDO $pdo, private readonly SettingsRepository $settings, private readonly LicenseKeys $keys)
    {
    }

    // --------------------------------------------------------- files of a product

    /**
     * The files of a product, with how often each has been downloaded so far.
     *
     * @param int $productId Id of the product
     * @return array<int, array<string, mixed>>
     */
    public function files(int $productId): array
    {
        $stmt = $this->pdo->prepare('SELECT f.*, (SELECT COALESCE(SUM(download_count), 0) FROM order_downloads d WHERE d.product_file_id = f.id) AS downloads FROM product_files f WHERE f.product_id = ? ORDER BY f.id');
        $stmt->execute([$productId]);
        return $stmt->fetchAll();
    }

    /**
     * Names of the files in storage/incoming/. That folder is for files that are too big for an
     * upload in the browser: they are copied there, e.g. by FTP, and then chosen from a list.
     *
     * @return string[] Names of the files waiting in storage/incoming/
     */
    public function incoming(): array
    {
        $names = array_filter(scandir(self::INCOMING) ?: [], fn ($name) => $name[0] !== '.' && is_file(self::INCOMING . $name) && !is_link(self::INCOMING . $name));
        return array_values($names);
    }

    /**
     * Adds a file to a product, or puts it in the place of an earlier one
     * ($replaceId), which customers then get instead.
     *
     * @param int                         $productId Id of the product
     * @param array<string, mixed>|string $file      An entry of $_FILES, or a name from incoming()
     * @param int|null                    $replaceId Id of the file it replaces, null for an additional one
     * @return void
     * @throws \RuntimeException with a message for the admin
     */
    public function save(int $productId, array|string $file, ?int $replaceId = null): void
    {
        // On the disk a file gets a random name. So two files can have the same name, and nobody
        // can guess where one is.
        $old = $replaceId ? $this->file($replaceId, $productId) : null;
        $stored = bin2hex(random_bytes(16));
        // From the folder for big files: only a name from the list, never a path that somebody made
        // up.
        if (is_string($file)) {
            $name = in_array($file, $this->incoming(), true) ? $file : throw new \RuntimeException(__('admin.product_files.choose_file'));
            $ok = @rename(self::INCOMING . $name, self::DIR . $stored);
        } else {
            // Uploaded in the browser: explain what went wrong, if anything did.
            $name = (string)($file['name'] ?? '');
            $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
            if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                throw new \RuntimeException(__('admin.product_files.too_large', ['size' => formatFileSize(self::uploadLimit())]));
            }
            if ($error !== UPLOAD_ERR_OK || $name === '') {
                throw new \RuntimeException(__('admin.product_files.choose_file'));
            }
            $ok = Upload::move($file['tmp_name'], self::DIR . $stored);
        }
        // An empty file is a mistake, too.
        $size = $ok ? (int)filesize(self::DIR . $stored) : 0;
        if ($size === 0) {
            @unlink(self::DIR . $stored);
            throw new \RuntimeException(__($ok ? 'admin.product_files.empty' : 'admin.product_files.not_saved'));
        }
        $name = self::cleanName($name);
        // Only now, with the new file in place, delete the old one.
        if ($old) {
            $this->pdo->prepare('UPDATE product_files SET file_name = ?, stored_name = ?, file_size = ?, created_at = NOW() WHERE id = ?')->execute([$name, $stored, $size, $old['id']]);
            @unlink(self::DIR . $old['stored_name']);
        } else {
            $this->pdo->prepare('INSERT INTO product_files (product_id, file_name, stored_name, file_size) VALUES (?, ?, ?, ?)')->execute([$productId, $name, $stored, $size]);
        }
    }

    /**
     * Deletes a file of a product, from the database and from the disk.
     *
     * @param int $productId Id of the product
     * @param int $fileId    Id of the file
     * @return void
     */
    public function delete(int $productId, int $fileId): void
    {
        $file = $this->file($fileId, $productId);
        $this->pdo->prepare('DELETE FROM product_files WHERE id = ?')->execute([$fileId]);
        @unlink(self::DIR . $file['stored_name']);
    }

    /**
     * Before a product is deleted: its rows go by themselves, the files don't.
     *
     * @param int $productId Id of the product
     * @return void
     */
    public function deleteAll(int $productId): void
    {
        foreach ($this->files($productId) as $file) {
            $this->delete($productId, (int)$file['id']);
        }
        $this->keys->deleteUnsold($productId);
    }

    /**
     * Names of the files that are in the database but not on the disk, e.g. because they were
     * forgotten when the shop was moved. Customers could not download them.
     *
     * @return string[] Files the database knows but which are gone (for bin/shoprex doctor)
     */
    public function missing(): array
    {
        $rows = $this->pdo->query('SELECT file_name, stored_name FROM product_files')->fetchAll();
        return array_column(array_filter($rows, fn ($row) => !is_file(self::DIR . $row['stored_name'])), 'file_name');
    }

    /**
     * What PHP accepts in one upload, in bytes.
     *
     * @return int
     */
    public static function uploadLimit(): int
    {
        $limits = array_filter([iniBytes('upload_max_filesize'), iniBytes('post_max_size')]);
        return $limits ? min($limits) : PHP_INT_MAX;
    }

    /**
     * One file, if it belongs to this product.
     *
     * @param int $fileId    Id of the file
     * @param int $productId Id of the product
     * @return array<string, mixed>
     * @throws \RuntimeException
     */
    private function file(int $fileId, int $productId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM product_files WHERE id = ? AND product_id = ?');
        $stmt->execute([$fileId, $productId]);
        return $stmt->fetch() ?: throw new \RuntimeException(__('admin.product_files.not_found'));
    }

    /**
     * A name that every operating system accepts: characters with a special
     * meaning become "-", and it isn't too long.
     *
     * @param string $name Name of the file as it came
     * @return string
     */
    private static function cleanName(string $name): string
    {
        $name = trim((string)preg_replace('~[\x00-\x1f\x7f/\\\\:*?"<>|]+~u', '-', mb_scrub($name)), " .\t");
        $extension = pathinfo($name, PATHINFO_EXTENSION);
        return mb_strlen($name) <= 150 ? ($name ?: 'download') : mb_substr($name, 0, 120) . '.' . mb_substr($extension, 0, 20);
    }

    // ------------------------------------------------------- downloads of an order

    /**
     * Opens the downloads of an order and emails the link, once, if the order
     * has digital products and has been paid (or sent/completed by hand, e.g.
     * for a customer who pays on invoice). Call it after every change that
     * may lead to that, outside of a transaction.
     *
     * @param string $orderNumber Number of the order
     * @return void
     */
    public function release(string $orderNumber): void
    {
        $order = Order::findByNumber($orderNumber);
        if (!$order || $order->downloadsReleasedAt !== null || !self::entitled($order)) {
            return;
        }
        $items = $order->items();
        if (!array_filter($items, fn ($item) => $item['is_digital'])) {
            return;
        }
        // Nothing to send: the order is complete and the withdrawal period begins.
        $onlyDigital = needsShipping($items) ? 0 : 1;
        $days = $this->days();
        $stmt = $this->pdo->prepare(
            "UPDATE orders SET downloads_released_at = NOW(), downloads_until = IF(? > 0, NOW() + INTERVAL ? DAY, NULL), download_token = ?,
                    shipped_at = IF(? = 1, COALESCE(shipped_at, NOW()), shipped_at),
                    status = IF(? = 1 AND payment_status = 'paid' AND status IN ('pending', 'processing', 'paid', 'shipped'), 'completed', status)
             WHERE id = ? AND downloads_released_at IS NULL AND status NOT IN ('cancelled', 'refunded')"
        );
        $stmt->execute([$days, $days, self::newToken(), $onlyDigital, $onlyDigital, $order->id]);
        if ($stmt->rowCount() > 0) { // not already done by a payment notice arriving at the same moment
            $this->keys->assign($order->id);
            $this->send($orderNumber);
        }
    }

    /**
     * Adds license keys to a product. Orders that were waiting for one get it, and the customer an
     * email.
     *
     * @param int    $productId Id of the product
     * @param string $text      One key per line
     * @return int Number of new keys
     * @throws \RuntimeException with a message for the admin
     */
    public function addKeys(int $productId, string $text): int
    {
        $added = $this->keys->add($productId, $text);
        foreach ($this->keys->waitingOrders($productId) as $orderNumber) {
            if ($this->keys->assign(Order::findByNumber($orderNumber)->id)) {
                $this->sendKeys($orderNumber);
            }
        }
        return $added;
    }

    /**
     * Gives an order keys that staff have made for it, and emails them to the customer.
     *
     * @param Order  $order  The order
     * @param int    $itemId Id of the line in order_items
     * @param string $text   One key per line
     * @return bool Whether the email was sent
     * @throws \RuntimeException with a message for the admin
     */
    public function giveKeys(Order $order, int $itemId, string $text): bool
    {
        if (!in_array($this->state($order), ['open', 'expired'], true)) {
            throw new \RuntimeException(__('admin.order_downloads.not_open')); // e.g. not paid yet
        }
        $this->keys->give($order->id, $itemId, $text);
        return $this->sendKeys($order->orderNumber);
    }

    /**
     * Emails a customer the license keys that came after the downloads.
     *
     * @param string $orderNumber Number of the order
     * @return bool Whether the email was sent
     */
    private function sendKeys(string $orderNumber): bool
    {
        $order = Order::findByNumber($orderNumber);
        try {
            return I18n::withLanguage($order->language, fn () => Shop::during($order->shopId, fn () => Mailer::sendLicenseKeys($order, $this->keysOf($order))));
        } catch (\Throwable $e) {
            \ShopRex\Support\ErrorLog::write('License keys not sent', $e);
            return false;
        }
    }

    /**
     * The license keys of an order, as long as it is valid. Unlike the files they don't expire.
     *
     * @param Order $order The order
     * @return array<int, array{id: int, name: string, keys: string[], missing: int}>
     */
    public function keysOf(Order $order): array
    {
        return in_array($this->state($order), ['open', 'expired'], true) ? $this->keys->ofOrder($order->id) : [];
    }

    /**
     * Emails the download link (again). False if there is nothing to download or the email failed.
     *
     * @param string $orderNumber Number of the order
     * @return bool
     */
    public function send(string $orderNumber): bool
    {
        $order = Order::findByNumber($orderNumber);
        if (!$order || $this->state($order) !== 'open') {
            return false;
        }
        try {
            return I18n::withLanguage($order->language, fn () => Mailer::sendDownloads($order, $this->forOrder($order), $this->keysOf($order)));
        } catch (\Throwable $e) {
            \ShopRex\Support\ErrorLog::write('Download link not sent', $e);
            return false;
        }
    }

    /**
     * A new period, new counters and a new address; the old link stops working.
     *
     * @param Order $order The order
     * @return void
     */
    public function renew(Order $order): void
    {
        $days = $this->days();
        $this->pdo->prepare('UPDATE orders SET downloads_until = IF(? > 0, NOW() + INTERVAL ? DAY, NULL), download_token = ? WHERE id = ? AND downloads_released_at IS NOT NULL')
            ->execute([$days, $days, self::newToken(), $order->id]);
        $this->pdo->prepare('DELETE d FROM order_downloads d JOIN order_items i ON i.id = d.order_item_id WHERE i.order_id = ?')->execute([$order->id]);
    }

    /**
     * '' (no digital products), 'waiting' (for the payment), 'open', 'expired' or 'closed' (cancelled or refunded).
     *
     * @param Order $order The order
     * @return string
     */
    public function state(Order $order): string
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM order_items WHERE order_id = ? AND is_digital = 1 LIMIT 1');
        $stmt->execute([$order->id]);
        return match (true) {
            !$stmt->fetchColumn() => '',
            self::endedByRefund($order) => 'closed',
            $order->downloadsReleasedAt === null || !self::entitled($order) => 'waiting',
            $order->downloadsUntil !== null && !$this->inFuture($order->downloadsUntil) => 'expired',
            default => 'open',
        };
    }

    /**
     * Everything a customer may download for an order: one row per article and file, with how many
     * downloads are left (null = any number).
     *
     * @param Order $order The order
     * @return array<int, array<string, mixed>> Every file of every digital item, with download_count and left
     *     (null = no limit)
     */
    public function forOrder(Order $order): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT i.id AS item_id, i.product_name, i.option_summary, i.quantity, f.id AS file_id, f.file_name, f.stored_name, f.file_size,
                    COALESCE(d.download_count, 0) AS download_count, d.last_download_at
             FROM order_items i JOIN product_files f ON f.product_id = i.product_id
             LEFT JOIN order_downloads d ON d.order_item_id = i.id AND d.product_file_id = f.id
             WHERE i.order_id = ? AND i.is_digital = 1 ORDER BY i.id, f.id'
        );
        $stmt->execute([$order->id]);
        $limit = $this->limit();
        return array_map(fn ($row) => $row + ['left' => $limit ? max(0, $limit * (int)$row['quantity'] - (int)$row['download_count']) : null], $stmt->fetchAll());
    }

    /**
     * The order a download link belongs to. The pattern check saves asking the database about nonsense.
     *
     * @param string $token The code from the link in the email
     * @return Order|null
     */
    public static function findOrder(string $token): ?Order
    {
        if (!preg_match('/^[0-9a-f]{32}$/', $token)) {
            return null;
        }
        $stmt = db()->prepare('SELECT order_number FROM orders WHERE download_token = ? AND shop_id = ' . Shop::id());
        $stmt->execute([$token]);
        $number = $stmt->fetchColumn();
        return $number ? Order::findByNumber($number) : null;
    }

    /**
     * The file for one download, which is counted, or null if it may not be
     * downloaded (any more).
     *
     * @param Order $order  The order
     * @param int   $itemId Id of the order item
     * @param int   $fileId Id of the file
     * @param bool  $count  Whether this download counts towards the limit
     * @return array{path: string, name: string}|null
     */
    public function take(Order $order, int $itemId, int $fileId, bool $count = true): ?array
    {
        if ($this->state($order) !== 'open') {
            return null;
        }
        $rows = array_filter($this->forOrder($order), fn ($row) => (int)$row['item_id'] === $itemId && (int)$row['file_id'] === $fileId);
        $row = reset($rows);
        if (!$row || $row['left'] === 0) {
            return null;
        }
        $path = self::DIR . $row['stored_name'];
        if (!is_file($path)) {
            \ShopRex\Support\ErrorLog::write("the file \"{$row['file_name']}\" (product_files {$row['file_id']}) is missing in storage/downloads/");
            return null; // not the customer's fault, so it doesn't count
        }
        if ($count) {
            $limit = $this->limit() * (int)$row['quantity'];
            $this->pdo->prepare('INSERT IGNORE INTO order_downloads (order_item_id, product_file_id) VALUES (?, ?)')->execute([$itemId, $fileId]);
            $stmt = $this->pdo->prepare('UPDATE order_downloads SET download_count = download_count + 1, last_download_at = NOW() WHERE order_item_id = ? AND product_file_id = ? AND (? = 0 OR download_count < ?)');
            $stmt->execute([$itemId, $fileId, $limit, $limit]);
            if ($stmt->rowCount() === 0) {
                return null; // another request took the last one
            }
        }
        return ['path' => $path, 'name' => $row['file_name']];
    }

    /**
     * "up to 10 downloads per file · for 365 days after payment", or '' without limits.
     *
     * @return string
     */
    public function terms(): string
    {
        return implode(' · ', array_filter([
            $this->limit() ? __('download.limit', ['n' => $this->limit()]) : '',
            $this->days() ? __('download.days', ['n' => $this->days()]) : '',
        ]));
    }

    /**
     * May the customer download by now? Only if the order is paid, or staff sent it anyway.
     *
     * @param Order $order The order
     * @return bool
     */
    private static function entitled(Order $order): bool
    {
        return !self::endedByRefund($order) && ($order->paymentStatus === 'paid' || in_array($order->status, ['shipped', 'completed'], true));
    }

    /**
     * Was the order cancelled or the money sent back? Then the downloads are over.
     *
     * @param Order $order The order
     * @return bool
     */
    private static function endedByRefund(Order $order): bool
    {
        return in_array($order->status, ['cancelled', 'refunded'], true) || $order->paymentStatus === 'refunded';
    }

    /**
     * Is this point in time still to come?
     *
     * @param string $time Date and time, e.g. "2027-01-31 12:00"
     * @return bool
     */
    private function inFuture(string $time): bool
    {
        $stmt = $this->pdo->prepare('SELECT ? > NOW()'); // the database wrote it, so its clock decides
        $stmt->execute([$time]);
        return (bool)$stmt->fetchColumn();
    }

    /**
     * Downloads per file and piece bought; 0 = any number
     *
     * @return int
     */
    private function limit(): int
    {
        return max(0, (int)$this->settings->get('download_limit', '10'));
    }

    /**
     * 0 = for ever
     *
     * @return int
     */
    private function days(): int
    {
        return min(36500, max(0, (int)$this->settings->get('download_days', '365')));
    }

    /**
     * 32 random characters for a link that nobody can guess. random_bytes() is made for secrets.
     *
     * @return string
     */
    private static function newToken(): string
    {
        return bin2hex(random_bytes(16));
    }
}
