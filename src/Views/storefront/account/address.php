<?php
/**
 * Adds or changes one saved address.
 *
 * @var int|null $id Null for a new address.
 * @var array<string, mixed> $address Services\AddressBook::FIELDS and is_default.
 * @var string[] $errors Validation errors.
 */
$labels = ['full_name' => 'checkout.full_name', 'address_line1' => 'checkout.address1', 'address_line2' => 'checkout.address2', 'postal_code' => 'checkout.postal_code', 'city' => 'checkout.city', 'country' => 'checkout.country'];
$purpose = ['full_name' => 'name', 'address_line1' => 'address-line1', 'address_line2' => 'address-line2', 'postal_code' => 'postal-code', 'city' => 'address-level2', 'country' => 'country-name'];
$base = rtrim(SITE_URL, '/') . '/account';
?>
<div class="row justify-content-center">
  <div class="col-md-6">
    <h1 class="h3 mb-3"><?= e(__('profile.address')) ?></h1>
    <?= errorList($errors, 'alert alert-danger') ?>
    <form method="post" action="<?= $base ?>/address">
      <?= csrfField() ?>
      <input type="hidden" name="id" value="<?= (int)$id ?>">
      <?php foreach (\ShopRex\Services\AddressBook::FIELDS as $field => $max): ?>
        <div class="mb-3"><label class="form-label" for="<?= $field ?>"><?= e(__($labels[$field])) ?></label><input class="form-control" type="text" id="<?= $field ?>" name="<?= $field ?>" autocomplete="<?= $purpose[$field] ?>" maxlength="<?= $max ?>" value="<?= e($address[$field] ?? '') ?>" <?= $field === 'address_line2' ? '' : 'required' ?>></div>
      <?php endforeach; ?>
      <div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="is_default" name="is_default" value="1" <?= $address['is_default'] ? 'checked' : '' ?>><label class="form-check-label" for="is_default"><?= e(__('profile.make_default')) ?></label></div>
      <button class="btn btn-primary" type="submit"><?= e(__('common.save')) ?></button>
      <a class="btn btn-outline-secondary" href="<?= $base ?>/profile"><?= e(__('common.cancel')) ?></a>
    </form>
  </div>
</div>
