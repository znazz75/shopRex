<?php
/**
 * Where the link in the download email leads.
 *
 * @var \ShopRex\Models\Order $order The order
 * @var string $pageTitle Title of the page, also read by the header
 * @var array<int, array<string, mixed>> $downloadFiles See Services\Downloads::forOrder()
 * @var string $downloadState See Services\Downloads::state()
 */
?>
<h1 class="h3 mb-3"><?= e($pageTitle) ?></h1>
<p><?= e(withColon(__('order.number'))) ?> <strong><?= e($order->orderNumber) ?></strong></p>
<div style="max-width:720px;"><?php require __DIR__ . '/download_list.php'; ?></div>
