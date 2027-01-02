<?php

namespace ShopRex\Controllers\Storefront;

use ShopRex\Core\Shop;
use ShopRex\Core\Controller;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Services\CategoryTreeService;
use ShopRex\Support\Thumbnails;

/** What browsers and search engines fetch apart from pages: reduced images, sitemap.xml and robots.txt. */
final class FileController extends Controller
{
    /**
     * GET /uploads/products/thumbs/{width}/{file} - only until the copy exists; then the web server delivers it alone.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function thumbnail(Request $request): Response
    {
        $file = basename(rawurldecode((string)$request->routeParam('file', '')));
        if ($path = Thumbnails::make($file, (int)$request->routeParam('width', 0))) {
            return Response::html((string)file_get_contents($path))->withHeader('Content-Type', (string)mime_content_type($path))->withHeader('Cache-Control', 'public, max-age=86400');
        }
        return $file !== '' && is_file(UPLOAD_DIR . $file) ? Response::redirect(uploadUrl() . rawurlencode($file)) : Response::error(__('page.not_found_title'), 404);
    }

    /**
     * GET /sitemap.xml - home page, categories, products and pages.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function sitemap(Request $request): Response
    {
        $pdo = $this->container->make(\PDO::class);
        $base = siteUrl();
        // Each entry: address and time of the last change (null if unknown)
        $urls = [[$base . '/', null]];
        $categories = $this->container->make(CategoryTreeService::class);
        foreach ($categories->flatten($categories->visibleTree()) as $category) {
            $urls[] = [$categories->urlFor($category), null];
        }
        // Only what visitors can see at the moment. A sitemap may have at most 50,000 entries, so
        // there is a limit.
        foreach ($pdo->query("SELECT slug, updated_at FROM products p WHERE " . \ShopRex\Models\Product::inShopSql() . " AND status = 'active' AND (available_from IS NULL OR available_from <= NOW()) AND (available_until IS NULL OR available_until >= NOW()) ORDER BY id LIMIT 45000") as $product) {
            $urls[] = [$base . '/product/' . urlencode($product['slug']), $product['updated_at']];
        }
        foreach ($pdo->query('SELECT slug, MAX(updated_at) AS updated_at FROM pages WHERE shop_id = ' . Shop::id() . ' GROUP BY slug ORDER BY slug') as $page) {
            $urls[] = [$base . '/page/' . urlencode($page['slug']), $page['updated_at']];
        }
        // Write the list as XML, in the format search engines expect.
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as [$url, $changed]) {
            $xml .= '  <url><loc>' . htmlspecialchars($url, ENT_XML1 | ENT_QUOTES) . '</loc>' . ($changed ? '<lastmod>' . substr($changed, 0, 10) . '</lastmod>' : '') . "</url>\n";
        }
        return Response::html($xml . "</urlset>\n")->withHeader('Content-Type', 'application/xml; charset=UTF-8');
    }

    /**
     * GET /robots.txt - search engines only ask for it at the root of a domain.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function robots(Request $request): Response
    {
        $path = rtrim((string)parse_url(siteUrl(), PHP_URL_PATH), '/');
        return Response::html("User-agent: *\nDisallow: $path/admin\nDisallow: $path/cart/\nDisallow: $path/checkout\n\nSitemap: " . siteUrl() . "/sitemap.xml\n")->withHeader('Content-Type', 'text/plain; charset=UTF-8');
    }
}
