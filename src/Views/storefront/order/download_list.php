<?php
/**
 * The downloads of an order, on its page and behind the link in the email.
 *
 * @var ShopRex\Models\Order $order
 * @var string  $downloadState See Services\Downloads::state()
 * @var array<int, array<string, mixed>> $downloadFiles See Services\Downloads::forOrder()
 * @var array<int, array{id: int, name: string, keys: string[], missing: int}> $licenseKeys See Services\Downloads::keysOf()
 */
?>
<?php if ($downloadState !== 'open'): ?>
  <p class="alert alert-info"><?= e(__('download.' . $downloadState)) ?></p>
<?php elseif (!$downloadFiles && !$licenseKeys): ?>
  <p class="alert alert-warning"><?= e(__('download.no_files')) ?></p>
<?php elseif ($downloadFiles): ?>
  <ul class="list-group mb-2">
    <?php foreach ($downloadFiles as $file): ?>
      <li class="list-group-item d-flex flex-wrap gap-2 justify-content-between align-items-center">
        <span class="text-break"><strong><?= e($file['product_name']) ?></strong><?= $file['option_summary'] ? ' (' . e($file['option_summary']) . ')' : '' ?><br>
          <small class="text-secondary"><?= e($file['file_name']) ?> · <?= e(formatFileSize((int)$file['file_size'])) ?><?= $file['left'] !== null ? ' · ' . e(__('download.left', ['n' => $file['left']])) : '' ?></small></span>
        <?php if ($file['left'] !== 0): ?>
        <a class="btn btn-primary btn-sm" rel="nofollow" href="<?= e(rtrim(SITE_URL, '/') . "/download/{$order->downloadToken}/{$file['item_id']}/{$file['file_id']}") ?>" aria-label="<?= e(withColon(__('download.button')) . ' ' . $file['file_name']) ?>"><i class="bi bi-download me-1" aria-hidden="true"></i><?= e(__('download.button')) ?></a>
        <?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>
  <p class="small text-secondary"><?= e($order->downloadsUntil ? __('download.until', ['date' => formatLocalDate($order->downloadsUntil)]) : __('download.for_ever')) ?></p>
<?php endif; ?>
<?php foreach ($licenseKeys as $line): ?>
  <p class="mb-1"><i class="bi bi-key me-1" aria-hidden="true"></i><strong><?= e(withColon(__('license.keys_for', ['product' => $line['name']]))) ?></strong></p>
  <?php if ($line['keys']): ?><ul class="list-unstyled ms-4"><?php foreach ($line['keys'] as $key): ?><li><code class="fs-6 text-break user-select-all"><?= e($key) ?></code></li><?php endforeach; ?></ul><?php endif; ?>
  <?php if ($line['missing']): ?><p class="ms-4 text-secondary"><?= e(__('license.missing', ['n' => $line['missing']])) ?></p><?php endif; ?>
<?php endforeach; ?>
