<?php

namespace ShopRex\Controllers\Admin;

use ShopRex\Core\Container;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Models\Product;
use ShopRex\Services\CategoryTreeService;
use ShopRex\Services\Downloads;
use ShopRex\Services\I18n;
use ShopRex\Services\ProductOptionsWriter;
use ShopRex\Services\SettingsRepository;
use ShopRex\Services\TaxCalculator;
use ShopRex\Services\TranslationOverlay;
use ShopRex\Support\BasePrice;
use ShopRex\Support\Slugger;

/**
 * Powers the "create/edit product" admin screen - the single most complex
 * page in the app. One product here isn't just a name/price/stock row: it
 * can also have per-language translations (name/description, and every
 * option group/value's translation), option groups with a free-typed
 * comma-separated value list (e.g. "Size" -> "S, M, L"), and a full
 * variant matrix tracking stock per exact option combination (e.g.
 * "M||Red" has its own stock count, separate from "M||Blue"). Options,
 * values and variants are saved by Services\ProductOptionsWriter, which
 * keeps the ids of unchanged ones, because carts refer to them.
 */
final class ProductEditController extends AdminCrudController
{
    // Shared PDO connection - used directly (with an explicit transaction
    // around the whole save) rather than through a Model, since this save
    // touches half a dozen related tables atomically.
    private readonly \PDO $pdo;
    // Builds the category dropdown's tree/flattened list for the form.
    private readonly CategoryTreeService $categories;
    // Loads/overlays this product's (and its options'/values') per-language
    // translated text - see claude_architecture.md's Product/option translation section.
    private readonly TranslationOverlay $translations;
    // Supplies the list of tax rates and whether VAT/tax is enabled at all,
    // used for the price-entry (net vs gross) and tax-rate-dropdown logic.
    private readonly TaxCalculator $tax;
    // Used here just to read shop-wide settings like the default language.
    private readonly SettingsRepository $settings;

    public function __construct(Request $request, Container $container)
    {
        parent::__construct($request, $container);
        $this->pdo = $container->make(\PDO::class);
        $this->categories = $container->make(CategoryTreeService::class);
        $this->translations = $container->make(TranslationOverlay::class);
        $this->tax = $container->make(TaxCalculator::class);
        $this->settings = $container->make(SettingsRepository::class);
    }

    /** Shows a blank "create new product" form. */
    public function create(Request $request): Response
    {
        return $this->form(null);
    }

    /** Shows the "edit product" form, pre-filled with one existing product's current data. */
    public function edit(Request $request): Response
    {
        $id = (int)$request->routeParam('id', 0);
        return $this->form($id);
    }

    /**
     * Builds every piece of data the create/edit form needs and renders
     * it. Shared by create()/edit() (id is null for create) and also by
     * save() when validation fails, in which case $errors and
     * $postedProduct let the form re-display exactly what the admin just
     * typed instead of reverting to the saved (or blank) values.
     */
    private function form(?int $id, array $errors = [], ?array $postedProduct = null): Response
    {
        $product = null;
        $options = [];

        if ($id) {
            $stmt = $this->pdo->prepare('SELECT * FROM products WHERE id = ?');
            $stmt->execute([$id]);
            $product = $stmt->fetch();
            if (!$product) {
                $this->flash('error', __('admin.product_edit.not_found'));
                return $this->redirect('/admin/products');
            }
            $optStmt = $this->pdo->prepare('SELECT * FROM product_options WHERE product_id = ? ORDER BY sort_order');
            $optStmt->execute([$id]);
            $options = $optStmt->fetchAll();
            // Attach each option group's values under a 'values' key - by
            // reference (&$opt) so the assignment writes back into the $options
            // array itself instead of a throwaway copy of each row.
            foreach ($options as &$opt) {
                $valStmt = $this->pdo->prepare('SELECT * FROM product_option_values WHERE product_option_id = ? ORDER BY sort_order');
                $valStmt->execute([$opt['id']]);
                $opt['values'] = $valStmt->fetchAll();
            }
            // Breaks the reference after the loop - standard PHP hygiene after
            // a `foreach (... as &$opt)`: without this, $opt would keep
            // pointing at the last array element, and a later plain
            // `foreach (... as $opt)` reusing the same variable name could
            // silently overwrite that last element instead of iterating normally.
            unset($opt);
        }
        // A failed save() call re-invokes form() with what the admin actually
        // typed, so the re-rendered form shows their attempted edits instead of
        // silently reverting to the last-saved database values.
        if ($postedProduct) {
            $product = $postedProduct;
        }

        // Existing variant stock, keyed by a "value text per group, joined
        // with ||" combo signature (e.g. "M||Red") so the JS matrix can
        // carry stock forward across an edit even though every
        // product_option_values row (and therefore every id) gets
        // recreated on save - matching is done by what the admin actually
        // TYPED, not by id.
        $variantStockByCombo = [];
        if ($id) {
            // Build a lookup from option-value id -> {which group it belongs
            // to, its raw text} so the variant loop below can translate each
            // variant's set of option_value_ids into the same "group => text"
            // shape the combo signature needs.
            $valueGroupAndText = [];
            foreach ($options as $groupIndex => $opt) {
                foreach ($opt['values'] as $val) {
                    $valueGroupAndText[$val['id']] = ['group' => $groupIndex, 'text' => $val['value']];
                }
            }
            $variantStmt = $this->pdo->prepare('SELECT id, stock_quantity FROM product_variants WHERE product_id = ?');
            $variantStmt->execute([$id]);
            foreach ($variantStmt->fetchAll() as $variant) {
                $vvStmt = $this->pdo->prepare('SELECT product_option_value_id FROM product_variant_values WHERE product_variant_id = ?');
                $vvStmt->execute([$variant['id']]);
                $comboParts = [];
                foreach ($vvStmt->fetchAll() as $vv) {
                    $info = $valueGroupAndText[$vv['product_option_value_id']] ?? null;
                    if ($info) {
                        // Keyed by group index (not appended in query order), so
                        // combos always assemble in a consistent group order
                        // below regardless of which order product_variant_values
                        // rows happen to come back in.
                        $comboParts[$info['group']] = $info['text'];
                    }
                }
                if ($comboParts) {
                    // ksort() puts the group-indexed parts back in group order
                    // (0, 1, 2, ...) before joining, so "M||Red" always means
                    // "group 0 = M, group 1 = Red" consistently, matching how
                    // the JS matrix builds the same signature client-side.
                    ksort($comboParts);
                    $variantStockByCombo[implode('||', $comboParts)] = (int)$variant['stock_quantity'];
                }
            }
        }

        $categories = $this->categories->flatten($this->categories->tree());
        $availableLangs = I18n::enabledLanguages();
        $defaultLang = $this->settings->get('default_language', 'en');
        // Every enabled language except the default one - the default
        // language's text lives directly on the product/option rows
        // themselves, so only the "other" languages need translation fields
        // in the form (see claude_architecture.md's Product/option translation section).
        $otherLanguages = array_diff(array_keys($availableLangs), [$defaultLang]);
        $productTranslations = $id ? $this->translations->translationsForProduct($id) : [];
        $optionTranslationsForForm = $this->translations->optionTranslationsForForm($options);
        $taxRates = $this->tax->allRates();
        $vatEnabled = $this->tax->vatEnabled();
        $pageTitle = $id ? __('admin.product_edit.edit_title') : __('admin.product_edit.add_title');

        return $this->render('products/edit', compact(
            'id', 'product', 'options', 'variantStockByCombo', 'categories', 'availableLangs', 'defaultLang',
            'otherLanguages', 'productTranslations', 'optionTranslationsForForm', 'taxRates', 'vatEnabled',
            'errors', 'pageTitle'
        ));
    }

    /** Saves the whole product form: the product, its translations, options and variants, all or nothing. */
    public function save(Request $request): Response
    {
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        $id = $request->routeParam('id') !== null ? (int)$request->routeParam('id') : null; // null: a new product
        [$values, $enteredPrice] = $this->postedValues($request);
        $errors = $this->problems($values, $enteredPrice);

        if (!$errors) {
            $this->pdo->beginTransaction();
            try {
                $defaultLang = $this->settings->get('default_language', 'en');
                $otherLanguages = array_diff(array_keys(I18n::enabledLanguages()), [$defaultLang]);
                $optionsWriter = new ProductOptionsWriter($this->pdo);
                $productId = $id
                    ? $this->updateProduct($id, $values, (string)$request->post('stock_quantity_was', ''), $optionsWriter)
                    : $this->insertProduct($values, $optionsWriter);
                $this->saveTranslations($productId, $request, $otherLanguages);
                [$groups, $variants] = $this->postedOptions($request, $otherLanguages);
                $optionsWriter->save($productId, $groups, $variants, $values['stock_quantity'], $this->admin['id']);

                $this->pdo->commit();
                $this->flash('success', __('admin.product_edit.flash_saved'));
                if ($values['is_digital'] && $values['status'] === 'active' && !$this->container->make(Downloads::class)->files($productId)) {
                    $this->flash('error', __('admin.product_files.none_yet'));
                }
                return $this->redirect('/admin/products/' . $productId . '/edit');
            } catch (\Throwable $e) {
                $this->pdo->rollBack();
                if ($e instanceof \PDOException && ($e->errorInfo[1] ?? 0) === 1062) {
                    $errors[] = __('admin.product_edit.sku_taken', ['sku' => $values['sku']]);
                } else {
                    error_log('shopRex product: ' . $e);
                    $errors[] = __('admin.product_edit.save_error', ['message' => $e instanceof \PDOException ? __('error.text_500') : $e->getMessage()]);
                }
            }
        }

        // Show the form again with what was entered, not with the saved product.
        return $this->form($id, $errors, ['id' => $id, 'price' => $enteredPrice] + $values);
    }

    /**
     * The form's fields as values for the columns of `products`, and the price
     * as it was typed (net or gross).
     *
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
        $taxRatePercent = 0.0;
        if ($taxRateId) {
            // Looks up the chosen tax rate's actual percentage from the
            // database (never trusts a client-submitted rate value) so the
            // gross-to-net conversion below uses the real, current rate.
            $rateStmt = $this->pdo->prepare('SELECT rate FROM tax_rates WHERE id = ?');
            $rateStmt->execute([$taxRateId]);
            $taxRatePercent = (float)($rateStmt->fetchColumn() ?: 0);
        }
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
        ], $enteredPrice];
    }

    /** @return string[] What keeps the product from being saved. */
    private function problems(array $values, float $enteredPrice): array
    {
        $wrongOrder = fn (string $from, string $until): bool => $values[$from] && $values[$until] && $values[$from] > $values[$until];
        return array_keys(array_filter([
            __('admin.product_edit.name_required')           => $values['name'] === '',
            __('admin.product_edit.sku_required')            => $values['sku'] === '',
            __('admin.product_edit.price_required')          => $enteredPrice <= 0,
            __('admin.product_edit.discount_value_required') => $values['discount_type'] !== 'none' && !$values['discount_value'],
            __('admin.product_edit.discount_date_order')     => $wrongOrder('discount_starts_at', 'discount_ends_at'),
            __('admin.product_edit.availability_date_order') => $wrongOrder('available_from', 'available_until'),
        ]));
    }

    /** @param array<string, mixed> $values column => value, from postedValues() */
    private function updateProduct(int $id, array $values, string $stockWas, ProductOptionsWriter $optionsWriter): int
    {
        $lock = $this->pdo->prepare('SELECT name, slug, stock_quantity FROM products WHERE id = ? FOR UPDATE');
        $lock->execute([$id]);
        $current = $lock->fetch();
        if (!$current) {
            throw new \RuntimeException(__('admin.orders.edit.product_not_found', ['id' => $id]));
        }
        // The address only changes with the name, so links keep working.
        $values['slug'] = $current['name'] === $values['name'] ? $current['slug'] : Product::freeSlug(Slugger::slug($values['name']), $id, $this->pdo);
        // Stock is changed by the difference: sales made while the form was open still count.
        $stockChange = ProductOptionsWriter::stockChange($values['stock_quantity'], $stockWas !== '' ? (int)$stockWas : null, (int)$current['stock_quantity']);
        unset($values['stock_quantity']);

        $this->pdo->prepare('UPDATE products SET ' . implode(' = ?, ', array_keys($values)) . ' = ?, stock_quantity = stock_quantity + ? WHERE id = ?')
            ->execute([...array_values($values), $stockChange, $id]);
        $optionsWriter->logStock($id, null, $stockChange, $this->admin['id']);
        return $id;
    }

    /** @param array<string, mixed> $values column => value, from postedValues() */
    private function insertProduct(array $values, ProductOptionsWriter $optionsWriter): int
    {
        $values['slug'] = Product::freeSlug(Slugger::slug($values['name']), null, $this->pdo);
        $this->pdo->prepare('INSERT INTO products (' . implode(', ', array_keys($values)) . ') VALUES (' . implode(', ', array_fill(0, count($values), '?')) . ')')
            ->execute(array_values($values));
        $productId = (int)$this->pdo->lastInsertId();
        $optionsWriter->logStock($productId, null, $values['stock_quantity'], $this->admin['id']);
        return $productId;
    }

    /** @param string[] $otherLanguages */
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

    /** The form's option rows in the shape of ProductOptionsWriter::save(). Rows without a name or without values are left out. */
    private function postedOptions(Request $request, array $otherLanguages): array
    {
        $list = fn ($text) => array_map('trim', explode(',', is_string($text) ? $text : ''));
        $text = fn ($value) => is_scalar($value) ? trim((string)$value) : '';
        $names = $request->post('option_name', []);
        $values = $request->post('option_values', []);
        $nameTranslations = $request->post('option_name_translations', []);
        $valueTranslations = $request->post('option_values_translations', []);

        $groups = [];
        foreach ($names as $i => $name) {
            $name = $text($name);
            // Translated values are matched by their place in the list.
            $places = array_filter($list($values[$i] ?? ''), fn ($v) => $v !== '');
            if ($name === '' || !$places) {
                continue;
            }
            $unique = array_unique($places);
            $translations = [];
            foreach ($otherLanguages as $language) {
                $translated = $list($valueTranslations[$language][$i] ?? '');
                $translations[$language] = [
                    'name' => $text($nameTranslations[$language][$i] ?? ''),
                    'values' => array_values(array_map(fn ($place) => $translated[$place] ?? '', array_keys($unique))),
                ];
            }
            $groups[] = ['name' => $name, 'values' => array_values($unique), 'translations' => $translations];
        }

        $stocks = $request->post('variant_stock', []);
        $before = $request->post('variant_stock_was', []);
        $variants = [];
        foreach ($request->post('variant_combo', []) as $i => $combo) {
            $variants[] = [
                'combo' => array_map('trim', explode('||', $text($combo))),
                'stock' => max(0, (int)$text($stocks[$i] ?? '')),
                'was' => is_numeric($before[$i] ?? null) ? (int)$before[$i] : null,
            ];
        }
        return [$groups, $variants];
    }
}
