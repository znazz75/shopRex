<?php
/**
 * "This page does not exist", inside the normal layout with menu and search.
 * Rendered by Core\ErrorPage.
 *
 * @var string $pageTitle What happened, in a few words
 * @var string $errorText One sentence about it
 */
?>
<div class="text-center py-5 mx-auto" style="max-width:480px;">
  <h1 class="h3 mb-3"><?= e($pageTitle) ?></h1>
  <p><?= e($errorText) ?></p>
  <?php if (maintenanceMode() === 'off'): ?>
  <p class="text-secondary"><?= e(__('error.search_hint')) ?></p>
  <form class="d-flex gap-2 mb-4" method="get" action="<?= rtrim(SITE_URL, '/') ?>/search" role="search">
    <input class="form-control" type="search" name="q" aria-label="<?= e(__('nav.search_placeholder')) ?>" placeholder="<?= e(__('nav.search_placeholder')) ?>">
    <button class="btn btn-primary" type="submit" aria-label="<?= e(__('common.search')) ?>"><i class="bi bi-search" aria-hidden="true"></i></button>
  </form>
  <?php endif; ?>
  <a href="<?= rtrim(SITE_URL, '/') ?>/"><?= e(__('error.home')) ?></a>
</div>
