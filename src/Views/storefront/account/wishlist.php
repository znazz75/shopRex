<?php
/** @var array<int, array<string, mixed>> $products Product rows as the card (product/card.php) needs them. */
?>
<h1 class="h3 mb-3"><?= e(__('wishlist.title')) ?></h1>
<?php if (!$products): ?><p class="text-secondary"><?= e(__('wishlist.empty')) ?></p><?php endif; ?>
<div class="row row-cols-2 row-cols-md-3 row-cols-lg-4 g-3">
  <?php foreach ($products as $product): ?>
    <div>
      <?php require __DIR__ . '/../product/card.php'; ?>
      <form method="post" action="<?= rtrim(SITE_URL, '/') ?>/account/wishlist" class="mt-1">
        <?= csrfField() ?><input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>"><input type="hidden" name="back" value="list">
        <button class="btn btn-sm btn-link text-danger px-0" type="submit" name="remove" value="1"><?= e(__('wishlist.remove')) ?><?= srOnly($product['name']) ?></button>
      </form>
    </div>
  <?php endforeach; ?>
</div>
<p class="mt-4"><a href="<?= rtrim(SITE_URL, '/') ?>/account"><?= e(__('nav.my_account')) ?></a></p>
