<?php

namespace ShopRex\Services;

use ShopRex\Core\Auth\AdminShops;
use ShopRex\Core\Shop;

/**
 * Offers on request: a customer asks for a price for what is in the cart, the
 * shop names one, and the customer orders at that price. All prices here are
 * without tax and in the shop's own currency, like those of the products.
 *
 * requested -> offered (or rejected by the shop) -> accepted (or declined by
 * the customer). "accepted" means that there is an order.
 */
final class Quotes
{
    private const PRODUCT = '(SELECT rate FROM tax_rates WHERE id = p.tax_rate_id) AS tax_rate_percent';

    /**
     * Stores what it is given, for the functions below. PHP does that by itself for parameters
     * marked "private" or "public", so there is nothing left to do here.
     *
     * @param \PDO               $pdo      Connection to the database
     * @param SettingsRepository $settings The shop's settings
     * @param TaxCalculator      $tax      Calculates with tax rates
     */
    public function __construct(private readonly \PDO $pdo, private readonly SettingsRepository $settings, private readonly TaxCalculator $tax)
    {
    }

    /**
     * Whether this customer can ask for a quote: switched on, signed in, and approved if the shop
     * has company accounts.
     *
     * @param array<string, mixed>|null $customer Row from the customers table, null for a guest
     * @return bool
     */
    public function mayRequest(?array $customer): bool
    {
        return $customer && $this->settings->get('b2b_quotes_enabled', '0') === '1'
            && ($this->settings->get('b2b_companies_enabled', '0') !== '1' || $customer['company_status'] === 'approved');
    }

    /**
     * What a quote is called.
     *
     * @param int $id Id of the quote
     * @return string E.g. "Q-00012"
     */
    public static function number(int $id): string
    {
        return sprintf('Q-%05d', $id);
    }

    /**
     * Stores a request for what is in the cart.
     *
     * @param array<string, mixed>             $customer     Row from the customers table
     * @param array<int, array<string, mixed>> $items        Lines from Cart::getItems()
     * @param string                           $message      What the customer wrote
     * @param float                            $exchangeRate Of the currency the lines are in
     * @return int Id of the quote
     */
    public function request(array $customer, array $items, string $message, float $exchangeRate): int
    {
        // 1. The quote and its lines, with the usual prices of today. Options are kept as ids, so that
        //    the same combination can be ordered later.
        $this->pdo->beginTransaction();
        $this->pdo->prepare('INSERT INTO quotes (shop_id, customer_id, message) VALUES (?, ?, ?)')->execute([$customer['shop_id'], $customer['id'], $message ?: null]);
        $id = (int)$this->pdo->lastInsertId();
        $stmt = $this->pdo->prepare('INSERT INTO quote_items (quote_id, product_id, option_value_ids, product_name, sku, option_summary, quantity, listed_price) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($items as $item) {
            $stmt->execute([
                $id, $item['product_id'], implode(',', $item['option_value_ids']) ?: null, $item['name'], $item['sku'], $item['option_label'], $item['quantity'],
                round($item['unit_price'] / (1 + $item['tax_rate'] / 100) / $exchangeRate, 4),
            ]);
        }
        $this->pdo->commit();
        // 2. Tell the shop. The request counts even if the email fails.
        try {
            Mailer::notifyShop('quote_request_notify_shop', [
                'quote_number' => self::number($id), 'customer_name' => e($customer['company'] ?: $customer['first_name'] . ' ' . $customer['last_name']),
                'message' => nl2br(e($message)), 'admin_url' => e(adminUrl() . "/admin/quotes/$id"),
            ], $customer['email']);
        } catch (\Throwable $e) {
            \ShopRex\Support\ErrorLog::write('quote request not reported', $e);
        }
        return $id;
    }

    /**
     * A quote with its customer, and whether it can be ordered now.
     *
     * @param int      $id         Id of the quote
     * @param int|null $customerId Only if it belongs to this customer, null for staff
     * @return array<string, mixed>|null Row from the quotes table plus customer, order_number, is_open and is_expired
     */
    public function find(int $id, ?int $customerId = null): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT q.*, c.email, c.first_name, c.last_name, c.company, c.language, o.order_number, COALESCE(q.valid_until < CURDATE(), 0) AS is_expired,
                    (q.status = 'offered' OR (q.status = 'accepted' AND o.status = 'cancelled')) AND COALESCE(q.valid_until >= CURDATE(), 1) AS is_open
             FROM quotes q JOIN customers c ON c.id = q.customer_id LEFT JOIN orders o ON o.id = q.order_id WHERE q.id = ? AND (? IS NULL OR q.customer_id = ?)"
        );
        $stmt->execute([$id, $customerId, $customerId]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Quotes, the newest first.
     *
     * @param int|null $customerId Only those of this customer, null for all
     * @return array<int, array<string, mixed>>
     */
    public function all(?int $customerId = null): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT q.*, c.company, c.first_name, c.last_name, o.order_number, COALESCE(q.valid_until < CURDATE(), 0) AS is_expired,
                    (SELECT SUM(quantity * COALESCE(price, listed_price)) FROM quote_items WHERE quote_id = q.id) AS net_total
             FROM quotes q JOIN customers c ON c.id = q.customer_id LEFT JOIN orders o ON o.id = q.order_id WHERE (? IS NULL OR q.customer_id = ?) AND " . ($customerId ? 'q.shop_id = ' . Shop::id() : AdminShops::sql('q.shop_id')) . " ORDER BY q.id DESC LIMIT 500"
        );
        $stmt->execute([$customerId, $customerId]);
        return $stmt->fetchAll();
    }

    /**
     * The lines of a quote, with what the buyer sees as price.
     *
     * @param int $id Id of the quote
     * @return array<int, array<string, mixed>> Rows from the quote_items table plus "shown", null as long as there is no offer
     */
    public function items(int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT i.*, p.tax_rate_id, ' . self::PRODUCT . ' FROM quote_items i LEFT JOIN products p ON p.id = i.product_id WHERE i.quote_id = ? ORDER BY i.id');
        $stmt->execute([$id]);
        return array_map(fn ($item) => $item + [
            'shown' => $item['price'] === null ? null : $this->tax->shownPrice($item, round((float)$item['price'] * (1 + $this->tax->percentFor($item) / 100), 2)),
        ], $stmt->fetchAll());
    }

    /**
     * The lines as the cart needs them, if the quote can be ordered now.
     *
     * @param int $id         Id of the quote
     * @param int $customerId Id of the customer who is signed in
     * @return array<string, array{product_id: int, option_value_ids: int[], quantity: int, net_price: float}>|null
     */
    public function cartLines(int $id, int $customerId): ?array
    {
        if (empty($this->find($id, $customerId)['is_open'])) {
            return null;
        }
        $lines = [];
        foreach ($this->items($id) as $item) {
            $lines['quote-' . $item['id']] = [
                'product_id' => (int)$item['product_id'], 'option_value_ids' => array_map('intval', array_filter(explode(',', (string)$item['option_value_ids']))),
                'quantity' => (int)$item['quantity'], 'net_price' => (float)$item['price'],
            ];
        }
        return $lines;
    }

    /**
     * The shop names its prices. Can be repeated until the customer orders.
     *
     * @param array<string, mixed> $quote      From find()
     * @param array<int, float>    $prices     Price without tax for one piece, by id of the line
     * @param string|null          $validUntil Last day, null for no end
     * @param string               $answer     What the customer reads
     * @return void
     */
    public function offer(array $quote, array $prices, ?string $validUntil, string $answer): void
    {
        $this->pdo->beginTransaction();
        foreach ($prices as $itemId => $price) {
            $this->pdo->prepare('UPDATE quote_items SET price = ? WHERE id = ? AND quote_id = ?')->execute([$price, $itemId, $quote['id']]);
        }
        $this->pdo->prepare("UPDATE quotes SET status = 'offered', valid_until = ?, answer = ?, answered_at = NOW() WHERE id = ? AND status <> 'accepted'")->execute([$validUntil, $answer ?: null, $quote['id']]);
        $this->pdo->commit();
        $this->tell($quote, 'quote_offered', $answer, $validUntil);
    }

    /**
     * The shop doesn't make an offer.
     *
     * @param array<string, mixed> $quote  From find()
     * @param string               $answer What the customer reads
     * @return void
     */
    public function reject(array $quote, string $answer): void
    {
        $this->pdo->prepare("UPDATE quotes SET status = 'rejected', answer = ?, answered_at = NOW() WHERE id = ? AND status <> 'accepted'")->execute([$answer ?: null, $quote['id']]);
        $this->tell($quote, 'quote_rejected', $answer, null);
    }

    /**
     * The customer doesn't want the offer.
     *
     * @param int $id Id of the quote
     * @return void
     */
    public function decline(int $id): void
    {
        $this->pdo->prepare("UPDATE quotes SET status = 'declined' WHERE id = ? AND status IN ('requested', 'offered')")->execute([$id]);
    }

    /**
     * Notes the order for a quote. Part of the transaction that stores the order, so that a quote
     * can't be ordered twice at the same moment.
     *
     * @param int $id      Id of the quote
     * @param int $orderId Id of the order
     * @return void
     * @throws \RuntimeException if it was ordered, changed or has expired in the meantime
     */
    public function ordered(int $id, int $orderId): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE quotes q LEFT JOIN orders o ON o.id = q.order_id SET q.status = 'accepted', q.order_id = ?
             WHERE q.id = ? AND (q.status = 'offered' OR (q.status = 'accepted' AND o.status = 'cancelled')) AND COALESCE(q.valid_until >= CURDATE(), 1)"
        );
        $stmt->execute([$orderId, $id]);
        if ($stmt->rowCount() === 0) {
            throw new \RuntimeException(__('quote.not_open'));
        }
    }

    /**
     * Sends the answer to the customer.
     *
     * @param array<string, mixed> $quote      From find()
     * @param string               $template   Key of the template
     * @param string               $answer     What staff wrote
     * @param string|null          $validUntil Last day, null for no end
     * @return void
     */
    private function tell(array $quote, string $template, string $answer, ?string $validUntil): void
    {
        $language = (string)($quote['language'] ?? 'en');
        Mailer::sendToCustomer($template, $quote, [
            'quote_number' => self::number((int)$quote['id']), 'answer' => nl2br(e($answer)), 'quote_url' => e(siteUrl() . '/account/quotes/' . $quote['id']),
            'valid_until' => $validUntil ? e(I18n::t('quote.valid_until', ['date' => I18n::formatLocalDate($validUntil, false, $language)], $language)) : '',
        ]);
    }
}
