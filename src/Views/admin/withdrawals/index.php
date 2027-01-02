<?php
/**
 * Admin -> Withdrawals: list of customer right-of-withdrawal requests (an
 * order-level request to return/cancel an order within the legal
 * cooling-off window - see Models\WithdrawalRequest and claude_architecture.md's "New
 * legal/compliance domain" section; the sibling item-level RMA/warranty
 * flow lives under Admin -> RMA Tickets instead).
 *
 * @var array<int, array<string, mixed>> $requests The (already status-filtered) withdrawal request rows - order_number, customer_email, status, deadline_at, requested_at.
 * @var string[] $statuses Every possible request status (e.g. 'pending', 'approved', 'rejected', 'cancelled', 'refunded'), for the filter dropdown.
 * @var string $statusFilter Which status is currently filtered to ('' = all).
 * @var string $pageTitle Title of the page, also read by the header
 */
$base = adminUrl() . '/admin/withdrawals';
// Maps a request status to which badge color to use - grouped by meaning
// (both "approved" and "refunded" read as a successful outcome, both
// "rejected" and "cancelled" as a negative one) rather than one CSS class
// per exact status string, so the badge still makes sense to skim even
// with several different status values in play.
$badgeClass = static fn (string $status): string => match ($status) {
    'approved', 'refunded' => 'completed',
    'rejected', 'cancelled' => 'cancelled',
    default => 'pending',
};
?>
<div class="page-header"><h1><?= e(__('admin.withdrawals')) ?></h1></div>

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
  <thead><tr><th scope="col"><?= e(__('admin.numbering.one_withdrawal_request')) ?></th><th scope="col"><?= e(__('admin.dashboard.order_number')) ?></th><th scope="col"><?= e(__('common.email')) ?></th><th scope="col"><?= e(__('common.status')) ?></th><th scope="col"><?= e(__('admin.withdrawals.deadline')) ?></th><th scope="col"><?= e(__('common.date')) ?></th><th scope="col"><?= srOnly(__('a11y.actions')) ?></th></tr></thead>
  <tbody>
    <?php /* Raw status codes use underscores (e.g. "in_review") - ucwords(str_replace(...)) turns that into a readable "In Review" for display, same formatting trick used for payment-method names elsewhere in the admin. */ ?>
    <?php foreach ($requests as $r): ?>
      <tr>
        <td><?= e($r['withdrawal_number']) ?></td>
        <td><?= e($r['order_number']) ?> <?= shopTags($r['shop_id']) ?></td>
        <td><?= e($r['customer_email'] ?? '') ?></td>
        <td><span class="badge badge-<?= $badgeClass($r['status']) ?>"><?= e(codeLabel($r['status'])) ?></span></td>
        <td><?= $r['deadline_at'] ? e(formatLocalDate($r['deadline_at'])) : '–' ?></td>
        <td><?= e(formatLocalDate($r['requested_at'], true)) ?></td>
        <td><a class="btn btn-sm btn-secondary" href="<?= e($base) ?>/<?= (int)$r['id'] ?>"><?= e(__('admin.customers.view')) ?><?= srOnly($r['withdrawal_number']) ?></a></td>
      </tr>
    <?php endforeach; ?>
    <?php if (empty($requests)): ?><tr><td colspan="7"><?= e(__('admin.withdrawals.none_yet')) ?></td></tr><?php endif; ?>
  </tbody>
</table></div>
