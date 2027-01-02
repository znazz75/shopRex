<?php
/**
 * Admin -> Contact Messages: list of storefront contact-form submissions
 * (see Models\ContactMessage - rate-limited on the storefront side via
 * Services\RateLimiter, same pattern as login throttling).
 *
 * @var array<int, array<string, mixed>> $messages The (already status-filtered) contact message rows - name, email, subject, status, created_at.
 * @var string[] $statuses Every possible message status (e.g. 'new', 'read', 'closed'), for the filter dropdown.
 * @var string $statusFilter Which status is currently filtered to ('' = all).
 * @var string $pageTitle Title of the page, also read by the header
 */
$base = adminUrl() . '/admin/contact-messages';
?>
<div class="page-header"><h1><?= e(__('admin.contact_messages')) ?></h1></div>

<?php /* Auto-submits on change, same pattern as the Orders list filter - no separate "Apply" button needed. */ ?>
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
  <thead><tr><th scope="col"><?= e(__('admin.contact_messages.from')) ?></th><th scope="col"><?= e(__('admin.contact_messages.subject')) ?></th><th scope="col"><?= e(__('common.status')) ?></th><th scope="col"><?= e(__('common.date')) ?></th><th scope="col"><?= srOnly(__('a11y.actions')) ?></th></tr></thead>
  <tbody>
    <?php /* 'new' gets the attention-grabbing pending badge, 'closed' the muted cancelled-style badge, and everything else (e.g. 'read'/'in progress') falls into the neutral "completed" badge style. */ ?>
    <?php foreach ($messages as $m): ?>
      <tr>
        <td><a href="<?= e($base) ?>/<?= (int)$m['id'] ?>"><?= e($m['name']) ?></a> <?= shopTags($m['shop_id']) ?><br><span style="color:var(--color-muted);font-size:0.75rem;"><?= e($m['email']) ?></span></td>
        <td><?= e($m['subject'] ?: __('admin.contact_messages.no_subject')) ?></td>
        <td><span class="badge badge-<?= $m['status'] === 'new' ? 'pending' : ($m['status'] === 'closed' ? 'cancelled' : 'completed') ?>"><?= e(codeLabel($m['status'])) ?></span></td>
        <td><?= e(formatLocalDate($m['created_at'], true)) ?></td>
        <td><a class="btn btn-sm btn-secondary" href="<?= e($base) ?>/<?= (int)$m['id'] ?>"><?= e(__('admin.customers.view')) ?><?= srOnly($m['name']) ?></a></td>
      </tr>
    <?php endforeach; ?>
    <?php if (empty($messages)): ?><tr><td colspan="5"><?= e(__('admin.contact_messages.none_yet')) ?></td></tr><?php endif; ?>
  </tbody>
</table></div>
