<?php
/**
 * Admin -> Products -> Images: upload, caption, reorder (drag-and-drop),
 * crop-link, set-primary, and delete a single product's gallery images.
 * Linked from products/edit.php's "manage images" link - only reachable
 * once a product has been saved (has a real id), since uploads need
 * something to attach to.
 *
 * @var array<string, mixed> $product The product these images belong to (used just for its name in the heading).
 * @var int   $productId This product's id - used to build every action URL on this page.
 * @var array<int, array<string, mixed>> $images This product's gallery images in display order (id, description, cropped_path, is_primary), for the list below.
 * @var string[] $errors Validation/upload error messages to show above the page.
 */
// Every form action on this page targets the same base URL - built once
// here instead of repeating rtrim(SITE_URL, '/') + the product id string
// on every single form below.
$base = rtrim(SITE_URL, '/') . '/admin/products/' . $productId . '/images';
?>
<div class="page-header">
  <h1><?= e(__('admin.product_images.heading', ['name' => $product['name']])) ?></h1>
  <a class="btn btn-secondary" href="<?= rtrim(SITE_URL, '/') ?>/admin/products/<?= (int)$productId ?>/edit">&larr; <?= e(__('admin.product_images.back_to_product')) ?></a>
</div>
<?= errorList($errors) ?>

<div class="card">
  <h2 style="margin-top:0;"><?= e(__('admin.product_images.upload_image')) ?></h2>
  <?php /* accept="image/*" is only a UI hint (the file picker filters by extension client-side) - the real security check (extension + content-sniffed validation, same posture as legal document uploads - see docs/SECURITY_AUDIT.md finding #6) happens server-side in the controller, not here. */ ?>
  <?php /* This page uses ONE POST endpoint ($base) for every action (upload, caption update, set-primary, delete) - the hidden "action" field is how the controller tells them apart, rather than a separate URL per action. */ ?>
  <form method="post" action="<?= e($base) ?>" enctype="multipart/form-data" class="form-grid">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="upload">
    <div class="form-group">
      <label for="images"><?= e(__('admin.product_images.image_file')) ?></label>
      <input type="file" id="images" name="images[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple required data-max-file="<?= \ShopRex\Services\ProductImages::limit() ?>" data-max-all="<?= iniBytes('post_max_size') ?>" data-max-count="<?= (int)ini_get('max_file_uploads') ?>" data-too-large="<?= e(__('admin.product_images.selection_too_large', ['size' => formatFileSize(\ShopRex\Services\ProductImages::limit()), 'all' => formatFileSize(iniBytes('post_max_size')), 'n' => (int)ini_get('max_file_uploads')])) ?>">
      <small style="color:var(--color-muted);"><?= e(__('admin.product_images.upload_hint', ['size' => formatFileSize(\ShopRex\Services\ProductImages::limit())])) ?></small>
    </div>
    <div class="form-group"><label for="description"><?= e(__('admin.product_images.description_caption')) ?></label><input type="text" id="description" name="description" placeholder="<?= e(__('admin.product_images.gallery_placeholder')) ?>" aria-describedby="description_hint"><small id="description_hint" style="color:var(--color-muted);"><?= e(__('admin.product_images.description_hint')) ?></small></div>
    <div class="form-group" style="align-self:end;"><button class="btn" type="submit"><?= e(__('admin.product_images.upload')) ?></button></div>
  </form>
</div>

<div class="card">
  <h2 style="margin-top:0;"><?= e(__('admin.product_images.images_count', ['n' => count($images)])) ?></h2>
  <p style="color:var(--color-muted);font-size:0.8125rem;">
    <?= str_replace('%icon%', '<i style="font-style:normal;">&#10021;</i>', e(__('admin.product_images.drag_hint'))) ?>
  </p>

  <ul class="image-manager-list" data-sort-url="<?= rtrim(SITE_URL, '/') ?>/admin/products/<?= (int)$productId ?>/images/reorder"
      data-sort-fields="<?= e(json_encode(['csrf_token' => csrfToken(), 'product_id' => (int)$productId])) ?>">
    <?php foreach ($images as $i => $img): ?>
      <li data-id="<?= (int)$img['id'] ?>" data-name="<?= e($img['description'] ?: __('a11y.image_of', ['n' => $i + 1, 'all' => count($images)])) ?>" class="image-manager-row">
        <span class="drag-handle" aria-hidden="true">&#10021;</span>
        <?php /* Product::imageUrl() prefers the cropped version if one exists, same fallback logic as getPrimaryImage() used elsewhere (see products/index.php). */ ?>
        <img src="<?= e(\ShopRex\Models\Product::imageUrl($img)) ?>" alt="">
        <div class="image-manager-fields">
          <form method="post" action="<?= e($base) ?>" class="inline-desc-form">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="update_description">
            <input type="hidden" name="image_id" value="<?= (int)$img['id'] ?>">
            <input type="text" name="description" aria-label="<?= e(__('admin.product_images.description_caption')) ?>" value="<?= e($img['description'] ?? '') ?>" placeholder="<?= e(__('admin.product_images.description_caption')) ?>">
            <button class="btn btn-sm btn-secondary" type="submit"><?= e(__('common.save')) ?></button>
          </form>
          <?php /* cropped_path is set once an admin has used the separate crop tool (image_crop.php) on this image - shown here just so it's obvious which images still need cropping, without having to open each one. */ ?>
          <div style="font-size:0.75rem;color:var(--color-muted);">
            <?= $img['cropped_path'] ? e(__('admin.product_images.cropped_ready')) : e(__('admin.product_images.not_cropped_yet')) ?>
            <?php if ($img['is_primary']): ?> &middot; <strong><?= e(__('admin.product_images.primary')) ?></strong><?php endif; ?>
          </div>
        </div>
        <div class="image-manager-actions">
          <a class="btn btn-sm btn-secondary" href="<?= rtrim(SITE_URL, '/') ?>/admin/images/<?= (int)$img['id'] ?>/crop"><?= e(__('admin.product_images.crop')) ?><?= srOnly($img['description'] ?: __('a11y.image_of', ['n' => $i + 1, 'all' => count($images)])) ?></a>
          <?php /* Only offer "set as primary" on images that AREN'T already the primary one - the current primary image doesn't need a button to become what it already is. */ ?>
          <?php if (!$img['is_primary']): ?>
            <form method="post" action="<?= e($base) ?>" style="display:inline;">
              <?= csrfField() ?>
              <input type="hidden" name="action" value="set_primary">
              <input type="hidden" name="image_id" value="<?= (int)$img['id'] ?>">
              <button class="btn btn-sm btn-secondary" type="submit"><?= e(__('admin.product_images.set_primary')) ?><?= srOnly($img['description'] ?: __('a11y.image_of', ['n' => $i + 1, 'all' => count($images)])) ?></button>
            </form>
          <?php endif; ?>
          <form method="post" action="<?= e($base) ?>" style="display:inline;" data-confirm="<?= e(__('admin.product_images.confirm_delete')) ?>">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="image_id" value="<?= (int)$img['id'] ?>">
            <button class="btn btn-sm btn-danger" type="submit"><?= e(__('common.delete')) ?><?= srOnly($img['description'] ?: __('a11y.image_of', ['n' => $i + 1, 'all' => count($images)])) ?></button>
          </form>
        </div>
      </li>
    <?php endforeach; ?>
  </ul>
  <?php if (empty($images)): ?><p style="color:var(--color-muted);"><?= e(__('admin.product_images.none_yet')) ?></p><?php endif; ?>
</div>

<style>
  .image-manager-list { list-style: none; margin: 0; padding: 0; }
  .image-manager-row { display: flex; align-items: center; gap: 14px; background: #fff; border: 1px solid var(--color-border); border-radius: 8px; padding: 10px 14px; margin-bottom: 8px; }
  .image-manager-row img { width: 64px; height: 64px; object-fit: cover; border-radius: 6px; flex-shrink: 0; }
  .image-manager-fields { flex: 1; }
  .inline-desc-form { display: flex; gap: 6px; margin-bottom: 4px; }
  .image-manager-fields input[type="text"] { flex: 1; min-width: 0; padding: 6px 8px; border: 1px solid var(--color-control); border-radius: 6px; }
  .image-manager-actions { display: flex; gap: 6px; flex-shrink: 0; }
  .drag-handle { cursor: grab; color: var(--color-muted); }
  @media (max-width: 800px) {
    .image-manager-row { flex-wrap: wrap; }
    .image-manager-fields { flex: 1 1 150px; min-width: 0; }
    .image-manager-actions { flex-wrap: wrap; flex-shrink: 1; }
  }
</style>

<?php /* Makes the list with data-sort-url sortable, see assets/js/admin.js. */ ?>
<script src="<?= rtrim(SITE_URL, '/') ?>/assets/vendor/sortablejs/Sortable.min.js"></script>
