<?php
/**
 * Admin -> Quotes. Rendered by Controllers\Admin\QuoteAdminController.
 *
 * @var array<int, array<string, mixed>> $quotes From Services\Quotes::all()
 * @var string $pageTitle Title of the page, also read by the header
 */
use ShopRex\Services\Quotes;
?>
<div class="page-header"><h1><?= e($pageTitle) ?></h1></div>
<div class="table-scroll"><table class="data-table" aria-label="<?= e($pageTitle) ?>">
  <thead><tr><th scope="col"><?= e(__('quote.number')) ?></th><th scope="col"><?= e(__('common.date')) ?></th><th scope="col"><?= e(__('admin.quotes.customer')) ?></th><th scope="col"><?= e(__('admin.quotes.net_value')) ?></th><th scope="col"><?= e(__('common.status')) ?></th></tr></thead>
  <tbody>
  <?php foreach ($quotes as $quote): ?>
    <tr>
      <td><a href="<?= adminUrl() ?>/admin/quotes/<?= (int)$quote['id'] ?>"><?= e(Quotes::number((int)$quote['id'])) ?></a> <?= shopTags($quote['shop_id']) ?></td>
      <td><?= e(formatLocalDate($quote['created_at'])) ?></td>
      <td><?= e($quote['company'] ?: $quote['first_name'] . ' ' . $quote['last_name']) ?></td>
      <td><?= formatPrice((float)$quote['net_total'], '') ?></td>
      <td><span class="badge badge-<?= ['requested' => 'pending', 'offered' => 'processing', 'accepted' => 'completed'][$quote['status']] ?? 'cancelled' ?>"><?= e(quoteStatus($quote)) ?></span></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$quotes): ?><tr><td colspan="5"><?= e(__('admin.quotes.none')) ?></td></tr><?php endif; ?>
  </tbody>
</table></div>
