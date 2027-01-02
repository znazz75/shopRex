<?php
/**
 * Confirming or leaving the newsletter. Rendered by Controllers\Storefront\NewsletterController.
 *
 * @var array<string, mixed>|null $subscriber Row from the newsletter_subscribers table, null for none
 * @var string $error What is wrong, empty if nothing is
 * @var string $message What has been done, empty for nothing
 * @var string $pageTitle Title of the page
 */
?>
<h1 class="h3 mb-3"><?= e($pageTitle) ?></h1>
<?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php if ($message !== ''): ?><div class="alert alert-success" role="status"><?= e($message) ?></div><?php endif; ?>
<?php if ($subscriber): $isOn = $subscriber['confirmed_at'] !== null; ?>
  <p><?= e(__($isOn ? 'newsletter.leave_question' : 'newsletter.confirm_question', ['email' => $subscriber['email']])) ?></p>
  <form method="post" action="<?= rtrim(SITE_URL, '/') ?>/newsletter/<?= e($subscriber['token']) ?>">
    <button class="btn btn-primary" type="submit" name="action" value="<?= $isOn ? 'leave' : 'confirm' ?>"><?= e(__($isOn ? 'newsletter.leave' : 'newsletter.confirm')) ?></button>
  </form>
<?php endif; ?>
