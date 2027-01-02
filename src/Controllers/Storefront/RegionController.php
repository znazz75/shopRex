<?php

namespace ShopRex\Controllers\Storefront;

use ShopRex\Core\Controller;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Services\Market;

/**
 * The visitor chooses the country the goods go to and the currency, in the menu
 * at the top. Both are kept in the session.
 */
final class RegionController extends Controller
{
    /**
     * Notes the choice and returns to the page the visitor was on.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function choose(Request $request): Response
    {
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        $text = fn (string $field): ?string => is_string($request->post($field)) ? $request->post($field) : null;
        $this->container->make(Market::class)->choose($text('country'), $text('currency'));
        // Only a path within this shop, never another site ("//evil.example" would be one).
        $back = (string)$text('back');
        $shop = rtrim((string)parse_url(SITE_URL, PHP_URL_PATH), '/') . '/';
        if (!str_starts_with($back, $shop) || preg_match('~^//|[\\\\\x00-\x20]~', $back)) {
            return $this->redirect('/');
        }
        return Response::redirect(preg_replace('~^(https?://[^/]+).*~', '$1', SITE_URL) . $back);
    }
}
