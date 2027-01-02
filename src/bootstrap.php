<?php
/**
 * Loads the configuration, sends visitors of a shop that isn't set up yet
 * to the installer, registers the autoloader (namespace ShopRex\ = src/)
 * and returns the factory from container.php. Used by index.php and the
 * command line (src/Cli/run.php).
 */

require_once __DIR__ . '/../config/config.php';

if (!IS_INSTALLED) {
    // SITE_URL isn't known yet, so the installer's address comes from the running script (index.php).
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
require_once __DIR__ . '/view-helpers.php';

return require __DIR__ . '/container.php';
