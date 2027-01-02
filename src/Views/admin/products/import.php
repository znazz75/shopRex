<?php
/**
 * CSV import of products - see Controllers\Admin\ProductCsvController.
 *
 * @var array|null  $preview Result of Services\ProductCsv::preview(), or null before a file was checked.
 * @var string|null $error
 * @var string[]    $columns Column names the import knows.
 */
$base = rtrim(SITE_URL, '/') . '/admin/products';
$show = fn ($value) => $value === null || $value === '' ? '–' : mb_strimwidth((string)$value, 0, 60, '…');
$badges = ['new' => 'completed', 'changed' => 'processing', 'same' => 'pending', 'error' => 'failed'];
?>
<div class="page-header"><h1><?= e(__('admin.import.title')) ?></h1><a class="btn btn-secondary" href="<?= $base ?>"><?= e(__('admin.products')) ?></a></div>
<?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>

<?php if ($preview): ?>
<div class="card">
  <h2 style="margin-top:0;"><?= e(__('admin.import.preview')) ?></h2>
  <p><?= e(__('admin.import.summary', ['new' => $preview['new'], 'changed' => $preview['changed'], 'same' => $preview['same'], 'errors' => $preview['errors']])) ?></p>
  <?php if ($preview['new'] + $preview['changed']): ?>
  <form method="post" action="<?= $base ?>/import">
    <?= csrfField() ?>
    <button class="btn" type="submit" name="confirm" value="1"><?= e(__('admin.import.confirm')) ?></button>
  </form>
  <?php endif; ?>
</div>
<table class="data-table">
  <thead><tr><th><?= e(__('admin.import.line')) ?></th><th><?= e(__('admin.dashboard.sku')) ?></th><th><?= e(__('admin.products.name')) ?></th><th><?= e(__('common.status')) ?></th><th><?= e(__('admin.import.changes')) ?></th></tr></thead>
  <tbody>
  <?php foreach (array_slice(array_filter($preview['rows'], fn ($r) => $r['state'] !== 'same'), 0, 500) as $row): ?>
    <tr>
      <td><?= (int)$row['line'] ?></td><td><?= e($row['sku']) ?></td><td><?= e($row['name']) ?></td>
      <td><span class="badge badge-<?= $badges[$row['state']] ?>"><?= e(__('admin.import.state_' . $row['state'])) ?></span></td>
      <td><?php if ($row['errors']): ?><?= e(implode(' ', $row['errors'])) ?><?php elseif ($row['state'] === 'changed'): ?>
        <?php foreach ($row['changes'] as $column => [$old, $new]): ?><div><small><?= e(withColon($column)) ?> <?= e($show($old)) ?> → <strong><?= e($show($new)) ?></strong></small></div><?php endforeach; ?>
      <?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>

<div class="card">
  <p><?= e(__('admin.import.hint')) ?></p>
  <p style="font-size:13px;"><?= e(__('admin.import.columns')) ?> <code><?= e(implode(', ', $columns)) ?></code></p>
  <form method="post" action="<?= $base ?>/import" enctype="multipart/form-data">
    <?= csrfField() ?>
    <div class="form-group"><label for="file"><?= e(__('admin.import.file')) ?></label><input type="file" id="file" name="file" accept=".csv,text/csv" required></div>
    <button class="btn<?= $preview ? ' btn-secondary' : '' ?>" type="submit"><?= e(__('admin.import.check')) ?></button>
  </form>
</div>
