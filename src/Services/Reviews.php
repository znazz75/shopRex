<?php

namespace ShopRex\Services;

use ShopRex\Core\Shop;

/** Product reviews: only from customers whose order of the product was shipped, one each, shown after somebody approved them. */
final class Reviews
{
    public const MAX_LENGTH = 2000;

    /**
     * Stores what it is given, for the functions below. PHP does that by itself for parameters
     * marked "private" or "public", so there is nothing left to do here.
     *
     * @param \PDO               $pdo      Connection to the database
     * @param SettingsRepository $settings The shop's settings
     */
    public function __construct(private readonly \PDO $pdo, private readonly SettingsRepository $settings)
    {
    }

    /**
     * Are reviews switched on (Admin -> Settings)?
     *
     * @return bool
     */
    public function enabled(): bool
    {
        return $this->settings->get('reviews_enabled', '1') === '1';
    }

    /**
     * The latest reviews of a product that somebody in the shop has approved, at most 50.
     *
     * @param int $productId Id of the product
     * @return array<int, array<string, mixed>> Newest first
     */
    public function approved(int $productId): array
    {
        $stmt = $this->pdo->prepare("SELECT author_name, rating, review_text, created_at FROM product_reviews WHERE product_id = ? AND shop_id = ? AND status = 'approved' ORDER BY created_at DESC, id DESC LIMIT 50");
        $stmt->execute([$productId, Shop::id()]);
        return $stmt->fetchAll();
    }

    /**
     * The review this customer wrote about the product, or null.
     *
     * @param int $productId  Id of the product
     * @param int $customerId Id of the customer
     * @return array<string, mixed>|null
     */
    public function own(int $productId, int $customerId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM product_reviews WHERE product_id = ? AND customer_id = ?');
        $stmt->execute([$productId, $customerId]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Only customers whose order with this product was sent may review it.
     *
     * @param int $productId  Id of the product
     * @param int $customerId Id of the customer
     * @return bool
     */
    public function mayWrite(int $productId, int $customerId): bool
    {
        if (!$this->enabled()) {
            return false;
        }
        $stmt = $this->pdo->prepare("SELECT 1 FROM orders o JOIN order_items i ON i.order_id = o.id WHERE o.customer_id = ? AND i.product_id = ? AND o.status IN ('shipped', 'completed') LIMIT 1");
        $stmt->execute([$customerId, $productId]);
        return (bool)$stmt->fetchColumn();
    }

    /**
     * Saves the customer's review; a changed one has to be approved again.
     *
     * @param int                  $productId Id of the product
     * @param array<string, mixed> $customer  Row from the customers table
     * @param int                  $rating    Number of stars
     * @param string               $text      Text of the review
     * @return void
     */
    public function save(int $productId, array $customer, int $rating, string $text): void
    {
        $name = trim($customer['first_name'] . ' ' . ($customer['last_name'] !== '' ? mb_substr($customer['last_name'], 0, 1) . '.' : ''));
        $this->pdo->prepare("INSERT INTO product_reviews (shop_id, product_id, customer_id, author_name, rating, review_text) VALUES (?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE author_name = VALUES(author_name), rating = VALUES(rating), review_text = VALUES(review_text), status = 'pending', created_at = NOW()")
            ->execute([$customer['shop_id'], $productId, $customer['id'], $name, $rating, $text]);
        $this->recount($productId);
    }

    /**
     * $status: approved, rejected, or null to delete. False if there is no such review.
     *
     * @param int         $id     Id of the review
     * @param string|null $status "approved", "rejected" or null to delete it
     * @return bool
     */
    public function decide(int $id, ?string $status): bool
    {
        $stmt = $this->pdo->prepare('SELECT product_id FROM product_reviews WHERE id = ?');
        $stmt->execute([$id]);
        $productId = $stmt->fetchColumn();
        if ($productId === false) {
            return false;
        }
        if ($status === null) {
            $this->pdo->prepare('DELETE FROM product_reviews WHERE id = ?')->execute([$id]);
        } else {
            $this->pdo->prepare('UPDATE product_reviews SET status = ? WHERE id = ?')->execute([$status, $id]);
        }
        $this->recount((int)$productId);
        return true;
    }

    /**
     * Calculates number and average of a product's reviews. They are stored with
     * the product, so lists don't have to count each time.
     *
     * @param int $productId Id of the product
     * @return void
     */
    public function recount(int $productId): void
    {
        $this->pdo->prepare("UPDATE product_shops p SET rating_count = (SELECT COUNT(*) FROM product_reviews r WHERE r.product_id = p.product_id AND r.shop_id = p.shop_id AND r.status = 'approved'),
            rating_average = (SELECT AVG(r.rating) FROM product_reviews r WHERE r.product_id = p.product_id AND r.shop_id = p.shop_id AND r.status = 'approved') WHERE p.product_id = ?")->execute([$productId]);
    }
}
