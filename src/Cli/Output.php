<?php

namespace ShopRex\Cli;

/** Prints what a command returned - as JSON for scripts, otherwise as a table, key/value list or plain messages. */
final class Output
{
    /** Never printed: useless to a human, and output ends up in logs. */
    private const HIDDEN = ['password_hash', 'password_reset_token', 'password_reset_expires_at'];

    public function __construct(private readonly bool $json)
    {
    }

    public function print(mixed $data): void
    {
        if ($data === null) {
            return;
        }
        $data = self::clean($data);
        if ($this->json) {
            echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . "\n";
            return;
        }
        if (!is_array($data)) {
            echo $data . "\n";
            return;
        }
        if (self::isTable($data)) {
            $this->table($data);
            return;
        }
        $this->fields($data);
    }

    /**
     * Writes an error to STDERR, the channel for messages, so it doesn't end up in
     * a file that only the results were redirected to.
     */
    public function error(string $message): void
    {
        if ($this->json) {
            fwrite(STDERR, json_encode(['error' => $message], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
            return;
        }
        fwrite(STDERR, 'Error: ' . $message . "\n");
    }

    /**
     * Turns objects into plain arrays and leaves out what nobody should see, such
     * as password hashes (HIDDEN). Calls itself for nested arrays (recursion).
     */
    private static function clean(mixed $data): mixed
    {
        if ($data instanceof \ShopRex\Core\Model) {
            $data = $data->toRow();
        }
        if (!is_array($data)) {
            return $data;
        }
        return array_map([self::class, 'clean'], array_diff_key($data, array_flip(self::HIDDEN)));
    }

    /** Is this a list of rows with the same meaning, rather than the fields of one record? */
    private static function isTable(array $data): bool
    {
        return array_is_list($data) && ($data === [] || count(array_filter($data, 'is_array')) === count($data));
    }

    /** Prints one record, a line per field. */
    private function fields(array $data, string $indent = ''): void
    {
        if (isset($data['messages'])) {
            foreach ($data['messages'] as $message) {
                echo $indent . $message . "\n";
            }
            unset($data['messages']);
        }
        $width = max([0, ...array_map(fn ($k) => mb_strlen((string)$k), array_keys(array_filter($data, fn ($v) => !is_array($v))))]);
        foreach ($data as $key => $value) {
            if (!is_array($value)) {
                echo $indent . self::pad((string)$key, $width) . '  ' . str_replace("\n", "\n$indent" . str_repeat(' ', $width + 2), self::text($value)) . "\n";
            } elseif ($value && self::isTable($value)) {
                echo "\n$indent$key:\n";
                $this->table($value);
            } elseif ($value && array_is_list($value)) {
                echo $indent . $key . '  ' . implode(', ', array_map([self::class, 'text'], $value)) . "\n";
            } elseif ($value) {
                echo "\n$indent$key:\n";
                $this->fields($value, $indent . '  ');
            }
        }
    }

    /** Prints rows in columns. Each column becomes as wide as its longest text. */
    private function table(array $rows): void
    {
        if (!$rows) {
            echo "(none)\n";
            return;
        }
        $columns = array_keys($rows[0]);
        $lines = [$columns];
        foreach ($rows as $row) {
            $lines[] = array_map(function ($column) use ($row) {
                $value = $row[$column] ?? null;
                $text = is_array($value) ? (string)json_encode($value, JSON_UNESCAPED_UNICODE) : self::text($value);
                return mb_strimwidth((string)preg_replace('/\s+/', ' ', $text), 0, 60, '…');
            }, $columns);
        }
        $widths = [];
        foreach ($lines as $line) {
            foreach ($line as $i => $cell) {
                $widths[$i] = max($widths[$i] ?? 0, mb_strwidth((string)$cell));
            }
        }
        foreach ($lines as $n => $line) {
            echo rtrim(implode('  ', array_map(fn ($cell, $w) => self::pad((string)$cell, $w), $line, $widths))) . "\n";
            if ($n === 0) {
                echo implode('  ', array_map(fn ($w) => str_repeat('-', $w), $widths)) . "\n";
            }
        }
    }

    /**
     * Fills a text with spaces. str_pad() counts bytes, so letters like "ü",
     * which take two, would shift the columns.
     */
    private static function pad(string $text, int $width): string
    {
        return $text . str_repeat(' ', max(0, $width - mb_strwidth($text)));
    }

    /** A single value the way it is printed. */
    private static function text(mixed $value): string
    {
        $text = is_bool($value) ? ($value ? 'yes' : 'no') : (string)$value;
        // Customers can put anything into names and messages - don't let
        // them send escape sequences to the terminal.
        return (string)preg_replace('/[\x00-\x08\x0B-\x1F\x7F]|\xC2[\x80-\x9F]/', '', $text);
    }
}
