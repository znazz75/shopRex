<?php
/**
 * Admin -> Quotes -> one quote. Rendered by Controllers\Admin\QuoteAdminController.
 *
 * @var array<string, mixed> $quote From Services\Quotes::find()
 * @var array<int, array<string, mixed>> $items Its lines
 * @var array<int|string, string> $errors Messages to show
 * @var array<string, mixed> $entered What was entered before an error, else empty
 * @var string $pageTitle Title of the page, also read by the header
 */
$canEdit = $quote['status'] !== 'accepted';
?>
<div class="page-header"><h1><?= e($pageTitle) ?></h1></div>
<?= errorList($errors) ?>
<div class="card">
  <p><strong><?= e(withColon(__('common.status'))) ?></strong> <?= e(quoteStatus($quote)) ?>
    <?php if ($quote['order_number']): ?> <a href="<?= rtrim(SITE_URL, '/') ?>/admin/orders/<?= (int)$quote['order_id'] ?>"><?= e($quote['order_number']) ?></a><?php endif; ?></p>
  <p><strong><?= e(withColon(__('admin.quotes.customer'))) ?></strong> <?= e(implode(', ', array_filter([$quote['company'], $quote['first_name'] . ' ' . $quote['last_name'], $quote['email']]))) ?></p>
  <p><strong><?= e(withColon(__('common.date'))) ?></strong> <?= e(formatLocalDate($quote['created_at'], true)) ?></p>
  <?php if ($quote['message']): ?><p class="mb-0"><strong><?= e(withColon(__('quote.message'))) ?></strong><br><?= nl2br(e($quote['message'])) ?></p><?php endif; ?>
</div>

<form method="post" action="<?= rtrim(SITE_URL, '/') ?>/admin/quotes/<?= (int)$quote['id'] ?>">
  <?= csrfField() . seenField('quote', $quote['id']) ?>
  <div class="card">
    <h2 style="margin-top:0;"><?= e(__('admin.quotes.prices')) ?></h2>
    <p style="color:var(--color-muted);font-size:0.8125rem;"><?= e(__('admin.quotes.prices_hint')) ?></p>
    <div class="table-scroll"><table class="data-table" aria-label="<?= e(__('admin.quotes.prices')) ?>">
      <thead><tr><th scope="col"><?= e(__('order.item')) ?></th><th scope="col"><?= e(__('common.quantity')) ?></th><th scope="col"><?= e(__('admin.quotes.listed')) ?></th><th scope="col"><?= e(__('admin.quotes.offer_price')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($items as $item): ?>
        <tr>
          <td><?= e($item['product_name']) ?> <small>(<?= e($item['sku']) ?>)</small><?= $item['option_summary'] ? '<br><small>' . e($item['option_summary']) . '</small>' : '' ?><?php if ($item['product_id'] === null): ?><br><small><?= e(__('admin.quotes.product_gone')) ?></small><?php endif; ?></td>
          <td><?= (int)$item['quantity'] ?></td>
          <td><?= formatPrice((float)$item['listed_price'], '') ?></td>
          <td><?php if ($canEdit): ?><input type="number" step="0.01" min="0" style="max-width:140px;" id="price_<?= (int)$item['id'] ?>" name="price[<?= (int)$item['id'] ?>]" aria-label="<?= e(__('admin.quotes.offer_price') . ': ' . $item['product_name']) ?>" value="<?= e((string)($entered['price'][$item['id']] ?? round((float)($item['price'] ?? $item['listed_price']), 2))) ?>">
              <?php else: ?><?= formatPrice((float)$item['price'], '') ?><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php if ($canEdit): ?>
    <div class="form-group" style="max-width:280px;"><label for="valid_until"><?= e(__('admin.quotes.valid_until')) ?></label><input type="date" id="valid_until" name="valid_until" value="<?= e($entered['valid_until'] ?? $quote['valid_until'] ?? date('Y-m-d', strtotime('+30 days'))) ?>"></div>
    <div class="form-group"><label for="answer"><?= e(__('admin.quotes.answer')) ?></label><textarea id="answer" name="answer" rows="4"><?= e($entered['answer'] ?? $quote['answer'] ?? '') ?></textarea></div>
    <button class="btn" type="submit" name="action" value="send"><?= e(__('admin.quotes.send')) ?></button>
    <button class="btn btn-danger" type="submit" name="action" value="rejected" formnovalidate><?= e(__('admin.quotes.reject')) ?></button>
    <?php elseif ($quote['answer']): ?><p><?= nl2br(e($quote['answer'])) ?></p><?php endif; ?>
  </div>
</form>
