<?php
/**
 * Admin -> Maintenance: one form for the state of the shop and the texts
 * visitors read while it is closed.
 *
 * @var string $mode Services\Maintenance::MODES value that is selected.
 * @var array<string, array<string, array{title: string, text: string}>> $texts [mode][language][title|text] => text shown to visitors.
 * @var array<string, string> $languages Enabled languages, code => name.
 * @var string[] $errors Validation errors.
 */
use ShopRex\Services\Maintenance;
?>
<div class="page-header"><h1><?= e(__('admin.maintenance')) ?></h1></div>
<?= errorList($errors) ?>

<form method="post" action="<?= rtrim(SITE_URL, '/') ?>/admin/maintenance">
  <?= csrfField() ?>
  <div class="card">
    <fieldset class="choice-group">
    <legend><h2 style="margin:0;"><?= e(__('admin.maintenance.state')) ?></h2></legend>
    <?php foreach (Maintenance::MODES as $option): ?>
      <label class="choice">
        <input type="radio" name="mode" value="<?= e($option) ?>" <?= $option === $mode ? 'checked' : '' ?>>
        <span><strong><?= e(__("admin.maintenance.mode_$option")) ?></strong><br><small><?= e(__("admin.maintenance.mode_{$option}_hint")) ?></small></span>
      </label>
    <?php endforeach; ?>
    </fieldset>
    <button class="btn" type="submit"><?= e(__('common.save')) ?></button>
  </div>

  <?php foreach ($texts as $textMode => $byLanguage): ?>
    <div class="card">
      <h2 style="margin-top:0;"><?= e(__('admin.maintenance.texts_for', ['mode' => __("admin.maintenance.mode_$textMode")])) ?></h2>
      <p style="color:var(--color-muted);font-size:0.8125rem;"><?= e(__('admin.maintenance.texts_hint')) ?><?= $textMode === Maintenance::FULL ? ' ' . e(__('admin.maintenance.texts_hint_full')) : '' ?></p>
      <?php foreach ($byLanguage as $lang => $fields): ?>
        <?php $id = "{$textMode}_$lang"; $name = "texts[$textMode][$lang]"; ?>
        <fieldset class="choice-group">
          <legend><?= e($languages[$lang]) ?></legend>
          <div class="form-group">
            <label for="title_<?= e($id) ?>"><?= e(__('admin.maintenance.title')) ?></label>
            <input type="text" id="title_<?= e($id) ?>" name="<?= e($name) ?>[title]" maxlength="<?= Maintenance::MAX_LENGTH['title'] ?>" value="<?= e($fields['title']) ?>">
          </div>
          <div class="form-group">
            <label for="text_<?= e($id) ?>"><?= e(__('admin.maintenance.text')) ?></label>
            <textarea id="text_<?= e($id) ?>" name="<?= e($name) ?>[text]" rows="4" maxlength="<?= Maintenance::MAX_LENGTH['text'] ?>"><?= e($fields['text']) ?></textarea>
          </div>
        </fieldset>
      <?php endforeach; ?>
    </div>
  <?php endforeach; ?>
  <button class="btn" type="submit"><?= e(__('common.save')) ?></button>
</form>
