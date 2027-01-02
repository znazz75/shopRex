<?php /** Where the link in the download email leads - see download_list.php for the variables. */ ?>
<h1 class="h3 mb-3"><?= e($pageTitle) ?></h1>
<p><?= e(withColon(__('order.number'))) ?> <strong><?= e($order->orderNumber) ?></strong></p>
<div style="max-width:720px;"><?php require __DIR__ . '/download_list.php'; ?></div>
