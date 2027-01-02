<?php

/**
 * Front controller for the storefront and the back office. Every request
 * that isn't a real file arrives here (see .htaccess); which page answers
 * is decided by src/routes/web.php and src/routes/admin.php.
 */
use ShopRex\Core\App;
use ShopRex\Core\Auth\AdminAuth;
use ShopRex\Core\Auth\AdminShops;
use ShopRex\Core\Renderer;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Core\Route;
use ShopRex\Core\Router;
use ShopRex\Services\Maintenance;
use ShopRex\Services\Migrator;

$makeContainer = require __DIR__ . '/src/bootstrap.php';
$isAdmin = str_starts_with(Request::currentPath() . '/', '/admin/');
$container = $makeContainer($isAdmin);
if ($isAdmin) {
    AdminShops::start(); // the shop that was chosen at the top of the back office
}

$router = new Router($container);
(require __DIR__ . '/src/routes/' . ($isAdmin ? 'admin' : 'web') . '.php')($router, $container);

if ($isAdmin) {
    // New files, old database: only signing in and the update itself work.
    $router->guard(function (?Route $route) use ($container): ?Response {
        if (in_array($route?->pattern, ['/admin/login', '/admin/logout', '/admin/update'], true) || $container->make(Migrator::class)->ready()) {
            return null;
        }
        if (!AdminAuth::current()) {
            return Response::redirect(adminUrl() . '/admin/login');
        }
        return AdminAuth::can('update')
            ? Response::redirect(adminUrl() . '/admin/update')
            : Response::error(__('admin.update.ask_super_admin'), 503);
    });
} else {
    // While the shop is in maintenance, closed pages are replaced. The back
    // office always stays reachable.
    $router->guard(fn (?Route $route) => $container->make(Maintenance::class)->guard($route, $container->make(Renderer::class)));
}

(new App($container))->run($router);
