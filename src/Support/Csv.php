<?php

namespace ShopRex\Support;

use ShopRex\Services\I18n;

/**
 * CSV files for spreadsheets. German and French programs expect semicolons
 * and decimal commas, English ones commas and points; reading accepts both.
 */
final class Csv
{
    /**
     * @param string[]                         $header The column names
     * @param iterable<int, array<int, mixed>> $rows   Floats become numbers, everything else text.
     * @return string
     */
    public static function write(array $header, iterable $rows): string
    {
        $comma = I18n::current() !== 'en';
        $file = fopen('php://temp', 'r+');
        fwrite($file, "\u{FEFF}"); // tells Excel that this is UTF-8
        foreach ((function () use ($header, $rows) {
            yield $header;
            yield from $rows;
        })() as $row) {
            fputcsv($file, array_map(fn ($v) => match (true) {
                is_float($v) => str_replace('.', $comma ? ',' : '.', rtrim(rtrim(number_format($v, 4, '.', ''), '0'), '.')),
                is_int($v), $v === null => (string)$v,
                default => self::guard((string)$v),
            }, $row), $comma ? ';' : ',', '"', '');
        }
        rewind($file);
        return (string)stream_get_contents($file);
    }

    /**
     * A cell beginning with = + - @ would be run as a formula; the apostrophe marks it as text.
     *
     * @param string $text Content of the cell
     * @return string
     */
    private static function guard(string $text): string
    {
        return preg_match('/^[=+\-@\t\r]/', $text) ? "'" . $text : $text;
    }

    /**
     * @param string $content The whole content
     * @return array{0: string[], 1: array<int, array<string, string>>} Column names and the rows, each with these
     *     names as keys
     * @throws \RuntimeException if this is no readable table
     */
    public static function read(string $content): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        if (!mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252'); // older Excel versions
        }
        $first = strtok($content, "\r\n") ?: '';
        $separator = substr_count($first, ';') >= substr_count($first, ',') ? ';' : ',';
        $separator = substr_count($first, "\t") > substr_count($first, $separator) ? "\t" : $separator;
        $file = fopen('php://temp', 'r+');
        fwrite($file, $content);
        rewind($file);
        $header = array_map(fn ($name) => strtolower(trim((string)$name)), fgetcsv($file, null, $separator, '"', '') ?: []);
        $rows = [];
        while (($row = fgetcsv($file, null, $separator, '"', '')) !== false) {
            if ($row !== [null] && implode('', $row) !== '') {
                $row = array_map(fn ($v) => preg_replace("/^'(?=[=+\\-@\t\r])/", '', trim((string)$v)), $row);
                $rows[] = array_combine($header, array_slice(array_pad($row, count($header), ''), 0, count($header)));
            }
        }
        if (count(array_unique($header)) !== count($header) || in_array('', $header, true)) {
            throw new \RuntimeException(__('admin.import.bad_header'));
        }
        return [$header, $rows];
    }

    /**
     * "1.234,50", "1,234.50" and "1234.5" are all the same number; null if it is none.
     *
     * @param string $text Content of the cell
     * @return float|null
     */
    public static function number(string $text): ?float
    {
        $text = str_replace([' ', "\u{A0}", "\u{202F}", "'"], '', $text);
        $decimal = max((int)strrpos($text, ','), (int)strrpos($text, '.'));
        if ($decimal) {
            $text = str_replace([',', '.'], '', substr($text, 0, $decimal)) . '.' . substr($text, $decimal + 1);
        }
        return is_numeric($text) ? (float)$text : null;
    }

    /**
     * An answer that the browser saves as a file. "no-store" keeps the content out of its cache.
     *
     * @param string $content The whole content
     * @param string $name    File name for saving it
     * @return \ShopRex\Core\Response
     */
    public static function download(string $content, string $name): \ShopRex\Core\Response
    {
        return \ShopRex\Core\Response::html($content)->withHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->withHeader('Content-Disposition', 'attachment; filename="' . $name . '-' . date('Y-m-d') . '.csv"')->withHeader('Cache-Control', 'no-store');
    }
}
