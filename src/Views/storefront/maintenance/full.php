<?php
/**
 * The only page visitors see while the whole shop is closed
 * (Services\Maintenance::FULL). A complete page of its own, without theme,
 * menus or files from other servers, because nothing else can be opened.
 *
 * @var string $title Plain text from Admin -> Maintenance.
 * @var string $text  Plain text, line breaks are kept.
 */
$shopName = getSetting('shop_name', SITE_NAME);
$shopEmail = getSetting('shop_email', '');
$currentLang = getCurrentLanguage();
$languages = getEnabledLanguages();
?>
<!doctype html>
<html lang="<?= e($currentLang) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($title) ?> - <?= e($shopName) ?></title>
  <?php if ($favicon = faviconUrl()): ?><link rel="icon" href="<?= e($favicon) ?>"><?php endif; ?>
</head>
<body style="font-family:system-ui,sans-serif;line-height:1.5;color:#222;background:#f5f5f5;margin:0;padding:12vh 20px 40px;">
  <main style="max-width:600px;margin:0 auto;background:#fff;border-radius:8px;padding:32px;overflow-wrap:anywhere;">
    <p style="margin:0 0 8px;color:#595959;"><?= e($shopName) ?></p>
    <h1 style="margin:0 0 16px;font-size:26px;line-height:1.25;"><?= e($title) ?></h1>
    <p style="margin:0;"><?= nl2br(e($text)) ?></p>
    <?php if ($shopEmail): ?><p style="margin:24px 0 0;"><?= e(withColon(__('contact.title'))) ?> <a href="mailto:<?= e($shopEmail) ?>"><?= e($shopEmail) ?></a></p><?php endif; ?>
  </main>
  <?php if (count($languages) > 1): ?>
    <p style="text-align:center;font-size:14px;">
      <?php foreach ($languages as $code => $label): ?>
        <a href="<?= e(rtrim(SITE_URL, '/') . '/?lang=' . urlencode($code)) ?>" lang="<?= e($code) ?>" style="display:inline-block;padding:8px;color:#444;<?= $code === $currentLang ? 'font-weight:bold;' : '' ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
    </p>
  <?php endif; ?>
</body>
</html>
