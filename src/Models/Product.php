<?php

namespace ShopRex\Models;

use ShopRex\Core\Shop;
use ShopRex\Core\Model;
use ShopRex\Services\DiscountCalculator;
use ShopRex\Services\TaxCalculator;

/**
 * A typed product object, used by the product page
 * (Controllers\Storefront\ProductController). Listing pages (home, category,
 * search), the cart and the back office work on plain arrays through
 * DiscountCalculator/TaxCalculator and the view helpers.
 * toArray() bridges the two: it produces the exact same associative-array
 * shape those services already expect, so a Product's price/tax/discount
 * can be computed with the identical, single implementation either way.
 */
class Product extends Model
{
    /** @var string */
    protected static string $table = 'products';

    /** @var int|null */
    public ?int $categoryId = null;
    // Stock keeping unit - the merchant's own inventory code, distinct from
    // the database id and from $slug (the URL identifier).
    /** @var string */
    public string $sku = '';
    /** @var string */
    public string $name = '';
    // URL-friendly identifier, e.g. "classic-t-shirt" - what /product/{slug} matches on.
    /** @var string */
    public string $slug = '';
    /** @var string|null */
    public ?string $shortDescription = null;
    /** @var string|null */
    public ?string $description = null;
    /**
     * Base price in the default language/currency - always the DEFAULT
     * language's content (product name/description translations live in a
     * separate table via TranslationOverlay, but price is never translated,
     * just currency-formatted - see claude_architecture.md).
     *
     * @var float
     */
    public float $price = 0.0;
    // 'none' | 'percent' | 'amount' - see Services\DiscountCalculator for
    // how this combines with discountValue/discountStartsAt/discountEndsAt.
    /** @var string */
    public string $discountType = 'none';
    /** @var float|null */
    public ?float $discountValue = null;
    /** @var string|null */
    public ?string $discountStartsAt = null;
    /** @var string|null */
    public ?string $discountEndsAt = null;
    // Optional scheduling window during which this product is actually
    // orderable/visible - see isCurrentlyAvailable().
    /**
     * Approved reviews only - see Services\Reviews.
     *
     * @var float|null
     */
    public ?float $ratingAverage = null;
    /** @var int */
    public int $ratingCount = 0;
    /** @var string|null */
    public ?string $availableFrom = null;
    /** @var string|null */
    public ?string $availableUntil = null;
    /** @var int|null */
    public ?int $taxRateId = null;
    /**
     * Whether the admin-entered $price was typed as 'net' (tax-exclusive) or
     * 'gross' (tax-inclusive) - affects how the admin edit form displays/
     * interprets the price field, not how it's stored (price is always
     * stored net internally).
     *
     * @var string
     */
    public string $priceEntryMode = 'net';
    /**
     * What the cheapest and the dearest choice of options add, including tax
     * (Services\ProductOptions).
     *
     * @var float
     */
    public float $surchargeFrom = 0.0;
    /** @var float */
    public float $surchargeTo = 0.0;
    /** @var int */
    public int $stockQuantity = 0;
    /**
     * Below this quantity, the admin UI flags the product as "low stock" -
     * purely a display threshold, doesn't block sales by itself.
     *
     * @var int
     */
    public int $stockThreshold = 5;
    /**
     * Optional cap on how many units one customer can buy in a single order.
     *
     * @var int|null
     */
    public ?int $maxOrderQuantity = null;
    /**
     * Used to compute cart shipping weight (see Models\Cart::getWeightKg()).
     *
     * @var float|null
     */
    public ?float $weightKg = null;
    // Working days; null = the shop's usual delivery time.
    /** @var int|null */
    public ?int $deliveryDaysMin = null;
    /** @var int|null */
    public ?int $deliveryDaysMax = null;
    // Content of one piece, for the base price (Support\BasePrice).
    /** @var float|null */
    public ?float $contentAmount = null;
    /** @var string|null */
    public ?string $contentUnit = null;
    /**
     * 'active' | other statuses (e.g. draft/archived) - only 'active'
     * products are ever shown/purchasable on the storefront.
     *
     * @var string
     */
    public string $status = 'active';
    /**
     * Warranty/battery/hygiene disclosure fields.
     * Legally-required minimum warranty length in months (see RmaTicket::isEligible()).
     *
     * @var int
     */
    public int $statutoryWarrantyMonths = 24;
    // Optional longer warranty the seller/manufacturer voluntarily offers on
    // top of the statutory minimum - null means none is offered.
    /** @var int|null */
    public ?int $manufacturerWarrantyMonths = null;
    /** @var string|null */
    public ?string $manufacturerWarrantyNotes = null;
    /**
     * Disclosure flags used to show required legal notices/handling warnings
     * at checkout and on the product page (batteries, hygiene items).
     *
     * @var bool
     */
    public bool $containsBattery = false;
    /**
     * Hygiene-flagged products are excluded from the right-of-withdrawal
     * flow per item (see Models\WithdrawalRequest's class docblock).
     *
     * @var bool
     */
    public bool $isHygieneProduct = false;
    // Sold as a download: no stock, no shipping (Services\Downloads).
    /** @var bool */
    public bool $isDigital = false;
    /**
     * Where its license keys come from, one of Services\LicenseKeys::MODES.
     *
     * @var string
     */
    public string $licenseMode = 'none';
    /** @var string|null */
    public ?string $createdAt = null;
    /** @var string|null */
    public ?string $updatedAt = null;

    // Not real columns - populated by whichever query subquery-joined them
    // (see Product::findBySlug()), kept as plain properties so toArray()
    // reproduces the exact shape DiscountCalculator/TaxCalculator expect.
    /** @var string|null */
    public ?string $primaryImage = null;
    /** @var string|null */
    public ?string $primaryCroppedImage = null;
    /** @var float|null */
    public ?float $taxRatePercent = null;

    /**
     * Single active product by slug
     *
     * @param string $slug The last part of the product's address
     * @return self|null
     */
    public static function findBySlug(string $slug): ?self
    {
        // Only 'active' products are ever resolvable by slug - a
        // draft/archived product's page effectively doesn't exist to a visitor.
        $stmt = static::pdo()->prepare(
            "SELECT p.*, " . self::ratingSql() . ", (SELECT rate FROM tax_rates WHERE id = p.tax_rate_id) AS tax_rate_percent
             FROM products p WHERE p.slug = ? AND p.status = 'active' AND " . self::inShopSql()
        );
        $stmt->execute([$slug]);
        $row = $stmt->fetch();
        return $row ? (new self())->fill($row) : null;
    }

    /**
     * Outside its available_from/available_until window, a product is treated exactly like it doesn't exist.
     *
     * @return bool
     */
    public function isCurrentlyAvailable(): bool
    {
        return self::isRowCurrentlyAvailable(['available_from' => $this->availableFrom, 'available_until' => $this->availableUntil]);
    }

    /**
     * Same check as isCurrentlyAvailable(), for callers holding a raw
     * fetchAll() row rather than a hydrated Product (admin product list -
     * see Controllers\Admin\ProductAdminController - deliberately queries
     * plain arrays rather than a Model per entity, matching every other
     * admin CRUD list in this codebase).
     *
     * @param array<string, mixed> $product Row from the products table
     * @return bool
     */
    public static function isRowCurrentlyAvailable(array $product): bool
    {
        $now = new \DateTimeImmutable();
        // Not available yet - scheduled to go on sale in the future.
        if (!empty($product['available_from']) && $now < new \DateTimeImmutable($product['available_from'])) {
            return false;
        }
        // No longer available - the sale window has already ended.
        if (!empty($product['available_until']) && $now > new \DateTimeImmutable($product['available_until'])) {
            return false;
        }
        return true;
    }

    /**
     * Condition for a WHERE: the product (alias p) is offered in the current shop. Every query for
     * customers needs it, because all shops share the table.
     *
     * @return string
     */
    public static function inShopSql(): string
    {
        return 'EXISTS (SELECT 1 FROM product_shops in_shop WHERE in_shop.product_id = p.id AND in_shop.shop_id = ' . Shop::id() . ')';
    }

    /**
     * Columns with the rating of the product (alias p) by the customers of the current shop.
     *
     * @return string
     */
    private static function ratingSql(): string
    {
        $column = fn (string $name): string => "(SELECT rated.$name FROM product_shops rated WHERE rated.product_id = p.id AND rated.shop_id = " . Shop::id() . ')';
        return $column('rating_average') . ' AS rating_average, COALESCE(' . $column('rating_count') . ', 0) AS rating_count';
    }

    /**
     * SQL fragment (no leading AND) restricting a `p`-aliased query to rows inside their availability window.
     *
     * @return string
     */
    public static function availabilityWindowSql(): string
    {
        // Mirrors isRowCurrentlyAvailable()'s logic but expressed as SQL, so
        // listing queries (category/search pages) can filter unavailable
        // products out directly in the database instead of fetching every
        // row and filtering in PHP afterward.
        return "(p.available_from IS NULL OR p.available_from <= NOW()) AND (p.available_until IS NULL OR p.available_until >= NOW())";
    }

    /**
     * Display URL for a single product_images row
     *
     * @param array<string, mixed> $image Row from the product_images table
     * @return string
     */
    public static function imageUrl(array $image): string
    {
        return uploadUrl() . ($image['cropped_path'] ?: $image['image_path']);
    }

    /**
     * This product's currently-active discount details (if any), or null - a thin object-oriented
     * wrapper around DiscountCalculator, which does the actual work on the array shape (see class
     * docblock on why toArray() bridges the two).
     *
     * @param DiscountCalculator $discounts Calculates discounts
     * @return array{type: string, value: float, label: string, starts_at: string|null, ends_at: string|null}|null
     */
    public function activeDiscount(DiscountCalculator $discounts): ?array
    {
        return $discounts->activeFor($this->toArray());
    }

    /**
     * The tax percentage that applies to this product (0 if VAT is disabled shop-wide).
     *
     * @param TaxCalculator $tax Calculates with tax rates
     * @return float
     */
    public function taxRatePercentValue(TaxCalculator $tax): float
    {
        return $tax->percentFor($this->toArray());
    }

    /**
     * Price including tax without any discount.
     *
     * @param TaxCalculator $tax Calculates with tax rates
     * @return float
     */
    public function regularPrice(TaxCalculator $tax): float
    {
        return $tax->regularPrice($this->toArray());
    }

    /**
     * GROSS (tax-included) price after discount - what should actually be shown to a shopper as "the price".
     *
     * @param TaxCalculator $tax Calculates with tax rates
     * @return float
     */
    public function grossPrice(TaxCalculator $tax): float
    {
        return $tax->grossPrice($this->toArray());
    }

    /**
     * Same associative-array shape the services and templates expect - lets this typed Product object
     * be handed to DiscountCalculator/TaxCalculator (which only know how to work with plain arrays)
     * without those services needing a second, object-aware code path.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->toRow();
    }

    /**
     * How many pieces can be bought: with options, of all combinations together. A download needs a file or a license key.
     *
     * @return string
     */
    public static function availableStockSql(): string
    {
        return "(CASE WHEN p.is_digital = 1 THEN (CASE p.license_mode WHEN 'pool' THEN " . \ShopRex\Services\LicenseKeys::availableSql('p.id') . " WHEN 'manual' THEN 1 WHEN 'generated' THEN 1 ELSE (SELECT COUNT(*) FROM product_files WHERE product_id = p.id) END)
            WHEN EXISTS (SELECT 1 FROM product_options WHERE product_id = p.id) THEN (SELECT COALESCE(SUM(stock_quantity), 0) FROM product_variants WHERE product_id = p.id)
            ELSE p.stock_quantity END)";
    }

    /**
     * The columns a product needs in a list, see product/card.php.
     *
     * @return string
     */
    public static function listColumnsSql(): string
    {
        $image = fn (string $column): string => "(SELECT $column FROM product_images WHERE product_id = p.id ORDER BY is_primary DESC, sort_order, id LIMIT 1)";
        return 'p.*, ' . self::ratingSql() . ', ' . $image('image_path') . ' AS primary_image, ' . $image('cropped_path') . ' AS primary_cropped_image,
            (SELECT rate FROM tax_rates WHERE id = p.tax_rate_id) AS tax_rate_percent, ' . self::availableStockSql() . ' AS available_stock';
    }

    /**
     * Whether another product or one of its variants already uses this SKU.
     *
     * @param string   $sku   Article number
     * @param int|null $ownId Id of the record being edited, which may keep its own; null for a new one
     * @param \PDO     $pdo   Connection to the database
     * @return bool
     */
    public static function skuIsTaken(string $sku, ?int $ownId, \PDO $pdo): bool
    {
        $stmt = $pdo->prepare('SELECT (SELECT COUNT(*) FROM products WHERE sku = ? AND id != ?) + (SELECT COUNT(*) FROM product_variants WHERE sku = ? AND product_id != ?)');
        $stmt->execute([$sku, $ownId ?? 0, $sku, $ownId ?? 0]);
        return (bool)$stmt->fetchColumn();
    }

    /**
     * Appends -2, -3, ... if another product already uses this address (two products may well have the same name).
     *
     * @param string   $slug  The wanted last part of the product's address
     * @param int|null $ownId Id of the record being edited, which may keep its own; null for a new one
     * @param \PDO     $pdo   Connection to the database
     * @return string
     */
    public static function freeSlug(string $slug, ?int $ownId, \PDO $pdo): string
    {
        $stmt = $pdo->prepare('SELECT 1 FROM products WHERE slug = ? AND id != ?');
        for ($n = 1; ; $n++) {
            $candidate = $n === 1 ? $slug : "$slug-$n";
            $stmt->execute([$candidate, $ownId ?? 0]);
            if (!$stmt->fetchColumn()) {
                return $candidate;
            }
        }
    }
}
