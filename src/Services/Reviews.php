<?php

namespace ShopRex\Services;

/** Product reviews: only from customers whose order of the product was shipped, one each, shown after somebody approved them. */
final class Reviews
{
    public const MAX_LENGTH = 2000;

    public function __construct(private readonly \PDO $pdo, private readonly SettingsRepository $settings)
    {
    }

    /** Are reviews switched on (Admin -> Settings)? */
    public function enabled(): bool
    {
        return $this->settings->get('reviews_enabled', '1') === '1';
    }

    /** @return array[] Newest first */
    public function approved(int $productId): array
    {
        $stmt = $this->pdo->prepare("SELECT author_name, rating, review_text, created_at FROM product_reviews WHERE product_id = ? AND status = 'approved' ORDER BY created_at DESC, id DESC LIMIT 50");
        $stmt->execute([$productId]);
        return $stmt->fetchAll();
    }

    /** The review this customer wrote about the product, or null. */
    public function own(int $productId, int $customerId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM product_reviews WHERE product_id = ? AND customer_id = ?');
        $stmt->execute([$productId, $customerId]);
        return $stmt->fetch() ?: null;
    }

    /** Only customers whose order with this product was sent may review it. */
    public function mayWrite(int $productId, int $customerId): bool
    {
        if (!$this->enabled()) {
            return false;
        }
        $stmt = $this->pdo->prepare("SELECT 1 FROM orders o JOIN order_items i ON i.order_id = o.id WHERE o.customer_id = ? AND i.product_id = ? AND o.status IN ('shipped', 'completed') LIMIT 1");
        $stmt->execute([$customerId, $productId]);
        return (bool)$stmt->fetchColumn();
    }

    /** Saves the customer's review; a changed one has to be approved again. */
    public function save(int $productId, array $customer, int $rating, string $text): void
    {
        $name = trim($customer['first_name'] . ' ' . ($customer['last_name'] !== '' ? mb_substr($customer['last_name'], 0, 1) . '.' : ''));
        $this->pdo->prepare("INSERT INTO product_reviews (product_id, customer_id, author_name, rating, review_text) VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE author_name = VALUES(author_name), rating = VALUES(rating), review_text = VALUES(review_text), status = 'pending', created_at = NOW()")
            ->execute([$productId, $customer['id'], $name, $rating, $text]);
        $this->recount($productId);
    }

    /** $status: approved, rejected, or null to delete. False if there is no such review. */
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
     */
    public function recount(int $productId): void
    {
        $this->pdo->prepare("UPDATE products p SET rating_count = (SELECT COUNT(*) FROM product_reviews r WHERE r.product_id = p.id AND r.status = 'approved'),
            rating_average = (SELECT AVG(r.rating) FROM product_reviews r WHERE r.product_id = p.id AND r.status = 'approved') WHERE p.id = ?")->execute([$productId]);
    }
}
