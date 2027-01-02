<?php
/**
 * /account/quotes: the customer's quotes. Rendered by Controllers\Storefront\QuoteController.
 *
 * @var array<int, array<string, mixed>> $quotes From Services\Quotes::all()
 */
$base = rtrim(SITE_URL, '/') . '/account';
?>
<p class="mb-2"><a href="<?= $base ?>"><span aria-hidden="true">&larr;</span> <?= e(__('account.title')) ?></a></p>
<h1 class="h3 mb-3"><?= e(__('quote.list')) ?></h1>
<?php if (!$quotes): ?><p class="text-secondary"><?= e(__('quote.none')) ?></p><?php else: ?>
<div class="table-responsive"><table class="table" aria-label="<?= e(__('quote.list')) ?>">
  <thead><tr><th scope="col"><?= e(__('quote.number')) ?></th><th scope="col"><?= e(__('common.date')) ?></th><th scope="col"><?= e(__('common.status')) ?></th></tr></thead>
  <tbody>
  <?php foreach ($quotes as $quote): ?>
    <tr><td><a href="<?= $base ?>/quotes/<?= (int)$quote['id'] ?>"><?= e(\ShopRex\Services\Quotes::number((int)$quote['id'])) ?></a></td><td><?= e(formatLocalDate($quote['created_at'])) ?></td><td><span class="badge text-bg-secondary"><?= e(quoteStatus($quote)) ?></span></td></tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>
