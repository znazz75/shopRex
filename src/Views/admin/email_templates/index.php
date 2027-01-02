<?php
/**
 * Admin -> Email Templates: one page serving two very different views
 * depending on whether a template is currently being edited - a list of
 * every template's customization status (default view), or a rich-text
 * (SunEditor) editor for one specific template+language combination (when
 * $editKey is set). Each template can be customized independently per
 * language; a language that hasn't been customized just falls back to the
 * shop's built-in default wording for that email.
 *
 * @var string      $lang Which language is currently being viewed/edited.
 * @var array<string, string> $availableLangs Enabled languages as [code => label], for the language tab bar.
 * @var array<string, array{label: string, tokens: string[], has_subject: bool}> $templateKeys Every email template this shop sends, keyed by an internal id, each with a 'label', 'tokens' (the {{placeholder}} names available in that email, e.g. {{customer_name}}), and 'has_subject' (some templates, like a plain notification, might not need a customizable subject line).
 * @var string|null $editKey Which template is currently being edited (a key into $templateKeys), or null when showing the list view instead.
 * @var array<string, mixed>|null $current The template+language combination's saved override (subject/body_html), or null/empty when it's still using the built-in default - only meaningful when $editKey is set.
 * @var array<string, array<string, bool>> $existing Map of template key => language code => whether the text was changed.
 * @var string[] $errors Validation error messages to show above the page.
 * @var string $pageTitle Title of the page, also read by the header
 */
$base = rtrim(SITE_URL, '/') . '/admin/email-templates';
?>
<link rel="stylesheet" href="<?= rtrim(SITE_URL, '/') ?>/assets/vendor/suneditor/suneditor.min.css">

<div class="page-header"><h1><?= e(__('admin.email_templates')) ?></h1></div>
<?= errorList($errors) ?>

<?php /* Same "only show if there's a choice" language tab pattern used elsewhere in the admin (e.g. Categories) - switching languages here reloads the list/editor scoped to that language, since templates are customized per language independently. */ ?>
<?php if (count($availableLangs) > 1): ?>
<div class="toolbar">
  <?php foreach ($availableLangs as $code => $label): ?>
    <a class="btn <?= $code === $lang ? '" aria-current="true' : 'btn-secondary' ?>" href="<?= e($base) ?>?lang=<?= e($code) ?>"><?= e($label) ?></a>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php /* Two entirely different bodies for this one page - the rich-text editor when a specific template is being edited, or the summary list otherwise. Only one branch ever renders. */ ?>
<?php if ($editKey && $current): ?>
  <div class="card">
    <h2 style="margin-top:0;"><?= e($templateKeys[$editKey]['label']) ?> (<?= e($availableLangs[$lang]) ?>)</h2>
    <?php /* Shows which {{token}} placeholders this specific email supports (e.g. {{customer_name}}, {{order_number}}) - Mailer::render() substitutes these when actually sending, so this is just a reference list telling the admin what's available to use in the body/subject below. */ ?>
    <p style="color:var(--color-muted);font-size:0.8125rem;">
      <?= e(__('admin.email_templates.available_tokens')) ?> <?php foreach ($templateKeys[$editKey]['tokens'] as $t): ?><code>{{<?= e($t) ?>}}</code> <?php endforeach; ?>
    </p>
    <form method="post" action="<?= e($base) ?>" id="templateForm">
      <?= csrfField() . seenField('email_template', $editKey, $lang) ?>
      <input type="hidden" name="template_key" value="<?= e($editKey) ?>">
      <input type="hidden" name="language" value="<?= e($lang) ?>">
      <?php /* Not every template has a customizable subject (e.g. some emails' subject is fixed/computed) - only rendered when this template's metadata says it has one. */ ?>
      <?php if ($templateKeys[$editKey]['has_subject']): ?>
        <div class="form-group">
          <label for="subject"><?= e(__('admin.email_templates.subject')) ?></label>
          <input type="text" id="subject" name="subject" value="<?= e($current['subject'] ?? '') ?>">
        </div>
      <?php endif; ?>
      <?php /* Real HTML and trusted, like the pages (see claude_architecture.md's Security posture section). _header/_footer are HTML fragments (the header opens a <div> the footer closes) - a rich-text editor "repairs" them and loses the content, so those two are edited as source. */ ?>
      <?php $asSource = str_starts_with($editKey, '_'); ?>
      <div class="form-group">
        <label for="contentField"><?= e(__('admin.email_templates.body')) ?></label>
        <textarea name="body_html" id="contentField" rows="12" style="width:100%;font-family:monospace;" <?= $asSource ? '' : 'data-editor="' . e(\ShopRex\Services\I18n::current()) . '"' ?>><?= e($current['body_html'] ?? '') ?></textarea>
      </div>
      <button class="btn" type="submit"><?= e(__('admin.email_templates.save_template')) ?></button>
      <a class="btn btn-secondary" href="<?= e($base) ?>?lang=<?= e($lang) ?>"><?= e(__('common.cancel')) ?></a>
    </form>
  </div>
  <?php /* Turns the textarea with data-editor into a rich-text editor, see assets/js/admin.js. */ ?>
  <script src="<?= rtrim(SITE_URL, '/') ?>/assets/vendor/suneditor/suneditor.min.js"></script>
  <?php if (is_file(__DIR__ . '/../../../../assets/vendor/suneditor/lang/' . basename($uiLang = \ShopRex\Services\I18n::current()) . '.js')): ?><script src="<?= rtrim(SITE_URL, '/') ?>/assets/vendor/suneditor/lang/<?= e($uiLang) ?>.js"></script><?php endif; ?>
<?php else: ?>
  <div class="table-scroll"><table class="data-table" aria-label="<?= e($pageTitle) ?>">
    <thead><tr><th scope="col"><?= e(__('admin.email_templates.template')) ?></th><th scope="col"><?= e(__('common.status')) ?></th><th scope="col"><?= srOnly(__('a11y.actions')) ?></th></tr></thead>
    <tbody>
    <?php foreach ($templateKeys as $key => $meta): ?>
      <tr>
        <td><?= e($meta['label']) ?></td>
        <td><?= !empty($existing[$key][$lang]) ? '<span class="badge badge-completed">' . e(__('admin.email_templates.customized')) . '</span>' : '<span class="badge badge-pending">' . e(__('admin.email_templates.using_default')) . '</span>' ?></td>
        <td><a class="btn btn-sm btn-secondary" href="<?= e($base) ?>?key=<?= urlencode($key) ?>&amp;lang=<?= e($lang) ?>"><?= e(__('common.edit')) ?><?= srOnly($meta['label']) ?></a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
<?php endif; ?>
