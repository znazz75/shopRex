<?php
/**
 * Small pages around the sign-in: second factor, forgotten password.
 * Standalone like auth/login.php.
 *
 * @var string      $pageTitle
 * @var string      $text   Explanation, may be empty.
 * @var string      $action Where the form goes; empty = no form.
 * @var array       $fields Field name => label.
 * @var string      $button
 * @var string|null $error
 * @var string      $token  From the link in the email, or empty.
 */
$shopName = (string)getSetting('shop_name', SITE_NAME) ?: SITE_NAME;
$attributes = ['code' => 'type="text" autocomplete="one-time-code" maxlength="20"', 'email' => 'type="email" autocomplete="email"'];
?>
<!doctype html>
<html lang="<?= e(getCurrentLanguage()) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <title><?= e($pageTitle) ?> - <?= e($shopName) ?></title>
  <?php if ($favicon = faviconUrl()): ?><link rel="icon" href="<?= e($favicon) ?>"><?php endif; ?>
  <link rel="stylesheet" href="<?= rtrim(SITE_URL, '/') ?>/assets/css/admin.css">
</head>
<body>
<div class="login-wrap">
  <div class="login-box">
    <h2 style="margin-top:0;"><?= e($pageTitle) ?></h2>
    <?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>
    <?php if ($text !== ''): ?><p><?= e($text) ?></p><?php endif; ?>
    <?php if ($action !== ''): ?>
    <form method="post" action="<?= rtrim(SITE_URL, '/') . e($action) ?>">
      <?= csrfField() ?>
      <?php if ($token !== ''): ?><input type="hidden" name="token" value="<?= e($token) ?>"><?php endif; ?>
      <?php foreach ($fields as $name => $label): ?>
        <div class="form-group"><label for="<?= $name ?>"><?= e($label) ?></label><input <?= $attributes[$name] ?? 'type="password" autocomplete="new-password" minlength="8"' ?> id="<?= $name ?>" name="<?= $name ?>" required <?= $name === array_key_first($fields) ? 'autofocus' : '' ?>></div>
      <?php endforeach; ?>
      <button class="btn" type="submit" style="width:100%;"><?= e($button) ?></button>
    </form>
    <?php endif; ?>
    <p style="text-align:center;margin:14px 0 0;font-size:13px;"><a href="<?= rtrim(SITE_URL, '/') ?>/admin/login"><?= e(__('admin.back_to_login')) ?></a></p>
  </div>
</div>
</body>
</html>
