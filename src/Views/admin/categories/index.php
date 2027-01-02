<?php
/**
 * Admin -> Categories: one combined list+edit-form page. Editing an
 * existing category and creating a new one share this same form; which
 * mode it's in is decided purely by whether $editCategory is set (see the
 * "id" hidden field and the page-title ternary below). Both the name and
 * `intro_text` are per-language (see claude_architecture.md's "Product/option
 * translation" section) - the default-language name lives on the
 * category's own row (categories.name/slug, required, drives the URL);
 * every other language's name is an optional translation, same as
 * `intro_text` already was - hence the shared per-language toolbar.
 *
 * @var string[] $errors Validation error messages to show above the form (e.g. "Name is required").
 * @var array<string, string> $availableLangs Enabled languages as [code => label], for the name/intro-text language tabs.
 * @var string      $lang Which language's name/intro-text is currently being edited/shown (a query-string driven tab, not the admin UI language).
 * @var string      $defaultLang The shop's default language - the Name field is required and drives the slug only on this tab; any other tab's name is an optional translation.
 * @var array<string, mixed>|null $editCategory The category being edited, or null when the form is in "create new" mode.
 * @var string      $introText The intro_text value for $editCategory in $lang specifically (already resolved for this language, not the raw row).
 * @var string      $nameForLang The Name field's value for $lang specifically - categories.name on the default-language tab, that language's (possibly blank) translation otherwise.
 * @var array<int, array<string, mixed>> $flatTree Every category, flattened from its parent/child tree into a single list with a 'depth' key already computed, so nesting can be shown with indentation instead of a real nested <ul>.
 * @var array<int, int> $counts Map of category id => number of products directly assigned to it (not counting products in child categories).
 * @var string $pageTitle Title of the page, also read by the header
 */
?>
<div class="page-header"><h1><?= e(__('admin.categories')) ?></h1></div>
<?php /* One flash-style error box per validation message (e.g. duplicate slug). */ ?>
<?= errorList($errors) ?>

<?php /* Language tab bar for the intro-text field only - only shown when there's more than one language to switch between. Switching preserves which category is being edited (?edit=) so you don't lose your place. */ ?>
<?php if (count($availableLangs) > 1): ?>
  <div class="toolbar">
    <?php foreach ($availableLangs as $code => $label): ?>
      <a class="btn <?= $code === $lang ? '" aria-current="true' : 'btn-secondary' ?>" href="<?= adminUrl() ?>/admin/categories?lang=<?= e($code) ?><?= !empty($editCategory['id']) ? '&edit=' . (int)$editCategory['id'] : '' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<div class="card">
  <?php /* Same form serves both "add" and "edit" - only the heading text and the hidden "id" field differ based on whether $editCategory is set. */ ?>
  <h2 style="margin-top:0;"><?= !empty($editCategory['id']) ? e(__('admin.categories.edit_title')) : e(__('admin.categories.add_title')) ?></h2>
  <form method="post" action="<?= adminUrl() ?>/admin/categories" enctype="multipart/form-data">
    <?= csrfField() . seenField('category', $editCategory['id'] ?? null) ?>
    <?php /* Empty "id" value means the controller treats this submission as a create; a non-empty one means update. */ ?>
    <input type="hidden" name="id" value="<?= e($editCategory['id'] ?? '') ?>">
    <input type="hidden" name="language" value="<?= e($lang) ?>">
    <div class="form-grid">
      <div class="form-group">
        <?php /* Required + drives the slug only on the default-language tab; on any other tab it's an optional translation (blank falls back to the default name on the storefront), same as intro_text's label already indicates via the {lang} token. */ ?>
        <label for="name"><?= $lang === $defaultLang ? e(__('admin.products.name')) : e(__('admin.categories.name_lang_label', ['lang' => $availableLangs[$lang]])) ?></label>
        <input type="text" id="name" name="name" <?= $lang === $defaultLang ? 'required' : '' ?> value="<?= e($nameForLang) ?>">
      </div>
      <div class="form-group">
        <label for="parent_id"><?= e(__('admin.categories.parent_category')) ?></label>
        <select id="parent_id" name="parent_id">
          <option value="">-- <?= e(__('admin.categories.none_top_level')) ?> --</option>
          <?php foreach ($flatTree as $cat): ?>
            <?php /* A category can't be its own parent, so skip it from its own dropdown while editing. */ ?>
            <?php if (!empty($editCategory['id']) && ((int)$cat['id'] === (int)$editCategory['id'])) continue; ?>
            <option value="<?= (int)$cat['id'] ?>" <?= (($editCategory['parent_id'] ?? null) == $cat['id']) ? 'selected' : '' ?>>
              <?php /* $cat['depth'] (0 = top level) indents nested categories in this flat <select> so the tree structure still reads visually. */ ?>
              <?= str_repeat('&mdash; ', $cat['depth']) ?><?= e($cat['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="form-grid">
      <div class="form-group">
        <label for="sort_order"><?= e(__('admin.categories.sort_order')) ?></label>
        <input type="number" id="sort_order" name="sort_order" value="<?= (int)($editCategory['sort_order'] ?? 0) ?>">
        <small style="color:var(--color-muted);"><?= e(__('admin.categories.sort_order_hint')) ?></small>
      </div>
      <div class="form-group">
        <label for="image"><?= e(__('admin.categories.image')) ?></label>
        <?php if (!empty($editCategory['image_path'])): ?>
          <p style="display:flex;gap:12px;align-items:center;margin:0 0 8px;"><img src="<?= e(uploadUrl() . 'thumbs/200/' . rawurlencode($editCategory['image_path'])) ?>" alt="" style="width:60px;height:60px;object-fit:cover;border-radius:6px;"><label style="font-weight:normal;"><input type="checkbox" name="remove_image" value="1" style="width:auto;"> <?= e(__('admin.categories.remove_image')) ?></label></p>
        <?php endif; ?>
        <input type="file" id="image" name="image" accept="image/jpeg,image/png,image/webp">
        <small style="color:var(--color-muted);"><?= e(__('admin.categories.image_hint')) ?></small>
      </div>
    </div>
    <div class="form-group">
      <input type="hidden" name="is_visible" value="0">
      <label><input type="checkbox" name="is_visible" value="1" style="width:auto;" <?= ($editCategory['is_visible'] ?? 1) ? 'checked' : '' ?>> <?= e(__('admin.categories.visible')) ?></label>
      <small style="color:var(--color-muted);"><?= e(__('admin.categories.visible_hint')) ?></small>
    </div>
    <?= shopChoice($shops) ?>
    <div class="form-group">
      <label for="intro_text"><?= e(__('admin.categories.intro_text_label', ['lang' => $availableLangs[$lang]])) ?></label>
      <textarea id="intro_text" name="intro_text" rows="3"><?= e($introText) ?></textarea>
      <small style="color:var(--color-muted);"><?= e(__('admin.categories.intro_text_hint')) ?></small>
    </div>
    <button class="btn" type="submit"><?= e(__('admin.categories.save')) ?></button>
    <?php /* "Cancel" only makes sense (and only appears) while editing - there's nothing to cancel back to when already creating fresh. */ ?>
    <?php if (!empty($editCategory['id'])): ?><a class="btn btn-secondary" href="<?= adminUrl() ?>/admin/categories"><?= e(__('common.cancel')) ?></a><?php endif; ?>
  </form>
</div>

<div class="table-scroll"><table class="data-table" aria-label="<?= e($pageTitle) ?>">
  <thead><tr><th scope="col"><?= e(__('admin.products.name')) ?></th><th scope="col"><?= e(__('admin.categories.slug')) ?></th><th scope="col"><?= e(__('admin.categories.sort_order')) ?></th><th scope="col"><?= e(__('admin.categories.products_direct')) ?></th><th scope="col"><?= srOnly(__('a11y.actions')) ?></th></tr></thead>
  <tbody>
  <?php /* Same flattened tree as the parent-category dropdown above, but here every category (including the one being edited) is listed, indented by depth with a small "└" corner mark for anything nested under a parent. */ ?>
  <?php foreach ($flatTree as $cat): ?>
    <tr>
      <td><?= str_repeat('&nbsp;&nbsp;&nbsp;&nbsp;', $cat['depth']) ?><?= $cat['depth'] > 0 ? '&#8627; ' : '' ?><?= e($cat['name']) ?><?php if (!$cat['is_visible']): ?> <span class="badge badge-pending"><?= e(__('admin.categories.hidden')) ?></span><?php endif; ?> <?= shopTags($cat['shops'] ?? null) ?></td>
      <td><?= e($cat['slug']) ?></td>
      <td><?= (int)$cat['sort_order'] ?></td>
      <?php /* $counts may not have an entry for a category with zero directly-assigned products, hence the ?? 0 fallback. */ ?>
      <td><?= $counts[(int)$cat['id']] ?? 0 ?></td>
      <td>
        <a class="btn btn-sm btn-secondary" href="<?= adminUrl() ?>/admin/categories?edit=<?= (int)$cat['id'] ?>"><?= e(__('common.edit')) ?><?= srOnly($cat['name']) ?></a>
        <?php /* data-confirm triggers a JS "are you sure?" prompt (see admin.js) before this delete form actually submits. */ ?>
        <form method="post" action="<?= adminUrl() ?>/admin/categories" style="display:inline;" data-confirm="<?= e(__('admin.categories.confirm_delete', ['name' => $cat['name']])) ?>">
          <?= csrfField() ?>
          <input type="hidden" name="delete_id" value="<?= (int)$cat['id'] ?>">
          <button class="btn btn-sm btn-danger" type="submit"><?= e(__('common.delete')) ?><?= srOnly($cat['name']) ?></button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php /* Empty-state row when no categories exist at all yet. */ ?>
  <?php if (empty($flatTree)): ?><tr><td colspan="5"><?= e(__('admin.categories.none_yet')) ?></td></tr><?php endif; ?>
  </tbody>
</table></div>
