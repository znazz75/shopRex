<?php
/**
 * The fields for a company, in the registration and in the profile.
 *
 * @var array<string, mixed> $values What to fill in: company, vat_id, buyer_reference
 */
?>
<div class="mb-3"><label class="form-label" for="company"><?= e(__('company.name')) ?></label><input class="form-control" type="text" id="company" name="company" maxlength="150" autocomplete="organization" value="<?= e($values['company'] ?? '') ?>"></div>
<div class="mb-3"><label class="form-label" for="vat_id"><?= e(__('company.vat_id')) ?></label><input class="form-control" type="text" id="vat_id" name="vat_id" maxlength="30" value="<?= e($values['vat_id'] ?? '') ?>"></div>
<div class="mb-3"><label class="form-label" for="buyer_reference"><?= e(__('company.reference')) ?></label><input class="form-control" type="text" id="buyer_reference" name="buyer_reference" maxlength="50" aria-describedby="buyer_reference_hint" value="<?= e($values['buyer_reference'] ?? '') ?>">
  <div class="form-text" id="buyer_reference_hint"><?= e(__('company.reference_hint')) ?></div></div>
