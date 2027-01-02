-- ============================================================
-- shopRex - optional demo content (sample categories/products)
-- Offered as a checkbox during install; safe to skip on a real shop.
-- Import manually with:  mysql -u root -p your_db_name < sql/seed_demo.sql
-- ============================================================

-- Categories, 3 levels deep, to demonstrate unlimited subcategory nesting:
--   Apparel
--     Apparel > Men
--       Apparel > Men > T-Shirts
--     Apparel > Women
--   Accessories
INSERT INTO categories (id, parent_id, name, slug) VALUES
    (1, NULL, 'Apparel', 'apparel'),
    (2, 1,    'Men', 'apparel-men'),
    (3, 2,    'T-Shirts', 'apparel-men-t-shirts'),
    (4, 1,    'Women', 'apparel-women'),
    (5, NULL, 'Accessories', 'accessories');

-- Product 2 carries a permanent 20% discount (no date range - always on).
-- Product 3 carries a time-limited discount (starts now, ends in 14 days)
-- to demonstrate the "clearly show the date range" requirement.
-- All three use tax_rate_id 1 ("Standard", 19% - see schema.sql's tax_rates seed).
INSERT INTO products (id, category_id, sku, name, slug, short_description, description, price, tax_rate_id, discount_type, discount_value, discount_starts_at, discount_ends_at, stock_quantity, status) VALUES
    (1, 3, 'TSHIRT-001', 'Classic T-Shirt', 'classic-t-shirt', 'Soft cotton t-shirt for everyday wear.', 'A classic fit t-shirt made from 100% combed cotton. Available in several sizes and colors.', 2.5126, 1, 'none', NULL, NULL, NULL, 50, 'active'),
    (2, 1, 'HOODIE-001', 'Comfy Hoodie', 'comfy-hoodie', 'Warm fleece hoodie with front pocket.', 'Stay warm with this heavyweight fleece hoodie featuring a kangaroo pocket and adjustable drawstring hood.', 3.3529, 1, 'percent', 20.00, NULL, NULL, 30, 'active'),
    (3, 5, 'CAP-001', 'Baseball Cap', 'baseball-cap', 'Adjustable cotton baseball cap.', 'One-size-fits-all adjustable baseball cap with embroidered logo.', 2.5126, 1, 'fixed', 0.50, NOW(), DATE_ADD(NOW(), INTERVAL 14 DAY), 100, 'active');

INSERT INTO product_options (id, product_id, name, sort_order) VALUES
    (1, 1, 'Size', 1),
    (2, 1, 'Color', 2),
    (3, 2, 'Size', 1);

INSERT INTO product_option_values (product_option_id, value, price_modifier, sort_order) VALUES
    (1, 'S', 0.00, 1),
    (1, 'M', 0.00, 2),
    (1, 'L', 0.00, 3),
    (2, 'White', 0.00, 1),
    (2, 'Black', 0.00, 2),
    (3, 'S', 0.00, 1),
    (3, 'M', 0.00, 2),
    (3, 'L', 0.00, 3);

-- Variant-level stock (one row per exact option combination) - this is
-- what actually gets checked/decremented at checkout (see
-- Models\Cart::findVariant()). Relies on
-- product_option_values auto-assigning ids 1-8 in the exact insertion
-- order above (S=1, M=2, L=3, White=4, Black=5, then product 2's S=6, M=7, L=8).
INSERT INTO product_variants (product_id, stock_quantity, sort_order) VALUES
    (1, 8, 1),  -- #1 T-Shirt S / White
    (1, 7, 2),  -- #2 T-Shirt S / Black
    (1, 10, 3), -- #3 T-Shirt M / White
    (1, 9, 4),  -- #4 T-Shirt M / Black
    (1, 6, 5),  -- #5 T-Shirt L / White
    (1, 6, 6),  -- #6 T-Shirt L / Black
    (2, 10, 1), -- #7 Hoodie S
    (2, 10, 2), -- #8 Hoodie M
    (2, 8, 3);  -- #9 Hoodie L

INSERT INTO product_variant_values (product_variant_id, product_option_value_id) VALUES
    (1, 1), (1, 4),
    (2, 1), (2, 5),
    (3, 2), (3, 4),
    (4, 2), (4, 5),
    (5, 3), (5, 4),
    (6, 3), (6, 5),
    (7, 6),
    (8, 7),
    (9, 8);

-- Add the demo categories to the main nav so browsing works out of the box.
INSERT INTO menu_items (shop_id, location, label, link_type, link_value, sort_order) VALUES
    (1, 'main', 'Apparel', 'category', '1', 3),
    (1, 'main', 'Accessories', 'category', '5', 4);
INSERT INTO menu_item_translations (menu_item_id, language, label)
    SELECT m.id, t.language, t.label FROM menu_items m JOIN (
        SELECT 'Apparel' AS name, 'de' AS language, 'Kleidung' AS label UNION ALL SELECT 'Apparel', 'fr', 'Vêtements'
        UNION ALL SELECT 'Apparel', 'es', 'Ropa' UNION ALL SELECT 'Apparel', 'nl', 'Kleding' UNION ALL SELECT 'Apparel', 'pl', 'Odzież'
        UNION ALL SELECT 'Accessories', 'de', 'Accessoires' UNION ALL SELECT 'Accessories', 'fr', 'Accessoires'
        UNION ALL SELECT 'Accessories', 'es', 'Accesorios' UNION ALL SELECT 'Accessories', 'nl', 'Accessoires' UNION ALL SELECT 'Accessories', 'pl', 'Akcesoria'
    ) t ON t.name = m.label WHERE m.link_type = 'category';

INSERT INTO category_translations (category_id, language, name) VALUES
    (1, 'de', 'Kleidung'), (1, 'fr', 'Vêtements'),
    (1, 'es', 'Ropa'), (1, 'nl', 'Kleding'), (1, 'pl', 'Odzież'),
    (2, 'de', 'Herren'), (2, 'fr', 'Hommes'),
    (2, 'es', 'Hombre'), (2, 'nl', 'Heren'), (2, 'pl', 'Mężczyźni'),
    (3, 'de', 'T-Shirts'), (3, 'fr', 'T-shirts'),
    (3, 'es', 'Camisetas'), (3, 'nl', 'T-shirts'), (3, 'pl', 'T-shirty'),
    (4, 'de', 'Damen'), (4, 'fr', 'Femmes'),
    (4, 'es', 'Mujer'), (4, 'nl', 'Dames'), (4, 'pl', 'Kobiety'),
    (5, 'de', 'Accessoires'), (5, 'fr', 'Accessoires'),
    (5, 'es', 'Accesorios'), (5, 'nl', 'Accessoires'), (5, 'pl', 'Akcesoria');

-- Translations for the demo products and their options - the
-- point of this file is to show the shop working out of the box, and that
-- includes the multilingual product/option translation feature itself (see
-- README.md's "Language coverage" note); without these rows, switching to
-- another language silently falls back to the English text everywhere via
-- Services\TranslationOverlay, which looked like the feature was untested
-- rather than just untranslated. Services\DefaultLanguage swaps them with
-- the English texts if the shop gets another default language.
INSERT INTO product_translations (product_id, language, name, short_description, description) VALUES
    (1, 'de', 'Klassisches T-Shirt', 'Weiches Baumwoll-T-Shirt für den Alltag.', 'Ein klassisch geschnittenes T-Shirt aus 100 % gekämmter Baumwolle. Erhältlich in mehreren Größen und Farben.'),
    (1, 'fr', 'T-shirt classique', 'T-shirt en coton doux pour un usage quotidien.', 'Un t-shirt de coupe classique en coton peigné 100 %. Disponible en plusieurs tailles et couleurs.'),
    (2, 'de', 'Kuschel-Hoodie', 'Warmer Fleece-Hoodie mit Bauchtasche.', 'Bleiben Sie warm mit diesem strapazierfähigen Fleece-Hoodie mit Kängurutasche und verstellbarer Kordelzug-Kapuze.'),
    (2, 'fr', 'Sweat à capuche confortable', 'Sweat à capuche chaud en polaire avec poche kangourou.', 'Restez au chaud avec ce sweat à capuche épais en polaire, doté d''une poche kangourou et d''une capuche ajustable à cordon.'),
    (3, 'de', 'Baseballkappe', 'Verstellbare Baseballkappe aus Baumwolle.', 'Verstellbare Baseballkappe in Einheitsgröße mit gesticktem Logo.'),
    (3, 'fr', 'Casquette de baseball', 'Casquette de baseball réglable en coton.', 'Casquette de baseball réglable taille unique avec logo brodé.'),
    (1, 'es', 'Camiseta clásica', 'Camiseta suave de algodón para el día a día.', 'Una camiseta de corte clásico de algodón 100 % peinado. Disponible en varias tallas y colores.'),
    (1, 'nl', 'Klassiek T-shirt', 'Zacht katoenen T-shirt voor elke dag.', 'Een klassiek gesneden T-shirt van 100% gekamd katoen. Verkrijgbaar in meerdere maten en kleuren.'),
    (1, 'pl', 'Klasyczny T-shirt', 'Miękki bawełniany T-shirt na co dzień.', 'T-shirt o klasycznym kroju ze 100% bawełny czesanej. Dostępny w kilku rozmiarach i kolorach.'),
    (2, 'es', 'Sudadera cómoda con capucha', 'Sudadera cálida de forro polar con bolsillo delantero.', 'Manténgase abrigado con esta sudadera gruesa de forro polar con bolsillo canguro y capucha ajustable con cordón.'),
    (2, 'nl', 'Comfortabele hoodie', 'Warme fleecehoodie met voorzak.', 'Blijf warm met deze stevige fleecehoodie met kangoeroezak en verstelbare capuchon met trekkoord.'),
    (2, 'pl', 'Wygodna bluza z kapturem', 'Ciepła bluza polarowa z kieszenią z przodu.', 'Gruba bluza polarowa z kieszenią typu kangurek i regulowanym kapturem ze sznurkiem, która zapewni Ci ciepło.'),
    (3, 'es', 'Gorra de béisbol', 'Gorra de béisbol ajustable de algodón.', 'Gorra de béisbol ajustable de talla única con logotipo bordado.'),
    (3, 'nl', 'Baseballpet', 'Verstelbare katoenen baseballpet.', 'Verstelbare baseballpet in één maat met geborduurd logo.'),
    (3, 'pl', 'Czapka z daszkiem', 'Regulowana bawełniana czapka z daszkiem.', 'Regulowana czapka z daszkiem w uniwersalnym rozmiarze z haftowanym logo.');

-- Option group names ("Size"/"Color" -> "Größe"/"Farbe"/"Taille"/"Couleur"/...).
-- Relies on product_options auto-assigning ids 1-3 in the insertion order
-- above (Size=1, Color=2, product 2's Size=3).
INSERT INTO product_option_translations (product_option_id, language, name) VALUES
    (1, 'de', 'Größe'), (1, 'fr', 'Taille'),
    (1, 'es', 'Talla'), (1, 'nl', 'Maat'), (1, 'pl', 'Rozmiar'),
    (2, 'de', 'Farbe'), (2, 'fr', 'Couleur'),
    (2, 'es', 'Color'), (2, 'nl', 'Kleur'), (2, 'pl', 'Kolor'),
    (3, 'de', 'Größe'), (3, 'fr', 'Taille'),
    (3, 'es', 'Talla'), (3, 'nl', 'Maat'), (3, 'pl', 'Rozmiar');

-- Option *values* - only Color needs real translation (White/Black); the
-- S/M/L size letters are the same abbreviation in all languages, so
-- those intentionally have no row here and fall back to the base value,
-- which doubles as a demonstration of that fallback behavior. Relies on
-- product_option_values' ids 1-8 as documented in the INSERT above
-- (White=4, Black=5).
INSERT INTO product_option_value_translations (product_option_value_id, language, value) VALUES
    (4, 'de', 'Weiß'), (4, 'fr', 'Blanc'),
    (4, 'es', 'Blanco'), (4, 'nl', 'Wit'), (4, 'pl', 'Biały'),
    (5, 'de', 'Schwarz'), (5, 'fr', 'Noir'),
    (5, 'es', 'Negro'), (5, 'nl', 'Zwart'), (5, 'pl', 'Czarny');

-- All of it is offered in the first shop.
INSERT INTO product_shops (product_id, shop_id) SELECT id, 1 FROM products;
INSERT INTO category_shops (category_id, shop_id) SELECT id, 1 FROM categories;
