<?php
/**
 * New terms: the customer has to agree before going on to the account.
 * Rendered by Controllers\Storefront\TermsController.
 *
 * @var \ShopRex\Models\Page|null $page The terms in the visitor's language
 * @var string|null $error Message to show, null for none
 */
?>
<h1 class="h3 mb-3"><?= e(__('terms.changed_title')) ?></h1>
<?php if ($error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<p><?= e(__('terms.changed_text')) ?></p>
<div class="card mb-3">
  <?php /* tabindex: somebody without a mouse has to be able to scroll the text */ ?>
  <div class="card-body" style="max-height:50vh;overflow:auto;" tabindex="0" role="region" aria-label="<?= e($page->title ?? '') ?>">
    <h2 class="h5"><?= e($page->title ?? '') ?></h2>
    <?= $page->content ?? '' // trusted HTML, like every page ?>
  </div>
</div>
<form method="post" action="<?= rtrim(SITE_URL, '/') ?>/account/terms">
  <?= csrfField() ?>
  <div class="form-check mb-3">
    <input class="form-check-input" type="checkbox" id="terms" name="terms" value="1" required>
    <label class="form-check-label" for="terms"><?= e(__('terms.accept', ['terms' => $page->title ?? ''])) ?></label>
  </div>
  <button class="btn btn-primary" type="submit"><?= e(__('terms.confirm')) ?></button>
</form>
<p class="small text-secondary mt-4"><?= e(__('terms.declined')) ?>
  <a href="<?= rtrim(SITE_URL, '/') ?>/logout"><?= e(__('nav.logout')) ?></a> &middot;
  <a href="<?= rtrim(SITE_URL, '/') ?>/account/export"><?= e(__('account.export_data')) ?></a> &middot;
  <a href="<?= rtrim(SITE_URL, '/') ?>/account/delete"><?= e(__('account.delete_account')) ?></a></p>
