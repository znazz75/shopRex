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
     * Turns rows into the text of a CSV file that Excel and similar programs open correctly.
     *
     * With a comma as decimal sign, as in German or French, the columns are separated by
     * semicolons, because the comma is taken.
     *
     * @param string[]                         $header The column names
     * @param iterable<int, array<int, mixed>> $rows   Floats become numbers, everything else text.
     * @return string
     */
    public static function write(array $header, iterable $rows): string
    {
        $comma = I18n::current() !== 'en';
        // php://temp is a file that only exists in memory (or in a temporary place, if it gets
        // large).
        $file = fopen('php://temp', 'r+');
        fwrite($file, "\u{FEFF}"); // tells Excel that this is UTF-8
        // The column names first, then all rows. "yield" hands them over one at a time.
        foreach ((function () use ($header, $rows) {
            yield $header;
            yield from $rows;
        })() as $row) {
            // Write numbers the way the language does, and text so that Excel doesn't take it for a
            // formula.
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
     * Reads a CSV file and returns the column names and the rows. It finds out by itself how the
     * file is written, because every program does it a little differently.
     *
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
        // Which separator? The one that appears most often in the first line.
        $first = strtok($content, "\r\n") ?: '';
        $separator = substr_count($first, ';') >= substr_count($first, ',') ? ';' : ',';
        $separator = substr_count($first, "\t") > substr_count($first, $separator) ? "\t" : $separator;
        $file = fopen('php://temp', 'r+');
        fwrite($file, $content);
        rewind($file);
        // The first line holds the column names.
        $header = array_map(fn ($name) => strtolower(trim((string)$name)), fgetcsv($file, null, $separator, '"', '') ?: []);
        $rows = [];
        while (($row = fgetcsv($file, null, $separator, '"', '')) !== false) {
            // Skip empty lines. write() puts an apostrophe before texts like "=1+1"; take it away
            // again. Rows that are too short or too long are made to fit.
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
