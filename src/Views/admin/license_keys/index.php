<?php
/**
 * Admin -> License Keys. Rendered by Controllers\Admin\LicenseKeyAdminController.
 *
 * @var array<int, array<string, mixed>> $products From Services\LicenseKeys::products()
 * @var array<int, string> $waiting Orders that still lack a key, id => number
 * @var string $pageTitle Title of the page, also read by the header
 */
$base = rtrim(SITE_URL, '/') . '/admin/license-keys/';
?>
<div class="page-header"><h1><?= e($pageTitle) ?></h1></div>
<?php if ($waiting): ?><div class="flash flash-error"><?= e(__('admin.license_keys.orders_waiting')) ?>
  <?php foreach (array_slice($waiting, 0, 50, true) as $orderId => $number): ?><a href="<?= rtrim(SITE_URL, '/') ?>/admin/orders/<?= (int)$orderId ?>"><?= e($number) ?></a> <?php endforeach; ?></div><?php endif; ?>
<p style="color:var(--color-muted);"><?= e(__('admin.license_keys.hint')) ?></p>
<div class="table-scroll"><table class="data-table" aria-label="<?= e($pageTitle) ?>">
  <thead><tr><th scope="col"><?= e(__('admin.product')) ?></th><th scope="col"><?= e(__('admin.license_keys.mode')) ?></th><th scope="col"><?= e(__('admin.license_keys.free')) ?></th><th scope="col"><?= e(__('admin.license_keys.assigned')) ?></th></tr></thead>
  <tbody>
  <?php foreach ($products as $product): ?>
    <tr>
      <td><a href="<?= $base . (int)$product['id'] ?>"><?= e($product['name']) ?></a> <small>(<?= e($product['sku']) ?>)</small></td>
      <td><?= e(__('admin.license_keys.mode_' . $product['license_mode'])) ?></td>
      <td><?= in_array($product['license_mode'], ['manual', 'generated'], true) ? '&mdash;' : (int)$product['free'] ?></td>
      <td><?= (int)$product['assigned'] ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$products): ?><tr><td colspan="4"><?= e(__('admin.license_keys.no_products')) ?></td></tr><?php endif; ?>
  </tbody>
</table></div>
