<?php
/**
 * Target of the link in the "confirm your new email address" email.
 *
 * @var string     $token From the link.
 * @var array<string, mixed>|null $customer Whose address changes; null if the link is invalid or too old.
 */
?>
<div class="row justify-content-center">
  <div class="col-md-6">
    <h1 class="h3 mb-3"><?= e(__('profile.confirm_title')) ?></h1>
    <?php if ($customer): ?>
      <p class="text-break"><?= e(__('profile.confirm_text', ['email' => $customer['pending_email']])) ?></p>
      <form method="post" action="<?= rtrim(SITE_URL, '/') ?>/account/email/confirm">
        <?= csrfField() ?>
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <button class="btn btn-primary" type="submit"><?= e(__('profile.confirm')) ?></button>
      </form>
    <?php else: ?>
      <div class="alert alert-danger"><?= e(__('profile.link_invalid')) ?></div>
    <?php endif; ?>
  </div>
</div>
