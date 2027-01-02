<?php

namespace ShopRex\Services;

/**
 * See
 * sql/schema.sql's docs on product_translations/product_option_translations/
 * product_option_value_translations for why this is a separate mechanism
 * from the UI-chrome i18n (Services\I18n) - a product's own row keeps
 * holding the site's default-language content; these tables only ever
 * hold OTHER languages, one row per (entity, language).
 */
final class TranslationOverlay
{
    /**
     * Stores what it is given, for the functions below. PHP does that by itself for parameters
     * marked "private" or "public", so there is nothing left to do here.
     *
     * @param \PDO               $pdo      Connection to the database
     * @param SettingsRepository $settings The shop's settings
     */
    public function __construct(private readonly \PDO $pdo, private readonly SettingsRepository $settings)
    {
    }

    /** @var array<string, array<int, ?array>> Translations already read in this request: [language][product id] => row or null. */
    private array $productTexts = [];

    /**
     * Reads the translations of a whole list of products with one query; applyToProduct() then needs none of its own.
     *
     * @param int[]       $productIds Ids of the products
     * @param string|null $lang       Language code, e.g. "de"
     * @return void
     */
    public function preload(array $productIds, ?string $lang = null): void
    {
        // Only what hasn't been read yet. The default language is stored with the products
        // themselves.
        $lang = $lang ?? I18n::current();
        $missing = array_diff(array_map('intval', $productIds), array_keys($this->productTexts[$lang] ?? []));
        if (!$missing || $lang === $this->settings->get('default_language', 'en')) {
            return;
        }
        // Note "no translation" (null) for all of them first, so that nobody asks for those without
        // one again.
        $this->productTexts[$lang] = ($this->productTexts[$lang] ?? []) + array_fill_keys($missing, null);
        $stmt = $this->pdo->prepare(
            'SELECT product_id, name, short_description, description FROM product_translations
             WHERE language = ? AND product_id IN (' . implode(',', array_fill(0, count($missing), '?')) . ')'
        );
        $stmt->execute([$lang, ...array_values($missing)]);
        foreach ($stmt->fetchAll() as $row) {
            $this->productTexts[$lang][(int)$row['product_id']] = $row;
        }
    }

    /**
     * Overlays $lang onto name/short_description/description, per field, falling back to the base value.
     *
     * @param array<string, mixed> $product Row from the products table
     * @param string|null          $lang    Language code, e.g. "de"
     * @return array<string, mixed>
     */
    public function applyToProduct(array $product, ?string $lang = null): array
    {
        $lang = $lang ?? I18n::current();
        // Nothing to overlay for a not-yet-saved product, or when the
        // requested language IS the default language - the product's own
        // row already holds the default-language content (see class docblock).
        if (empty($product['id']) || $lang === $this->settings->get('default_language', 'en')) {
            return $product;
        }

        $this->preload([$product['id']], $lang);
        $translation = $this->productTexts[$lang][$product['id']];
        if ($translation) {
            // Per-field fallback: only overwrite a field if the translation
            // row actually has non-empty text for it, so a partially
            // translated product still shows the original text for
            // whichever fields were left blank in that language.
            foreach (['name', 'short_description', 'description'] as $field) {
                if (!empty($translation[$field])) {
                    $product[$field] = $translation[$field];
                }
            }
        }
        return $product;
    }

    /**
     * Same idea for an option-group tree (each row's values[] sub-array already attached).
     *
     * @param array<int, array<string, mixed>> $options The options with their values
     * @param string|null                      $lang    Language code, e.g. "de"
     * @return array<int, array<string, mixed>>
     */
    public function applyToOptions(array $options, ?string $lang = null): array
    {
        $lang = $lang ?? I18n::current();
        if (!$options || $lang === $this->settings->get('default_language', 'en')) {
            return $options;
        }

        // Pulls out just the option-group IDs to look up their translated
        // names in one query, instead of one query per group.
        $optionIds = array_column($options, 'id');
        // Builds a "?,?,?,..." placeholder list matching the number of IDs,
        // since PDO can't bind an array directly into an IN (...) clause.
        $placeholders = implode(',', array_fill(0, count($optionIds), '?'));
        $nameStmt = $this->pdo->prepare(
            "SELECT product_option_id, name FROM product_option_translations WHERE language = ? AND product_option_id IN ($placeholders)"
        );
        $nameStmt->execute([$lang, ...$optionIds]);
        // array_column(..., 'name', 'product_option_id') turns the result
        // rows straight into a [product_option_id => name] lookup map.
        $namesByOptionId = array_column($nameStmt->fetchAll(), 'name', 'product_option_id');

        // Same idea one level down: collect every option VALUE id across
        // every group so their translations can also be fetched in one query.
        $valueIds = [];
        foreach ($options as $opt) {
            foreach ($opt['values'] as $val) {
                $valueIds[] = $val['id'];
            }
        }
        $valuesByValueId = [];
        if ($valueIds) {
            $vPlaceholders = implode(',', array_fill(0, count($valueIds), '?'));
            $valStmt = $this->pdo->prepare(
                "SELECT product_option_value_id, value FROM product_option_value_translations WHERE language = ? AND product_option_value_id IN ($vPlaceholders)"
            );
            $valStmt->execute([$lang, ...$valueIds]);
            $valuesByValueId = array_column($valStmt->fetchAll(), 'value', 'product_option_value_id');
        }

        // Walk the tree by reference (&$opt, &$val) so the translated text
        // is written straight into the array being returned, rather than
        // building a separate copy.
        foreach ($options as &$opt) {
            if (!empty($namesByOptionId[$opt['id']])) {
                $opt['name'] = $namesByOptionId[$opt['id']];
            }
            foreach ($opt['values'] as &$val) {
                if (!empty($valuesByValueId[$val['id']])) {
                    $val['value'] = $valuesByValueId[$val['id']];
                }
            }
            unset($val);
        }
        unset($opt);

        return $options;
    }

    /** Names of shipping methods and tax rates: table => [its translations, column pointing back] */
    private const NAMES = [
        'shipping_methods' => ['shipping_method_translations', 'shipping_method_id'],
        'tax_rates' => ['tax_rate_translations', 'tax_rate_id'],
    ];

    /**
     * Puts $lang's names into rows of one of these tables; what nobody translated keeps its name.
     *
     * @param string                           $table Table with the names, see the constants
     * @param array<int, array<string, mixed>> $rows  Rows with "id" and "name"
     * @param string|null                      $lang  Language code, e.g. "de"
     * @return array<int, array<string, mixed>>
     */
    public function applyToNames(string $table, array $rows, ?string $lang = null): array
    {
        $lang = $lang ?? I18n::current();
        if (!$rows || $lang === $this->settings->get('default_language', 'en')) {
            return $rows;
        }
        [$translations, $id] = self::NAMES[$table];
        $stmt = $this->pdo->prepare("SELECT $id, name FROM $translations WHERE language = ? AND name <> ''");
        $stmt->execute([$lang]);
        $names = $stmt->fetchAll(\PDO::FETCH_KEY_PAIR);
        return array_map(fn ($row) => ['name' => $names[$row['id']] ?? $row['name']] + $row, $rows);
    }

    /**
     * The translations of one name, e.g. of a tax rate: language => text. For the form in the back
     * office.
     *
     * @param string $table Table with the names, see the constants
     * @param int    $id    Id of the record
     * @return array<string, string> language => name, for the form
     */
    public function namesOf(string $table, int $id): array
    {
        [$translations, $column] = self::NAMES[$table];
        $stmt = $this->pdo->prepare("SELECT language, COALESCE(name, '') FROM $translations WHERE $column = ?");
        $stmt->execute([$id]);
        return $stmt->fetchAll(\PDO::FETCH_KEY_PAIR);
    }

    /**
     * Saves the names from the form. Languages that weren't sent keep theirs.
     *
     * @param string                $table Table with the names, see the constants
     * @param int                   $id    Id of the record
     * @param array<string, string> $names Names by language code
     * @return void
     */
    public function saveNames(string $table, int $id, array $names): void
    {
        [$translations, $column] = self::NAMES[$table];
        $stmt = $this->pdo->prepare("INSERT INTO $translations ($column, language, name) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE name = VALUES(name)");
        foreach ($names as $lang => $name) {
            $stmt->execute([$id, $lang, $name !== '' ? $name : null]);
        }
    }

    /**
     * The names posted as name_translations[language], only for languages the shop offers besides its own.
     *
     * @param mixed $posted What was sent
     * @return array<string, string>
     */
    public function postedNames(mixed $posted): array
    {
        $names = array_intersect_key(is_array($posted) ? $posted : [], $this->otherLanguages());
        return array_map(fn ($name) => mb_substr(trim(is_string($name) ? $name : ''), 0, 150), $names);
    }

    /**
     * The languages that need translations: all enabled ones except the shop's own. Code => name.
     *
     * @return array<string, string> code => display name
     */
    public function otherLanguages(): array
    {
        return array_diff_key(I18n::enabledLanguages(), [$this->settings->get('default_language', 'en') => 1]);
    }

    /**
     * Every language's product_translations row for $productId, keyed by language - for the admin edit form.
     *
     * @param int $productId Id of the product
     * @return array<string, array<string, mixed>>
     */
    public function translationsForProduct(int $productId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT language, name, short_description, description FROM product_translations WHERE product_id = ?'
        );
        $stmt->execute([$productId]);
        $byLang = [];
        foreach ($stmt->fetchAll() as $row) {
            $byLang[$row['language']] = $row;
        }
        return $byLang;
    }
}
