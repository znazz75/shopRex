<?php
/**
 * Admin -> Products -> add/edit form. One big form covering the product's
 * core fields, price/tax entry, discount scheduling, an availability
 * window, legal/warranty fields, image management (linked out, not
 * inline), and up to two option groups (e.g. "Size"/"Color") with their
 * generated stock-tracked variant combinations. Same create-vs-edit
 * pattern as the simpler admin pages: $id is null and $product is null
 * when creating; both are set when editing.
 *
 * The fields of every enabled language are always part of the page, only
 * hidden for inactive language tabs, so that all of them are submitted.
 * Options and variants are edited by assets/js/product-options.js, which
 * puts them into one hidden JSON field (see Services\ProductOptions): that
 * way any number of combinations arrives (PHP stops reading after 1000
 * fields), and nothing is lost if the page is shown again with an error.
 *
 * @var array<int, array{group: int|null, quantity: int, price: float}> $tiers Tier prices as typed in
 * @var bool $hasTiers Whether tier prices are switched on
 * @var bool $hasMinimums Whether minimum quantities are switched on
 * @var array<int, string> $customerGroups Id => name, empty if groups are switched off
 * @var int|null   $id The product's id, or null when creating a new product (nothing to edit-link to yet, e.g. images).
 * @var array<string, mixed>|null $product The product row being edited (default-language content only - translations live separately, see $productTranslations), or null when creating.
 * @var array{groups: array<int, array<string, mixed>>, variants: array<int, array<string, mixed>>} $options Options and variants, see Services\ProductOptions.
 * @var array<int, array<string, mixed>> $images The product's images, to choose one for a combination.
 * @var array<int, array<string, mixed>> $files Files of a digital product, and those waiting on the server:
 * @var string[]   $incoming
 * @var array<int, array<string, mixed>> $categories Every category, flattened with a 'depth' key, for the category dropdown.
 * @var array<string, string> $availableLangs Enabled languages as [code => label], for the per-language tabs.
 * @var string     $defaultLang The shop's default/primary language - its fields are the real product/product_options columns; every other language is a translation overlay (see claude_architecture.md).
 * @var string[] $otherLanguages $availableLangs minus $defaultLang (kept as a separate variable for convenience, even though most loops below just filter $availableLangs by comparing to $defaultLang directly).
 * @var array<string, array<string, mixed>> $productTranslations Existing translated name/short_description/description per language code, for the non-default-language tabs.
 * @var array<int, array<string, mixed>> $taxRates Every configured tax rate, for the tax-rate dropdown (only shown when $vatEnabled).
 * @var bool       $vatEnabled Whether the shop charges VAT at all - see vatIsEnabled() elsewhere; hides tax-related fields entirely when false.
 * @var array<int|string, string> $errors Validation error messages to show above the form.
 * @var string $pageTitle Title of the page, also read by the header
 */
// One form action handles both create and edit - POSTing to .../create vs
// .../{id}/edit is how the controller tells the two cases apart (there's
// no hidden "id" input like the simpler admin pages use for this).
$actionUrl = rtrim(SITE_URL, '/') . '/admin/products' . ($id ? '/' . $id . '/edit' : '/create');
?>
<div class="page-header"><h1><?= e($pageTitle) ?></h1></div>
<?= errorList($errors) ?>

<form method="post" action="<?= e($actionUrl) ?>" enctype="multipart/form-data">
  <?= csrfField() . seenField('product', $product['id'] ?? null) ?>
  <div class="card">
    <div class="form-group"><label for="sku"><?= e(__('admin.dashboard.sku')) ?></label><input type="text" id="sku" name="sku" required value="<?= e($product['sku'] ?? '') ?>"></div>

    <?php /* Tab buttons only needed when there's more than one language to switch between - clicking one is pure client-side JS (see the "lang-tab-btn" script further down), no page reload. */ ?>
    <?php if (count($availableLangs) > 1): ?>
      <div class="lang-tabs" role="group" aria-label="<?= e(__('nav.language')) ?>">
        <?php foreach ($availableLangs as $code => $label): ?>
          <button type="button" class="btn btn-sm lang-tab-btn <?= $code === $defaultLang ? '' : 'btn-secondary' ?>" data-lang-tab="<?= e($code) ?>" aria-pressed="<?= $code === $defaultLang ? 'true' : 'false' ?>"><?= e($label) ?></button>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php /* One panel per enabled language, all rendered into the page at once - only the default language's panel starts visible (the others are display:none, NOT removed from the DOM), so every language's inputs still submit with the form regardless of which tab was showing when Save was clicked. This is what makes the "always resubmit every language" behavior described in this file's top docblock work. */ ?>
    <?php foreach ($availableLangs as $code => $label): ?>
      <div data-lang-panel="<?= e($code) ?>" <?= $code === $defaultLang ? '' : 'style="display:none;"' ?>>
        <?php /* Default language writes straight to the product's own name/short_description/description columns; every other language writes to the *_translations[$code] arrays instead, which the controller uses to update the separate product_translations table (see claude_architecture.md's "Product/option translation" section). */ ?>
        <?php if ($code === $defaultLang): ?>
          <div class="form-group"><label for="name"><?= e(__('admin.products.name')) ?></label><input type="text" id="name" name="name" required value="<?= e($product['name'] ?? '') ?>"></div>
          <div class="form-group"><label for="short_description"><?= e(__('admin.product_edit.short_description')) ?></label><input type="text" id="short_description" name="short_description" value="<?= e($product['short_description'] ?? '') ?>"></div>
          <div class="form-group"><label for="description"><?= e(__('product.description')) ?></label><textarea id="description" name="description" rows="4"><?= e($product['description'] ?? '') ?></textarea></div>
        <?php else: ?>
          <p style="color:var(--color-muted);font-size:0.8125rem;margin-top:0;"><?= e(__('admin.product_edit.translation_hint', ['lang' => $availableLangs[$defaultLang]])) ?></p>
          <div class="form-group">
            <label for="name_translations_<?= e($code) ?>"><?= e(__('admin.products.name')) ?></label>
            <input type="text" id="name_translations_<?= e($code) ?>" name="name_translations[<?= e($code) ?>]" value="<?= e($productTranslations[$code]['name'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label for="short_description_translations_<?= e($code) ?>"><?= e(__('admin.product_edit.short_description')) ?></label>
            <input type="text" id="short_description_translations_<?= e($code) ?>" name="short_description_translations[<?= e($code) ?>]" value="<?= e($productTranslations[$code]['short_description'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label for="description_translations_<?= e($code) ?>"><?= e(__('product.description')) ?></label>
            <textarea id="description_translations_<?= e($code) ?>" name="description_translations[<?= e($code) ?>]" rows="4"><?= e($productTranslations[$code]['description'] ?? '') ?></textarea>
          </div>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>

    <div class="form-grid">
      <div class="form-group">
        <label for="category_id"><?= e(__('admin.products.category')) ?></label>
        <select id="category_id" name="category_id">
          <option value="">-- <?= e(__('common.none')) ?> --</option>
          <?php foreach ($categories as $cat): ?>
            <option value="<?= (int)$cat['id'] ?>" <?= (($product['category_id'] ?? null) == $cat['id']) ? 'selected' : '' ?>>
              <?= str_repeat('&mdash; ', $cat['depth']) ?><?= e($cat['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label for="status"><?= e(__('common.status')) ?></label>
        <select id="status" name="status">
          <?php foreach (['active', 'draft', 'archived'] as $s): ?>
            <option value="<?= $s ?>" <?= (($product['status'] ?? 'active') === $s) ? 'selected' : '' ?>><?= e(__('admin.product_edit.status_' . $s)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <?php
    // --- Figuring out what to prefill into the price/tax fieldset below ---
    // A brand-new product (no tax_rate_id saved yet) defaults to whichever
    // tax rate is marked "is_default" in Settings, rather than leaving the
    // dropdown on an arbitrary first option.
    $currentTaxRateId = $product['tax_rate_id'] ?? null;
    if ($currentTaxRateId === null) {
        foreach ($taxRates as $tr) {
            if ($tr['is_default']) { $currentTaxRateId = $tr['id']; break; }
        }
    }
    // price_entry_mode remembers whether this product's price was last
    // typed in as "net" (excl. tax) or "gross" (incl. tax) - purely a UI
    // convenience so re-opening the form shows the same kind of number the
    // admin originally typed, not a stored pricing policy.
    $currentMode = $product['price_entry_mode'] ?? 'net';
    $currentRatePercent = 0.0;
    foreach ($taxRates as $tr) {
        if ((int)$tr['id'] === (int)$currentTaxRateId) $currentRatePercent = (float)$tr['rate'];
    }
    // The product's price is ALWAYS stored net (excl. tax) in the database
    // (see 'price' column) - if the admin last entered it as gross, this
    // converts back to gross just for prefilling the form field, so the
    // number displayed matches what they originally typed rather than
    // silently swapping to the stored net figure.
    $prefillPrice = '';
    if (isset($product['entered_price'])) { // shown again after an error
        $prefillPrice = $product['entered_price'] ?: '';
    } elseif (isset($product['price'])) {
        $prefillPrice = $currentMode === 'gross' && $currentRatePercent > 0
            ? round((float)$product['price'] * (1 + $currentRatePercent / 100), 2)
            : (float)$product['price'];
    }
    ?>
    <fieldset style="margin:0 0 16px;">
      <legend style="font-size:0.9375rem;"><?= e(__('common.price')) ?><?= $vatEnabled ? ' &amp; ' . e(__('common.tax')) : '' ?></legend>
      <?php /* Lets the admin type EITHER the net or the gross price, whichever they know off-hand (e.g. copying a competitor's displayed price, which is gross) - the controller converts back to net for storage using $prefillPrice's same math. When VAT is disabled shop-wide there's no tax to convert, so the mode is hard-locked to "net" via a hidden field instead of offering a meaningless choice. */ ?>
      <?php if ($vatEnabled): ?>
        <div class="form-group" role="radiogroup" aria-labelledby="price_mode">
          <div class="label" id="price_mode"><?= e(__('admin.product_edit.enter_price_as')) ?></div>
          <label style="font-weight:normal;margin-right:16px;"><input type="radio" name="price_entry_mode" value="net" <?= $currentMode !== 'gross' ? 'checked' : '' ?> style="width:auto;" onchange="syncPriceMode()"> <?= e(__('admin.product_edit.price_net')) ?></label>
          <label style="font-weight:normal;"><input type="radio" name="price_entry_mode" value="gross" <?= $currentMode === 'gross' ? 'checked' : '' ?> style="width:auto;" onchange="syncPriceMode()"> <?= e(__('admin.product_edit.price_gross')) ?></label>
        </div>
      <?php else: ?>
        <input type="hidden" name="price_entry_mode" value="net">
      <?php endif; ?>
      <div class="form-grid">
        <div class="form-group">
          <label for="price_input"><?= e(__('common.price')) ?></label>
          <input type="number" step="0.01" id="price_input" name="price_input" required value="<?= e($prefillPrice) ?>" oninput="syncPriceMode()">
          <small id="priceConversionHint" style="color:var(--color-muted);"></small>
        </div>
        <?php if ($vatEnabled): ?>
          <div class="form-group">
            <label for="tax_rate_id"><?= e(__('admin.product_edit.tax_rate')) ?></label>
            <select id="tax_rate_id" name="tax_rate_id" onchange="syncPriceMode()">
              <?php foreach ($taxRates as $tr): ?>
                <option value="<?= (int)$tr['id'] ?>" data-rate="<?= e($tr['rate']) ?>" <?= (int)$currentTaxRateId === (int)$tr['id'] ? 'selected' : '' ?>>
                  <?= e($tr['name']) ?> (<?= e(formatPercent((float)$tr['rate'])) ?>)<?= $tr['is_default'] ? ' - ' . e(__('admin.product_edit.default')) : '' ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        <?php endif; ?>
      </div>
    </fieldset>
    <div class="form-grid">
      <div class="form-group">
        <label for="stock_quantity"><?= e(__('admin.product_edit.stock_quantity')) ?></label>
        <input type="number" id="stock_quantity" name="stock_quantity" min="0" value="<?= e($product['stock_quantity'] ?? '0') ?>">
        <?php /* What the form showed - a sale in the meantime isn't undone by saving, see ProductOptions::stockChange(). */ ?>
        <?php if ($id): ?><input type="hidden" name="stock_quantity_was" value="<?= e($product['stock_quantity_was'] ?? $product['stock_quantity']) ?>"><?php endif; ?>
        <small id="stockPerVariant" style="color:var(--color-muted);" hidden><?= e(__('admin.product_edit.stock_per_variant')) ?></small>
      </div>
      <div class="form-group"><label for="stock_threshold"><?= e(__('admin.product_edit.stock_threshold')) ?></label><input type="number" min="0" id="stock_threshold" name="stock_threshold" value="<?= e($product['stock_threshold'] ?? '5') ?>"></div>
    </div>
    <div class="form-grid">
      <div class="form-group">
        <label for="max_order_quantity"><?= e(__('admin.product_edit.max_order_quantity')) ?></label>
        <input type="number" id="max_order_quantity" name="max_order_quantity" min="1" value="<?= e($product['max_order_quantity'] ?? '') ?>" placeholder="<?= e(__('admin.product_edit.max_order_quantity_placeholder')) ?>">
        <small style="color:var(--color-muted);"><?= e(__('admin.product_edit.max_order_quantity_hint')) ?></small>
      </div>
      <div class="form-group"><label for="weight_kg"><?= e(__('admin.product_edit.weight_kg')) ?></label><input type="number" step="0.01" id="weight_kg" name="weight_kg" value="<?= e($product['weight_kg'] ?? '') ?>"></div>
    </div>
    <?php if ($hasMinimums): ?>
    <div class="form-grid">
      <input type="hidden" name="minimums_sent" value="1">
      <div class="form-group"><label for="min_order_quantity"><?= e(__('admin.product_edit.min_order_quantity')) ?></label><input type="number" min="1" id="min_order_quantity" name="min_order_quantity" value="<?= e((string)($product['min_order_quantity'] ?? '')) ?>" placeholder="1"></div>
      <div class="form-group"><label for="quantity_step"><?= e(__('admin.product_edit.quantity_step')) ?></label><input type="number" min="1" id="quantity_step" name="quantity_step" value="<?= e((string)($product['quantity_step'] ?? '')) ?>" placeholder="1">
        <small style="color:var(--color-muted);"><?= e(__('admin.product_edit.quantity_step_hint')) ?></small></div>
    </div>
    <?php endif; ?>
    <?php if ($hasTiers): ?>
    <fieldset style="margin:0 0 16px;">
      <legend style="font-size:0.9375rem;"><?= e(__('admin.product_edit.tier_prices')) ?></legend>
      <p style="color:var(--color-muted);font-size:0.8125rem;margin-top:0;"><?= e(__('admin.product_edit.tier_prices_hint')) ?></p>
      <input type="hidden" name="tier_prices_sent" value="1">
      <div class="table-scroll"><table class="data-table" aria-label="<?= e(__('admin.product_edit.tier_prices')) ?>">
        <thead><tr><?php if ($customerGroups): ?><th scope="col"><?= e(__('admin.customer_groups.one')) ?></th><?php endif; ?><th scope="col"><?= e(__('admin.product_edit.tier_from')) ?></th><th scope="col"><?= e(__('common.price')) ?></th></tr></thead>
        <tbody>
        <?php foreach ([...$tiers, ...array_fill(0, 3, null)] as $i => $tier): // three empty lines for new ones ?>
          <tr>
            <?php if ($customerGroups): ?>
            <td><select name="price_tier_group[<?= $i ?>]" aria-label="<?= e(__('admin.customer_groups.one') . ' ' . ($i + 1)) ?>"><option value=""><?= e(__('admin.product_edit.tier_everybody')) ?></option>
              <?php foreach ($customerGroups as $groupId => $name): ?><option value="<?= (int)$groupId ?>" <?= ($tier['group'] ?? null) === (int)$groupId ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?></select></td>
            <?php elseif (!empty($tier['group'])): ?><td hidden><input type="hidden" name="price_tier_group[<?= $i ?>]" value="<?= (int)$tier['group'] ?>"></td><?php endif; ?>
            <td><input type="number" min="1" name="price_tier_quantity[<?= $i ?>]" aria-label="<?= e(__('admin.product_edit.tier_from') . ' ' . ($i + 1)) ?>" value="<?= e((string)($tier['quantity'] ?? '')) ?>"></td>
            <td><input type="number" step="0.01" min="0" name="price_tier_price[<?= $i ?>]" aria-label="<?= e(__('common.price') . ' ' . ($i + 1)) ?>" value="<?= e((string)($tier['price'] ?? '')) ?>"></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    </fieldset>
    <?php endif; ?>
    <div class="form-grid">
      <div class="form-group">
        <label for="delivery_days_min"><?= e(__('admin.product_edit.delivery')) ?></label>
        <div style="display:flex;gap:8px;align-items:center;">
          <input type="number" id="delivery_days_min" name="delivery_days_min" min="0" max="365" aria-label="<?= e(__('admin.settings.delivery_days_min')) ?>" value="<?= e($product['delivery_days_min'] ?? '') ?>" placeholder="<?= e(getSetting('delivery_days_min', '2')) ?>"> –
          <input type="number" id="delivery_days_max" name="delivery_days_max" min="0" max="365" aria-label="<?= e(__('admin.settings.delivery_days_max')) ?>" value="<?= e($product['delivery_days_max'] ?? '') ?>" placeholder="<?= e(getSetting('delivery_days_max', '4')) ?>">
        </div>
        <small style="color:var(--color-muted);"><?= e(__('admin.product_edit.delivery_hint')) ?></small>
      </div>
      <div class="form-group">
        <label for="content_amount"><?= e(__('admin.product_edit.content')) ?></label>
        <div style="display:flex;gap:8px;">
          <input type="number" step="0.001" min="0" id="content_amount" name="content_amount" value="<?= e(isset($product['content_amount']) ? (string)(float)$product['content_amount'] : '') ?>">
          <select name="content_unit" aria-label="<?= e(__('admin.product_edit.unit')) ?>">
            <option value=""></option>
            <?php foreach (array_keys(\ShopRex\Support\BasePrice::UNITS) as $unit): ?><option value="<?= $unit ?>" <?= ($product['content_unit'] ?? '') === $unit ? 'selected' : '' ?>><?= $unit === 'm2' ? 'm²' : $unit ?></option><?php endforeach; ?>
          </select>
        </div>
        <small style="color:var(--color-muted);"><?= e(__('admin.product_edit.content_hint')) ?></small>
      </div>
    </div>
  </div>

  <script>
    // Live preview only - shows "= X (gross/net)" under the price field as
    // the admin types, so they can see the other figure without submitting
    // the form. The actual net/gross conversion used for STORAGE happens
    // server-side (mirroring $prefillPrice's math above) - this JS never
    // writes into any form field, it only updates the on-screen hint text.
    var grossSuffixTpl = <?= json_encode(__('admin.product_edit.gross_incl_vat'), JSON_HEX_TAG) ?>;
    var netSuffix = <?= json_encode(__('admin.product_edit.net'), JSON_HEX_TAG) ?>;
    function syncPriceMode() {
      var priceInput = document.getElementById('price_input');
      var hint = document.getElementById('priceConversionHint');
      var modeInput = document.querySelector('input[name="price_entry_mode"]:checked');
      var mode = modeInput ? modeInput.value : 'net';
      var rateSelect = document.getElementById('tax_rate_id');
      var rate = rateSelect ? parseFloat(rateSelect.options[rateSelect.selectedIndex].dataset.rate || '0') : 0;
      var amount = parseFloat(priceInput.value || '0');
      if (!rate || !amount) { hint.textContent = ''; return; }
      if (mode === 'net') {
        hint.textContent = '= ' + (amount * (1 + rate / 100)).toFixed(2) + ' ' + grossSuffixTpl.replace('{rate}', rate);
      } else {
        hint.textContent = '= ' + (amount / (1 + rate / 100)).toFixed(2) + ' ' + netSuffix;
      }
    }
    document.addEventListener('DOMContentLoaded', syncPriceMode);
  </script>

  <?php /* A discount can be scheduled (starts_at/ends_at optional) - whether it's actually "live" right now (vs. scheduled for later or already expired) is computed on read by Services\DiscountCalculator, e.g. for the badge shown on the products list page and the price shown on the storefront - saving this form doesn't itself judge whether the discount is currently active. */ ?>
  <fieldset>
    <legend><?= e(__('admin.product_edit.discount')) ?></legend>
    <p style="color:var(--color-muted);font-size:0.8125rem;margin-top:0;">
      <?= e(__('admin.product_edit.discount_hint')) ?>
    </p>
    <div class="form-grid">
      <div class="form-group">
        <label for="discount_type"><?= e(__('admin.product_edit.discount_type')) ?></label>
        <select id="discount_type" name="discount_type">
          <option value="none" <?= (($product['discount_type'] ?? 'none') === 'none') ? 'selected' : '' ?>><?= e(__('common.none')) ?></option>
          <option value="percent" <?= (($product['discount_type'] ?? '') === 'percent') ? 'selected' : '' ?>><?= e(__('admin.product_edit.discount_percent')) ?></option>
          <option value="fixed" <?= (($product['discount_type'] ?? '') === 'fixed') ? 'selected' : '' ?>><?= e(__('admin.product_edit.discount_fixed')) ?></option>
        </select>
      </div>
      <div class="form-group"><label for="discount_value"><?= e(__('admin.product_edit.discount_value')) ?></label><input type="number" step="0.01" min="0" id="discount_value" name="discount_value" value="<?= e($product['discount_value'] ?? '') ?>"></div>
    </div>
    <div class="form-grid">
      <?php /* MySQL stores datetimes as "Y-m-d H:i:s" but an HTML <input type="datetime-local"> needs "Y-m-dTH:i" - substr(...,0,16) drops the seconds and str_replace swaps the space for a "T" to match what the browser control expects. */ ?>
      <div class="form-group">
        <label for="discount_starts_at"><?= e(__('admin.product_edit.discount_starts')) ?></label>
        <input type="datetime-local" id="discount_starts_at" name="discount_starts_at" value="<?= e(isset($product['discount_starts_at']) ? str_replace(' ', 'T', substr((string)$product['discount_starts_at'], 0, 16)) : '') ?>">
      </div>
      <div class="form-group">
        <label for="discount_ends_at"><?= e(__('admin.product_edit.discount_ends')) ?></label>
        <input type="datetime-local" id="discount_ends_at" name="discount_ends_at" value="<?= e(isset($product['discount_ends_at']) ? str_replace(' ', 'T', substr((string)$product['discount_ends_at'], 0, 16)) : '') ?>">
      </div>
    </div>
  </fieldset>

  <?php /* Independent of the discount window above: this controls whether the product is purchasable/visible on the storefront at all (e.g. a seasonal item), whereas discount dates just control pricing on an already-available product. Checked by \ShopRex\Models\Product::isRowCurrentlyAvailable() (used on the products list page and the storefront). */ ?>
  <fieldset>
    <legend><?= e(__('admin.product_edit.availability_window')) ?></legend>
    <p style="color:var(--color-muted);font-size:0.8125rem;margin-top:0;">
      <?= e(__('admin.product_edit.availability_window_hint')) ?>
    </p>
    <div class="form-grid">
      <div class="form-group">
        <label for="available_from"><?= e(__('admin.product_edit.available_from')) ?></label>
        <input type="datetime-local" id="available_from" name="available_from" value="<?= e(isset($product['available_from']) ? str_replace(' ', 'T', substr((string)$product['available_from'], 0, 16)) : '') ?>">
      </div>
      <div class="form-group">
        <label for="available_until"><?= e(__('admin.product_edit.available_until')) ?></label>
        <input type="datetime-local" id="available_until" name="available_until" value="<?= e(isset($product['available_until']) ? str_replace(' ', 'T', substr((string)$product['available_until'], 0, 16)) : '') ?>">
      </div>
    </div>
  </fieldset>

  <?php /* These fields feed the legal/compliance domain (RMA tickets and withdrawal requests - see claude_architecture.md's "New legal/compliance domain" section), not just informational display text. */ ?>
  <fieldset>
    <legend><?= e(__('admin.product_edit.legal_legend')) ?></legend>
    <p style="color:var(--color-muted);font-size:0.8125rem;margin-top:0;"><?= e(__('admin.product_edit.legal_hint')) ?></p>
    <?php /* statutory_warranty_months feeds RmaTicket::isEligible()'s warranty-length check (defaults to 24, the EU statutory minimum); manufacturer_warranty_months is a separate, optional, typically-longer warranty some products carry on top of that. */ ?>
    <div class="form-grid">
      <div class="form-group">
        <label for="statutory_warranty_months"><?= e(__('admin.product_edit.statutory_warranty_months')) ?></label>
        <input type="number" min="0" id="statutory_warranty_months" name="statutory_warranty_months" value="<?= e($product['statutory_warranty_months'] ?? '24') ?>">
      </div>
      <div class="form-group">
        <label for="manufacturer_warranty_months"><?= e(__('admin.product_edit.manufacturer_warranty_months')) ?></label>
        <input type="number" min="0" id="manufacturer_warranty_months" name="manufacturer_warranty_months" value="<?= e($product['manufacturer_warranty_months'] ?? '') ?>" placeholder="<?= e(__('admin.product_edit.manufacturer_warranty_placeholder')) ?>">
      </div>
    </div>
    <div class="form-group">
      <label for="manufacturer_warranty_notes"><?= e(__('admin.product_edit.manufacturer_warranty_notes')) ?></label>
      <input type="text" id="manufacturer_warranty_notes" name="manufacturer_warranty_notes" value="<?= e($product['manufacturer_warranty_notes'] ?? '') ?>">
    </div>
    <div class="form-group">
      <label><input type="checkbox" name="contains_battery" value="1" style="width:auto;" <?= !empty($product['contains_battery']) ? 'checked' : '' ?>> <?= e(__('admin.product_edit.contains_battery')) ?></label>
    </div>
    <?php /* Hygiene products (e.g. cosmetics, underwear) can be legally excluded per-item from the right-of-withdrawal window once unsealed - this flag is what WithdrawalRequest checks to decide whether an item is eligible, see claude_architecture.md's withdrawal_request_items note. */ ?>
    <div class="form-group mb-0">
      <label><input type="checkbox" name="is_hygiene_product" value="1" style="width:auto;" <?= !empty($product['is_hygiene_product']) ? 'checked' : '' ?>> <?= e(__('admin.product_edit.is_hygiene_product')) ?></label>
      <small style="color:var(--color-muted);display:block;"><?= e(__('admin.product_edit.is_hygiene_product_hint')) ?></small>
    </div>
  </fieldset>

  <div class="card">
    <div class="form-group mb-0">
      <label><input type="checkbox" id="is_digital" aria-controls="digitalFiles" name="is_digital" value="1" style="width:auto;" <?= !empty($product['is_digital']) ? 'checked' : '' ?>> <?= e(__('admin.product_edit.is_digital')) ?></label>
      <small style="color:var(--color-muted);display:block;"><?= e(__('admin.product_edit.is_digital_hint')) ?></small>
      <?php /* Shown while the box is ticked, see assets/js/admin.js */ ?>
      <div id="digitalFiles" style="margin-top:14px;"<?= empty($product['is_digital']) ? ' hidden' : '' ?>>
        <?php if ($files): ?>
          <p><?= e(withColon(__('admin.product_files.heading'))) ?> <?= e(implode(', ', array_column($files, 'file_name'))) ?></p>
        <?php endif; ?>
        <label for="files"><?= e(__('admin.product_files.choose')) ?></label>
        <input type="file" id="files" name="files[]" multiple aria-describedby="files_hint" data-max-file="<?= \ShopRex\Services\Downloads::uploadLimit() ?>" data-max-all="<?= iniBytes('post_max_size') ?>" data-max-count="<?= (int)ini_get('max_file_uploads') ?>" data-too-large="<?= e(__('admin.product_files.selection_too_large', ['size' => formatFileSize(\ShopRex\Services\Downloads::uploadLimit()), 'all' => formatFileSize(iniBytes('post_max_size')), 'n' => (int)ini_get('max_file_uploads')])) ?>">
        <small id="files_hint" style="color:var(--color-muted);display:block;"><?= e(__('admin.product_files.choose_hint', ['size' => formatFileSize(\ShopRex\Services\Downloads::uploadLimit())])) ?></small>
        <?php if ($incoming): ?>
          <div role="group" aria-labelledby="incoming_label" style="margin-top:12px;">
            <div class="label" id="incoming_label"><?= e(__('admin.product_files.incoming')) ?></div>
            <?php foreach ($incoming as $name): ?><label style="font-weight:normal;display:block;padding:4px 0;"><input type="checkbox" name="incoming[]" value="<?= e($name) ?>" style="width:auto;"> <?= e($name) ?></label><?php endforeach; ?>
          </div>
        <?php endif; ?>
        <?php if (getSetting('license_keys_enabled', '0') === '1'): ?>
        <div class="form-group" style="margin-top:16px;"><label for="license_mode"><?= e(__('admin.license_keys')) ?></label>
          <select id="license_mode" name="license_mode"><?php foreach (\ShopRex\Services\LicenseKeys::MODES as $mode): ?><option value="<?= $mode ?>" <?= ($product['license_mode'] ?? 'none') === $mode ? 'selected' : '' ?>><?= e(__('admin.license_keys.mode_' . $mode)) ?></option><?php endforeach; ?></select>
          <small style="color:var(--color-muted);display:block;"><?= e(__('admin.license_keys.hint')) ?></small></div>
        <div class="form-group"><label for="license_keys"><?= e(__('admin.license_keys.one_per_line')) ?></label><textarea id="license_keys" name="license_keys" rows="4" style="font-family:monospace;"><?= e((string)($_POST['license_keys'] ?? '')) ?></textarea></div>
        <?php if ($id): ?><p><a class="btn btn-secondary" href="<?= rtrim(SITE_URL, '/') ?>/admin/license-keys/<?= (int)$id ?>"><?= e(__('admin.license_keys.manage')) ?></a></p><?php endif; ?>
        <?php endif; ?>
        <?php if ($id): ?><p style="margin:12px 0 0;"><a class="btn btn-secondary" href="<?= rtrim(SITE_URL, '/') ?>/admin/products/<?= (int)$id ?>/files"><?= e(__('admin.product_edit.manage_files')) ?></a></p><?php endif; ?>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="form-group mb-0">
      <label for="images"><?= e(__('admin.product_edit.images')) ?></label>
      <?php if ($images): ?>
        <div class="image-strip">
          <?php foreach ($images as $image): ?><img src="<?= e(UPLOAD_URL . 'thumbs/200/' . rawurlencode($image['cropped_path'] ?: $image['image_path'])) ?>" alt="<?= e($image['description'] ?? '') ?>"><?php endforeach; ?>
        </div>
      <?php endif; ?>
      <input type="file" id="images" name="images[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple data-max-file="<?= \ShopRex\Services\ProductImages::limit() ?>" data-max-all="<?= iniBytes('post_max_size') ?>" data-max-count="<?= (int)ini_get('max_file_uploads') ?>" data-too-large="<?= e(__('admin.product_images.selection_too_large', ['size' => formatFileSize(\ShopRex\Services\ProductImages::limit()), 'all' => formatFileSize(iniBytes('post_max_size')), 'n' => (int)ini_get('max_file_uploads')])) ?>">
      <small style="color:var(--color-muted);"><?= e(__('admin.product_images.upload_hint', ['size' => formatFileSize(\ShopRex\Services\ProductImages::limit())])) ?></small>
      <?php if ($id): ?><p style="margin:12px 0 0;"><a class="btn btn-secondary" href="<?= rtrim(SITE_URL, '/') ?>/admin/products/<?= (int)$id ?>/images"><?= e(__('admin.product_edit.manage_images')) ?></a></p><?php endif; ?>
    </div>
  </div>

  <fieldset id="productOptions"
    data-languages="<?= e(json_encode($availableLangs)) ?>" data-default-language="<?= e($defaultLang) ?>" data-max-groups="<?= \ShopRex\Services\ProductOptions::MAX_GROUPS ?>" data-max-variants="<?= \ShopRex\Services\ProductOptions::MAX_VARIANTS ?>"
    data-images="<?= e(json_encode(array_map(fn ($image, $i) => ['id' => (int)$image['id'], 'label' => trim(($i + 1) . ' ' . ($image['description'] ?? ''))], $images, array_keys($images)))) ?>"
    data-texts="<?= e(json_encode(array_map(fn ($key) => __('admin.product_edit.' . $key), ['option' => 'option_name', 'placeholder' => 'option_name_placeholder', 'value' => 'option_value', 'surcharge' => 'surcharge', 'addValue' => 'add_value', 'addOption' => 'add_option', 'removeOption' => 'remove_option', 'remove' => 'remove_value', 'combination' => 'combination', 'stock' => 'stock_quantity', 'sku' => 'variant_sku', 'skuPlaceholder' => 'variant_sku_placeholder', 'image' => 'variant_image', 'noImage' => 'variant_no_image', 'optionImage' => 'option_image', 'noOptionImage' => 'option_no_image', 'optionImageHint' => 'option_image_hint', 'stockLost' => 'stock_lost', 'fillAll' => 'fill_all', 'tooMany' => 'too_many_variants']))) ?>">
    <legend><?= e(__('admin.product_edit.options_legend')) ?></legend>
    <p style="color:var(--color-muted);font-size:0.8125rem;margin-top:0;"><?= e(__('admin.product_edit.options_hint')) ?></p>
    <input type="hidden" name="options_json" value="<?= e(json_encode($options)) ?>">
    <div data-groups></div>
    <div data-variants></div>
  </fieldset>

  <button class="btn" type="submit"><?= e(__('admin.product_edit.save')) ?></button>
  <a class="btn btn-secondary" href="<?= rtrim(SITE_URL, '/') ?>/admin/products"><?= e(__('common.cancel')) ?></a>
</form>

<script src="<?= rtrim(SITE_URL, '/') ?>/assets/vendor/sortablejs/Sortable.min.js"></script>
<script src="<?= rtrim(SITE_URL, '/') ?>/assets/js/product-options.js"></script>
