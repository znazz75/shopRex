<?php

namespace ShopRex\Services;

use ShopRex\Core\Shop;

/**
 * Kept array-based for the same
 * reason as CategoryTreeService - the storefront theme header/footer
 * templates (src/Views/storefront/theme/*) read this exact shape.
 */
final class MenuTreeService
{
    /**
     * Memoizes tree() per location ('main'/'footer') for the rest of the
     * request, since header/footer templates and admin menu screens can each
     * ask for the same location's tree more than once per request.
     *
     * @var array<string, array<int, array<string, mixed>>>
     */
    private array $treeCache = [];

    /**
     * Stores what it is given, for the functions below. PHP does that by itself for parameters
     * marked "private" or "public", so there is nothing left to do here.
     *
     * @param \PDO                $pdo        Connection to the database
     * @param CategoryTreeService $categories Knows the categories and their addresses
     * @param SettingsRepository  $settings   The shop's settings
     */
    public function __construct(
        private readonly \PDO $pdo,
        private readonly CategoryTreeService $categories,
        private readonly SettingsRepository $settings
    ) {
    }

    /**
     * Turns a flat list of menu-item rows (each with a parent_id) into a nested tree, attaching each
     * row's direct children under a 'children' key - same shape/logic as
     * CategoryTreeService::buildTree(), kept separate because menu items and categories are different
     * tables/entities.
     *
     * @param array<int, array<string, mixed>> $rows     Rows from the menu_items table
     * @param int|null                         $parentId Id of the entry above, null at the top
     * @return array<int, array<string, mixed>>
     */
    public function buildTree(array $rows, ?int $parentId = null): array
    {
        $branch = [];
        foreach ($rows as $row) {
            $rowParent = $row['parent_id'] !== null ? (int)$row['parent_id'] : null;
            if ($rowParent === $parentId) {
                $row['children'] = $this->buildTree($rows, (int)$row['id']);
                $branch[] = $row;
            }
        }
        return $branch;
    }

    /**
     * Nested menu tree for a location ('main' or 'footer') - active items
     * only, unless $includeInactive. Labels here are always the DEFAULT language (the raw
     * menu_items.label column) - this is the method the ADMIN menu editor
     * uses (Controllers\Admin\MenuAdminController), where a translated
     * label would be actively wrong (an admin managing menus shouldn't see
     * labels shift depending on their own UI language). Storefront callers
     * that need a translated label should use translatedTree() below
     * instead.
     *
     * The editor passes $includeInactive - a hidden item that disappeared
     * from there too could never be made visible again.
     *
     * @param string $location        Which menu: "main" or "footer"
     * @param bool   $includeInactive Whether to include hidden entries
     * @return array<int, array<string, mixed>>
     */
    public function tree(string $location, bool $includeInactive = false): array
    {
        $key = Shop::id() . $location . ($includeInactive ? ':all' : '');
        if (!isset($this->treeCache[$key])) {
            $stmt = $this->pdo->prepare('SELECT * FROM menu_items WHERE shop_id = ' . Shop::id() . ' AND location = ?' . ($includeInactive ? '' : ' AND is_active = 1') . ' ORDER BY sort_order, id');
            $stmt->execute([$location]);
            $this->treeCache[$key] = $this->buildTree($stmt->fetchAll());
        }
        return $this->treeCache[$key];
    }

    /**
     * Same tree as tree(), but with every node's 'label' overlaid with its
     * translation into $lang (falling back to the default-language label
     * where no translation exists yet) - for storefront consumers only
     * (see src/view-helpers.php's getMenuTree(), used by the header/footer
     * nav templates). Does not touch tree()'s own cache - this is a
     * translated copy built fresh from it each call. Mirrors
     * Services\CategoryTreeService::translatedTree() exactly.
     *
     * @param string      $location Which menu: "main" or "footer"
     * @param string|null $lang     Language code, e.g. "de"
     * @return array<int, array<string, mixed>>
     */
    public function translatedTree(string $location, ?string $lang = null): array
    {
        $lang = $lang ?? I18n::current();
        $flat = $this->flatten($this->tree($location));
        // buildTree() below drops what is under a missing item as well.
        $visible = array_column($this->categories->flatten($this->categories->visibleTree()), 'id');
        $flat = array_values(array_filter($flat, fn ($item) => $item['link_type'] !== 'category' || in_array($item['link_value'], $visible)));
        $this->overlayLabels($flat, $lang);

        foreach ($flat as &$row) {
            unset($row['depth']);
        }
        unset($row);
        return $this->buildTree($flat);
    }

    /**
     * Collapses a nested tree back into a flat, depth-first list with a 'depth' field added to each
     * row - same shape as CategoryTreeService::flatten(), used here only by translatedTree()'s
     * overlay-then-rebuild step.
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
            if ($children) {
                $flat = array_merge($flat, $this->flatten($children, $depth + 1));
            }
        }
        return $flat;
    }

    /**
     * Every menu-item ID in $itemId's subtree, including itself - e.g. used to stop an admin from
     * re-parenting a menu item underneath its own descendant (see isOrDescendant()).
     *
     * @param int $itemId Id of the menu item
     * @return int[]
     */
    public function descendantIds(int $itemId): array
    {
        $rows = $this->pdo->query('SELECT id, parent_id FROM menu_items WHERE shop_id = ' . Shop::id())->fetchAll();
        // Same adjacency-map + work-queue walk as CategoryTreeService::descendantIds().
        $childrenOf = [];
        foreach ($rows as $row) {
            $parent = $row['parent_id'] !== null ? (int)$row['parent_id'] : 0;
            $childrenOf[$parent][] = (int)$row['id'];
        }
        // $queue holds the items whose children still have to be looked up. It ends when no item
        // has any left.
        $ids = [$itemId];
        $queue = [$itemId];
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
     * True if $candidateParentId is $itemId itself or somewhere in its subtree - guards the admin
     * "move menu item" UI against creating a parent/child cycle.
     *
     * @param int $itemId            Id of the menu item
     * @param int $candidateParentId Id of the entry that might contain it
     * @return bool
     */
    public function isOrDescendant(int $itemId, int $candidateParentId): bool
    {
        return in_array($candidateParentId, $this->descendantIds($itemId), true);
    }

    /**
     * Works out the actual URL a menu item should link to, based on its link_type - this is the single
     * place that keeps menu links in sync with the app's clean-URL scheme (see claude_architecture.md:
     * no .php or ?query links anywhere).
     *
     * @param array<string, mixed> $item Row from the menu_items table
     * @return string
     */
    public function resolveUrl(array $item): string
    {
        $base = siteUrl();
        switch ($item['link_type']) {
            case 'category':
                // link_value for a 'category'-type menu item is a category
                // ID; the tree's already cached, so this doesn't add a
                // fresh query per menu item.
                $node = $this->categories->findNode($this->categories->tree(), (int)$item['link_value']);
                return $node ? $this->categories->urlFor($node) : $base . '/';
            case 'page':
                return $base . '/page/' . urlencode($item['link_value']);
            default: // custom
                // A "custom" link can be either a full external URL (kept
                // as-is) or a relative in-site path (prefixed with the site
                // base URL) - the regex distinguishes the two cases.
                $val = $item['link_value'];
                return preg_match('~^https?://~i', $val) ? $val : $base . '/' . ltrim($val, '/');
        }
    }

    /**
     * Overlays each row's 'label' with its menu_item_translations.label
     * translation into $lang, in place - mirrors
     * Services\CategoryTreeService::overlayNames() exactly: a row is only
     * touched when a non-empty translation actually exists for it,
     * otherwise it keeps whatever label it already had (the
     * default-language menu_items.label column). A no-op when $lang is the
     * shop's own default language - the default language's label already
     * lives on the row itself, there's nothing to overlay.
     *
     * @param array<int, array<string, mixed>> $rows Flat list of menu-item rows, each needing an 'id' key -
     *                                               modified by reference.
     * @param string                           $lang Language code, e.g. "de"
     * @return void
     */
    public function overlayLabels(array &$rows, string $lang): void
    {
        // The default language is stored with the menu item itself.
        if (!$rows || $lang === $this->settings->get('default_language', 'en')) {
            return;
        }

        // One query for all rows instead of one for each.
        $ids = array_column($rows, 'id');
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->pdo->prepare(
            "SELECT menu_item_id, label FROM menu_item_translations WHERE language = ? AND menu_item_id IN ($placeholders) AND label IS NOT NULL AND label != ''"
        );
        $stmt->execute([$lang, ...$ids]);
        $labelsByItemId = array_column($stmt->fetchAll(), 'label', 'menu_item_id');

        // "&" makes $row the entry itself and not a copy. unset() afterwards ends that; otherwise a
        // later use of the variable would change the last entry.
        foreach ($rows as &$row) {
            if (!empty($labelsByItemId[$row['id']])) {
                $row['label'] = $labelsByItemId[$row['id']];
            }
        }
        unset($row);
    }

    /**
     * Every language's label row for $itemId, keyed by language - for the admin edit form's
     * per-language tabs. Mirrors Services\CategoryTreeService::translationsForCategory().
     *
     * @param int $itemId Id of the menu item
     * @return array<string, array<string, string>>
     */
    public function translationsForMenuItem(int $itemId): array
    {
        $stmt = $this->pdo->prepare('SELECT language, label FROM menu_item_translations WHERE menu_item_id = ?');
        $stmt->execute([$itemId]);
        $byLang = [];
        foreach ($stmt->fetchAll() as $row) {
            $byLang[$row['language']] = $row;
        }
        return $byLang;
    }
}
