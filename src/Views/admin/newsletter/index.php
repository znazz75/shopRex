<?php
/**
 * Admin -> Newsletter. Rendered by Controllers\Admin\NewsletterAdminController.
 *
 * @var array<int|string, string> $errors Messages to show
 * @var array<string, mixed>|null $edit Newsletter being written, null for a new one
 * @var array<int, array<string, mixed>> $newsletters From Services\Newsletter::all()
 * @var array<string, int> $counts Language code => number of subscribers
 * @var array<string, string> $languages Enabled languages, code => name
 * @var string $pageTitle Title of the page, also read by the header
 */
$base = rtrim(SITE_URL, '/') . '/admin/newsletter';
$isSent = !empty($edit['sent_at']);
?>
<link rel="stylesheet" href="<?= rtrim(SITE_URL, '/') ?>/assets/vendor/suneditor/suneditor.min.css">
<div class="page-header"><h1><?= e($pageTitle) ?></h1></div>
<?= errorList($errors) ?>
<p><?= e(__('admin.newsletter.subscribers', ['n' => array_sum($counts)])) ?><?php foreach ($counts as $code => $count): ?> · <?= e(withColon($languages[$code] ?? $code)) ?> <?= (int)$count ?><?php endforeach; ?></p>

<div class="card">
  <?php if ($isSent): ?>
    <h2 style="margin-top:0;"><?= e($edit['subject']) ?></h2>
    <p><small><?= e(__('admin.newsletter.sent_at', ['date' => formatLocalDate($edit['sent_at'], true), 'n' => (int)$edit['recipients']])) ?></small></p>
    <div><?= $edit['content'] // written by staff in the editor, trusted like the pages of the shop ?></div>
    <p><a class="btn btn-secondary" href="<?= $base ?>"><?= e(__('admin.newsletter.add')) ?></a></p>
  <?php else: ?>
  <h2 style="margin-top:0;"><?= e(__(empty($edit['id']) ? 'admin.newsletter.add' : 'admin.newsletter.edit')) ?></h2>
  <form method="post" action="<?= $base ?>">
    <?= csrfField() . seenField('newsletter', $edit['id'] ?? null) ?>
    <input type="hidden" name="id" value="<?= e((string)($edit['id'] ?? '')) ?>">
    <div class="form-grid">
      <div class="form-group"><label for="subject"><?= e(__('admin.newsletter.subject')) ?></label><input type="text" id="subject" name="subject" required maxlength="200" value="<?= e($edit['subject'] ?? '') ?>"></div>
      <div class="form-group"><label for="language"><?= e(__('admin.newsletter.to')) ?></label><select id="language" name="language"><option value=""><?= e(__('admin.newsletter.to_all')) ?></option>
        <?php foreach ($languages as $code => $name): ?><option value="<?= e($code) ?>" <?= ($edit['language'] ?? '') === $code ? 'selected' : '' ?>><?= e(__('admin.newsletter.to_language', ['language' => $name, 'n' => $counts[$code] ?? 0])) ?></option><?php endforeach; ?></select></div>
    </div>
    <div class="form-group"><label for="contentField"><?= e(__('admin.pages.content')) ?></label>
      <textarea name="content" id="contentField" rows="14" style="width:100%;font-family:monospace;" data-editor="<?= e(\ShopRex\Services\I18n::current()) ?>"><?= e($edit['content'] ?? '') ?></textarea>
      <small style="color:var(--color-muted);"><?= e(__('admin.newsletter.footer_hint')) ?></small></div>
    <button class="btn" type="submit"><?= e(__('admin.newsletter.save')) ?></button>
    <button class="btn btn-secondary" type="submit" name="action" value="test"><?= e(__('admin.newsletter.test')) ?></button>
    <button class="btn btn-secondary" type="submit" name="action" value="send" data-confirm="<?= e(__('admin.newsletter.confirm_send')) ?>"><?= e(__('admin.newsletter.send')) ?></button>
  </form>
  <?php endif; ?>
</div>

<div class="table-scroll"><table class="data-table" aria-label="<?= e($pageTitle) ?>">
  <thead><tr><th scope="col"><?= e(__('admin.newsletter.subject')) ?></th><th scope="col"><?= e(__('admin.newsletter.to')) ?></th><th scope="col"><?= e(__('common.status')) ?></th><th scope="col"><?= srOnly(__('a11y.actions')) ?></th></tr></thead>
  <tbody>
  <?php foreach ($newsletters as $row): ?>
    <tr>
      <td><a href="<?= $base ?>?edit=<?= (int)$row['id'] ?>"><?= e($row['subject']) ?></a></td>
      <td><?= e($row['language'] === null ? __('admin.newsletter.to_all') : ($languages[$row['language']] ?? $row['language'])) ?></td>
      <td><?= e($row['sent_at'] === null ? __('admin.newsletter.draft') : __('admin.newsletter.sent_at', ['date' => formatLocalDate($row['sent_at']), 'n' => (int)$row['recipients']])) ?><?= $row['waiting'] ? '<br><small>' . e(__('admin.newsletter.waiting', ['n' => $row['waiting']])) . '</small>' : '' ?></td>
      <td><form method="post" action="<?= $base ?>" data-confirm="<?= e(__('admin.newsletter.confirm_delete', ['subject' => $row['subject']])) ?>"><?= csrfField() ?><input type="hidden" name="delete_id" value="<?= (int)$row['id'] ?>"><button class="btn btn-sm btn-danger" type="submit"><?= e(__('common.delete')) ?><?= srOnly($row['subject']) ?></button></form></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$newsletters): ?><tr><td colspan="4"><?= e(__('admin.newsletter.none')) ?></td></tr><?php endif; ?>
  </tbody>
</table></div>

<div class="card" style="margin-top:20px;">
  <h2 style="margin-top:0;"><?= e(__('admin.newsletter.remove_heading')) ?></h2>
  <p style="color:var(--color-muted);font-size:0.8125rem;"><?= e(__('admin.newsletter.remove_hint')) ?></p>
  <form method="post" action="<?= $base ?>"><?= csrfField() ?>
    <div class="form-group" style="max-width:360px;"><label for="remove_email"><?= e(__('common.email')) ?></label><input type="email" id="remove_email" name="remove_email" required></div>
    <button class="btn btn-secondary" type="submit"><?= e(__('admin.newsletter.remove')) ?></button>
  </form>
</div>
<?php /* Turns the textarea with data-editor into a rich-text editor, see assets/js/admin.js. */ ?>
<script src="<?= rtrim(SITE_URL, '/') ?>/assets/vendor/suneditor/suneditor.min.js"></script>
