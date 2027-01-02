<?php
/**
 * Shared by the tests: a throwaway copy of the shop with a database of its
 * own (both removed at the end) and the helpers run/ok/fails/same/check.
 * See cli.php for the environment variables.
 */
if (PHP_SAPI !== 'cli') {
    exit;
}

$db = [
    'host' => getenv('SHOPREX_TEST_DB_HOST') ?: '127.0.0.1', 'port' => getenv('SHOPREX_TEST_DB_PORT') ?: '3306',
    'user' => getenv('SHOPREX_TEST_DB_USER') ?: '', 'pass' => getenv('SHOPREX_TEST_DB_PASS') ?: '', 'name' => 'shoprex_test_' . bin2hex(random_bytes(4)),
];
if ($db['user'] === '') {
    fwrite(STDERR, "Set SHOPREX_TEST_DB_USER (and SHOPREX_TEST_DB_PASS).\n");
    exit(2);
}

// Left over from installing a shop in the same terminal
putenv('SHOPREX_INSTALL_DB_PASS');
putenv('SHOPREX_INSTALL_ADMIN_PASS');

date_default_timezone_set('Europe/Berlin'); // like the shop
$source = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/' . $db['name'];
$shop = $tmp . '/shop';
mkdir($shop, 0700, true);
mkdir($tmp . '/mail');
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $file) {
    $path = substr($file->getPathname(), strlen($source) + 1);
    // No configuration and no uploads of the shop we're started from
    if (str_starts_with($path, '.git/') || $path === '.git' || $path === 'config/installed.php' || (preg_match('~^(uploads|storage)/~', $path) && $file->isFile() && !str_starts_with($file->getFilename(), '.'))) {
        continue;
    }
    $file->isDir() ? mkdir("$shop/$path") : copy($file->getPathname(), "$shop/$path");
}
file_put_contents("$tmp/sendmail", "#!/bin/sh\ncat > \"$tmp/mail/$(date +%s%N)-\$\$\"\n");
chmod("$tmp/sendmail", 0755);
$sendmail = "$tmp/sendmail";
/** Servers started by a test; stopped at the end. */
$servers = [];

$failures = []; // with their details
$pdo = null;
register_shutdown_function(function () use (&$pdo, &$servers, &$failures, $db, $tmp) {
    foreach ($servers as $server) {
        proc_terminate($server);
        proc_close($server);
    }
    foreach (['', '_old', '_new', '_web'] as $suffix) {
        $pdo?->exec("DROP DATABASE IF EXISTS `{$db['name']}$suffix`");
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $file) {
        $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }
    rmdir($tmp);
    // On GitHub the failures appear on the page of the run, readable without signing in
    $fatal = error_get_last();
    if ($fatal && ($fatal['type'] & (E_ERROR | E_PARSE | E_COMPILE_ERROR))) {
        $failures[] = "$fatal[message] in $fatal[file]:$fatal[line]";
    }
    if (getenv('GITHUB_ACTIONS') && $failures) {
        echo '::error title=' . basename($_SERVER['argv'][0]) . ', PHP ' . PHP_VERSION . '::' . strtr(implode("\n", $failures), ['%' => '%25', "\r" => '%0D', "\n" => '%0A']) . "\n";
    }
});

$passed = 0;
$failed = [];
$covered = [];

/**
 * Runs a command; returns [exit code, decoded JSON or text, error output].
 *
 * @param string[]              $args  Arguments as typed in the terminal
 * @param string                $stdin What is typed in
 * @param bool                  $json  Whether to ask for JSON
 * @param array<string, string> $env   Additional environment variables
 * @return array{0: int, 1: mixed, 2: string}
 */
function run(array $args, string $stdin = '', bool $json = true, array $env = []): array
{
    global $shop, $tmp, $covered, $sendmail;
    $covered[$args[0]] = true;
    if ($json) {
        // Right after the command: a later "--" ends the options
        array_splice($args, 1, 0, ['--json']);
    }
    $process = proc_open([PHP_BINARY, '-d', "sendmail_path=$sendmail", '-d', 'error_log=' . $tmp . '/php.log', "$shop/bin/shoprex", ...$args], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, $tmp, $env + getenv());
    fwrite($pipes[0], $stdin);
    fclose($pipes[0]);
    $out = (string)stream_get_contents($pipes[1]);
    $err = (string)stream_get_contents($pipes[2]);
    return [proc_close($process), $json ? json_decode($out, true) : $out, $err];
}

/**
 * Counts a check as passed or failed. $detail is shown if it fails.
 *
 * @param string $what   What is being checked
 * @param bool   $ok     Whether it is right
 * @param mixed  $detail Shown if it isn't
 * @return void
 */
function check(string $what, bool $ok, mixed $detail = null): void
{
    global $passed, $failed, $failures;
    if ($ok) {
        $passed++;
        return;
    }
    $failed[] = $what;
    $detail = $detail !== null ? "\n        " . json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) : '';
    $failures[] = mb_substr("$what$detail", 0, 2500);
    echo "FAILED: $what$detail\n";
}

/**
 * The command must succeed; returns its data.
 *
 * @param string ...$args The command as typed in the terminal
 * @return mixed
 */
function ok(string ...$args): mixed
{
    [$code, $data, $err] = run($args);
    check(implode(' ', $args), $code === 0 && $err === '', [$code, $data, $err]);
    return $data;
}

/**
 * The command must fail with this in its message.
 *
 * @param string $expected Part of the error message
 * @param string ...$args  The command as typed in the terminal
 * @return void
 */
function fails(string $expected, string ...$args): void
{
    [$code, $data, $err] = run($args);
    check(implode(' ', $args) . " -> \"$expected\"", $code !== 0 && str_contains((string)(json_decode($err, true)['error'] ?? ''), $expected), [$code, $err]);
}

/**
 * Checks that two values are equal, and shows both if they aren't.
 *
 * @param string $what     What is being checked
 * @param mixed  $expected What should come out
 * @param mixed  $actual   What came out
 * @return void
 */
function same(string $what, mixed $expected, mixed $actual): void
{
    check($what, $expected == $actual, ['expected' => $expected, 'actual' => $actual]);
}

/**
 * The first row of a query, or an empty array.
 *
 * @param string $sql The query
 * @return array<string, mixed>
 */
function row(string $sql): array
{
    global $pdo;
    return $pdo->query($sql)->fetch(PDO::FETCH_ASSOC) ?: [];
}
