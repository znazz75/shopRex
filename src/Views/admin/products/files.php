<?php
/**
 * The files of a digital product (Controllers\Admin\ProductFileController).
 *
 * @var array<string, mixed> $product
 * @var array<int, array<string, mixed>> $files product_files rows with "downloads"
 * @var string[] $incoming Files waiting in storage/incoming/
 * @var int      $uploadLimit In bytes
 * @var string $pageTitle Title of the page, also read by the header
 */
$base = rtrim(SITE_URL, '/') . '/admin/products/' . (int)$product['id'];
// Upload field, or a file that is already on the server
$source = function (string $id) use ($incoming): void { ?>
  <div class="form-group"><label for="file<?= $id ?>"><?= e(__('admin.product_files.file')) ?></label><input type="file" id="file<?= $id ?>" name="file"></div>
  <?php if ($incoming): ?>
  <div class="form-group"><label for="incoming<?= $id ?>"><?= e(__('admin.product_files.incoming')) ?></label>
    <select id="incoming<?= $id ?>" name="incoming"><option value=""></option><?php foreach ($incoming as $name): ?><option><?= e($name) ?></option><?php endforeach; ?></select></div>
  <?php endif; ?>
<?php };
?>
<div class="page-header">
  <h1><?= e($pageTitle) ?></h1>
  <a class="btn btn-secondary" href="<?= e($base) ?>/edit">&larr; <?= e(__('admin.product_images.back_to_product')) ?></a>
</div>
<?php if (!$product['is_digital']): ?><div class="flash flash-info"><?= e(__('admin.product_files.not_digital')) ?></div><?php endif; ?>

<div class="card">
  <h2 style="margin-top:0;"><?= e(__('admin.product_files.add')) ?></h2>
  <form method="post" action="<?= e($base) ?>/files" enctype="multipart/form-data">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="upload">
    <div class="form-grid"><?php $source(''); ?></div>
    <p style="color:var(--color-muted);font-size:0.8125rem;"><?= e(__('admin.product_files.hint', ['size' => formatFileSize($uploadLimit)])) ?></p>
    <button class="btn" type="submit"><?= e(__('admin.product_files.add')) ?></button>
  </form>
</div>

<div class="card">
  <h2 style="margin-top:0;"><?= e(__('admin.product_files.heading')) ?></h2>
  <div class="table-scroll"><table class="data-table" aria-label="<?= e(__('admin.product_files.heading')) ?>">
    <thead><tr><th scope="col"><?= e(__('admin.product_files.file')) ?></th><th scope="col"><?= e(__('admin.product_files.size')) ?></th><th scope="col"><?= e(__('common.date')) ?></th><th scope="col"><?= e(__('admin.product_files.downloads')) ?></th><th scope="col"><?= srOnly(__('a11y.actions')) ?></th></tr></thead>
    <tbody>
    <?php foreach ($files as $file): ?>
      <tr>
        <td><?= e($file['file_name']) ?></td>
        <td><?= e(formatFileSize((int)$file['file_size'])) ?></td>
        <td><?= e(formatLocalDate($file['created_at'], true)) ?></td>
        <td><?= (int)$file['downloads'] ?></td>
        <td>
          <details style="display:inline-block;">
            <summary class="btn btn-sm btn-secondary"><?= e(__('admin.product_files.replace')) ?></summary>
            <form method="post" action="<?= e($base) ?>/files" enctype="multipart/form-data" style="margin-top:10px;">
              <?= csrfField() ?>
              <input type="hidden" name="action" value="upload"><input type="hidden" name="file_id" value="<?= (int)$file['id'] ?>">
              <p style="color:var(--color-muted);font-size:0.8125rem;"><?= e(__('admin.product_files.replace_hint')) ?></p>
              <?php $source((string)$file['id']); ?>
              <button class="btn btn-sm" type="submit"><?= e(__('admin.product_files.replace')) ?><?= srOnly($file['file_name']) ?></button>
            </form>
          </details>
          <form method="post" action="<?= e($base) ?>/files" style="display:inline;" data-confirm="<?= e(__('admin.product_files.confirm_delete')) ?>">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="delete"><input type="hidden" name="file_id" value="<?= (int)$file['id'] ?>">
            <button class="btn btn-sm btn-danger" type="submit"><?= e(__('common.delete')) ?><?= srOnly($file['file_name']) ?></button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$files): ?><tr><td colspan="5"><?= e(__('admin.product_files.none')) ?></td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>
