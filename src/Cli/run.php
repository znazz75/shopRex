<?php

/**
 * Boot code for bin/shoprex, kept under src/ next to the classes it uses.
 *
 * Works before installation too (help, version, doctor, install): then
 * src/bootstrap.php would only redirect to install.php, so just the
 * autoloader is set up and no container is available.
 */

use ShopRex\Cli\Application;
use ShopRex\Cli\Kernel;

if (PHP_SAPI !== 'cli') {
    exit;
}

require_once __DIR__ . '/../../config/config.php';
// Whoever runs this may see PHP problems - but on stderr, never inside --json output.
ini_set('display_errors', 'stderr');

$kernel = null;
if (IS_INSTALLED) {
    $makeContainer = require __DIR__ . '/../bootstrap.php'; // also registers the autoloader, so before "new Kernel"
    $kernel = new Kernel($makeContainer);
} else {
    spl_autoload_register(function (string $class): void {
        $path = __DIR__ . '/../' . str_replace('\\', '/', substr($class, strlen('ShopRex\\'))) . '.php';
        if (str_starts_with($class, 'ShopRex\\') && is_file($path)) {
            require $path;
        }
    });
}

exit((new Application($kernel))->run(array_slice($argv, 1)));
