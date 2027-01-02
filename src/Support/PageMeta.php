<?php

namespace ShopRex\Support;

use ShopRex\Services\I18n;

/** What a page tells search engines and link previews. Used by the header of every storefront page. */
final class PageMeta
{
    /** Everything else is the visitor's own (cart, account, orders, search) and has no place in a search engine. */
    private const PUBLIC_PAGES = '~^/$|^/(category|product|page|contact$)~';

    /**
     * The tags in the head of a page that visitors don't see: for search engines (description,
     * address, languages) and for the preview when somebody shares a link.
     *
     * @param array<string, mixed> $data     The page's view data: metaDescription, metaImage, structuredData,
     *                                       pageTitle, noIndex
     * @param string               $shopName Name of the shop
     * @return string
     */
    public static function tags(array $data, string $shopName): string
    {
        $path = currentPath();
        // Cart, account, search results and the like don't belong into a search engine.
        if (!empty($data['noIndex']) || !preg_match(self::PUBLIC_PAGES, $path) || !empty($data['search'])) {
            return '<meta name="robots" content="noindex">' . "\n";
        }
        $description = self::shorten((string)($data['metaDescription'] ?? '') ?: (string)getSetting('shop_description', ''));
        // The full address of this page in a language; the default language needs no ?lang=.
        $number = $data['page'] ?? 1; // on a content page this is the page itself
        $page = is_int($number) && $number > 1 ? ['page' => $number] : [];
        $address = fn (?string $lang) => rtrim(SITE_URL, '/') . $path . (($query = http_build_query($page + ($lang ? ['lang' => $lang] : []))) ? '?' . $query : '');
        $default = (string)getSetting('default_language', 'en');
        $current = I18n::current();
        $canonical = $address($current === $default ? null : $current);
        $html = ($description !== '' ? '<meta name="description" content="' . e($description) . '">' . "\n" : '')
            . '<link rel="canonical" href="' . e($canonical) . '">' . "\n";
        // The same address in every language: ?lang= shows it, also without a cookie.
        if (count($languages = array_keys(getEnabledLanguages())) > 1) {
            foreach ($languages as $code) {
                $html .= '<link rel="alternate" hreflang="' . e($code) . '" href="' . e($address($code === $default ? null : $code)) . '">' . "\n";
            }
        }
        // Preview in messengers and social networks (Open Graph)
        $preview = ['og:type' => isset($data['product']) ? 'product' : 'website', 'og:site_name' => $shopName, 'og:title' => $data['pageTitle'] ?? $shopName, 'og:description' => $description, 'og:url' => $canonical, 'og:image' => $data['metaImage'] ?? ''];
        foreach (array_filter($preview) as $name => $content) {
            $html .= '<meta property="' . $name . '" content="' . e($content) . '">' . "\n";
        }
        // Facts about the page for search engines. JSON_HEX_TAG makes sure that no text can end the
        // script tag.
        foreach ($data['structuredData'] ?? [] as $entry) {
            $html .= '<script type="application/ld+json">' . json_encode(['@context' => 'https://schema.org'] + $entry, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "</script>\n";
        }
        return $html;
    }

    /**
     * Plain text of at most 160 characters for search engines, cut between two words.
     *
     * @param string $text HTML or plain text
     * @return string
     */
    public static function shorten(string $text): string
    {
        $text = trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $text)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        return mb_strlen($text) <= 160 ? $text : rtrim((string)preg_replace('/\s+\S*$/u', '', mb_substr($text, 0, 158)), ' ,;:.') . ' …';
    }

    /**
     * schema.org breadcrumb trail.
     *
     * @param array<int, array{0: string, 1: string}> $steps Name and address
     * @return array<string, mixed>
     */
    public static function breadcrumbs(array $steps): array
    {
        return ['@type' => 'BreadcrumbList', 'itemListElement' => array_map(fn ($i, $step) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $step[0], 'item' => $step[1]], array_keys($steps), $steps)];
    }
}
