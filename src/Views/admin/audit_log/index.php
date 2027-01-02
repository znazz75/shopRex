<?php
/**
 * Admin -> Audit Log - see Controllers\Admin\AuditLogAdminController.
 *
 * @var array<int, array<string, mixed>> $entries Rows of admin_action_log, newest first.
 * @var array<string, string> $filters Active filters: admin, section, result, from, to.
 * @var string[] $adminUsernames
 * @var array<string, string> $sections section => label
 * @var int      $days How long entries are kept.
 * @var int      $page
 * @var int      $totalPages
 * @var string $pageTitle Title of the page, also read by the header
 */
use ShopRex\Services\AuditLogService;

$base = rtrim(SITE_URL, '/');
$select = function (string $name, string $label, string $all, array $options) use ($filters): void { ?>
    <div class="form-group" style="margin-bottom:0;">
      <label for="filter_<?= $name ?>"><?= e($label) ?></label>
      <select id="filter_<?= $name ?>" name="<?= $name ?>">
        <option value=""><?= e($all) ?></option>
        <?php foreach ($options as $value => $text): ?>
          <option value="<?= e($value) ?>" <?= ($filters[$name] ?? '') === (string)$value ? 'selected' : '' ?>><?= e($text) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
<?php };
?>
<div class="page-header"><h1><?= e(__('admin.audit_log')) ?></h1></div>
<p style="color:var(--color-muted);font-size:0.8125rem;"><?= e(__('admin.audit_log.notice', ['days' => $days])) ?> <a href="<?= $base ?>/admin/settings#audit_log_days"><?= e(__('admin.settings')) ?></a></p>

<div class="toolbar">
  <form method="get" action="<?= $base ?>/admin/audit-log" style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;">
    <?php
    $select('admin', __('admin.audit_log.filter_by_admin'), __('admin.audit_log.all_admins'), array_combine($adminUsernames, $adminUsernames));
    $select('section', __('admin.audit_log.section'), __('admin.audit_log.all_sections'), $sections);
    $select('result', __('admin.audit_log.result'), __('admin.audit_log.all_results'), array_combine(AuditLogService::RESULTS, array_map(fn ($r) => __('admin.audit_log.result_' . $r), AuditLogService::RESULTS)));
    ?>
    <?php foreach (['from', 'to'] as $field): ?>
      <div class="form-group" style="margin-bottom:0;">
        <label for="filter_<?= $field ?>"><?= e(__('admin.audit_log.' . $field)) ?></label>
        <input type="date" id="filter_<?= $field ?>" name="<?= $field ?>" value="<?= e($filters[$field] ?? '') ?>">
      </div>
    <?php endforeach; ?>
  <button class="btn btn-secondary" type="submit"><?= e(__('common.apply')) ?></button>
  </form>
</div>

<div class="table-scroll"><table class="data-table" aria-label="<?= e($pageTitle) ?>">
  <thead>
    <tr>
      <th scope="col"><?= e(__('common.date')) ?></th>
      <th scope="col"><?= e(__('admin.audit_log.admin')) ?></th>
      <th scope="col"><?= e(__('admin.audit_log.role')) ?></th>
      <th scope="col"><?= e(__('admin.audit_log.action')) ?></th>
      <th scope="col"><?= e(__('admin.audit_log.result')) ?></th>
    </tr>
  </thead>
  <tbody>
  <?php foreach ($entries as $entry): $link = AuditLogService::link($entry); ?>
    <tr>
      <td><?= e(formatLocalDate($entry['created_at'], true)) ?></td>
      <td><?= e($entry['username']) ?></td>
      <td><?= e(adminRoleLabel($entry['role'])) ?></td>
      <td><?= $link ? '<a href="' . e($base . $link) . '">' : '' ?><?= e(AuditLogService::describe($entry)) ?><?= $link ? '</a>' : '' ?></td>
      <td style="color:<?= $entry['result'] === 'ok' ? 'var(--color-success)' : 'var(--color-error)' ?>;"><?= e(__('admin.audit_log.result_' . $entry['result'])) ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$entries): ?><tr><td colspan="5"><?= e(__('admin.audit_log.none')) ?></td></tr><?php endif; ?>
  </tbody>
</table></div>

<?php renderPagination($page, $totalPages, $filters); ?>
