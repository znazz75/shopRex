<?php
/**
 * Storefront customer login form. Rendered by
 * Controllers\Storefront\AuthController::showLogin() (GET, $error always
 * null) and ::login() (POST - re-renders this same view with $error set on
 * bad credentials or after too many failed attempts). Just the body;
 * Core\Renderer::render() wraps it with the theme's header.php/footer.php.
 *
 * Login attempts are rate-limited server-side (Services\RateLimiter, keyed
 * by the submitted email) and a successful login rotates the session ID +
 * CSRF token (session-fixation defense) - none of that is visible here,
 * this view just displays whatever $error the controller decided on.
 *
 * @var string|null $error Login failure message ("invalid credentials" or
 *                          "too many attempts"), or null when there's
 *                          nothing to report (fresh GET).
 */
?>
<div class="row justify-content-center">
  <div class="col-md-5">
    <div class="card">
      <div class="card-body p-4">
        <h1 class="h3 mb-3"><?= e(__('auth.sign_in')) ?></h1>
        <?= errorList($error, 'alert alert-danger') ?>
        <form method="post">
          <?= csrfField() ?>
          <div class="mb-3"><label class="form-label" for="email"><?= e(__('common.email')) ?></label><input class="form-control" type="email" id="email" name="email" autocomplete="username" required></div>
          <div class="mb-3">
            <label class="form-label" for="password"><?= e(__('common.password')) ?></label>
            <input class="form-control" type="password" id="password" name="password" autocomplete="current-password" required>
          </div>
          <button class="btn btn-primary w-100" type="submit"><?= e(__('auth.sign_in')) ?></button>
        </form>
        <p class="mt-3 mb-0"><a href="<?= rtrim(SITE_URL, '/') ?>/forgot-password"><?= e(__('auth.forgot_password')) ?></a></p>
        <?php if (maintenanceMode() === 'off'): // no new accounts during maintenance ?>
        <p class="mb-0"><?= e(__('auth.no_account_yet')) ?> <a href="<?= rtrim(SITE_URL, '/') ?>/register"><?= e(__('auth.create_one')) ?></a></p>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>
