<?php
/**
 * Admin -> RMA Tickets: list of item-level warranty/defect claims (see
 * Models\RmaTicket and claude_architecture.md's "New legal/compliance domain" section -
 * eligibility is based on a product's configured warranty length via
 * RmaTicket::isEligible(); the sibling order-level right-of-withdrawal
 * flow lives under Admin -> Withdrawals instead).
 *
 * @var array<int, array<string, mixed>> $tickets The (already status-filtered) RMA ticket rows - order_number, product_name, warranty_claim_type, status, requested_at.
 * @var string[] $statuses Every possible ticket status (e.g. 'pending', 'approved', 'repaired', 'replaced', 'refunded', 'rejected', 'closed'), for the filter dropdown.
 * @var string $statusFilter Which status is currently filtered to ('' = all).
 * @var string $pageTitle Title of the page, also read by the header
 */
$base = adminUrl() . '/admin/rma-tickets';
// Same "group by meaning, not exact status string" badge-coloring
// approach as the Withdrawals list (see that file for the reasoning) -
// RMA tickets just have more possible positive-outcome statuses since a
// warranty claim can end in a repair, replacement, or refund.
$badgeClass = static fn (string $status): string => match ($status) {
    'approved', 'repaired', 'replaced', 'refunded' => 'completed',
    'rejected', 'closed' => 'cancelled',
    default => 'pending',
};
?>
<div class="page-header"><h1><?= e(__('admin.rma_tickets')) ?></h1></div>

<form class="toolbar" method="get">
  <select name="status" aria-label="<?= e(__('common.status')) ?>">
    <option value=""><?= e(__('admin.contact_messages.all_statuses')) ?></option>
    <?php foreach ($statuses as $s): ?>
      <option value="<?= e($s) ?>" <?= $statusFilter === $s ? 'selected' : '' ?>><?= e(codeLabel($s)) ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn btn-secondary" type="submit"><?= e(__('common.apply')) ?></button>
</form>

<div class="table-scroll"><table class="data-table" aria-label="<?= e($pageTitle) ?>">
  <thead><tr><th scope="col"><?= e(__('admin.numbering.one_rma_ticket')) ?></th><th scope="col"><?= e(__('admin.dashboard.order_number')) ?></th><th scope="col"><?= e(__('admin.products.name')) ?></th><th scope="col"><?= e(__('admin.rma_tickets.claim_type')) ?></th><th scope="col"><?= e(__('common.status')) ?></th><th scope="col"><?= e(__('common.date')) ?></th><th scope="col"><?= srOnly(__('a11y.actions')) ?></th></tr></thead>
  <tbody>
    <?php foreach ($tickets as $t): ?>
      <tr>
        <td><?= e($t['rma_number']) ?></td>
        <td><?= e($t['order_number']) ?> <?= shopTags($t['shop_id']) ?></td>
        <td><?= e($t['product_name']) ?></td>
        <td><?= e(codeLabel($t['warranty_claim_type'])) ?></td>
        <td><span class="badge badge-<?= $badgeClass($t['status']) ?>"><?= e(codeLabel($t['status'])) ?></span></td>
        <td><?= e(formatLocalDate($t['requested_at'], true)) ?></td>
        <td><a class="btn btn-sm btn-secondary" href="<?= e($base) ?>/<?= (int)$t['id'] ?>"><?= e(__('admin.customers.view')) ?><?= srOnly($t['rma_number']) ?></a></td>
      </tr>
    <?php endforeach; ?>
    <?php if (empty($tickets)): ?><tr><td colspan="7"><?= e(__('admin.rma_tickets.none_yet')) ?></td></tr><?php endif; ?>
  </tbody>
</table></div>
