
</main>
<?php
/**
 * Default theme package's footer slot (Core\ThemeManager::resolve()).
 * Closes the <main> that header.php opened, renders the site footer
 * (shop blurb, footer menu + legal-document download links, accepted
 * payment methods, copyright line), then loads JS and closes </body></html>.
 *
 * Like header.php, this is required directly by Core\Renderer for every
 * page (not a class-based view) so every page shares identical chrome
 * byte-for-byte. Every variable below is computed fresh right here - a
 * controller never passes anything into this file directly.
 */
use ShopRex\Support\StorefrontMenuRenderer;

$footerMenu = getMenuTree('footer'); // Nested tree of active 'footer'-location menu items, same shape as the main menu.
$legalDocuments = getLegalDocuments(); // Every legal document type currently available (Terms, Privacy Policy, etc.) - each downloadable at /legal/{type}, see Models\LegalDocument.
$shopName = getSetting('shop_name', SITE_NAME);
$shopEmail = getSetting('shop_email', ADMIN_EMAIL);
?>
<footer class="bg-dark text-white-50 pt-5 pb-4 mt-5">
  <div class="container">
    <div class="row gy-4">
      <div class="col-lg-4">
        <h2 class="h5 text-white text-break"><?= e($shopName) ?></h2>
        <p class="small"><?= e(getSetting('shop_description', '') ?: __('footer.tagline')) ?></p>
        <?php // Only show a mailto link if a shop contact email is actually configured. ?>
        <?php if ($shopEmail): ?><p class="small mb-0"><i class="bi bi-envelope me-1" aria-hidden="true"></i><a class="link-light" href="mailto:<?= e($shopEmail) ?>"><?= e($shopEmail) ?></a></p><?php endif; ?>
      </div>
      <div class="col-lg-4">
        <h2 class="h6 text-white"><?= e(__('footer.links')) ?></h2>
        <nav aria-label="<?= e(__('a11y.footer_menu')) ?>">
        <ul class="list-unstyled">
          <?php // Admin-configured footer menu links (e.g. About, Contact) ... ?>
          <?php StorefrontMenuRenderer::renderFooter($footerMenu); ?>
          <?php // ...followed by one link per legal document (Terms, Privacy
                // Policy, Withdrawal Policy, ...), each pointing at its
                // /legal/{type} download route - kept as a separate call
                // because these aren't real menu_items rows, they're derived
                // from the legal_documents table instead. ?>
          <?php StorefrontMenuRenderer::renderFooterLegalDocuments($legalDocuments); ?>
          <li><a class="link-light link-underline-opacity-0 link-underline-opacity-75-hover" href="<?= rtrim(SITE_URL, '/') ?>/withdrawal"><?= e(__('withdrawal.link')) ?></a></li>
        </ul>
        </nav>
        <?php if (getSetting('newsletter_enabled', '0') === '1'): ?>
        <h2 class="h6 text-white mt-4"><?= e(__('newsletter.title')) ?></h2>
        <form method="post" action="<?= rtrim(SITE_URL, '/') ?>/newsletter">
          <?= csrfField() ?>
          <div class="d-none" aria-hidden="true"><label for="newsletter_website">Website</label><input type="text" id="newsletter_website" name="website" tabindex="-1" autocomplete="off"></div>
          <label class="form-label small" for="newsletter_email"><?= e(__('newsletter.email')) ?></label>
          <div class="input-group input-group-sm mb-2"><input class="form-control" type="email" id="newsletter_email" name="email" required maxlength="190" autocomplete="email"><button class="btn btn-light" type="submit"><?= e(__('newsletter.subscribe')) ?></button></div>
          <?php $consentId = 'newsletter_footer'; $consentRequired = true; require __DIR__ . '/../../newsletter/consent.php'; ?>
        </form>
        <?php endif; ?>
      </div>
      <div class="col-lg-4">
        <h2 class="h6 text-white"><?= e(__('footer.we_accept')) ?></h2>
        <?php foreach (\ShopRex\Payment\PaymentMethods::switches() as $setting => $method): ?>
          <?php if (getSetting($setting, empty(\ShopRex\Payment\PaymentMethods::ALL[$method]['default']) ? '0' : '1') === '1' && \ShopRex\Payment\PaymentMethods::supports($method, (string)getSetting('currency', 'EUR'))): ?>
            <p class="small mb-1"><i class="bi <?= \ShopRex\Payment\PaymentMethods::ALL[$method]['icon'] ?> me-2" aria-hidden="true"></i><?= e(__('checkout.' . $method)) ?></p>
          <?php endif; ?>
        <?php endforeach; ?>
      </div>
    </div>
    <hr class="border-secondary">
    <p class="small text-center text-break mb-0">&copy; <?= date('Y') ?> <?= e($shopName) ?>. <?= e(__('footer.rights')) ?></p>
  </div>
</footer>
<div id="announcer" class="visually-hidden" role="status"></div>

<script src="<?= rtrim(SITE_URL, '/') ?>/assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
<script src="<?= rtrim(SITE_URL, '/') ?>/assets/js/main.js"></script>
</body>
</html>
