<?php

namespace ShopRex\Support;

/**
 * Notes what went wrong in the shop, in storage/logs/errors.log, so that an admin can send it to
 * whoever repairs the shop (Admin -> Error Log). It is a file and not a table, because it has to
 * work when the database doesn't.
 *
 * Data protection - keep it this way:
 * - Everything goes through clean() BEFORE it is stored, here and in the log of the web server.
 *   No names, addresses, emails, IP addresses, bank details, order numbers, form contents,
 *   passwords or keys.
 * - Not who it happened to, only on which page, without the numbers in its address.
 * - Of a stack trace only files, lines and functions, never the values passed to them.
 * - Entries are deleted after DAYS days, with every new entry and in cron:gdpr.
 */
final class ErrorLog
{
    public const DAYS = 30;
    /** The file never gets bigger than this; the oldest entries go first. */
    private const MAX_BYTES = 500_000;

    /** @var array<string, true> Errors noted during this request, so that a loop doesn't fill the log. */
    private static array $seen = [];

    /**
     * From now on, problems that PHP itself finds are noted too. Called once by src/bootstrap.php.
     *
     * @return void
     */
    public static function start(): void
    {
        set_error_handler(function (int $level, string $message, string $file, int $line): bool {
            if (!(error_reporting() & $level)) {
                return false; // expected, e.g. after an "@"
            }
            self::note("PHP: $message", self::place($file, $line), []);
            return !in_array(strtolower((string)ini_get('display_errors')), ['1', 'on', 'stdout', 'stderr'], true); // false: PHP shows it as well
        });
        register_shutdown_function(function (): void {
            $error = error_get_last();
            if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
                // Only the first line: the rest is a trace with values in it.
                self::note('PHP stopped: ' . strtok($error['message'], "\n"), self::place($error['file'], $error['line']), []);
            }
        });
    }

    /**
     * Notes a problem. Use this everywhere instead of PHP's error_log().
     *
     * @param string          $message What didn't work, in English
     * @param \Throwable|null $error   The error behind it
     * @param string[]        $hide    Words that may be in the message but not in the log, e.g. a
     *     customer's name. What was sent with a form is left out anyway.
     * @return void
     */
    public static function write(string $message, ?\Throwable $error = null, array $hide = []): void
    {
        $caller = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0];
        $place = self::place($caller['file'] ?? '', $caller['line'] ?? 0);
        $trace = [];
        for ($cause = $error; $cause; $cause = $cause->getPrevious()) {
            $message .= ' | ' . $cause::class . ': ' . $cause->getMessage();
            $place = self::place($cause->getFile(), $cause->getLine());
            $trace = array_map(fn ($step) => self::place($step['file'] ?? '', $step['line'] ?? 0) . ' ' . (isset($step['class']) ? basename(str_replace('\\', '/', $step['class'])) . '::' : '') . $step['function'], array_slice($cause->getTrace(), 0, 15));
        }
        self::note($message, $place, $trace, $hide);
    }

    /**
     * Takes everything out of a text that says something about a person or gives access to
     * something. Rather too much than too little.
     *
     * @param string   $text The text
     * @param string[] $hide Further words to take out
     * @return string
     */
    public static function clean(string $text, array $hide = []): string
    {
        $text = mb_scrub($text);
        // 1. What somebody has just entered, whatever it is
        $entered = [$_POST, $_GET];
        array_walk_recursive($entered, function ($value) use (&$hide): void {
            $hide[] = (string)$value;
        });
        $hide = array_unique(array_filter(array_map('trim', $hide), fn ($word) => mb_strlen($word) >= 3));
        usort($hide, fn ($a, $b) => strlen($b) <=> strlen($a)); // "Anna Muster" before "Anna"
        $text = str_ireplace($hide, '[input]', $text);
        // 2. Values that MySQL quotes in its messages, then whatever looks like personal data or a key
        return (string)preg_replace([
            "~(entry|value:?) '.*?'(?= for |$)~is",
            "~user '[^']*'@'[^']*'~i",
            '~[^\s<>"\'(),;:@\[\]]+@[^\s<>"\'(),;:@\[\]]+~u',
            '~\b[A-Z]{2}\d{2}(?:[ ]?[A-Z0-9]{4}){2,7}(?:[ ]?[A-Z0-9]{1,3})?\b~',
            '~(?<![\w.])(?:\d{1,3}\.){3}\d{1,3}(?![\w.])~',
            '~(?<![\w:])(?:[0-9a-f]{0,4}:){3,7}[0-9a-f]{0,4}(?![\w:])~i',
            '~\b(?:sk|pk|rk|whsec)_[\w*]+~',
            '~\b(Bearer|Basic|password|passwort|secret|token)(\s*[=:]\s*|\s+)[^\s,;]{6,}~i',
            '~\b[A-Z]{0,10}\d{4,8}-[A-Z0-9]{4,}\b~',
            '~\b(?=\w*\d)\w{17,}\b~',
            '~\+\d[\d /()-]{6,}\d~',
            '~(?<!\d)\d(?:[ -]?\d){11,18}(?!\d)~',
            '~/(home|Users)/[^/\s]+~',
        ], ["$1 '[value]'", "user '[user]'", '[email]', '[bank account]', '[ip]', '[ip]', '[key]', '$1 [secret]', '[number]', '[id]', '[phone]', '[number]', '/$1/[user]'], $text);
    }

    /**
     * Everything that is still in the log, the same errors together, the latest first.
     *
     * @return array<int, array{message: string, place: string, trace: string[], pages: string[], count: int, first: string, last: string, version: string}>
     */
    public static function groups(): array
    {
        $groups = [];
        foreach (self::entries(is_file(self::file()) ? (string)file_get_contents(self::file()) : '') as $entry) {
            $key = $entry['place'] . preg_replace('/\d+/', '#', $entry['message']);
            $groups[$key] ??= ['pages' => [], 'count' => 0, 'first' => $entry['time']];
            $groups[$key] = ['message' => $entry['message'], 'trace' => $entry['trace'], 'place' => $entry['place'], 'last' => $entry['time'], 'version' => $entry['version'],
                'count' => $groups[$key]['count'] + 1, 'pages' => array_slice(array_unique([...$groups[$key]['pages'], $entry['page']]), 0, 10)] + $groups[$key];
        }
        usort($groups, fn ($a, $b) => $b['last'] <=> $a['last']);
        return $groups;
    }

    /**
     * Deletes what is older than DAYS days.
     *
     * @return int Number of deleted entries
     */
    public static function purge(): int
    {
        return self::rewrite();
    }

    /**
     * Empties the log.
     *
     * @return void
     */
    public static function clear(): void
    {
        self::rewrite(clear: true);
    }

    /**
     * Whether the web server may write the file.
     *
     * @return bool
     */
    public static function isWritable(): bool
    {
        return is_file(self::file()) ? is_writable(self::file()) : is_writable(dirname(self::file()));
    }

    /**
     * Where the log is.
     *
     * @return string
     */
    public static function file(): string
    {
        return dirname(__DIR__, 2) . '/storage/logs/errors.log';
    }

    /**
     * Cleans an error and writes it to both logs.
     *
     * @param string   $message What happened
     * @param string   $place   File and line
     * @param string[] $trace   How the program got there
     * @param string[] $hide    Words to take out
     * @return void
     */
    private static function note(string $message, string $place, array $trace, array $hide = []): void
    {
        $message = mb_substr(trim((string)preg_replace('/\s+/u', ' ', self::clean($message, $hide))), 0, 1000);
        if (isset(self::$seen[$place . $message]) || count(self::$seen) >= 50) {
            return;
        }
        self::$seen[$place . $message] = true;
        error_log("shopRex: $message ($place)");
        $line = json_encode(['time' => date('Y-m-d H:i:s'), 'version' => SHOPREX_VERSION, 'page' => self::page(), 'message' => $message, 'place' => $place, 'trace' => $trace], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        self::rewrite($line . "\n");
    }

    /**
     * Writes the log again without what is too old or too much. If that doesn't work, e.g. because
     * the folder is read-only, the shop simply goes on.
     *
     * @param string $add   Line to add
     * @param bool   $clear Whether to throw away what is there
     * @return int Number of deleted entries
     */
    private static function rewrite(string $add = '', bool $clear = false): int
    {
        if (($add === '' && !is_file(self::file())) || !self::isWritable() || !($handle = @fopen(self::file(), 'c+'))) {
            return 0;
        }
        flock($handle, LOCK_EX); // so that two errors at the same moment don't overwrite each other
        $old = (string)stream_get_contents($handle);
        $lines = $clear ? [] : array_map(fn ($entry) => json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n", self::entries($old));
        $deleted = substr_count($old, "\n") - count($lines);
        for ($size = strlen($add) + array_sum(array_map(strlen(...), $lines)); $size > self::MAX_BYTES && $lines; $deleted++) {
            $size -= strlen(array_shift($lines));
        }
        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, implode('', $lines) . $add);
        fclose($handle); // also lets go of the lock
        return $deleted;
    }

    /**
     * Reads the lines of the log that are not too old.
     *
     * @param string $content Content of the file
     * @return array<int, array{time: string, version: string, page: string, message: string, place: string, trace: string[]}>
     */
    private static function entries(string $content): array
    {
        $oldest = date('Y-m-d H:i:s', time() - self::DAYS * 86400);
        $entries = array_map(fn ($line) => json_decode($line, true), explode("\n", $content));
        return array_values(array_filter($entries, fn ($entry) => is_array($entry) && isset($entry['message'], $entry['place'], $entry['trace'], $entry['page'], $entry['version']) && ($entry['time'] ?? '') >= $oldest));
    }

    /**
     * The page on which it happened, without what would lead to a person: no numbers of customers
     * or orders, no codes from links, nothing after the question mark.
     *
     * @return string
     */
    private static function page(): string
    {
        if (PHP_SAPI === 'cli') {
            return 'command line: ' . (preg_match('/^[a-z:-]+$/', $_SERVER['argv'][1] ?? '') ? $_SERVER['argv'][1] : '');
        }
        $path = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        $path = (string)preg_replace(['~/(order|orders|download|newsletter|quotes|customers)/[^/]+~', '~/\d+(?=/|$)~'], ['/$1/#', '/#'], rawurldecode($path));
        return (preg_match('/^[A-Z]+$/', $_SERVER['REQUEST_METHOD'] ?? '') ? $_SERVER['REQUEST_METHOD'] : '') . ' ' . mb_substr(self::clean($path), 0, 200);
    }

    /**
     * File and line, seen from the folder of the shop.
     *
     * @param string $file Path of the file
     * @param int    $line Line in it
     * @return string
     */
    private static function place(string $file, int $line): string
    {
        $root = dirname(__DIR__, 2) . '/';
        return (str_starts_with($file, $root) ? substr($file, strlen($root)) : basename($file)) . ":$line";
    }
}
