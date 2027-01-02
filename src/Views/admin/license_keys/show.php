<?php
/**
 * Admin -> License Keys -> one product. Rendered by Controllers\Admin\LicenseKeyAdminController.
 *
 * @var array<string, mixed> $product Row from the products table
 * @var array<int, array<string, mixed>> $keys From Services\LicenseKeys::ofProduct()
 * @var array<int, string> $waiting Orders that still lack a key, id => number
 * @var string $pageTitle Title of the page, also read by the header
 */
$base = rtrim(SITE_URL, '/') . '/admin/';
?>
<div class="page-header"><h1><?= e($pageTitle) ?></h1>
  <a class="btn btn-secondary" href="<?= $base ?>products/<?= (int)$product['id'] ?>/edit">&larr; <?= e(__('admin.product_images.back_to_product')) ?></a></div>
<?php if ($waiting): ?><div class="flash flash-error"><?= e(__('admin.license_keys.orders_waiting')) ?>
  <?php foreach (array_slice($waiting, 0, 50, true) as $orderId => $number): ?><a href="<?= rtrim(SITE_URL, '/') ?>/admin/orders/<?= (int)$orderId ?>"><?= e($number) ?></a> <?php endforeach; ?></div><?php endif; ?>
<p><?= e(withColon(__('admin.license_keys.mode'))) ?> <strong><?= e(__('admin.license_keys.mode_' . $product['license_mode'])) ?></strong></p>

<?php if (!in_array($product['license_mode'], ['manual', 'generated'], true)): ?>
<div class="card">
  <h2 style="margin-top:0;"><?= e(__('admin.license_keys.add')) ?></h2>
  <form method="post" action="<?= $base ?>license-keys/<?= (int)$product['id'] ?>">
    <?= csrfField() ?>
    <div class="form-group"><label for="license_keys"><?= e(__('admin.license_keys.one_per_line')) ?></label><textarea id="license_keys" name="license_keys" rows="6" required style="font-family:monospace;"></textarea></div>
    <button class="btn" type="submit"><?= e(__('admin.license_keys.add')) ?></button>
  </form>
</div>
<?php endif; ?>

<div class="table-scroll"><table class="data-table" aria-label="<?= e($pageTitle) ?>">
  <thead><tr><th scope="col"><?= e(__('license.key')) ?></th><th scope="col"><?= e(__('common.date')) ?></th><th scope="col"><?= e(__('admin.license_keys.order')) ?></th><th scope="col"><?= srOnly(__('a11y.actions')) ?></th></tr></thead>
  <tbody>
  <?php foreach ($keys as $key): ?>
    <tr>
      <td><code><?= e($key['license_key']) ?></code></td>
      <td><?= e(formatLocalDate($key['assigned_at'] ?? $key['created_at'], true)) ?></td>
      <td><?php if ($key['order_id']): ?><a href="<?= $base ?>orders/<?= (int)$key['order_id'] ?>"><?= e($key['order_number']) ?></a><?php else: ?><?= e(__($key['assigned_at'] ? 'admin.license_keys.used' : 'admin.license_keys.free')) ?><?php endif; ?></td>
      <td><?php if (!$key['assigned_at']): ?><form method="post" action="<?= $base ?>license-keys/<?= (int)$product['id'] ?>" data-confirm="<?= e(__('admin.license_keys.confirm_delete')) ?>"><?= csrfField() ?><input type="hidden" name="delete_id" value="<?= (int)$key['id'] ?>"><button class="btn btn-sm btn-danger" type="submit"><?= e(__('common.delete')) ?><?= srOnly($key['license_key']) ?></button></form><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$keys): ?><tr><td colspan="4"><?= e(__('admin.license_keys.none')) ?></td></tr><?php endif; ?>
  </tbody>
</table></div>
