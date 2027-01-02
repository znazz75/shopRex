<?php
/**
 * Shown instead of every closed page while the shop is in maintenance but
 * customers can still sign in (Services\Maintenance::ACCOUNTS).
 *
 * @var string $title    Plain text from Admin -> Maintenance.
 * @var string $text     Plain text, line breaks are kept.
 * @var bool   $signedIn Whether a customer is signed in.
 */
$base = rtrim(SITE_URL, '/');
?>
<div class="row justify-content-center">
  <div class="col-lg-8 text-center py-5">
    <i class="bi bi-tools display-4 text-secondary" aria-hidden="true"></i>
    <h1 class="h2 mt-3"><?= e($title) ?></h1>
    <p class="lead"><?= nl2br(e($text)) ?></p>
    <p class="mt-4 mb-0 d-flex gap-2 flex-wrap justify-content-center">
      <?php if ($signedIn): ?>
        <a class="btn btn-primary" href="<?= e($base) ?>/account"><?= e(__('nav.my_account')) ?></a>
      <?php else: ?>
        <a class="btn btn-primary" href="<?= e($base) ?>/login"><?= e(__('nav.login')) ?></a>
      <?php endif; ?>
      <a class="btn btn-outline-secondary" href="<?= e($base) ?>/contact"><?= e(__('contact.title')) ?></a>
    </p>
  </div>
</div>
