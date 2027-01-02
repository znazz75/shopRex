<?php

namespace ShopRex\Controllers\Storefront;

use ShopRex\Core\Container;
use ShopRex\Core\Controller;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Services\CategoryTreeService;
use ShopRex\Services\I18n;
use ShopRex\Services\ProductListing;
use ShopRex\Support\FormerAddress;
use ShopRex\Support\PageMeta;

/**
 * Product listing - home page, a category (with its subcategories, via
 * /category/{slug}), and (via SearchController) the search results page.
 * Renders through Renderer::renderSlot('home', ...) so the 'home.php'
 * theme-package slot (src/Views/storefront/theme/<key>/home.php, falling
 * back to .../theme/default/home.php) stays swappable per theme package -
 * see Core\ThemeManager's docblock.
 */
final class CatalogController extends Controller
{
    /** @var CategoryTreeService */
    private readonly CategoryTreeService $categories;

    /**
     * Gets what the actions of this page work with: the categories. The container hands it out, so
     * that everything in one request shares the same objects.
     *
     * @param Request   $request   The request being answered
     * @param Container $container Hands out the services, see src/container.php
     */
    public function __construct(Request $request, Container $container)
    {
        parent::__construct($request, $container);
        $this->categories = $container->make(CategoryTreeService::class);
    }

    /**
     * The storefront home page - just the product listing with no category filter.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function home(Request $request): Response
    {
        return $this->listing($request, null);
    }

    /**
     * /category/{slug} - clean-URL replacement for the old ?category=<id> query param.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function category(Request $request): Response
    {
        $slug = (string)$request->routeParam('slug', '');
        $category = $this->categories->findBySlug($slug);
        if (!$category) {
            $pdo = $this->container->make(\PDO::class);
            $current = FormerAddress::current('category', $slug, $pdo);
            if ($current !== null && $this->categories->findBySlug($current)) {
                return Response::redirect($this->categories->urlFor(['slug' => $current]), 301);
            }
            $html = $this->view->render('category/not_found', ['pageTitle' => __('page.not_found_title'), 'noIndex' => true]);
            return Response::html($html, 404);
        }
        return $this->listing($request, (int)$category['id']);
    }

    /**
     * The products of a category and everything below it, or all.
     *
     * @param Request  $request    The request being answered
     * @param int|null $categoryId Id of the category
     * @return Response
     */
    private function listing(Request $request, ?int $categoryId): Response
    {
        $list = $this->container->make(ProductListing::class)->load($request, $categoryId ? $this->categories->descendantIds($categoryId) : null);
        $categoryPath = $categoryId ? $this->categories->path($categoryId) : [];
        $node = $categoryId ? $this->categories->findNode($this->categories->translatedTree(), $categoryId) : null;
        $subcategories = $node['children'] ?? [];
        $currentLang = I18n::current();

        // end($categoryPath) is the deepest/current category in the
        // breadcrumb trail (path() returns root-to-leaf order) - its name
        // becomes the page title; with no category, fall back to a generic
        // "All products" title for the home page.
        $pageTitle = $categoryPath ? end($categoryPath)['name'] : __('shop.all_products');

        $shopUrl = rtrim(SITE_URL, '/') . '/';
        $metaDescription = $categoryPath ? (string)$this->categories->introText((int)$categoryId, $currentLang) : '';
        $structuredData = $categoryPath
            ? [PageMeta::breadcrumbs([[__('nav.home'), $shopUrl], ...array_map(fn ($c) => [$c['name'], $this->categories->urlFor($c)], $categoryPath)])]
            : [['@type' => 'WebSite', 'name' => (string)getSetting('shop_name', SITE_NAME), 'url' => $shopUrl]];

        // renderSlot() (not render()) because the product grid is a
        // theme-package-swappable slot ('home.php') - see this class's
        // docblock and Core\ThemeManager.
        $metaImage = !empty($node['image_path']) ? UPLOAD_URL . $node['image_path'] : '';
        $html = $this->view->renderSlot('home', $list + compact('categoryPath', 'categoryId', 'subcategories', 'pageTitle', 'metaDescription', 'metaImage', 'structuredData'));
        return Response::html($html);
    }
}
