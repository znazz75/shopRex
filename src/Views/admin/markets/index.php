<?php
/**
 * Admin -> Countries & Currencies. Rendered by Controllers\Admin\MarketAdminController.
 *
 * @var array<string, string> $errors Messages to show
 * @var bool $isInternational Whether the shop sells abroad
 * @var string $home Code of the shop's own country
 * @var string $priceMode "gross" or "net": what stays the same in every country
 * @var array<string, string> $allCountries All countries of the world, code => name
 * @var array<string, array{name: string, tax_free: bool, rates: array<int, float>}> $countries Countries the shop delivers to, by code
 * @var string[] $unserved Codes of countries no shipping method delivers to
 * @var array<int, array<string, mixed>> $taxRates The shop's tax rates
 * @var string $baseCurrency Currency in which prices are entered
 * @var array<int, array<string, mixed>> $currencies Further currencies with their exchange rates
 * @var string $pageTitle Title of the page, also read by the header
 */
$hint = 'style="color:var(--color-muted);font-size:0.8125rem;margin-top:0;"';
?>
<div class="page-header"><h1><?= e($pageTitle) ?></h1></div>
<?= errorList($errors) ?>

<form method="post" action="<?= rtrim(SITE_URL, '/') ?>/admin/markets">
  <?= csrfField() ?>
  <input type="hidden" name="settings_sent" value="1">
  <div class="card">
    <h2 style="margin-top:0;"><?= e(__('admin.markets.shop')) ?></h2>
    <div class="form-group">
      <label for="home_country"><?= e(__('admin.markets.home')) ?></label>
      <select id="home_country" name="home_country">
        <?php foreach ($allCountries as $code => $name): ?><option value="<?= e($code) ?>" <?= $code === $home ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?>
      </select>
      <small style="color:var(--color-muted);display:block;"><?= e(__('admin.markets.home_hint')) ?></small>
    </div>
    <div class="form-group"><label><input type="checkbox" name="international_enabled" value="1" style="width:auto;" <?= $isInternational ? 'checked' : '' ?>> <?= e(__('admin.markets.enable')) ?></label></div>
    <div class="form-group">
      <label for="country_price_mode"><?= e(__('admin.markets.price_mode')) ?></label>
      <select id="country_price_mode" name="country_price_mode">
        <option value="gross"><?= e(__('admin.markets.price_mode_gross')) ?></option>
        <option value="net" <?= $priceMode === 'net' ? 'selected' : '' ?>><?= e(__('admin.markets.price_mode_net')) ?></option>
      </select>
    </div>
  </div>

  <div class="card">
    <h2 style="margin-top:0;"><?= e(__('admin.markets.countries')) ?></h2>
    <p <?= $hint ?>><?= e(__('admin.markets.countries_hint', ['home' => $allCountries[$home] ?? $home])) ?></p>
    <?php if ($isInternational && $unserved): ?>
      <div class="flash flash-info"><?= e(__('admin.markets.unserved', ['countries' => implode(', ', array_map(fn ($code) => $countries[$code]['name'], $unserved))])) ?> <a href="<?= rtrim(SITE_URL, '/') ?>/admin/shipping"><?= e(__('admin.shipping')) ?></a></div>
    <?php endif; ?>
    <?php if ($countries): ?>
    <div class="table-scroll"><table class="data-table" aria-label="<?= e(__('admin.markets.countries')) ?>">
      <thead><tr><th scope="col"><?= e(__('checkout.country')) ?></th><th scope="col"><?= e(__('admin.markets.tax_free')) ?></th>
        <?php foreach ($taxRates as $rate): ?><th scope="col"><?= e($rate['name']) ?> (<?= e(formatPercent((float)$rate['rate'])) ?>)</th><?php endforeach; ?>
        <th scope="col"><?= e(__('admin.markets.remove')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($countries as $code => $country): ?>
        <tr>
          <td><?= e($country['name']) ?></td>
          <td><input type="hidden" name="countries[<?= e($code) ?>][sent]" value="1"><input type="checkbox" name="countries[<?= e($code) ?>][tax_free]" value="1" style="width:auto;" aria-label="<?= e($country['name'] . ': ' . __('admin.markets.tax_free')) ?>" <?= $country['tax_free'] ? 'checked' : '' ?>></td>
          <?php foreach ($taxRates as $rate): $value = $country['rates'][(int)$rate['id']] ?? null; ?>
          <td><input type="number" step="0.01" min="0" max="100" style="max-width:110px;" id="rate_<?= e($code) ?>_<?= (int)$rate['id'] ?>" name="countries[<?= e($code) ?>][rates][<?= (int)$rate['id'] ?>]" aria-label="<?= e($country['name'] . ': ' . $rate['name'] . ' %') ?>" placeholder="<?= e((string)(float)$rate['rate']) ?>" value="<?= $value === null ? '' : e((string)$value) ?>"></td>
          <?php endforeach; ?>
          <td><input type="checkbox" name="countries[<?= e($code) ?>][remove]" value="1" style="width:auto;" aria-label="<?= e($country['name'] . ': ' . __('admin.markets.remove')) ?>"></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
    <div class="form-grid">
      <div class="form-group">
        <label for="add_country"><?= e(__('admin.markets.add_country')) ?></label>
        <select id="add_country" name="add_country">
          <option value=""></option>
          <?php foreach (array_diff_key($allCountries, $countries, [$home => 1]) as $code => $name): ?><option value="<?= e($code) ?>"><?= e($name) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="form-group"><label><input type="checkbox" name="add_eu" value="1" style="width:auto;"> <?= e(__('admin.markets.add_eu')) ?></label></div>
    </div>
  </div>

  <div class="card">
    <h2 style="margin-top:0;"><?= e(__('admin.markets.currencies')) ?></h2>
    <p <?= $hint ?>><?= e(__('admin.markets.currencies_hint', ['currency' => $baseCurrency])) ?></p>
    <div class="form-grid">
    <?php foreach ($currencies as $currency): ?>
      <div class="form-group">
        <label for="currency_<?= e($currency['code']) ?>"><?= e(__('admin.markets.exchange_rate', ['base' => $baseCurrency, 'currency' => $currency['code']])) ?></label>
        <input type="number" step="0.000001" min="0" id="currency_<?= e($currency['code']) ?>" name="currencies[<?= e($currency['code']) ?>]" value="<?= e((string)(float)$currency['rate']) ?>">
        <small style="color:var(--color-muted);display:block;"><?= e(__('admin.markets.updated', ['date' => formatLocalDate($currency['updated_at'])])) ?></small>
      </div>
    <?php endforeach; ?>
    </div>
    <div class="form-grid">
      <div class="form-group">
        <label for="add_currency"><?= e(__('admin.markets.add_currency')) ?></label>
        <select id="add_currency" name="add_currency">
          <option value=""></option>
          <?php foreach (array_diff(array_keys(\ShopRex\Services\Market::CURRENCIES), array_column($currencies, 'code'), [$baseCurrency]) as $code): ?><option value="<?= e($code) ?>"><?= e($code) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="form-group"><label for="add_currency_rate"><?= e(__('admin.markets.add_rate', ['base' => $baseCurrency])) ?></label><input type="number" step="0.000001" min="0" id="add_currency_rate" name="add_currency_rate"></div>
    </div>
  </div>
  <button class="btn" type="submit"><?= e(__('common.save')) ?></button>
</form>
