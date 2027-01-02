<?php

namespace ShopRex\Support;

/**
 * Removes what an uploaded photo says about itself: phones store where and
 * when a picture was taken, and everybody can download the images of a shop.
 *
 * The picture itself stays as it is, without another loss of quality. Only a
 * photo that is stored lying on its side is turned and saved again, because
 * the note how to turn it goes away with the rest.
 */
final class ImageCleaner
{
    /**
     * Cleans the file in place. Files it doesn't understand are left alone.
     *
     * @param string $path Path of the image
     * @return void
     */
    public static function clean(string $path): void
    {
        // The first bytes of a file tell what it is; the name could say anything.
        $data = (string)file_get_contents($path);
        if (str_starts_with($data, "\xFF\xD8")) {
            // A phone often saves photos lying on their side, with a note how to turn them. That
            // note is about to be removed, so turn the image itself. Saving it anew also drops the
            // hidden data.
            $orientation = self::orientation($data);
            if ($orientation > 1 && self::turn($path, $orientation)) {
                return;
            }
            $clean = self::jpeg($data);
        } elseif (str_starts_with($data, "\x89PNG\r\n\x1a\n")) {
            $clean = self::png($data);
        } elseif (str_starts_with($data, 'RIFF') && substr($data, 8, 4) === 'WEBP') {
            $clean = self::webp($data);
        } else {
            return;
        }
        // Only write if something has changed.
        if ($clean !== null && $clean !== $data) {
            file_put_contents($path, $clean);
        }
    }

    /**
     * The segments of a JPEG before the picture: [marker, content][], and where the picture starts. Null if damaged.
     *
     * @param string $data Content of the image file
     * @return array{0: array<int, array{0: int, 1: string}>, 1: int}|null
     */
    private static function segments(string $data): ?array
    {
        $segments = [];
        $at = 2;
        while (true) {
            if (($data[$at] ?? '') !== "\xFF") {
                return null;
            }
            $marker = ord($data[$at + 1] ?? "\0");
            if ($marker === 0xFF) { // filler
                $at++;
                continue;
            }
            if ($marker === 0xDA) { // from here on it is the picture
                return [$segments, $at];
            }
            $length = unpack('n', substr($data, $at + 2, 2) . "\0\0")[1];
            if ($length < 2 || $at + 2 + $length > strlen($data)) {
                return null;
            }
            $segments[] = [$marker, substr($data, $at + 4, $length - 2)];
            $at += 2 + $length;
        }
    }

    /**
     * A JPEG without its hidden data. The file is a row of segments, each starting
     * with a marker; only those needed for the picture are kept. Null if the file
     * can't be understood.
     *
     * @param string $data Content of the image file
     * @return string|null
     */
    private static function jpeg(string $data): ?string
    {
        [$segments, $picture] = self::segments($data) ?? [null, 0];
        if ($segments === null) {
            return null;
        }
        $clean = "\xFF\xD8";
        foreach ($segments as [$marker, $content]) {
            // APP0 (JFIF), APP2 (colour profile) and APP14 (colour model) matter for the colours.
            $note = ($marker >= 0xE0 && $marker <= 0xEF && !in_array($marker, [0xE0, 0xE2, 0xEE], true)) || $marker === 0xFE;
            if (!$note && !($marker === 0xE2 && !str_starts_with($content, 'ICC_PROFILE'))) {
                $clean .= "\xFF" . chr($marker) . pack('n', strlen($content) + 2) . $content;
            }
        }
        // Some phones append a second picture with notes of its own.
        $end = strrpos($data, "\xFF\xD9");
        $next = strpos($data, "\xFF\xD9\xFF\xD8", $picture);
        return $clean . substr($data, $picture, ($next !== false ? $next : ($end ?: strlen($data) - 2)) + 2 - $picture);
    }

    /**
     * 1 to 8, see the EXIF standard; 1 = upright
     *
     * @param string $data Content of the image file
     * @return int
     */
    private static function orientation(string $data): int
    {
        // The note is in the block called Exif. Its content is built like a TIFF file.
        foreach (self::segments($data)[0] ?? [] as [$marker, $content]) {
            if ($marker !== 0xE1 || !str_starts_with($content, "Exif\0\0")) {
                continue;
            }
            $tiff = substr($content, 6) . str_repeat("\0", 16);
            // "II" or "MM" says in which order the bytes of a number are stored.
            [$short, $long] = str_starts_with($tiff, 'II') ? ['v', 'V'] : ['n', 'N'];
            // Go through the entries, each 12 bytes long, until number 0x0112: the orientation.
            $at = unpack($long, substr($tiff, 4, 4))[1];
            $count = $at + 2 < strlen($tiff) ? unpack($short, substr($tiff, $at, 2))[1] : 0;
            for ($i = 0; $i < $count && $at + 14 + $i * 12 <= strlen($tiff); $i++) {
                $entry = substr($tiff, $at + 2 + $i * 12, 12);
                if (unpack($short, $entry)[1] === 0x0112) {
                    $value = unpack($short, substr($entry, 8, 2))[1];
                    return $value >= 1 && $value <= 8 ? $value : 1;
                }
            }
        }
        return 1;
    }

    /**
     * Turns the picture itself the way its hidden data asked for, since that hint
     * is removed. Returns whether it worked.
     *
     * @param string $path        Path of the image
     * @param int    $orientation 1 to 8, see orientation()
     * @return bool
     */
    private static function turn(string $path, int $orientation): bool
    {
        $size = @getimagesize($path);
        if (!$size || $size[0] * $size[1] > 50_000_000 || !function_exists('imagecreatefromjpeg')) {
            return false;
        }
        $image = @imagecreatefromjpeg($path);
        if (!$image) {
            return false;
        }
        $angle = [3 => 180, 4 => 180, 5 => 270, 6 => 270, 7 => 90, 8 => 90][$orientation] ?? 0;
        $image = $angle ? imagerotate($image, $angle, 0) : $image;
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }
        return imagejpeg($image, $path, 92);
    }

    /**
     * A PNG without its hidden data. The file is a row of blocks: length, type,
     * content, checksum. unpack('N') reads a number of four bytes.
     *
     * @param string $data Content of the image file
     * @return string|null
     */
    private static function png(string $data): ?string
    {
        $clean = substr($data, 0, 8);
        for ($at = 8; $at + 12 <= strlen($data); $at += 12 + $length) {
            $length = unpack('N', substr($data, $at, 4))[1];
            $type = substr($data, $at + 4, 4);
            if ($at + 12 + $length > strlen($data)) {
                return null;
            }
            if (!in_array($type, ['eXIf', 'tEXt', 'zTXt', 'iTXt', 'tIME'], true)) {
                $clean .= substr($data, $at, 12 + $length);
            }
            if ($type === 'IEND') {
                return $clean;
            }
        }
        return null;
    }

    /**
     * A WebP without its hidden data. Blocks like in a PNG, but with the type
     * first, and filled up to an even length.
     *
     * @param string $data Content of the image file
     * @return string|null
     */
    private static function webp(string $data): ?string
    {
        $clean = '';
        // Each block: four letters for the type, four bytes for the length, then the content
        for ($at = 12; $at + 8 <= strlen($data); $at += 8 + $length + $length % 2) {
            $type = substr($data, $at, 4);
            $length = unpack('V', substr($data, $at + 4, 4))[1];
            // The file ends too early, so it is damaged. Leave it alone.
            if ($at + 8 + $length > strlen($data)) {
                return null;
            }
            $chunk = str_pad(substr($data, $at, 8 + $length), 8 + $length + $length % 2, "\0");
            if ($type === 'VP8X') {
                $chunk[8] = chr(ord($chunk[8]) & ~0x0C); // no longer contains EXIF or XMP
            }
            if ($type !== 'EXIF' && $type !== 'XMP ') {
                $clean .= $chunk;
            }
        }
        // Put a new head in front, with the new length.
        return 'RIFF' . pack('V', strlen($clean) + 4) . 'WEBP' . $clean;
    }
}
