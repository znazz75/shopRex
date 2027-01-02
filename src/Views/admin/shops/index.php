<?php
/**
 * Admin -> Shops: every shop with its address, and the form to add or change one.
 *
 * @var array<int, array<string, mixed>> $shops  Rows of the table shops by id, the main shop first
 * @var array<int, array{products: int, customers: int, orders: int, may_delete: bool}> $counts What each shop has, by its id
 * @var array<string, mixed>  $edit   Values for the form, [] for a new shop
 * @var array<string, string> $errors Messages by field
 * @var string $pageTitle Title of the page, also read by the header
 */
$base = adminUrl() . '/admin/shops';
$isNew = empty($edit['id']);
?>
<div class="page-header"><h1><?= e(__('admin.shops')) ?></h1></div>
<p><?= e(__('admin.shops.intro')) ?></p>
<?= errorList($errors) ?>

<div class="table-scroll"><table class="data-table" aria-label="<?= e($pageTitle) ?>">
  <thead><tr><th scope="col"><?= e(__('admin.products.name')) ?></th><th scope="col"><?= e(__('admin.shops.url')) ?></th><th scope="col"><?= e(__('admin.products')) ?></th><th scope="col"><?= e(__('admin.customers')) ?></th><th scope="col"><?= e(__('admin.orders')) ?></th><th scope="col"><?= srOnly(__('a11y.actions')) ?></th></tr></thead>
  <tbody>
  <?php foreach ($shops as $id => $shop): ?>
    <tr>
      <td><?= e($shop['name']) ?>
        <?php if ($shop['is_main']): ?> <span class="badge badge-completed"><?= e(__('admin.shops.main')) ?></span><?php endif; ?>
        <?php if (!$shop['is_active']): ?> <span class="badge badge-cancelled"><?= e(__('admin.shops.off')) ?></span><?php endif; ?></td>
      <td><a href="<?= e($shop['url']) ?>/" target="_blank"><?= e($shop['url']) ?><?= newWindowHint() ?></a></td>
      <td><?= (int)$counts[$id]['products'] ?></td>
      <td><?= (int)$counts[$id]['customers'] ?></td>
      <td><?= (int)$counts[$id]['orders'] ?></td>
      <td>
        <a class="btn btn-sm btn-secondary" href="<?= $base ?>?edit=<?= (int)$id ?>"><?= e(__('common.edit')) ?><?= srOnly($shop['name']) ?></a>
        <?php if ($counts[$id]['may_delete']): ?>
          <form method="post" action="<?= $base ?>" style="display:inline;" data-confirm="<?= e(__('admin.shops.confirm_delete', ['name' => $shop['name']])) ?>">
            <?= csrfField() ?>
            <input type="hidden" name="delete_id" value="<?= (int)$id ?>">
            <button class="btn btn-sm btn-danger" type="submit"><?= e(__('common.delete')) ?><?= srOnly($shop['name']) ?></button>
          </form>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>

<div class="card" style="margin-top:20px;">
  <h2 style="margin-top:0;"><?= e(__($isNew ? 'admin.shops.add' : 'admin.shops.edit')) ?></h2>
  <form method="post" action="<?= $base ?>">
    <?= csrfField() ?>
    <input type="hidden" name="id" value="<?= e($edit['id'] ?? '') ?>">
    <div class="form-grid">
      <div class="form-group">
        <label for="name"><?= e(__('admin.products.name')) ?></label>
        <input type="text" id="name" name="name" maxlength="100" required value="<?= e($edit['name'] ?? '') ?>">
        <small style="color:var(--color-muted);"><?= e(__('admin.shops.name_hint')) ?></small>
      </div>
      <div class="form-group">
        <label for="url"><?= e(__('admin.shops.url')) ?></label>
        <input type="text" id="url" name="url" maxlength="190" required value="<?= e($edit['url'] ?? '') ?>" aria-describedby="urlHint">
        <small id="urlHint" style="color:var(--color-muted);"><?= e(__('admin.shops.url_hint')) ?></small>
      </div>
    </div>
    <?php if ($isNew): ?>
      <div class="form-group">
        <label for="copy_from"><?= e(__('admin.shops.copy_from')) ?></label>
        <select id="copy_from" name="copy_from">
          <?php foreach ($shops as $id => $shop): ?><option value="<?= (int)$id ?>"><?= e($shop['name']) ?></option><?php endforeach; ?>
        </select>
        <small style="color:var(--color-muted);"><?= e(__('admin.shops.copy_hint')) ?></small>
      </div>
      <div class="form-group"><label><input type="checkbox" name="with_range" value="1" style="width:auto;" checked> <?= e(__('admin.shops.with_range')) ?></label></div>
    <?php elseif ($edit['is_main']): ?>
      <p><small><?= e(__('admin.shops.main_hint')) ?></small></p>
      <input type="hidden" name="is_active" value="1">
    <?php else: ?>
      <div class="form-group"><label><input type="checkbox" name="is_active" value="1" style="width:auto;"<?= $edit['is_active'] ? ' checked' : '' ?>> <?= e(__('admin.shops.active')) ?></label></div>
      <div class="form-group">
        <label><input type="checkbox" name="is_main" value="1" style="width:auto;"> <?= e(__('admin.shops.make_main')) ?></label>
        <small style="color:var(--color-muted);"><?= e(__('admin.shops.main_hint')) ?></small>
      </div>
    <?php endif; ?>
    <button class="btn" type="submit"><?= e(__('common.save')) ?></button>
    <?php if (!$isNew): ?><a class="btn btn-secondary" href="<?= $base ?>"><?= e(__('common.cancel')) ?></a><?php endif; ?>
  </form>
</div>
