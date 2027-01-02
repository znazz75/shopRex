<?php
/**
 * Admin -> Customer Groups. Rendered by Controllers\Admin\CustomerGroupAdminController.
 *
 * @var string[] $errors Messages to show
 * @var array<string, mixed>|null $edit Group being changed, null for a new one
 * @var array<int, array<string, mixed>> $groups Rows of customer_groups plus the number of customers
 * @var string $pageTitle Title of the page, also read by the header
 */
$base = rtrim(SITE_URL, '/') . '/admin/customer-groups';
$number = fn ($value) => $value === null || $value === '' ? '' : (is_numeric($value) ? (string)(float)$value : $value);
$muted = 'style="color:var(--color-muted);display:block;"';
?>
<div class="page-header"><h1><?= e($pageTitle) ?></h1></div>
<?= errorList($errors) ?>

<div class="card">
  <h2 style="margin-top:0;"><?= e(__(!empty($edit['id']) ? 'admin.customer_groups.edit' : 'admin.customer_groups.add')) ?></h2>
  <form method="post" action="<?= $base ?>">
    <?= csrfField() . seenField('customer_group', $edit['id'] ?? null) ?>
    <input type="hidden" name="id" value="<?= e((string)($edit['id'] ?? '')) ?>">
    <div class="form-grid">
      <div class="form-group"><label for="name"><?= e(__('admin.customer_groups.name')) ?></label><input type="text" id="name" name="name" required maxlength="100" value="<?= e($edit['name'] ?? '') ?>"></div>
      <div class="form-group"><label for="discount_percent"><?= e(__('admin.customer_groups.discount')) ?></label><input type="number" step="0.01" min="0" max="100" id="discount_percent" name="discount_percent" value="<?= e($number($edit['discount_percent'] ?? '')) ?>">
        <small <?= $muted ?>><?= e(__('admin.customer_groups.discount_hint')) ?></small></div>
      <div class="form-group"><label for="min_order_value"><?= e(__('admin.customer_groups.min_order')) ?></label><input type="number" step="0.01" min="0" id="min_order_value" name="min_order_value" value="<?= e($number($edit['min_order_value'] ?? '')) ?>">
        <small <?= $muted ?>><?= e(__('admin.customer_groups.min_order_hint')) ?></small></div>
    </div>
    <div class="form-group"><label><input type="checkbox" name="shows_net" value="1" style="width:auto;"<?= !empty($edit['shows_net']) ? ' checked' : '' ?>> <?= e(__('admin.customer_groups.shows_net')) ?></label>
      <small <?= $muted ?>><?= e(__('admin.customer_groups.shows_net_hint')) ?></small></div>
    <button class="btn" type="submit"><?= e(__('common.save')) ?></button>
    <?php if (!empty($edit['id'])): ?><a class="btn btn-secondary" href="<?= $base ?>"><?= e(__('common.cancel')) ?></a><?php endif; ?>
  </form>
</div>

<div class="table-scroll"><table class="data-table" aria-label="<?= e($pageTitle) ?>">
  <thead><tr><th scope="col"><?= e(__('admin.customer_groups.name')) ?></th><th scope="col"><?= e(__('admin.customer_groups.discount')) ?></th><th scope="col"><?= e(__('admin.customer_groups.shows_net')) ?></th><th scope="col"><?= e(__('admin.customer_groups.min_order')) ?></th><th scope="col"><?= e(__('admin.customers')) ?></th><th scope="col"><?= srOnly(__('a11y.actions')) ?></th></tr></thead>
  <tbody>
  <?php foreach ($groups as $group): ?>
    <tr>
      <td><strong><?= e($group['name']) ?></strong></td>
      <td><?= e(formatPercent((float)$group['discount_percent'])) ?></td>
      <td><?= e(__($group['shows_net'] ? 'common.yes' : 'common.no')) ?></td>
      <td><?= $group['min_order_value'] !== null ? formatPrice((float)$group['min_order_value'], '') : '&mdash;' ?></td>
      <td><?= (int)$group['customers'] ?></td>
      <td>
        <a class="btn btn-sm btn-secondary" href="<?= $base ?>?edit=<?= (int)$group['id'] ?>"><?= e(__('common.edit')) ?><?= srOnly($group['name']) ?></a>
        <form method="post" action="<?= $base ?>" style="display:inline;" data-confirm="<?= e(__('admin.customer_groups.confirm_delete', ['name' => $group['name']])) ?>">
          <?= csrfField() ?><input type="hidden" name="delete_id" value="<?= (int)$group['id'] ?>"><button class="btn btn-sm btn-danger" type="submit"><?= e(__('common.delete')) ?><?= srOnly($group['name']) ?></button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$groups): ?><tr><td colspan="6"><?= e(__('admin.customer_groups.none')) ?></td></tr><?php endif; ?>
  </tbody>
</table></div>
