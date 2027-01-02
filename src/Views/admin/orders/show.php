<?php
/**
 * Admin -> Orders -> single order detail/edit page: shows the order's
 * customer/shipping info, line items, payment history, and a small form
 * to update its status/payment-status/admin notes.
 *
 * @var array<int, array{id: int, name: string, keys: string[], missing: int}> $licenseKeys See Services\Downloads::keysOf()
 * @var array<string, mixed> $order The order row itself - customer_email, shipping_*, subtotal/shipping_cost/tax_total/total, status, payment_status, admin_notes, is_test_order, etc.
 * @var string[] $statuses Every possible order status value, for the "Order Status" dropdown (looked up via 'admin.orders.status_'.$s, same keys as the orders list page's filter).
 * @var string[] $paymentStatuses Every possible payment status value, for the "Payment Status" dropdown (looked up via 'admin.order_view.pay_status_'.$s).
 * @var array<int, array<string, mixed>> $items This order's line items (product_name, option_summary, quantity, unit_price, total_price).
 * @var array<int, array<string, mixed>> $payments This order's payment attempts/records (payment_method, transaction_id, amount, status, created_at) - can be more than one row if a payment was retried.
 * @var array<string, mixed>|null $invoice The generated invoice for this order, or null if none exists yet (e.g. order not yet paid) - only used to decide whether to show the "download invoice" link.
 * @var array<int, array<string, mixed>> $products Every active product (id, name, sku, price), for the "Edit Line Items" card's product dropdowns.
 * @var array<int, array<string, mixed>> $shippingMethods Every active shipping method (id, name), for the "Edit Line Items" card's shipping method dropdown.
 * @var array<int, array<string, mixed>> $editLog This order's create/edit/cancel history (Services\OrderEditingService), newest first - action, summary, username, created_at.
 * @var bool       $canDelete Whether the current admin may cancel this order (AdminAuth::CAPABILITIES['orders_delete'] - Super Admin only) - the Cancel button/form only renders when true.
 * @var bool $canEdit Whether the admin may change orders
 * @var bool $canRefund Whether money can be sent back from here
 * @var array<int, array<string, mixed>> $downloadFiles Files the customer can download, see Services\Downloads
 * @var string $downloadState See Services\Downloads::state()
 * @var float $refundable Amount that can still be sent back
 * @var array<int, array<string, mixed>> $refunds Refunds so far
 */
?>
<div class="page-header">
  <h1><?= e(__('admin.order_view.heading', ['number' => $order['order_number']])) ?> <?php if ($order['is_test_order']): ?><span class="badge badge-pending"><?= e(__('admin.dashboard.test_badge')) ?></span><?php endif; ?></h1>
  <?php if ($canEdit && needsShipping($items)): ?>
    <form method="post" action="<?= rtrim(SITE_URL, '/') ?>/admin/orders/bulk" target="_blank" style="display:inline;">
      <?= csrfField() ?><input type="hidden" name="ids[]" value="<?= (int)$order['id'] ?>">
      <button class="btn btn-secondary" type="submit" name="action" value="delivery"><?= e(__('papers.delivery_note')) ?></button>
    </form>
  <?php endif; ?>
  <?php /* Reuses the storefront's own invoice-download route (/order/{number}/invoice, the same one a customer uses) rather than a separate admin-only PDF endpoint - see Services\InvoiceGenerator. Only shown once an invoice actually exists for this order. */ ?>
  <?php if ($invoice): ?>
    <a class="btn btn-secondary" href="<?= rtrim(SITE_URL, '/') ?>/order/<?= urlencode($order['order_number']) ?>/invoice" target="_blank"><?= e(__('admin.order_view.download_invoice', ['number' => $invoice['invoice_number']])) ?><?= newWindowHint() ?></a>
    <?php if (\ShopRex\Services\InvoiceGenerator::xmlFile($invoice)): ?><a class="btn btn-secondary" href="<?= rtrim(SITE_URL, '/') ?>/order/<?= urlencode($order['order_number']) ?>/invoice.xml"><?= e(__('order.invoice_xml')) ?></a><?php endif; ?>
    <?php /* Re-sends the same PDF already shown by the download link above, as an email attachment - Services\Mailer::sendInvoiceEmail(). A plain POST form styled as a button, not a link, since it's a state-changing action (sends an email, writes to email_log). */ ?>
    <form method="post" action="<?= rtrim(SITE_URL, '/') ?>/admin/orders/<?= (int)$order['id'] ?>/resend-invoice" style="display:inline;">
      <?= csrfField() ?>
      <button class="btn btn-secondary" type="submit"><?= e(__('admin.orders.resend.submit')) ?></button>
    </form>
  <?php endif; ?>
  <?php /* Services\PaymentReminderService. Only shown while the order is actually still unpaid; always available regardless of the Admin -> Settings -> Payment Reminders automatic-send toggle, which only controls the daily cron sweep. */ ?>
  <?php if ($canEdit && $order['payment_status'] === 'pending' && !in_array($order['status'], ['cancelled', 'refunded'], true)): ?>
    <form method="post" action="<?= rtrim(SITE_URL, '/') ?>/admin/orders/<?= (int)$order['id'] ?>/send-payment-reminder" style="display:inline;">
      <?= csrfField() ?>
      <button class="btn btn-secondary" type="submit"><?= e(__('admin.orders.payment_reminder.submit')) ?></button>
    </form>
    <?php if (!empty($order['payment_reminder_sent_at'])): ?>
      <small style="color:var(--color-muted);display:block;margin-top:4px;"><?= e(__('admin.orders.payment_reminder.last_sent', ['date' => formatLocalDate($order['payment_reminder_sent_at'])])) ?></small>
    <?php endif; ?>
  <?php endif; ?>
</div>
<?php if ($order['payment_problem']): ?>
  <div class="flash flash-error"><?= e(__('admin.payment_problem.' . $order['payment_problem'])) ?></div>
<?php endif; ?>

<?php /* Extra, more prominent warning banner (beyond the small badge in the heading) reminding the admin this order used TestGateway and never touched real stock/finance figures - see claude_architecture.md's "Test accounts" section. */ ?>
<?php if ($order['is_test_order']): ?>
  <div class="flash flash-info"><i class="bi-flask" style="font-style:normal;">&#9888;</i> <?= e(__('admin.order_view.test_order_notice')) ?></div>
<?php endif; ?>

<div class="card">
  <p><strong><?= e(withColon(__('admin.dashboard.customer'))) ?></strong> <?= e($order['customer_email']) ?></p>
  <p><strong><?= e(withColon(__('admin.order_view.placed'))) ?></strong> <?= e(formatLocalDate($order['created_at'], true)) ?></p>
  <p><strong><?= e(withColon(__('admin.orders.payment_method'))) ?></strong> <?= e(codeLabel($order['payment_method'])) ?></p>
  <p><strong><?= e(withColon(__(needsShipping($items) ? 'checkout.shipping_address' : 'checkout.billing_address'))) ?></strong><br>
    <?= e($order['shipping_name']) ?><br>
    <?= e($order['shipping_address1']) ?><?php if ($order['shipping_address2']): ?><br><?= e($order['shipping_address2']) ?><?php endif; ?><br>
    <?= e($order['shipping_postal_code']) ?> <?= e($order['shipping_city']) ?><br>
    <?= e($order['shipping_country']) ?>
  </p>
  <?php if ($order['terms_version_id']): ?><p><small><?= e(__('admin.terms.order', ['date' => formatLocalDate($order['created_at'], true)])) ?><?php if (adminCan(currentAdmin(), 'pages')): ?> <a href="<?= rtrim(SITE_URL, '/') ?>/admin/terms?version=<?= (int)$order['terms_version_id'] ?>"><?= e(__('admin.terms.read')) ?></a><?php endif; ?></small></p><?php endif; ?>
  <?php /* Customer-submitted notes are optional, so only shown when present; nl2br(e(...)) escapes the text first (safe from injected HTML) and then converts the customer's own line breaks into <br> tags so multi-line notes still read correctly. */ ?>
  <?php if ($order['customer_notes']): ?><p><strong><?= e(withColon(__('admin.order_view.customer_notes'))) ?></strong> <?= nl2br(e($order['customer_notes'])) ?></p><?php endif; ?>
</div>

<div class="card">
  <h2 style="margin-top:0;"><?= e(__('admin.order_view.items')) ?></h2>
  <div class="table-scroll"><table class="data-table" aria-label="<?= e(__('admin.order_view.items')) ?>">
    <thead><tr><th scope="col"><?= e(__('admin.product')) ?></th><th scope="col"><?= e(__('admin.order_view.qty')) ?></th><th scope="col"><?= e(__('admin.order_view.unit_price')) ?></th><th scope="col"><?= e(__('common.total')) ?></th></tr></thead>
    <tbody>
    <?php /* option_summary is a human-readable string of any chosen product options (e.g. "Size: L, Color: Red") - only shown as a second line when the item actually has options. */ ?>
    <?php foreach ($items as $item): ?>
      <tr>
        <td><?= e($item['product_name']) ?><?= $item['option_summary'] ? '<br><small>' . e($item['option_summary']) . '</small>' : '' ?><?= $item['is_digital'] ? '<br><small>' . e(__('admin.products.download')) . '</small>' : '' ?></td>
        <td><?= (int)$item['quantity'] ?></td>
        <td><?= formatPrice((float)$item['unit_price'], $order['currency']) ?></td>
        <td><?= formatPrice((float)$item['total_price'], $order['currency']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php /* Order totals breakdown - these are the amounts frozen onto the order at checkout time (not recalculated live), so this always reflects what the customer actually paid even if tax rates/shipping prices change later. */ ?>
  <div style="max-width:280px;margin-left:auto;margin-top:14px;">
    <div style="display:flex;justify-content:space-between;"><span><?= e(__('common.subtotal')) ?></span><span><?= formatPrice((float)$order['subtotal'], $order['currency']) ?></span></div>
    <?php if ($order['coupon_code']): ?><div style="display:flex;justify-content:space-between;"><span><?= e(__('coupon.discount', ['code' => $order['coupon_code']])) ?></span><span><?= (float)$order['discount_total'] > 0 ? '-' . formatPrice((float)$order['discount_total'], $order['currency']) : e(__('coupon.free_shipping')) ?></span></div><?php endif; ?>
    <?php if (needsShipping($items) || (float)$order['shipping_cost'] > 0): ?><div style="display:flex;justify-content:space-between;"><span><?= e(__('common.shipping')) ?><?= !empty($order['shipping_method_name']) ? ' (' . e($order['shipping_method_name']) . ')' : '' ?></span><span><?= formatPrice((float)$order['shipping_cost'], $order['currency']) ?></span></div><?php endif; ?>
    <div style="display:flex;justify-content:space-between;font-weight:700;border-top:1px solid var(--color-border);padding-top:6px;margin-top:6px;"><span><?= e(__('common.total')) ?></span><span><?= formatPrice((float)$order['total'], $order['currency']) ?></span></div>
    <?php if ($note = taxFreeNote($order['tax_treatment'])): ?><small><?= e($note) ?></small><?php endif; ?>
    <?php foreach (taxLines(\ShopRex\Services\ShownSums::ofOrder(['shows_net' => 0] + $order, $items), $order['currency']) as $label => $amount): // staff always see the full prices ?>
      <div style="display:flex;justify-content:space-between;"><small><?= e($label) ?></small><small><?= $amount ?></small></div>
    <?php endforeach; ?>
  </div>
</div>

<?php if ($downloadState !== ''): // Services\Downloads ?>
<div class="card">
  <h2 style="margin-top:0;"><?= e(__('admin.order_downloads.heading')) ?></h2>
  <p><?= e(__('admin.order_downloads.' . $downloadState)) ?>
    <?php if (in_array($downloadState, ['open', 'expired'], true)): ?><?= e($order['downloads_until'] ? __('download.until', ['date' => formatLocalDate($order['downloads_until'])]) : __('download.for_ever')) ?><?php endif; ?></p>
  <?php if ($order['download_consent_at']): ?><p><small><?= e(__('admin.order_downloads.consent', ['date' => formatLocalDate($order['download_consent_at'], true)])) ?></small></p><?php endif; ?>
  <?php if ($downloadFiles): ?>
  <div class="table-scroll"><table class="data-table" aria-label="<?= e(__('admin.order_downloads.heading')) ?>">
    <thead><tr><th scope="col"><?= e(__('admin.product')) ?></th><th scope="col"><?= e(__('admin.product_files.file')) ?></th><th scope="col"><?= e(__('admin.product_files.downloads')) ?></th><th scope="col"><?= e(__('admin.order_downloads.last')) ?></th></tr></thead>
    <tbody>
    <?php foreach ($downloadFiles as $file): ?>
      <tr><td><?= e($file['product_name']) ?></td><td><?= e($file['file_name']) ?></td>
        <td><?= (int)$file['download_count'] ?><?= $file['left'] !== null ? ' / ' . ((int)$file['download_count'] + $file['left']) : '' ?></td>
        <td><?= $file['last_download_at'] ? e(formatLocalDate($file['last_download_at'], true)) : '-' ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php elseif (!$licenseKeys && $downloadState === 'open'): ?><div class="flash flash-error"><?= e(__('admin.product_files.none_yet')) ?></div><?php endif; ?>
  <?php foreach ($licenseKeys as $line): ?>
    <p><strong><?= e(withColon(__('license.keys_for', ['product' => $line['name']]))) ?></strong> <?= implode(', ', array_map(fn ($key) => '<code>' . e($key) . '</code>', $line['keys'])) ?>
      <?php if ($line['missing']): ?><span class="badge badge-cancelled"><?= e(__('admin.license_keys.missing', ['n' => $line['missing']])) ?></span><?php endif; ?></p>
    <?php if ($line['missing'] && \ShopRex\Core\Auth\AdminAuth::can('license_keys')): ?>
    <form method="post" action="<?= rtrim(SITE_URL, '/') ?>/admin/orders/<?= (int)$order['id'] ?>/license-keys">
      <?= csrfField() ?><input type="hidden" name="item_id" value="<?= $line['id'] ?>">
      <div class="form-group"><label for="license_keys_<?= $line['id'] ?>"><?= e(__('admin.license_keys.for_order', ['product' => $line['name']])) ?></label>
        <textarea id="license_keys_<?= $line['id'] ?>" name="license_keys" rows="<?= min(6, $line['missing'] + 1) ?>" required style="font-family:monospace;"></textarea></div>
      <button class="btn" type="submit"><?= e(__('admin.license_keys.send')) ?><?= srOnly($line['name']) ?></button>
    </form>
    <?php endif; ?>
  <?php endforeach; ?>
  <?php if ($canEdit && in_array($downloadState, ['open', 'expired'], true)): ?>
  <form method="post" action="<?= rtrim(SITE_URL, '/') ?>/admin/orders/<?= (int)$order['id'] ?>/downloads" style="margin-top:14px;">
    <?= csrfField() ?>
    <?php if ($downloadState === 'open'): ?><button class="btn btn-secondary" name="action" value="send"><?= e(__('admin.order_downloads.send')) ?></button><?php endif; ?>
    <button class="btn btn-secondary" name="action" value="renew"><?= e(__('admin.order_downloads.renew')) ?></button>
    <p style="color:var(--color-muted);font-size:0.8125rem;"><?= e(__('admin.order_downloads.renew_hint')) ?></p>
  </form>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($canEdit && $order['status'] !== 'cancelled'): ?>
<div class="card">
  <h2 style="margin-top:0;"><?= e(__('admin.orders.edit.heading')) ?></h2>
  <p style="color:var(--color-muted);font-size:0.8125rem;"><?= e(__('admin.orders.edit.hint')) ?></p>
  <?php /* Only shown when an invoice already exists for this order - see Services\OrderEditingService's class docblock for exactly what "regenerates in place" means here (same invoice number, not a compliant credit note). */ ?>
  <?php if ($invoice): ?>
    <div class="flash flash-info"><?= e(__('admin.orders.edit.invoice_warning')) ?></div>
  <?php endif; ?>
  <form method="post" action="<?= rtrim(SITE_URL, '/') ?>/admin/orders/<?= (int)$order['id'] ?>/items">
    <?= csrfField() . seenField('order_items', (int)$order['id']) ?>
    <div class="form-group">
      <label for="edit_shipping_method_id"><?= e(__('checkout.shipping_method')) ?></label>
      <select id="edit_shipping_method_id" name="shipping_method_id">
        <option value=""><?= e(__('admin.orders.create.no_shipping')) ?></option>
        <?php foreach ($shippingMethods as $m): ?>
          <option value="<?= (int)$m['id'] ?>" <?= (int)($order['shipping_method_id'] ?? 0) === (int)$m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div id="editItemRows"></div>
    <button type="button" class="btn btn-sm btn-secondary" onclick="addEditItemRow();focusLastRow(this)"><?= e(__('admin.orders.create.add_row')) ?></button>
    <div style="margin-top:14px;"><button class="btn" type="submit"><?= e(__('admin.orders.edit.submit')) ?></button></div>
  </form>
</div>
<?php endif; ?>

<div class="card">
  <h2 style="margin-top:0;"><?= e(__('admin.order_view.payments')) ?></h2>
  <div class="table-scroll"><table class="data-table" aria-label="<?= e(__('admin.order_view.payments')) ?>">
    <thead><tr><th scope="col"><?= e(__('admin.order_view.method')) ?></th><th scope="col"><?= e(__('admin.order_view.transaction_id')) ?></th><th scope="col"><?= e(__('admin.order_view.amount')) ?></th><th scope="col"><?= e(__('common.status')) ?></th><th scope="col"><?= e(__('common.date')) ?></th></tr></thead>
    <tbody>
    <?php /* One row per payment attempt (a retried/reattempted payment shows as multiple rows here). The badge maps the internal 'completed' status to the more customer-facing 'paid' CSS class name; every other status uses its own name directly as the badge class. */ ?>
    <?php foreach ($payments as $p): ?>
      <tr>
        <td><?= e(codeLabel($p['payment_method'])) ?></td>
        <td><?= e($p['transaction_id'] ?? '-') ?></td>
        <td><?= formatPrice((float)$p['amount'], $order['currency']) ?></td>
        <td><span class="badge badge-<?= e($p['status'] === 'completed' ? 'paid' : $p['status']) ?>"><?= e(codeLabel($p['status'])) ?></span></td>
        <td><?= e(formatLocalDate($p['created_at'], true)) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>

<?php if ($refunds || $refundable > 0): // Services\RefundService ?>
<div class="card">
  <h2 style="margin-top:0;"><?= e(__('admin.refund.heading')) ?></h2>
  <?php if ($refunds): ?>
  <div class="table-scroll"><table class="data-table" aria-label="<?= e(__('admin.refund.heading')) ?>">
    <thead><tr><th scope="col"><?= e(__('common.date')) ?></th><th scope="col"><?= e(__('admin.order_view.amount')) ?></th><th scope="col"><?= e(__('common.status')) ?></th><th scope="col"><?= e(__('admin.refund.reason')) ?></th><th scope="col"><?= e(__('admin.orders.log.by')) ?></th></tr></thead>
    <tbody>
    <?php foreach ($refunds as $refund): ?>
      <tr>
        <td><?= e(formatLocalDate($refund['created_at'], true)) ?></td>
        <td><?= formatPrice((float)$refund['amount'], $order['currency']) ?></td>
        <td><span class="badge badge-<?= ['completed' => 'paid', 'failed' => 'failed', 'pending' => 'pending'][$refund['status']] ?>"><?= e(__('admin.refund.status_' . $refund['status'])) ?></span>
          <?php if ($refund['message']): ?><br><small><?= e($refund['message']) ?></small><?php endif; ?></td>
        <td><?= e($refund['reason'] ?? '-') ?></td>
        <td><?= e($refund['username'] ?? '-') ?></td>
      </tr>
      <?php if ($refund['status'] === 'pending' && $canRefund): ?>
      <tr><td colspan="5">
        <p><?= e(__('admin.refund.pending_hint')) ?></p>
        <form method="post" action="<?= rtrim(SITE_URL, '/') ?>/admin/orders/<?= (int)$order['id'] ?>/refund/<?= (int)$refund['id'] ?>">
          <?= csrfField() ?>
          <?php if ($refund['can_retry']): ?><button class="btn btn-sm" name="action" value="retry"><?= e(__('admin.refund.retry')) ?></button><?php endif; ?>
          <button class="btn btn-sm btn-secondary" name="action" value="completed"><?= e(__('admin.refund.was_paid')) ?></button>
          <button class="btn btn-sm btn-secondary" name="action" value="failed"><?= e(__('admin.refund.was_not_paid')) ?></button>
        </form>
      </td></tr>
      <?php endif; ?>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
  <?php if ($refundable > 0): ?>
  <p style="color:var(--color-muted);font-size:0.8125rem;"><?= e(__('admin.refund.hint', ['method' => codeLabel($order['payment_method']), 'max' => formatPrice($refundable, $order['currency'])])) ?></p>
  <form method="post" action="<?= rtrim(SITE_URL, '/') ?>/admin/orders/<?= (int)$order['id'] ?>/refund" data-confirm="<?= e(__('admin.refund.confirm')) ?>">
    <?= csrfField() ?>
    <input type="hidden" name="refund_count" value="<?= count($refunds) ?>">
    <div class="form-grid">
      <div class="form-group"><label for="refund_amount"><?= e(__('admin.order_view.amount')) ?></label><input type="number" id="refund_amount" name="amount" step="0.01" min="0.01" max="<?= number_format($refundable, 2, '.', '') ?>" value="<?= number_format($refundable, 2, '.', '') ?>" required></div>
      <div class="form-group"><label for="refund_reason"><?= e(__('admin.refund.reason')) ?></label><input type="text" id="refund_reason" name="reason" maxlength="255"></div>
    </div>
    <button class="btn btn-danger" type="submit"><?= e(__('admin.refund.submit')) ?></button>
  </form>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($canEdit): ?>
<div class="card">
  <h2 style="margin-top:0;"><?= e(__('admin.order_view.update_order')) ?></h2>
  <form method="post" action="<?= rtrim(SITE_URL, '/') ?>/admin/orders/<?= (int)$order['id'] ?>">
    <?= csrfField() . seenFields(array_intersect_key($order, array_flip(['status', 'payment_status', 'admin_notes', 'tracking_carrier', 'tracking_number']))) ?>
    <div class="form-grid">
      <div class="form-group">
        <label for="status"><?= e(__('admin.order_view.order_status')) ?></label>
        <select id="status" name="status">
          <?php foreach ($statuses as $s): ?>
            <option value="<?= $s ?>" <?= $order['status'] === $s ? 'selected' : '' ?>><?= e(__('admin.orders.status_' . $s)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label for="payment_status"><?= e(__('admin.order_view.payment_status')) ?></label>
        <select id="payment_status" name="payment_status">
          <?php foreach ($paymentStatuses as $s): ?>
            <option value="<?= $s ?>" <?= $order['payment_status'] === $s ? 'selected' : '' ?>><?= e(__('admin.order_view.pay_status_' . $s)) ?></option>
          <?php endforeach; ?>
        </select>
        <?php if ($refundable > 0): ?><small style="color:var(--color-muted);"><?= e(__('admin.refund.status_only_records')) ?></small><?php endif; ?>
      </div>
    </div>
    <div class="form-grid">
      <div class="form-group">
        <label for="tracking_carrier"><?= e(__('admin.order_view.carrier')) ?></label>
        <select id="tracking_carrier" name="tracking_carrier">
          <option value=""><?= e(__('admin.order_view.carrier_other')) ?></option>
          <?php foreach (\ShopRex\Models\Order::CARRIERS as $key => [$label]): ?>
            <option value="<?= $key ?>" <?= $order['tracking_carrier'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group"><label for="tracking_number"><?= e(__('order.tracking')) ?></label><input type="text" id="tracking_number" name="tracking_number" maxlength="100" value="<?= e($order['tracking_number'] ?? '') ?>"></div>
    </div>
    <div class="form-group">
      <label for="admin_notes"><?= e(__('admin.order_view.admin_notes')) ?></label>
      <textarea id="admin_notes" name="admin_notes" rows="3"><?= e($order['admin_notes'] ?? '') ?></textarea>
    </div>
    <?php if ($order['payment_problem']): ?>
    <div class="form-group">
      <label><input type="checkbox" name="payment_checked" value="<?= e($order['payment_problem']) ?>" style="width:auto;"> <?= e(__('admin.payment_problem.done')) ?></label>
    </div>
    <?php endif; ?>
    <?php /* Unchecked by default (no "checked" attribute or value passed in) - saving a status change is silent unless the admin explicitly opts in to emailing the customer about it. */ ?>
    <div class="form-group">
      <label><input type="checkbox" name="notify_customer" value="1" style="width:auto;"> <?= e(__('admin.order_view.notify_customer')) ?></label>
    </div>
    <button class="btn" type="submit"><?= e(__('admin.order_view.save_changes')) ?></button>
  </form>
</div>
<?php elseif ($order['admin_notes']): ?>
<div class="card"><p><strong><?= e(withColon(__('admin.order_view.admin_notes'))) ?></strong> <?= nl2br(e($order['admin_notes'])) ?></p></div>
<?php endif; ?>

<div class="card">
  <h2 style="margin-top:0;"><?= e(__('admin.orders.log.heading')) ?></h2>
  <?php if (empty($editLog)): ?>
    <p style="color:var(--color-muted);"><?= e(__('admin.orders.log.none_yet')) ?></p>
  <?php else: ?>
    <div class="table-scroll"><table class="data-table" aria-label="<?= e(__('admin.orders.log.heading')) ?>">
      <thead><tr><th scope="col"><?= e(__('common.date')) ?></th><th scope="col"><?= e(__('admin.orders.log.action')) ?></th><th scope="col"><?= e(__('admin.orders.log.summary')) ?></th><th scope="col"><?= e(__('admin.orders.log.by')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($editLog as $entry): ?>
        <tr>
          <td><?= e(formatLocalDate($entry['created_at'], true)) ?></td>
          <td><?= e(__('admin.orders.log.action_' . $entry['action'])) ?></td>
          <td><?= e($entry['summary']) ?></td>
          <td><?= e($entry['username'] ?? '-') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</div>

<?php /* "Delete" in this project means cancel + restock, never a real SQL DELETE - see Services\OrderEditingService::cancelAndRestock()'s docblock. Only rendered for an admin who actually has the separate 'orders_delete' capability (Super Admin only) - a manager viewing this same page simply never sees this card at all. */ ?>
<?php if ($canDelete && $order['status'] !== 'cancelled'): ?>
  <div class="card">
    <h2 style="margin-top:0;"><?= e(__('admin.orders.cancel.heading')) ?></h2>
    <p style="color:var(--color-muted);font-size:0.8125rem;"><?= e(__('admin.orders.cancel.hint')) ?></p>
    <form method="post" action="<?= rtrim(SITE_URL, '/') ?>/admin/orders/<?= (int)$order['id'] ?>/cancel" data-confirm="<?= e(__('admin.orders.cancel.confirm')) ?>">
      <?= csrfField() ?>
      <?php if ($refundable > 0): ?>
        <input type="hidden" name="refund_count" value="<?= count($refunds) ?>">
        <div class="form-group"><label><input type="checkbox" name="refund" value="1" style="width:auto;" checked> <?= e(__('admin.refund.with_cancel', ['amount' => formatPrice($refundable, $order['currency']), 'method' => codeLabel($order['payment_method'])])) ?></label></div>
      <?php endif; ?>
      <button class="btn btn-danger" type="submit"><?= e(__('admin.orders.cancel.submit')) ?></button>
    </form>
  </div>
<?php endif; ?>

<?php /* Same repeating-row product/quantity/option-value-ids editor as Admin -> Orders -> Create (see that view's docblock for why option selection is a plain text field, not a picker) - the only difference is every existing line item pre-fills a row (including its order_item_id, so OrderEditingService::applyLineItemChanges() can tell "quantity changed on an existing line" apart from "a brand-new line"). */ ?>
<?php if ($canEdit && $order['status'] !== 'cancelled'): ?>
<script>
  var editProductOptionsHtml = <?= json_encode('<option value="">' . __('admin.orders.create.choose_product') . '</option>' . implode('', array_map(
      fn ($p) => '<option value="' . (int)$p['id'] . '">' . e($p['name']) . ' (' . e($p['sku'] ?? '') . ') - ' . formatPrice(getGrossPrice($p)) . '</option>',
      $products
  )), JSON_HEX_TAG) ?>;
  var editItemRowIndex = 0;

  function addEditItemRow(orderItemId, productId, quantity, optionValueIds, productName) {
    var container = document.getElementById('editItemRows');
    var row = document.createElement('div');
    row.className = 'form-grid';
    row.style.alignItems = 'end';
    var idx = editItemRowIndex++;
    row.innerHTML =
      '<input type="hidden" name="order_item_id[]" value="' + (orderItemId || '') + '">' +
      '<div class="form-group"><label><?= e(__("admin.orders.create.product")) ?></label><select aria-label="<?= e(__("admin.orders.create.product")) ?>" name="product_id[]" id="editLineProduct' + idx + '">' + editProductOptionsHtml + '</select></div>' +
      '<div class="form-group"><label><?= e(__("admin.orders.create.quantity")) ?></label><input aria-label="<?= e(__("admin.orders.create.quantity")) ?>" type="number" min="1" name="quantity[]" value="' + (quantity || 1) + '"></div>' +
      '<div class="form-group"><label><?= e(__("admin.orders.create.option_value_ids")) ?></label><input aria-label="<?= e(__("admin.orders.create.option_value_ids")) ?>" type="text" name="option_value_ids[]" placeholder="<?= e(__("admin.orders.create.option_value_ids_placeholder")) ?>" value="' + (optionValueIds || '') + '"></div>' +
      '<div class="form-group"><button type="button" class="btn btn-sm btn-danger" onclick="removeRow(this)"><?= e(__("common.delete")) ?></button></div>';
    container.appendChild(row);
    if (orderItemId && !productId) {
      // The product was deleted; the line itself stays part of the order.
      row.querySelector('select').options[0].textContent = productName;
    }
    if (productId) {
      document.getElementById('editLineProduct' + idx).value = productId;
    }
  }

  document.addEventListener('DOMContentLoaded', function () {
    <?php foreach ($items as $item): ?>
      addEditItemRow(
        <?= (int)$item['id'] ?>,
        <?= (int)$item['product_id'] ?>,
        <?= (int)$item['quantity'] ?>,
        <?= json_encode($item['option_value_ids'] ?? '', JSON_HEX_TAG) ?>,
        <?= json_encode($item['product_name'], JSON_HEX_TAG) ?>
      );
    <?php endforeach; ?>
  });
</script>
<?php endif; ?>
