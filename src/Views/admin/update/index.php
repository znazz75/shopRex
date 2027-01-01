<?php
/**
 * Admin -> Database update.
 *
 * @var string   $current Version the database is at.
 * @var bool     $supported False for a database from before 4.00.
 * @var string[] $pending Versions waiting to be applied.
 * @var string[] $errors  Messages of a failed attempt.
 */
?>
<div class="page-header"><h1><?= e(__('admin.update')) ?></h1></div>
<?php foreach ($errors as $error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endforeach; ?>
<div class="card">
  <?php if (!$supported): ?>
    <p style="margin:0;"><strong><?= e(__('admin.update.too_old')) ?></strong></p>
  <?php elseif ($pending): ?>
    <h2 style="margin-top:0;"><?= e(__('admin.update.needed')) ?></h2>
    <p><?= e(__('admin.update.explain', ['from' => $current, 'to' => end($pending)])) ?></p>
    <p><strong><?= e(__('admin.update.backup')) ?></strong></p>
    <form method="post" action="<?= rtrim(SITE_URL, '/') ?>/admin/update">
      <?= csrfField() ?>
      <button class="btn" type="submit"><?= e(__('admin.update.start')) ?></button>
    </form>
  <?php else: ?>
    <p style="margin:0;"><?= e(__('admin.update.current', ['version' => $current])) ?></p>
  <?php endif; ?>
</div>
