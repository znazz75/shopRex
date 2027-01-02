<?php

namespace ShopRex\Controllers\Storefront;

use ShopRex\Core\Auth\CustomerAuth;
use ShopRex\Core\Container;
use ShopRex\Core\Controller;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Models\Cart;
use ShopRex\Models\Page;
use ShopRex\Models\Product;
use ShopRex\Services\CategoryTreeService;
use ShopRex\Services\DiscountCalculator;
use ShopRex\Services\Downloads;
use ShopRex\Services\I18n;
use ShopRex\Services\Market;
use ShopRex\Services\Reviews;
use ShopRex\Services\SettingsRepository;
use ShopRex\Services\TaxCalculator;
use ShopRex\Services\TranslationOverlay;
use ShopRex\Support\FormerAddress;
use ShopRex\Support\PageMeta;

/**
 * Single product page. Unlike the listing page (CatalogController), its body
 * is not a theme-package slot (only header/footer/home.php are) but a normal
 * view, src/Views/storefront/product/show.php.
 */
final class ProductController extends Controller
{
    /** @var \PDO */
    private readonly \PDO $pdo; // Raw DB handle for the images/options/variant-stock queries below.
    /** @var TranslationOverlay */
    private readonly TranslationOverlay $translations; // Overlays per-language name/description/option text onto the default-language rows.
    /** @var DiscountCalculator */
    private readonly DiscountCalculator $discounts; // Computes the product's currently-active discount (if any) for display.
    /** @var TaxCalculator */
    private readonly TaxCalculator $tax; // Computes the displayed tax rate/gross price for this product.
    /** @var CategoryTreeService */
    private readonly CategoryTreeService $categories; // Resolves the breadcrumb path from the product's category up to the root.

    /**
     * Gets what the actions of this page work with: the database, the translations, the discounts,
     * the tax rules and the categories. The container hands it out, so that everything in one
     * request shares the same objects.
     *
     * @param Request   $request   The request being answered
     * @param Container $container Hands out the services, see src/container.php
     */
    public function __construct(Request $request, Container $container)
    {
        parent::__construct($request, $container);
        $this->pdo = $container->make(\PDO::class);
        $this->translations = $container->make(TranslationOverlay::class);
        $this->discounts = $container->make(DiscountCalculator::class);
        $this->tax = $container->make(TaxCalculator::class);
        $this->categories = $container->make(CategoryTreeService::class);
    }

    /**
     * Renders a single product's page: its details, images, option groups
     * (with per-combination stock for client-side JS), active discount,
     * and category breadcrumb. A product outside its availability window
     * or that doesn't exist both render the same 404 "not found" page, so
     * a visitor can't tell the difference between "never existed" and
     * "not on sale right now" from the response alone.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function show(Request $request): Response
    {
        $slug = (string)$request->routeParam('slug', '');
        $product = Product::findBySlug($slug);

        // Outside its available_from/available_until window, a product is
        // treated exactly like it doesn't exist.
        if ($product && !$product->isCurrentlyAvailable()) {
            $product = null;
        }

        if (!$product) {
            $current = FormerAddress::current('product', $slug, $this->pdo);
            $renamed = $current !== null ? Product::findBySlug($current) : null;
            if ($renamed?->isCurrentlyAvailable()) {
                return Response::redirect(rtrim(SITE_URL, '/') . '/product/' . urlencode($current), 301);
            }
            $html = $this->view->render('product/not_found', ['pageTitle' => __('product.not_found_title'), 'noIndex' => true]);
            return Response::html($html, 404);
        }

        $downloads = $this->container->make(Downloads::class);
        $downloadFiles = $product->isDigital ? $downloads->files($product->id) : [];
        if ($product->isDigital) { // never runs out, but can't be sold before it has a file
            $product->stockQuantity = match ($product->licenseMode) {
                'pool' => min(99, $this->container->make(Cart::class)->priceLine($product->id, 1, [])['available_stock']), // only as many as there are keys
                'manual', 'generated' => 99,
                default => $downloadFiles ? 99 : 0,
            };
        }
        $productArray = $this->translations->applyToProduct($product->toArray());
        // Re-fill so every typed property (name/short_description/
        // description) reflects the overlay too - toArray()/fill() are
        // exact inverses (see Model docblock), so this round-trip is safe.
        $product->fill($productArray);

        // ORDER BY is_primary DESC, sort_order ASC puts the admin-chosen
        // "primary" image first (for the main product photo), then the
        // rest in their configured display order.
        $imgStmt = $this->pdo->prepare('SELECT * FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, sort_order ASC');
        $imgStmt->execute([$product->id]);
        $images = $imgStmt->fetchAll();

        // An "option" is a choice group (e.g. "Size", "Color"); each has
        // its own set of selectable values, fetched in a second query per
        // group and attached under $opt['values'] - N+1 queries here, but
        // a product has only a handful of option groups so this stays
        // simple rather than a single multi-join query.
        $optStmt = $this->pdo->prepare('SELECT * FROM product_options WHERE product_id = ? ORDER BY sort_order');
        $optStmt->execute([$product->id]);
        $options = $optStmt->fetchAll();
        foreach ($options as &$opt) {
            $valStmt = $this->pdo->prepare('SELECT * FROM product_option_values WHERE product_option_id = ? ORDER BY sort_order');
            $valStmt->execute([$opt['id']]);
            $opt['values'] = $valStmt->fetchAll();
        }
        unset($opt);
        $options = $this->translations->applyToOptions($options);

        $grossRegular = $product->regularPrice($this->tax);
        $grossCurrent = $product->grossPrice($this->tax);
        $slides = array_flip(array_map('intval', array_column($images, 'id')));
        $variants = $options ? $this->variants($product, $options, $slides, $grossRegular, $grossCurrent) : [];

        $discount = $product->activeDiscount($this->discounts);
        $categoryPath = $this->categories->path($product->categoryId ? (int)$product->categoryId : null);
        $pageTitle = $product->name;

        // Remembered by the cart page's "Continue Shopping" button.
        $this->request->session()->set('last_product_url', rtrim(SITE_URL, '/') . '/product/' . urlencode($product->slug));

        $html = $this->view->render('product/show', [
            'product'                 => $product,
            'images'                  => $images,
            'options'                 => $options,
            'variants'                => $variants,
            'slides'                  => $slides,
            'discount'                => $discount,
            'categoryPath'            => $categoryPath,
            'downloadFiles'           => $downloadFiles,
            'downloadTerms'           => $downloads->terms(),
            ...$this->extras($product),
            ...$this->meta($product, $images, $options, $categoryPath, array_sum(array_column($variants, 'stock'))),
            'pageTitle'               => $pageTitle,
            'grossRegular'            => $grossRegular + $product->surchargeFrom,
            'grossCurrent'            => $grossCurrent + $product->surchargeFrom,
            'vatEnabled'              => $this->tax->vatEnabled(),
            'tiers'                   => $this->tax->tiers($product->toArray()),
            'quantities'              => $this->container->make(Cart::class)->priceLine($product->id, 1, []) ?? ['min_order_quantity' => 1, 'quantity_step' => 1, 'name' => ''],
        ]);
        return Response::html($html);
    }

    /**
     * What changes on the page when a combination is chosen.
     *
     * @param Product                          $product Row from the products table
     * @param array<int, array<string, mixed>> $options Options of the product with their values
     * @param array<int, int>                  $places  Position of the chosen value within each option
     * @param float                            $regular Price without a discount
     * @param float                            $current Price at the moment
     * @return array<string, array<string, mixed>> By the ids of its values, sorted and joined by "-"
     */
    private function variants(Product $product, array $options, array $places, float $regular, float $current): array
    {
        // Extra charge of each value, by its id
        $surcharges = [];
        foreach ($options as $option) {
            $surcharges += array_column($option['values'], 'price_modifier', 'id');
        }
        // value_ids names a combination by the ids of its values in ascending order, e.g. "3-7".
        // The script on the page puts the chosen ids together in the same way and finds its entry.
        $stmt = $this->pdo->prepare(
            "SELECT pv.stock_quantity, pv.sku, pv.image_id, GROUP_CONCAT(pvv.product_option_value_id ORDER BY pvv.product_option_value_id SEPARATOR '-') AS value_ids
             FROM product_variants pv JOIN product_variant_values pvv ON pvv.product_variant_id = pv.id
             WHERE pv.product_id = ? GROUP BY pv.id"
        );
        $stmt->execute([$product->id]);
        $variants = [];
        foreach ($stmt->fetchAll() as $row) {
            // The price of a combination is the product's price plus the extra charges of its
            // values.
            $surcharge = array_sum(array_map(fn ($id) => (float)($surcharges[$id] ?? 0), explode('-', $row['value_ids'])));
            $variants[$row['value_ids']] = [
                // Downloads never run out one by one, so they use the product's own number.
                'stock' => $product->isDigital ? $product->stockQuantity : (int)$row['stock_quantity'],
                'price' => productPrice($product->toArray(), $current + $surcharge), 'regular' => productPrice($product->toArray(), $regular + $surcharge),
                'base' => basePriceText($product->toArray(), $current + $surcharge), 'sku' => $row['sku'] ?? $product->sku,
                'slide' => $places[(int)$row['image_id']] ?? null,
            ];
        }
        return $variants;
    }

    /**
     * For search engines: what this is, what it costs and whether it can be had.
     *
     * @param Product                          $product      Row from the products table
     * @param array<int, array<string, mixed>> $images       Rows from the product_images table
     * @param array<int, array<string, mixed>> $options      Options of the product with their values
     * @param array<int, array<string, mixed>> $categoryPath The categories from the top down to the product's
     * @param int                              $variantStock Stock of all combinations together
     * @return array<string, mixed>
     */
    private function meta(Product $product, array $images, array $options, array $categoryPath, int $variantStock): array
    {
        $shop = rtrim(SITE_URL, '/');
        $url = $shop . '/product/' . urlencode($product->slug);
        $description = PageMeta::shorten((string)($product->shortDescription ?: $product->description));
        $pictures = array_map(fn ($image) => Product::imageUrl($image), $images);
        // The product in the vocabulary of schema.org, which search engines read to show price and
        // availability in their results.
        $entry = ['@type' => 'Product', 'name' => $product->name, 'sku' => $product->sku, 'url' => $url] + array_filter(['description' => $description, 'image' => $pictures]) + [
            'offers' => [
                '@type' => 'Offer', 'url' => $url, 'price' => number_format($this->tax->buyerPrice($product->toArray(), $product->grossPrice($this->tax) + $product->surchargeFrom), 2, '.', ''), 'priceCurrency' => $this->container->make(Market::class)->currency(),
                'availability' => 'https://schema.org/' . (($options ? $variantStock : $product->stockQuantity) > 0 ? 'InStock' : 'OutOfStock'),
            ],
        ];
        // Stars only if there are reviews to show.
        if ($product->ratingCount > 0 && $this->container->make(Reviews::class)->enabled()) {
            $entry['aggregateRating'] = ['@type' => 'AggregateRating', 'ratingValue' => $product->ratingAverage, 'reviewCount' => $product->ratingCount];
        }
        // The path to this page: home, categories, product
        $steps = [[__('nav.home'), $shop . '/'], ...array_map(fn ($c) => [$c['name'], $this->categories->urlFor($c)], $categoryPath), [$product->name, $url]];
        return ['metaDescription' => $description, 'metaImage' => $pictures[0] ?? '', 'structuredData' => [$entry, PageMeta::breadcrumbs($steps)]];
    }

    /**
     * Wishlist, reviews and the page about returning batteries, as far as they concern this visitor.
     *
     * @param Product $product Row from the products table
     * @return array<string, mixed>
     */
    private function extras(Product $product): array
    {
        $reviews = $this->container->make(Reviews::class);
        $customer = CustomerAuth::current();
        $onWishlist = false;
        if ($customer) {
            // The heart is filled in if the product is already on the customer's list.
            $stmt = $this->pdo->prepare('SELECT 1 FROM wishlist_items WHERE customer_id = ? AND product_id = ?');
            $stmt->execute([$customer['id'], $product->id]);
            $onWishlist = (bool)$stmt->fetchColumn();
        }
        // A guest has no wishlist and no review; the view then leaves these parts out.
        return [
            'batteryPageUrl' => $product->containsBattery && Page::findForSlugAndLanguage('battery-return', I18n::current(), $this->container->make(SettingsRepository::class))
                ? rtrim(SITE_URL, '/') . '/page/battery-return' : '',
            'onWishlist'     => $onWishlist,
            'reviewsEnabled' => $reviews->enabled(),
            'reviews'        => $reviews->enabled() ? $reviews->approved($product->id) : [],
            'mayReview'      => $customer && $reviews->mayWrite($product->id, (int)$customer['id']),
            'ownReview'      => $customer ? $reviews->own($product->id, (int)$customer['id']) : null,
        ];
    }

    /**
     * POST /product/{slug}/review - from customers who have received the product.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function review(Request $request): Response
    {
        // Stop if the form does not come from a page of this shop, see Core\Csrf.
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        if ($guard = $this->requireCustomerLogin()) {
            return $guard;
        }
        // Whether the customer may write is checked here again: the form could have been sent
        // without the page.
        $product = Product::findBySlug((string)$request->routeParam('slug', ''));
        $reviews = $this->container->make(Reviews::class);
        $customer = CustomerAuth::current();
        if (!$product || !$reviews->mayWrite($product->id, (int)$customer['id'])) {
            return Response::error(__('review.not_allowed'), 403);
        }
        $rating = (int)$request->post('rating', 0);
        $text = trim((string)$request->post('review_text', ''));
        if ($rating < 1 || $rating > 5 || mb_strlen($text) > Reviews::MAX_LENGTH) {
            $this->flash('error', __($rating < 1 || $rating > 5 ? 'review.choose_stars' : 'validation.input_too_long'));
        } else {
            $reviews->save($product->id, $customer, $rating, $text);
            $this->flash('success', __('review.thanks'));
        }
        return $this->redirect('/product/' . urlencode($product->slug) . '#reviews');
    }
}
