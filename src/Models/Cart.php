<?php

namespace ShopRex\Models;

use ShopRex\Core\Shop;
use ShopRex\Core\Auth\CustomerAuth;
use ShopRex\Core\Session;
use ShopRex\Services\Coupons;
use ShopRex\Services\I18n;
use ShopRex\Services\Market;
use ShopRex\Services\Quotes;
use ShopRex\Services\SettingsRepository;
use ShopRex\Services\ShownSums;
use ShopRex\Services\TaxCalculator;
use ShopRex\Services\TranslationOverlay;

/**
 * Session-based shopping cart - a request-scoped instance (held as a
 * Container singleton, so every controller in one request shares the same
 * Cart object) backed by the Session wrapper instead of touching
 * $_SESSION['cart'] directly. Every read/write to the cart in the app goes
 * through this one class's API - Controllers\Storefront\CartController and
 * the getCartItemCount() view-helper shim (used by the storefront nav's
 * cart badge) never touch $_SESSION itself.
 *
 * SECURITY (see docs/SECURITY_AUDIT.md finding #1): every per-option-value
 * lookup in getItems() below is scoped by `po.product_id = ?` - do not
 * remove that scoping, it is what stops an option-value id borrowed from a
 * *different* product's option group from having its price_modifier/
 * stock_quantity applied here.
 */
final class Cart
{
    // The $_SESSION array key everything is stored under, via the Session
    // wrapper - kept as a single constant so it's only ever written in one place.
    private const SESSION_KEY = 'cart';
    private const COUPON_KEY = 'cart_coupon';
    private const QUOTE_KEY = 'cart_quote';

    /**
     * Result of the last getItems() call: ['key' => ..., 'cart' => ...].
     *
     * @var array{key: string, cart: array<string, mixed>}|null
     */
    private ?array $priced = null;

    /**
     * The lines of the quote being ordered, read once: ['key' => ..., 'lines' => ...].
     *
     * @var array{key: string, lines: array<string, mixed>|null}|null
     */
    private ?array $quoted = null;

    /**
     * Stores what it is given, for the functions below. PHP does that by itself for parameters
     * marked "private" or "public", so there is nothing left to do here.
     *
     * @param Session            $session      The visitor's session
     * @param \PDO               $pdo          Connection to the database
     * @param TranslationOverlay $translations Puts translated texts into rows
     * @param TaxCalculator      $tax          Calculates with tax rates
     * @param Coupons            $coupons      Checks and applies coupons
     * @param Market             $market       Who is buying, and where
     * @param SettingsRepository $settings     The shop's settings
     * @param Quotes             $quotes       Offers the shop has made
     */
    public function __construct(
        private readonly Session $session,
        private readonly \PDO $pdo,
        private readonly TranslationOverlay $translations,
        private readonly TaxCalculator $tax,
        private readonly Coupons $coupons,
        private readonly Market $market,
        private readonly SettingsRepository $settings,
        private readonly Quotes $quotes,
    ) {
    }

    /**
     * Raw cart line array as stored in the session - each entry is a lightweight {product_id,
     * option_value_ids, quantity} record, NOT the priced/hydrated data getItems() returns;
     * deliberately private so nothing outside this class touches the session's raw shape directly.
     *
     * @return array<string, mixed>
     */
    private function lines(): array
    {
        return $this->quoteLines() ?? $this->session->get(self::SESSION_KEY, []);
    }

    /**
     * The lines of the quote that is being ordered. They take the place of the cart, which is there
     * again afterwards.
     *
     * @return array<string, mixed>|null Null without a quote
     */
    private function quoteLines(): ?array
    {
        $id = $this->quoteId();
        if ($id === null) {
            return null;
        }
        $key = $id . '|' . (CustomerAuth::current()['id'] ?? 0);
        if (($this->quoted['key'] ?? null) !== $key) {
            $this->quoted = ['key' => $key, 'lines' => $this->quotes->cartLines($id, (int)(CustomerAuth::current()['id'] ?? 0))];
        }
        if ($this->quoted['lines'] === null) {
            $this->useQuote(null); // expired, ordered, or somebody else has signed in
        }
        return $this->quoted['lines'];
    }

    /**
     * The quote that is being ordered.
     *
     * @return int|null Id of the quote, null if it is the usual cart
     */
    public function quoteId(): ?int
    {
        return (int)$this->session->get(self::QUOTE_KEY, 0) ?: null;
    }

    /**
     * Puts a quote in the place of the cart, or ends that.
     *
     * @param int|null $id Id of the quote, null for the usual cart
     * @return void
     */
    public function useQuote(?int $id): void
    {
        $this->quoted = null;
        $id ? $this->session->set(self::QUOTE_KEY, $id) : $this->session->remove(self::QUOTE_KEY);
    }

    /**
     * Saves the cart's lines in the session.
     *
     * @param array<string, mixed> $lines The lines, by their key
     * @return void
     */
    private function setLines(array $lines): void
    {
        $this->session->set(self::SESSION_KEY, $lines);
    }

    /**
     * Builds the cart line's unique lookup key from a product + its chosen options - sorting the
     * option value IDs first means "size M + color red" and "color red + size M" (same options,
     * different submission order) always produce the same key, so they merge into one line instead of
     * two.
     *
     * @param int   $productId      Id of the product
     * @param int[] $optionValueIds Ids of the chosen option values, one per option
     * @return string
     */
    public function key(int $productId, array $optionValueIds): string
    {
        sort($optionValueIds);
        return $productId . ':' . (empty($optionValueIds) ? '0' : implode('-', $optionValueIds));
    }

    /**
     * The product_variants row for this exact set of chosen option values
     * (order-independent), or null if the product has no variant matrix
     * for it. A match requires every one of the product's option groups
     * to be represented - a partial/empty selection never matches.
     *
     * @param int   $productId      Id of the product
     * @param int[] $optionValueIds Ids of the chosen option values, one per option
     * @return array<string, mixed>|null
     */
    public function findVariant(int $productId, array $optionValueIds): ?array
    {
        // Normalizes the input: cast every id to int (defends against
        // non-numeric junk), drop duplicates, and re-index - so the same
        // logical selection always compares equal regardless of how it
        // arrived (order, duplicate values, string vs int types).
        $optionValueIds = array_values(array_unique(array_map('intval', $optionValueIds)));
        if (empty($optionValueIds)) {
            return null;
        }

        // A product's variant matrix must be matched by picking exactly one
        // value from EVERY one of its option groups - so if the number of
        // submitted option value IDs doesn't equal the product's actual
        // number of option groups, it can't possibly be a complete,
        // therefore valid, selection.
        $groupCountStmt = $this->pdo->prepare('SELECT COUNT(*) FROM product_options WHERE product_id = ?');
        $groupCountStmt->execute([$productId]);
        $groupCount = (int)$groupCountStmt->fetchColumn();
        if ($groupCount === 0 || $groupCount !== count($optionValueIds)) {
            return null;
        }

        // Finds every product_variants row (scoped to pv.product_id = ? -
        // this product only) that has a product_variant_values row for
        // EVERY submitted option value id: GROUP BY + HAVING COUNT(*) =
        // $groupCount means "this variant matched at least $groupCount of
        // the submitted values", which combined with the equal-group-count
        // check above rules out a partial match.
        // The second condition rules out a variant with MORE values than
        // were submitted.
        $placeholders = implode(',', array_fill(0, count($optionValueIds), '?'));
        $stmt = $this->pdo->prepare(
            "SELECT pv.*, (SELECT COALESCE(cropped_path, image_path) FROM product_images WHERE id = pv.image_id) AS image FROM product_variants pv
             JOIN product_variant_values pvv ON pvv.product_variant_id = pv.id
             WHERE pv.product_id = ? AND pvv.product_option_value_id IN ($placeholders)
             GROUP BY pv.id
             HAVING COUNT(*) = ? AND (SELECT COUNT(*) FROM product_variant_values x WHERE x.product_variant_id = pv.id) = COUNT(*)
             ORDER BY pv.id LIMIT 1"
        );
        $stmt->execute([$productId, ...$optionValueIds, $groupCount]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Adds a product (with an optional set of chosen option values) to the cart, or increases the
     * quantity of a matching line that's already there. Note this only stores raw IDs/quantities - no
     * pricing/stock validation happens here, that's all deferred to getItems() being called later (see
     * its docblock).
     *
     * @param int   $productId      Id of the product
     * @param int[] $optionValueIds Ids of the chosen option values, one per option
     * @param int   $quantity       Number of pieces
     * @return void
     */
    public function add(int $productId, array $optionValueIds, int $quantity): void
    {
        $lines = $this->lines();
        // array_filter drops zero/falsy values after casting to int, so a
        // stray "0" or empty option slot doesn't get stored as a real option selection.
        $optionValueIds = array_values(array_filter(array_map('intval', $optionValueIds)));
        $key = $this->key($productId, $optionValueIds);

        if (isset($lines[$key])) {
            // Same product + same options already in the cart - just bump
            // the existing line's quantity rather than creating a duplicate line.
            $lines[$key]['quantity'] += $quantity;
        } else {
            $lines[$key] = [
                'product_id'       => $productId,
                'option_value_ids' => $optionValueIds,
                'quantity'         => $quantity,
            ];
        }
        $this->setLines($lines);
    }

    /**
     * Sets a cart line to an exact quantity (used by the cart page's quantity inputs) - setting it to
     * 0 or less removes the line entirely rather than leaving a zero-quantity row behind.
     *
     * @param string $key      Key of the line, see key()
     * @param int    $quantity Number of pieces
     * @return void
     */
    public function updateQuantity(string $key, int $quantity): void
    {
        $lines = $this->lines();
        if ($quantity <= 0) {
            unset($lines[$key]);
            $this->setLines($lines);
            return;
        }
        if (isset($lines[$key])) {
            $lines[$key]['quantity'] = $quantity;
            $this->setLines($lines);
        }
    }

    /**
     * Removes one line from the cart entirely, identified by its key() value.
     *
     * @param string $key Key of the line, see key()
     * @return void
     */
    public function remove(string $key): void
    {
        $lines = $this->lines();
        unset($lines[$key]);
        $this->setLines($lines);
    }

    /**
     * Empties the whole cart - called after an order is successfully placed.
     *
     * @return void
     */
    public function clear(): void
    {
        if ($this->quoteId() !== null) {
            $this->useQuote(null); // the usual cart stays
            return;
        }
        $this->setLines([]);
        $this->setCoupon('');
    }

    /**
     * The code the customer entered ('' = none). Whether it applies is decided in getItems(), every time.
     *
     * @param string $code Code of the coupon
     * @return void
     */
    public function setCoupon(string $code): void
    {
        $this->session->set(self::COUPON_KEY, Coupons::clean($code));
    }

    /**
     * The coupon code the customer entered, or "". Whether it is valid is checked
     * again each time it counts.
     *
     * @return string
     */
    public function couponCode(): string
    {
        return $this->quoteId() !== null ? '' : (string)$this->session->get(self::COUPON_KEY, ''); // quotes have their own price
    }

    /**
     * Existing quantity already in the cart for this exact key - used by CartController's add-quantity-cap checks.
     *
     * @param string $key Key of the line, see key()
     * @return int
     */
    public function quantityFor(string $key): int
    {
        return (int)($this->lines()[$key]['quantity'] ?? 0);
    }

    /**
     * Whether a line with this exact key is currently in the cart.
     *
     * @param string $key Key of the line, see key()
     * @return bool
     */
    public function has(string $key): bool
    {
        return isset($this->lines()[$key]);
    }

    /**
     * Total number of individual units across every cart line (not the number of distinct lines) -
     * what a cart icon's badge count typically shows.
     *
     * @return int
     */
    public function count(): int
    {
        $count = 0;
        foreach ($this->lines() as $item) {
            $count += (int)$item['quantity'];
        }
        return $count;
    }

    /**
     * True if exactly one value was chosen from every option group. If the
     * product has a list of combinations, the chosen one must be on it -
     * otherwise a made-up mix (say, two sizes and no colour) would have no
     * stock of its own and could be sold without limit.
     *
     * @param int                       $productId      Id of the product
     * @param int[]                     $optionValueIds Ids of the chosen option values, one per option
     * @param array<string, mixed>|null $variant        Row from the product_variants table, null if there is none
     * @return bool
     */
    public function isCompleteSelection(int $productId, array $optionValueIds, ?array $variant): bool
    {
        if ($variant !== null) {
            return true; // findVariant() only returns complete matches
        }
        // One "?" for each value. An empty list would be a mistake in SQL, and NULL matches
        // nothing.
        $marks = $optionValueIds ? implode(',', array_fill(0, count($optionValueIds), '?')) : 'NULL';
        // Count how many options the product has, how many of them the chosen values belong to, and
        // whether there are fixed combinations.
        $stmt = $this->pdo->prepare(
            "SELECT (SELECT COUNT(*) FROM product_options WHERE product_id = ?) AS option_groups,
                    (SELECT COUNT(DISTINCT po.id) FROM product_option_values ov JOIN product_options po ON po.id = ov.product_option_id
                     WHERE po.product_id = ? AND ov.id IN ($marks)) AS chosen_groups,
                    EXISTS (SELECT 1 FROM product_variants WHERE product_id = ?) AS has_variants"
        );
        $stmt->execute([$productId, $productId, ...array_values($optionValueIds), $productId]);
        $count = $stmt->fetch();
        // Complete: one value per option, and no fixed combination that was missed.
        $groups = (int)$count['option_groups'];
        return $groups === count($optionValueIds) && $groups === (int)$count['chosen_groups']
            && ($groups === 0 || !$count['has_variants']);
    }

    /**
     * Prices one product+quantity+options combination, re-reading current
     * product/option data from the database - this is getItems()'s
     * per-line logic, extracted into its own public method so anything
     * else that needs to price a line item honestly (not just the
     * session-backed cart) can call the exact same, single implementation
     * rather than re-deriving price/tax/stock a second time. Used by
     * Services\OrderEditingService for admin-created/edited orders.
     *
     * Returns null if the product no longer exists (getItems() skips that
     * line entirely, same as before this extraction). See this class's
     * docblock SECURITY note - the "AND po.product_id = ?" scoping below
     * must never be removed.
     *
     * @param int         $productId      Id of the product
     * @param int         $quantity       Number of pieces
     * @param int[]       $optionValueIds Ids of the chosen option values, one per option
     * @param string|null $lang           Language code, e.g. "de"
     * @param float|null  $netPrice       Price without tax from a quote, null for the usual one
     * @return array<string, mixed>|null
     */
    public function priceLine(int $productId, int $quantity, array $optionValueIds, ?string $lang = null, ?float $netPrice = null): ?array
    {
        $lang = $lang ?? I18n::current();
        $stmt = $this->pdo->prepare(
            "SELECT p.id, p.sku, p.name, p.slug, p.price, p.tax_rate_id, p.discount_type, p.discount_value, p.discount_starts_at, p.discount_ends_at, p.stock_quantity, p.weight_kg, p.max_order_quantity, p.min_order_quantity, p.quantity_step, p.delivery_days_min, p.delivery_days_max, p.content_amount, p.content_unit, p.contains_battery, p.is_digital, p.license_mode,
                    CASE WHEN p.license_mode = 'pool' THEN " . \ShopRex\Services\LicenseKeys::availableSql('p.id') . " ELSE 0 END AS free_keys,
                    EXISTS (SELECT 1 FROM product_files WHERE product_id = p.id) AS has_files,
                    " . Product::inShopSql() . " AS in_shop, p.status, p.available_from, p.available_until,
                    (SELECT rate FROM tax_rates WHERE id = p.tax_rate_id) AS tax_rate_percent,
                    (SELECT image_path FROM product_images WHERE product_id = p.id ORDER BY is_primary DESC, sort_order ASC LIMIT 1) AS primary_image,
                    (SELECT cropped_path FROM product_images WHERE product_id = p.id ORDER BY is_primary DESC, sort_order ASC LIMIT 1) AS primary_cropped_image
             FROM products p WHERE p.id = ?"
        );
        $stmt->execute([$productId]);
        $product = $stmt->fetch();
        if (!$product) {
            return null; // product removed/deleted
        }
        // Overlays this visitor's language onto the product's
        // name/description before it's shown anywhere in the cart.
        $product = $this->translations->applyToProduct($product, $lang);

        // Including tax: the price the customer saw on the product page. In the shop's own country
        // and currency for now; it is turned into the buyer's below, once it is complete.
        $unitPrice = $this->tax->grossPrice($product, $quantity);
        $taxRate = $this->tax->buyerPercent($product);
        $optionLabels = [];
        $availableStock = (int)$product['stock_quantity'];
        $variantId = null;
        $variant = null;

        if ($optionValueIds) {
            // With options, the stock is that of the exact combination
            $variant = $this->findVariant($productId, $optionValueIds);
            $variantId = $variant ? (int)$variant['id'] : null;
            $availableStock = $variant ? (int)$variant['stock_quantity'] : 0;

            // SECURITY (docs/SECURITY_AUDIT.md finding #1): this query is
            // deliberately scoped by "po.product_id = ?" - without that
            // condition, an attacker could submit an option_value_id that
            // belongs to a completely different, unrelated product and have
            // ITS price_modifier/stock_quantity applied to THIS product's
            // line (e.g. subtracting a large negative modifier to get this
            // item almost free, or borrowing a higher stock_quantity to
            // bypass a real low-stock limit). Do not remove it.
            $optStmt = $this->pdo->prepare(
                'SELECT ov.id, COALESCE(povt.value, ov.value) AS value, ov.price_modifier,
                        COALESCE(pot.name, po.name) AS option_name
                 FROM product_option_values ov
                 JOIN product_options po ON po.id = ov.product_option_id
                 LEFT JOIN product_option_translations pot ON pot.product_option_id = po.id AND pot.language = ?
                 LEFT JOIN product_option_value_translations povt ON povt.product_option_value_id = ov.id AND povt.language = ?
                 WHERE po.product_id = ? AND ov.id IN (' . implode(',', array_fill(0, count($optionValueIds), '?')) . ')'
            );
            $optStmt->execute([$lang, $lang, $productId, ...array_values($optionValueIds)]);
            $chosen = array_column($optStmt->fetchAll(), null, 'id');
            foreach ($optionValueIds as $optionValueId) {
                $option = $chosen[(int)$optionValueId] ?? null;
                // A crafted/stale option_value_id that doesn't belong to
                // this product simply returns no row (thanks to the
                // product_id scoping above) and is silently skipped
                // instead of contributing anything to price/stock.
                if ($option) {
                    $unitPrice += (float)$option['price_modifier'];
                    $optionLabels[] = withColon($option['option_name'], $lang) . ' ' . $option['value'];
                }
            }
        }

        if ($product['is_digital']) {
            // A download never runs out, license keys that the shop has bought do.
            $availableStock = $product['license_mode'] === 'pool' ? (int)$product['free_keys'] : PHP_INT_MAX;
        }

        // Never let a (mis-scoped or otherwise unexpected) negative
        // option modifier push a line into negative territory.
        if ($netPrice !== null) { // from a quote, options included
            $unitPrice = $netPrice * (1 + $this->tax->percentFor($product) / 100);
        }
        $unitPrice = $this->tax->buyerPrice($product, round(max(0.0, $unitPrice), 2));
        $lineTotal = TaxCalculator::lineTotal($unitPrice, $quantity, $taxRate, $this->market->showsNet());
        $hasMinimums = $netPrice === null && $this->settings->get('b2b_minimums_enabled', '0') === '1';
        $lineTax = TaxCalculator::contained($lineTotal, $taxRate);

        return [
            'product_id'         => $product['id'],
            // Whether a visitor may buy exactly this right now. The back
            // office may also put e.g. an archived product into an order.
            'purchasable'        => $product['status'] === 'active' && $product['in_shop']
                && Product::isRowCurrentlyAvailable($product)
                && (!$product['is_digital'] || $product['has_files'] || $product['license_mode'] !== 'none')
                && $this->isCompleteSelection($productId, $optionValueIds, $variant),
            'option_value_ids'   => $optionValueIds,
            'variant_id'         => $variantId,
            'name'               => $product['name'],
            'sku'                => $variant['sku'] ?? $product['sku'],
            'slug'               => $product['slug'],
            'image'              => !empty($variant['image']) ? uploadUrl() . $variant['image'] : getPrimaryImage($product),
            'option_label'       => $optionLabels ? implode(', ', $optionLabels) : null,
            'unit_price'         => $unitPrice,
            'quantity'           => $quantity,
            'line_total'         => $lineTotal,
            'tax_rate'           => $taxRate,
            'tax_amount'         => $lineTax,
            'available_stock'    => $availableStock,
            'weight_kg'          => (float)($product['weight_kg'] ?? 0),
            'delivery_days_min'  => $product['delivery_days_min'],
            'delivery_days_max'  => $product['delivery_days_max'],
            'content_amount'     => $product['content_amount'],
            'content_unit'       => $product['content_unit'],
            'contains_battery'   => (bool)$product['contains_battery'],
            'is_digital'         => (int)$product['is_digital'],
            'license_mode'       => $product['is_digital'] ? $product['license_mode'] : 'none',
            'max_order_quantity' => $product['max_order_quantity'] !== null && $netPrice === null ? (int)$product['max_order_quantity'] : null,
            'min_order_quantity' => $hasMinimums ? max(1, (int)$product['min_order_quantity']) : 1,
            'quantity_step'      => $hasMinimums ? max(1, (int)$product['quantity_step']) : 1,
        ];
    }

    /**
     * Hydrate cart lines with current product/option data from the DB.
     * All prices include tax; what an order with these goods costs in the
     * end, and how much tax that contains, comes from totals().
     *
     * @return array{items: array<int, array<string, mixed>>, subtotal: float, discount: float, coupon: array<string, mixed>|null, coupon_problem: string|null}
     */
    public function getItems(): array
    {
        // One page asks for this several times (items, weight, shipping), so
        // the result is kept until the cart changes or the request ends.
        $cacheKey = md5(serialize($this->lines()) . I18n::current() . $this->couponCode() . $this->market->key());
        if (($this->priced['key'] ?? null) === $cacheKey) {
            return $this->priced['cart'];
        }

        $items = [];
        $gone = [];
        $subtotal = 0.0;
        $lang = I18n::current();

        // Every stored cart line is re-read from the database HERE, on
        // every call - nothing about price, stock, or translated text is
        // trusted from what was stored earlier (session data is just
        // product_id + chosen option IDs + quantity). This is what keeps
        // prices/stock honest even if a product was edited, discounted, or
        // ran out of stock after it was added to the cart. priceLine()
        // does the actual per-line work (see its docblock).
        foreach ($this->lines() as $key => $entry) {
            $optionValueIds = $entry['option_value_ids'];
            $priced = $this->priceLine((int)$entry['product_id'], (int)$entry['quantity'], $optionValueIds, $lang, $entry['net_price'] ?? null);
            if ($priced === null) {
                $gone[] = $key; // product deleted - also drop it from the counter in the page header
                continue;
            }
            $priced['key'] = $key;
            $items[] = $priced;

        }

        // The coupon lowers the tax of each line, so it comes before the sums.
        $coupon = $problem = null;
        if ($items && $this->couponCode() !== '') {
            $coupon = $this->coupons->find($this->couponCode());
            $customer = CustomerAuth::current();
            $problem = $this->coupons->problem($coupon, array_sum(array_column($items, 'line_total')), $customer ? (int)$customer['id'] : null, $customer['email'] ?? null);
            $coupon = $problem ? null : $coupon;
            if (($coupon['type'] ?? '') === 'fixed') {
                $coupon['value'] = $this->market->convert((float)$coupon['value']);
            }
        }
        $discount = Coupons::apply($items, $coupon['type'] ?? null, (float)($coupon['value'] ?? 0));
        foreach ($items as $item) {
            $subtotal += $item['line_total'];
        }

        if ($gone && $this->quoteId() === null) {
            $this->setLines(array_diff_key($this->lines(), array_flip($gone)));
            $cacheKey = md5(serialize($this->lines()) . I18n::current() . $this->couponCode() . $this->market->key());
        }
        $cart = [
            'items'         => $items,
            'subtotal'      => round($subtotal, 2),
            'discount'      => $discount,
            'coupon'        => $coupon,
            'coupon_problem' => $problem,
        ];
        $this->priced = ['key' => $cacheKey, 'cart' => $cart];
        return $cart;
    }

    /**
     * The sums of an order with these goods, discounts and shipping costs.
     *
     * @param array<int, array<string, mixed>> $items    Lines as in getItems()
     * @param float                            $shipping Cost of shipping
     * @return array{total: float, tax_total: float, shipping_tax: float, taxes: array<int|string, array{gross: float, tax: float}>}
     */
    public static function totals(array $items, float $shipping): array
    {
        $lines = array_map(fn ($item) => ['gross' => $item['line_total'] - ($item['discount_amount'] ?? 0.0), 'rate' => $item['tax_rate'], 'tax' => $item['tax_amount']], $items);
        $tax = TaxCalculator::breakdown($lines, $shipping);
        return ['total' => round(array_sum(array_column($lines, 'gross')) + $shipping, 2), 'tax_total' => $tax['total'], 'shipping_tax' => $tax['shipping'], 'taxes' => $tax['rates']];
    }

    /**
     * The next quantity of a product that can be ordered: at least the minimum, and whole packaging
     * units. E.g. 7 becomes 10 for a product sold in boxes of 5.
     *
     * @param array<string, mixed> $item     Line from priceLine()
     * @param int                  $quantity What the customer wants
     * @param int|null             $limit    Not more than this, e.g. the stock; null for no limit
     * @return int 0 if nothing is possible within the limit
     */
    public static function allowedQuantity(array $item, int $quantity, ?int $limit = null): int
    {
        $step = $item['quantity_step'];
        $least = (int)ceil($item['min_order_quantity'] / $step) * $step;
        $quantity = max($least, (int)ceil($quantity / $step) * $step);
        if ($limit !== null && $quantity > $limit) {
            $quantity = intdiv($limit, $step) * $step;
        }
        return $quantity >= $least ? $quantity : 0;
    }

    /**
     * What keeps this cart from being ordered: too few pieces, or too little for the customer group.
     *
     * @return string[] Messages for the customer
     */
    public function shortfalls(): array
    {
        $cart = $this->getItems();
        if ($this->quoteId() !== null || !$cart['items'] || $this->settings->get('b2b_minimums_enabled', '0') !== '1') {
            return [];
        }
        $messages = [];
        foreach ($cart['items'] as $item) {
            if (self::allowedQuantity($item, $item['quantity']) !== $item['quantity']) {
                $messages[] = self::quantityRule($item);
            }
        }
        $minimum = $this->market->convert((float)($this->market->group()['min_order_value'] ?? 0));
        if (ShownSums::ofCart($cart, 0.0, $this->market->showsNet())['subtotal'] < $minimum) {
            $messages[] = __('cart.min_order_value', ['amount' => formatPrice($minimum)]);
        }
        return $messages;
    }

    /**
     * How many pieces of a product can be ordered, in words.
     *
     * @param array<string, mixed> $item Line from priceLine()
     * @return string Empty if there is no rule
     */
    public static function quantityRule(array $item): string
    {
        $least = self::allowedQuantity($item, 1);
        return match (true) {
            $item['quantity_step'] > 1 => __('cart.quantity_step', ['name' => $item['name'], 'min' => $least, 'step' => $item['quantity_step']]),
            $least > 1 => __('cart.min_quantity', ['name' => $item['name'], 'min' => $least]),
            default => '',
        };
    }

    /**
     * Makes the next getItems() read prices and stock from the database again.
     *
     * @return void
     */
    public function refresh(): void
    {
        $this->priced = $this->quoted = null;
    }

    /**
     * Takes everything out of the cart that can't be bought any more
     * (archived, sale period over, options changed) and returns the names,
     * so the page can say what happened.
     *
     * @return string[]
     */
    public function removeUnavailable(): array
    {
        $names = [];
        foreach ($this->getItems()['items'] as $item) {
            if (!$item['purchasable']) {
                $this->remove($item['key']);
                $names[] = $item['name'];
            }
        }
        return $names;
    }

    /**
     * Weight in kg and number of pieces that have to be shipped. Downloads don't count. The
     * shipping costs depend on both.
     *
     * @param array<int, array<string, mixed>> $items Lines as in getItems()
     * @return array{0: float, 1: int} Weight in kilograms and number of pieces to be sent; downloads are neither.
     */
    public static function parcel(array $items): array
    {
        $weight = 0.0;
        $pieces = 0;
        foreach ($items as $item) {
            if (empty($item['is_digital'])) {
                $weight += $item['weight_kg'] * $item['quantity'];
                $pieces += $item['quantity'];
            }
        }
        return [$weight, $pieces];
    }

    /**
     * Every shipping method an admin has enabled, each with its weight-based price tiers attached -
     * used to populate the checkout page's shipping method choices. None if the cart holds nothing but
     * downloads.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getActiveShippingMethods(): array
    {
        if (!needsShipping($this->getItems()['items'])) {
            return [];
        }
        $methods = $this->pdo->query('SELECT * FROM shipping_methods WHERE shop_id = ' . Shop::id() . ' AND is_active = 1 ORDER BY sort_order, id')->fetchAll();
        if ($this->market->isInternational()) {
            // Only what delivers to the buyer's country. Without a list it is the shop's own.
            $places = [];
            foreach ($this->pdo->query('SELECT shipping_method_id, country_code FROM shipping_method_countries')->fetchAll() as $row) {
                $places[$row['shipping_method_id']][] = $row['country_code'];
            }
            $methods = array_values(array_filter($methods, fn ($method) => in_array($this->market->country(), $places[$method['id']] ?? [$this->market->home()], true)));
        }
        // Attaches each method's own weight tiers (e.g. "up to 2kg: €5, up
        // to 5kg: €8, ...") as a nested array.
        $tiers = [];
        foreach ($this->pdo->query('SELECT * FROM shipping_weight_tiers ORDER BY up_to_weight_kg ASC')->fetchAll() as $tier) {
            $tiers[$tier['shipping_method_id']][] = $tier;
        }
        foreach ($methods as &$method) {
            $method['weight_tiers'] = $tiers[$method['id']] ?? [];
        }
        unset($method);
        return $this->translations->applyToNames('shipping_methods', $methods);
    }

    /**
     * Name of an active shipping method in the language of the order; null if there is none with this id.
     *
     * @param int         $id   Id of the shipping method
     * @param string|null $lang Language code, e.g. "de"
     * @return string|null
     */
    public function shippingMethodName(int $id, ?string $lang = null): ?string
    {
        $stmt = $this->pdo->prepare('SELECT id, name FROM shipping_methods WHERE id = ? AND shop_id = ' . Shop::id() . ' AND is_active = 1');
        $stmt->execute([$id]);
        return $this->translations->applyToNames('shipping_methods', $stmt->fetchAll(), $lang)[0]['name'] ?? null;
    }

    /**
     * What this method costs for this cart.
     *
     * @param int $methodId Id of the shipping method
     * @return float
     */
    public function shippingCost(int $methodId): float
    {
        $cart = $this->getItems();
        [$weight, $pieces] = self::parcel($cart['items']);
        return ($cart['coupon']['type'] ?? '') === 'shipping' || $pieces === 0 ? 0.0
            : $this->calculateShippingForMethod($methodId, $weight, $cart['subtotal'], $pieces);
    }

    /**
     * Works out what shipping actually costs for one method, given the cart's real
     * weight/subtotal/quantity - this is the single source of truth CheckoutService::placeOrder()
     * calls to price shipping server-side, never trusting a client-submitted shipping cost.
     *
     * @param int   $methodId      Id of the shipping method
     * @param float $cartWeightKg  Weight of the goods in kilograms
     * @param float $subtotal      Value of the goods
     * @param int   $totalQuantity Number of pieces to be sent
     * @return float
     */
    public function calculateShippingForMethod(int $methodId, float $cartWeightKg, float $subtotal, int $totalQuantity): float
    {
        // Only an active method can be priced - a deactivated/nonexistent
        // method id just costs nothing (the caller is expected to have
        // already fallen back to "no shipping method" in that case).
        $stmt = $this->pdo->prepare('SELECT * FROM shipping_methods WHERE id = ? AND shop_id = ' . Shop::id() . ' AND is_active = 1');
        $stmt->execute([$methodId]);
        $method = $stmt->fetch();
        if (!$method) {
            return 0.0;
        }

        // Two independent "free shipping" thresholds an admin can configure
        // per method - order value OR quantity, whichever is met first wins.
        if ($method['free_shipping_min_order_value'] !== null && $subtotal >= $this->market->convert((float)$method['free_shipping_min_order_value'])) {
            return 0.0;
        }
        if ($method['free_shipping_min_quantity'] !== null && $totalQuantity >= (int)$method['free_shipping_min_quantity']) {
            return 0.0;
        }

        // Sending it to this country may cost extra.
        $stmt = $this->pdo->prepare('SELECT surcharge FROM shipping_method_countries WHERE shipping_method_id = ? AND country_code = ?');
        $stmt->execute([$methodId, $this->market->country()]);
        $surcharge = $this->market->isInternational() ? (float)$stmt->fetchColumn() : 0.0;

        $tierStmt = $this->pdo->prepare('SELECT * FROM shipping_weight_tiers WHERE shipping_method_id = ? ORDER BY up_to_weight_kg ASC');
        $tierStmt->execute([$methodId]);
        $tiers = $tierStmt->fetchAll();
        if (!$tiers) {
            return $this->market->shipping($surcharge);
        }

        // Tiers are checked lightest-first (ORDER BY up_to_weight_kg ASC) -
        // the first tier whose weight ceiling the cart fits under is the
        // one that applies.
        foreach ($tiers as $tier) {
            if ($cartWeightKg <= (float)$tier['up_to_weight_kg']) {
                return $this->market->shipping((float)$tier['price'] + $surcharge);
            }
        }

        // Cart is heavier than every configured tier - use the heaviest
        // tier's price as a base, then add a per-step surcharge for the
        // excess weight above that tier's ceiling (if the admin configured
        // an "extra weight" step price at all).
        $topTier = end($tiers);
        $cost = (float)$topTier['price'];
        if ($method['extra_weight_step_kg'] > 0 && $method['extra_weight_step_price'] !== null) {
            $overWeight = $cartWeightKg - (float)$topTier['up_to_weight_kg'];
            // Rounds UP to the next whole step - e.g. 0.1kg over a 1kg step
            // still counts as a full extra step, matching how carriers
            // typically round shipping weight brackets.
            $steps = (int)ceil($overWeight / (float)$method['extra_weight_step_kg']);
            $cost += $steps * (float)$method['extra_weight_step_price'];
        }
        return $this->market->shipping($cost + $surcharge);
    }

    /**
     * Puts the articles of an earlier order into the cart again, as far as
     * they can still be bought, at today's prices.
     *
     * @param array<int, array<string, mixed>> $orderItems order_items rows
     * @return array{0: int, 1: string[]} How many lines were added, and the names of those missing or fewer
     */
    public function addAgain(array $orderItems): array
    {
        $added = 0;
        $missing = [];
        foreach ($orderItems as $row) {
            // The option values of the old order as ids, e.g. "3,7"
            $options = array_map('intval', array_filter(explode(',', (string)$row['option_value_ids'])));
            $product = $row['product_id'] ? $this->priceLine((int)$row['product_id'], (int)$row['quantity'], $options) : null;
            // What can be added: not more than ordered then, than there is in stock, or than one
            // customer may buy, each less what is already in the cart.
            $inCart = $this->quantityFor($this->key((int)$row['product_id'], $options));
            $limit = $product && $product['purchasable'] ? min($product['available_stock'], $product['max_order_quantity'] ?? PHP_INT_MAX) : 0;
            $quantity = $limit > 0 ? self::allowedQuantity($product, $inCart + (int)$row['quantity'], $limit) - $inCart : 0;
            if ($quantity > 0) {
                $this->add((int)$row['product_id'], $options, $quantity);
                $added++;
            }
            if ($quantity < (int)$row['quantity']) {
                $missing[] = $row['product_name'];
            }
        }
        return [$added, $missing];
    }
}
