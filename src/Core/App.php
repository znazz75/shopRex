<?php

namespace ShopRex\Core;

/**
 * Tiny composition root - index.php builds a Router
 * (from src/routes/web.php or src/routes/admin.php) against the shared
 * Container from src/bootstrap.php, then hand both to App::run().
 *
 * In plain terms: this is the very last piece of glue code that turns "an
 * incoming HTTP request" into "an HTTP response sent back to the browser" -
 * everything before this (bootstrap.php, container.php, the route table)
 * is just setup; run() is where the actual request handling happens.
 */
final class App
{
    /**
     * Remembers the container, from which run() gets everything it needs.
     *
     * @param Container $container Hands out the services, see src/container.php
     */
    public function __construct(private readonly Container $container)
    {
    }

    /**
     * Builds the Request object for the current PHP request, asks the
     * Router to find and run the matching route, and sends the resulting
     * Response back to the browser. This is the single line index.php
     * calls to handle everything.
     *
     * @param Router $router The router
     * @return void
     */
    public function run(Router $router): void
    {
        // Request needs a Session instance to read/write session-backed
        // state (cart, language, csrf_token, ...), so it's pulled from the
        // container rather than constructed directly here.
        $bufferLevel = ob_get_level();
        try {
            $request = new Request($this->container->make(Session::class));
            $response = $router->dispatch($request);
        } catch (\Throwable $e) {
            // Without this the visitor would get an empty page. Details only
            // go to the log - they can contain SQL, paths or customer data.
            \ShopRex\Support\ErrorLog::write('The page broke off', $e);
            while (ob_get_level() > $bufferLevel) {
                ob_end_clean(); // half-rendered page
            }
            $response = Response::error('', 500);
        }
        if ($response->isError()) {
            $response = ErrorPage::render($response, $this->container);
        }
        $response->send();
    }
}
