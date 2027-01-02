<?php

namespace ShopRex\Services;

use ShopRex\Core\Shop;
use ShopRex\Models\Cart;
use ShopRex\Models\Order;
use ShopRex\Payment\PaymentMethods;

/**
 * Admin order create/edit/cancel (Admin -> Orders) - manager and Super
 * Admin can create an order manually and edit an existing order's line
 * items; only Super Admin can cancel one (see AdminAuth::CAPABILITIES'
 * 'orders'/'orders_delete' split). Every write here is transactional and
 * logged to order_edit_log (an order row is never SQL-DELETEd - see that
 * table's docblock in sql/schema.sql and Services\GdprService's
 * accounting/tax-retention reasoning, which this class deliberately
 * preserves).
 *
 * KNOWN LIMITATION (documented, not hidden): editing an order's items
 * after it's already been invoiced regenerates the existing invoice PDF
 * IN PLACE, reusing the same invoice number (InvoiceGenerator's existing
 * "safe to call twice" behavior) - this is not a compliant credit-note
 * flow. A real corrective-invoice/credit-note system is a separate,
 * larger feature this class does not attempt.
 */
final class OrderEditingService
{
    /**
     * Stores what it is given, for the functions below. PHP does that by itself for parameters
     * marked "private" or "public", so there is nothing left to do here.
     *
     * @param \PDO                  $pdo       Connection to the database
     * @param Cart                  $cart      The cart
     * @param OrderStockService     $stock     Books goods in and out
     * @param NumberSequenceService $sequences Hands out consecutive numbers
     * @param FormState             $forms     Makes and compares fingerprints of forms
     * @param SettingsRepository    $settings  The shop's settings
     * @param Market                $market    Who is buying, where, and in which currency
     */
    public function __construct(
        private readonly \PDO $pdo,
        private readonly Cart $cart,
        private readonly OrderStockService $stock,
        private readonly NumberSequenceService $sequences,
        private readonly FormState $forms,
        private readonly SettingsRepository $settings,
        private readonly Market $market,
    ) {
    }

    /**
     * Creates an order manually (e.g. a phone/mail order an admin enters
     * on a customer's behalf) - same server-side pricing/stock discipline
     * as the real storefront checkout (Cart::priceLine()/
     * OrderStockService), just without a cart, a live payment gateway
     * call, or an automatic confirmation email/invoice (an admin-entered
     * order isn't the customer-facing checkout flow - claude_architecture.md's "never
     * trust client input for anything security/pricing-load-bearing"
     * posture still applies: every price/tax/stock figure here is
     * re-derived server-side, never taken from $post directly).
     *
     * @param array<string, mixed>      $post     Raw form input - customer_id, guest_email,
     *                                            shipping_name/address1/address2/city/postal_code/country,
     *                                            shipping_method_id, payment_method, payment_status
     *                                            ('pending'|'paid'), customer_notes, admin_notes, and the
     *                                            repeating line-item fields (see parseLineItems()).
     * @param array<string, mixed>|null $customer Row from the customers table, null for a guest
     * @param int|null                  $adminId  Id of the admin who does it, null for the system itself
     * @return Order
     * @throws \RuntimeException on any validation failure - the caller
     *         (OrderAdminController) is expected to catch this and
     *         re-render the form with the message.
     */
    public function createManualOrder(array $post, ?array $customer, ?int $adminId): Order
    {
        // Prices, tax and shipping of this customer, in their country and in the chosen currency
        $code = Countries::codeOf(is_string($post['shipping_country'] ?? null) ? $post['shipping_country'] : '');
        $this->market->use($customer, $code, strtoupper(is_string($post['currency'] ?? null) ? $post['currency'] : '') ?: null);
        try {
            return $this->createOrder($post, $customer, $adminId, $code);
        } finally {
            $this->market->reset();
        }
    }

    /**
     * The part of createManualOrder() that does the work, calculating for the customer.
     *
     * @param array<string, mixed>      $post        The submitted form
     * @param array<string, mixed>|null $customer    Row from the customers table, null for a guest
     * @param int|null                  $adminId     Id of the admin who does it, null for the system itself
     * @param string|null               $countryCode Where the goods go, null if it isn't known
     * @return Order
     * @throws \RuntimeException
     */
    private function createOrder(array $post, ?array $customer, ?int $adminId, ?string $countryCode): Order
    {
        // 1. Read the form. A customer's email address comes from the account, a guest's from the
        //    form.
        $email = $customer['email'] ?? filter_var($post['guest_email'] ?? '', FILTER_VALIDATE_EMAIL);
        $paymentMethod = (string)($post['payment_method'] ?? '');
        $paymentStatus = ($post['payment_status'] ?? 'pending') === 'paid' ? 'paid' : 'pending';

        $shippingName = trim((string)($post['shipping_name'] ?? ''));
        $shippingAddress1 = trim((string)($post['shipping_address1'] ?? ''));
        $shippingAddress2 = trim((string)($post['shipping_address2'] ?? ''));
        $shippingCity = trim((string)($post['shipping_city'] ?? ''));
        $shippingPostal = trim((string)($post['shipping_postal_code'] ?? ''));
        $shippingCountry = trim((string)($post['shipping_country'] ?? ''));
        $customerNotes = trim((string)($post['customer_notes'] ?? ''));
        $adminNotes = trim((string)($post['admin_notes'] ?? ''));

        // 2. Check what every order needs.
        if (!$email) {
            throw new \RuntimeException(__('admin.orders.create.email_required'));
        }
        if ($shippingName === '' || $shippingAddress1 === '' || $shippingCity === '' || $shippingPostal === '' || $shippingCountry === '') {
            throw new \RuntimeException(__('admin.orders.create.address_required'));
        }
        if ($paymentMethod === '') {
            throw new \RuntimeException(__('admin.orders.create.payment_method_required'));
        }

        if (!isset(PaymentMethods::ALL[$paymentMethod])) {
            throw new \RuntimeException(__('admin.orders.create.payment_method_required'));
        }
        // The customer's emails and invoice are in their own language, not in the admin's.
        $language = ($customer['language'] ?? '') ?: I18n::current();

        $lines = $this->parseLineItems($post);
        if (empty($lines)) {
            throw new \RuntimeException(__('admin.orders.create.no_items'));
        }

        // 3. Calculate the prices on the server, with the same code as the cart. What the browser
        //    shows is never trusted.
        $priced = [];
        $subtotal = 0.0;
        foreach ($lines as $line) {
            $item = $this->cart->priceLine($line['product_id'], $line['quantity'], $line['option_value_ids'], $language);
            if ($item === null) {
                throw new \RuntimeException(__('admin.orders.create.product_not_found', ['id' => $line['product_id']]));
            }
            $priced[] = $item;
            $subtotal += $item['line_total'];
        }
        [$weightKg, $totalQty] = Cart::parcel($priced);
        $subtotal = round($subtotal, 2);

        // 4. Shipping. An order that only contains downloads needs none.
        $shippingMethodId = needsShipping($priced) ? ((int)($post['shipping_method_id'] ?? 0) ?: null) : null;
        $shippingCost = 0.0;
        $shippingMethodName = null;
        if ($shippingMethodId) {
            $shippingMethodName = $this->cart->shippingMethodName($shippingMethodId, $language);
            if ($shippingMethodName === null) {
                $shippingMethodId = null;
            } else {
                $shippingCost = $this->cart->calculateShippingForMethod($shippingMethodId, $weightKg, $subtotal, $totalQty) + $this->market->shipping($this->settings->paymentFee($paymentMethod));
            }
        }

        ['total' => $total, 'tax_total' => $taxTotal, 'shipping_tax' => $shippingTax] = Cart::totals($priced, $shippingCost);
        $isTestOrder = !empty($customer['is_test_account']);

        // 5. Save. All of it belongs together, so it happens in one transaction: either everything
        //    is saved or nothing.
        $this->pdo->beginTransaction();
        try {
            // Lock the stock, so that nobody else buys the last piece in between.
            $this->stock->lock($priced, $this->pdo);
            $orderNumber = CheckoutService::generateOrderNumber();

            $stmt = $this->pdo->prepare(
                'INSERT INTO orders (shop_id, order_number, customer_id, guest_email, status, payment_method, payment_status, is_test_order, language,
                                      subtotal, shipping_cost, shipping_tax, shipping_method_id, shipping_method_name, tax_total, total, currency, exchange_rate, shows_net, tax_treatment, company, vat_id, buyer_reference,
                                      shipping_name, shipping_address1, shipping_address2, shipping_city, shipping_postal_code, shipping_country, shipping_country_code,
                                      billing_same_as_shipping, customer_notes, admin_notes)
                 VALUES (?, ?, ?, ?, "pending", ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)'
            );
            $stmt->execute([
                Shop::id(), $orderNumber, $customer['id'] ?? null, $customer ? null : $email, $paymentMethod, $paymentStatus, $isTestOrder ? 1 : 0, $language,
                $subtotal, $shippingCost, $shippingTax, $shippingMethodId, $shippingMethodName, $taxTotal, $total,
                $this->market->currency(), $this->market->exchangeRate(), $this->market->showsNet() ? 1 : 0, $this->market->taxTreatment(), ...Companies::forOrder($customer),
                $shippingName, $shippingAddress1, $shippingAddress2, $shippingCity, $shippingPostal, $shippingCountry, $countryCode,
                $customerNotes !== '' ? $customerNotes : null, $adminNotes !== '' ? $adminNotes : null,
            ]);
            $orderId = (int)$this->pdo->lastInsertId();

            // Items are saved with name, price and tax as they are now, so that the order stays the
            // same when a product changes.
            $itemStmt = $this->pdo->prepare(
                'INSERT INTO order_items (order_id, product_id, product_name, sku, option_summary, product_variant_id, option_value_ids, is_digital, license_mode, quantity, unit_price, total_price, tax_rate_percent, tax_amount)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            foreach ($priced as $item) {
                $itemStmt->execute([
                    $orderId, $item['product_id'], $item['name'], $item['sku'], $item['option_label'],
                    $item['variant_id'] ?: null,
                    !empty($item['option_value_ids']) ? implode(',', $item['option_value_ids']) : null,
                    $item['is_digital'], $item['license_mode'], $item['quantity'], $item['unit_price'], $item['line_total'],
                    $item['tax_rate'], $item['tax_amount'],
                ]);
            }
            $this->stock->decrementForItems($priced, $orderNumber, $isTestOrder, $this->pdo);

            $this->pdo->prepare('INSERT INTO payments (order_id, payment_method, amount, currency, status) VALUES (?, ?, ?, ?, ?)')
                ->execute([$orderId, $paymentMethod, $total, $this->market->currency(), $paymentStatus === 'paid' ? 'completed' : 'pending']);

            // Matches the ledger convention OrderAdminController::save()
            // already uses when an order transitions into 'paid' - a manual
            // order entered as already-paid needs the same 'sale' row so
            // Finance's transaction list isn't missing an entry a live
            // checkout/status-save would always have written.
            if ($paymentStatus === 'paid' && !$isTestOrder) {
                $this->pdo->prepare('INSERT INTO transactions (order_id, type, amount, note, created_by) VALUES (?, "sale", ?, "finance.note.order_created", ?)')
                    ->execute([$orderId, $total, $adminId]);
            }

            // The history on the order's page
            $this->pdo->prepare('INSERT INTO order_edit_log (order_id, admin_id, action, summary) VALUES (?, ?, "created", ?)')
                ->execute([$orderId, $adminId, __('admin.orders.log.created', ['count' => count($priced)])]);

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return Order::findByNumber($orderNumber);
    }

    /**
     * Replaces an existing order's line items with $post's submitted set
     * (add/remove/change quantity), recomputing totals/tax/shipping/stock
     * server-side - never trusting a submitted price. See class docblock
     * for the invoice-regeneration caveat.
     *
     * @param Order                $order   The order
     * @param array<string, mixed> $post    The submitted form
     * @param int|null             $adminId Id of the admin who does it, null for the system itself
     * @return Order
     * @throws \RuntimeException
     */
    public function applyLineItemChanges(Order $order, array $post, ?int $adminId): Order
    {
        $this->pdo->beginTransaction();
        try {
            // First the order, then read: otherwise two edits at the same time
            // (or an edit and a cancellation) would both start from the old
            // quantities and move the stock twice. Always the order before the
            // products, like cancelAndRestock(), so they can't block each other.
            $this->pdo->prepare('SELECT id FROM orders WHERE id = ? FOR UPDATE')->execute([$order->id]);
            $order = Order::find($order->id);
            if ($this->forms->outdated('order_items', $post['seen'] ?? null, $order->id)) {
                throw new \RuntimeException(__('admin.orders.edit.outdated'));
            }
            // New lines are priced as when the order was placed: same country, same exchange rate.
            $stmt = $this->pdo->prepare('SELECT * FROM customers WHERE id = ?');
            $stmt->execute([$order->customerId]);
            $this->market->forOrder($order->toRow(), $stmt->fetch() ?: null);
            try {
                $this->changeLineItems($order, $post, $adminId);
            } finally {
                $this->market->reset();
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $order = Order::findByNumber($order->orderNumber);
        if ($order->downloadsReleasedAt !== null) { // more pieces need more license keys
            (new LicenseKeys($this->pdo))->assign($order->id);
        }

        // Best-effort, outside the transaction - matches
        // CheckoutService::placeOrder()'s own posture on invoice
        // generation (logged on failure, never fatal to the edit itself).
        // See class docblock for the "reuses the same invoice number"
        // caveat.
        $invoiceStmt = $this->pdo->prepare('SELECT id FROM invoices WHERE order_id = ?');
        $invoiceStmt->execute([$order->id]);
        if ($invoiceStmt->fetchColumn()) {
            try {
                InvoiceGenerator::generateForOrder($order->toRow(), $order->items(), $this->sequences);
            } catch (\Throwable $e) {
                \ShopRex\Support\ErrorLog::write('Invoice regeneration failed after an admin edit', $e);
            }
        }

        return $order;
    }

    /**
     * The part of applyLineItemChanges() inside its transaction; $order is locked and up to date.
     *
     * @param Order                $order   The order
     * @param array<string, mixed> $post    The submitted form
     * @param int|null             $adminId Id of the admin who does it, null for the system itself
     * @return void
     * @throws \RuntimeException
     */
    private function changeLineItems(Order $order, array $post, ?int $adminId): void
    {
        if ($order->status === 'cancelled') {
            // Its goods are back in stock already.
            throw new \RuntimeException(__('admin.orders.edit.cancelled'));
        }
        $existingRows = $order->items();
        $existingById = [];
        foreach ($existingRows as $row) {
            $existingById[(int)$row['id']] = $row;
        }

        // What a quote has fixed stays, whatever the products cost now.
        $quote = $this->pdo->prepare('SELECT 1 FROM quotes WHERE order_id = ?');
        $quote->execute([$order->id]);
        $isQuoted = (bool)$quote->fetchColumn();
        $submittedLines = $this->parseLineItems($post, includeOrderItemId: true);
        $finalLines = [];
        $submittedIds = [];
        foreach ($submittedLines as $line) {
            $existingId = $line['order_item_id'];
            // An item id counts once; a repeated one is a new line.
            $old = ($existingId && isset($existingById[$existingId]) && !in_array($existingId, $submittedIds, true)) ? $existingById[$existingId] : null;
            $sameArticle = $old && (int)$old['product_id'] === $line['product_id'] && self::optionIds($old) == $line['option_value_ids'];
            $priced = $line['product_id'] ? $this->cart->priceLine($line['product_id'], $line['quantity'], $line['option_value_ids'], $order->language) : null;
            if ($sameArticle && ($priced === null || $isQuoted || !$this->optionsExist($line['product_id'], $line['option_value_ids']))) {
                // The product or the chosen options are gone, so there is no
                // current price any more - the ordered one stays.
                $priced = $this->pricedAsOrdered($old, $line['quantity']);
            }
            if ($priced === null) {
                throw new \RuntimeException(__('admin.orders.edit.product_not_found', ['id' => $line['product_id']]));
            }
            if ($sameArticle) {
                $priced['is_digital'] = (int)$old['is_digital']; // decides whether stock was taken for it
                $priced['license_mode'] = $old['license_mode'];
            }
            if ($old) {
                $submittedIds[] = $existingId;
            }
            $finalLines[] = ['order_item_id' => $old ? $existingId : null, 'old' => $old, 'priced' => $priced, 'same_article' => $sameArticle];
        }
        if (empty($finalLines)) {
            throw new \RuntimeException(__('admin.orders.edit.no_items'));
        }

        // The coupon counts for what the order contains now.
        $pricedLines = array_column($finalLines, 'priced');
        $newDiscount = Coupons::apply($pricedLines, $order->couponType, $order->couponValue);
        foreach ($pricedLines as $i => $line) {
            $finalLines[$i]['priced'] = $line;
        }

        $removedRows = array_filter($existingRows, fn ($row) => !in_array((int)$row['id'], $submittedIds, true));

        // Block removing or reducing a line that already has RMA/withdrawal
        // history against it, rather than silently cascading it away
        // (order_items(id) is ON DELETE CASCADE from both child tables -
        // see sql/schema.sql).
        foreach ($removedRows as $row) {
            $this->assertNoReturnHistory((int)$row['id'], $row['product_name']);
        }
        foreach ($finalLines as $line) {
            if ($line['old'] !== null && (!$line['same_article'] || $line['priced']['quantity'] < (int)$line['old']['quantity'])) {
                $this->assertNoReturnHistory((int)$line['order_item_id'], $line['old']['product_name']);
            }
        }

        $oldTotal = $order->total;
        $newSubtotal = 0.0;
        $stockDecrementItems = [];
        $stockRestockItems = [];
        $summaryParts = [];

        $this->stock->lock([
            ...array_map(fn ($row) => $this->toStockShape($row), [...$removedRows, ...array_filter(array_column($finalLines, 'old'))]),
            ...array_column($finalLines, 'priced'),
        ], $this->pdo);
        foreach ($removedRows as $row) {
            $this->pdo->prepare('DELETE FROM order_items WHERE id = ?')->execute([(int)$row['id']]);
            $stockRestockItems[] = $this->toStockShape($row);
            $summaryParts[] = __('admin.orders.log.removed', ['qty' => $row['quantity'], 'name' => $row['product_name']]);
        }

        $insertStmt = $this->pdo->prepare(
            'INSERT INTO order_items (order_id, product_id, product_name, sku, option_summary, product_variant_id, option_value_ids, is_digital, license_mode, quantity, unit_price, total_price, tax_rate_percent, discount_amount, tax_amount)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $updateStmt = $this->pdo->prepare(
            'UPDATE order_items SET product_id=?, product_name=?, sku=?, option_summary=?, product_variant_id=?, option_value_ids=?, is_digital=?, license_mode=?, quantity=?, unit_price=?, total_price=?, tax_rate_percent=?, discount_amount=?, tax_amount=? WHERE id=?'
        );

        foreach ($finalLines as $line) {
            $p = $line['priced'];
            $newSubtotal += $p['line_total'];
            $optIdsStr = !empty($p['option_value_ids']) ? implode(',', $p['option_value_ids']) : null;

            if ($line['order_item_id'] === null) {
                $insertStmt->execute([
                    $order->id, $p['product_id'], $p['name'], $p['sku'], $p['option_label'],
                    $p['variant_id'] ?: null, $optIdsStr, $p['is_digital'], $p['license_mode'], $p['quantity'], $p['unit_price'], $p['line_total'], $p['tax_rate'], $p['discount_amount'], $p['tax_amount'],
                ]);
                $stockDecrementItems[] = $p;
                $summaryParts[] = __('admin.orders.log.added', ['qty' => $p['quantity'], 'name' => $p['name']]);
            } else {
                $old = $line['old'];
                $oldQty = (int)$old['quantity'];
                $newQty = $p['quantity'];
                $updateStmt->execute([
                    $p['product_id'], $p['name'], $p['sku'], $p['option_label'], $p['variant_id'] ?: null, $optIdsStr,
                    $p['is_digital'], $p['license_mode'], $p['quantity'], $p['unit_price'], $p['line_total'], $p['tax_rate'], $p['discount_amount'], $p['tax_amount'], $line['order_item_id'],
                ]);
                if (!$line['same_article']) {
                    // Swapped for something else: everything old goes back, everything new comes out.
                    $stockRestockItems[] = $this->toStockShape($old);
                    $stockDecrementItems[] = $p;
                    $summaryParts[] = __('admin.orders.log.removed', ['qty' => $oldQty, 'name' => $old['product_name']]);
                    $summaryParts[] = __('admin.orders.log.added', ['qty' => $newQty, 'name' => $p['name']]);
                } elseif ($newQty > $oldQty) {
                    $delta = $p;
                    $delta['quantity'] = $newQty - $oldQty;
                    $stockDecrementItems[] = $delta;
                    $summaryParts[] = __('admin.orders.log.qty_changed', ['name' => $p['name'], 'old' => $oldQty, 'new' => $newQty]);
                } elseif ($newQty < $oldQty) {
                    $deltaShape = $this->toStockShape($old);
                    $deltaShape['quantity'] = $oldQty - $newQty;
                    $stockRestockItems[] = $deltaShape;
                    $summaryParts[] = __('admin.orders.log.qty_changed', ['name' => $p['name'], 'old' => $oldQty, 'new' => $newQty]);
                }
            }
        }

        if ($stockRestockItems) {
            $this->stock->restockForItems($stockRestockItems, $order->orderNumber, $order->isTestOrder, $this->pdo, 'adjustment');
        }
        if ($stockDecrementItems) {
            $this->stock->decrementForItems($stockDecrementItems, $order->orderNumber, $order->isTestOrder, $this->pdo, 'sale');
        }

        $shippingCost = $order->shippingCost;
        $shippingMethodId = $order->shippingMethodId;
        $shippingMethodName = $order->shippingMethodName;
        $newShippingMethodId = array_key_exists('shipping_method_id', $post) ? ((int)$post['shipping_method_id'] ?: null) : $shippingMethodId;
        if (!needsShipping(array_column($finalLines, 'priced'))) {
            $newShippingMethodId = null;
        }
        if ($newShippingMethodId !== $shippingMethodId) {
            if ($newShippingMethodId === null) {
                $shippingCost = 0.0;
                $shippingMethodName = null;
            } else {
                $name = $this->cart->shippingMethodName($newShippingMethodId, $order->language);
                if ($name !== null) {
                    [$weightKg, $totalQty] = Cart::parcel(array_column($finalLines, 'priced'));
                    $shippingCost = $order->couponType === 'shipping' ? 0.0 : $this->cart->calculateShippingForMethod($newShippingMethodId, $weightKg, $newSubtotal, $totalQty);
                    $shippingCost += $this->market->shipping($this->settings->paymentFee($order->paymentMethod));
                    $shippingMethodName = $name;
                } else {
                    $newShippingMethodId = null;
                    $shippingCost = 0.0;
                    $shippingMethodName = null;
                }
            }
            $shippingMethodId = $newShippingMethodId;
        }

        $newSubtotal = round($newSubtotal, 2);
        ['total' => $newTotal, 'tax_total' => $newTax, 'shipping_tax' => $shippingTax] = Cart::totals(array_column($finalLines, 'priced'), $shippingCost);

        $this->pdo->prepare('UPDATE orders SET subtotal=?, discount_total=?, shipping_cost=?, shipping_tax=?, shipping_method_id=?, shipping_method_name=?, tax_total=?, total=? WHERE id=?')
            ->execute([$newSubtotal, $newDiscount, $shippingCost, $shippingTax, $shippingMethodId, $shippingMethodName, $newTax, $newTotal, $order->id]);

        // What is still to be paid (a payment already made keeps its amount).
        $this->pdo->prepare('UPDATE payments SET amount = ? WHERE order_id = ? AND status = "pending"')->execute([$newTotal, $order->id]);

        // Keeps the finance ledger internally consistent with the live
        // order total for an already-paid order (see class docblock -
        // this is a deliberate, confirmed design choice: line-item
        // edits ARE allowed on paid orders, with this reconciling entry
        // as the safeguard).
        if ($order->paymentStatus === 'paid' && !$order->isTestOrder && abs($newTotal - $oldTotal) >= 0.01) {
            $this->pdo->prepare('INSERT INTO transactions (order_id, type, amount, note, created_by) VALUES (?, "adjustment", ?, "finance.note.items_edited", ?)')
                ->execute([$order->id, round($newTotal - $oldTotal, 2), $adminId]);
        }

        $summary = $summaryParts ? implode('; ', $summaryParts) : __('admin.orders.log.no_changes');
        $this->pdo->prepare('INSERT INTO order_edit_log (order_id, admin_id, action, summary) VALUES (?, ?, "items_edited", ?)')
            ->execute([$order->id, $adminId, $summary]);
    }

    /**
     * "Delete" an order, per this project's standing rule that an order
     * row is never SQL-DELETEd (Services\GdprService's accounting/tax
     * reasoning) - sets status to 'cancelled', restores every line's
     * stock, and reverses the ledger if the order had been paid. Super
     * Admin only (AdminAuth::CAPABILITIES['orders_delete']) - the one
     * irreversible action in this whole feature, gated separately from
     * plain create/edit.
     *
     * @param Order    $order   The order
     * @param int|null $adminId Id of the admin who does it, null for the system itself
     * @return Order
     */
    public function cancelAndRestock(Order $order, ?int $adminId): Order
    {
        $ownTransaction = !$this->pdo->inTransaction();
        if ($ownTransaction) {
            $this->pdo->beginTransaction();
        }
        try {
            // Idempotent: only the request that actually changes the row goes
            // on, so a double click can't restock or refund twice.
            $stmt = $this->pdo->prepare('UPDATE orders SET status = "cancelled" WHERE id = ? AND status != "cancelled"');
            $stmt->execute([$order->id]);
            if ($stmt->rowCount() === 0) {
                if ($ownTransaction) {
                    $this->pdo->commit();
                }
                return Order::findByNumber($order->orderNumber);
            }
            $items = $order->items();
            $statusStmt = $this->pdo->prepare('SELECT payment_status FROM orders WHERE id = ?');
            $statusStmt->execute([$order->id]);
            $wasPaid = $statusStmt->fetchColumn() === 'paid';

            $stockItems = array_map(fn ($row) => $this->toStockShape($row), $items);
            if ($stockItems) {
                $this->stock->lock($stockItems, $this->pdo);
                $this->stock->restockForItems($stockItems, $order->orderNumber, $order->isTestOrder, $this->pdo, 'cancellation');
            }

            // The refund is booked here, so the payment has to say so too -
            // otherwise the order would still count as revenue, and marking
            // it "refunded" later would book the refund a second time.
            if ($wasPaid) {
                $this->pdo->prepare('UPDATE orders SET payment_status = "refunded" WHERE id = ?')->execute([$order->id]);
                $this->pdo->prepare('UPDATE payments SET status = "refunded" WHERE order_id = ?')->execute([$order->id]);
                if (!$order->isTestOrder && Order::booked($order->id, $this->pdo) != 0) {
                    $this->pdo->prepare('INSERT INTO transactions (order_id, type, amount, note, created_by) VALUES (?, "refund", ?, "finance.note.order_cancelled", ?)')
                        ->execute([$order->id, -Order::booked($order->id, $this->pdo), $adminId]);
                }
            }

            $this->pdo->prepare('INSERT INTO order_edit_log (order_id, admin_id, action, summary) VALUES (?, ?, "cancelled", ?)')
                ->execute([$order->id, $adminId, __('admin.orders.log.cancelled')]);

            if ($ownTransaction) {
                $this->pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($ownTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return Order::findByNumber($order->orderNumber);
    }

    /**
     * Takes the goods of a cancelled order out of stock again when its
     * status is set back. Nothing happens if they were never returned.
     *
     * @param Order $order The order
     * @return void
     * @throws \RuntimeException if something is sold out by now
     */
    public function takeStockAgain(Order $order): void
    {
        $stmt = $this->pdo->prepare('SELECT COALESCE(SUM(change_qty), 0) AS net, COUNT(*) AS entries FROM inventory_log WHERE reference = ?');
        $stmt->execute([$order->orderNumber]);
        $log = $stmt->fetch();
        if ((int)$log['entries'] > 0 && (int)$log['net'] === 0) {
            $items = array_map(fn ($row) => $this->toStockShape($row), $order->items());
            $this->stock->lock($items, $this->pdo);
            $this->stock->decrementForItems($items, $order->orderNumber, $order->isTestOrder, $this->pdo);
        }
    }

    /**
     * The ids of the chosen option values of an order item. The database stores them as text, e.g.
     * "3,7".
     *
     * @param array<string, mixed> $orderItemRow Row from the order_items table
     * @return int[] The option values an order line was placed with.
     */
    private static function optionIds(array $orderItemRow): array
    {
        return !empty($orderItemRow['option_value_ids']) ? array_map('intval', explode(',', $orderItemRow['option_value_ids'])) : [];
    }

    /**
     * Is this a combination the product really has? The ids come from a form and could be anything.
     *
     * @param int   $productId      Id of the product
     * @param int[] $optionValueIds Ids of the chosen option values, one per option
     * @return bool
     */
    private function optionsExist(int $productId, array $optionValueIds): bool
    {
        return !$optionValueIds || $this->cart->isCompleteSelection($productId, $optionValueIds, $this->cart->findVariant($productId, $optionValueIds));
    }

    /**
     * An existing line in the shape of Cart::priceLine(), with the price it was ordered at.
     *
     * @param array<string, mixed> $row      Row from the order_items table
     * @param int                  $quantity Number of pieces
     * @return array<string, mixed>
     */
    private function pricedAsOrdered(array $row, int $quantity): array
    {
        $lineTotal = TaxCalculator::lineTotal((float)$row['unit_price'], $quantity, (float)$row['tax_rate_percent'], $this->market->showsNet());
        return [
            'product_id' => $row['product_id'], 'option_label' => $row['option_summary'], 'sku' => $row['sku'],
            'unit_price' => (float)$row['unit_price'], 'line_total' => $lineTotal,
            'tax_rate' => (float)$row['tax_rate_percent'], 'tax_amount' => TaxCalculator::contained($lineTotal, (float)$row['tax_rate_percent']),
            'weight_kg' => 0.0, 'quantity' => $quantity,
        ] + $this->toStockShape($row);
    }

    /**
     * Throws if $orderItemId already has an RMA ticket or withdrawal-request line filed against it -
     * see order_items(id)'s ON DELETE CASCADE from both child tables in sql/schema.sql.
     *
     * @param int    $orderItemId Id of the order item
     * @param string $productName Name of the product, for the message
     * @return void
     * @throws \RuntimeException
     */
    private function assertNoReturnHistory(int $orderItemId, string $productName): void
    {
        $rmaStmt = $this->pdo->prepare('SELECT COUNT(*) FROM rma_tickets WHERE order_item_id = ?');
        $rmaStmt->execute([$orderItemId]);
        if ((int)$rmaStmt->fetchColumn() > 0) {
            throw new \RuntimeException(__('admin.orders.edit.blocked_rma', ['name' => $productName]));
        }
        $wdStmt = $this->pdo->prepare('SELECT COUNT(*) FROM withdrawal_request_items WHERE order_item_id = ?');
        $wdStmt->execute([$orderItemId]);
        if ((int)$wdStmt->fetchColumn() > 0) {
            throw new \RuntimeException(__('admin.orders.edit.blocked_withdrawal', ['name' => $productName]));
        }
    }

    /**
     * Translates a raw order_items DB row (snake_case array) into the shape Services\OrderStockService expects.
     *
     * @param array<string, mixed> $orderItemRow Row from the order_items table
     * @return array{product_id: int, name: string, quantity: int, variant_id: int|null, option_value_ids: int[], is_digital: int}
     */
    private function toStockShape(array $orderItemRow): array
    {
        $productId = (int)$orderItemRow['product_id'];
        $optionValueIds = self::optionIds($orderItemRow);
        $variantId = $orderItemRow['product_variant_id'] ? (int)$orderItemRow['product_variant_id'] : null;
        return [
            'product_id'       => $productId,
            'name'             => $orderItemRow['product_name'],
            'quantity'         => (int)$orderItemRow['quantity'],
            'variant_id'       => $variantId,
            'option_value_ids' => $optionValueIds,
            'is_digital'       => (int)$orderItemRow['is_digital'],
            'license_mode'     => $orderItemRow['license_mode'],
        ];
    }

    /**
     * Parses the repeating line-item form fields (product_id[], quantity[],
     * option_value_ids[] - the last a comma-separated free-text field per
     * row, see src/Views/admin/orders/create.php's hint text) into a plain
     * array of ['product_id' => int, 'quantity' => int, 'option_value_ids' => int[], 'order_item_id' => ?int].
     * Rows with no product selected are silently skipped (an empty
     * trailing row from the JS add-row control, not a real line).
     *
     * @param array<string, mixed> $post               The submitted form
     * @param bool                 $includeOrderItemId Whether the lines belong to an existing order
     * @return array<int, array{product_id: int, quantity: int, option_value_ids: int[], order_item_id?: int|null}>
     */
    private function parseLineItems(array $post, bool $includeOrderItemId = false): array
    {
        $productIds = (array)($post['product_id'] ?? []);
        $quantities = (array)($post['quantity'] ?? []);
        $optionStrings = (array)($post['option_value_ids'] ?? []);
        $orderItemIds = (array)($post['order_item_id'] ?? []);

        $lines = [];
        foreach ($productIds as $i => $rawProductId) {
            $productId = max(0, (int)$rawProductId);
            // A line of the order whose product was deleted has no product
            // either, but it is still part of the order.
            if ($productId === 0 && !($includeOrderItemId && (int)($orderItemIds[$i] ?? 0))) {
                continue;
            }
            $quantity = max(1, (int)($quantities[$i] ?? 1));
            $optionValueIds = array_values(array_filter(array_map(
                'intval',
                array_filter(explode(',', (string)($optionStrings[$i] ?? '')), fn ($v) => trim($v) !== '')
            )));
            $line = ['product_id' => $productId, 'quantity' => $quantity, 'option_value_ids' => $optionValueIds];
            if ($includeOrderItemId) {
                $line['order_item_id'] = (int)($orderItemIds[$i] ?? 0) ?: null;
            }
            $lines[] = $line;
        }
        return $lines;
    }
}
