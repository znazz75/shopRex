<?php

namespace ShopRex\Services;

/**
 * Changes the shop's default language.
 *
 * Products, options, categories and menu items carry their text in the
 * default language; the *_translations tables hold the other ones. So when
 * the default changes, the texts have to change places - otherwise a shop
 * switched to German would go on showing its English names to Germans.
 */
final class DefaultLanguage
{
    /** Table => [its translations, column pointing back, translated columns] */
    private const TEXTS = [
        'products' => ['product_translations', 'product_id', ['name', 'short_description', 'description']],
        'product_options' => ['product_option_translations', 'product_option_id', ['name']],
        'product_option_values' => ['product_option_value_translations', 'product_option_value_id', ['value']],
        'categories' => ['category_translations', 'category_id', ['name']],
        'menu_items' => ['menu_item_translations', 'menu_item_id', ['label']],
    ];

    /** Names every new shop starts with that have no translations of their own. Renamed only while nobody changed them. */
    private const NAMES = [
        'shipping_methods' => [['en' => 'Standard Shipping', 'de' => 'Standardversand', 'fr' => 'Livraison standard']],
        'tax_rates' => [['en' => 'Standard', 'de' => 'Regelsteuersatz', 'fr' => 'Taux normal'], ['en' => 'Reduced', 'de' => 'Ermäßigter Steuersatz', 'fr' => 'Taux réduit']],
    ];

    public static function change(\PDO $pdo, string $from, string $to): void
    {
        if ($from === $to) {
            return;
        }
        foreach (self::TEXTS as $table => [$translations, $id, $columns]) {
            $list = implode(', ', $columns);
            $pdo->prepare("INSERT INTO $translations ($id, language, $list) SELECT id, ?, $list FROM $table
                ON DUPLICATE KEY UPDATE " . implode(', ', array_map(fn ($c) => "$c = VALUES($c)", $columns)))->execute([$from]);
            // A text nobody translated stays as it is
            $pdo->prepare("UPDATE $table b JOIN $translations t ON t.$id = b.id AND t.language = ?
                SET " . implode(', ', array_map(fn ($c) => "b.$c = COALESCE(NULLIF(t.$c, ''), b.$c)", $columns)))->execute([$to]);
        }
        foreach (self::NAMES as $table => $names) {
            foreach ($names as $name) {
                if (isset($name[$from], $name[$to])) {
                    $pdo->prepare("UPDATE $table SET name = ? WHERE name = ?")->execute([$name[$to], $name[$from]]);
                }
            }
        }
        $pdo->prepare('UPDATE settings SET setting_value = ? WHERE setting_key = "default_language"')->execute([$to]);
    }
}
