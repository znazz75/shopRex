<?php
/**
 * Loads the configuration, sends visitors of a shop that isn't set up yet
 * to the installer, registers the autoloader (namespace ShopRex\ = src/),
 * finds the shop at the requested address, starts its session and returns the factory from container.php. Used by index.php and the
 * command line (src/Cli/run.php).
 */

use ShopRex\Core\Request;
use ShopRex\Core\Shop;

require_once __DIR__ . '/../config/config.php';

if (!IS_INSTALLED) {
    // No shop exists yet, so the installer's address comes from the running script (index.php).
    header('Location: ' . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php')), '/') . '/install.php');
    exit;
}

spl_autoload_register(function (string $class): void {
    $prefix = 'ShopRex\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $path = __DIR__ . '/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($path)) {
        require $path;
    }
    // If the file doesn't exist, silently do nothing - PHP will then throw
    // its own normal "Class not found" error, which is more informative
    // than anything this autoloader could add.
});

// Note problems for Admin -> Error Log
\ShopRex\Support\ErrorLog::start();

// Libraries for PHP, each in its original form in src/vendor/
spl_autoload_register(function (string $class): void {
    $file = match (true) {
        str_starts_with($class, 'PHPMailer\\PHPMailer\\') => 'phpmailer/' . substr($class, 20) . '.php',
        $class === 'tFPDF' => 'tfpdf/tfpdf.php',
        $class === 'TTFontFile' => 'tfpdf/font/unifont/ttfonts.php',
        default => null,
    };
    if ($file !== null && is_file(__DIR__ . "/vendor/$file")) {
        require __DIR__ . "/vendor/$file";
    }
});

// Global helpers for the views: e(), __(), formatPrice(), ...
// Which shop is it? Its address decides about everything that follows.
try {
    $elsewhere = Shop::boot();
} catch (\PDOException | \RuntimeException $e) {
    // No table shops: a database from before 5.00.
    \ShopRex\Support\ErrorLog::write('The shops could not be read', $e);
    if (PHP_SAPI !== 'cli') {
        http_response_code(503);
    }
    fwrite(PHP_SAPI === 'cli' ? STDERR : fopen('php://output', 'w'), "The database can't be reached, or it is from a version before 5.00. Those can't be used, please install into a new one.\n");
    exit(1);
}
if ($elsewhere !== null) {
    if ($elsewhere !== '') {
        header('Location: ' . $elsewhere, true, 301);
    } else {
        http_response_code(404);
        echo 'There is no shop at this address.';
    }
    exit;
}

$wantsAdmin = str_starts_with(Request::currentPath() . '/', '/admin/');
if (PHP_SAPI !== 'cli') {
    // The back office is found at the address of the main shop only.
    $base = (string)($wantsAdmin ? Shop::main()['url'] : Shop::url());
    $isElsewhere = $wantsAdmin && Shop::id() !== (int)Shop::main()['id'];
    // An address with https:// is always served over HTTPS. The domain comes
    // from the database, never from the request: that one the browser chooses.
    if ($isElsewhere || (str_starts_with($base, 'https://') && !isHttpsRequest())) {
        $query = (string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY);
        $path = Request::currentPath();
        header('Location: ' . rtrim($base, '/') . $path . ($query !== '' ? "?$query" : ''), true, $isElsewhere ? 302 : 301);
        exit;
    }
    if (!$wantsAdmin && !Shop::current()['is_active']) {
        http_response_code(404);
        exit('There is no shop at this address.');
    }
}
startSession($wantsAdmin ? 'admin' : (string)Shop::id());

require_once __DIR__ . '/view-helpers.php';

return require __DIR__ . '/container.php';
