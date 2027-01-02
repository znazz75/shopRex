<?php
/**
 * Admin -> Dashboard (the landing page after login). Shows a grid of
 * summary stat cards plus two small tables (recent orders, low-stock
 * products). Financial/order figures below are only ever computed for
 * real (non-test) orders - see claude_architecture.md's "Test accounts" section: any
 * order placed by an `is_test_account` customer is tagged
 * `is_test_order = 1` and excluded from every financial figure, including
 * these dashboard numbers.
 *
 * @var bool  $isSuperAdmin True for the 'super_admin' role, false for
 *                             'manager'. Gates the money/order stats and the
 *                             recent-orders table below, since 'finance' is
 *                             a capability managers don't have (see
 *                             claude_architecture.md's Core\Auth\AdminAuth section) -
 *                             a manager only ever sees the
 *                             products/low-stock cards.
 * @var int   $productCount Total number of products in the catalog.
 * @var int   $lowStockCount Count of products at/below their stock threshold.
 * @var array<int, array<string, mixed>> $lowStock The actual low-stock product rows (id, name, sku, stock_quantity, stock_threshold), for the table below.
 * @var float $revenueToday Sum of today's real (non-test) order totals.
 * @var float $revenueMonth Sum of this calendar month's real order totals.
 * @var int   $orderCount Total count of real orders.
 * @var int   $pendingOrders Count of real orders still awaiting fulfillment.
 * @var int   $customerCount Total registered customers.
 * @var int   $testOrderCount How many test orders exist (only surfaced as an FYI card - never mixed into the revenue/order figures above).
 * @var array<int, array<string, mixed>> $recentOrders The most recent handful of real orders, for the table below.
 * @var int $failedEmails Number of emails that could not be sent
 * @var array<int, array<string, mixed>> $paymentProblems Orders whose payment somebody has to look at
 * @var int $waitingMails Number of emails in the queue (Services\MailQueue)
 * @var array<string, int> $waiting What waits for an answer: kind => number
 */
?>
<div class="page-header"><h1><?= e(__('admin.dashboard')) ?></h1></div>
<?php foreach ($paymentProblems as $problem): ?>
  <div class="flash flash-error"><a href="<?= rtrim(SITE_URL, '/') ?>/admin/orders/<?= (int)$problem['id'] ?>"><?= e($problem['order_number']) ?></a>: <?= e(__('admin.payment_problem.' . $problem['payment_problem'])) ?></div>
<?php endforeach; ?>
<?php if ($failedEmails && adminCan(currentAdmin(), 'settings')): ?>
  <div class="flash flash-error"><?= e(__('admin.dashboard.failed_emails', ['n' => $failedEmails])) ?> <a href="<?= rtrim(SITE_URL, '/') ?>/admin/settings#email"><?= e(__('admin.dashboard.failed_emails_settings')) ?></a></div>
<?php endif; ?>
<?php if ($waitingMails): ?>
  <div class="flash flash-info"><?= e(__('admin.mail_queue.waiting', ['n' => $waitingMails])) ?>
    <form method="post" action="<?= rtrim(SITE_URL, '/') ?>/admin/mail-queue" style="display:inline;"><?= csrfField() ?><button class="btn btn-sm" type="submit"><?= e(__('admin.mail_queue.send')) ?></button></form></div>
<?php endif; ?>

<div class="stat-grid">
  <?php /* Money and order-volume figures are hidden from 'manager' accounts entirely - they only see product/stock cards below. */ ?>
  <?php if ($isSuperAdmin): ?>
    <div class="stat-card"><div class="label"><?= e(__('admin.dashboard.revenue_today')) ?></div><div class="value"><?= formatPrice($revenueToday) ?></div></div>
    <div class="stat-card"><div class="label"><?= e(__('admin.dashboard.revenue_month')) ?></div><div class="value"><?= formatPrice($revenueMonth) ?></div></div>
    <div class="stat-card"><div class="label"><?= e(__('admin.dashboard.total_orders')) ?></div><div class="value"><?= $orderCount ?></div></div>
    <div class="stat-card"><div class="label"><?= e(__('admin.dashboard.pending_orders')) ?></div><div class="value"><?= $pendingOrders ?></div></div>
    <div class="stat-card"><div class="label"><?= e(__('admin.customers')) ?></div><div class="value"><?= $customerCount ?></div></div>
  <?php endif; ?>
  <div class="stat-card"><div class="label"><?= e(__('admin.products')) ?></div><div class="value"><?= $productCount ?></div></div>
  <div class="stat-card"><div class="label"><?= e(__('admin.dashboard.low_stock_items')) ?></div><div class="value"><?= $lowStockCount ?></div></div>
  <?php foreach ($waiting as $section => $count): ?>
    <a class="stat-card" style="color:inherit;text-decoration:none;" href="<?= rtrim(SITE_URL, '/') ?>/admin/<?= str_replace('_', '-', $section) ?>"><div class="label"><?= e(__('admin.dashboard.open', ['what' => __('admin.' . $section)])) ?></div><div class="value"><?= $count ?></div></a>
  <?php endforeach; ?>
  <?php /* Only shown when there actually are test orders, and only to super admins - it's just an informational count, not a figure meant to be acted on. */ ?>
  <?php if ($isSuperAdmin && $testOrderCount > 0): ?>
    <div class="stat-card"><div class="label"><?= e(__('admin.dashboard.test_orders')) ?></div><div class="value"><?= $testOrderCount ?></div></div>
  <?php endif; ?>
</div>

<?php /* Recent-orders table: super admin only, same reasoning as the stat cards above. */ ?>
<?php if ($isSuperAdmin): ?>
<div class="card">
  <h2 style="margin-top:0;"><?= e(__('admin.dashboard.recent_orders')) ?></h2>
  <div class="table-scroll"><table class="data-table" aria-label="<?= e(__('admin.dashboard.recent_orders')) ?>">
    <thead><tr><th scope="col"><?= e(__('admin.dashboard.order_number')) ?></th><th scope="col"><?= e(__('admin.dashboard.customer')) ?></th><th scope="col"><?= e(__('common.status')) ?></th><th scope="col"><?= e(__('order.payment')) ?></th><th scope="col"><?= e(__('common.total')) ?></th><th scope="col"><?= e(__('common.date')) ?></th></tr></thead>
    <tbody>
    <?php foreach ($recentOrders as $order): ?>
      <tr>
        <td>
          <a href="<?= rtrim(SITE_URL, '/') ?>/admin/orders/<?= (int)$order['id'] ?>"><?= e($order['order_number']) ?></a>
          <?php /* Belt-and-suspenders label: $recentOrders is expected to already exclude test orders, but this badge would still flag one if it ever slipped through. */ ?>
          <?php if ($order['is_test_order']): ?> <span class="badge badge-pending"><?= e(__('admin.dashboard.test_badge')) ?></span><?php endif; ?>
        </td>
        <td><?= e($order['customer_email']) ?></td>
        <td><span class="badge badge-<?= e($order['status']) ?>"><?= e(codeLabel($order['status'])) ?></span></td>
        <td><span class="badge badge-<?= e($order['payment_status']) ?>"><?= e(codeLabel($order['payment_status'])) ?></span></td>
        <td><?= formatPrice((float)$order['total'], $order['currency']) ?></td>
        <td><?= e(formatLocalDate($order['created_at'], true)) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php /* Friendly empty-state row instead of a blank table when there are no orders yet. */ ?>
    <?php if (empty($recentOrders)): ?><tr><td colspan="6"><?= e(__('admin.dashboard.no_orders_yet')) ?></td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>
<?php endif; ?>

<div class="card">
  <h2 style="margin-top:0;"><?= e(__('admin.dashboard.low_stock_alerts')) ?></h2>
  <div class="table-scroll"><table class="data-table" aria-label="<?= e(__('admin.dashboard.low_stock_alerts')) ?>">
    <thead><tr><th scope="col"><?= e(__('admin.product')) ?></th><th scope="col"><?= e(__('admin.dashboard.sku')) ?></th><th scope="col"><?= e(__('admin.dashboard.stock')) ?></th><th scope="col"><?= e(__('admin.dashboard.threshold')) ?></th></tr></thead>
    <tbody>
    <?php foreach ($lowStock as $p): ?>
      <tr>
        <td><?php if (adminCan(currentAdmin(), 'products')): ?><a href="<?= rtrim(SITE_URL, '/') ?>/admin/products/<?= (int)$p['id'] ?>/edit"><?= e($p['name']) ?></a><?php else: ?><?= e($p['name']) ?><?php endif; ?></td>
        <td><?= e($p['sku']) ?></td>
        <td><span class="badge badge-low"><?= (int)$p['stock_quantity'] ?></span></td>
        <td><?= (int)$p['stock_threshold'] ?></td>
      </tr>
    <?php endforeach; ?>
    <?php /* Empty-state row shown when nothing is low on stock. */ ?>
    <?php if (empty($lowStock)): ?><tr><td colspan="4"><?= e(__('admin.dashboard.well_stocked')) ?></td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>
