<?php

namespace ShopRex\Core;

/**
 * Turns a bare error (Response::error()) into a small readable page with a
 * way back. Deliberately without theme, menu and cart: those need the very
 * database or code that may just have failed.
 */
final class ErrorPage
{
    public static function render(Response $error): Response
    {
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
