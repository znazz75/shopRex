<?php

namespace ShopRex\Core;

/**
 * Turns a bare error (Response::error()) into a readable page with a way
 * back. In the shop it comes with menu and search - except after a crash
 * (5xx), because those need the very database or code that just failed.
 */
final class ErrorPage
{
    /**
     * Turns a bare error (404, 500, ...) into a page in the visitor's language. It
     * must work even if the database is the thing that failed.
     *
     * @param Response       $error     The answer to turn into a page
     * @param Container|null $container Hands out the services, null if the shop couldn't start
     * @return Response
     */
    public static function render(Response $error, ?Container $container = null): Response
    {
        // Find the texts. If even that fails, the fixed English ones have to do.
        $status = $error->status();
        try {
            $lang = getCurrentLanguage();
            $title = __('error.title_' . $status);
            $title = str_starts_with($title, 'error.') ? __('error.title') : $title;
            $text = $status >= 500 || in_array($status, [404, 405], true) ? __('error.text_' . $status) : $error->body();
            $back = __('error.home');
        } catch (\Throwable) {
            $lang = 'en';
            $title = 'Something went wrong';
            $text = 'Please try again in a few minutes.';
            $back = 'Home page';
        }
        // Not for missing pictures and the like: nobody sees that page.
        $inShop = !str_starts_with(currentPath() . '/', '/admin/') && pathinfo(currentPath(), PATHINFO_EXTENSION) === '';
        if ($container && $status < 500 && $inShop) {
            // First choice: a normal page with the shop's design. If that fails as well, throw away
            // what it has written so far and use the simple page below.
            $level = ob_get_level();
            try {
                return Response::html($container->make(Renderer::class)->render('error', ['pageTitle' => $title, 'errorText' => $text, 'noIndex' => true]), $status);
            } catch (\Throwable $e) {
                \ShopRex\Support\ErrorLog::write('The error page broke off', $e);
                while (ob_get_level() > $level) {
                    ob_end_clean();
                }
            }
        }
        // The simple page needs nothing but itself: no database, no design, no files.
        $home = rtrim(SITE_URL, '/') . (str_starts_with(currentPath() . '/', '/admin/') ? '/admin' : '/');
        return Response::html(
            '<!doctype html><html lang="' . e($lang) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="robots" content="noindex"><title>' . e($title) . '</title></head>'
            . '<body style="font-family:system-ui,sans-serif;color:#222;background:#f5f5f5;margin:0;padding:12vh 20px;">'
            . '<main style="max-width:520px;margin:0 auto;background:#fff;border-radius:8px;padding:32px;">'
            . '<h1 style="margin-top:0;font-size:24px;">' . e($title) . '</h1><p>' . e($text) . '</p>'
            . '<p style="margin-bottom:0;"><a href="' . e($home) . '">' . e($back) . '</a></p></main></body></html>',
            $status
        );
    }
}
