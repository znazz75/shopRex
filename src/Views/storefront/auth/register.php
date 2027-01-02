<?php
/**
 * Storefront "create account" registration form. Rendered by
 * Controllers\Storefront\AuthController::showRegister() (GET, $errors
 * always empty) and ::register() (POST - re-renders this same view with
 * $errors filled in on any validation failure: missing name, invalid
 * email, password under 8 characters, or an email already in use). Just
 * the body; Core\Renderer::render() wraps it with the theme's
 * header.php/footer.php.
 *
 * On success the controller creates the customer, logs them straight in
 * (rotating the session/CSRF token), and redirects to /account - this view
 * is only ever seen on the initial form or a failed attempt.
 *
 * @var bool $companiesEnabled Whether customers can register for a company
 * @var array<string, string> $errors Validation error messages to show above the form;
 *                     empty array on a fresh GET or a successful submit
 *                     (which redirects away instead of re-rendering this).
 * @var bool $newsletterEnabled Whether the shop has a newsletter
 * @var bool $termsRequired Whether the customer has to tick a box for the terms
 * @var array<string, string> $old What was entered before, by field
 */
?>
<div class="row justify-content-center">
  <div class="col-md-6">
    <div class="card">
      <div class="card-body p-4">
        <h1 class="h3 mb-3"><?= e(__('nav.create_account')) ?></h1>
        <?php // One alert box per validation error returned by the controller. ?>
        <?= errorList($errors, 'alert alert-danger') ?>
        <form method="post">
          <?= csrfField() ?>
          <div class="row g-3 mb-3">
            <div class="col-sm-6"><label class="form-label" for="first_name"><?= e(__('auth.first_name')) ?></label><input class="form-control" type="text" id="first_name" name="first_name" autocomplete="given-name" required value="<?= e($old['first_name'] ?? '') ?>"></div>
            <div class="col-sm-6"><label class="form-label" for="last_name"><?= e(__('auth.last_name')) ?></label><input class="form-control" type="text" id="last_name" name="last_name" autocomplete="family-name" required value="<?= e($old['last_name'] ?? '') ?>"></div>
          </div>
          <div class="mb-3"><label class="form-label" for="email"><?= e(__('common.email')) ?></label><input class="form-control" type="email" id="email" name="email" autocomplete="email" required value="<?= e($old['email'] ?? '') ?>"></div>
          <div class="mb-3"><label class="form-label" for="password"><?= e(__('common.password')) ?></label><input class="form-control" type="password" id="password" name="password" autocomplete="new-password" minlength="8" required></div>
          <?php if ($companiesEnabled): ?>
          <div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="is_company" name="is_company" value="1" data-bs-toggle="collapse" data-bs-target="#companyFields" aria-controls="companyFields" <?= !empty($old['is_company']) ? 'checked' : '' ?>><label class="form-check-label" for="is_company"><?= e(__('company.register')) ?></label></div>
          <div class="collapse<?= !empty($old['is_company']) ? ' show' : '' ?>" id="companyFields">
            <?php $values = $old; require __DIR__ . '/../account/company_fields.php'; ?>
            <p class="small text-secondary"><?= e(__('company.approval_hint')) ?></p>
          </div>
          <?php endif; ?>
          <?php if ($termsRequired): ?>
          <div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="terms" name="terms" value="1" required><label class="form-check-label" for="terms"><?= strtr(e(__('terms.accept')), ['{terms}' => '<a href="' . e(rtrim(SITE_URL, '/')) . '/page/terms-conditions" target="_blank">' . e(__('terms.name')) . newWindowHint() . '</a>']) ?></label></div>
          <?php endif; ?>
          <?php if ($newsletterEnabled) { // optional, and never ticked beforehand
              $consentId = 'newsletter_register';
              $consentRequired = false;
              require __DIR__ . '/../newsletter/consent.php';
          } ?>
          <button class="btn btn-primary w-100" type="submit"><?= e(__('nav.create_account')) ?></button>
        </form>
        <p class="mt-3 mb-0"><?= e(__('auth.have_account')) ?> <a href="<?= rtrim(SITE_URL, '/') ?>/login"><?= e(__('auth.sign_in_link')) ?></a></p>
      </div>
    </div>
  </div>
</div>
