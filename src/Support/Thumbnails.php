<?php

namespace ShopRex\Support;

/**
 * Smaller copies of product images, so that a list of products doesn't load
 * every photo in full size. A copy is made when a browser first asks for it
 * (Controllers\Storefront\FileController) and is an ordinary file from then
 * on. uploads/products/thumbs/ can be emptied at any time.
 */
final class Thumbnails
{
    /** Widths offered to the browser, which picks one that suits its screen. */
    public const WIDTHS = [200, 400, 800];

    private const TYPES = ['image/jpeg' => ['imagecreatefromjpeg', 'imagejpeg', 82], 'image/png' => ['imagecreatefrompng', 'imagepng', 6], 'image/webp' => ['imagecreatefromwebp', 'imagewebp', 82]];

    /**
     * src, srcset and sizes attributes for a file in uploads/products/.
     *
     * @param string $file  File name below uploads/products/
     * @param string $sizes Value of the sizes attribute: how wide the image is shown
     * @return string
     */
    public static function attributes(string $file, string $sizes): string
    {
        $url = fn (int $width) => uploadUrl() . 'thumbs/' . $width . '/' . rawurlencode($file);
        return 'src="' . e($url(400)) . '" srcset="' . e(implode(', ', array_map(fn ($width) => $url($width) . ' ' . $width . 'w', self::WIDTHS))) . '" sizes="' . e($sizes) . '"';
    }

    /**
     * Path of the copy, made now if need be; null if this image can't be reduced (the original has to do then).
     *
     * @param string $file  File name below uploads/products/
     * @param int    $width Width in pixels
     * @return string|null
     */
    public static function make(string $file, int $width): ?string
    {
        $source = UPLOAD_DIR . $file;
        // Only the widths the shop uses, and only a plain file name. Otherwise somebody could fill
        // the disk or reach other folders.
        if (!in_array($width, self::WIDTHS, true) || basename($file) !== $file || !is_file($source)) {
            return null;
        }
        $target = UPLOAD_DIR . "thumbs/$width/$file";
        // Made before: done.
        if (is_file($target)) {
            return $target;
        }
        $info = @getimagesize($source);
        $type = self::TYPES[$info['mime'] ?? ''] ?? null;
        // No known image type, too large for the memory, or the folder can't be created
        if (!$type || !function_exists($type[0]) || $info[0] * $info[1] > 50_000_000 || (!is_dir(dirname($target)) && !@mkdir(dirname($target), 0775, true) && !is_dir(dirname($target)))) {
            return null;
        }
        // Under another name first: a second visitor must not get half a file.
        $temporary = $target . '.' . bin2hex(random_bytes(4));
        // A small image is copied as it is: making it bigger would only blur it.
        if ($info[0] <= $width) {
            $saved = @copy($source, $temporary);
        } else {
            $image = @$type[0]($source);
            if (!$image) {
                return null;
            }
            // Keep the proportions, and keep transparent areas transparent.
            $height = max(1, (int)round($info[1] * $width / $info[0]));
            $small = imagecreatetruecolor($width, $height);
            imagealphablending($small, false);
            imagesavealpha($small, true);
            imagecopyresampled($small, $image, 0, 0, 0, 0, $width, $height, $info[0], $info[1]);
            $saved = @$type[1]($small, $temporary, $type[2]);
        }
        // Renaming happens in one step, so the image is either there completely or not at all.
        if (!$saved || !@rename($temporary, $target)) {
            @unlink($temporary);
            return null;
        }
        return $target;
    }

    /**
     * When an image is deleted or replaced.
     *
     * @param string $file File name below uploads/products/
     * @return void
     */
    public static function forget(string $file): void
    {
        foreach (self::WIDTHS as $width) {
            $copy = UPLOAD_DIR . "thumbs/$width/" . basename($file);
            if (is_file($copy)) {
                @unlink($copy);
            }
        }
    }
}
