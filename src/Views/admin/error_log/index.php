<?php
/**
 * Admin -> Error Log. Rendered by Controllers\Admin\ErrorLogAdminController.
 *
 * @var string $report The whole report
 * @var array<int, array<string, mixed>> $groups From Support\ErrorLog::groups()
 * @var bool $isWritable Whether errors can be noted at all
 * @var string $fileName Name of the downloaded file
 * @var string $pageTitle Title of the page, also read by the header
 */
$base = rtrim(SITE_URL, '/') . '/admin/error-log';
$mail = 'mailto:?subject=' . rawurlencode(__('admin.error_log.mail_subject')) . '&body=' . rawurlencode(__('admin.error_log.mail_body', ['file' => $fileName]));
?>
<div class="page-header"><h1><?= e($pageTitle) ?></h1></div>
<?php if (!$isWritable): ?><div class="flash flash-error"><?= e(__('admin.error_log.not_writable')) ?></div><?php endif; ?>
<p><?= e(__('admin.error_log.hint')) ?></p>
<p style="color:var(--color-muted);font-size:0.8125rem;"><?= e(__('admin.error_log.privacy', ['days' => \ShopRex\Support\ErrorLog::DAYS])) ?></p>
<p>
  <a class="btn" href="<?= $base ?>/download"><?= e(__('admin.error_log.download')) ?></a>
  <a class="btn btn-secondary" href="<?= e($mail) ?>"><?= e(__('admin.error_log.mail')) ?></a>
</p>
<div class="card">
  <h2 style="margin-top:0;"><?= e(__($groups ? 'admin.error_log.count' : 'admin.error_log.none', ['n' => count($groups)])) ?></h2>
  <?php /* tabindex: the box scrolls, and the keyboard has to get there as well */ ?>
  <pre tabindex="0" role="region" aria-label="<?= e(__('admin.error_log.preview')) ?>" style="max-height:60vh;overflow:auto;white-space:pre-wrap;overflow-wrap:anywhere;font-size:0.8125rem;" lang="en"><?= e($report) ?></pre>
</div>
<?php if ($groups): ?>
<form method="post" action="<?= $base ?>" data-confirm="<?= e(__('admin.error_log.confirm_clear')) ?>"><?= csrfField() ?><button class="btn btn-danger" type="submit"><?= e(__('admin.error_log.clear')) ?></button></form>
<?php endif; ?>
