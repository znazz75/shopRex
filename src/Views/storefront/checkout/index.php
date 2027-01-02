<?php
/**
 * Storefront checkout page - shipping address, shipping method, payment
 * method, and an order summary, all in one POST-to-self form. Rendered by
 * Controllers\Storefront\CheckoutController::index() at /checkout. Just
 * the body; Core\Renderer::render() wraps it with the theme's
 * header.php/footer.php.
 *
 * IMPORTANT: everything shown here (shipping cost per method, tax, total)
 * is a *display* convenience only. The actual order-placing POST handler
 * (CheckoutController::process(), not in this file) re-derives shipping
 * cost, tax, and totals from the cart/settings server-side rather than
 * trusting any of the values this form submits - see claude_architecture.md's Security
 * posture section ("don't reintroduce trusting the URL/client directly").
 * The little inline <script> at the bottom that live-updates the on-page
 * total when the shopper changes shipping method is purely cosmetic for
 * the same reason - it can't affect what's actually charged.
 *
 * @var float $paymentFee Fee for cash on delivery, part of the shipping costs
 * @var array<int, array{methods: string[], plain: array<string, mixed>, withFee: array<string, mixed>}> $sums
 *     Finished texts for main.js, by shipping method
 * @var array<int, array<string, mixed>> $items Cart line items being ordered
 *                                             (name/option_label/quantity/
 * line_total) - same shape as
 * cart/index.php's $items.
 * @var float      $shipping Cost of $selectedShippingMethodId
 * specifically (not necessarily
 * the cheapest, unlike the cart
 * page's summary).
 * @var array<int, array<string, mixed>> $shippingMethods Every currently-active shipping
 * method, each with its cost
 * already computed for this
 * cart's weight/subtotal/quantity.
 * @var int        $selectedShippingMethodId Which method is pre-selected -
 * whatever was posted back when
 * the shopper changed it (this
 * page re-submits itself on
 * method change), or the first
 * available method otherwise.
 * @var array<string, mixed>|null $customer Logged-in customer's row, used
 * only to pre-fill the email/name
 * fields - null for a guest
 * checkout (guest checkout is
 * allowed, this isn't a login gate).
 * @var string[] $availablePaymentMethods Which payment method keys
 *                                             ('bank_transfer'/'paypal'/
 *                                             'credit_card'/'invoice') are
 * actually offered right now -
 * each depends on a Settings
 * toggle, and 'invoice'
 * additionally requires this
 * specific customer to have
 * invoice-payment permission.
 * @var bool       $cancelled True when redirected back here
 * after backing out of an
 * external payment gateway
 *                                             (PayPal/Stripe) - shows a
 *                                             "checkout was cancelled" notice.
 * @var array<int, array<string, mixed>> $addresses The customer's saved addresses
 * @var array<string, mixed>|null $coupon The coupon that was entered, null if there is none
 * @var float $discount What the coupon takes off
 * @var array<string, string> $entered What to fill in, by the name of the field
 * @var array<string, string> $countries Countries to choose from (code => name), empty if the shop only sells at home
 * @var string $country The chosen country
 * @var bool $noDelivery Whether nothing can be sent to that country
 * @var bool $termsRequired Whether the customer has to tick a box for the terms
 * @var array<string, string> $legalLinks Links for the consent text: type of document => address
 * @var array<string, mixed> $shown The sums as the customer sees them, from Services\ShownSums
 */
?>

<h1 class="h3 mb-4"><?= e(__('checkout.title')) ?></h1>

<?php if ($cancelled): ?>
  <div class="alert alert-danger"><?= e(__('checkout.cancelled')) ?></div>
<?php endif; ?>

<?php if ($noDelivery): ?><div class="alert alert-danger" role="alert"><?= e(__('checkout.no_delivery', ['country' => $countries[$country] ?? ''])) ?></div><?php endif; ?>

<form method="post" action="<?= rtrim(SITE_URL, '/') ?>/checkout">
  <?= csrfField() . onceField() ?>
  <?php // What the customer agrees to: if a price changes before they order, they see the new one first ?>
  <input type="hidden" name="seen_total[0]" value="<?= $shown['total'] ?>">
  <input type="hidden" name="seen_fee" value="<?= $paymentFee ?>">
  <?php foreach ($shippingMethods as $method): ?><input type="hidden" name="seen_total[<?= (int)$method['id'] ?>]" value="<?= $method['total'] ?>"><?php endforeach; ?>

  <div class="row g-4">
    <div class="col-lg-8">
      <div class="card mb-4">
        <fieldset class="card-body">
          <legend class="h5"><?= e(__('checkout.contact')) ?></legend>
          <div class="mb-3">
            <label class="form-label" for="email"><?= e(__('common.email')) ?></label>
            <input class="form-control" type="email" id="email" name="email" autocomplete="email" required value="<?= e($entered['email']) ?>">
          </div>
        </fieldset>
      </div>

      <div class="card mb-4">
        <fieldset class="card-body">
          <legend class="h5"><?= e(__(needsShipping($items) ? 'checkout.shipping_address' : 'checkout.billing_address')) ?></legend>
          <?php if (count($addresses) > 1): ?>
          <div class="mb-3">
            <label class="form-label" for="saved_address"><?= e(__('profile.addresses')) ?></label>
            <select class="form-select" id="saved_address" autocomplete="off">
              <?php foreach ($addresses as $a): ?>
                <option value="<?= e(json_encode(['shipping_name' => $a['full_name'], 'shipping_address1' => $a['address_line1'], 'shipping_address2' => (string)$a['address_line2'], 'shipping_postal_code' => $a['postal_code'], 'shipping_city' => $a['city'], 'shipping_country' => $countries ? (\ShopRex\Services\Countries::codeOf($a['country']) ?? $country) : $a['country']])) ?>"><?= e("{$a['full_name']}, {$a['address_line1']}, {$a['postal_code']} {$a['city']}") ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <script>
            document.getElementById('saved_address').addEventListener('change', function () {
              var values = JSON.parse(this.value);
              Object.keys(values).forEach(function (id) { document.getElementById(id).value = values[id]; });
              document.getElementById('shipping_country').dispatchEvent(new Event('change', { bubbles: true }));
            });
          </script>
          <?php endif; ?>
          <div class="row g-3 mb-3">
            <div class="col-md-6">
              <label class="form-label" for="shipping_name"><?= e(__('checkout.full_name')) ?></label>
              <input class="form-control" type="text" id="shipping_name" name="shipping_name" autocomplete="name" required
                     value="<?= e($entered['shipping_name']) ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label" for="shipping_country"><?= e(__('checkout.country')) ?></label>
              <?php if ($countries): ?>
              <select class="form-select" id="shipping_country" name="shipping_country" autocomplete="country" required data-country="<?= e($country) ?>">
                <?php foreach ($countries as $code => $name): ?><option value="<?= e($code) ?>" <?= $code === $country ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?>
              </select>
              <?php else: ?>
              <input class="form-control" type="text" id="shipping_country" name="shipping_country" autocomplete="country-name" required value="<?= e($entered['shipping_country']) ?>">
              <?php endif; ?>
            </div>
          </div>
          <div class="mb-3">
            <label class="form-label" for="shipping_address1"><?= e(__('checkout.address1')) ?></label>
            <input class="form-control" type="text" id="shipping_address1" name="shipping_address1" autocomplete="address-line1" required value="<?= e($entered['shipping_address1']) ?>">
          </div>
          <div class="mb-3">
            <label class="form-label" for="shipping_address2"><?= e(__('checkout.address2')) ?></label>
            <input class="form-control" type="text" id="shipping_address2" name="shipping_address2" autocomplete="address-line2" value="<?= e($entered['shipping_address2']) ?>">
          </div>
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label" for="shipping_postal_code"><?= e(__('checkout.postal_code')) ?></label>
              <input class="form-control" type="text" id="shipping_postal_code" name="shipping_postal_code" autocomplete="postal-code" required value="<?= e($entered['shipping_postal_code']) ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label" for="shipping_city"><?= e(__('checkout.city')) ?></label>
              <input class="form-control" type="text" id="shipping_city" name="shipping_city" autocomplete="address-level2" required value="<?= e($entered['shipping_city']) ?>">
            </div>
          </div>
          <?php if ($customer): ?>
          <div class="form-check mt-3"><input class="form-check-input" type="checkbox" id="save_address" name="save_address" value="1" <?= $addresses ? '' : 'checked' ?>><label class="form-check-label" for="save_address"><?= e(__('checkout.save_address')) ?></label></div>
          <?php endif; ?>
        </fieldset>
      </div>

      <?php // With more than one shipping method available, let the shopper pick
      // (radio list, each tagged data-sums="" for the live-updating script
      // at the bottom of this file). With exactly one, skip the UI clutter
      // and just submit it via a hidden field. With zero, nothing is
      // rendered here at all - CheckoutController::process() still handles
      // that case (an order with no valid shipping method simply can't be
      // placed). ?>
      <?php if (count($shippingMethods) > 1): ?>
      <div class="card mb-4">
        <fieldset class="card-body">
          <legend class="h5"><?= e(__('checkout.shipping_method')) ?></legend>
          <div class="list-group">
            <?php foreach ($shippingMethods as $method): ?>
              <label class="list-group-item payment-option d-flex gap-2 justify-content-between align-items-center">
                <span class="d-flex gap-2">
                  <input class="form-check-input flex-shrink-0 shipping-method-radio" type="radio" name="shipping_method_id"
                         value="<?= (int)$method['id'] ?>"
                         <?= (int)$method['id'] === $selectedShippingMethodId ? 'checked' : '' ?>>
                  <span><?= e($method['name']) ?></span>
                </span>
                <span><?= $method['cost'] > 0 ? formatPrice($method['shown_cost']) : e(__('common.free')) ?></span>
              </label>
            <?php endforeach; ?>
          </div>
        </fieldset>
      </div>
      <?php elseif (!empty($shippingMethods)): ?>
        <input type="hidden" name="shipping_method_id" value="<?= (int)$shippingMethods[0]['id'] ?>">
      <?php endif; ?>

      <div class="card mb-4">
        <fieldset class="card-body">
          <legend class="h5"><?= e(__('checkout.payment_method')) ?></legend>
          <?php // If Admin -> Settings has every payment method switched off
                // (or this customer doesn't qualify for the only one enabled,
                // e.g. invoice), there's genuinely nothing to pay with - show
                // a warning instead of an empty radio list, and the Place
                // Order button gets `disabled` further down for the same reason. ?>
          <?php if (empty($availablePaymentMethods)): ?>
            <div class="alert alert-warning mb-0"><?= e(__('checkout.no_payment_methods')) ?></div>
          <?php else: ?>
            <div class="list-group">
              <?php foreach ($availablePaymentMethods as $i => $method): ?>
                <?php
                // Method-specific icon + translated label; the first method
                // in the (settings-defined) list is pre-selected by default.
                $icon = \ShopRex\Payment\PaymentMethods::ALL[$method]['icon'];
                $label = __('checkout.' . $method);
                ?>
                <label class="list-group-item payment-option d-flex gap-2">
                  <input class="form-check-input flex-shrink-0" type="radio" name="payment_method" value="<?= e($method) ?>" <?= ($entered['payment_method'] ?? '') === $method || ($i === 0 && !in_array($entered['payment_method'] ?? '', $availablePaymentMethods, true)) ? 'checked' : '' ?>>
                  <span><i class="bi <?= $icon ?> me-1" aria-hidden="true"></i> <?= e($label) ?><?php if ($method === 'cash_on_delivery' && $paymentFee > 0): ?> <span class="text-secondary">(+ <?= formatPrice($paymentFee) ?>)</span><?php endif; ?></span>
                </label>
              <?php endforeach; ?>
            </div>
            <?php // These explanatory notes start hidden (d-none) and are
                  // toggled visible by assets/js/main.js when the matching
                  // radio is selected (matched via data-payment-method) -
                  // only rendered at all when that payment method is
                  // actually offered, so there's nothing for the JS to
                  // reveal if it isn't. ?>
            <?php if (in_array('bank_transfer', $availablePaymentMethods, true)): ?>
              <div id="bank-details" class="alert alert-info mt-3 d-none" data-payment-method="bank_transfer">
                <?= e(__(needsShipping($items) ? 'checkout.bank_transfer_note' : 'checkout.bank_transfer_note_download')) ?>
              </div>
            <?php endif; ?>
            <?php // Short explanations for methods where the customer might wonder what happens next ?>
            <?php foreach (array_intersect(['credit_card', 'klarna', 'sepa_debit', 'cash_on_pickup', 'cash_on_delivery'], $availablePaymentMethods) as $method): ?>
              <div class="alert alert-info mt-3 d-none" data-payment-method="<?= e($method) ?>"><?= e(__('checkout.' . $method . '_note')) ?></div>
            <?php endforeach; ?>
            <?php if (in_array('invoice', $availablePaymentMethods, true)): ?>
              <div id="invoice-details" class="alert alert-info mt-3 d-none" data-payment-method="invoice">
                <?= e(__('checkout.invoice_note')) ?>
              </div>
            <?php endif; ?>
          <?php endif; ?>
        </fieldset>
      </div>

      <div class="mb-3">
        <label class="form-label" for="customer_notes"><?= e(__('checkout.order_notes')) ?></label>
        <textarea class="form-control" id="customer_notes" name="customer_notes" rows="3"><?= e($entered['customer_notes']) ?></textarea>
      </div>
    </div>

    <div class="col-lg-4">
      <div class="card">
        <div class="card-body">
          <h2 class="h5"><?= e(__('cart.summary')) ?></h2>
          <?php foreach ($items as $item): ?>
            <div class="d-flex justify-content-between small mb-2">
              <span><?= e($item['name']) ?> <?= $item['option_label'] ? '(' . e($item['option_label']) . ')' : '' ?> &times;<?= (int)$item['quantity'] ?><?php if ($delivery = deliveryTimeText($item)): ?><br><span class="text-secondary"><?= e($delivery) ?></span><?php endif; ?><?php if ($item['contains_battery']): ?><br><span class="text-secondary"><?= e(__('product.contains_battery')) ?></span><?php endif; ?></span>
              <span><?= formatPrice(\ShopRex\Services\ShownSums::line($item, $shown['net'])['total']) ?></span>
            </div>
          <?php endforeach; ?>
          <hr>
          <div class="d-flex justify-content-between mb-2"><span><?= e(__('common.subtotal')) ?></span><span><?= formatPrice($shown['subtotal']) ?></span></div>
          <?php if ($coupon): ?><div class="d-flex justify-content-between mb-2 text-success"><span><?= e(__('coupon.discount', ['code' => $coupon['code']])) ?></span><span><?= $discount > 0 ? '-' . formatPrice($shown['discount']) : e(__('coupon.free_shipping')) ?></span></div><?php endif; ?>
          <?php // The shipping cost and grand total below carry id=""
                // attributes specifically so the <script> at the bottom of
                // this file can live-update them when the shopper picks a
                // different shipping method, without a full page reload -
                // purely cosmetic, see this file's top docblock for why that's
                // safe (the real charge is always re-derived server-side). ?>
          <?php if (needsShipping($items)): ?><div class="d-flex justify-content-between mb-2"><span><?= e(__('common.shipping')) ?></span><span id="checkoutShippingCost"><?= $shipping > 0 ? formatPrice($shown['shipping']) : e(__('common.free')) ?></span></div><?php endif; ?>
          <hr>
          <?php if (!$shown['net']): ?>
          <div class="d-flex justify-content-between fw-bold fs-5" role="status"><span><?= e(__('common.total')) ?></span><span id="checkoutTotal"><?= formatPrice($shown['total']) ?></span></div>
          <?php endif; // prices without tax: it is added before the total ?>
          <div id="checkoutTaxes" class="mb-3">
            <?php foreach (taxLines($shown) as $label => $amount): ?>
              <div class="d-flex justify-content-between small text-secondary"><span><?= e($label) ?></span><span><?= $amount ?></span></div>
            <?php endforeach; ?>
          </div>
          <?php if ($shown['net']): ?>
          <div class="d-flex justify-content-between fw-bold fs-5" role="status"><span><?= e(__('common.total')) ?></span><span id="checkoutTotal"><?= formatPrice($shown['total']) ?></span></div>
          <?php endif; ?>
          <?php // Disabled rather than hidden when there's no way to pay, so
                // it's still visible as a clear dead-end instead of just
                // vanishing - matches the warning box shown above in the
                // payment-method fieldset. ?>
          <p class="small text-secondary"><?= strtr(e(__($termsRequired ? 'checkout.legal_note_short' : 'checkout.legal_note')), $legalLinks) ?></p>
          <?php if ($termsRequired): // never ticked beforehand ?>
          <div class="form-check small mb-3"><input class="form-check-input" type="checkbox" id="terms" name="terms" value="1" required><label class="form-check-label" for="terms"><?= strtr(e(__('terms.accept')), $legalLinks) ?></label></div>
          <?php endif; ?>
          <?php if (array_filter(array_column($items, 'is_digital'))): // never ticked beforehand: the law wants an express consent ?>
          <div class="form-check small mb-3"><input class="form-check-input" type="checkbox" id="download_consent" name="download_consent" value="1" required><label class="form-check-label" for="download_consent"><?= e(__('checkout.download_consent')) ?></label></div>
          <?php endif; ?>
          <button class="btn btn-primary w-100" type="submit" <?= empty($availablePaymentMethods) ? 'disabled' : '' ?>><?= e(__('checkout.place_order')) ?></button>
        </div>
      </div>
    </div>
  </div>
</form>

<?php // The sums for every shipping method, without and with the fee for cash on delivery, as
      // finished texts for main.js. The server calculates all of it again when the order is placed. ?>
<div id="checkoutSums" hidden data-sums="<?= e((string)json_encode($sums)) ?>"></div>
