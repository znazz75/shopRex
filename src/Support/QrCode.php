<?php

namespace ShopRex\Support;

/**
 * Small QR code generator (ISO/IEC 18004: byte mode, error correction L,
 * versions 1-10), so that the secret for the two-factor sign-in never has to
 * be sent to a foreign service to draw it.
 */
final class QrCode
{
    /** Version => [error correction codewords per block, data codewords of each block, centres of the alignment patterns] */
    private const VERSIONS = [
        1 => [7, [19], []], 2 => [10, [34], [6, 18]], 3 => [15, [55], [6, 22]], 4 => [20, [80], [6, 26]], 5 => [26, [108], [6, 30]],
        6 => [18, [68, 68], [6, 34]], 7 => [20, [78, 78], [6, 22, 38]], 8 => [24, [97, 97], [6, 24, 42]], 9 => [30, [116, 116], [6, 26, 46]], 10 => [18, [68, 68, 69, 69], [6, 28, 50]],
    ];

    /**
     * The code as an SVG image, or null if the text is too long.
     *
     * @param string $text   What the code contains
     * @param int    $pixels Width and height of the image
     * @return string|null
     */
    public static function svg(string $text, int $pixels = 220): ?string
    {
        $matrix = self::matrix($text);
        if (!$matrix) {
            return null;
        }
        $size = count($matrix) + 8; // with the quiet zone
        $path = '';
        foreach ($matrix as $y => $row) {
            foreach ($row as $x => $dark) {
                $path .= $dark ? 'M' . ($x + 4) . ' ' . ($y + 4) . 'h1v1h-1z' : '';
            }
        }
        return "<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"$pixels\" height=\"$pixels\" viewBox=\"0 0 $size $size\" shape-rendering=\"crispEdges\" role=\"img\" aria-label=\"QR code\"><path fill=\"#fff\" d=\"M0 0h{$size}v{$size}H0z\"/><path d=\"$path\"/></svg>";
    }

    /**
     * Draws a text as a QR code: a grid of rows with true for dark. Null if the text is too long.
     *
     * The steps follow the standard ISO/IEC 18004, and the numbers in this class come from its
     * tables.
     *
     * @param string $text What the code contains
     * @return array<int, bool[]>|null Rows of dark (true) and light modules.
     */
    public static function matrix(string $text): ?array
    {
        // Take the smallest size ("version") with enough room for the text.
        foreach (self::VERSIONS as $version => [$ecLength, $blocks, $align]) {
            $lengthBits = $version < 10 ? 8 : 16;
            if (4 + $lengthBits + 8 * strlen($text) <= 8 * array_sum($blocks)) {
                // "0100" announces bytes, then follow the length and the text itself, all as 0 and
                // 1.
                $bits = '0100' . str_pad(decbin(strlen($text)), $lengthBits, '0', STR_PAD_LEFT);
                foreach (str_split($text) as $char) {
                    $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
                }
                return self::draw($version, $align, self::interleave($bits, $blocks, $ecLength));
            }
        }
        return null;
    }

    /**
     * Pads the data, adds the error correction and mixes the blocks.
     *
     * @param string $bits     The data as text of 0 and 1
     * @param int[]  $blocks   Number of data bytes in each block
     * @param int    $ecLength Number of correction bytes per block
     * @return string
     */
    private static function interleave(string $bits, array $blocks, int $ecLength): string
    {
        $capacity = array_sum($blocks);
        // Mark the end and fill up to whole bytes, and then to the full size with two fixed bytes
        // in turn, as the standard says.
        $bits .= str_repeat('0', min(4, $capacity * 8 - strlen($bits)));
        $bits = str_pad($bits, (int)(ceil(strlen($bits) / 8) * 8), '0');
        $codewords = array_map('bindec', str_split($bits, 8));
        for ($i = 0; count($codewords) < $capacity; $i++) {
            $codewords[] = $i % 2 ? 17 : 236;
        }
        // Divide the data into blocks, each with its own correction. So damage in one place doesn't
        // destroy everything.
        $data = $ec = [];
        foreach ($blocks as $length) {
            $data[] = $block = array_splice($codewords, 0, $length);
            $ec[] = self::errorCorrection($block, $ecLength);
        }
        // Write the first byte of every block, then the second of every block, and so on.
        // Neighbouring bytes end up far apart.
        $out = '';
        foreach ([$data, $ec] as $part) {
            for ($i = 0; $i < max(array_map('count', $part)); $i++) {
                foreach ($part as $block) {
                    $out .= isset($block[$i]) ? str_pad(decbin($block[$i]), 8, '0', STR_PAD_LEFT) : '';
                }
            }
        }
        return $out;
    }

    /**
     * Reed-Solomon over GF(256).
     *
     * @param int[] $data   The data bytes
     * @param int   $length Number of correction bytes
     * @return int[]
     */
    public static function errorCorrection(array $data, int $length): array
    {
        // In GF(256), adding is XOR, and multiplying is done bit by bit. Results always stay
        // between 0 and 255.
        $multiply = function (int $a, int $b): int {
            for ($r = 0; $b; $b >>= 1) {
                $r ^= $b & 1 ? $a : 0;
                $a = $a << 1 ^ ($a & 128 ? 0x11D : 0);
            }
            return $r;
        };
        // The generator: a polynomial that depends only on the number of correction bytes
        $generator = [1];
        for ($i = 0, $root = 1; $i < $length; $i++, $root = $multiply($root, 2)) {
            $next = [...$generator, 0];
            foreach ($generator as $k => $factor) {
                $next[$k + 1] ^= $multiply($factor, $root);
            }
            $generator = $next;
        }
        // Divide the data by it. What remains at the end is the correction.
        $rest = [...$data, ...array_fill(0, $length, 0)];
        foreach (array_keys($data) as $i) {
            $lead = $rest[$i];
            foreach ($generator as $k => $factor) {
                $rest[$i + $k] ^= $multiply($factor, $lead);
            }
        }
        return array_slice($rest, count($data));
    }

    /**
     * Places the bits on the grid and returns it, true = dark. The corner marks
     * and lines come first, then the data fills what is left.
     *
     * @param int    $version Size of the code: 1 is 21 modules wide, each further one 4 more
     * @param int[]  $align   Positions of the small alignment marks
     * @param string $bits    The data as text of 0 and 1
     * @return array<int, bool[]>
     */
    private static function draw(int $version, array $align, string $bits): array
    {
        // null = still free. The next steps place the fixed parts.
        $size = 17 + 4 * $version;
        $grid = array_fill(0, $size, array_fill(0, $size, null));
        $set = function (int $x, int $y, bool $dark) use (&$grid, $size) {
            if ($x >= 0 && $y >= 0 && $x < $size && $y < $size) {
                $grid[$y][$x] = $dark;
            }
        };
        // The three big squares in the corners, with the light border around them
        foreach ([[3, 3], [$size - 4, 3], [3, $size - 4]] as [$cx, $cy]) {
            for ($y = -4; $y <= 4; $y++) {
                for ($x = -4; $x <= 4; $x++) {
                    $set($cx + $x, $cy + $y, !in_array(max(abs($x), abs($y)), [2, 4], true));
                }
            }
        }
        // The small squares, which help with a distorted picture
        foreach ($align as $cy) {
            foreach ($align as $cx) {
                if ($grid[$cy][$cx] === null) { // not on top of a corner
                    for ($y = -2; $y <= 2; $y++) {
                        for ($x = -2; $x <= 2; $x++) {
                            $set($cx + $x, $cy + $y, max(abs($x), abs($y)) !== 1);
                        }
                    }
                }
            }
        }
        // Two dotted lines between the corners, by which a camera counts the rows and columns
        for ($i = 8; $i < $size - 8; $i++) {
            $grid[6][$i] = $grid[$i][6] = $i % 2 === 0;
        }
        // Large codes also contain their version number, twice.
        if ($version >= 7) {
            $info = $version << 12 | self::remainder($version << 12, 0x1F25, 12);
            for ($i = 0; $i < 18; $i++) {
                [$a, $b] = [intdiv($i, 3), $size - 11 + $i % 3];
                $grid[$a][$b] = $grid[$b][$a] = (bool)($info >> $i & 1);
            }
        }
        self::format($grid, $size, 0); // reserves the places

        // The data runs in two columns at a time, up and down, from the right
        $free = [];
        for ($right = $size - 1, $up = true; $right > 0; $right -= 2, $up = !$up) {
            $right -= $right === 6 ? 1 : 0;
            for ($i = 0; $i < $size; $i++) {
                $y = $up ? $size - 1 - $i : $i;
                foreach ([$right, $right - 1] as $x) {
                    if ($grid[$y][$x] === null) {
                        $free[] = [$x, $y];
                    }
                }
            }
        }
        // Large areas of one colour are hard to read. So part of the grid is inverted by one of
        // eight patterns ("masks"). Try them all and keep the best.
        $best = null;
        for ($mask = 0; $mask < 8; $mask++) {
            $try = $grid;
            foreach ($free as $i => [$x, $y]) {
                $try[$y][$x] = (($bits[$i] ?? '0') === '1') !== self::masked($mask, $x, $y);
            }
            self::format($try, $size, $mask);
            $penalty = self::penalty($try, $size);
            if (!$best || $penalty < $best[0]) {
                $best = [$penalty, $try];
            }
        }
        return $best[1];
    }

    /**
     * Does this mask pattern invert the module (the small square) at x, y? The
     * eight formulas are part of the QR standard.
     *
     * @param int $mask Number of the mask pattern, 0 to 7
     * @param int $x    Column of the module
     * @param int $y    Row of the module
     * @return bool
     */
    private static function masked(int $mask, int $x, int $y): bool
    {
        return 0 === match ($mask) {
            0 => ($x + $y) % 2,
            1 => $y % 2,
            2 => $x % 3,
            3 => ($x + $y) % 3,
            4 => (intdiv($y, 2) + intdiv($x, 3)) % 2,
            5 => $x * $y % 2 + $x * $y % 3,
            6 => ($x * $y % 2 + $x * $y % 3) % 2,
            7 => (($x + $y) % 2 + $x * $y % 3) % 2,
        };
    }

    /**
     * Writes down which mask and error correction are used. It is stored twice, in
     * case one place is unreadable.
     *
     * @param array<int, bool[]> $grid Rows of modules, true = dark
     * @param int                $size Width of the code in modules
     * @param int                $mask Number of the mask pattern, 0 to 7
     * @return void
     */
    private static function format(array &$grid, int $size, int $mask): void
    {
        $data = 1 << 3 | $mask; // 01 = error correction L
        $info = ($data << 10 | self::remainder($data << 10, 0x537, 10)) ^ 0x5412;
        for ($i = 0; $i < 15; $i++) {
            $dark = (bool)($info >> $i & 1);
            $grid[$i < 6 ? $i : ($i < 8 ? $i + 1 : $size - 15 + $i)][8] = $dark;
            $grid[8][$i < 8 ? $size - 1 - $i : ($i < 9 ? 7 : 14 - $i)] = $dark;
        }
        $grid[$size - 8][8] = true;
    }

    /**
     * The remainder of a division without carrying, done with XOR (^). It serves
     * as a checksum that the reader calculates as well.
     *
     * @param int $value   The number to divide
     * @param int $divisor What to divide by
     * @param int $degree  Number of digits of the remainder
     * @return int
     */
    private static function remainder(int $value, int $divisor, int $degree): int
    {
        for ($bit = 24; $bit >= $degree; $bit--) {
            $value ^= $value >> $bit & 1 ? $divisor << $bit - $degree : 0;
        }
        return $value;
    }

    /**
     * Lower is easier to read for a camera.
     *
     * @param array<int, bool[]> $grid Rows of modules, true = dark
     * @param int                $size Width of the code in modules
     * @return int
     */
    private static function penalty(array $grid, int $size): int
    {
        $penalty = 0;
        $dark = 0;
        // All rows and all columns as text, which makes patterns easy to find
        $lines = [];
        for ($i = 0; $i < $size; $i++) {
            $lines[] = implode(array_map(fn ($m) => (int)$m, $grid[$i]));
            $lines[] = implode(array_map(fn ($m) => (int)$m, array_column($grid, $i)));
            $dark += array_sum($grid[$i]);
        }
        // Points for five or more of the same colour in a row, and for anything that looks like a
        // corner
        foreach ($lines as $line) {
            preg_match_all('/0{5,}|1{5,}/', $line, $runs);
            foreach ($runs[0] as $run) {
                $penalty += strlen($run) - 2;
            }
            $penalty += 40 * preg_match_all('/(?=10111010000|00001011101)/', $line);
        }
        // Points for squares of 2 x 2 in one colour
        for ($y = 1; $y < $size; $y++) {
            for ($x = 1; $x < $size; $x++) {
                $penalty += $grid[$y][$x] === $grid[$y - 1][$x] && $grid[$y][$x] === $grid[$y][$x - 1] && $grid[$y][$x] === $grid[$y - 1][$x - 1] ? 3 : 0;
            }
        }
        // Points if dark and light are not about equal
        return $penalty + 10 * (int)floor(abs($dark / $size ** 2 - 0.5) * 20);
    }
}
