<?php
/**
 * Admin -> Orders: the order list/search page (linked from the dashboard's
 * "recent orders" and from Finance's test-orders banner too, both via the
 * ?status=/?type= query params this page's own filter form also writes).
 *
 * @var array<int, array<string, mixed>> $orders The (already filtered) order rows to display - customer_email, status, payment_status, total, is_test_order, etc.
 * @var string[] $statuses Every possible order status value (e.g. 'pending', 'processing', 'completed'), for the status filter dropdown - looked up via 'admin.orders.status_'.$s translation keys.
 * @var string $statusFilter Which status is currently filtered to ('' = all statuses).
 * @var string $typeFilter Which order "type" is currently filtered to: 'all', 'real' (excludes test orders), or 'test' (test orders only) - see claude_architecture.md's "Test accounts" section for what a test order is.
 * @var string $pageTitle Title of the page, also read by the header
 */
?>
<div class="page-header">
  <h1><?= e(__('admin.orders')) ?></h1>
  <?php if ($canEdit = adminCan(currentAdmin(), 'orders')): ?><span style="display:flex;gap:8px;flex-wrap:wrap;"><a class="btn btn-secondary" href="<?= rtrim(SITE_URL, '/') ?>/admin/orders/export?<?= e(http_build_query(['status' => $statusFilter, 'type' => $typeFilter])) ?>"><?= e(__('admin.export')) ?></a> <a class="btn" href="<?= rtrim(SITE_URL, '/') ?>/admin/orders/create"><?= e(__('admin.orders.create.title')) ?></a></span><?php endif; ?>
</div>

<?php /* Nothing is sent before "Apply": with the keyboard, every step through a list is a change already. */ ?>
<form class="toolbar" method="get">
  <select name="status" aria-label="<?= e(__('common.status')) ?>">
    <option value=""><?= e(__('admin.orders.all_statuses')) ?></option>
    <?php foreach ($statuses as $s): ?>
      <option value="<?= $s ?>" <?= $statusFilter === $s ? 'selected' : '' ?>><?= e(__('admin.orders.status_' . $s)) ?></option>
    <?php endforeach; ?>
  </select>
  <select name="type" aria-label="<?= e(__('admin.orders.type_label')) ?>">
    <option value="all" <?= $typeFilter === 'all' ? 'selected' : '' ?>><?= e(__('admin.orders.all_orders')) ?></option>
    <option value="real" <?= $typeFilter === 'real' ? 'selected' : '' ?>><?= e(__('admin.orders.real_only')) ?></option>
    <option value="test" <?= $typeFilter === 'test' ? 'selected' : '' ?>><?= e(__('admin.orders.test_only')) ?></option>
  </select>
  <button class="btn btn-secondary" type="submit"><?= e(__('common.apply')) ?></button>
</form>

<?php if ($canEdit): // one action for all ticked orders ?>
<form method="post" action="<?= rtrim(SITE_URL, '/') ?>/admin/orders/bulk">
  <?= csrfField() ?>
  <input type="hidden" name="status" value="<?= e($statusFilter) ?>"><input type="hidden" name="type" value="<?= e($typeFilter) ?>">
  <div class="toolbar">
    <select name="action" aria-label="<?= e(__('admin.bulk.action')) ?>" required>
      <option value=""><?= e(__('admin.bulk.action')) ?></option>
      <?php foreach (['processing', 'shipped', 'completed'] as $s): ?><option value="<?= $s ?>"><?= e(__('admin.bulk.set', ['status' => __('admin.orders.status_' . $s)])) ?></option><?php endforeach; ?>
      <option value="delivery"><?= e(__('admin.bulk.delivery')) ?></option>
      <option value="packing"><?= e(__('admin.bulk.packing')) ?></option>
    </select>
    <label><input type="checkbox" name="notify_customer" value="1" style="width:auto;"> <?= e(__('admin.bulk.notify')) ?></label>
    <button class="btn btn-secondary" type="submit"><?= e(__('admin.bulk.run')) ?></button>
  </div>
<?php endif; ?>
<div class="table-scroll"><table class="data-table" aria-label="<?= e($pageTitle) ?>">
  <thead><tr><?php if ($canEdit): ?><td><input type="checkbox" style="width:auto;" aria-label="<?= e(__('admin.bulk.all')) ?>" onclick="document.querySelectorAll('input[name=&quot;ids[]&quot;]').forEach(function (b) { b.checked = this.checked; }, this)"></td><?php endif; ?><th scope="col"><?= e(__('admin.dashboard.order_number')) ?></th><th scope="col"><?= e(__('admin.dashboard.customer')) ?></th><th scope="col"><?= e(__('admin.orders.payment_method')) ?></th><th scope="col"><?= e(__('common.status')) ?></th><th scope="col"><?= e(__('order.payment')) ?></th><th scope="col"><?= e(__('common.total')) ?></th><th scope="col"><?= e(__('common.date')) ?></th></tr></thead>
  <tbody>
  <?php foreach ($orders as $order): ?>
    <tr>
      <?php if ($canEdit): ?><td><input type="checkbox" name="ids[]" value="<?= (int)$order['id'] ?>" style="width:auto;" aria-label="<?= e($order['order_number']) ?>"></td><?php endif; ?>
      <td>
        <a href="<?= rtrim(SITE_URL, '/') ?>/admin/orders/<?= (int)$order['id'] ?>"><?= e($order['order_number']) ?></a>
        <?php /* Visual flag for test orders, same badge as the dashboard's recent-orders table - only relevant when $typeFilter is 'all' or 'test' (real-only filtering means this will never actually trigger). */ ?>
        <?php if ($order['is_test_order']): ?> <span class="badge badge-pending"><?= e(__('admin.dashboard.test_badge')) ?></span><?php endif; ?>
      </td>
      <td><?= e($order['customer_email']) ?></td>
      <?php /* Same raw-code-to-friendly-label formatting as Finance's payment-method table: "bank_transfer" -> "Bank Transfer". */ ?>
      <td><?= e(codeLabel($order['payment_method'])) ?></td>
      <td><span class="badge badge-<?= e($order['status']) ?>"><?= e(codeLabel($order['status'])) ?></span></td>
      <td><span class="badge badge-<?= e($order['payment_status']) ?>"><?= e(codeLabel($order['payment_status'])) ?></span></td>
      <td><?= formatPrice((float)$order['total'], $order['currency']) ?></td>
      <td><?= e(formatLocalDate($order['created_at'], true)) ?></td>
    </tr>
  <?php endforeach; ?>
  <?php /* Empty-state row when no orders match the current filters (or there are simply no orders yet). */ ?>
  <?php if (empty($orders)): ?><tr><td colspan="8"><?= e(__('admin.orders.none_found')) ?></td></tr><?php endif; ?>
  </tbody>
</table></div>
<?php if ($canEdit): ?></form><?php endif; ?>
