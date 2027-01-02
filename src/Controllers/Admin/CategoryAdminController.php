<?php

namespace ShopRex\Controllers\Admin;

use ShopRex\Core\Auth\AdminShops;
use ShopRex\Core\Container;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Services\CategoryTreeService;
use ShopRex\Services\I18n;
use ShopRex\Services\ProductImages;
use ShopRex\Services\SettingsRepository;
use ShopRex\Support\FormerAddress;
use ShopRex\Support\Slugger;

/**
 * The category tree: names, nesting, order, visibility and images.
 *
 * The name in the shop's default language is in `categories`, like that of a
 * product; names in other languages and the intro texts of every language are
 * in `category_translations`.
 */
final class CategoryAdminController extends AdminCrudController
{
    /** @var \PDO */
    private readonly \PDO $pdo;
    /** @var CategoryTreeService */
    private readonly CategoryTreeService $categories;
    /** @var string */
    private readonly string $defaultLang;

    /**
     * Gets what the actions of this page work with: the database, the categories and the shop's
     * settings. The container hands it out, so that everything in one request shares the same
     * objects.
     *
     * @param Request   $request   The request being answered
     * @param Container $container Hands out the services, see src/container.php
     */
    public function __construct(Request $request, Container $container)
    {
        parent::__construct($request, $container);
        $this->pdo = $container->make(\PDO::class);
        $this->categories = $container->make(CategoryTreeService::class);
        $this->defaultLang = $container->make(SettingsRepository::class)->get('default_language', 'en');
    }

    /**
     * GET /admin/categories - the tree, and the form: empty, or with the category from ?edit=id.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function index(Request $request): Response
    {
        $lang = $this->language($request->get('lang', ''));
        $id = (int)$request->get('edit', 0);
        if (!$id) {
            return $this->form($lang, null, '', '');
        }
        $category = $this->find($id);
        if (!$category || !AdminShops::mayEdit('category', $id)) {
            $this->flash('error', __('admin.categories.not_found'));
            return $this->redirect('/admin/categories');
        }
        $translation = $this->categories->translationsForCategory($id)[$lang] ?? [];
        $name = $lang === $this->defaultLang ? $category['name'] : ($translation['name'] ?? '');
        return $this->form($lang, $category, (string)$name, (string)($translation['intro_text'] ?? ''));
    }

    /**
     * Saves the form in one language, or deletes the category in delete_id.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function save(Request $request): Response
    {
        // Stop if the form does not come from a page of this shop, see Core\Csrf.
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        if ($request->post('delete_id') !== null) {
            return $this->delete((int)$request->post('delete_id'));
        }

        // 1. What is being saved? Without an id it is a new category.
        $id = (int)$request->post('id', 0) ?: null;
        $current = $id ? $this->find($id) : null;
        if ($id && (!$current || !AdminShops::mayEdit('category', $id))) {
            $this->flash('error', __('admin.categories.not_found'));
            return $this->redirect('/admin/categories');
        }
        // 2. Read the form.
        $lang = $this->language($request->post('language', ''));
        $name = trim((string)$request->post('name', ''));
        $introText = trim((string)$request->post('intro_text', ''));
        $values = [
            'parent_id' => (int)$request->post('parent_id', 0) ?: null,
            'sort_order' => max(-32000, min(32000, (int)$request->post('sort_order', $current['sort_order'] ?? 0))),
            'is_visible' => $request->post('is_visible', $current['is_visible'] ?? 1) ? 1 : 0,
        ];
        // A translation may be empty: then the shop shows the default name.
        $isDefault = !$id || $lang === $this->defaultLang;
        $ownName = $isDefault ? $name : $current['name'];

        // 3. Check it. Each message stands next to its condition; array_filter() keeps the ones
        //    that are true.
        $errors = array_keys(array_filter([
            __('admin.categories.name_required') => $ownName === '',
            __('admin.categories.name_too_long') => mb_strlen($name) > 150,
            __('admin.categories.cannot_be_own_parent') => $id && $values['parent_id'] === $id,
            __('admin.categories.cannot_move_under_own_subcategory') => $id && $values['parent_id'] && $values['parent_id'] !== $id && $this->categories->isOrDescendant($id, $values['parent_id']),
            __('admin.categories.duplicate_name') => $this->isTaken($ownName, $values['parent_id'], $id),
        ]));

        // Has somebody else saved the same category since this page was opened?
        $errors = [...$errors, ...$this->outdated('category', $id)];
        // 4. Store a new image, but only if everything else is right.
        $image = $current['image_path'] ?? null;
        $upload = ProductImages::uploads($request->file('image'))[0] ?? null;
        if ($upload && !$errors) {
            try {
                $image = $this->container->make(ProductImages::class)->store($upload, 'category');
            } catch (\RuntimeException $e) {
                $errors[] = $e->getMessage();
            }
        } elseif ($request->post('remove_image') === '1') {
            $image = null;
        }
        // Show the form again, with what was entered.
        if ($errors) {
            return $this->form($lang, ['id' => $id, 'image_path' => $current['image_path'] ?? null] + $values, $name, $introText, $errors);
        }

        $values += ['name' => $ownName, 'image_path' => $image];
        // The address only changes with the name, and the old one leads to the new one.
        $values['slug'] = $current && $current['name'] === $ownName ? $current['slug'] : $this->freeSlug($ownName, $values['parent_id'], $id);
        // 5. Save. The transaction makes sure that the category and its translation are saved
        //    together or not at all.
        $this->pdo->beginTransaction();
        try {
            if ($id) {
                $this->pdo->prepare('UPDATE categories SET ' . implode(', ', array_map(fn ($column) => "$column = ?", array_keys($values))) . ' WHERE id = ?')->execute([...array_values($values), $id]);
                if ($current['slug'] !== $values['slug']) {
                    FormerAddress::remember('category', $current['slug'], $id, $this->pdo);
                }
            } else {
                $this->pdo->prepare('INSERT INTO categories (' . implode(', ', array_keys($values)) . ') VALUES (' . implode(', ', array_fill(0, count($values), '?')) . ')')->execute(array_values($values));
                $id = (int)$this->pdo->lastInsertId();
            }
            // There is one row per language: add it, or change it if it exists already.
            $this->pdo->prepare('INSERT INTO category_translations (category_id, language, name, intro_text) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE name = VALUES(name), intro_text = VALUES(intro_text)')
                ->execute([$id, $lang, $isDefault || $name === '' ? null : $name, $introText !== '' ? $introText : null]);
            // The form always says in which shops; only the command line may leave it out.
            if ($request->post('shops_sent') || !$current) {
                AdminShops::offer('category', $id, $request->post('shops_sent') ? (array)$request->post('shops', []) : AdminShops::ids());
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            // The new image belongs to nothing now, so delete it.
            if ($image !== ($current['image_path'] ?? null)) {
                ProductImages::remove($image);
            }
            throw $e;
        }
        // The old image is only deleted once the new one is safely saved.
        if ($current && $current['image_path'] !== $image) {
            ProductImages::remove($current['image_path']);
        }
        $this->flash('success', __($current ? 'admin.categories.flash_updated' : 'admin.categories.flash_added'));
        return $this->redirect('/admin/categories?lang=' . urlencode($lang));
    }

    /**
     * Its subcategories move up one level.
     *
     * @param int $id Id of the category
     * @return Response
     */
    private function delete(int $id): Response
    {
        $category = $this->find($id);
        if ($category && !AdminShops::mayDelete('category', $id)) { // another shop shows it, too
            $this->flash('error', __('admin.shops.delete_elsewhere'));
        } elseif ($category) {
            $this->pdo->prepare('UPDATE categories SET parent_id = ? WHERE parent_id = ?')->execute([$category['parent_id'], $id]);
            $this->pdo->prepare('DELETE FROM categories WHERE id = ?')->execute([$id]);
            FormerAddress::forget('category', $id, $this->pdo);
            ProductImages::remove($category['image_path']);
            $this->flash('success', __('admin.categories.flash_deleted'));
        } else {
            $this->flash('error', __('admin.categories.not_found'));
        }
        return $this->redirect('/admin/categories');
    }

    /**
     * Shows the list of categories together with the form to add or change one.
     *
     * @param string                    $lang         Language code, e.g. "de"
     * @param array<string, mixed>|null $editCategory The category being edited, null for a new one
     * @param string                    $nameForLang  Its name in the chosen language
     * @param string                    $introText    Its text in the chosen language
     * @param string[]                  $errors       Messages to show
     * @return Response
     */
    private function form(string $lang, ?array $editCategory, string $nameForLang, string $introText, array $errors = []): Response
    {
        return $this->render('categories/index', compact('lang', 'editCategory', 'nameForLang', 'introText', 'errors') + [
            'availableLangs' => I18n::enabledLanguages(),
            'defaultLang' => $this->defaultLang,
            'flatTree' => $this->listed(),
            'counts' => $this->pdo->query('SELECT category_id, COUNT(*) FROM products WHERE category_id IS NOT NULL AND ' . AdminShops::productSql('products.id') . ' GROUP BY category_id')->fetchAll(\PDO::FETCH_KEY_PAIR),
            'shops' => $errors && ($sent = $_POST['shops'] ?? null) ? array_map('intval', (array)$sent) : ($editCategory && $editCategory['id'] ? AdminShops::offeredIn('category', (int)$editCategory['id']) : AdminShops::ids()),
            'pageTitle' => __('admin.categories'),
        ]);
    }

    /**
     * The categories this account gets to see, each with its level and the shops that offer it. One
     * below a category of another shop is shown as well, so that nothing gets lost.
     *
     * @return array<int, array<string, mixed>>
     */
    private function listed(): array
    {
        $seen = array_flip($this->pdo->query('SELECT c.id FROM categories c WHERE ' . AdminShops::categorySql())->fetchAll(\PDO::FETCH_COLUMN));
        $shops = $this->pdo->query('SELECT category_id, GROUP_CONCAT(shop_id ORDER BY shop_id) FROM category_shops GROUP BY category_id')->fetchAll(\PDO::FETCH_KEY_PAIR);
        $list = [];
        foreach ($this->categories->flatten($this->categories->tree()) as $category) {
            if (isset($seen[$category['id']])) {
                $list[] = $category + ['shops' => $shops[$category['id']] ?? ''];
            }
        }
        return $list;
    }

    /**
     * One category, or null if there is none with this id.
     *
     * @param int $id Id of the category
     * @return array<string, mixed>|null
     */
    private function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM categories WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    /**
     * The chosen language, or the shop's own one if the address names a language that isn't enabled.
     *
     * @param string $code Language code from the address
     * @return string
     */
    private function language(string $code): string
    {
        return isset(I18n::enabledLanguages()[$code]) ? $code : $this->defaultLang;
    }

    /**
     * The same name is fine in two places ("Women > Shoes", "Men > Shoes"), but not twice in one.
     *
     * @param string   $name     Name of the category
     * @param int|null $parentId Id of the category above, null at the top
     * @param int|null $ownId    Id of the record being edited, which may keep its own; null for a new one
     * @return bool
     */
    private function isTaken(string $name, ?int $parentId, ?int $ownId): bool
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM categories WHERE name = ? AND parent_id <=> ? AND NOT (id <=> ?)');
        $stmt->execute([$name, $parentId, $ownId]);
        return (bool)$stmt->fetchColumn();
    }

    /**
     * "shoes", else "men-shoes", else "men-shoes-2".
     *
     * @param string   $name     Name of the category
     * @param int|null $parentId Id of the category above, null at the top
     * @param int|null $ownId    Id of the record being edited, which may keep its own; null for a new one
     * @return string
     */
    private function freeSlug(string $name, ?int $parentId, ?int $ownId): string
    {
        // First try the plain name.
        $base = mb_substr(Slugger::slug($name), 0, 120);
        // "<=>" also compares with NULL: a new category has no id yet.
        $taken = $this->pdo->prepare('SELECT COUNT(*) FROM categories WHERE slug = ? AND NOT (id <=> ?)');
        $isFree = function (string $slug) use ($taken, $ownId): bool {
            $taken->execute([$slug, $ownId]);
            return !$taken->fetchColumn();
        };
        if ($isFree($base)) {
            return $base;
        }
        // Taken: put the parent's address in front of it. If that is taken as well, count up.
        $parent = $parentId ? $this->find($parentId) : null;
        $base = $parent ? mb_substr($parent['slug'], 0, 60) . '-' . mb_substr($base, 0, 80) : $base;
        for ($slug = $base, $n = 2; !$isFree($slug); $n++) {
            $slug = "$base-$n";
        }
        return $slug;
    }
}
