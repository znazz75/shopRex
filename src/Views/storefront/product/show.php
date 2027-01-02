<?php
/**
 * Storefront single-product page - photo gallery, price (with any active
 * discount), option pickers (Size/Color/...), add-to-cart form, and
 * description. Rendered by Controllers\Storefront\ProductController::show()
 * at /product/{slug}. Just the body; Core\Renderer::render() wraps it with
 * the theme's header.php/footer.php. Unlike the home/category/search
 * listing page, this page's body is NOT a swappable theme-package slot
 * (only header/footer/home.php are), so it's a plain
 * view rather than going through Renderer::slot().
 *
 * A product outside its configured available_from/available_until window
 * is treated by the controller exactly like it doesn't exist at all (404,
 * same as a bad slug) - by the time this file runs, $product is guaranteed
 * to be a real, currently-available product.
 *
 * @var array<int, float> $tiers From which quantity it costs less: quantity => price as shown
 * @var array<string, mixed> $quantities min_order_quantity and quantity_step, 1 each if there is no rule
 * @var \ShopRex\Models\Product $product The product being shown - already
 * translation-overlaid for the
 * current language (name/
 * shortDescription/description
 * reflect that, not necessarily
 * the DB's default-language row).
 * @var array<int, int> $slides Id of an image => its place in the gallery
 * @var array<int, array<string, mixed>> $images This product's photos, in
 * display order (admin-chosen
 *                                             "primary" image first).
 * @var array<int, array<string, mixed>> $options Option groups (e.g. "Size",
 *                                             "Color"), each with a
 *                                             'values' sub-array of
 * selectable option_value rows
 *                                             (id/value/price_modifier).
 * Empty for a product with no
 * variants.
 * @var array<string, array<string, mixed>> $variants What changes with the chosen
 *                                             combination, see
 *                                             ProductController::variants().
 * @var array{type: string, value: float, label: string, starts_at: string|null, ends_at: string|null}|null $discount The product's currently-active
 * discount record (percent/
 * fixed, within its date
 * window), or null if none applies.
 * @var array<int, array<string, mixed>> $categoryPath Breadcrumb trail from the
 * product's category up to the
 * root; empty if the product
 * has no category.
 * @var float $grossCurrent The actual price to charge now,
 * tax included, discount already
 * applied.
 * @var string $batteryPageUrl The page about returning batteries;
 * '' if the shop has none.
 * @var bool $vatEnabled Whether the shop displays VAT-
 * inclusive pricing at all
 *                                             (Admin -> Settings) - controls
 * the "prices incl. VAT" note.
 *
 * see
 * Controllers\Storefront\ProductController::show() for the data prep.
 * @var array<int, array<string, mixed>> $downloadFiles Files the customer can download, see Services\Downloads
 * @var string $downloadTerms Explanation about downloads, "" for none
 * @var float $grossRegular Price including tax without the discount
 * @var bool $mayReview Whether this customer may write a review
 * @var bool $onWishlist Whether the product is on the customer's wishlist
 * @var array<string, mixed>|null $ownReview The review this customer wrote, null if there is none
 * @var array<int, array<string, mixed>> $reviews Approved reviews, newest first
 * @var bool $reviewsEnabled Whether the shop uses reviews
 */
?>

<?php if ($categoryPath): ?>
  <nav aria-label="<?= e(__('common.breadcrumb')) ?>">
    <ol class="breadcrumb">
      <li class="breadcrumb-item"><a href="<?= rtrim(SITE_URL, '/') ?>/"><?= e(__('shop.all_products')) ?></a></li>
      <?php foreach ($categoryPath as $crumb): ?>
        <li class="breadcrumb-item"><a href="<?= e(getCategoryUrl($crumb)) ?>"><?= e($crumb['name']) ?></a></li>
      <?php endforeach; ?>
      <li class="breadcrumb-item active" aria-current="page"><?= e($product->name) ?></li>
    </ol>
  </nav>
<?php endif; ?>

<div class="row gx-lg-5 gy-5">
  <div class="col-lg-6">
    <?php // No uploaded photos - fall back to a generic placeholder image
          // instead of an empty gallery. ?>
    <?php if (empty($images)): ?>
      <img class="w-100 rounded" src="<?= rtrim(SITE_URL, '/') ?>/assets/img/placeholder.svg" alt="<?= e($product->name) ?>">
    <?php else: ?>
      <div id="productGallery" class="carousel slide product-gallery" data-bs-ride="false" role="group" aria-label="<?= e(__('a11y.images')) ?>">
        <div class="carousel-inner">
          <?php // First image is the admin-chosen "primary" one (see
                // ProductController's ORDER BY) and starts as the active
                // Bootstrap carousel slide. ?>
          <?php foreach ($images as $i => $img): ?>
            <div class="carousel-item <?= $i === 0 ? 'active' : '' ?>">
              <img <?= $i > 0 ? 'loading="lazy" ' : '' ?>src="<?= e(\ShopRex\Models\Product::imageUrl($img)) ?>" srcset="<?= e(UPLOAD_URL . 'thumbs/800/' . rawurlencode($img['cropped_path'] ?: $img['image_path'])) ?> 800w, <?= e(\ShopRex\Models\Product::imageUrl($img)) ?> 1600w" sizes="(min-width: 992px) 560px, 100vw" alt="<?= e($img['description'] ?: $product->name) ?>">
            </div>
          <?php endforeach; ?>
        </div>
        <?php // Prev/Next arrows only make sense with more than one photo. ?>
        <?php if (count($images) > 1): ?>
          <button class="carousel-control-prev" type="button" data-bs-target="#productGallery" data-bs-slide="prev">
            <span class="carousel-control-prev-icon" aria-hidden="true"></span><span class="visually-hidden"><?= e(__('a11y.image_previous')) ?></span>
          </button>
          <button class="carousel-control-next" type="button" data-bs-target="#productGallery" data-bs-slide="next">
            <span class="carousel-control-next-icon" aria-hidden="true"></span><span class="visually-hidden"><?= e(__('a11y.image_next')) ?></span>
          </button>
        <?php endif; ?>
      </div>

      <?php // Caption paragraph starts matching the first (active) image's
            // description; the inline <script> further below swaps this
            // text whenever the carousel slides to a different image. ?>
      <?php $activeCaption = $images[0]['description'] ?? ''; ?>
      <?php if ($activeCaption): ?>
        <p id="galleryCaption" class="carousel-caption-static"><?= e($activeCaption) ?></p>
      <?php else: ?>
        <p id="galleryCaption" class="carousel-caption-static d-none"></p>
      <?php endif; ?>

      <?php // Clickable thumbnail strip, only shown with multiple photos -
            // each thumb carries its slide index + caption text as data
            // attributes for assets/js/main.js to jump the carousel and
            // swap the caption when clicked. ?>
      <?php if (count($images) > 1): ?>
        <div class="d-flex gap-2 flex-wrap mt-2">
          <?php foreach ($images as $i => $img): ?>
            <button type="button" class="gallery-thumb <?= $i === 0 ? 'active" aria-current="true' : '' ?>" data-slide-index="<?= $i ?>"
                 data-caption="<?= e($img['description'] ?? '') ?>" aria-label="<?= e(__('a11y.image_of', ['n' => $i + 1, 'all' => count($images)]) . ($img['description'] ? ': ' . $img['description'] : '')) ?>">
              <img loading="lazy" src="<?= e(UPLOAD_URL . 'thumbs/200/' . rawurlencode($img['cropped_path'] ?: $img['image_path'])) ?>" alt=""></button>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>

  <div class="col-lg-6">
    <h1 class="h3"><?= e($product->name) ?></h1>
    <?php if ($reviewsEnabled && $product->ratingCount > 0): ?><p class="mb-2"><a class="text-decoration-none small" href="#reviews"><?= ratingStars((float)$product->ratingAverage) ?> (<?= $product->ratingCount ?>)</a></p><?php endif; ?>
    <p class="text-secondary mb-2"><?= e($product->shortDescription) ?></p>
    <p class="small text-secondary"><?= e(withColon(__('product.sku'))) ?> <span id="productSku"><?= e($product->sku) ?></span></p>
    <?php $priceText = $product->surchargeTo > $product->surchargeFrom ? e(__('shop.price_from', ['price' => productPrice($product->toArray(), $grossCurrent)])) : productPrice($product->toArray(), $grossCurrent); ?>
    <div class="fs-3 mb-1">
      <?php // Struck-through old price + discounted price + a badge naming
            // the discount, when one applies; otherwise just the plain
            // current price. ?>
      <?php if ($discount): ?>
        <span class="visually-hidden"><?= e(withColon(__('a11y.price_old'))) ?> </span><del class="price-old" id="priceRegular"><?= productPrice($product->toArray(), $grossRegular) ?></del><span class="visually-hidden"> <?= e(withColon(__('a11y.price_new'))) ?> </span><span class="price-current" id="priceCurrent"><?= $priceText ?></span>
        <span class="badge bg-danger align-middle"><?= e($discount['label']) ?></span>
      <?php else: ?>
        <span class="price-current" id="priceCurrent"><?= $priceText ?></span>
      <?php endif; ?>
    </div>
    <?php if ($base = basePriceText($product->toArray(), $grossCurrent)): ?><p class="text-secondary small mb-1" id="priceBase"><?= e($base) ?></p><?php endif; ?>
    <?php if ($vatEnabled): ?>
      <p class="text-secondary small mb-1"><?= e(taxNote($product->isDigital)) ?></p>
    <?php endif; ?>
    <?php if ($tiers): ?>
      <table class="table table-sm small w-auto" id="tierPrices" aria-label="<?= e(__('product.tier_prices')) ?>">
        <thead><tr><th scope="col"><?= e(__('common.quantity')) ?></th><th scope="col"><?= e(__('product.price_each')) ?></th></tr></thead>
        <tbody><?php foreach ($tiers as $tierQuantity => $tierPrice): ?><tr><td><?= e(__('product.from_quantity', ['n' => $tierQuantity])) ?></td><td><?= formatPrice($tierPrice) ?></td></tr><?php endforeach; ?></tbody>
      </table>
    <?php endif; ?>
    <?php // Human-readable discount date range (e.g. "Until Aug 20"), shown
          // only when there's an active discount with a bounded end date
          // (open-ended discounts return null); when there's nothing to
          // show, an empty spacer div keeps the vertical layout consistent
          // instead of the page shifting up. ?>
    <?php if ($discount && ($dateRange = formatDiscountDateRange($discount))): ?>
      <p class="text-secondary small mb-3"><i class="bi bi-clock me-1" aria-hidden="true"></i><?= e($dateRange) ?></p>
    <?php else: ?>
      <div class="mb-3"></div>
    <?php endif; ?>

    <?php // Out-of-stock badge only for simple (option-less) products - a
          // product WITH options can't have a single "in stock or not"
          // answer (each combination has its own stock), so that case is
          // instead handled per-selection by the variant-stock <script>
          // further below. ?>
    <?php if ($product->stockQuantity <= 0 && empty($options)): ?>
      <p><span class="badge bg-secondary"><?= e(__('shop.out_of_stock')) ?></span></p>
    <?php elseif ($delivery = deliveryTimeText($product->toArray())): ?>
      <?php if ($product->isDigital && $product->licenseMode === 'manual'): ?><p class="small"><i class="bi bi-key me-1" aria-hidden="true"></i><?= e(__('license.follows')) ?></p><?php endif; ?>
      <p class="small"><i class="bi bi-<?= $product->isDigital ? 'download' : 'truck' ?> me-1" aria-hidden="true"></i><?= e($delivery) ?></p>
    <?php endif; ?>

    <?php if ($downloadFiles): ?>
      <ul class="small list-unstyled">
        <?php foreach ($downloadFiles as $file): ?><li class="text-break"><i class="bi bi-file-earmark me-1" aria-hidden="true"></i><?= e($file['file_name']) ?> (<?= e(formatFileSize((int)$file['file_size'])) ?>)</li><?php endforeach; ?>
        <?php if ($downloadTerms !== ''): ?><li class="text-secondary"><?= e($downloadTerms) ?></li><?php endif; ?>
      </ul>
    <?php endif; ?>

    <form method="post" action="<?= rtrim(SITE_URL, '/') ?>/cart/add">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="add">
      <input type="hidden" name="product_id" value="<?= (int)$product->id ?>">

      <?php // One <select> per option group (e.g. "Size", "Color") - the
            // "variant-option-select" class is what the stock-checking
            // <script> further below listens to for changes. A blank
            // "choose an option" placeholder is required so add-to-cart
            // can't be submitted with a group left unselected (browser-
            // enforced via `required`; the server re-validates too). Each
            // value's price modifier (extra cost for that choice, e.g.
            // "+€2.00" for a larger size) is shown inline when positive. ?>
      <?php foreach ($options as $opt): ?>
        <div class="mb-3">
          <label class="form-label" for="opt-<?= (int)$opt['id'] ?>"><?= e($opt['name']) ?></label>
          <select class="form-select variant-option-select" id="opt-<?= (int)$opt['id'] ?>"<?= isset($slides[(int)$opt['image_id']]) ? ' data-slide="' . $slides[(int)$opt['image_id']] . '"' : '' ?> name="options[<?= (int)$opt['id'] ?>]" required>
            <option value=""><?= e(__('product.choose_option', ['option' => $opt['name']])) ?></option>
            <?php foreach ($opt['values'] as $val): ?>
              <option value="<?= (int)$val['id'] ?>">
                <?= e($val['value']) ?>
                <?= $val['price_modifier'] > 0 ? ' (+' . productPrice($product->toArray(), (float)$val['price_modifier']) . ')' : '' ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endforeach; ?>

      <?php // Empty placeholder paragraph, only present when there are
            // options to pick - the variant-stock <script> below fills this
            // in with an out-of-stock / "only N left" message once every
            // group has a value chosen. ?>
      <?php if ($options): ?>
        <p id="variantStockNote" class="small mb-3"></p>
      <?php endif; ?>

      <?php
      // How high the quantity field's max="" can go: capped at 99
      // regardless, further capped by the product's configured
      // max-order-quantity if set, and (only for option-less products,
      // where stock is a single number rather than per-combination) also
      // capped by actual remaining stock. A product WITH options gets its
      // cap corrected client-side once a combination is chosen (see the
      // variant-stock <script> below) since stock isn't known until then.
      $qtyMax = 99;
      if (!empty($product->maxOrderQuantity)) {
          $qtyMax = min($qtyMax, (int)$product->maxOrderQuantity);
      }
      if (empty($options)) {
          $qtyMax = min($qtyMax, max(0, $product->stockQuantity));
      }
      ?>
      <div class="mb-3" style="max-width:140px;">
        <label class="form-label" for="quantity"><?= e(__('common.quantity')) ?></label>
        <?php $least = \ShopRex\Models\Cart::allowedQuantity($quantities, 1); ?>
        <input class="form-control" type="number" id="quantity" name="quantity" value="<?= $least ?>" min="<?= $least ?>" step="<?= (int)$quantities['quantity_step'] ?>" max="<?= max($least, $qtyMax) ?>">
        <?php if ($rule = \ShopRex\Models\Cart::quantityRule($quantities)): ?><small class="text-secondary"><?= e($rule) ?></small><?php endif; ?>
        <?php if (!empty($product->maxOrderQuantity)): ?>
          <small class="text-secondary"><?= e(__('product.max_order_quantity_note', ['n' => $product->maxOrderQuantity])) ?></small>
        <?php endif; ?>
      </div>

      <?php // Disabled only for an option-less product that's already out
            // of stock - a product WITH options starts enabled (nothing's
            // been chosen yet to be "out of stock" about) and gets
            // disabled/re-enabled dynamically as the visitor picks options
            // (see the variant-stock <script> below). Either way, the
            // server re-checks real stock again when the form is actually
            // submitted. ?>
      <button class="btn btn-primary btn-lg" type="submit" <?= ($product->stockQuantity <= 0 && empty($options)) ? 'disabled' : '' ?>>
        <i class="bi bi-cart-plus me-1" aria-hidden="true"></i> <?= e(__('product.add_to_cart')) ?>
      </button>
    </form>
    <form method="post" action="<?= rtrim(SITE_URL, '/') ?>/account/wishlist" class="mt-2">
      <?= csrfField() ?><input type="hidden" name="product_id" value="<?= (int)$product->id ?>">
      <?php if ($onWishlist): ?><input type="hidden" name="remove" value="1"><?php endif; ?>
      <button class="btn btn-link px-0" type="submit"><i class="bi bi-heart<?= $onWishlist ? '-fill' : '' ?> me-1" aria-hidden="true"></i><?= e(__($onWishlist ? 'wishlist.remove' : 'wishlist.add')) ?></button>
    </form>

    <h2 class="h5 mt-5"><?= e(__('product.description')) ?></h2>
    <p><?= nl2br(e($product->description)) ?></p>

    <?php if ($product->containsBattery): ?>
      <p class="small mb-2"><i class="bi bi-battery-half me-1" aria-hidden="true"></i><?= e(__('product.contains_battery')) ?><?php if ($batteryPageUrl): ?> <a href="<?= e($batteryPageUrl) ?>"><?= e(__('product.battery_return_link')) ?></a><?php endif; ?></p>
    <?php endif; ?>
    <?php if ($product->statutoryWarrantyMonths > 0): ?>
      <p class="small mb-2"><i class="bi bi-shield-check me-1" aria-hidden="true"></i><?= e(__('product.statutory_warranty', ['months' => $product->statutoryWarrantyMonths])) ?></p>
    <?php endif; ?>
    <?php if ($product->manufacturerWarrantyMonths): ?>
      <p class="small mb-2"><i class="bi bi-patch-check me-1" aria-hidden="true"></i><?= e(__('product.manufacturer_warranty', ['months' => $product->manufacturerWarrantyMonths])) ?><?php if ($product->manufacturerWarrantyNotes): ?><br><span class="text-secondary"><?= nl2br(e($product->manufacturerWarrantyNotes)) ?></span><?php endif; ?></p>
    <?php endif; ?>
  </div>
</div>

<?php if ($reviewsEnabled): ?>
<section id="reviews" class="mt-5">
  <h2 class="h5"><?= e(__('review.title')) ?></h2>
  <p class="small text-secondary"><?= e(__('review.how_checked')) ?></p>
  <?php if (!$reviews): ?><p class="text-secondary"><?= e(__('review.none')) ?></p><?php endif; ?>
  <?php foreach ($reviews as $review): ?>
    <div class="border-top py-3">
      <?= ratingStars((float)$review['rating']) ?> <strong class="ms-1"><?= e($review['author_name']) ?></strong> <span class="small text-secondary ms-1"><?= e(formatLocalDate($review['created_at'])) ?></span>
      <?php if ($review['review_text'] !== ''): ?><p class="mb-0 mt-1"><?= nl2br(e($review['review_text'])) ?></p><?php endif; ?>
    </div>
  <?php endforeach; ?>
  <?php if ($mayReview): ?>
  <form method="post" action="<?= rtrim(SITE_URL, '/') ?>/product/<?= urlencode($product->slug) ?>/review" class="card card-body mt-3" style="max-width:560px;">
    <?= csrfField() ?>
    <h3 class="h6"><?= e(__($ownReview ? 'review.change' : 'review.write')) ?></h3>
    <?php if ($ownReview && $ownReview['status'] !== 'approved'): ?><p class="small text-secondary"><?= e(__($ownReview['status'] === 'pending' ? 'review.waiting' : 'review.rejected')) ?></p><?php endif; ?>
    <label class="form-label" for="rating"><?= e(__('review.rating')) ?></label>
    <select class="form-select mb-2" id="rating" name="rating" required>
      <option value=""><?= e(__('review.choose_stars')) ?></option>
      <?php for ($n = 5; $n >= 1; $n--): ?><option value="<?= $n ?>"<?= (int)($ownReview['rating'] ?? 0) === $n ? ' selected' : '' ?>><?= str_repeat('★', $n) . str_repeat('☆', 5 - $n) ?> <?= e(__('review.stars', ['n' => $n])) ?></option><?php endfor; ?>
    </select>
    <label class="form-label" for="review_text"><?= e(__('review.text')) ?></label>
    <textarea class="form-control mb-2" id="review_text" name="review_text" rows="4" maxlength="2000"><?= e($ownReview['review_text'] ?? '') ?></textarea>
    <p class="small text-secondary"><?= e(__('review.name_hint')) ?></p>
    <div><button class="btn btn-primary" type="submit"><?= e(__('review.send')) ?></button></div>
  </form>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php // Always present (doesn't depend on $options) since it only concerns
      // the image gallery, which every product has. ?>
<script>
  // Keep the caption under the gallery in sync with the active slide.
  document.addEventListener('DOMContentLoaded', function () {
    var carousel = document.getElementById('productGallery');
    var caption = document.getElementById('galleryCaption');
    if (!carousel || !caption) return;
    var captions = Array.prototype.map.call(document.querySelectorAll('.gallery-thumb'), function (t) { return t.dataset.caption || ''; });
    carousel.addEventListener('slid.bs.carousel', function (e) {
      var text = captions[e.to] || '';
      caption.textContent = text;
      caption.classList.toggle('d-none', text === '');
      var thumb = document.querySelectorAll('.gallery-thumb')[e.to];
      if (thumb) shopRex.announce(thumb.getAttribute('aria-label'));
    });
  });
</script>

<?php // Only needed for a product that actually has option groups - an
      // option-less product's stock is the single $product->stockQuantity
      // number already reflected server-side above, nothing to react to. ?>
<?php if ($options): ?>
<script>
  // What the chosen combination costs, whether it can be had, its SKU and image
  var variants = <?= json_encode($variants, JSON_FORCE_OBJECT | JSON_HEX_TAG) ?>;
  var unchosenPrice = <?= json_encode(html_entity_decode($priceText), JSON_HEX_TAG) ?>;
  var unchosenRegular = <?= json_encode(productPrice($product->toArray(), $grossRegular), JSON_HEX_TAG) ?>;
  var productSku = <?= json_encode($product->sku, JSON_HEX_TAG) ?>;
  var productMaxOrderQty = <?= json_encode($product->maxOrderQuantity ? (int)$product->maxOrderQuantity : null, JSON_HEX_TAG) ?>;
  var outOfStockLabel = <?= json_encode(__('shop.out_of_stock'), JSON_HEX_TAG) ?>;
  var onlyLeftTpl = <?= json_encode(__('cart.only_left', ['n' => '%n%']), JSON_HEX_TAG) ?>;
  var optionSelects = Array.from(document.querySelectorAll('.variant-option-select'));
  optionSelects.forEach(function (select) {
    Array.from(select.options).forEach(function (option) { option.dataset.label = option.textContent.trim().replace(/\s+/g, ' '); });
  });

  function variantOf(ids) {
    // The same order as in ProductController::variants()
    return variants[ids.map(Number).sort(function (a, b) { return a - b; }).join('-')];
  }

  function show(id, text) {
    var element = document.getElementById(id);
    if (element) element.textContent = text;
  }

  function updateVariant(event) {
    // Say at each value whether it can be had together with what is already chosen
    optionSelects.forEach(function (select) {
      var others = optionSelects.filter(function (other) { return other !== select && other.value; }).map(function (other) { return other.value; });
      Array.from(select.options).forEach(function (option) {
        if (!option.value) return;
        var wanted = others.concat([option.value]);
        var known = Object.keys(variants).filter(function (key) { return wanted.every(function (id) { return key.split('-').indexOf(id) >= 0; }); });
        var soldOut = known.length > 0 && !known.some(function (key) { return variants[key].stock > 0; });
        option.textContent = option.dataset.label + (soldOut ? ' – ' + outOfStockLabel : '');
      });
    });

    var complete = optionSelects.every(function (select) { return select.value; });
    var variant = complete ? variantOf(optionSelects.map(function (select) { return select.value; })) : null;
    var quantity = document.getElementById('quantity');
    var button = document.querySelector('form[action$="cart/add"] button[type="submit"]');
    var note = document.getElementById('variantStockNote');
    show('priceCurrent', variant ? variant.price : unchosenPrice);
    show('priceRegular', variant ? variant.regular : unchosenRegular);
    show('productSku', variant ? variant.sku : productSku);
    if (variant) show('priceBase', variant.base);
    note.textContent = '';
    button.disabled = Boolean(variant) && variant.stock <= 0;
    // The image of the combination, else the one of the option just chosen
    var slide = variant && variant.slide !== null ? variant.slide : (event && event.target.value ? event.target.dataset.slide : undefined);
    if (event && slide !== undefined && document.getElementById('productGallery')) {
      bootstrap.Carousel.getOrCreateInstance(document.getElementById('productGallery'), { ride: false }).to(Number(slide));
    }
    if (!variant) return;
    var most = Math.min(99, variant.stock, productMaxOrderQty || 99);
    quantity.max = Math.max(Number(quantity.min), most);
    if (Number(quantity.value) > most) quantity.value = Math.max(Number(quantity.min), Math.floor(most / Number(quantity.step)) * Number(quantity.step));
    if (variant.stock <= 5) {
      note.textContent = variant.stock > 0 ? onlyLeftTpl.replace('%n%', variant.stock) : outOfStockLabel;
      note.className = 'small mb-3 ' + (variant.stock > 0 ? 'text-secondary' : 'text-danger');
    }
    if (event) shopRex.announce(variant.price + (note.textContent ? ', ' + note.textContent : ''));
  }

  document.querySelectorAll('.variant-option-select').forEach(function (sel) {
    sel.addEventListener('change', updateVariant);
  });
  document.addEventListener('DOMContentLoaded', function () { updateVariant(); });
</script>
<?php endif; ?>
