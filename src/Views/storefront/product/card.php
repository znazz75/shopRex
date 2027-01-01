<?php
/**
 * One product in a grid (home page of both designs, search, wishlist).
 *
 * @var array $product products row with primary_image, primary_cropped_image
 *                     and tax_rate_percent.
 */
$discount = getActiveDiscount($product);
$taxRatePct = getTaxRatePercent($product);
// The undiscounted price, for the struck-through "was" price
$grossRegular = $taxRatePct > 0 ? round((float)$product['price'] * (1 + $taxRatePct / 100), 2) : (float)$product['price'];
$grossCurrent = getGrossPrice($product);
?>
<div class="col">
  <a class="card product-card text-decoration-none text-body" href="<?= rtrim(SITE_URL, '/') ?>/product/<?= e($product['slug']) ?>">
    <img class="card-img-top" loading="lazy" <?= primaryImageAttributes($product, '(min-width: 992px) 300px, 50vw') ?> alt="<?= e($product['name']) ?>">
    <div class="card-body d-flex flex-column">
      <h3 class="h6 mb-1"><?= e($product['name']) ?></h3>
      <?php if ((int)$product['rating_count'] > 0 && getSetting('reviews_enabled', '1') === '1'): ?><div class="small mb-1"><?= ratingStars((float)$product['rating_average']) ?> <span class="text-secondary">(<?= (int)$product['rating_count'] ?>)</span></div><?php endif; ?>
      <p class="small text-secondary mb-2 flex-grow-1"><?= e($product['short_description']) ?></p>
      <div class="mb-1">
        <?php if ($discount): ?>
          <span class="price-old"><?= formatPrice($grossRegular) ?></span><span class="price-current"><?= formatPrice($grossCurrent) ?></span>
          <span class="badge bg-danger ms-1"><?= e($discount['label']) ?></span>
        <?php else: ?>
          <span class="price-current"><?= formatPrice($grossCurrent) ?></span>
        <?php endif; ?>
      </div>
      <?php if ($base = basePriceText($product, $grossCurrent)): ?><div class="small text-secondary mb-1"><?= e($base) ?></div><?php endif; ?>
      <?php // Only a discount with an end has a date to show ?>
      <?php if ($discount && ($dateRange = formatDiscountDateRange($discount))): ?>
        <div class="small text-secondary mb-1"><?= e($dateRange) ?></div>
      <?php endif; ?>
      <?php if ((int)$product['stock_quantity'] <= 0): ?>
        <span class="badge bg-secondary align-self-start"><?= e(__('shop.out_of_stock')) ?></span>
      <?php endif; ?>
    </div>
  </a>
</div>
