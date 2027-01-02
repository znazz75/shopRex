<?php

namespace ShopRex\Services;

use ShopRex\Core\Shop;

/**
 * Keeps a back-office form that was open for a while from undoing what
 * somebody else (or a customer) changed in the meantime. The form carries a
 * fingerprint of what it showed, in the field "seen":
 *
 * - seenField() in the view and outdated() in the controller, for a record
 *   with many fields that belong together: saving is refused once, with the
 *   input kept.
 * - seenFields() and merge(), for independent fields: only the ones that were
 *   edited here are written.
 *
 * A request without "seen" (the command line) isn't checked.
 */
final class FormState
{
    /** What the forms show. A "?" each for the parts of the key. */
    private const QUERIES = [
        'product' => [
            'SELECT * FROM products WHERE id = ?',
            'SELECT * FROM product_translations WHERE product_id = ? ORDER BY language',
            'SELECT o.name, o.image_id, o.sort_order, t.language, t.name AS text FROM product_options o LEFT JOIN product_option_translations t ON t.product_option_id = o.id WHERE o.product_id = ? ORDER BY o.sort_order, o.id, t.language',
            'SELECT v.value, v.price_modifier, v.sort_order, t.language, t.value AS text FROM product_options o JOIN product_option_values v ON v.product_option_id = o.id
             LEFT JOIN product_option_value_translations t ON t.product_option_value_id = v.id WHERE o.product_id = ? ORDER BY o.sort_order, o.id, v.sort_order, v.id, t.language',
            'SELECT customer_group_id, min_quantity, price FROM product_tier_prices WHERE product_id = ? ORDER BY customer_group_id, min_quantity, price',
            'SELECT sku, image_id, sort_order FROM product_variants WHERE product_id = ? ORDER BY sort_order, id',
        ],
        'category' => ['SELECT * FROM categories WHERE id = ?', 'SELECT * FROM category_translations WHERE category_id = ? ORDER BY language'],
        'menu_item' => ['SELECT location, parent_id, label, link_type, link_value, open_new_tab, is_active FROM menu_items WHERE id = ?', 'SELECT * FROM menu_item_translations WHERE menu_item_id = ? ORDER BY language'],
        'shipping' => ['SELECT * FROM shipping_methods WHERE id = ?', 'SELECT * FROM shipping_weight_tiers WHERE shipping_method_id = ? ORDER BY up_to_weight_kg', 'SELECT country_code, surcharge FROM shipping_method_countries WHERE shipping_method_id = ? ORDER BY country_code', 'SELECT language, name FROM shipping_method_translations WHERE shipping_method_id = ? ORDER BY language'],
        'coupon' => ['SELECT * FROM coupons WHERE id = ?'],
        'newsletter' => ['SELECT * FROM newsletters WHERE id = ?'],
        'customer_group' => ['SELECT * FROM customer_groups WHERE id = ?'],
        'company' => ['SELECT company_status, company, vat_id, vat_id_checked_at, buyer_reference, customer_group_id FROM customers WHERE id = ?'],
        'quote' => ['SELECT status, valid_until, answer FROM quotes WHERE id = ?', 'SELECT id, price FROM quote_items WHERE quote_id = ? ORDER BY id'],
        'tax_rate' => ['SELECT * FROM tax_rates WHERE id = ?', 'SELECT language, name FROM tax_rate_translations WHERE tax_rate_id = ? ORDER BY language'],
        'page' => ['SELECT * FROM pages WHERE id = ?'],
        'admin' => ['SELECT id, username, email, role, status FROM admin_users WHERE id = ?'],
        'email_template' => ['SELECT subject, body_html FROM email_templates WHERE shop_id = {shop} AND template_key = ? AND language = ?'],
        'legal_document' => ['SELECT * FROM legal_documents WHERE shop_id = {shop} AND type = ? AND language = ?'],
        'order_items' => ['SELECT status, shipping_method_id FROM orders WHERE id = ?', 'SELECT id, product_id, option_value_ids, quantity FROM order_items WHERE order_id = ? ORDER BY id'],
    ];

    /** Changes without anybody editing the record, or is checked on its own (stock). */
    private const VOLATILE = ['stock_quantity' => 1, 'rating_average' => 1, 'rating_count' => 1, 'surcharge_from' => 1, 'surcharge_to' => 1, 'created_at' => 1, 'updated_at' => 1];

    /**
     * Stores what it is given, for the functions below. PHP does that by itself for parameters
     * marked "private" or "public", so there is nothing left to do here.
     *
     * @param \PDO $pdo Connection to the database
     */
    public function __construct(private readonly \PDO $pdo)
    {
    }

    /**
     * A short fingerprint of the record. It goes into the form; if it is different
     * when the form comes back, somebody else has changed the record.
     *
     * @param string     $what   Kind of record, see the class description
     * @param int|string ...$key Id of the record
     * @return string
     */
    public function of(string $what, int|string ...$key): string
    {
        return $this->read($what, $key)[0];
    }

    /**
     * Was the record changed or deleted since the form with this "seen" was opened?
     *
     * @param string     $what   Kind of record, see the class description
     * @param mixed      $seen   Fingerprints the form was opened with, see Services\FormState
     * @param int|string ...$key Id of the record
     * @return bool
     */
    public function outdated(string $what, mixed $seen, int|string ...$key): bool
    {
        if (!is_string($seen) || $seen === '') {
            return false;
        }
        [$now, $exists] = $this->read($what, $key);
        return !hash_equals($now, $seen) || (!$exists && is_int($key[0]));
    }

    /**
     * Reads a record with everything that belongs to it and turns it into one fingerprint (hash).
     * If the fingerprint is different later, somebody has changed the record. Values that change by
     * themselves, such as stock and ratings, don't count. The second value says whether the record
     * exists.
     *
     * @param string                 $what Kind of record, see the class description
     * @param array<int, int|string> $key  The values of its key columns
     * @return array{0: string, 1: bool} Fingerprint and whether there is such a record
     */
    private function read(string $what, array $key): array
    {
        $all = [];
        foreach (self::QUERIES[$what] as $i => $sql) {
            $stmt = $this->pdo->prepare(str_replace('{shop}', (string)Shop::id(), $sql));
            $stmt->execute($key);
            foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                // Translations and the like are written anew with every save; only order lines are known by their id
                $all[$i][] = array_diff_key($row, self::VOLATILE, $what === 'order_items' ? [] : ['id' => 1]);
            }
        }
        return [self::hash((string)json_encode($all)), isset($all[0])];
    }

    /**
     * One fingerprint for each field. Shows later which fields have changed, and not only that
     * something has.
     *
     * @param array<string, mixed> $values The values, by field
     * @return array<string, string> Fingerprint of each field
     */
    public static function fields(array $values): array
    {
        return array_map(self::hash(...), $values);
    }

    /**
     * For each posted field: its value if it was edited in the form, else the
     * current one.
     *
     * @param mixed                $seen    Fingerprints the form was opened with, see Services\FormState
     * @param array<string, mixed> $posted  The values sent, by field
     * @param array<string, mixed> $current The saved values, by field
     * @return array{0: array<string, mixed>, 1: string[]} The values to save and the fields that were changed here
     *     and elsewhere, to different values (they keep the current one)
     */
    public static function merge(mixed $seen, array $posted, array $current): array
    {
        $conflicts = [];
        foreach (is_array($seen) ? array_intersect_key($posted, $seen) : [] as $field => $value) {
            $was = is_string($seen[$field]) ? $seen[$field] : '';
            $now = $current[$field] ?? null;
            if (self::hash($value) === $was) {
                $posted[$field] = $now;
            } elseif (self::hash($now) !== $was && self::hash($now) !== self::hash($value)) {
                $posted[$field] = $now;
                $conflicts[] = $field;
            }
        }
        return [$posted, $conflicts];
    }

    /**
     * The fingerprint itself: the same text always gives the same 20 characters, any change gives others.
     *
     * @param mixed $value Anything that can become JSON
     * @return string
     */
    private static function hash(mixed $value): string
    {
        // Browsers send line breaks as \r\n, and the shop trims what it saves
        return substr(hash('sha256', trim(str_replace("\r\n", "\n", (string)$value))), 0, 20);
    }
}
