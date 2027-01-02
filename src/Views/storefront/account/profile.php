<?php
/**
 * /account/profile - see Controllers\Storefront\ProfileController.
 *
 * @var array<string, mixed> $customer The signed-in customer's row.
 * @var array<int, array<string, mixed>> $addresses Saved addresses, the default one first.
 * @var string|null $newsletterStatus From Services\Newsletter::status(), null if the shop has none
 * @var string[] $errors Validation errors of the submitted form.
 */
$base = rtrim(SITE_URL, '/') . '/account';
?>
<p class="mb-2"><a href="<?= $base ?>"><span aria-hidden="true">&larr;</span> <?= e(__('account.title')) ?></a></p>
<h1 class="h3 mb-4"><?= e(__('profile.title')) ?></h1>
<?= errorList($errors, 'alert alert-danger') ?>
<div class="row g-4">
  <div class="col-lg-6">
    <div class="card h-100"><div class="card-body">
      <h2 class="h5"><?= e(__('profile.personal')) ?></h2>
      <form method="post" action="<?= $base ?>/profile">
        <?= csrfField() ?>
        <div class="mb-3"><label class="form-label" for="first_name"><?= e(__('auth.first_name')) ?></label><input class="form-control" type="text" id="first_name" name="first_name" maxlength="100" autocomplete="given-name" required value="<?= e($customer['first_name']) ?>"></div>
        <div class="mb-3"><label class="form-label" for="last_name"><?= e(__('auth.last_name')) ?></label><input class="form-control" type="text" id="last_name" name="last_name" maxlength="100" autocomplete="family-name" required value="<?= e($customer['last_name']) ?>"></div>
        <div class="mb-3"><label class="form-label" for="phone"><?= e(__('profile.phone')) ?></label><input class="form-control" type="tel" id="phone" name="phone" maxlength="40" autocomplete="tel" value="<?= e($customer['phone'] ?? '') ?>"></div>
        <button class="btn btn-primary" type="submit"><?= e(__('common.save')) ?></button>
      </form>
    </div></div>
  </div>
  <div class="col-lg-6">
    <div class="card h-100"><div class="card-body">
      <h2 class="h5"><?= e(__('profile.addresses')) ?></h2>
      <?php if (!$addresses): ?><p class="text-secondary"><?= e(__('profile.no_addresses')) ?></p><?php endif; ?>
      <?php foreach ($addresses as $address): ?>
        <div class="border rounded p-3 mb-2 d-flex justify-content-between gap-2">
          <div class="text-break">
            <?php if ($address['is_default']): ?><span class="badge text-bg-secondary"><?= e(__('profile.default')) ?></span><br><?php endif; ?>
            <?= e($address['full_name']) ?><br>
            <?= e($address['address_line1']) ?><br>
            <?php if ($address['address_line2']): ?><?= e($address['address_line2']) ?><br><?php endif; ?>
            <?= e($address['postal_code'] . ' ' . $address['city']) ?><br><?= e($address['country']) ?>
          </div>
          <div class="d-flex flex-column gap-2">
            <a class="btn btn-sm btn-outline-secondary" href="<?= $base ?>/address?id=<?= (int)$address['id'] ?>"><?= e(__('common.edit')) ?><?= srOnly($address['address_line1']) ?></a>
            <form method="post" action="<?= $base ?>/address/delete"><?= csrfField() ?><input type="hidden" name="id" value="<?= (int)$address['id'] ?>"><button class="btn btn-sm btn-outline-danger w-100" type="submit"><?= e(__('common.delete')) ?><?= srOnly($address['address_line1']) ?></button></form>
          </div>
        </div>
      <?php endforeach; ?>
      <a class="btn btn-outline-secondary btn-sm mt-2" href="<?= $base ?>/address"><?= e(__('profile.add_address')) ?></a>
    </div></div>
  </div>
  <?php if (getSetting('b2b_companies_enabled', '0') === '1'): ?>
  <div class="col-lg-6">
    <div class="card h-100"><div class="card-body">
      <h2 class="h5"><?= e(__('company.title')) ?></h2>
      <?php if ($customer['company_status'] !== 'none'): ?><p><?= e(withColon(__('common.status'))) ?> <span class="badge text-bg-secondary"><?= e(__('company.status_' . $customer['company_status'])) ?></span></p><?php endif; ?>
      <form method="post" action="<?= $base ?>/company">
        <?= csrfField() ?>
        <?php $values = $customer; require __DIR__ . '/company_fields.php'; ?>
        <p class="small text-secondary"><?= e(__('company.approval_hint')) ?></p>
        <button class="btn btn-primary" type="submit"><?= e(__('common.save')) ?></button>
      </form>
    </div></div>
  </div>
  <?php endif; ?>
  <?php if ($newsletterStatus !== null): ?>
  <div class="col-lg-6">
    <div class="card h-100"><div class="card-body">
      <h2 class="h5"><?= e(__('newsletter.title')) ?></h2>
      <p class="text-break"><?= e(__('newsletter.status_' . $newsletterStatus, ['email' => $customer['email']])) ?></p>
      <form method="post" action="<?= $base ?>/newsletter">
        <?= csrfField() ?>
        <?php if ($newsletterStatus !== 'on') { $consentId = 'newsletter_profile'; $consentRequired = true; require __DIR__ . '/../newsletter/consent.php'; } ?>
        <?php if ($newsletterStatus !== 'on'): ?><button class="btn btn-primary" type="submit" name="action" value="subscribe"><?= e(__('newsletter.subscribe')) ?></button><?php endif; ?>
        <?php if ($newsletterStatus !== 'off'): // formnovalidate: leaving needs no consent ?><button class="btn btn-outline-secondary" type="submit" name="action" value="leave" formnovalidate><?= e(__('newsletter.leave')) ?></button><?php endif; ?>
      </form>
    </div></div>
  </div>
  <?php endif; ?>
  <div class="col-lg-6">
    <div class="card h-100"><div class="card-body">
      <h2 class="h5"><?= e(__('profile.change_email')) ?></h2>
      <p class="text-secondary text-break"><?= e(__('profile.email_hint', ['email' => $customer['email']])) ?></p>
      <form method="post" action="<?= $base ?>/email">
        <?= csrfField() ?>
        <div class="mb-3"><label class="form-label" for="email"><?= e(__('profile.new_email')) ?></label><input class="form-control" type="email" id="email" name="email" maxlength="190" autocomplete="email" required></div>
        <div class="mb-3"><label class="form-label" for="email_password"><?= e(__('profile.current_password')) ?></label><input class="form-control" type="password" id="email_password" name="current_password" autocomplete="current-password" required></div>
        <button class="btn btn-primary" type="submit"><?= e(__('profile.change_email')) ?></button>
      </form>
    </div></div>
  </div>
  <div class="col-lg-6">
    <div class="card h-100"><div class="card-body">
      <h2 class="h5"><?= e(__('profile.change_password')) ?></h2>
      <form method="post" action="<?= $base ?>/password">
        <?= csrfField() ?>
        <div class="mb-3"><label class="form-label" for="current_password"><?= e(__('profile.current_password')) ?></label><input class="form-control" type="password" id="current_password" name="current_password" autocomplete="current-password" required></div>
        <div class="mb-3"><label class="form-label" for="new_password"><?= e(__('profile.new_password')) ?></label><input class="form-control" type="password" id="new_password" name="new_password" minlength="8" autocomplete="new-password" required></div>
        <div class="mb-3"><label class="form-label" for="new_password_confirm"><?= e(__('profile.repeat_password')) ?></label><input class="form-control" type="password" id="new_password_confirm" name="new_password_confirm" minlength="8" autocomplete="new-password" required></div>
        <button class="btn btn-primary" type="submit"><?= e(__('profile.change_password')) ?></button>
      </form>
    </div></div>
  </div>
</div>
