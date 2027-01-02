<?php
/**
 * Admin -> Shipping: one combined list+edit-form page for shipping
 * methods. Same create-vs-edit-share-one-form pattern as Categories/Tax
 * Rates/Admin Accounts (decided by whether $editMethod is set). Pricing
 * for a method is weight-based (see Services\ShippingCalculator): a set
 * of weight "tiers" (e.g. "up to 2kg = 4.99"), an optional per-extra-kg
 * step price for anything heavier than the highest tier, and an optional
 * free-shipping override once an order crosses a value/quantity
 * threshold.
 *
 * @var array<string, array{name: string, chosen: bool, surcharge: string}> $countries Countries to choose from, empty if the shop only sells at home
 * @var string[] $errors Validation error messages to show above the form.
 * @var array<string, mixed>|null $editMethod The shipping method being edited, or null when the form is in "create new" mode.
 * @var array<string, string> $otherLanguages Languages of the shop besides its own, code => label
 * @var array<string, string> $nameTranslations Names in these languages
 * @var array<int, array<string, mixed>> $editTiers The weight-tier rows (up_to_weight_kg, price) belonging to $editMethod, prefilled into the "Weight Tiers" fieldset below.
 * @var array<int, array<string, mixed>> $methods Every shipping method (with a tier_count and the free-shipping thresholds already joined in), for the table below.
 * @var string $pageTitle Title of the page, also read by the header
 */
?>
<div class="page-header"><h1><?= e(__('admin.shipping')) ?></h1></div>
<?= errorList($errors) ?>

<div class="card">
  <h2 style="margin-top:0;"><?= !empty($editMethod['id']) ? e(__('admin.shipping.edit_title')) : e(__('admin.shipping.add_title')) ?></h2>
  <form method="post" action="<?= rtrim(SITE_URL, '/') ?>/admin/shipping" id="shippingForm">
    <?= csrfField() . seenField('shipping', $editMethod['id'] ?? null) ?>
    <input type="hidden" name="id" value="<?= e($editMethod['id'] ?? '') ?>">
    <div class="form-grid">
      <div class="form-group"><label for="name"><?= e(__('admin.shipping.method_name')) ?></label><input type="text" id="name" name="name" required placeholder="<?= e(__('admin.shipping.method_name_placeholder')) ?>" value="<?= e($editMethod['name'] ?? '') ?>"></div>
      <div class="form-group"><label for="sort_order"><?= e(__('admin.shipping.sort_order')) ?></label><input type="number" id="sort_order" name="sort_order" value="<?= e($editMethod['sort_order'] ?? '0') ?>"></div>
    <?php foreach ($otherLanguages as $code => $label): ?>
      <div class="form-group"><label for="name_<?= e($code) ?>"><?= e(__('admin.categories.name_lang_label', ['lang' => $label])) ?></label><input type="text" id="name_<?= e($code) ?>" name="name_translations[<?= e($code) ?>]" maxlength="150" placeholder="<?= e($editMethod['name'] ?? '') ?>" value="<?= e($nameTranslations[$code] ?? '') ?>"></div>
    <?php endforeach; ?>
    </div>
    <div class="form-group">
      <label><input type="checkbox" name="is_active" value="1" style="width:auto;" <?= ($editMethod['is_active'] ?? 1) ? 'checked' : '' ?>> <?= e(__('common.active')) ?></label>
    </div>
    <div class="form-group">
      <label><input type="checkbox" name="is_pickup" value="1" style="width:auto;" <?= !empty($editMethod['is_pickup']) ? 'checked' : '' ?>> <?= e(__('admin.shipping.is_pickup')) ?></label>
    </div>

    <fieldset>
      <legend><?= e(__('admin.shipping.weight_tiers')) ?></legend>
      <p style="color:var(--color-muted);font-size:0.8125rem;margin-top:0;"><?= e(__('admin.shipping.weight_tiers_hint')) ?></p>
      <?php /* Each row is one weight bracket ("up to X kg costs Y"); tier_up_to[]/tier_price[] submit as parallel arrays the controller zips back together into rows. The add/remove buttons below are plain client-side JS (see the <script> block at the bottom of this file) - no tier is actually saved until the whole form is submitted. */ ?>
      <div id="tierRows">
        <?php foreach ($editTiers as $tier): ?>
          <div class="form-grid tier-row" style="align-items:end;">
            <div class="form-group"><label><?= e(__('admin.shipping.up_to_weight')) ?></label><input aria-label="<?= e(__('admin.shipping.up_to_weight')) ?>" type="number" step="0.01" min="0" name="tier_up_to[]" value="<?= e($tier['up_to_weight_kg']) ?>"></div>
            <div class="form-group"><label><?= e(__('admin.shipping.tier_price')) ?></label><input aria-label="<?= e(__('admin.shipping.tier_price')) ?>" type="number" step="0.01" min="0" name="tier_price[]" value="<?= e($tier['price']) ?>"></div>
            <div class="form-group"><button type="button" class="btn btn-sm btn-secondary" onclick="removeTierRow(this)"><?= e(__('common.delete')) ?></button></div>
          </div>
        <?php endforeach; ?>
      </div>
      <button type="button" class="btn btn-sm btn-secondary" onclick="addTierRow();focusLastRow(this)"><?= e(__('admin.shipping.add_tier')) ?></button>
    </fieldset>

    <?php /* Applies only past the heaviest weight tier defined above - e.g. "add 1.50 for every extra 1kg beyond the last tier's cutoff" - so very heavy orders scale linearly instead of needing an endless list of tiers. */ ?>
    <fieldset>
      <legend><?= e(__('admin.shipping.extra_step_legend')) ?></legend>
      <p style="color:var(--color-muted);font-size:0.8125rem;margin-top:0;"><?= e(__('admin.shipping.extra_step_hint')) ?></p>
      <div class="form-grid">
        <div class="form-group"><label for="extra_weight_step_kg"><?= e(__('admin.shipping.extra_step_kg')) ?></label><input type="number" step="0.01" min="0" id="extra_weight_step_kg" name="extra_weight_step_kg" value="<?= e($editMethod['extra_weight_step_kg'] ?? '') ?>"></div>
        <div class="form-group"><label for="extra_weight_step_price"><?= e(__('admin.shipping.extra_step_price')) ?></label><input type="number" step="0.01" min="0" id="extra_weight_step_price" name="extra_weight_step_price" value="<?= e($editMethod['extra_weight_step_price'] ?? '') ?>"></div>
      </div>
    </fieldset>

    <?php /* Optional override: once an order's value and/or item quantity crosses either threshold, this method becomes free regardless of the weight tiers/extra-step price above. Leaving both blank means no free-shipping rule for this method. */ ?>
    <fieldset>
      <legend><?= e(__('admin.shipping.free_shipping_legend')) ?></legend>
      <p style="color:var(--color-muted);font-size:0.8125rem;margin-top:0;"><?= e(__('admin.shipping.free_shipping_hint')) ?></p>
      <div class="form-grid">
        <div class="form-group"><label for="free_shipping_min_order_value"><?= e(__('admin.shipping.free_min_value')) ?></label><input type="number" step="0.01" min="0" id="free_shipping_min_order_value" name="free_shipping_min_order_value" value="<?= e($editMethod['free_shipping_min_order_value'] ?? '') ?>"></div>
        <div class="form-group"><label for="free_shipping_min_quantity"><?= e(__('admin.shipping.free_min_qty')) ?></label><input type="number" min="1" id="free_shipping_min_quantity" name="free_shipping_min_quantity" value="<?= e($editMethod['free_shipping_min_quantity'] ?? '') ?>"></div>
      </div>
    </fieldset>

    <?php if ($countries): // Admin -> Countries & Currencies ?>
    <fieldset>
      <legend><?= e(__('admin.shipping.countries')) ?></legend>
      <p style="color:var(--color-muted);font-size:0.8125rem;margin-top:0;"><?= e(__('admin.shipping.countries_hint')) ?></p>
      <input type="hidden" name="countries_sent" value="1">
      <div class="form-grid">
      <?php foreach ($countries as $code => $country): ?>
        <div class="form-group">
          <label><input type="checkbox" name="countries[<?= e($code) ?>][chosen]" value="1" style="width:auto;" <?= $country['chosen'] ? 'checked' : '' ?>> <?= e($country['name']) ?></label>
          <input type="number" step="0.01" min="0" name="countries[<?= e($code) ?>][surcharge]" aria-label="<?= e($country['name'] . ': ' . __('admin.shipping.surcharge')) ?>" placeholder="<?= e(__('admin.shipping.surcharge')) ?>" value="<?= (float)$country['surcharge'] > 0 ? e($country['surcharge']) : '' ?>">
        </div>
      <?php endforeach; ?>
      </div>
    </fieldset>
    <?php endif; ?>

    <button class="btn" type="submit"><?= e(__('admin.shipping.save')) ?></button>
    <?php if (!empty($editMethod['id'])): ?><a class="btn btn-secondary" href="<?= rtrim(SITE_URL, '/') ?>/admin/shipping"><?= e(__('common.cancel')) ?></a><?php endif; ?>
  </form>
</div>

<div class="table-scroll"><table class="data-table" aria-label="<?= e($pageTitle) ?>">
  <thead><tr><th scope="col"><?= e(__('admin.shipping.method_name')) ?></th><th scope="col"><?= e(__('common.status')) ?></th><th scope="col"><?= e(__('admin.shipping.weight_tiers')) ?></th><th scope="col"><?= e(__('admin.shipping.free_shipping_legend')) ?></th><th scope="col"><?= srOnly(__('a11y.actions')) ?></th></tr></thead>
  <tbody>
  <?php foreach ($methods as $m): ?>
    <tr>
      <td><?= e($m['name']) ?></td>
      <td><span class="badge badge-<?= $m['is_active'] ? 'completed' : 'cancelled' ?>"><?= $m['is_active'] ? e(__('common.active')) : e(__('admin.admins.disabled')) ?></span></td>
      <td><?= (int)$m['tier_count'] ?></td>
      <td>
        <?php /* Summarize whichever free-shipping thresholds are set for this method (value and/or quantity can both be set, either, or neither); an em-dash when the method has no free-shipping rule at all. */ ?>
        <?php if ($m['free_shipping_min_order_value'] !== null): ?>
          <?= e(__('admin.shipping.free_summary_value', ['value' => formatPrice((float)$m['free_shipping_min_order_value'])])) ?><br>
        <?php endif; ?>
        <?php if ($m['free_shipping_min_quantity'] !== null): ?>
          <?= e(__('admin.shipping.free_summary_qty', ['n' => $m['free_shipping_min_quantity']])) ?>
        <?php endif; ?>
        <?php if ($m['free_shipping_min_order_value'] === null && $m['free_shipping_min_quantity'] === null): ?>&mdash;<?php endif; ?>
      </td>
      <td>
        <a class="btn btn-sm btn-secondary" href="<?= rtrim(SITE_URL, '/') ?>/admin/shipping?edit=<?= (int)$m['id'] ?>"><?= e(__('common.edit')) ?><?= srOnly($m['name']) ?></a>
        <form method="post" action="<?= rtrim(SITE_URL, '/') ?>/admin/shipping" style="display:inline;" data-confirm="<?= e(__('admin.shipping.confirm_delete', ['name' => $m['name']])) ?>">
          <?= csrfField() ?>
          <input type="hidden" name="delete_id" value="<?= (int)$m['id'] ?>">
          <button class="btn btn-sm btn-danger" type="submit"><?= e(__('common.delete')) ?><?= srOnly($m['name']) ?></button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php /* Empty-state row when no shipping methods have been configured yet. */ ?>
  <?php if (empty($methods)): ?><tr><td colspan="5"><?= e(__('admin.shipping.none_yet')) ?></td></tr><?php endif; ?>
  </tbody>
</table></div>

<script>
  // Client-side only: dynamically adds/removes weight-tier input rows inside
  // the "Weight Tiers" fieldset above before the form is ever submitted.
  // Nothing here talks to the server - the whole form (including any rows
  // added/removed here) is saved together on submit.
  function addTierRow() {
    var container = document.getElementById('tierRows');
    var row = document.createElement('div');
    row.className = 'form-grid tier-row';
    row.style.alignItems = 'end';
    row.innerHTML =
      '<div class="form-group"><label><?= e(__('admin.shipping.up_to_weight')) ?></label><input aria-label="<?= e(__('admin.shipping.up_to_weight')) ?>" type="number" step="0.01" min="0" name="tier_up_to[]"></div>' +
      '<div class="form-group"><label><?= e(__('admin.shipping.tier_price')) ?></label><input aria-label="<?= e(__('admin.shipping.tier_price')) ?>" type="number" step="0.01" min="0" name="tier_price[]"></div>' +
      '<div class="form-group"><button type="button" class="btn btn-sm btn-secondary" onclick="removeTierRow(this)"><?= e(__('common.delete')) ?><?= srOnly($m['name']) ?></button></div>';
    container.appendChild(row);
  }
  function removeTierRow(btn) {
    var rows = document.querySelectorAll('.tier-row');
    // Never remove the very last row entirely (an empty tierRows container
    // would break the add-another-row layout) - just blank its inputs out
    // instead so there's always at least one row to type into.
    if (rows.length <= 1) {
      btn.closest('.tier-row').querySelectorAll('input').forEach(function (i) { i.value = ''; });
      return;
    }
    removeRow(btn);
  }
</script>
