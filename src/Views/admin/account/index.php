<?php
/**
 * Own account - see Controllers\Admin\AccountAdminController.
 *
 * @var bool        $on    Two-factor sign-in is active.
 * @var int         $left  Unused recovery codes.
 * @var string|null $error
 * @var string      $setup Secret being set up, or empty.
 * @var string|null $qr    The same as an SVG image.
 * @var string[]    $codes New recovery codes, shown only now.
 * @var string      $email Address of this account.
 * @var int         $logDays How long the audit log is kept.
 */
$base = rtrim(SITE_URL, '/') . '/admin/account';
$password = fn (string $id) => '<div class="form-group"><label for="' . $id . '">' . e(__('profile.current_password')) . '</label><input type="password" id="' . $id . '" name="current_password" autocomplete="current-password" required></div>';
$code = fn (string $id) => '<div class="form-group"><label for="' . $id . '">' . e(__('admin.two_factor.code')) . '</label><input type="text" id="' . $id . '" name="code" autocomplete="one-time-code" maxlength="20" required></div>';
?>
<div class="page-header"><h1><?= e(__('admin.account')) ?></h1></div>
<?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>

<div class="card">
  <h2 style="margin-top:0;"><?= e(__('admin.two_factor')) ?></h2>
  <?php if ($codes): ?>
    <div class="flash flash-success"><?= e(__('admin.two_factor.codes_hint')) ?></div>
    <pre style="font-size:16px;line-height:1.7;"><?= e(implode("\n", $codes)) ?></pre>
    <a class="btn" href="<?= $base ?>"><?= e(__('admin.two_factor.codes_saved')) ?></a>
  <?php elseif ($setup !== ''): ?>
    <p><?= e(__('admin.two_factor.scan')) ?></p>
    <?php if ($qr): ?><p><?= $qr ?></p><?php endif; ?>
    <p><?= e(__('admin.two_factor.manual')) ?><br><code style="word-break:break-all;"><?= e(trim(chunk_split($setup, 4, ' '))) ?></code></p>
    <form method="post" action="<?= $base ?>/two-factor" style="max-width:360px;">
      <?= csrfField() ?><input type="hidden" name="action" value="confirm">
      <?= $code('code') ?>
      <button class="btn" type="submit"><?= e(__('admin.two_factor.enable')) ?></button>
      <a class="btn btn-secondary" href="<?= $base ?>"><?= e(__('common.cancel')) ?></a>
    </form>
  <?php elseif ($on): ?>
    <p><span class="badge badge-completed"><?= e(__('common.active')) ?></span> <?= e(__('admin.two_factor.left', ['n' => $left])) ?></p>
    <form method="post" action="<?= $base ?>/two-factor" style="max-width:360px;">
      <?= csrfField() ?>
      <?= $password('two_factor_password') . $code('code') ?>
      <button class="btn btn-secondary" name="action" value="codes"><?= e(__('admin.two_factor.new_codes')) ?></button>
      <button class="btn btn-danger" name="action" value="disable"><?= e(__('admin.two_factor.disable')) ?></button>
    </form>
  <?php else: ?>
    <p><?= e(__('admin.two_factor.hint')) ?></p>
    <form method="post" action="<?= $base ?>/two-factor" style="max-width:360px;">
      <?= csrfField() ?><input type="hidden" name="action" value="start">
      <?= $password('two_factor_password') ?>
      <button class="btn" type="submit"><?= e(__('admin.two_factor.start')) ?></button>
    </form>
  <?php endif; ?>
</div>

<div class="card">
  <h2 style="margin-top:0;"><?= e(__('profile.change_password')) ?></h2>
  <form method="post" action="<?= $base ?>/password" style="max-width:360px;">
    <?= csrfField() ?>
    <?= $password('current_password') ?>
    <div class="form-group"><label for="new_password"><?= e(__('profile.new_password')) ?></label><input type="password" id="new_password" name="new_password" minlength="8" autocomplete="new-password" required></div>
    <div class="form-group"><label for="new_password_confirm"><?= e(__('profile.repeat_password')) ?></label><input type="password" id="new_password_confirm" name="new_password_confirm" minlength="8" autocomplete="new-password" required></div>
    <button class="btn" type="submit"><?= e(__('profile.change_password')) ?></button>
  </form>
  <p style="color:var(--color-muted);font-size:13px;"><?= e(__('admin.account.email_hint', ['email' => $email])) ?></p>
</div>

<div class="card">
  <h2 style="margin-top:0;"><?= e(__('admin.audit_log.notice_title')) ?></h2>
  <p><?= e(__('admin.audit_log.notice', ['days' => $logDays])) ?></p>
</div>
