<?php
/**
 * Admin -> Customers -> single customer detail page: account status,
 * pay-on-invoice permission, GDPR export/delete, and this customer's
 * order history.
 *
 * @var array<int, string> $groups Customer groups, id => name
 * @var array<string, mixed> $customer The customer row - first_name/last_name/email/phone/created_at/status/is_test_account/can_pay_on_invoice.
 * @var array<int, array<string, mixed>> $orders This customer's orders (real and test alike - test ones are just badge-flagged in the table below, not excluded from this list the way they are from Finance/Dashboard figures).
 */
$id = (int)$customer['id'];
// Every form/link on this page below posts back to a sub-path of this
// same customer's URL (…/status, …/payment, …/export, …/gdpr-delete,
// etc.) - built once here instead of repeating it for every action.
$base = rtrim(SITE_URL, '/') . '/admin/customers/' . $id;
?>
<div class="page-header">
  <h1><?= e($customer['first_name'] . ' ' . $customer['last_name']) ?> <?php if ($customer['is_test_account']): ?><span class="badge badge-processing"><?= e(__('admin.customers.test_user_badge')) ?></span><?php endif; ?></h1>
</div>

<?php /* Extra prominent reminder banner (beyond the small heading badge) that this account never places real orders - see claude_architecture.md's "Test accounts" section. */ ?>
<?php if ($customer['is_test_account']): ?>
  <div class="flash flash-info">
    <?= e(__('admin.customer_view.test_account_notice')) ?>
  </div>
<?php endif; ?>

<div class="card">
  <p><strong><?= e(withColon(__('admin.numbering.one_customer'))) ?></strong> <?= e($customer['customer_number']) ?></p>
  <p><strong><?= e(withColon(__('common.email'))) ?></strong> <?= e($customer['email']) ?></p>
  <p><strong><?= e(withColon(__('admin.customers.phone'))) ?></strong> <?= e($customer['phone'] ?? '-') ?></p>
  <p><strong><?= e(withColon(__('admin.customers.joined'))) ?></strong> <?= e(formatLocalDate($customer['created_at'])) ?></p>
  <?php /* Blocking a customer prevents them from logging in / checking out again, without deleting their account or order history (that's what the separate GDPR-delete action further down is for). */ ?>
  <form method="post" action="<?= e($base) ?>/status" style="display:flex;gap:10px;align-items:center;margin-top:10px;">
    <?= csrfField() ?>
    <label for="status"><?= e(__('admin.customer_view.account_status')) ?></label>
    <select id="status" name="status">
      <option value="active" <?= $customer['status'] === 'active' ? 'selected' : '' ?>><?= e(__('common.active')) ?></option>
      <option value="blocked" <?= $customer['status'] === 'blocked' ? 'selected' : '' ?>><?= e(__('admin.customer_view.blocked')) ?></option>
    </select>
    <button class="btn btn-sm" type="submit"><?= e(__('common.save')) ?></button>
  </form>
  <?php /* Only test accounts get this button - deleting a real customer's account is a GDPR-governed action handled by the separate "delete_account_gdpr" flow below, not this shortcut. */ ?>
  <?php if ($customer['is_test_account']): ?>
    <form method="post" action="<?= e($base) ?>/delete-test-account" data-confirm="<?= e(__('admin.customer_view.confirm_delete_test_user')) ?>" style="margin-top:10px;">
      <?= csrfField() ?>
      <button class="btn btn-sm btn-danger" type="submit"><?= e(__('admin.customer_view.delete_test_user')) ?></button>
    </form>
  <?php endif; ?>
</div>

<div class="card">
  <h2 style="margin-top:0;"><?= e(__('admin.customer_view.payment_heading')) ?></h2>
  <p style="color:var(--color-muted);font-size:0.8125rem;">
    <?= e(__('admin.customer_view.payment_hint')) ?>
  </p>
  <?php /* Per-customer override: "invoice" (pay-after-delivery / net terms) is normally not offered as a checkout payment method, but an admin can whitelist a trusted individual customer here - see Payment\InvoiceGateway. */ ?>
  <form method="post" action="<?= e($base) ?>/payment">
    <?= csrfField() ?>
    <div class="form-group mb-0">
      <label><input type="checkbox" name="can_pay_on_invoice" value="1" style="width:auto;" <?= !empty($customer['can_pay_on_invoice']) ? 'checked' : '' ?>> <?= e(__('admin.customer_view.can_pay_on_invoice')) ?></label>
    </div>
    <button class="btn btn-sm" type="submit" style="margin-top:10px;"><?= e(__('common.save')) ?></button>
  </form>
</div>

<?php $hasCompanies = getSetting('b2b_companies_enabled', '0') === '1'; $hasGroups = getSetting('b2b_groups_enabled', '0') === '1'; ?>
<?php if ($hasCompanies || $hasGroups): ?>
<div class="card">
  <h2 style="margin-top:0;"><?= e(__('admin.customer_view.business')) ?></h2>
  <form method="post" action="<?= e($base) ?>/company">
    <?= csrfField() . seenField('company', $id) ?>
    <div class="form-grid">
      <?php if ($hasCompanies): ?>
      <div class="form-group"><label for="company_status"><?= e(__('admin.customer_view.company_status')) ?></label>
        <select id="company_status" name="company_status"><?php foreach (\ShopRex\Services\Companies::STATUSES as $status): ?><option value="<?= $status ?>" <?= $customer['company_status'] === $status ? 'selected' : '' ?>><?= e(__('company.status_' . $status)) ?></option><?php endforeach; ?></select>
        <small style="color:var(--color-muted);display:block;"><?= e(__('admin.customer_view.company_status_hint')) ?></small></div>
      <div class="form-group"><label for="company"><?= e(__('company.name')) ?></label><input type="text" id="company" name="company" maxlength="150" value="<?= e($customer['company'] ?? '') ?>"></div>
      <div class="form-group"><label for="vat_id"><?= e(__('company.vat_id')) ?></label><input type="text" id="vat_id" name="vat_id" maxlength="30" value="<?= e($customer['vat_id'] ?? '') ?>">
        <label style="font-weight:normal;"><input type="checkbox" name="vat_id_checked" value="1" style="width:auto;" <?= $customer['vat_id_checked_at'] ? 'checked' : '' ?>> <?= e($customer['vat_id_checked_at'] ? __('admin.customer_view.vat_checked_on', ['date' => formatLocalDate($customer['vat_id_checked_at'])]) : __('admin.customer_view.vat_checked')) ?></label>
        <small style="color:var(--color-muted);display:block;"><?= e(__('admin.customer_view.vat_hint')) ?> <a href="https://ec.europa.eu/taxation_customs/vies/" target="_blank" rel="noopener noreferrer"><?= e(__('admin.customer_view.vat_link')) ?><?= newWindowHint() ?></a></small></div>
      <div class="form-group"><label for="buyer_reference"><?= e(__('company.reference')) ?></label><input type="text" id="buyer_reference" name="buyer_reference" maxlength="50" value="<?= e($customer['buyer_reference'] ?? '') ?>"></div>
      <?php endif; ?>
      <?php if ($hasGroups): ?>
      <div class="form-group"><label for="customer_group_id"><?= e(__('admin.customer_groups.one')) ?></label>
        <select id="customer_group_id" name="customer_group_id"><option value="">&mdash;</option><?php foreach ($groups as $groupId => $name): ?><option value="<?= (int)$groupId ?>" <?= (int)$customer['customer_group_id'] === (int)$groupId ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?></select></div>
      <?php else: ?><input type="hidden" name="customer_group_id" value="<?= (int)$customer['customer_group_id'] ?>"><?php endif; ?>
    </div>
    <button class="btn btn-sm" type="submit"><?= e(__('common.save')) ?></button>
  </form>
</div>
<?php endif; ?>

<?php /* GDPR (data-protection law) tools for this specific customer - see Services\GdprService. Export produces a downloadable copy of everything stored about them; delete permanently erases their personal data (this is the one place a real customer account CAN be deleted from, unlike the simple "block" status above which just locks them out). */ ?>
<div class="card">
  <h2 style="margin-top:0;"><?= e(__('admin.customer_view.data_protection')) ?></h2>
  <p style="color:var(--color-muted);font-size:0.8125rem;">
    <?= e(__('admin.customer_view.data_protection_hint')) ?>
  </p>
  <a class="btn btn-sm btn-secondary" href="<?= e($base) ?>/export"><i class="bi bi-download" aria-hidden="true"></i> <?= e(__('admin.customer_view.export_data')) ?></a>
  <form method="post" action="<?= e($base) ?>/gdpr-delete" style="display:inline;" data-confirm="<?= e(__('admin.customer_view.confirm_gdpr_delete')) ?>">
    <?= csrfField() ?>
    <button class="btn btn-sm btn-danger" type="submit"><i class="bi bi-trash" aria-hidden="true"></i> <?= e(__('admin.customer_view.delete_account_gdpr')) ?></button>
  </form>
</div>

<div class="card">
  <h2 style="margin-top:0;"><?= e(__('admin.orders')) ?></h2>
  <div class="table-scroll"><table class="data-table" aria-label="<?= e(__('admin.orders')) ?>">
    <thead><tr><th scope="col"><?= e(__('admin.dashboard.order_number')) ?></th><th scope="col"><?= e(__('common.status')) ?></th><th scope="col"><?= e(__('order.payment')) ?></th><th scope="col"><?= e(__('common.total')) ?></th><th scope="col"><?= e(__('common.date')) ?></th></tr></thead>
    <tbody>
    <?php /* Unlike the dashboard/finance pages, this list is NOT filtered to exclude test orders - a test-account customer's own order history should still show everything they placed, just badge-flagged as test. */ ?>
    <?php foreach ($orders as $order): ?>
      <tr>
        <td>
          <a href="<?= rtrim(SITE_URL, '/') ?>/admin/orders/<?= (int)$order['id'] ?>"><?= e($order['order_number']) ?></a>
          <?php if ($order['is_test_order']): ?> <span class="badge badge-pending"><?= e(__('admin.dashboard.test_badge')) ?></span><?php endif; ?>
        </td>
        <td><span class="badge badge-<?= e($order['status']) ?>"><?= e(codeLabel($order['status'])) ?></span></td>
        <td><span class="badge badge-<?= e($order['payment_status']) ?>"><?= e(codeLabel($order['payment_status'])) ?></span></td>
        <td><?= formatPrice((float)$order['total'], $order['currency']) ?></td>
        <td><?= e(formatLocalDate($order['created_at'], true)) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (empty($orders)): ?><tr><td colspan="5"><?= e(__('admin.dashboard.no_orders_yet')) ?></td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>
