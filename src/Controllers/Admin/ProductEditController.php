<?php

namespace ShopRex\Controllers\Admin;

use ShopRex\Core\Auth\AdminShops;
use ShopRex\Core\Container;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Models\Cart;
use ShopRex\Models\Product;
use ShopRex\Services\CategoryTreeService;
use ShopRex\Services\Downloads;
use ShopRex\Services\I18n;
use ShopRex\Services\ProductImages;
use ShopRex\Services\ProductOptions;
use ShopRex\Services\SettingsRepository;
use ShopRex\Services\LicenseKeys;
use ShopRex\Services\TierPrices;
use ShopRex\Services\TaxCalculator;
use ShopRex\Services\TranslationOverlay;
use ShopRex\Support\BasePrice;
use ShopRex\Support\FormerAddress;
use ShopRex\Support\Slugger;

/**
 * Powers the "create/edit product" admin screen - the single most complex
 * page in the app. One product here isn't just a name/price/stock row: it
 * can also have per-language translations (name/description, and every
 * option group/value's translation), up to two options with values and
 * surcharges (e.g. "Size" -> S, M, L), and stock, SKU and image for every
 * combination of them. Services\ProductOptions describes their format and
 * saves them, keeping the ids, because carts and orders refer to them.
 */
final class ProductEditController extends AdminCrudController
{
    /**
     * Shared PDO connection - used directly (with an explicit transaction
     * around the whole save) rather than through a Model, since this save
     * touches half a dozen related tables atomically.
     *
     * @var \PDO
     */
    private readonly \PDO $pdo;
    /**
     * Builds the category dropdown's tree/flattened list for the form.
     *
     * @var CategoryTreeService
     */
    private readonly CategoryTreeService $categories;
    /**
     * Loads/overlays this product's (and its options'/values') per-language
     * translated text - see claude_architecture.md's Product/option translation section.
     *
     * @var TranslationOverlay
     */
    private readonly TranslationOverlay $translations;
    /**
     * Supplies the list of tax rates and whether VAT/tax is enabled at all,
     * used for the price-entry (net vs gross) and tax-rate-dropdown logic.
     *
     * @var TaxCalculator
     */
    private readonly TaxCalculator $tax;
    /**
     * Used here just to read shop-wide settings like the default language.
     *
     * @var SettingsRepository
     */
    private readonly SettingsRepository $settings;

    /**
     * Gets what the actions of this page work with: the database, the categories, the translations,
     * the tax rules and the shop's settings. The container hands it out, so that everything in one
     * request shares the same objects.
     *
     * @param Request   $request   The request being answered
     * @param Container $container Hands out the services, see src/container.php
     */
    public function __construct(Request $request, Container $container)
    {
        parent::__construct($request, $container);
        $this->pdo = $container->make(\PDO::class);
        $this->categories = $container->make(CategoryTreeService::class);
        $this->translations = $container->make(TranslationOverlay::class);
        $this->tax = $container->make(TaxCalculator::class);
        $this->settings = $container->make(SettingsRepository::class);
    }

    /**
     * Shows a blank "create new product" form.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function create(Request $request): Response
    {
        return $this->form(null);
    }

    /**
     * Shows the "edit product" form, pre-filled with one existing product's current data.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function edit(Request $request): Response
    {
        $id = (int)$request->routeParam('id', 0);
        return $this->form($id);
    }

    /**
     * Shows the form for a product: empty for a new one, filled in for an existing one. If saving
     * failed, $posted holds what was entered, so that nothing has to be typed again.
     *
     * @param int|null $id Id of the product, null for a new one
     * @param array<int|string, string> $errors Messages to show
     * @param array{product: array<string, mixed>, options: array{groups: array<int, array<string, mixed>>, variants: array<int, array<string, mixed>>}, translations: array<string, array<string, string>>, tiers: array<int, array<string, mixed>>|null}|null $posted
     *     What was entered, after a save that failed: product, options, translations. Nobody
     *     should have to type it again.
     * @return Response
     */
    private function form(?int $id, array $errors = [], ?array $posted = null): Response
    {
        $product = null;
        if ($id) {
            $stmt = $this->pdo->prepare('SELECT * FROM products WHERE id = ?');
            $stmt->execute([$id]);
            $product = $stmt->fetch();
            if (!$product) {
                $this->flash('error', __('admin.product_edit.not_found'));
                return $this->redirect('/admin/products');
            }
        }
        // What was just entered comes first, then what is stored.
        $product = $posted['product'] ?? $product;
        $options = $posted['options'] ?? ($id ? (new ProductOptions($this->pdo))->load($id) : ['groups' => [], 'variants' => []]);
        $productTranslations = $posted['translations'] ?? ($id ? $this->translations->translationsForProduct($id) : []);
        $images = $this->pdo->prepare('SELECT * FROM product_images WHERE product_id = ? ORDER BY sort_order, id');
        $images->execute([$id ?? 0]);
        $images = $images->fetchAll();

        // The choices for the form: categories, languages, tax rates and files
        $categories = $this->categories->flatten($this->categories->tree());
        $availableLangs = I18n::enabledLanguages();
        $defaultLang = $this->settings->get('default_language', 'en');
        // Every enabled language except the default one - the default
        // language's text lives directly on the product/option rows
        // themselves, so only the "other" languages need translation fields
        // in the form (see claude_architecture.md's Product/option translation section).
        $otherLanguages = array_diff(array_keys($availableLangs), [$defaultLang]);
        $taxRates = $this->translations->applyToNames('tax_rates', $this->tax->allRates());
        $vatEnabled = $this->tax->vatEnabled();
        $downloads = $this->container->make(Downloads::class);
        $files = $id ? $downloads->files($id) : [];
        $incoming = $downloads->incoming();
        // Tier prices are shown like the price: with or without tax, whichever was typed in
        $tierPrices = new TierPrices($this->pdo);
        $hasTiers = $this->settings->get('b2b_tier_prices_enabled', '0') === '1';
        $hasMinimums = $this->settings->get('b2b_minimums_enabled', '0') === '1';
        $tiers = $posted['tiers'] ?? ($id && $hasTiers ? $tierPrices->all($id, $this->taxFactor($product)) : []);
        $customerGroups = $this->settings->get('b2b_groups_enabled', '0') === '1' ? $tierPrices->groups() : [];
        $shops = $posted['shops'] ?? ($id ? AdminShops::offeredIn('product', $id) : AdminShops::ids());
        $pageTitle = $id ? __('admin.product_edit.edit_title') : __('admin.product_edit.add_title');

        return $this->render('products/edit', compact(
            'id', 'product', 'options', 'shops', 'images', 'categories', 'availableLangs', 'defaultLang',
            'otherLanguages', 'productTranslations', 'taxRates', 'vatEnabled',
            'errors', 'pageTitle', 'files', 'incoming', 'tiers', 'hasTiers', 'hasMinimums', 'customerGroups'
        ));
    }

    /**
     * Saves the whole product form: the product, its translations, options and variants, all or nothing.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function save(Request $request): Response
    {
        // PHP throws the whole form away if its images exceed post_max_size, the CSRF token included.
        if (!$request->all() && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            return $this->form($request->routeParam('id') !== null ? (int)$request->routeParam('id') : null, [__('admin.product_images.all_too_large', ['size' => formatFileSize(iniBytes('post_max_size'))])]);
        }
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        $id = $request->routeParam('id') !== null ? (int)$request->routeParam('id') : null; // null: a new product
        [$values, $enteredPrice] = $this->postedValues($request);
        $productOptions = new ProductOptions($this->pdo);
        if ($request->post('options_json', '') !== '') {
            $options = ProductOptions::read((string)$request->post('options_json'));
        } else { // not sent, which doesn't mean "delete them all"
            $options = $id ? $productOptions->load($id) : ['groups' => [], 'variants' => []];
        }
        $tiers = TierPrices::posted($request);
        $errors = [...$this->outdated('product', $id), ...$this->problems($values, $enteredPrice, $id), ...$productOptions->problems($options, $id, $values['sku'])];

        if (!$errors) {
            $this->pdo->beginTransaction();
            try {
                $defaultLang = $this->settings->get('default_language', 'en');
                $otherLanguages = array_diff(array_keys(I18n::enabledLanguages()), [$defaultLang]);
                $productId = $id
                    ? $this->updateProduct($id, $values, (string)$request->post('stock_quantity_was', ''), $productOptions)
                    : $this->insertProduct($values, $productOptions);
                // The form always says in which shops; only the command line may leave it out.
                if ($request->post('shops_sent') || !$id) {
                    AdminShops::offer('product', $productId, $request->post('shops_sent') ? (array)$request->post('shops', []) : AdminShops::ids());
                }
                $this->saveTranslations($productId, $request, $otherLanguages);
                $productOptions->save($productId, $options, $this->admin['id']);
                if ($tiers !== null) {
                    (new TierPrices($this->pdo))->save($productId, $tiers, $this->taxFactor($values));
                }

                $this->pdo->commit();
                $newImages = [];
                $imageErrors = $this->container->make(ProductImages::class)->add($productId, ProductImages::uploads($request->file('images')), '', $newImages);
                $productOptions->withNewImages($productId, $options, $newImages);
                foreach ($imageErrors as $imageError) {
                    $this->flash('error', $imageError);
                }
                if ($values['is_digital']) {
                    $this->addFiles($productId, $request);
                    $this->addKeys($productId, $request);
                }
                $this->flash('success', __('admin.product_edit.flash_saved'));
                if ($values['is_digital'] && $values['status'] === 'active' && !$this->container->make(Downloads::class)->files($productId) && ($values['license_mode'] ?? 'none') === 'none') {
                    $this->flash('error', __('admin.product_files.none_yet'));
                }
                return $this->redirect('/admin/products/' . $productId . '/edit');
            } catch (\Throwable $e) {
                $this->pdo->rollBack();
                if ($e instanceof \PDOException && ($e->errorInfo[1] ?? 0) === 1062) {
                    $errors['sku'] = __('admin.product_edit.sku_taken', ['sku' => $values['sku']]);
                } else {
                    $errors[] = __('admin.product_edit.save_error', ['message' => $this->reason($e)]);
                }
            }
        }

        // The browser doesn't keep chosen files when the form comes back
        if (ProductImages::uploads($request->file('images')) || ProductImages::uploads($request->file('files')) || $request->post('incoming')) {
            $errors[] = __('admin.product_edit.choose_again');
        }
        // Show the form again with what was entered, not with the saved product.
        $translations = [];
        foreach (['name', 'short_description', 'description'] as $field) {
            foreach ((array)$request->post($field . '_translations', []) as $language => $text) {
                $translations[$language][$field] = is_scalar($text) ? (string)$text : '';
            }
        }
        return $this->form($id, $errors, [
            'product' => ['id' => $id, 'entered_price' => $enteredPrice, 'stock_quantity_was' => $request->post('stock_quantity_was', '')] + $values,
            'options' => $options, 'translations' => $translations, 'tiers' => $tiers,
            'shops' => $request->post('shops_sent') ? array_map('intval', (array)$request->post('shops', [])) : null,
        ]);
    }

    /**
     * The files chosen for a digital product. The product is saved already, so one that fails is only reported.
     *
     * @param int     $productId Id of the product
     * @param Request $request   The request being answered
     * @return void
     */
    private function addFiles(int $productId, Request $request): void
    {
        $downloads = $this->container->make(Downloads::class);
        $incoming = array_filter((array)$request->post('incoming', []), 'is_string');
        foreach ([...ProductImages::uploads($request->file('files')), ...$incoming] as $file) {
            try {
                $downloads->save($productId, $file);
            } catch (\RuntimeException $e) {
                if (get_class($e) !== \RuntimeException::class) {
                    throw $e; // a database error is not for reading
                }
                $this->flash('error', (is_string($file) ? $file : $file['name']) . ': ' . $e->getMessage());
            }
        }
    }

    /**
     * Adds the license keys that were entered in the form of a digital product.
     *
     * @param int     $productId Id of the product
     * @param Request $request   The request being answered
     * @return void
     */
    private function addKeys(int $productId, Request $request): void
    {
        if (trim((string)$request->post('license_keys', '')) === '') {
            return;
        }
        try {
            $this->container->make(Downloads::class)->addKeys($productId, (string)$request->post('license_keys'));
        } catch (\RuntimeException $e) {
            if (get_class($e) !== \RuntimeException::class) {
                throw $e; // a database error is not for reading
            }
            $this->flash('error', $e->getMessage());
        }
    }

    /**
     * The form's fields as values for the columns of `products`, and the price
     * as it was typed (net or gross).
     *
     * @param Request $request The request being answered
     * @return array{0: array<string, mixed>, 1: float}
     */
    private function postedValues(Request $request): array
    {
        $text = fn (string $key): string => trim((string)$request->post($key, ''));
        $given = fn (string $key): bool => $request->post($key, '') !== '';
        $choice = fn (string $key, array $allowed, string $default): string => in_array($request->post($key, ''), $allowed, true) ? $request->post($key) : $default;
        $days = fn (string $key): ?int => $given($key) ? min(365, max(0, (int)$request->post($key))) : null;
        // A datetime-local field sends "YYYY-MM-DDTHH:MM"
        $datetime = fn (string $key): ?string => $given($key) ? str_replace('T', ' ', $request->post($key)) . ':00' : null;

        // Price entry: admin can type either the net or the gross (tax-
        // included) amount - price is always STORED net, converted here
        // server-side (never trust a client-computed conversion).
        $priceEntryMode = $request->post('price_entry_mode') === 'gross' ? 'gross' : 'net';
        $enteredPrice = (float)$request->post('price_input', 0);
        // tax_rate_id is only honored at all if VAT/tax is enabled shop-wide -
        // otherwise it's forced to null regardless of what was submitted.
        $taxRateId = $this->tax->vatEnabled() && $request->post('tax_rate_id', '') !== '' ? (int)$request->post('tax_rate_id') : null;
        $taxRatePercent = $this->taxPercent($taxRateId); // never the browser's word for it
        // Gross -> net conversion: if the admin typed a tax-included price,
        // divide out the tax rate to get the net price actually stored (e.g.
        // 119 gross at 19% tax -> 100 net). If entry mode is 'net', or there's
        // no tax rate, the entered amount is already the net price as-is.
        $price = ($priceEntryMode === 'gross' && $taxRatePercent > 0)
            ? round($enteredPrice / (1 + $taxRatePercent / 100), 4)
            : $enteredPrice;

        $contentAmount = (float)$request->post('content_amount', 0);
        $contentUnit = isset(BasePrice::UNITS[(string)$request->post('content_unit', '')]) ? (string)$request->post('content_unit') : null;
        if ($contentAmount <= 0 || !$contentUnit) {
            $contentAmount = $contentUnit = null; // only both together make sense
        }
        $discountType = $choice('discount_type', ['none', 'percent', 'fixed'], 'none');
        $discounted = $discountType !== 'none'; // without a discount, leftover values are dropped

        return [[
            'category_id'                  => $given('category_id') ? (int)$request->post('category_id') : null,
            'sku'                          => $text('sku'),
            'name'                         => $text('name'),
            'short_description'            => $text('short_description'),
            'description'                  => $text('description'),
            'price'                        => $price,
            'price_entry_mode'             => $priceEntryMode,
            'tax_rate_id'                  => $taxRateId,
            'discount_type'                => $discountType,
            'discount_value'               => $discounted && $given('discount_value') ? (float)$request->post('discount_value') : null,
            'discount_starts_at'           => $discounted ? $datetime('discount_starts_at') : null,
            'discount_ends_at'             => $discounted ? $datetime('discount_ends_at') : null,
            'available_from'               => $datetime('available_from'),
            'available_until'              => $datetime('available_until'),
            'stock_quantity'               => max(0, (int)$request->post('stock_quantity', 0)),
            'stock_threshold'              => (int)$request->post('stock_threshold', 5),
            // At least 1, or nobody could buy the product; null = no limit
            'max_order_quantity'           => $given('max_order_quantity') ? max(1, (int)$request->post('max_order_quantity')) : null,
            ...($request->post('minimums_sent') ? [
                'min_order_quantity'       => $given('min_order_quantity') ? max(1, (int)$request->post('min_order_quantity')) : null,
                'quantity_step'            => $given('quantity_step') ? max(1, (int)$request->post('quantity_step')) : null,
            ] : []), // only if the form has these fields
            'weight_kg'                    => $given('weight_kg') ? (float)$request->post('weight_kg') : null,
            'delivery_days_min'            => $days('delivery_days_min'),
            'delivery_days_max'            => $days('delivery_days_max'),
            'content_amount'               => $contentAmount,
            'content_unit'                 => $contentUnit,
            // Anything unknown becomes a draft, so nothing is published by accident
            'status'                       => $choice('status', ['active', 'draft', 'archived'], 'draft'),
            'statutory_warranty_months'    => max(0, (int)$request->post('statutory_warranty_months', 24)),
            'manufacturer_warranty_months' => $given('manufacturer_warranty_months') ? max(0, (int)$request->post('manufacturer_warranty_months')) : null,
            'manufacturer_warranty_notes'  => $text('manufacturer_warranty_notes') ?: null,
            'contains_battery'             => $request->post('contains_battery') ? 1 : 0,
            'is_hygiene_product'           => $request->post('is_hygiene_product') ? 1 : 0,
            'is_digital'                   => $request->post('is_digital') ? 1 : 0,
            ...($request->post('license_mode') !== null ? ['license_mode' => in_array($request->post('license_mode'), LicenseKeys::MODES, true) ? $request->post('license_mode') : 'none'] : []),
        ], $enteredPrice];
    }

    /**
     * Checks the product's fields and returns a message for each wrong one. They are all checked at
     * once, so that nobody has to correct the form several times.
     *
     * @param array<string, mixed> $values       Column => value, from postedValues()
     * @param float                $enteredPrice Price as typed in, with or without tax
     * @param int|null             $id           Id of the product, null for a new one
     * @return array<string, string> What keeps the product from being saved: id of the field => message.
     */
    private function problems(array $values, float $enteredPrice, ?int $id): array
    {
        // True if both dates are there and the first is later than the second.
        $wrongOrder = fn (string $from, string $until): bool => $values[$from] && $values[$until] && $values[$from] > $values[$until];
        $discount = (float)$values['discount_value'];
        // The discount must not exceed the price, so calculate that first.
        $regular = $this->tax->regularPrice($values + ['tax_rate_percent' => $this->taxPercent($values['tax_rate_id'])]);
        $errors = [];
        // Each line: the field, the message and whether it applies.
        foreach ([
            ['name', __('admin.product_edit.name_required'), $values['name'] === ''],
            ['sku', __('admin.product_edit.sku_required'), $values['sku'] === ''],
            ['sku', __('admin.product_edit.sku_taken', ['sku' => $values['sku']]), $values['sku'] !== '' && Product::skuIsTaken($values['sku'], $id, $this->pdo)],
            ['price_input', __('admin.product_edit.price_required'), $enteredPrice <= 0],
            ['max_order_quantity', __('admin.product_edit.max_below_min'), $values['max_order_quantity'] !== null && isset($values['min_order_quantity']) + isset($values['quantity_step']) > 0
                && Cart::allowedQuantity(['min_order_quantity' => $values['min_order_quantity'] ?? 1, 'quantity_step' => $values['quantity_step'] ?? 1], 1, $values['max_order_quantity']) === 0],
            ['discount_value', __('admin.product_edit.discount_value_required'), $values['discount_type'] !== 'none' && $discount <= 0],
            ['discount_value', __('admin.product_edit.discount_too_high'), ($values['discount_type'] === 'percent' && $discount > 100) || ($values['discount_type'] === 'fixed' && $enteredPrice > 0 && $discount > $regular)],
            ['discount_starts_at', __('admin.product_edit.discount_date_order'), $wrongOrder('discount_starts_at', 'discount_ends_at')],
            ['available_from', __('admin.product_edit.availability_date_order'), $wrongOrder('available_from', 'available_until')],
        ] as [$field, $message, $wrong]) {
            if ($wrong) {
                // "??=" keeps the first message of a field.
                $errors[$field] ??= $message;
            }
        }
        return $errors;
    }

    /**
     * What turns a price without tax into the one that is typed in for this product: 1 if that is
     * without tax too, else e.g. 1.19.
     *
     * @param array<string, mixed> $product Row from the products table, or values from postedValues()
     * @return float
     */
    private function taxFactor(array $product): float
    {
        $rateId = $product['tax_rate_id'] ? (int)$product['tax_rate_id'] : null;
        return $product['price_entry_mode'] === 'gross' ? 1 + $this->taxPercent($rateId) / 100 : 1.0;
    }

    /**
     * The percentage of a tax rate, 0 without one.
     *
     * @param int|null $taxRateId Id of the tax rate, null for none
     * @return float
     */
    private function taxPercent(?int $taxRateId): float
    {
        $stmt = $this->pdo->prepare('SELECT rate FROM tax_rates WHERE id = ?');
        $stmt->execute([$taxRateId ?? 0]);
        return (float)($stmt->fetchColumn() ?: 0);
    }

    /**
     * Saves the fields of an existing product. Stock and address need special care, because
     * customers may buy or open the product at the same moment.
     *
     * @param int                  $id             Id of the product
     * @param array<string, mixed> $values         column => value, from postedValues()
     * @param string               $stockWas       Stock that the form showed when it was opened
     * @param ProductOptions       $productOptions Reads and saves the options of products
     * @return int
     * @throws \RuntimeException
     */
    private function updateProduct(int $id, array $values, string $stockWas, ProductOptions $productOptions): int
    {
        // Lock the product, so that no sale changes its stock in between.
        $lock = $this->pdo->prepare('SELECT name, slug, stock_quantity FROM products WHERE id = ? FOR UPDATE');
        $lock->execute([$id]);
        $current = $lock->fetch();
        if (!$current) {
            throw new \RuntimeException(__('admin.orders.edit.product_not_found', ['id' => $id]));
        }
        // The address only changes with the name, so links keep working.
        $values['slug'] = $current['name'] === $values['name'] ? $current['slug'] : Product::freeSlug(Slugger::slug($values['name']), $id, $this->pdo);
        if ($values['slug'] !== $current['slug']) {
            FormerAddress::remember('product', $current['slug'], $id, $this->pdo);
        }
        // Stock is changed by the difference: sales made while the form was open still count.
        $stockChange = ProductOptions::stockChange($values['stock_quantity'], $stockWas !== '' ? (int)$stockWas : null, (int)$current['stock_quantity']);
        unset($values['stock_quantity']);

        // "stock_quantity + ?" lets the database do the sum with the present number.
        $this->pdo->prepare('UPDATE products SET ' . implode(' = ?, ', array_keys($values)) . ' = ?, stock_quantity = stock_quantity + ? WHERE id = ?')
            ->execute([...array_values($values), $stockChange, $id]);
        $productOptions->logStock($id, null, $stockChange, $this->admin['id']);
        return $id;
    }

    /**
     * Saves a new product and returns its id. It gets its own address, and its first stock is
     * written to the log.
     *
     * @param array<string, mixed> $values         column => value, from postedValues()
     * @param ProductOptions       $productOptions Reads and saves the options of products
     * @return int
     */
    private function insertProduct(array $values, ProductOptions $productOptions): int
    {
        $values['slug'] = Product::freeSlug(Slugger::slug($values['name']), null, $this->pdo);
        // The column names are the keys of $values and never come from the form directly.
        $this->pdo->prepare('INSERT INTO products (' . implode(', ', array_keys($values)) . ') VALUES (' . implode(', ', array_fill(0, count($values), '?')) . ')')
            ->execute(array_values($values));
        $productId = (int)$this->pdo->lastInsertId();
        $productOptions->logStock($productId, null, $values['stock_quantity'], $this->admin['id']);
        return $productId;
    }

    /**
     * Saves name, short text and description in every language except the shop's own, which is
     * stored with the product itself.
     *
     * @param int      $productId      Id of the product
     * @param Request  $request        The request being answered
     * @param string[] $otherLanguages Codes of the languages besides the shop's own
     * @return void
     */
    private function saveTranslations(int $productId, Request $request, array $otherLanguages): void
    {
        // Translations for name/short_description/description - one
        // upsert (delete-then-insert, same transaction) per non-
        // default language, skipped entirely if the admin left all
        // three of that language's fields blank. Deleting first (rather
        // than an ON DUPLICATE KEY UPDATE) means "admin cleared out a
        // translation" naturally results in no row for that language,
        // instead of a leftover row with empty strings.
        foreach ($otherLanguages as $langCode) {
            $tName = trim((string)($request->post('name_translations')[$langCode] ?? ''));
            $tShort = trim((string)($request->post('short_description_translations')[$langCode] ?? ''));
            $tDesc = trim((string)($request->post('description_translations')[$langCode] ?? ''));
            $this->pdo->prepare('DELETE FROM product_translations WHERE product_id = ? AND language = ?')->execute([$productId, $langCode]);
            if ($tName !== '' || $tShort !== '' || $tDesc !== '') {
                $this->pdo->prepare(
                    'INSERT INTO product_translations (product_id, language, name, short_description, description) VALUES (?, ?, ?, ?, ?)'
                )->execute([$productId, $langCode, $tName !== '' ? $tName : null, $tShort !== '' ? $tShort : null, $tDesc !== '' ? $tDesc : null]);
            }
        }
    }
}
