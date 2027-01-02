<?php

namespace ShopRex\Cli\Commands;

use ShopRex\Cli\CliError;
use ShopRex\Cli\Command;
use ShopRex\Cli\Input;
use ShopRex\Cli\Kernel;
use ShopRex\Services\CheckoutService;

/** Orders, invoices, payment reminders, finance, withdrawals and warranty tickets. */
final class OrderCommands
{
    private const ADDRESS = ['ship-name' => 'shipping_name', 'address' => 'shipping_address1', 'address2' => 'shipping_address2', 'city' => 'shipping_city', 'postal-code' => 'shipping_postal_code', 'country' => 'shipping_country'];

    /**
     * The commands for orders, payments, refunds, invoices, finances, withdrawals and warranty
     * cases.
     *
     * Each entry names the command, its arguments and its options, followed by a function that does
     * the work. That function usually submits the same form as the page in the back office. Nothing
     * is carried out here: the list is only read by Application.
     *
     * @return Command[]
     */
    public static function all(): array
    {
        // Options that several commands share
        $new = [
            'customer=' => 'Customer id or email',
            'email=' => 'Email address of a guest without an account',
            'item=*' => 'What is ordered: "SKU:2" or "SKU:2:S,Red"',
            'payment=' . implode('|', array_keys(\ShopRex\Payment\PaymentMethods::ALL)) => 'Payment method',
            'shipping-method=' => 'Shipping method, id or name',
            'ship-name=' => 'Recipient',
            'address=' => 'Street and number',
            'address2=' => 'Second address line',
            'postal-code=' => 'Postal code',
            'city=' => 'City',
            'country=' => 'Country',
            'customer-notes=' => 'Message from the customer',
        ];
        $status = '=pending|processing|paid|shipped|completed|cancelled|refunded';
        $request = ['notes=' => 'Internal notes', 'notify' => 'Email the customer'];
        return [
            // Orders: list, show, place and change
            new Command('order:list', 'List orders, newest first', [], ['status' . $status => 'Only this status', 'type=real|test' => 'Only real or only test orders', 'customer=' => 'Only this customer (id or email)', 'limit=' => 'Number of orders (default: all)'], function (Input $in, Kernel $k) {
                $orders = $k->get('/admin/orders', ['status' => (string)$in->get('status', ''), 'type' => $in->get('type', 'all')])['orders'];
                if ($in->has('customer')) {
                    $id = (int)CustomerCommands::customer($k, $in->get('customer'))['id'];
                    $orders = array_filter($orders, fn ($o) => (int)$o['customer_id'] === $id);
                }
                $orders = $in->has('limit') ? array_slice($orders, 0, max(1, (int)$in->get('limit'))) : $orders;
                return CatalogCommands::pick($orders, ['id', 'order_number', 'created_at', 'customer_email', 'total', 'payment_method', 'payment_status', 'status', 'is_test_order']);
            }),
            new Command('order:show', 'Show an order with items, payments, invoice and history', ['order'], [], fn (Input $in, Kernel $k) => self::showOrder($k, self::order($k, $in->arg('order'))['id']), help: '<order> is an id or order number, here and in all other commands.'),
            new Command('quote:list', 'List quotes that customers asked for', [], [], fn (Input $in, Kernel $k) => $k->get('/admin/quotes')['quotes']),
            new Command('quote:show', 'Show a quote with its lines', ['quote'], [], function (Input $in, Kernel $k) {
                $data = $k->get('/admin/quotes/' . (int)ltrim($in->arg('quote'), 'qQ-0'));
                return $data['quote'] + ['items' => $data['items']];
            }, help: '<quote> is a number like Q-00012 or 12.'),
            new Command('quote:offer', 'Name prices for a quote and email them to the customer', ['quote'], ['price=*' => 'Price for one piece without tax: "ITEM=8.50" (ids: quote:show); without it the usual price', 'valid-until=' => 'Last day, YYYY-MM-DD (default: no end)', 'answer=' => 'Text for the customer'], function (Input $in, Kernel $k) {
                $id = (int)ltrim($in->arg('quote'), 'qQ-0');
                $prices = [];
                foreach ($k->get("/admin/quotes/$id")['items'] as $item) {
                    $prices[$item['id']] = (string)round((float)($item['price'] ?? $item['listed_price']), 2);
                }
                foreach ((array)$in->get('price', []) as $price) {
                    [$item, $amount] = array_pad(explode('=', $price, 2), 2, '');
                    if (!isset($prices[$item])) {
                        throw new CliError("This quote has no line $item.");
                    }
                    $prices[$item] = Input::number($amount, 'Price in --price');
                }
                return $k->submit("/admin/quotes/$id", ['action' => 'send', 'price' => $prices, 'valid_until' => (string)$in->get('valid-until', ''), 'answer' => (string)$in->get('answer', '')])->report();
            }),
            new Command('quote:reject', 'Refuse a quote and tell the customer', ['quote'], ['answer=' => 'Text for the customer'], fn (Input $in, Kernel $k) => $k->submit('/admin/quotes/' . (int)ltrim($in->arg('quote'), 'qQ-0'), ['action' => 'rejected', 'answer' => (string)$in->get('answer', '')])->report()),
            new Command('order:create', 'Create an order by hand (like Admin -> Orders)', [], $new + ['currency=' => 'Currency of the order (default: the shop\'s)', 'paid' => 'Already paid', 'notes=' => 'Internal notes'], self::createOrder(...), help: "Needs --customer or --email, at least one --item, --payment and the address.\nSends no email. order:checkout does the same as a customer in the shop, including emails and invoice."),
            new Command('order:checkout', 'Place an order the way a customer does (invoice, emails, online payment)', [], $new + ['coupon=' => 'Coupon code', 'download-consent' => 'Needed for digital products: the customer wants the download at once and knows that this ends the right of withdrawal'], self::checkout(...), help: "Uses the shop's cart and checkout, so stock limits and enabled payment methods apply.\nFor online payments the payment link is printed."),
            new Command('order:update', 'Change status, payment status or notes', ['order'], ['status' . $status => 'Order status', 'payment-status=pending|paid|failed|refunded' => 'Payment status', 'carrier=' . implode('|', array_keys(\ShopRex\Models\Order::CARRIERS)) => 'Who delivers the parcel', 'tracking=' => 'Parcel number', 'payment-checked' => 'The warning about this payment has been dealt with'] + $request, function (Input $in, Kernel $k) {
                if (!$in->anyOf('status', 'payment-status', 'notes', 'notify', 'carrier', 'tracking', 'payment-checked')) {
                    throw CliError::usage('Nothing to change.');
                }
                $order = self::order($k, $in->arg('order'));
                $fields = $in->apply(['status' => $order['status'], 'payment_status' => $order['payment_status'], 'admin_notes' => (string)$order['admin_notes'], 'tracking_carrier' => (string)$order['tracking_carrier'], 'tracking_number' => (string)$order['tracking_number']], ['carrier' => 'tracking_carrier', 'tracking' => 'tracking_number', 'status' => 'status', 'payment-status' => 'payment_status', 'notes' => 'admin_notes', 'notify' => 'notify_customer']);
                return $k->submit("/admin/orders/{$order['id']}", $fields + ($in->get('payment-checked') ? ['payment_checked' => $order['payment_problem']] : []))->report();
            }, help: 'Setting "cancelled" does the same as order:cancel: the stock is returned and a refund is recorded.'),
            new Command('order:items', 'Add, change or remove items', ['order'], ['add=*' => 'New item: "SKU:2" or "SKU:2:S,Red"', 'quantity=*' => 'New quantity: "ITEM=3" (ids: order:show)', 'remove=*' => 'Remove an item id', 'shipping-method=' => 'Shipping method, id or name ("" = none)'], self::editItems(...), help: "Prices of all items are recalculated from the current product prices, like in the back office\n(items whose product was deleted keep theirs).\nAn existing invoice is regenerated under the same number."),
            new Command('order:cancel', 'Cancel an order and return its stock', ['order'], ['refund' => 'Also send the money back through PayPal/Stripe'], function (Input $in, Kernel $k) {
                $id = self::order($k, $in->arg('order'))['id'];
                return $k->submit("/admin/orders/$id/cancel", $in->get('refund') ? ['refund' => '1', 'refund_count' => count($k->get("/admin/orders/$id")['refunds'])] : [])->report();
            }, 'Cancel this order'),
            new Command('order:bulk', 'Set the status of several orders, or print their delivery notes or packing list', ['orders'], ['action=processing|shipped|completed|delivery|packing' => 'What to do', 'notify' => 'Email the customers about the new status', 'output=' => 'File name of the PDF'], function (Input $in, Kernel $k) {
                $ids = array_map(fn ($value) => (int)self::order($k, trim($value))['id'], explode(',', $in->arg('orders')));
                $action = $in->need('action');
                $result = $k->submit('/admin/orders/bulk', ['ids' => $ids, 'action' => $action, 'notify_customer' => $in->get('notify') ? '1' : '']);
                return in_array($action, ['delivery', 'packing'], true)
                    ? SystemCommands::save($result->response->body(), (string)$in->get('output', $action === 'delivery' ? 'delivery-notes.pdf' : 'packing-list.pdf'))
                    : $result->report();
            }, help: '<orders> are ids or order numbers, separated by commas.'),
            // Files for spreadsheets and the accountant
            new Command('order:export', 'Save the orders as a CSV file, one line per article', [], ['status' . $status => 'Only this status', 'type=real|test' => 'Only real or only test orders', 'output=' => 'File name (default: orders.csv)'], fn (Input $in, Kernel $k) => SystemCommands::save($k->request('GET', '/admin/orders/export', ['status' => (string)$in->get('status', ''), 'type' => (string)$in->get('type', 'all')])->orFail()->response->body(), (string)$in->get('output', 'orders.csv'))),
            new Command('finance:export', 'Save the bookings of a period as a CSV file', [], ['from=' => 'First day, YYYY-MM-DD (default: 1 January)', 'to=' => 'Last day (default: today)', 'output=' => 'File name (default: bookings.csv)'], fn (Input $in, Kernel $k) => SystemCommands::save($k->request('GET', '/admin/finance/export', ['from' => (string)$in->get('from', ''), 'to' => (string)$in->get('to', '')])->orFail()->response->body(), (string)$in->get('output', 'bookings.csv'))),
            // Money: refunds, reminders and open online payments
            new Command('order:refund', 'Send money back through PayPal/Stripe', ['order'], ['amount=' => 'Amount (default: everything that is left)', 'reason=' => 'Reason'], function (Input $in, Kernel $k) {
                $id = self::order($k, $in->arg('order'))['id'];
                $page = $k->get("/admin/orders/$id");
                $amount = $in->has('amount') ? Input::number((string)$in->get('amount'), '--amount') : number_format($page['refundable'], 2, '.', '');
                return $k->submit("/admin/orders/$id/refund", ['amount' => $amount, 'reason' => (string)$in->get('reason', ''), 'refund_count' => count($page['refunds'])])->report();
            }, 'Send the money back'),
            new Command('order:settle-refund', 'Settle a refund the provider gave no clear answer to', ['order', 'refund'], ['result=retry|completed|failed' => 'Ask again (default), or what you saw in your account there'], function (Input $in, Kernel $k) {
                $id = self::order($k, $in->arg('order'))['id'];
                return $k->submit("/admin/orders/$id/refund/" . (int)$in->arg('refund'), ['action' => $in->get('result', 'retry')])->report();
            }),
            new Command('order:downloads', 'Show the downloads of an order, or send the link again', ['order'], ['send' => 'Email the link again', 'renew' => 'New period, new counters and a new link, sent by email'], function (Input $in, Kernel $k) {
                $id = self::order($k, $in->arg('order'))['id'];
                if ($in->anyOf('send', 'renew')) {
                    return $k->submit("/admin/orders/$id/downloads", ['action' => $in->get('renew') ? 'renew' : 'send'])->report();
                }
                $page = $k->get("/admin/orders/$id");
                return ['state' => $page['downloadState'], 'until' => (string)$page['order']['downloads_until'], 'files' => CatalogCommands::pick($page['downloadFiles'], ['product_name', 'file_name', 'file_size', 'download_count', 'left', 'last_download_at'])];
            }),
            new Command('order:remind', 'Email a payment reminder', ['order'], [], fn (Input $in, Kernel $k) => $k->submit('/admin/orders/' . self::order($k, $in->arg('order'))['id'] . '/send-payment-reminder')->report()),
            new Command('order:check-payments', 'Ask PayPal/Stripe about open online payments (run regularly)', [], ['days=' => 'Only orders of the last ... days (default: 7)'], function (Input $in, Kernel $k) {
                return $k->container()->make(CheckoutService::class)->checkOpenPayments(max(1, (int)Input::number((string)$in->get('days', '7'), '--days', true)));
            }, help: "A customer who closes the browser right after paying doesn't come back to the shop; this finds the payment.\n\"paid_but_cancelled\" lists orders that were cancelled in the meantime - refund these."),
            // Invoices and finances
            new Command('invoice:save', 'Save an invoice as a PDF file', ['order'], ['xml' => 'The data of the e-invoice (XRechnung) instead, if there is one', 'output=' => 'File name (default: the invoice number)'], function (Input $in, Kernel $k) {
                $order = self::order($k, $in->arg('order'));
                $invoice = $k->rows('SELECT invoice_number FROM invoices WHERE order_id = ?', [$order['id']])[0]['invoice_number'] ?? 'invoice';
                $result = $k->request('GET', '/order/' . rawurlencode($order['order_number']) . '/invoice' . ($in->has('xml') ? '.xml' : ''))->orFail();
                return SystemCommands::save($result->response->body(), (string)$in->get('output', basename($invoice) . ($in->has('xml') ? '.xml' : '.pdf')));
            }),
            new Command('invoice:send', 'Email the invoice to the customer again', ['order'], [], fn (Input $in, Kernel $k) => $k->submit('/admin/orders/' . self::order($k, $in->arg('order'))['id'] . '/resend-invoice')->report()),
            new Command('invoice:list', 'List invoices', [], [], fn (Input $in, Kernel $k) => $k->rows('SELECT i.id, i.invoice_number, o.order_number, o.total, i.created_at, i.pdf_path FROM invoices i JOIN orders o ON o.id = i.order_id ORDER BY i.id DESC')),

            new Command('finance:show', 'Revenue, open payments and transactions', [], [], fn (Input $in, Kernel $k) => array_diff_key($k->get('/admin/finance'), ['pageTitle' => 1])),
            new Command('finance:report', 'Save the annual report as a PDF file', [], ['year=' => 'Year (default: this one)', 'output=' => 'File name'], function (Input $in, Kernel $k) {
                $year = (int)$in->get('year', date('Y'));
                if ($year < 2000 || $year > (int)date('Y') + 1) {
                    throw CliError::usage('--year must be between 2000 and next year.');
                }
                return SystemCommands::save($k->request('GET', '/admin/finance/annual-report', ['year' => $year])->orFail()->response->body(), (string)$in->get('output', "annual-report-$year.pdf"));
            }),

            // Withdrawals: customers returning what they have bought
            new Command('withdrawal:list', 'List withdrawal requests', [], ['status=submitted|under_review|approved|rejected|refunded|cancelled' => 'Only this status'], fn (Input $in, Kernel $k) => CatalogCommands::pick($k->get('/admin/withdrawals', ['status' => (string)$in->get('status', '')])['requests'], ['id', 'withdrawal_number', 'order_number', 'customer_email', 'reason', 'status', 'deadline_at', 'requested_at'])),
            new Command('withdrawal:show', 'Show a withdrawal request', ['withdrawal'], [], function (Input $in, Kernel $k) {
                $data = $k->get('/admin/withdrawals/' . $k->find('withdrawal_requests', $in->arg('withdrawal'), ['withdrawal_number'])['id']);
                return $data['withdrawal']->toRow() + ['order_number' => $data['order']['order_number'], 'items' => self::items($data['items'])];
            }),
            new Command('withdrawal:create', 'Submit a withdrawal for a customer\'s order', ['order'], ['item=*' => 'Item id (default: all that can be returned)', 'reason=' => 'Reason'], function (Input $in, Kernel $k) {
                $order = $k->find('orders', $in->arg('order'), ['order_number']);
                $_SESSION['withdrawal_orders'] = [(int)$order['id']]; // what /withdrawal does after checking the email address
                $items = $in->get('item') ?? array_column($k->rows('SELECT oi.id FROM order_items oi JOIN orders o ON o.id = oi.order_id LEFT JOIN products p ON p.id = oi.product_id WHERE oi.order_id = ? AND ' . \ShopRex\Models\WithdrawalRequest::EXCLUSION . ' IS NULL', [$order['id']]), 'id');
                $result = $k->submit('/withdrawal/' . rawurlencode($order['order_number']), ['items' => $items, 'reason' => $in->get('reason', '')]);
                return $result->report(['id' => $k->lastId('withdrawal_requests')]);
            }, help: 'Follows the shop\'s rules (deadline, hygiene products) and sends its emails.'),
            new Command('withdrawal:update', 'Decide on a withdrawal request', ['withdrawal'], ['status=submitted|under_review|approved|rejected|refunded|cancelled' => 'New status'] + ['notes=' => 'Notes (part of the email)', 'notify' => 'Email the customer (approved/rejected only)'], function (Input $in, Kernel $k) {
                $request = $k->find('withdrawal_requests', $in->arg('withdrawal'), ['withdrawal_number']);
                return $k->submit('/admin/withdrawals/' . $request['id'], $in->apply(['status' => $request['status'], 'admin_notes' => (string)$request['admin_notes']], ['status' => 'status', 'notes' => 'admin_notes', 'notify' => 'notify_customer']))->report();
            }),

            // Warranty cases
            new Command('rma:list', 'List warranty tickets', [], ['status=submitted|under_review|awaiting_return|approved|rejected|repaired|replaced|refunded|closed' => 'Only this status'], fn (Input $in, Kernel $k) => CatalogCommands::pick($k->get('/admin/rma-tickets', ['status' => (string)$in->get('status', '')])['tickets'], ['id', 'rma_number', 'order_number', 'product_name', 'customer_email', 'warranty_claim_type', 'status', 'requested_at'])),
            new Command('rma:show', 'Show a warranty ticket', ['ticket'], [], function (Input $in, Kernel $k) {
                $data = $k->get('/admin/rma-tickets/' . self::ticket($k, $in->arg('ticket'))['id']);
                return $data['ticket']->toRow() + ['order_number' => $data['order']['order_number'], 'product_name' => $data['item']['product_name'] ?? '', 'attachments' => $data['attachments']];
            }),
            new Command('rma:create', 'Report a defect for a customer\'s order', ['order', 'item'], ['description=' => 'What is wrong', 'type=statutory|manufacturer' => 'Kind of warranty (default: statutory)', 'photo=*' => 'Image file (up to five)'], function (Input $in, Kernel $k) {
                $order = self::customerOrder($k, $in->arg('order'));
                $photos = [];
                foreach ($in->get('photo', []) as $photo) {
                    foreach (Kernel::file($photo) as $key => $value) {
                        $photos[$key][] = $value;
                    }
                }
                $before = $k->lastId('rma_tickets');
                $result = $k->submit('/account/orders/' . rawurlencode($order['order_number']) . '/rma', ['order_item_id' => $in->arg('item'), 'warranty_claim_type' => $in->get('type', 'statutory'), 'defect_description' => $in->need('description')], $photos ? ['photos' => $photos] : []);
                $id = $k->lastId('rma_tickets');
                $saved = count($k->rows('SELECT id FROM rma_ticket_attachments WHERE rma_ticket_id = ?', [$id]));
                return $result->report(($id > $before ? ['id' => $id] : []) + ['photos' => $saved]);
            }),
            new Command('rma:update', 'Work on a warranty ticket', ['ticket'], ['status=submitted|under_review|awaiting_return|approved|rejected|repaired|replaced|refunded|closed' => 'New status', 'resolution=' => 'Solution (part of the email)'] + $request, function (Input $in, Kernel $k) {
                $ticket = self::ticket($k, $in->arg('ticket'));
                return $k->submit('/admin/rma-tickets/' . $ticket['id'], $in->apply(['status' => $ticket['status'], 'admin_notes' => (string)$ticket['admin_notes'], 'resolution_notes' => (string)$ticket['resolution_notes']], ['status' => 'status', 'notes' => 'admin_notes', 'resolution' => 'resolution_notes', 'notify' => 'notify_customer']))->report();
            }),
        ];
    }

    /**
     * The order with this id or order number; stops with an error if there is none.
     *
     * @param Kernel $k     Runs requests against the shop, see Cli\Kernel
     * @param string $value What was typed in to name it
     * @return array<string, mixed>
     */
    public static function order(Kernel $k, string $value): array
    {
        return $k->find('orders', $value, ['order_number']);
    }

    /**
     * The complaint with this id or number.
     *
     * @param Kernel $k     Runs requests against the shop, see Cli\Kernel
     * @param string $value What was typed in to name it
     * @return array<string, mixed>
     */
    private static function ticket(Kernel $k, string $value): array
    {
        return $k->find('rma_tickets', $value, ['rma_number']);
    }

    /**
     * Selects the order's customer for the storefront; guests can't use these forms.
     *
     * @param Kernel $k     Runs requests against the shop, see Cli\Kernel
     * @param string $value What was typed in to name it
     * @return array<string, mixed>
     * @throws CliError
     */
    private static function customerOrder(Kernel $k, string $value): array
    {
        $order = self::order($k, $value);
        if (!$order['customer_id']) {
            throw new CliError('This is a guest order - the shop only offers this to customers with an account.');
        }
        $k->actAsCustomer((int)$order['customer_id']);
        return $order;
    }

    /**
     * Reduces order items to the columns that matter in a terminal.
     *
     * @param array<int, array<string, mixed>> $items Rows from the order_items table
     * @return array<int, array<string, mixed>>
     */
    private static function items(array $items): array
    {
        return CatalogCommands::pick($items, ['id', 'product_id', 'product_name', 'option_summary', 'quantity', 'unit_price', 'total_price', 'discount_amount', 'tax_rate_percent']);
    }

    /**
     * Everything about one order, read through its page in the back office.
     *
     * @param Kernel     $k  Runs requests against the shop, see Cli\Kernel
     * @param int|string $id Id of the order
     * @return array<string, mixed>
     */
    private static function showOrder(Kernel $k, int|string $id): array
    {
        $data = $k->get("/admin/orders/$id");
        return $data['order'] + [
            'items' => self::items($data['items']),
            'payments' => CatalogCommands::pick($data['payments'], ['id', 'payment_method', 'amount', 'currency', 'status', 'transaction_id']),
            'invoice' => $data['invoice'] ? $data['invoice']['invoice_number'] : '',
            'refunds' => CatalogCommands::pick($data['refunds'], ['id', 'created_at', 'amount', 'status', 'reason', 'message', 'provider_id']),
            'history' => CatalogCommands::pick($data['editLog'], ['created_at', 'username', 'action', 'summary']),
        ];
    }

    /**
     * "SKU:2:S,Red" -> product id, quantity and the chosen option values.
     *
     * @param Kernel $k    Runs requests against the shop, see Cli\Kernel
     * @param string $text The item as typed in
     * @return array{product_id: int, quantity: int, options: array<int, int>}
     */
    private static function item(Kernel $k, string $text): array
    {
        // Quantity and options may be left out: "SKU" alone means one piece.
        [$sku, $quantity, $choice] = array_pad(explode(':', $text, 3), 3, '');
        $product = CatalogCommands::product($k, $sku);
        $quantity = $quantity === '' ? '1' : Input::number($quantity, "Quantity in \"$text\"", true);
        if ((int)$quantity < 1) {
            throw CliError::usage("Quantity in \"$text\" must be at least 1.");
        }
        // Look up the options of the product in their fixed order, so that the first word of the
        // choice belongs to the first option, and so on.
        $wanted = $choice === '' ? [] : CatalogCommands::split($choice);
        $options = $k->rows('SELECT id, name FROM product_options WHERE product_id = ? ORDER BY sort_order, id', [$product['id']]);
        $chosen = [];
        $choices = [];
        foreach ($options as $i => $option) {
            $values = array_column($k->rows('SELECT id, value FROM product_option_values WHERE product_option_id = ? ORDER BY sort_order, id', [$option['id']]), 'id', 'value');
            $choices[] = $option['name'] . ': ' . implode('/', array_keys($values));
            if (isset($wanted[$i], $values[$wanted[$i]])) {
                $chosen[(int)$option['id']] = (int)$values[$wanted[$i]];
            }
        }
        // Every option needs exactly one value. If not, show an example with the real values of
        // this product.
        if (count($chosen) !== count($options) || count($wanted) !== count($options)) {
            throw CliError::usage($options
                ? "Choose the options of $sku, e.g. \"$sku:$quantity:" . implode(',', array_map(fn ($c) => explode('/', explode(': ', $c, 2)[1])[0], $choices)) . '". Available: ' . implode('; ', $choices)
                : "$sku has no options.");
        }
        return ['product_id' => (int)$product['id'], 'quantity' => (int)$quantity, 'options' => $chosen];
    }

    /**
     * The fields that placing an order by hand (order:create) and like a customer
     * (order:checkout) have in common.
     *
     * @param Input  $in Arguments and options of the command
     * @param Kernel $k  Runs requests against the shop, see Cli\Kernel
     * @return array<string, mixed>
     */
    private static function orderFields(Input $in, Kernel $k): array
    {
        if ($in->has('customer') === $in->has('email')) {
            throw CliError::usage('Pass either --customer or --email.');
        }
        $in->need('payment');
        $in->has('item') || throw CliError::usage('Pass at least one --item.');
        $fields = $in->apply(['payment_method' => $in->get('payment')], self::ADDRESS + ['customer-notes' => 'customer_notes', 'notes' => 'admin_notes', 'currency' => 'currency']);
        if ($in->has('shipping-method')) {
            $fields['shipping_method_id'] = $in->get('shipping-method') === '' ? '' : $k->find('shipping_methods', $in->get('shipping-method'), ['name'])['id'];
        }
        return $fields;
    }

    /**
     * Places an order by hand, like the form "New order" in the back office.
     *
     * @param Input  $in Arguments and options of the command
     * @param Kernel $k  Runs requests against the shop, see Cli\Kernel
     * @return array{messages: string[], id: int, order_number: string, total: string}
     */
    private static function createOrder(Input $in, Kernel $k): array
    {
        $fields = self::orderFields($in, $k);
        // Either a customer account or just an email address for a guest
        if ($in->has('customer')) {
            $fields['customer_id'] = CustomerCommands::customer($k, $in->get('customer'))['id'];
        } else {
            $fields['guest_email'] = $in->get('email');
        }
        $fields['payment_status'] = $in->get('paid') ? 'paid' : 'pending';
        // The form has one row per item. Fields named "x[]" arrive as lists, so each item adds one
        // entry to every list.
        foreach ($in->get('item') as $text) {
            $item = self::item($k, $text);
            $fields['product_id'][] = $item['product_id'];
            $fields['quantity'][] = $item['quantity'];
            $fields['option_value_ids'][] = implode(',', $item['options']);
        }
        $result = $k->submit('/admin/orders/create', $fields);
        // The form doesn't say which order it has created, so created() reads the latest one.
        return $result->report(self::created($k));
    }

    /**
     * What is reported about the order that was just created.
     *
     * @param Kernel $k Runs requests against the shop, see Cli\Kernel
     * @return array{id: int, order_number: string, total: string}
     */
    private static function created(Kernel $k): array
    {
        $order = $k->find('orders', (string)$k->lastId('orders'));
        return ['id' => (int)$order['id'], 'order_number' => $order['order_number'], 'total' => $order['total']];
    }

    /**
     * Goes through the shop the way a customer does: fills the cart, then submits the checkout.
     *
     * @param Input  $in Arguments and options of the command
     * @param Kernel $k  Runs requests against the shop, see Cli\Kernel
     * @return array{messages: string[], id: int, order_number: string, total: string}
     * @throws CliError
     */
    private static function checkout(Input $in, Kernel $k): array
    {
        $fields = self::orderFields($in, $k);
        $customer = $in->has('customer') ? CustomerCommands::customer($k, $in->get('customer')) : null;
        $fields['email'] = $customer['email'] ?? $in->get('email');
        // The cart belongs to the visitor, so first become that customer (or a guest).
        $k->actAsCustomer($customer ? (int)$customer['id'] : null);
        foreach ($in->get('item') as $text) {
            $item = self::item($k, $text);
            $added = $k->submit('/cart/add', ['action' => 'add', 'product_id' => $item['product_id'], 'quantity' => $item['quantity'], 'options' => $item['options']]);
            // The cart quietly reduces a quantity it can't deliver; an order placed by script should not.
            if ($added->messages('error')) {
                throw new CliError($text . ': ' . implode(' ', $added->messages('error')));
            }
        }
        // The coupon page accepts the form and explains on the cart page why a code doesn't work.
        if ($in->has('coupon')) {
            $cart = $k->submit('/cart/coupon', ['code' => (string)$in->get('coupon')]) ? $k->get('/cart') : [];
            if (!$cart['coupon']) {
                throw new CliError($cart['couponProblem'] ?? __('coupon.invalid'));
            }
        }
        // Downloads need the customer's agreement that they start at once, so it is never assumed.
        $fields['download_consent'] = $in->get('download-consent') ? '1' : '';
        $before = $k->lastId('orders');
        $result = $k->submit('/checkout', $fields);
        if ($k->lastId('orders') === $before) {
            throw new CliError(implode("\n", $result->messages()) ?: 'The order was not placed.');
        }
        // If a payment provider is involved, the shop leads to its page instead of its own order
        // page.
        $location = (string)$result->response->header('Location');
        return $result->report(self::created($k) + (str_starts_with($location, rtrim(SITE_URL, '/') . '/order/') ? [] : ['payment_url' => $location]));
    }

    /**
     * Changes the items of an order, like the page for it in the back office. The
     * form holds all items, so those that stay are sent as well.
     *
     * @param Input  $in Arguments and options of the command
     * @param Kernel $k  Runs requests against the shop, see Cli\Kernel
     * @return array{messages: string[], total: string}
     */
    private static function editItems(Input $in, Kernel $k): array
    {
        if (!$in->anyOf('add', 'quantity', 'remove', 'shipping-method')) {
            throw CliError::usage('Nothing to change.');
        }
        $order = self::order($k, $in->arg('order'));
        // The present items by their id. What remains in $rows at the end is what the order will
        // contain.
        $rows = array_column($k->rows('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [$order['id']]), null, 'id');
        $check = fn ($id) => isset($rows[$id]) ? $id : throw CliError::usage("This order has no item \"$id\". Items: " . implode(', ', array_keys($rows)));
        // 1. Take items out.
        foreach ($in->get('remove', []) as $id) {
            unset($rows[$check($id)]);
        }
        // 2. Change quantities, written as "ITEM=3".
        foreach ($in->get('quantity', []) as $change) {
            [$id, $quantity] = array_pad(explode('=', $change, 2), 2, '');
            $check($id);
            if ((int)Input::number($quantity, '--quantity', true) < 1) {
                throw CliError::usage('--quantity must look like "ITEM=3"; use --remove to delete an item.');
            }
            $rows[$id]['quantity'] = $quantity;
        }
        // 3. Fill in the form with what is left ...
        $fields = ['shipping_method_id' => (string)$order['shipping_method_id']];
        foreach ($rows as $row) {
            $fields['order_item_id'][] = $row['id'];
            $fields['product_id'][] = (string)$row['product_id'];
            $fields['quantity'][] = $row['quantity'];
            $fields['option_value_ids'][] = (string)$row['option_value_ids'];
        }
        // 4. ... and add the new items. An empty id tells the page that they are new.
        foreach ($in->get('add', []) as $text) {
            $item = self::item($k, $text);
            $fields['order_item_id'][] = '';
            $fields['product_id'][] = $item['product_id'];
            $fields['quantity'][] = $item['quantity'];
            $fields['option_value_ids'][] = implode(',', $item['options']);
        }
        if ($in->has('shipping-method')) {
            $fields['shipping_method_id'] = $in->get('shipping-method') === '' ? '' : $k->find('shipping_methods', $in->get('shipping-method'), ['name'])['id'];
        }
        $result = $k->submit("/admin/orders/{$order['id']}/items", $fields);
        return $result->report(['total' => self::order($k, (string)$order['id'])['total']]);
    }
}
