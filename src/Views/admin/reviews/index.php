<?php
/**
 * @var array[]  $reviews      Rows of product_reviews plus product_name and slug.
 * @var string[] $statuses
 * @var string   $statusFilter
 * @var bool     $enabled      Whether the shop shows reviews at all (Settings).
 */
$base = rtrim(SITE_URL, '/') . '/admin/reviews';
$badges = ['pending' => 'pending', 'approved' => 'completed', 'rejected' => 'cancelled'];
?>
<div class="page-header"><h1><?= e(__('admin.reviews')) ?></h1></div>
<?php if (!$enabled): ?><div class="flash flash-info"><?= e(__('admin.reviews.disabled')) ?></div><?php endif; ?>
<p style="color:var(--color-muted);font-size:13px;"><?= e(__('admin.reviews.hint')) ?></p>
<form class="toolbar" method="get">
  <select name="status" onchange="this.form.submit()" aria-label="<?= e(__('common.status')) ?>">
    <option value=""><?= e(__('admin.contact_messages.all_statuses')) ?></option>
    <?php foreach ($statuses as $s): ?><option value="<?= $s ?>"<?= $statusFilter === $s ? ' selected' : '' ?>><?= e(__('admin.reviews.status_' . $s)) ?></option><?php endforeach; ?>
  </select>
</form>
<table class="data-table">
  <thead><tr><th><?= e(__('order.item')) ?></th><th><?= e(__('review.rating')) ?></th><th><?= e(__('admin.reviews.comment')) ?></th><th><?= e(__('common.status')) ?></th><th><?= e(__('common.date')) ?></th><th></th></tr></thead>
  <tbody>
  <?php foreach ($reviews as $r): ?>
    <tr>
      <td><a href="<?= rtrim(SITE_URL, '/') ?>/product/<?= urlencode($r['slug']) ?>" target="_blank"><?= e($r['product_name']) ?></a></td>
      <td style="white-space:nowrap;"><?= str_repeat('★', (int)$r['rating']) . str_repeat('☆', 5 - (int)$r['rating']) ?></td>
      <td><strong><?= e($r['author_name']) ?></strong><br><?= nl2br(e($r['review_text'])) ?></td>
      <td><span class="badge badge-<?= $badges[$r['status']] ?>"><?= e(__('admin.reviews.status_' . $r['status'])) ?></span></td>
      <td><?= e(formatLocalDate($r['created_at'])) ?></td>
      <td>
        <form method="post" action="<?= $base ?>/<?= (int)$r['id'] ?>" style="display:inline;">
          <?= csrfField() ?>
          <?php if ($r['status'] !== 'approved'): ?><button class="btn btn-sm" type="submit" name="decision" value="approved"><?= e(__('admin.reviews.approve')) ?></button><?php endif; ?>
          <?php if ($r['status'] !== 'rejected'): ?><button class="btn btn-sm btn-secondary" type="submit" name="decision" value="rejected"><?= e(__('admin.reviews.reject')) ?></button><?php endif; ?>
        </form>
        <form method="post" action="<?= $base ?>/<?= (int)$r['id'] ?>" style="display:inline;" data-confirm="<?= e(__('admin.reviews.confirm_delete')) ?>">
          <?= csrfField() ?><button class="btn btn-sm btn-danger" type="submit" name="decision" value="delete"><?= e(__('common.delete')) ?></button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$reviews): ?><tr><td colspan="6"><?= e(__('admin.reviews.none')) ?></td></tr><?php endif; ?>
  </tbody>
</table>
