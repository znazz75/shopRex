<?php
/**
 * Admin -> Pages -> versions of the terms: every text customers have agreed
 * to, with the number of customers and orders it belongs to.
 *
 * @var array<int, array<string, mixed>> $versions All versions, newest first
 * @var array{version: array<string, mixed>, texts: array<int, array<string, mixed>>}|null $shown The version to read, null for none
 * @var string $pageTitle Title of the page, also read by the header
 */
?>
<div class="page-header"><h1><?= e($pageTitle) ?></h1></div>
<p style="color:var(--color-muted);"><?= e(__('admin.terms.versions_hint')) ?></p>

<div class="table-scroll"><table class="data-table" aria-label="<?= e($pageTitle) ?>">
  <thead><tr><th scope="col"><?= e(__('admin.terms.since')) ?></th><th scope="col"><?= e(__('admin.terms.must_accept_short')) ?></th><th scope="col"><?= e(__('admin.terms.notified')) ?></th><th scope="col"><?= e(__('admin.customers')) ?></th><th scope="col"><?= e(__('admin.orders')) ?></th><th scope="col"><?= srOnly(__('a11y.actions')) ?></th></tr></thead>
  <tbody>
  <?php foreach ($versions as $v): ?>
    <tr>
      <td><?= e(formatLocalDate($v['created_at'], true)) ?></td>
      <td><?= e(__($v['must_accept'] ? 'common.yes' : 'common.no')) ?></td>
      <td><?= $v['notified_at'] ? e(formatLocalDate($v['notified_at'], true)) : '&mdash;' ?></td>
      <td><?= (int)$v['customers'] ?></td>
      <td><?= (int)$v['orders'] ?></td>
      <td><a class="btn btn-sm btn-secondary" href="<?= rtrim(SITE_URL, '/') ?>/admin/terms?version=<?= (int)$v['id'] ?>"><?= e(__('admin.terms.read')) ?><?= srOnly(formatLocalDate($v['created_at'], true)) ?></a></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$versions): ?><tr><td colspan="6"><?= e(__('admin.terms.none')) ?></td></tr><?php endif; ?>
  </tbody>
</table></div>

<?php foreach ($shown['texts'] ?? [] as $text): ?>
  <div class="card" lang="<?= e($text['language']) ?>">
    <h2 style="margin-top:0;"><?= e($text['title']) ?> (<?= e($text['language']) ?>, <?= e(formatLocalDate($shown['version']['created_at'], true)) ?>)</h2>
    <?= $text['content'] // trusted HTML, like every page ?>
  </div>
<?php endforeach; ?>
