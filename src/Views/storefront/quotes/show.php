<?php
/**
 * /account/quotes/{id}: one quote, which the customer can order. Rendered by Controllers\Storefront\QuoteController.
 *
 * @var array<string, mixed> $quote From Services\Quotes::find()
 * @var array<int, array<string, mixed>> $items Its lines, "shown" is the price the customer sees
 * @var string $pageTitle Title of the page
 */
$base = rtrim(SITE_URL, '/') . '/account/quotes';
$hasPrices = !in_array(null, array_column($items, 'shown'), true);
?>
<p class="mb-2"><a href="<?= $base ?>"><span aria-hidden="true">&larr;</span> <?= e(__('quote.list')) ?></a></p>
<h1 class="h3 mb-3"><?= e($pageTitle) ?></h1>
<p><?= e(withColon(__('common.status'))) ?> <span class="badge text-bg-secondary"><?= e(quoteStatus($quote)) ?></span>
  <?php if ($quote['order_number']): ?> <a href="<?= rtrim(SITE_URL, '/') ?>/order/<?= urlencode($quote['order_number']) ?>"><?= e($quote['order_number']) ?></a><?php endif; ?></p>
<?php if ($quote['valid_until'] && $quote['status'] === 'offered'): ?><p><?= e(__('quote.valid_until', ['date' => formatLocalDate($quote['valid_until'])])) ?></p><?php endif; ?>
<?php if ($quote['message']): ?><p class="text-break"><strong><?= e(withColon(__('quote.message'))) ?></strong><br><?= nl2br(e($quote['message'])) ?></p><?php endif; ?>
<?php if ($quote['answer']): ?><p class="text-break"><strong><?= e(withColon(__('quote.answer'))) ?></strong><br><?= nl2br(e($quote['answer'])) ?></p><?php endif; ?>
<div class="table-responsive"><table class="table" aria-label="<?= e($pageTitle) ?>">
  <thead><tr><th scope="col"><?= e(__('order.item')) ?></th><th scope="col"><?= e(__('common.quantity')) ?></th><?php if ($hasPrices): ?><th scope="col" class="text-end"><?= e(__('common.price')) ?></th><?php endif; ?></tr></thead>
  <tbody>
  <?php foreach ($items as $item): ?>
    <tr><td><?= e($item['product_name']) ?><?= $item['option_summary'] ? '<br><small class="text-secondary">' . e($item['option_summary']) . '</small>' : '' ?></td><td><?= (int)$item['quantity'] ?></td>
      <?php if ($hasPrices): ?><td class="text-end"><?= formatPrice($item['shown']) ?></td><?php endif; ?></tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php if ($hasPrices && vatIsEnabled()): ?><p class="small text-secondary"><?= e(taxNote()) ?></p><?php endif; ?>
<?php if ($quote['is_open'] || $quote['status'] === 'requested'): ?>
<form method="post" action="<?= $base ?>/<?= (int)$quote['id'] ?>" class="d-flex gap-2 flex-wrap">
  <?= csrfField() ?>
  <?php if ($quote['is_open']): ?><button class="btn btn-primary" type="submit" name="action" value="accept"><?= e(__('quote.order')) ?></button><?php endif; ?>
  <?php if (in_array($quote['status'], ['requested', 'offered'], true)): ?><button class="btn btn-outline-secondary" type="submit" name="action" value="decline"><?= e(__($quote['status'] === 'requested' ? 'quote.withdraw' : 'quote.decline')) ?></button><?php endif; ?>
</form>
<?php endif; ?>
