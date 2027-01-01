<?php
/**
 * Admin -> Products -> Images: upload, caption, reorder (drag-and-drop),
 * crop-link, set-primary, and delete a single product's gallery images.
 * Linked from products/edit.php's "manage images" link - only reachable
 * once a product has been saved (has a real id), since uploads need
 * something to attach to.
 *
 * @var array $product   The product these images belong to (used just for its name in the heading).
 * @var int   $productId This product's id - used to build every action URL on this page.
 * @var array $images    This product's gallery images in display order (id, description, cropped_path, is_primary), for the list below.
 * @var array $errors    Validation/upload error messages to show above the page.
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
<?php foreach ($errors as $error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endforeach; ?>

<div class="card">
  <h2 style="margin-top:0;"><?= e(__('admin.product_images.upload_image')) ?></h2>
  <?php /* accept="image/*" is only a UI hint (the file picker filters by extension client-side) - the real security check (extension + content-sniffed validation, same posture as legal document uploads - see docs/SECURITY_AUDIT.md finding #6) happens server-side in the controller, not here. */ ?>
  <?php /* This page uses ONE POST endpoint ($base) for every action (upload, caption update, set-primary, delete) - the hidden "action" field is how the controller tells them apart, rather than a separate URL per action. */ ?>
  <form method="post" action="<?= e($base) ?>" enctype="multipart/form-data" class="form-grid">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="upload">
    <div class="form-group"><label for="image"><?= e(__('admin.product_images.image_file')) ?></label><input type="file" id="image" name="image" accept="image/*" required></div>
    <div class="form-group"><label for="description"><?= e(__('admin.product_images.description_caption')) ?></label><input type="text" id="description" name="description" placeholder="<?= e(__('admin.product_images.gallery_placeholder')) ?>"></div>
    <div class="form-group" style="align-self:end;"><button class="btn" type="submit"><?= e(__('admin.product_images.upload')) ?></button></div>
  </form>
</div>

<div class="card">
  <h2 style="margin-top:0;"><?= e(__('admin.product_images.images_count', ['n' => count($images)])) ?></h2>
  <p style="color:var(--color-muted);font-size:13px;">
    <?= str_replace('%icon%', '<i style="font-style:normal;">&#10021;</i>', e(__('admin.product_images.drag_hint'))) ?>
  </p>

  <ul id="imageSortable" class="image-manager-list">
    <?php foreach ($images as $img): ?>
      <li data-id="<?= (int)$img['id'] ?>" class="image-manager-row">
        <span class="drag-handle">&#10021;</span>
        <?php /* Product::imageUrl() prefers the cropped version if one exists, same fallback logic as getPrimaryImage() used elsewhere (see products/index.php). */ ?>
        <img src="<?= e(\ShopRex\Models\Product::imageUrl($img)) ?>" alt="">
        <div class="image-manager-fields">
          <?php /* Auto-saves the caption as soon as the field loses focus (onblur) - no visible "save" button for this one field, it just submits itself. */ ?>
          <form method="post" action="<?= e($base) ?>" class="inline-desc-form">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="update_description">
            <input type="hidden" name="image_id" value="<?= (int)$img['id'] ?>">
            <input type="text" name="description" value="<?= e($img['description'] ?? '') ?>" placeholder="<?= e(__('admin.product_images.description_caption')) ?>" onblur="this.form.requestSubmit()">
          </form>
          <?php /* cropped_path is set once an admin has used the separate crop tool (image_crop.php) on this image - shown here just so it's obvious which images still need cropping, without having to open each one. */ ?>
          <div style="font-size:12px;color:var(--color-muted);">
            <?= $img['cropped_path'] ? e(__('admin.product_images.cropped_ready')) : e(__('admin.product_images.not_cropped_yet')) ?>
            <?php if ($img['is_primary']): ?> &middot; <strong><?= e(__('admin.product_images.primary')) ?></strong><?php endif; ?>
          </div>
        </div>
        <div class="image-manager-actions">
          <a class="btn btn-sm btn-secondary" href="<?= rtrim(SITE_URL, '/') ?>/admin/images/<?= (int)$img['id'] ?>/crop"><?= e(__('admin.product_images.crop')) ?></a>
          <?php /* Only offer "set as primary" on images that AREN'T already the primary one - the current primary image doesn't need a button to become what it already is. */ ?>
          <?php if (!$img['is_primary']): ?>
            <form method="post" action="<?= e($base) ?>" style="display:inline;">
              <?= csrfField() ?>
              <input type="hidden" name="action" value="set_primary">
              <input type="hidden" name="image_id" value="<?= (int)$img['id'] ?>">
              <button class="btn btn-sm btn-secondary" type="submit"><?= e(__('admin.product_images.set_primary')) ?></button>
            </form>
          <?php endif; ?>
          <form method="post" action="<?= e($base) ?>" style="display:inline;" data-confirm="<?= e(__('admin.product_images.confirm_delete')) ?>">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="image_id" value="<?= (int)$img['id'] ?>">
            <button class="btn btn-sm btn-danger" type="submit"><?= e(__('common.delete')) ?></button>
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
  .image-manager-fields input[type="text"] { width: 100%; padding: 6px 8px; border: 1px solid var(--color-border); border-radius: 6px; }
  .image-manager-actions { display: flex; gap: 6px; flex-shrink: 0; }
  .drag-handle { cursor: grab; color: var(--color-muted); }
  @media (max-width: 800px) {
    .image-manager-row { flex-wrap: wrap; }
    .image-manager-fields { flex: 1 1 150px; min-width: 0; }
    .image-manager-actions { flex-wrap: wrap; }
  }
  .image-sortable-placeholder { border: 2px dashed var(--color-border); border-radius: 8px; height: 84px; margin-bottom: 8px; }
</style>

<script src="<?= rtrim(SITE_URL, '/') ?>/assets/vendor/jquery/jquery.min.js"></script>
<script src="<?= rtrim(SITE_URL, '/') ?>/assets/vendor/jquery-ui/jquery-ui.min.js"></script>
<script>
  // Same drag-and-drop-then-background-POST reordering pattern as the
  // admin menus page (see menus/index.php) - dropping an image into a new
  // position fires a silent POST with the new id order, no page reload,
  // no relation to the "action"-field forms above (this only reorders,
  // it doesn't upload/caption/delete anything).
  $(function () {
    $('#imageSortable').sortable({
      handle: '.drag-handle',
      placeholder: 'image-sortable-placeholder',
      update: function () {
        var ids = $(this).children('li').map(function () { return $(this).data('id'); }).get();
        $.post('<?= rtrim(SITE_URL, '/') ?>/admin/products/<?= (int)$productId ?>/images/reorder', {
          csrf_token: <?= json_encode(csrfToken(), JSON_HEX_TAG) ?>,
          product_id: <?= (int)$productId ?>,
          ids: ids
        });
      }
    });
  });
</script>
