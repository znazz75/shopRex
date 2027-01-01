<?php
/**
 * "Withdraw from contract": finds the order of a buyer with or without an
 * account (Controllers\Storefront\WithdrawalController::lookup()).
 *
 * @var string      $orderNumber Entered or linked order number.
 * @var string      $email       Entered address.
 * @var string|null $error       Message of a failed attempt.
 */
?>
<div class="row justify-content-center">
  <div class="col-md-6">
    <h1 class="h3 mb-3"><?= e(__('withdrawal.link')) ?></h1>
    <p class="text-secondary"><?= e(__('withdrawal.lookup_intro')) ?></p>
    <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
    <form method="post" action="<?= rtrim(SITE_URL, '/') ?>/withdrawal">
      <?= csrfField() ?>
      <div class="mb-3"><label class="form-label" for="order_number"><?= e(__('order.number')) ?></label><input class="form-control" type="text" id="order_number" name="order_number" value="<?= e($orderNumber) ?>" required></div>
      <div class="mb-3"><label class="form-label" for="email"><?= e(__('withdrawal.lookup_email')) ?></label><input class="form-control" type="email" id="email" name="email" value="<?= e($email) ?>" required></div>
      <button class="btn btn-primary" type="submit"><?= e(__('common.continue')) ?></button>
    </form>
    <p class="mt-4"><a href="<?= rtrim(SITE_URL, '/') ?>/page/right-of-withdrawal"><?= e(__('withdrawal.read_policy')) ?></a></p>
  </div>
</div>
