<?php

namespace ShopRex\Services;

use ShopRex\Core\Shop;
use ShopRex\Core\Request;
use ShopRex\Models\Product;

/**
 * The products a visitor sees in a category, on the home page and as search
 * results: finds, filters, sorts and pages them. All three work the same way.
 *
 * Every word of a search has to appear somewhere, in any order: in the name,
 * SKU, texts, options or category. Endings ("bottles") and umlauts written
 * as "ue" don't matter. If nothing is found, a word may be misspelt: then the
 * most similar word from the shop's own products is used instead.
 */
final class ProductListing
{
    private const SORTS = ['newest', 'price_asc', 'price_desc', 'name_asc', 'name_desc'];
    private const MAX_WORDS = 8;

    /** @var string */
    private string $language;
    /** @var bool */
    private bool $translated;

    /**
     * Notes the visitor's language. Translations only have to be searched if it is not the shop's
     * own.
     *
     * @param \PDO               $pdo          Connection to the database
     * @param SettingsRepository $settings     The shop's settings
     * @param TranslationOverlay $translations Puts translated texts into rows
     * @param PerPageResolver    $perPage      Knows how many products fit on a page
     * @param Market             $market       Who is buying, and where
     */
    public function __construct(private readonly \PDO $pdo, private readonly SettingsRepository $settings, private readonly TranslationOverlay $translations, private readonly PerPageResolver $perPage, private readonly Market $market)
    {
        $this->language = I18n::current();
        $this->translated = $this->language !== $settings->get('default_language', 'en');
    }

    /**
     * Finds the products for a list page (all products, a category or a search) and everything
     * around them: filters, sorting, page numbers. Returns the values its view needs.
     *
     * A condition is always a pair: the SQL and the values for its "?". So the values never get
     * into the SQL itself, and conditions can be combined with and().
     *
     * @param Request    $request     The request being answered
     * @param int[]|null $categoryIds Only these categories; null = all
     * @return array<string, mixed> What the views need, see product/filters.php
     */
    public function load(Request $request, ?array $categoryIds = null): array
    {
        // 1. What does the visitor want? Unknown values are replaced by the default.
        $search = mb_substr(trim((string)$request->get('q', '')), 0, 200);
        $filters = $this->filters($request);
        $sorts = $search !== '' ? ['relevance', ...self::SORTS] : self::SORTS;
        $sort = in_array($request->get('sort', ''), $sorts, true) ? $request->get('sort') : $sorts[0];

        // 2. Search. If nothing is found, try again with words the shop knows ("tshrit" becomes
        //    "tshirt").
        $words = self::words($search);
        $base = $this->base($categoryIds);
        $found = $this->and($base, $this->matching($words));
        $corrected = null;
        if ($words && !$this->count($found) && ($better = $this->corrected($words)) !== $words) {
            $other = $this->and($base, $this->matching($better));
            if ($this->count($other)) {
                [$found, $words, $corrected] = [$other, $better, implode(' ', $better)];
            }
        }
        $all = $this->and($found, $this->filtering($filters));

        // 3. Count, to know how many pages there are. A page number that is too high leads to the
        //    last one.
        $total = $this->count($all);
        $perPage = $this->perPage->currentInt();
        $pages = $perPage ? max(1, (int)ceil($total / $perPage)) : 1;
        $page = min(max(1, (int)$request->get('page', 1)), $pages);

        // 4. Read this page of the list. The score says how well a product fits the search.
        [$score, $scoreParams] = $sort === 'relevance' ? $this->score($corrected ?? $search, $words) : ['0', []];
        $name = $this->name();
        // The id comes last everywhere: without it, products with the same
        // date or price could appear on two pages, and others on none.
        $order = [
            'relevance' => "score DESC, $name, p.id", 'newest' => 'p.created_at DESC, p.id DESC', 'price_asc' => "effective_price, $name, p.id",
            'price_desc' => "effective_price DESC, $name, p.id", 'name_asc' => "$name, p.id", 'name_desc' => "$name DESC, p.id DESC",
        ][$sort];
        $stmt = $this->pdo->prepare(
            'SELECT ' . Product::listColumnsSql() . ', ' . $this->price() . " AS effective_price, $score AS score FROM products p {$this->join()}
             WHERE {$all[0]} ORDER BY $order" . ($perPage ? " LIMIT $perPage OFFSET " . ($page - 1) * $perPage : '')
        );
        $stmt->execute([...$scoreParams, ...$this->joinParams(), ...$all[1]]);
        $products = $stmt->fetchAll();
        // 5. Translate the texts: one query for all products instead of one for each.
        $this->translations->preload(array_column($products, 'id'), $this->language);

        $current = $this->perPage->current();
        return [
            'products' => array_map(fn ($product) => $this->translations->applyToProduct($product, $this->language), $products),
            'search' => $search, 'corrected' => $corrected, 'sort' => $sort, 'sorts' => $sorts, 'perPage' => $current,
            'totalProducts' => $total, 'totalPages' => $pages, 'page' => $page,
            'filters' => $filters, 'optionFilters' => $this->optionFilters($found, $filters['options']),
            // Only what differs from the default, to keep the links short
            'paginationParams' => array_filter([
                'q' => $search, 'sort' => $sort !== $sorts[0] ? $sort : '', 'per_page' => $current !== $this->settings->get('items_per_page_default', '20') ? $current : '',
                'price_from' => $filters['price_from'], 'price_to' => $filters['price_to'], 'available' => $filters['available'] ? '1' : '',
                'option' => array_map(fn ($name, $value) => "$name:$value", array_keys($filters['options']), $filters['options']),
            ], fn ($value) => $value !== '' && $value !== null && $value !== []),
        ];
    }

    /**
     * Reads the filters (price, in stock, options) from the address and drops everything that makes
     * no sense. "active" is the number of filters in use.
     *
     * @param Request $request The request being answered
     * @return array{price_from: ?float, price_to: ?float, available: bool, options: array<string, string>, active: int}
     */
    private function filters(Request $request): array
    {
        // "12,50" is fine as well as "12.50". Anything that is not a sensible price counts as not
        // entered.
        $price = function (string $key) use ($request): ?float {
            $text = str_replace(',', '.', trim((string)$request->get($key, '')));
            return is_numeric($text) && $text >= 0 && $text < 1e9 ? round((float)$text, 2) : null;
        };
        // Options arrive as "Colour:Red".
        $options = [];
        foreach (array_slice($request->get('option', []), 0, 10) as $choice) {
            [$name, $value] = array_pad(explode(':', is_string($choice) ? $choice : '', 2), 2, '');
            if ($name !== '' && $value !== '') {
                $options[$name] = $value;
            }
        }
        $filters = ['price_from' => $price('price_from'), 'price_to' => $price('price_to'), 'available' => $request->get('available', '') === '1', 'options' => $options];
        return $filters + ['active' => count($options) + (int)($filters['price_from'] !== null || $filters['price_to'] !== null) + (int)$filters['available']];
    }

    /**
     * Takes the search text apart into words: each only once, and not too many, because every word
     * makes the query slower.
     *
     * @param string $search What the visitor typed in
     * @return string[]
     */
    public static function words(string $search): array
    {
        return array_slice(array_values(array_unique(preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY) ?: [])), 0, self::MAX_WORDS);
    }

    /**
     * For LIKE: the text anywhere, with % and _ meaning themselves.
     *
     * @param string $text The text to look for
     * @return string
     */
    public static function like(string $text): string
    {
        return '%' . addcslashes($text, '\\%_') . '%';
    }

    /**
     * The word without a usual ending, and with "ue" as "u", which the database treats like "ü".
     *
     * @param string $word A single word
     * @return string[]
     */
    public static function forms(string $word): array
    {
        $stem = $word;
        if (preg_match('/^\p{L}+$/u', $word)) {
            $stem = preg_replace('/(?<=\p{L}{4})(en|er|es)$/ui', '', $word);
            $stem = $stem === $word ? preg_replace('/(?<=\p{L}{3})[ens]$/ui', '', $word) : $stem;
        }
        return array_values(array_unique([$stem, preg_replace('/([aou])e/ui', '$1', $stem)]));
    }

    /**
     * The condition every list starts with: products that are for sale at the moment, in these
     * categories if any are given.
     *
     * @param int[]|null $categoryIds Only these categories, null for all
     * @return array{0: string, 1: int[]} A condition with its parameters
     */
    private function base(?array $categoryIds): array
    {
        $sql = Product::inShopSql() . " AND p.status = 'active' AND " . Product::availabilityWindowSql();
        return $categoryIds === null ? [$sql, []] : [$sql . ' AND p.category_id IN (' . implode(',', array_fill(0, count($categoryIds), '?')) . ')', $categoryIds];
    }

    private function and(array $one, array $other): array
    {
        return $other[0] === '' ? $one : ["{$one[0]} AND {$other[0]}", [...$one[1], ...$other[1]]];
    }

    /**
     * Adds the table of translations to a query, unless the visitor reads the
     * shop's own language. LEFT JOIN keeps products without a translation.
     *
     * @return string
     */
    private function join(): string
    {
        return $this->translated ? 'LEFT JOIN product_translations pt ON pt.product_id = p.id AND pt.language = ?' : '';
    }

    /**
     * The values for the question marks in join().
     *
     * @return string[]
     */
    private function joinParams(): array
    {
        return $this->translated ? [$this->language] : [];
    }

    /**
     * The product's name in SQL: the translation, or the original if that is
     * missing or empty. NULLIF turns "" into NULL, COALESCE takes the first value
     * that isn't NULL.
     *
     * @return string
     */
    private function name(): string
    {
        return $this->translated ? "COALESCE(NULLIF(pt.name, ''), p.name)" : 'p.name';
    }

    /**
     * How many products fit. Every condition is an array: the SQL text, and the
     * values for its question marks.
     *
     * @param array{0: string, 1: array<int, mixed>} $condition The SQL text, and the values for its question marks
     * @return int
     */
    private function count(array $condition): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM products p {$this->join()} WHERE {$condition[0]}");
        $stmt->execute([...$this->joinParams(), ...$condition[1]]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * What the customer sees as price, as SQL: the same calculation as TaxCalculator::shownPrice(),
     * so that sorting and filtering fit what is on the page.
     *
     * @return string
     */
    private function price(): string
    {
        // 1. In the shop's own country: with a discount that is running, the group's or a tier price
        $home = vatIsEnabled() ? 'COALESCE((SELECT rate FROM tax_rates WHERE id = p.tax_rate_id), 0)' : '0';
        $gross = "ROUND(p.price * (1 + $home / 100), 2)";
        $running = '(p.discount_starts_at IS NULL OR p.discount_starts_at <= NOW()) AND (p.discount_ends_at IS NULL OR p.discount_ends_at >= NOW())';
        $price = "CASE
            WHEN p.discount_type = 'percent' AND $running THEN ROUND($gross * (1 - LEAST(p.discount_value, 100) / 100), 2)
            WHEN p.discount_type = 'fixed' AND $running THEN GREATEST($gross - p.discount_value, 0)
            ELSE $gross END";
        $number = fn (float $value): string => sprintf('%.6F', $value); // never in the form 1.0E-5
        $group = $this->market->group();
        if ($group) {
            $price = "LEAST($price, ROUND($gross * " . $number(1 - min(100.0, (float)$group['discount_percent']) / 100) . ', 2))';
        }
        if ($this->settings->get('b2b_tier_prices_enabled', '0') === '1') {
            $price = "LEAST($price, COALESCE((SELECT ROUND(MIN(tp.price) * (1 + $home / 100), 2) FROM product_tier_prices tp WHERE tp.product_id = p.id AND tp.min_quantity <= 1
                AND (tp.customer_group_id IS NULL OR tp.customer_group_id = " . (int)($group['id'] ?? 0) . ")), $gross))";
        }
        $price = "(p.surcharge_from + $price)";

        // 2. What this buyer pays: tax of their country, currency, and without tax if they see it so
        $rate = $home;
        if ($this->market->isTaxFree()) {
            $rate = '0';
        } elseif ($this->market->taxTreatment() === 'country') {
            $own = '';
            foreach ($this->market->countries()[$this->market->country()]['rates'] as $id => $percent) {
                $own .= ' WHEN ' . (int)$id . ' THEN ' . $number($percent);
            }
            $rate = "(CASE p.tax_rate_id$own ELSE $home END)";
        }
        if ($this->market->keepsNet()) {
            $price = "($price / (1 + $home / 100) * (1 + $rate / 100))";
        }
        if ($this->market->exchangeRate() !== 1.0) {
            $price = "ROUND($price * " . $number($this->market->exchangeRate()) . ', 2)';
        }
        return $this->market->showsNet() ? "ROUND($price / (1 + $rate / 100), 2)" : $price;
    }

    /** Where in the options a text may be. */
    private const OPTION = 'EXISTS (SELECT 1 FROM product_options o JOIN product_option_values v ON v.product_option_id = o.id
        LEFT JOIN product_option_value_translations vt ON vt.product_option_value_id = v.id AND vt.language = ? WHERE o.product_id = p.id AND (v.value LIKE ? OR vt.value LIKE ?))';

    /**
     * The condition for the search: every word has to appear somewhere (AND), in
     * any of the searched fields (OR).
     *
     * @param string[] $words The words searched for
     * @return array{0: string, 1: string[]}
     */
    private function matching(array $words): array
    {
        $sql = $params = [];
        foreach ($words as $word) {
            $any = [];
            // Adds one more place to look in, together with its values.
            $add = function (string $condition, string ...$values) use (&$any, &$params): void {
                $any[] = $condition;
                array_push($params, ...$values);
            };
            // Names and short texts in both languages, in all forms of the word; then options and
            // categories
            $texts = $this->translated ? ['p.name', 'p.short_description', 'pt.name', 'pt.short_description'] : ['p.name', 'p.short_description'];
            foreach (self::forms($word) as $form) {
                $like = self::like($form);
                foreach ($texts as $column) {
                    $add("$column LIKE ?", $like);
                }
                $add(self::OPTION, $this->language, $like, $like);
                $add('EXISTS (SELECT 1 FROM categories c LEFT JOIN category_translations ct ON ct.category_id = c.id AND ct.language = ? WHERE c.id = p.category_id AND (c.name LIKE ? OR ct.name LIKE ?))', $this->language, $like, $like);
            }
            // Long texts only with the word itself, because other forms would find too much there.
            foreach ($this->translated ? ['p.description', 'pt.description'] : ['p.description'] as $column) {
                $add("$column LIKE ?", self::like($word));
            }
            // "FL500" and "FL-500" are the same
            $plain = self::like(str_replace(['-', '.', '/'], '', $word) ?: $word);
            $add("REPLACE(REPLACE(REPLACE(CONCAT_WS(' ', p.name, p.sku), '-', ''), '.', ''), '/', '') LIKE ?", $plain);
            $add("EXISTS (SELECT 1 FROM product_variants WHERE product_id = p.id AND REPLACE(REPLACE(REPLACE(sku, '-', ''), '.', ''), '/', '') LIKE ?)", $plain);
            $sql[] = '(' . implode(' OR ', $any) . ')';
        }
        return [implode(' AND ', $sql), $params];
    }

    /**
     * How well a product fits: the SKU, then the name, then the rest.
     *
     * @param string   $search What the visitor typed in
     * @param string[] $words  The words searched for
     * @return array{0: string, 1: string[]}
     */
    private function score(string $search, array $words): array
    {
        $name = $this->name();
        $start = substr(self::like($search), 1);
        $sql = ["1000 * (p.sku = ? OR EXISTS (SELECT 1 FROM product_variants WHERE product_id = p.id AND sku = ?))", "400 * ($name = ?)", "150 * ($name LIKE ?)", "80 * ($name LIKE ?)"];
        $params = [$search, $search, $search, $start, self::like($search)];
        foreach ($words as $word) {
            $like = self::like($word);
            array_push($sql, "40 * ($name LIKE ? OR $name LIKE ?)", "30 * ($name LIKE ?)", "20 * ($name LIKE ?)", '15 * ' . self::OPTION, '5 * (COALESCE(p.short_description, "") LIKE ?)');
            array_push($params, substr($like, 1), '% ' . substr($like, 1), $like, self::like(self::forms($word)[0]), $this->language, $like, $like, $like);
        }
        return ['(' . implode(' + ', $sql) . ')', $params];
    }

    /**
     * The condition for price, options and the other filters.
     *
     * @param array{price_from: float|null, price_to: float|null, available: bool, options: array<string, string>, active: int} $filters
     *     The filters, as returned by filters()
     * @return array{0: string, 1: array<int, mixed>}
     */
    private function filtering(array $filters): array
    {
        $sql = $params = [];
        // The price the customer pays has to be within the limits.
        foreach (['price_from' => '>=', 'price_to' => '<='] as $key => $compare) {
            if ($filters[$key] !== null) {
                $sql[] = $this->price() . " $compare ?";
                $params[] = $filters[$key];
            }
        }
        if ($filters['available']) {
            $sql[] = Product::availableStockSql() . ' > 0';
        }
        // All chosen options have to belong to one and the same combination: a red shirt in M is no
        // use if M only exists in blue.
        if ($filters['options']) {
            $chosen = [];
            foreach ($filters['options'] as $name => $value) {
                $chosen[] = 'EXISTS (SELECT 1 FROM product_variant_values vv JOIN product_option_values v ON v.id = vv.product_option_value_id JOIN product_options o ON o.id = v.product_option_id WHERE vv.product_variant_id = pv.id AND o.name = ? AND v.value = ?)';
                array_push($params, (string)$name, $value);
            }
            $sql[] = 'EXISTS (SELECT 1 FROM product_variants pv WHERE pv.product_id = p.id AND ' . implode(' AND ', $chosen) . ($filters['available'] ? ' AND (pv.stock_quantity > 0 OR p.is_digital = 1)' : '') . ')';
        }
        return [implode(' AND ', $sql), $params];
    }

    /**
     * The options these products have, to filter by.
     *
     * @param array{0: string, 1: array<int, mixed>} $condition The SQL text, and the values for its question marks
     * @param array<string, string> $chosen Chosen values: name of the option => value
     * @return array<string, array{label: string, values: array<string, string>}> By name in the shop's language
     */
    private function optionFilters(array $condition, array $chosen): array
    {
        // All options of the found products, in both languages, with how many products have them
        $stmt = $this->pdo->prepare(
            "SELECT o.name, v.value, MIN(COALESCE(ot.name, o.name)) AS label, MIN(COALESCE(vt.value, v.value)) AS value_label, MIN(v.sort_order) AS place, COUNT(DISTINCT p.id) AS products
             FROM products p {$this->join()} JOIN product_options o ON o.product_id = p.id JOIN product_option_values v ON v.product_option_id = o.id
             LEFT JOIN product_option_translations ot ON ot.product_option_id = o.id AND ot.language = ? LEFT JOIN product_option_value_translations vt ON vt.product_option_value_id = v.id AND vt.language = ?
             WHERE {$condition[0]} GROUP BY o.name, v.value ORDER BY place, v.value LIMIT 500"
        );
        $stmt->execute([...$this->joinParams(), $this->language, $this->language, ...$condition[1]]);
        // Put the values together under their option.
        $options = $products = [];
        foreach ($stmt->fetchAll() as $row) {
            $options[$row['name']]['label'] ??= $row['label'];
            $options[$row['name']]['values'][$row['value']] = $row['value_label'];
            $products[$row['name']] = ($products[$row['name']] ?? 0) + (int)$row['products'];
        }
        // The most common ones; one with a single value has nothing to choose
        $options = array_filter($options, fn ($option, $name) => count($option['values']) > 1 || isset($chosen[$name]), ARRAY_FILTER_USE_BOTH);
        uksort($options, fn ($a, $b) => $products[$b] <=> $products[$a]);
        return array_slice($options, 0, 4, true);
    }

    /**
     * Replaces words nobody uses in this shop by the most similar one.
     *
     * @param string[] $words The words searched for
     * @return string[]
     */
    private function corrected(array $words): array
    {
        // Collect every word that appears in names of products, categories and option values.
        $here = Product::inShopSql();
        $texts = $this->pdo->query(
            "SELECT p.name FROM products p WHERE $here AND p.status = 'active' UNION SELECT t.name FROM product_translations t JOIN products p ON p.id = t.product_id WHERE $here AND p.status = 'active' AND t.name IS NOT NULL
             UNION SELECT c.name FROM categories c JOIN category_shops s ON s.category_id = c.id AND s.shop_id = " . Shop::id() . "
             UNION SELECT v.value FROM product_option_values v JOIN product_options o ON o.id = v.product_option_id JOIN products p ON p.id = o.product_id WHERE $here LIMIT 20000"
        )->fetchAll(\PDO::FETCH_COLUMN);
        $known = [];
        foreach ($texts as $text) {
            foreach (preg_split('/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) as $word) {
                $known[self::plain($word)] ??= $word;
            }
        }
        // levenshtein() counts how many letters have to be changed to get from one word to the
        // other. The word with the fewest changes wins; short words may differ less than long ones.
        return array_map(function (string $word) use ($known): string {
            $plain = self::plain($word);
            $length = strlen($plain);
            if ($length < 4 || $length > 60 || isset($known[$plain])) {
                return $word;
            }
            $best = $word;
            $limit = $length < 8 ? 2 : 3; // has to stay below this
            foreach ($known as $other => $text) {
                if (abs(strlen((string)$other) - $length) < $limit && ($distance = levenshtein($plain, (string)$other)) < $limit) {
                    [$limit, $best] = [$distance, $text];
                }
            }
            return $best;
        }, $words);
    }

    /**
     * A word without accents and in small letters, to compare it the way the database does.
     *
     * @param string $word A single word
     * @return string
     */
    private static function plain(string $word): string
    {
        return strtr(mb_strtolower($word), ['ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'ß' => 'ss', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'à' => 'a', 'ç' => 'c', 'ae' => 'a', 'oe' => 'o', 'ue' => 'u']);
    }
}
