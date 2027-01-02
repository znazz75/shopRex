<?php

namespace ShopRex\Services;

use ShopRex\Support\ImageCleaner;
use ShopRex\Support\Thumbnails;
use ShopRex\Support\Upload;

/** The image files of products and categories in uploads/products/. */
final class ProductImages
{
    public const MAX_SIZE = 8 * 1024 * 1024;
    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];

    /**
     * Stores what it is given, for the functions below. PHP does that by itself for parameters
     * marked "private" or "public", so there is nothing left to do here.
     *
     * @param \PDO $pdo Connection to the database
     */
    public function __construct(private readonly \PDO $pdo)
    {
    }

    /**
     * One entry per file of a field like name="images[]"; a field left empty gives none.
     *
     * @param array<string, mixed>|null $field Entry of $_FILES, null if nothing was sent
     * @return array<int, array<string, mixed>>
     */
    public static function uploads(?array $field): array
    {
        if (!$field || !is_array($field['name'] ?? null)) {
            return $field && ($field['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE ? [$field] : [];
        }
        $files = [];
        foreach (array_keys($field['name']) as $i) {
            if (is_string($field['name'][$i]) && $field['error'][$i] !== UPLOAD_ERR_NO_FILE) {
                $files[] = ['name' => $field['name'][$i], 'tmp_name' => $field['tmp_name'][$i], 'size' => $field['size'][$i], 'error' => $field['error'][$i]];
            }
        }
        return $files;
    }

    /**
     * What one image may have at most, in bytes.
     *
     * @return int
     */
    public static function limit(): int
    {
        return min(self::MAX_SIZE, Downloads::uploadLimit());
    }

    /**
     * Checks an uploaded image and stores it under a new name.
     *
     * The type comes from the file's content, not from its name: a script
     * named photo.jpg must not get in (docs/SECURITY_AUDIT.md finding #6).
     *
     * @param array<string, mixed> $file   Entry of $_FILES
     * @param string               $prefix Beginning of the file name
     * @return string
     * @throws \RuntimeException saying what is wrong with it
     */
    public function store(array $file, string $prefix): string
    {
        $name = (string)($file['name'] ?? '');
        $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        // getimagesize() looks into the file. TYPES knows which kinds are allowed and which ending
        // they get.
        $type = $error === UPLOAD_ERR_OK ? self::TYPES[@getimagesize($file['tmp_name'])['mime'] ?? ''] ?? null : null;
        // Explain the reason: an error on the server, or a file that is too big or not an image.
        if (!$type || $file['size'] > self::MAX_SIZE) {
            $unreadable = $error !== UPLOAD_ERR_OK && !in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
            throw new \RuntimeException($unreadable ? __('admin.product_images.save_upload_error') : __('admin.product_images.file_requirements', ['name' => $name, 'size' => formatFileSize(self::limit())]));
        }
        if (!is_dir(UPLOAD_DIR)) {
            mkdir(UPLOAD_DIR, 0755, true);
        }
        // A random name, so that an upload never replaces another image.
        $stored = $prefix . '-' . bin2hex(random_bytes(8)) . '.' . $type;
        if (!Upload::move($file['tmp_name'], UPLOAD_DIR . $stored)) {
            throw new \RuntimeException(__('admin.product_images.save_upload_error'));
        }
        // Photos can contain the place where they were taken. Remove such data.
        ImageCleaner::clean(UPLOAD_DIR . $stored);
        return $stored;
    }

    /**
     * Adds images to a product; the first one it ever gets is its main image.
     *
     * @param int                              $productId   Id of the product
     * @param array<int, array<string, mixed>> $files       Entries of $_FILES
     * @param string                           $description Text for people who can't see the image
     * @param array<int, int>                  $ids         Receives the ids of the new images
     * @return string[] What went wrong
     */
    public function add(int $productId, array $files, string $description = '', array &$ids = []): array
    {
        $errors = [];
        // One bad file doesn't stop the others; its message is collected.
        foreach (array_values($files) as $number => $file) {
            try {
                $stored = $this->store($file, 'product-' . $productId);
            } catch (\RuntimeException $e) {
                $errors[] = $e->getMessage();
                continue;
            }
            // The new image goes to the end. If there is none yet (NULL), it becomes the main
            // image.
            $last = $this->pdo->prepare('SELECT MAX(sort_order) FROM product_images WHERE product_id = ?');
            $last->execute([$productId]);
            $last = $last->fetchColumn();
            $this->pdo->prepare('INSERT INTO product_images (product_id, image_path, description, sort_order, is_primary) VALUES (?, ?, ?, ?, ?)')
                ->execute([$productId, $stored, mb_substr($description, 0, 255), $last === null ? 0 : (int)$last + 1, $last === null ? 1 : 0]);
            $ids[$number] = (int)$this->pdo->lastInsertId();
        }
        return $errors;
    }

    /**
     * Copies of a product's images for another product.
     *
     * @param int $fromId Id of the product to copy from
     * @param int $toId   Id of the product that gets the copies
     * @return array<int, int> old id => new id
     */
    public function copyAll(int $fromId, int $toId): array
    {
        $images = $this->pdo->prepare('SELECT * FROM product_images WHERE product_id = ? ORDER BY sort_order, id');
        $images->execute([$fromId]);
        $ids = [];
        foreach ($images->fetchAll() as $image) {
            $old = (int)$image['id'];
            unset($image['id']);
            $image['product_id'] = $toId;
            // An image can have two files: the original and the cut version.
            foreach (['image_path', 'cropped_path'] as $column) {
                if ($image[$column]) {
                    $copy = 'product-' . $toId . '-' . bin2hex(random_bytes(8)) . '.' . pathinfo($image[$column], PATHINFO_EXTENSION);
                    if (!@copy(UPLOAD_DIR . $image[$column], UPLOAD_DIR . $copy)) {
                        continue 2; // the file is missing, so there is nothing to copy
                    }
                    $image[$column] = $copy;
                }
            }
            $this->pdo->prepare('INSERT INTO product_images (' . implode(', ', array_keys($image)) . ') VALUES (' . implode(', ', array_fill(0, count($image), '?')) . ')')->execute(array_values($image));
            $ids[$old] = (int)$this->pdo->lastInsertId();
        }
        return $ids;
    }

    /**
     * Deletes stored files together with their smaller copies.
     *
     * @param string|null ...$files The file names, null is skipped
     * @return void
     */
    public static function remove(?string ...$files): void
    {
        foreach (array_filter($files) as $file) {
            $path = UPLOAD_DIR . basename($file);
            if (is_file($path)) {
                @unlink($path);
            }
            Thumbnails::forget($file);
        }
    }
}
