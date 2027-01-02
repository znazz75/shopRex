<?php
/**
 * @var string[]   $errors
 * @var array<string, mixed>|null $edit Coupon being changed, null for a new one.
 * @var array<int, array<string, mixed>> $coupons Rows of coupons plus uses.
 * @var string $pageTitle Title of the page, also read by the header
 */
use ShopRex\Services\Coupons;

$base = rtrim(SITE_URL, '/') . '/admin/coupons';
$number = fn ($value) => $value === null || $value === '' ? '' : (is_numeric($value) ? (string)(float)$value : $value);
?>
<div class="page-header"><h1><?= e(__('admin.coupons')) ?></h1></div>
<?= errorList($errors) ?>

<div class="card">
  <h2 style="margin-top:0;"><?= e(__(!empty($edit['id']) ? 'admin.coupons.edit' : 'admin.coupons.add')) ?></h2>
  <form method="post" action="<?= $base ?>">
    <?= csrfField() . seenField('coupon', $edit['id'] ?? null) ?>
    <input type="hidden" name="id" value="<?= e((string)($edit['id'] ?? '')) ?>">
    <div class="form-grid">
      <div class="form-group"><label for="code"><?= e(__('coupon.code')) ?></label><input type="text" id="code" name="code" required maxlength="40" value="<?= e($edit['code'] ?? '') ?>"></div>
      <div class="form-group"><label for="type"><?= e(__('admin.coupons.type')) ?></label>
        <select id="type" name="type"><?php foreach (Coupons::TYPES as $type): ?><option value="<?= $type ?>"<?= ($edit['type'] ?? 'percent') === $type ? ' selected' : '' ?>><?= e(__('admin.coupons.type_' . $type)) ?></option><?php endforeach; ?></select></div>
      <div class="form-group"><label for="value"><?= e(__('admin.coupons.value')) ?></label><input type="number" step="0.01" min="0" id="value" name="value" value="<?= e($number($edit['value'] ?? '')) ?>"></div>
      <div class="form-group"><label for="min_order_value"><?= e(__('admin.coupons.min_order')) ?></label><input type="number" step="0.01" min="0" id="min_order_value" name="min_order_value" value="<?= e($number($edit['min_order_value'] ?? '')) ?>"></div>
      <div class="form-group"><label for="starts_at"><?= e(__('admin.coupons.starts')) ?></label><input type="date" id="starts_at" name="starts_at" value="<?= e($edit['starts_at'] ?? '') ?>"></div>
      <div class="form-group"><label for="ends_at"><?= e(__('admin.coupons.ends')) ?></label><input type="date" id="ends_at" name="ends_at" value="<?= e($edit['ends_at'] ?? '') ?>"></div>
      <div class="form-group"><label for="max_uses"><?= e(__('admin.coupons.max_uses')) ?></label><input type="number" min="1" id="max_uses" name="max_uses" value="<?= e((string)($edit['max_uses'] ?? '')) ?>"></div>
    </div>
    <div class="form-group"><label><input type="checkbox" name="once_per_customer" value="1" style="width:auto;"<?= !empty($edit['once_per_customer']) ? ' checked' : '' ?>> <?= e(__('admin.coupons.once')) ?></label></div>
    <div class="form-group"><label><input type="checkbox" name="is_active" value="1" style="width:auto;"<?= $edit === null || !empty($edit['is_active']) ? ' checked' : '' ?>> <?= e(__('admin.coupons.active')) ?></label></div>
    <p style="color:var(--color-muted);font-size:0.8125rem;"><?= e(__('admin.coupons.hint')) ?></p>
    <button class="btn" type="submit"><?= e(__('common.save')) ?></button>
    <?php if (!empty($edit['id'])): ?><a class="btn btn-secondary" href="<?= $base ?>"><?= e(__('common.cancel')) ?></a><?php endif; ?>
  </form>
</div>

<div class="table-scroll"><table class="data-table" aria-label="<?= e($pageTitle) ?>">
  <thead><tr><th scope="col"><?= e(__('coupon.code')) ?></th><th scope="col"><?= e(__('admin.coupons.value')) ?></th><th scope="col"><?= e(__('admin.coupons.valid')) ?></th><th scope="col"><?= e(__('admin.coupons.uses')) ?></th><th scope="col"><?= e(__('common.status')) ?></th><th scope="col"><?= srOnly(__('a11y.actions')) ?></th></tr></thead>
  <tbody>
  <?php foreach ($coupons as $c): ?>
    <tr>
      <td><strong><?= e($c['code']) ?></strong></td>
      <td><?= e(Coupons::describe($c)) ?><?php if ($c['min_order_value'] !== null): ?><br><small><?= e(__('admin.coupons.from', ['amount' => formatPrice((float)$c['min_order_value'])])) ?></small><?php endif; ?></td>
      <td><?= $c['starts_at'] ? e(formatLocalDate($c['starts_at'])) : '' ?> – <?= $c['ends_at'] ? e(formatLocalDate($c['ends_at'])) : '' ?></td>
      <td><?= (int)$c['uses'] ?><?= $c['max_uses'] !== null ? ' / ' . (int)$c['max_uses'] : '' ?></td>
      <td><span class="badge badge-<?= $c['is_active'] ? 'completed' : 'cancelled' ?>"><?= e(__($c['is_active'] ? 'admin.coupons.on' : 'admin.coupons.off')) ?></span></td>
      <td>
        <a class="btn btn-sm btn-secondary" href="<?= $base ?>?edit=<?= (int)$c['id'] ?>"><?= e(__('common.edit')) ?><?= srOnly($c['code']) ?></a>
        <form method="post" action="<?= $base ?>" style="display:inline;" data-confirm="<?= e(__('admin.coupons.confirm_delete', ['code' => $c['code']])) ?>">
          <?= csrfField() ?><input type="hidden" name="delete_id" value="<?= (int)$c['id'] ?>"><button class="btn btn-sm btn-danger" type="submit"><?= e(__('common.delete')) ?><?= srOnly($c['code']) ?></button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$coupons): ?><tr><td colspan="6"><?= e(__('admin.coupons.none')) ?></td></tr><?php endif; ?>
  </tbody>
</table></div>
