<?php
/**
 * @var array<int, array<string, mixed>> $reviews Rows of product_reviews plus product_name and slug.
 * @var string[] $statuses
 * @var string   $statusFilter
 * @var bool     $enabled Whether the shop shows reviews at all (Settings).
 * @var string $pageTitle Title of the page, also read by the header
 */
$base = adminUrl() . '/admin/reviews';
$badges = ['pending' => 'pending', 'approved' => 'completed', 'rejected' => 'cancelled'];
?>
<div class="page-header"><h1><?= e(__('admin.reviews')) ?></h1></div>
<?php if (!$enabled): ?><div class="flash flash-info"><?= e(__('admin.reviews.disabled')) ?></div><?php endif; ?>
<p style="color:var(--color-muted);font-size:0.8125rem;"><?= e(__('admin.reviews.hint')) ?></p>
<form class="toolbar" method="get">
  <select name="status" aria-label="<?= e(__('common.status')) ?>">
    <option value=""><?= e(__('admin.contact_messages.all_statuses')) ?></option>
    <?php foreach ($statuses as $s): ?><option value="<?= $s ?>"<?= $statusFilter === $s ? ' selected' : '' ?>><?= e(__('admin.reviews.status_' . $s)) ?></option><?php endforeach; ?>
  </select>
  <button class="btn btn-secondary" type="submit"><?= e(__('common.apply')) ?></button>
</form>
<div class="table-scroll"><table class="data-table" aria-label="<?= e($pageTitle) ?>">
  <thead><tr><th scope="col"><?= e(__('order.item')) ?></th><th scope="col"><?= e(__('review.rating')) ?></th><th scope="col"><?= e(__('admin.reviews.comment')) ?></th><th scope="col"><?= e(__('common.status')) ?></th><th scope="col"><?= e(__('common.date')) ?></th><th scope="col"><?= srOnly(__('a11y.actions')) ?></th></tr></thead>
  <tbody>
  <?php foreach ($reviews as $r): ?>
    <tr>
      <td><a href="<?= \ShopRex\Core\Shop::url((int)$r['shop_id']) ?>/product/<?= urlencode($r['slug']) ?>" target="_blank"><?= e($r['product_name']) ?><?= newWindowHint() ?></a> <?= shopTags($r['shop_id']) ?></td>
      <td style="white-space:nowrap;"><span role="img" aria-label="<?= e(__('review.stars', ['n' => (int)$r['rating']])) ?>"><?= str_repeat('★', (int)$r['rating']) . str_repeat('☆', 5 - (int)$r['rating']) ?></span></td>
      <td><strong><?= e($r['author_name']) ?></strong><br><?= nl2br(e($r['review_text'])) ?></td>
      <td><span class="badge badge-<?= $badges[$r['status']] ?>"><?= e(__('admin.reviews.status_' . $r['status'])) ?></span></td>
      <td><?= e(formatLocalDate($r['created_at'])) ?></td>
      <td>
        <form method="post" action="<?= $base ?>/<?= (int)$r['id'] ?>" style="display:inline;">
          <?= csrfField() ?>
          <?php if ($r['status'] !== 'approved'): ?><button class="btn btn-sm" type="submit" name="decision" value="approved"><?= e(__('admin.reviews.approve')) ?><?= srOnly($r['product_name'] . ', ' . $r['author_name']) ?></button><?php endif; ?>
          <?php if ($r['status'] !== 'rejected'): ?><button class="btn btn-sm btn-secondary" type="submit" name="decision" value="rejected"><?= e(__('admin.reviews.reject')) ?><?= srOnly($r['product_name'] . ', ' . $r['author_name']) ?></button><?php endif; ?>
        </form>
        <form method="post" action="<?= $base ?>/<?= (int)$r['id'] ?>" style="display:inline;" data-confirm="<?= e(__('admin.reviews.confirm_delete')) ?>">
          <?= csrfField() ?><button class="btn btn-sm btn-danger" type="submit" name="decision" value="delete"><?= e(__('common.delete')) ?><?= srOnly($r['product_name'] . ', ' . $r['author_name']) ?></button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$reviews): ?><tr><td colspan="6"><?= e(__('admin.reviews.none')) ?></td></tr><?php endif; ?>
  </tbody>
</table></div>
