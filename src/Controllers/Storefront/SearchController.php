<?php

namespace ShopRex\Controllers\Storefront;

use ShopRex\Core\Controller;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Services\CategoryTreeService;
use ShopRex\Services\ProductListing;

/** GET /search?q=... - products of all categories, and categories whose name fits. Without words it only shows the field. */
final class SearchController extends Controller
{
    /**
     * The search results: products, and categories whose name fits.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function index(Request $request): Response
    {
        $list = $this->container->make(ProductListing::class)->load($request);
        $words = ProductListing::words($list['corrected'] ?? $list['search']);
        return $this->render('search/index', $list + [
            'query' => $list['search'], 'pageTitle' => __('search.title'),
            'categories' => $words ? $this->container->make(CategoryTreeService::class)->search($words) : [],
        ]);
    }
}
