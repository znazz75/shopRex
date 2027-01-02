<?php

namespace ShopRex\Services;

use ShopRex\Core\Shop;

/**
 * The category tree. Operates on plain arrays (row shape:
 * id/parent_id/name/slug/... plus a children[] key once treed) rather than
 * Category objects, because the themes' home.php reads exactly this shape.
 */
final class CategoryTreeService
{
    /**
     * Memoizes tree() for the rest of the request - the category tree is
     * read repeatedly per request (menus, breadcrumbs, sidebars) but rarely
     * changes mid-request, so it's cheap to build once and reuse.
     *
     * @var array<int, array<string, mixed>>|null
     */
    private ?array $treeCache = null;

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

    /**
     * Turns a flat list of category rows (each with a parent_id) into a nested tree, attaching each
     * row's direct children under a 'children' key - the recursion walks down one parent_id level at a
     * time.
     *
     * @param array<int, array<string, mixed>> $rows     Rows from the categories table
     * @param int|null                         $parentId Id of the category above, null at the top
     * @return array<int, array<string, mixed>>
     */
    public function buildTree(array $rows, ?int $parentId = null): array
    {
        $branch = [];
        foreach ($rows as $row) {
            $rowParent = $row['parent_id'] !== null ? (int)$row['parent_id'] : null;
            // Only rows whose parent_id matches the level we're currently
            // building belong in this branch; everything else gets picked up
            // by a deeper recursive call instead.
            if ($rowParent === $parentId) {
                $row['children'] = $this->buildTree($rows, (int)$row['id']);
                $branch[] = $row;
            }
        }
        return $branch;
    }

    /**
     * The full category tree, root categories first with their descendants
     * nested under 'children' - built once per request and cached. Names
     * here are always the DEFAULT language (the raw categories.name
     * column) - this is the method every ADMIN picker uses
     * (Controllers\Admin\CategoryAdminController/MenuAdminController/
     * ProductEditController), where showing a translated name would be
     * actively wrong (an admin managing categories shouldn't see names
     * shift depending on their own UI language). Storefront callers that
     * need a translated name should use translatedTree() below instead.
     *
     * @return array<int, array<string, mixed>>
     */
    public function tree(): array
    {
        if ($this->treeCache === null) {
            $rows = $this->pdo->query('SELECT * FROM categories ORDER BY sort_order, name, id')->fetchAll();
            $this->treeCache = $this->buildTree($rows);
        }
        return $this->treeCache;
    }

    /**
     * The categories the current shop offers.
     *
     * @return array<int, int> Category ids as keys
     */
    private function offered(): array
    {
        return array_flip($this->pdo->query('SELECT category_id FROM category_shops WHERE shop_id = ' . Shop::id())->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * The tree without hidden categories and everything below them.
     *
     * @return array<int, array<string, mixed>>
     */
    public function visibleTree(): array
    {
        $offered = $this->offered();
        $visible = function (array $nodes) use (&$visible, $offered): array {
            return array_values(array_map(
                fn ($node) => ['children' => $visible($node['children'])] + $node,
                array_filter($nodes, fn ($node) => $node['is_visible'] && isset($offered[$node['id']]))
            ));
        };
        return $visible($this->tree());
    }

    /**
     * What visitors see: visibleTree() with the names in their language, where there is a translation.
     *
     * @param string|null $lang Language code, e.g. "de"
     * @return array<int, array<string, mixed>>
     */
    public function translatedTree(?string $lang = null): array
    {
        $flat = $this->flatten($this->visibleTree());
        $this->overlayNames($flat, $lang ?? I18n::current());
        foreach ($flat as &$row) {
            unset($row['depth']);
        }
        unset($row);
        return $this->buildTree($flat);
    }

    /**
     * Visible categories with all these words in their name or intro text, in any order.
     *
     * @param string[] $words The words searched for
     * @return array<int, array<string, mixed>>
     */
    public function search(array $words): array
    {
        // Every word has to appear (AND), in one of its forms (OR), in the name or the translation.
        $sql = $params = [];
        foreach ($words as $word) {
            $any = [];
            foreach (ProductListing::forms($word) as $form) {
                $any[] = "(c.name LIKE ? OR EXISTS (SELECT 1 FROM category_translations t WHERE t.category_id = c.id AND t.language IN (?, ?) AND CONCAT_WS(' ', t.name, t.intro_text) LIKE ?))";
                $like = ProductListing::like($form);
                array_push($params, $like, I18n::current(), $this->settings->get('default_language', 'en'), $like);
            }
            $sql[] = '(' . implode(' OR ', $any) . ')';
        }
        // Without any words the condition is "0", which finds nothing.
        $stmt = $this->pdo->prepare('SELECT c.id FROM categories c WHERE ' . (implode(' AND ', $sql) ?: '0'));
        $stmt->execute($params);
        $ids = $stmt->fetchAll(\PDO::FETCH_COLUMN);
        // The query knows nothing about hidden parents, so keep only those that are in the visible
        // tree.
        return array_values(array_filter($this->flatten($this->translatedTree()), fn ($category) => in_array($category['id'], $ids)));
    }

    /**
     * Collapses a nested tree back into a flat, depth-first list with a 'depth' field added to each
     * row - used for rendering an indented <select> or admin list where nesting needs to show as
     * indentation rather than actual nesting.
     *
     * @param array<int, array<string, mixed>> $tree  Nested entries, each with its "children"
     * @param int                              $depth How deep the current level is
     * @return array<int, array<string, mixed>>
     */
    public function flatten(array $tree, int $depth = 0): array
    {
        $flat = [];
        foreach ($tree as $node) {
            $children = $node['children'] ?? [];
            unset($node['children']);
            $node['depth'] = $depth;
            $flat[] = $node;
            // Recurse into children before moving to the next sibling, so
            // the result is depth-first order (parent immediately followed
            // by its own subtree, not grouped by level).
            if ($children) {
                $flat = array_merge($flat, $this->flatten($children, $depth + 1));
            }
        }
        return $flat;
    }

    /**
     * Every category ID in $categoryId's subtree, including itself - used to make "show products from
     * this category and all its subcategories" filters work.
     *
     * @param int $categoryId Id of the category
     * @return int[]
     */
    public function descendantIds(int $categoryId): array
    {
        $rows = $this->pdo->query('SELECT id, parent_id FROM categories')->fetchAll();
        // Builds a [parent_id => [child_id, child_id, ...]] adjacency map
        // once, so descendants can be walked in memory instead of running a
        // new query per level.
        $childrenOf = [];
        foreach ($rows as $row) {
            $parent = $row['parent_id'] !== null ? (int)$row['parent_id'] : 0;
            $childrenOf[$parent][] = (int)$row['id'];
        }

        // Breadth/depth-first walk (order doesn't matter here) using $queue
        // as a work list: start at $categoryId itself, and keep pulling
        // children off the queue until there are none left to explore.
        $ids = [$categoryId];
        $queue = [$categoryId];
        while ($queue) {
            $current = array_pop($queue);
            foreach ($childrenOf[$current] ?? [] as $childId) {
                $ids[] = $childId;
                $queue[] = $childId;
            }
        }
        return $ids;
    }

    /**
     * Ancestor chain from root down to (and including) $categoryId - for
     * breadcrumbs. Only ever called from storefront code
     * (Controllers\Storefront\CatalogController/ProductController), so
     * names are always overlaid with the visitor's current language
     * (falling back to the default-language name where untranslated) -
     * unlike tree(), there's no admin caller here that needs the raw name.
     *
     * @param int|null $categoryId Id of the category
     * @return array<int, array<string, mixed>>
     */
    public function path(?int $categoryId): array
    {
        if (!$categoryId) {
            return [];
        }
        $rows = $this->pdo->query('SELECT c.id, c.parent_id, c.name, c.slug, c.is_visible AND EXISTS (SELECT 1 FROM category_shops s WHERE s.category_id = c.id AND s.shop_id = ' . Shop::id() . ') AS is_visible FROM categories c')->fetchAll();
        $byId = [];
        foreach ($rows as $row) {
            $byId[(int)$row['id']] = $row;
        }

        // Walks upward from $categoryId to its parent, grandparent, etc.,
        // prepending each one (array_unshift) so the final array reads
        // root-first / current-category-last, matching how a breadcrumb
        // trail is displayed left to right.
        $path = [];
        $current = $byId[$categoryId] ?? null;
        while ($current) {
            array_unshift($path, $current);
            $parentId = $current['parent_id'] !== null ? (int)$current['parent_id'] : null;
            $current = $parentId ? ($byId[$parentId] ?? null) : null;
        }
        if (in_array(0, array_map(fn ($c) => (int)$c['is_visible'], $path), true)) {
            return []; // below a hidden category, so there is nothing to lead back to
        }
        $this->overlayNames($path, I18n::current());
        return $path;
    }

    /**
     * The visible category with this address, its name in the visitor's language.
     *
     * @param string $slug The last part of the page's address
     * @return array<string, mixed>|null
     */
    public function findBySlug(string $slug): ?array
    {
        return array_column($this->flatten($this->translatedTree()), null, 'slug')[$slug] ?? null;
    }

    /**
     * Canonical URL for a category - used everywhere a category link is generated (menus, breadcrumbs,
     * subcategory chips).
     *
     * @param array<string, mixed> $category Row from the categories table
     * @return string
     */
    public function urlFor(array $category): string
    {
        return siteUrl() . '/category/' . urlencode($category['slug']);
    }

    /**
     * Recursively searches a (sub)tree for the node with id $categoryId - used e.g. to resolve a menu
     * item's linked category without a fresh database query, since the tree is already cached in
     * memory.
     *
     * @param array<int, array<string, mixed>> $nodes      The entries of one level, each with its "children"
     * @param int                              $categoryId Id of the category
     * @return array<string, mixed>|null
     */
    public function findNode(array $nodes, int $categoryId): ?array
    {
        foreach ($nodes as $node) {
            if ((int)$node['id'] === $categoryId) {
                return $node;
            }
            if (!empty($node['children'])) {
                $found = $this->findNode($node['children'], $categoryId);
                if ($found !== null) {
                    return $found;
                }
            }
        }
        return null;
    }

    /**
     * True if $candidateParentId is $categoryId itself or somewhere in its subtree - e.g. used to stop
     * an admin from re-parenting a category underneath its own descendant, which would create a cycle.
     *
     * @param int $categoryId        Id of the category
     * @param int $candidateParentId Id of the entry that might contain it
     * @return bool
     */
    public function isOrDescendant(int $categoryId, int $candidateParentId): bool
    {
        return in_array($candidateParentId, $this->descendantIds($categoryId), true);
    }

    /**
     * Per-language category intro text - falls back $lang -> default language -> null.
     *
     * @param int    $categoryId Id of the category
     * @param string $lang       Language code, e.g. "de"
     * @return string|null
     */
    public function introText(int $categoryId, string $lang): ?string
    {
        // Fetches both the requested language and the default language in one
        // query (IN (?, ?)) rather than two round trips, since the fallback
        // below needs both anyway.
        $stmt = $this->pdo->prepare('SELECT language, intro_text FROM category_translations WHERE category_id = ? AND language IN (?, ?)');
        $defaultLang = $this->settings->get('default_language', 'en');
        $stmt->execute([$categoryId, $lang, $defaultLang]);

        $byLang = [];
        foreach ($stmt->fetchAll() as $row) {
            $byLang[$row['language']] = $row['intro_text'];
        }

        // Fallback chain: requested language, then the default language,
        // then nothing at all (no intro text configured for this category).
        $text = $byLang[$lang] ?? $byLang[$defaultLang] ?? null;
        // Treats a saved-but-blank/whitespace-only intro the same as "not
        // set", so an empty <p></p> block doesn't get rendered.
        return ($text !== null && trim($text) !== '') ? $text : null;
    }

    /**
     * Overlays each row's 'name' with its category_translations.name
     * translation into $lang, in place - mirrors
     * Services\TranslationOverlay::applyToProduct()'s per-field-fallback
     * behavior: a row is only touched when a non-empty translation
     * actually exists for it, otherwise it keeps whatever name it already
     * had (the default-language categories.name column). A no-op when
     * $lang is the shop's own default language, same as
     * TranslationOverlay does for products - the default language's name
     * already lives on the row itself, there's nothing to overlay.
     *
     * @param array<int, array<string, mixed>> $rows Flat list of category rows, each needing an 'id' key -
     *                                               modified by reference.
     * @param string                           $lang Language code, e.g. "de"
     * @return void
     */
    public function overlayNames(array &$rows, string $lang): void
    {
        // The default language is stored with the category itself.
        if (!$rows || $lang === $this->settings->get('default_language', 'en')) {
            return;
        }

        // One query for all rows instead of one for each.
        $ids = array_column($rows, 'id');
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->pdo->prepare(
            "SELECT category_id, name FROM category_translations WHERE language = ? AND category_id IN ($placeholders) AND name IS NOT NULL AND name != ''"
        );
        $stmt->execute([$lang, ...$ids]);
        $namesByCategoryId = array_column($stmt->fetchAll(), 'name', 'category_id');

        // "&" makes $row the entry itself and not a copy. unset() afterwards ends that; otherwise a
        // later use of the variable would change the last entry.
        foreach ($rows as &$row) {
            if (!empty($namesByCategoryId[$row['id']])) {
                $row['name'] = $namesByCategoryId[$row['id']];
            }
        }
        unset($row);
    }

    /**
     * Every language's (name, intro_text) row for $categoryId, keyed by language - for the admin edit
     * form's per-language tabs. Mirrors Services\TranslationOverlay::translationsForProduct().
     *
     * @param int $categoryId Id of the category
     * @return array<string, array<string, string|null>>
     */
    public function translationsForCategory(int $categoryId): array
    {
        $stmt = $this->pdo->prepare('SELECT language, name, intro_text FROM category_translations WHERE category_id = ?');
        $stmt->execute([$categoryId]);
        $byLang = [];
        foreach ($stmt->fetchAll() as $row) {
            $byLang[$row['language']] = $row;
        }
        return $byLang;
    }
}
