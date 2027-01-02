<?php
/**
 * Admin -> Login screen (the only admin page visible while logged out).
 *
 * @var string|null $error Validation/auth-failure message to display (e.g.
 *                          "Invalid username or password"), or null when
 * the form is being shown fresh with no error.
 *
 * Standalone document - rendered via Controller::renderStandalone(), NOT
 * wrapped by layout/header.php/footer.php (that sidebar assumes an
 * already-logged-in admin, and would try to render nav links gated by a
 * capability check against a null $admin).  
 */
// Language switcher below needs the list of admin-enabled languages, same
// as the main layout (see layout/header.php for why enabledLanguages()
// rather than availableLanguages()).
$availableLangs = getEnabledLanguages();
$shopName = (string)getSetting('shop_name', SITE_NAME) ?: SITE_NAME;
?>
<!doctype html>
<html lang="<?= e(getCurrentLanguage()) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <title><?= e(__('admin.login')) ?> - <?= e($shopName) ?></title>
  <?php if ($favicon = faviconUrl()): ?><link rel="icon" href="<?= e($favicon) ?>"><?php endif; ?>
  <link rel="stylesheet" href="<?= rtrim(SITE_URL, '/') ?>/assets/css/admin.css">
</head>
<body data-texts="<?= e(json_encode(['error' => __('a11y.error')])) ?>" style="--required-note: '<?= e(__('a11y.required')) ?>';">
<script src="<?= rtrim(SITE_URL, '/') ?>/assets/js/accessibility.js"></script>
<main class="login-wrap">
  <div class="login-box">
    <h1 style="margin-top:0;font-size:1.5em;"><?= e($shopName) ?> <?= e(__('admin.area')) ?></h1>
    <?php /* Only shown after a failed login attempt (wrong credentials, or CSRF token expired/mismatched). */ ?>
    <?= errorList($error) ?>
    <form method="post" action="<?= rtrim(SITE_URL, '/') ?>/admin/login">
      <?php /* Hidden CSRF token field - required so Core\Csrf can verify this POST actually originated from this form and not a forged cross-site request. */ ?>
      <?= csrfField() ?>
      <div class="form-group"><label for="username"><?= e(__('admin.username')) ?></label><input type="text" id="username" name="username" autocomplete="username" required <?= $error ? '' : 'autofocus' ?>></div>
      <div class="form-group"><label for="password"><?= e(__('common.password')) ?></label><input type="password" id="password" name="password" autocomplete="current-password" required></div>
      <button class="btn" type="submit" style="width:100%;"><?= e(__('admin.sign_in')) ?></button>
    </form>
    <p style="text-align:center;margin:14px 0 0;font-size:0.8125rem;"><a href="<?= rtrim(SITE_URL, '/') ?>/admin/forgot-password"><?= e(__('auth.forgot_password')) ?></a></p>
    <?php /* Same "only show if there's a choice" + " · "-separator pattern as the main layout's language switcher (see layout/header.php). */ ?>
    <?php if (count($availableLangs) > 1): ?>
      <p style="text-align:center;margin-top:16px;font-size:0.8125rem;">
        <?php $i = 0; foreach ($availableLangs as $code => $label): ?>
          <?= $i++ > 0 ? ' &middot; ' : '' ?><a href="<?= e(languageSwitchUrl($code)) ?>" lang="<?= e($code) ?>" hreflang="<?= e($code) ?>"<?= $code === getCurrentLanguage() ? ' aria-current="true"' : '' ?>><?= e($label) ?></a>
        <?php endforeach; ?>
      </p>
    <?php endif; ?>
  </div>
</main>
</body>
</html>
