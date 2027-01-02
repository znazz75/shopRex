<?php
/**
 * Storefront order confirmation page - shown right after checkout, and
 * revisitable afterwards by whoever is allowed to see it. Rendered by
 * Controllers\Storefront\OrderController::confirmation() at
 * /order/{orderNumber}/confirmation. Just the body; Core\Renderer::render()
 * wraps it with the theme's header.php/footer.php.
 *
 * Access control happens entirely in the controller before this view is
 * ever reached (Order::isAccessibleBy() / OrderController::isAccessible()):
 * a visitor may view this page if they (a) are the order's own logged-in
 * customer, (b) are a logged-in admin, or (c) just placed this exact order
 * in this session (a guest checkout, right after payment, before any
 * account exists to "own" it) - session-tracked via 'last_order_id', not a
 * URL flag, so the grant can't be copy-pasted into another browser. If
 * none of those apply the controller renders order/not_found instead of
 * this file. This view has no further permission logic of its own.
 *
 * @var bool $hasXml Whether the invoice also exists as data (XRechnung)
 * @var \ShopRex\Models\Order $order The order to display - already
 * access-checked (see above).
 * @var array<int, array<string, mixed>> $items This order's line items, each
 * with product_name/option_summary
 *                                             (e.g. "Size: L", blank if none)/
 * quantity/total_price.
 * @var bool                  $invoiceExists True if a PDF invoice row exists
 * for this order yet (it may not,
 * e.g. immediately after a
 * pending bank-transfer order) -
 * controls whether the download
 * link at the bottom is shown.
 * @var string $downloadState See Services\Downloads::state()
 * @var bool $justOrdered Whether the order was placed a moment ago
 * @var string $pageTitle Title of the page, also read by the header
 * @var bool $paymentCancelled Whether the customer came back without paying
 */
?>

<?php // A same site-wide reminder as the header's test-mode banner, but
      // specific to this order - shown when the order itself was placed by
      // a test account (see claude_architecture.md's "Test accounts" section). ?>
<?php if ($order->isTestOrder): ?>
  <div class="alert alert-warning"><i class="bi bi-flask me-1" aria-hidden="true"></i><strong><?= e(__('nav.test_mode_title')) ?></strong> &mdash; <?= e(__('order.test_banner')) ?></div>
<?php endif; ?>

<h1 class="h3 mb-3"><?php if ($justOrdered): ?><i class="bi bi-check-circle text-success me-2" aria-hidden="true"></i><?= e(__('order.thank_you')) ?><?php else: ?><?= e($pageTitle) ?><?php endif; ?></h1>

<?php // PayPal/card orders whose payment was cancelled, interrupted or
      // couldn't be started - nothing is shipped before it has arrived. ?>
<?php if ($order->canPayOnline()): ?>
  <div class="alert alert-warning">
    <p><?= e(__($paymentCancelled ? 'order.payment_cancelled' : 'order.payment_open', ['amount' => formatPrice($order->total, $order->currency)])) ?></p>
    <form method="post" action="<?= rtrim(SITE_URL, '/') ?>/order/<?= urlencode($order->orderNumber) ?>/pay">
      <?= csrfField() ?>
      <button class="btn btn-primary btn-sm" type="submit"><?= e(__('order.pay_now')) ?></button>
    </form>
  </div>
<?php endif; ?>

<?php if ($justOrdered): ?><p><?= e(withColon(__('order.number'))) ?> <strong><?= e($order->orderNumber) ?></strong></p><?php endif; ?>
<p><?= e(withColon(__('order.status'))) ?> <span class="badge text-bg-secondary"><?= e(codeLabel($order->status)) ?></span>
   &middot; <?= e(withColon(__('order.payment'))) ?> <span class="badge text-bg-secondary"><?= e(codeLabel($order->paymentStatus)) ?></span></p>

<?php // Bank-transfer orders aren't paid at checkout time - show the
      // account details to wire the money to (falling back to the
      // BANK_* config constants if the equivalent setting was never
      // customized in Admin -> Settings) only while payment is still
      // pending; once it clears this block just stops matching. ?>
<?php if ($order->paymentMethod === 'bank_transfer' && $order->paymentStatus === 'pending'): ?>
  <div class="alert alert-info">
    <strong><?= e(__('order.bank_transfer_instructions', ['amount' => formatPrice($order->total, $order->currency)])) ?></strong><br>
    <?= e(withColon(__('order.bank_account_holder'))) ?> <?= e(getSetting('bank_account_holder', BANK_ACCOUNT_HOLDER)) ?><br>
    <?= e(withColon(__('order.bank_iban'))) ?> <?= e(getSetting('bank_iban', BANK_IBAN)) ?><br>
    <?= e(withColon(__('order.bank_bic'))) ?> <?= e(getSetting('bank_bic', BANK_BIC)) ?><br>
    <?= e(withColon(__('order.bank_name'))) ?> <?= e(getSetting('bank_name', BANK_NAME)) ?><br>
    <?= e(withColon(__('order.bank_reference'))) ?> <?= e($order->orderNumber) ?>
    <?php if (needsShipping($items)): // the part about downloads follows below ?><br><br><?= e(__('order.will_ship_on_payment')) ?><?php endif; ?>

  </div>
<?php endif; ?>

<?php // Same idea for "pay by invoice" (net terms) orders - a reminder
      // note only while payment is still outstanding. ?>
<?php if (in_array($order->paymentMethod, ['invoice', 'cash_on_pickup', 'cash_on_delivery'], true) && $order->paymentStatus === 'pending' && $order->status !== 'cancelled'): ?>
  <div class="alert alert-info">
    <?= e(__('order.' . $order->paymentMethod . '_instructions', ['amount' => formatPrice($order->total, $order->currency)])) ?>
  </div>
<?php endif; ?>
<?php // A direct debit that the customer has agreed to, but the bank hasn't carried out yet ?>
<?php if ($order->paymentProcessingAt !== null && $order->paymentStatus === 'pending'): ?>
  <div class="alert alert-info"><?= e(__('order.payment_processing', ['amount' => formatPrice($order->total, $order->currency)])) ?></div>
<?php endif; ?>

<?php if ($downloadState !== ''): ?>
  <h2 class="h5 mt-4"><?= e(__('download.title')) ?></h2>
  <?php require __DIR__ . '/download_list.php'; ?>
<?php endif; ?>

<?php $sums = \ShopRex\Services\ShownSums::ofOrder($order->toRow(), $items); ?>
<div class="table-responsive mt-3">
  <table class="table" aria-label="<?= e(__('order.item')) ?>">
    <thead><tr><th scope="col"><?= e(__('order.item')) ?></th><th scope="col"><?= e(__('common.quantity')) ?></th><th scope="col" class="text-end"><?= e(__('common.total')) ?></th></tr></thead>
    <tbody>
    <?php foreach ($items as $item): ?>
      <tr>
        <td><?= e($item['product_name']) ?><?= $item['option_summary'] ? '<br><small class="text-secondary">' . e($item['option_summary']) . '</small>' : '' ?></td>
        <td><?= (int)$item['quantity'] ?></td>
        <td class="text-end"><?= formatPrice(\ShopRex\Services\ShownSums::line($item, $sums['net'])['total'], $order->currency) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<div class="card" style="max-width:360px;margin-left:auto;">
  <div class="card-body">
    <div class="d-flex justify-content-between mb-2"><span><?= e(__('common.subtotal')) ?></span><span><?= formatPrice($sums['subtotal'], $order->currency) ?></span></div>
    <?php if ($order->couponCode): ?><div class="d-flex justify-content-between mb-2"><span><?= e(__('coupon.discount', ['code' => $order->couponCode])) ?></span><span><?= $order->discountTotal > 0 ? '-' . formatPrice($sums['discount'], $order->currency) : e(__('coupon.free_shipping')) ?></span></div><?php endif; ?>
    <?php if (needsShipping($items)): ?><div class="d-flex justify-content-between mb-2"><span><?= e(__('common.shipping')) ?><?= $order->shippingMethodName ? ' (' . e($order->shippingMethodName) . ')' : '' ?></span><span><?= formatPrice($sums['shipping'], $order->currency) ?></span></div><?php endif; ?>
    <hr>
    <?php if ($sums['net']): // prices without tax: it is added before the total ?><?php foreach (taxLines($sums, $order->currency) as $label => $amount): ?><div class="d-flex justify-content-between small text-secondary"><span><?= e($label) ?></span><span><?= $amount ?></span></div><?php endforeach; ?><?php endif; ?>
    <div class="d-flex justify-content-between fw-bold fs-5"><span><?= e(__('common.total')) ?></span><span><?= formatPrice($order->total, $order->currency) ?></span></div>
    <?php if (!$sums['net']): ?><?php foreach (taxLines($sums, $order->currency) as $label => $amount): ?><div class="d-flex justify-content-between small text-secondary"><span><?= e($label) ?></span><span><?= $amount ?></span></div><?php endforeach; ?><?php endif; ?>
    <?php if ($note = taxFreeNote($order->taxTreatment)): ?><p class="small text-secondary mb-0"><?= e($note) ?></p><?php endif; ?>
  </div>
</div>

<?php if ($justOrdered): ?><p class="mt-4"><?= e(__('order.confirmation_email_sent', ['email' => $order->customerEmail])) ?></p><?php endif; ?>
<?php // Only offer the invoice download once a PDF actually exists for
      // this order (see $invoiceExists above) - OrderController::downloadInvoice()
      // re-checks ownership/admin access again independently when this
      // link is followed, so nothing here needs to be trusted for security. ?>
<?php if ($invoiceExists): ?>
  <p class="mt-4"><a class="btn btn-outline-secondary btn-sm" href="<?= rtrim(SITE_URL, '/') ?>/order/<?= urlencode($order->orderNumber) ?>/invoice"><i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i><?= e(__('order.invoice_download')) ?></a>
    <?php if ($hasXml): ?><a class="btn btn-outline-secondary btn-sm" href="<?= rtrim(SITE_URL, '/') ?>/order/<?= urlencode($order->orderNumber) ?>/invoice.xml"><?= e(__('order.invoice_xml')) ?></a><?php endif; ?></p>
<?php endif; ?>
<?php if ($tracking = \ShopRex\Models\Order::trackingHtml($order->trackingCarrier, $order->trackingNumber)): ?>
  <p><i class="bi bi-truck me-1" aria-hidden="true"></i><?= e(withColon(__('order.tracking'))) ?> <?= $tracking // escaped there ?></p>
<?php endif; ?>
<?php $viewer = currentCustomer(); $own = $viewer && $order->customerId === (int)$viewer['id']; ?>
<?php if ($own && maintenanceMode() === 'off'): ?>
  <form method="post" action="<?= rtrim(SITE_URL, '/') ?>/order/<?= urlencode($order->orderNumber) ?>/again" class="mb-3"><?= csrfField() ?><button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i><?= e(__('order.again')) ?></button></form>
<?php endif; ?>
<?php if ($order->status !== 'cancelled' && ($own || ($order->customerId === null && !currentAdmin()))): ?>
  <p class="d-flex gap-2 flex-wrap">
    <a class="btn btn-outline-secondary btn-sm" href="<?= rtrim(SITE_URL, '/') ?>/withdrawal/<?= urlencode($order->orderNumber) ?>"><?= e(__('withdrawal.link')) ?></a>
    <?php if ($own): // warranty claims need an account ?>
    <a class="btn btn-outline-secondary btn-sm" href="<?= rtrim(SITE_URL, '/') ?>/account/orders/<?= urlencode($order->orderNumber) ?>/rma"><?= e(__('rma.title')) ?></a>
    <?php endif; ?>
  </p>
<?php endif; ?>
<?php if (maintenanceMode() === 'off'): ?>
<p><a href="<?= rtrim(SITE_URL, '/') ?>/"><?= e(__('common.continue_shopping')) ?></a></p>
<?php endif; ?>
