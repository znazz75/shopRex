<?php
/**
 * Storefront shopping cart page - lists everything currently in the
 * session-based cart (Models\Cart, rehydrated from the DB on every load so
 * prices/stock shown here are always current, never stale - see claude_architecture.md's
 * "Cart" section) with editable quantities, a remove button per line, and
 * an order summary. Rendered by Controllers\Storefront\CartController::index()
 * at /cart. Just the body; Core\Renderer::render() wraps it with the
 * theme's header.php/footer.php.
 *
 * Both forms on this page (quantity update, remove) post to
 * Controllers\Storefront\CartController::handleAction() - a single POST
 * endpoint dispatched by an 'action' hidden field (add|update|remove). All actual
 * cart mutation happens through Models\Cart's API server-side; this view
 * never touches $_SESSION directly.
 *
 * @var array<int, array<string, mixed>> $items Cart line items - each has key (a
 * unique identifier for this exact
 * product+option combination, used to
 * target quantity/remove actions at
 * one row), name/slug/image,
 * option_label (blank if the product
 * has no options), unit_price,
 * quantity, line_total (unit_price *
 * quantity), available_stock, and
 * max_order_quantity (0/null = no cap).
 * @var float  $subtotal Sum of every line item's line_total,
 * before shipping/tax.
 * @var float  $shipping The cheapest currently-available
 * shipping method's cost for this
 * cart's weight/subtotal/quantity (0.0
 * if no method qualifies, shown as "Free").
 * @var array<int, array<string, mixed>> $activeShippingMethods Every shipping method that currently
 * qualifies for this cart - only its
 * count matters here (>1 means the
 * shown $shipping cost is a "from"
 * price, not necessarily what checkout
 * will actually charge).
 * @var string $continueShoppingUrl Where the "Continue shopping" link
 * goes - the last product page visited
 * this session, or the homepage if none.
 * @var array<string, mixed>|null $coupon The coupon that was entered, null if there is none
 * @var string $couponCode Code as entered, "" for none
 * @var string|null $couponProblem Why the coupon doesn't apply, null if it does
 * @var float $discount What the coupon takes off
 * @var array<string, mixed> $sums The sums as the customer sees them, from Services\ShownSums
 * @var string[] $shortfalls What keeps the cart from being ordered, e.g. a minimum quantity
 * @var int|null $quoteId Id of the quote being ordered, null for the usual cart
 * @var bool $mayRequestQuote Whether the customer can ask for a quote
 * @var string|null $noDelivery Name of the country if nothing can be sent there
 */
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
  <h1 class="h3 mb-0"><?= e(__('cart.title')) ?></h1>
  <a class="btn btn-outline-secondary btn-sm" href="<?= e($continueShoppingUrl) ?>"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i><?= e(__('common.continue_shopping')) ?></a>
</div>

<?php // Nothing in the cart - point the shopper back to shopping instead of
      // showing an empty table/summary card. ?>
<?php if (empty($items)): ?>
  <p class="text-secondary"><?= e(__('cart.empty')) ?> <a href="<?= rtrim(SITE_URL, '/') ?>/"><?= e(__('common.continue_shopping')) ?></a>.</p>
<?php else: ?>
  <?php if ($quoteId !== null): ?>
    <form method="post" action="<?= rtrim(SITE_URL, '/') ?>/cart/remove" class="alert alert-info d-flex justify-content-between align-items-center flex-wrap gap-2">
      <?= csrfField() ?><input type="hidden" name="action" value="remove">
      <span><?= e(__('quote.in_cart', ['number' => \ShopRex\Services\Quotes::number($quoteId)])) ?></span><button class="btn btn-sm btn-outline-secondary" type="submit"><?= e(__('quote.leave')) ?></button>
    </form>
  <?php endif; ?>
  <?php if ($noDelivery): ?><div class="alert alert-warning"><?= e(__('checkout.no_delivery', ['country' => $noDelivery])) ?></div><?php endif; ?>
  <div class="row g-4">
    <div class="col-lg-8">
      <?php // The whole line-item table is ONE form that posts every row's
            // new quantity[key]=N at once to /cart/update - not one form per
            // row. The per-row remove button below is a separate mechanism
            // (see the `form="remove-..."` attribute a few lines down). ?>
      <form method="post" action="<?= rtrim(SITE_URL, '/') ?>/cart/update">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="update">
        <div class="table-responsive">
          <table class="table align-middle cart-table" role="table" aria-label="<?= e(__('cart.title')) ?>">
            <thead role="rowgroup">
              <tr role="row">
                <th role="columnheader" scope="col"><?= srOnly(__('a11y.image')) ?></th><th role="columnheader" scope="col"><?= e(__('cart.product')) ?></th>
                <th role="columnheader" scope="col"><?= e(__('common.price')) ?></th>
                <th role="columnheader" scope="col"><?= e(__('common.quantity')) ?></th><th role="columnheader" scope="col" class="text-end"><?= e(__('common.total')) ?></th><th role="columnheader" scope="col"><?= srOnly(__('a11y.actions')) ?></th>
              </tr>
            </thead>
            <tbody role="rowgroup">
              <?php foreach ($items as $item): ?>
                <tr role="row">
                  <td role="cell"><img class="cart-thumb" src="<?= e($item['image']) ?>" alt=""></td>
                  <td role="cell">
                    <a class="text-body fw-semibold text-decoration-none" href="<?= rtrim(SITE_URL, '/') ?>/product/<?= e($item['slug']) ?>"><?= e($item['name']) ?></a>
                    <?php if ($item['option_label']): ?><br><small class="text-secondary"><?= e($item['option_label']) ?></small><?php endif; ?>
                    <?php $facts = array_filter([basePriceText($item, $item['unit_price'], true), deliveryTimeText($item), $item['contains_battery'] ? __('product.contains_battery') : '']); ?>
                    <?php if ($facts): ?><br><small class="text-secondary"><?= e(implode(' · ', $facts)) ?></small><?php endif; ?>
                    <?php // Since the cart is rehydrated from the DB on every
                          // load, stock may have dropped below what's already
                          // in the cart (someone else bought the last few) -
                          // flag it here rather than silently clamping, so
                          // checkout doesn't surprise the shopper later. ?>
                    <?php if ($item['quantity'] > $item['available_stock']): ?>
                      <br><small class="text-danger"><?= e(__('cart.only_left', ['n' => $item['available_stock']])) ?></small>
                    <?php endif; ?>
                  </td>
                  <td role="cell"><?= formatPrice(\ShopRex\Services\ShownSums::line($item, $sums['net'])['unit']) ?></td>
                  <td role="cell">
                    <?php // The max="" attribute is a client-side convenience
                          // only (caps the number spinner) - the server
                          // re-validates against real stock/limits on submit
                          // regardless of what value is posted here. ?>
                    <?php if ($quoteId !== null): ?><?= (int)$item['quantity'] ?><?php else: ?>
                    <input class="form-control form-control-sm" type="number" min="0" step="<?= (int)$item['quantity_step'] ?>" max="<?= (int)($item['max_order_quantity'] ?? 99) ?>" style="width:80px;" aria-label="<?= e(__('cart.quantity_of', ['name' => $item['name']])) ?>"
                           name="quantity[<?= e($item['key']) ?>]" value="<?= (int)$item['quantity'] ?>">
                    <?php endif; ?>
                    <?php if ($item['max_order_quantity']): ?>
                      <br><small class="text-secondary"><?= e(__('product.max_order_quantity_note', ['n' => $item['max_order_quantity']])) ?></small>
                    <?php endif; ?>
                  </td>
                  <td role="cell" class="text-end fw-semibold"><?= formatPrice(\ShopRex\Services\ShownSums::line($item, $sums['net'])['total']) ?></td>
                  <td role="cell">
                    <?php // This button is physically inside the "update"
                          // form above, but the HTML5 form="remove-{key}"
                          // attribute makes it submit a *different*,
                          // standalone form instead (declared just below,
                          // outside the table) - that's how one row's trash
                          // icon can trigger "remove just this item" without
                          // nesting a second <form> inside the first (which
                          // HTML doesn't allow) or submitting every row's
                          // quantities along with it. ?>
                    <?php if ($quoteId === null): ?><button class="btn btn-sm btn-outline-danger" form="remove-<?= e($item['key']) ?>" type="submit" aria-label="<?= e(__('cart.remove_item', ['name' => $item['name']])) ?>">
                      <i class="bi bi-trash" aria-hidden="true"></i>
                    </button><?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php if ($quoteId === null): ?><button class="btn btn-outline-secondary" type="submit"><?= e(__('cart.update')) ?></button><?php endif; ?>
      </form>

      <?php // One tiny standalone form per line item, existing purely to be
            // the target of that row's remove button (form="remove-{key}"
            // above) - each posts action=remove + which item's key to drop. ?>
      <?php foreach ($items as $item): ?>
        <form id="remove-<?= e($item['key']) ?>" method="post" action="<?= rtrim(SITE_URL, '/') ?>/cart/remove" data-confirm="<?= e(__('cart.confirm_remove')) ?>">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="remove">
          <input type="hidden" name="key" value="<?= e($item['key']) ?>">
        </form>
      <?php endforeach; ?>
    </div>

    <div class="col-lg-4">
      <div class="card">
        <div class="card-body">
          <h2 class="h5"><?= e(__('cart.summary')) ?></h2>
          <div class="d-flex justify-content-between mb-2"><span><?= e(__('common.subtotal')) ?></span><span><?= formatPrice($sums['subtotal']) ?></span></div>
          <?php if ($coupon): ?><div class="d-flex justify-content-between mb-2 text-success"><span><?= e(__('coupon.discount', ['code' => $coupon['code']])) ?></span><span><?= $discount > 0 ? '-' . formatPrice($sums['discount']) : e(__('coupon.free_shipping')) ?></span></div><?php endif; ?>
          <?php // $shipping is the cheapest qualifying method's cost; if more
                // than one method currently qualifies, label it "from" since
                // checkout may offer (and the shopper may pick) a pricier
                // one. A cost of exactly 0 is shown as "Free" rather than
                // "€0.00". ?>
          <?php if (needsShipping($items)): ?>
          <div class="d-flex justify-content-between mb-2">
            <span><?= e(__('common.shipping')) ?><?= count($activeShippingMethods) > 1 ? ' (' . e(__('cart.shipping_from')) . ')' : '' ?></span>
            <span><?= $shipping > 0 ? formatPrice($sums['shipping']) : e(__('common.free')) ?></span>
          </div>
          <?php endif; ?>
          <hr>
          <?php $taxes = function () use ($sums): void { foreach (taxLines($sums) as $label => $amount): ?>
            <div class="d-flex justify-content-between small text-secondary"><span><?= e($label) ?></span><span><?= $amount ?></span></div>
          <?php endforeach; }; ?>
          <?php if ($sums['net']) { $taxes(); } // prices without tax: it is added before the total ?>
          <div class="d-flex justify-content-between fw-bold fs-5"><span><?= e(__('common.total')) ?></span><span><?= formatPrice($sums['total']) ?></span></div>
          <?php if (!$sums['net']) { $taxes(); } ?>
          <div class="mb-3"></div>
          <?php foreach ($shortfalls as $message): ?><p class="small text-danger mb-2"><?= e($message) ?></p><?php endforeach; ?>
          <?php if (!$shortfalls): ?><a class="btn btn-primary w-100" href="<?= rtrim(SITE_URL, '/') ?>/checkout"><?= e(__('cart.proceed_to_checkout')) ?></a><?php endif; ?>
          <?php if ($quoteId === null): // a quote has its own price ?>
          <form method="post" action="<?= rtrim(SITE_URL, '/') ?>/cart/coupon" class="mt-3">
            <?= csrfField() ?>
            <label class="form-label small" for="couponCode"><?= e(__('coupon.code')) ?></label>
            <div class="input-group">
              <input class="form-control" type="text" id="couponCode" name="code" maxlength="40" autocomplete="off"<?= $couponProblem ? ' aria-invalid="true" aria-describedby="couponProblem"' : '' ?> value="<?= e($couponCode) ?>"<?= $coupon ? ' readonly' : '' ?>>
              <?php if (!$coupon): ?><button class="btn btn-outline-secondary" type="submit"><?= e(__('coupon.apply')) ?></button><?php endif; ?>
              <?php if ($couponCode !== ''): ?><button class="btn btn-outline-danger" type="submit" name="code" value=""><?= e(__('coupon.remove')) ?></button><?php endif; ?>
            </div>
            <?php if ($couponProblem): ?><p class="small text-danger mt-1 mb-0" id="couponProblem"><?= e($couponProblem) ?></p><?php endif; ?>
          </form>
          <?php endif; ?>
          <?php if ($mayRequestQuote && $quoteId === null): ?>
          <form method="post" action="<?= rtrim(SITE_URL, '/') ?>/cart/quote" class="mt-4">
            <?= csrfField() ?>
            <label class="form-label small" for="quote_message"><?= e(__('quote.request_label')) ?></label>
            <textarea class="form-control mb-2" id="quote_message" name="message" rows="2" maxlength="2000"></textarea>
            <button class="btn btn-outline-secondary w-100" type="submit"><?= e(__('quote.request')) ?></button>
          </form>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
<?php endif; ?>
