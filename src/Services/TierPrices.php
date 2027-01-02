<?php

namespace ShopRex\Services;

use ShopRex\Core\Request;

/**
 * Lower prices from a quantity on, for everybody or for one customer group,
 * as they are entered with a product. Market::tierPrice() picks the one that
 * applies to a buyer.
 */
final class TierPrices
{
    /**
     * Stores what it is given, for the functions below. PHP does that by itself for parameters
     * marked "private" or "public", so there is nothing left to do here.
     *
     * @param \PDO $pdo Connection to the database
     */
    public function __construct(private readonly \PDO $pdo)
    {
    }

    /**
     * The tier prices of a product, as they were typed in.
     *
     * @param int   $productId Id of the product
     * @param float $taxFactor What turns a price without tax into the one that is typed in, e.g. 1.19
     * @return array<int, array{group: int|null, quantity: int, price: float}>
     */
    public function all(int $productId, float $taxFactor): array
    {
        $stmt = $this->pdo->prepare('SELECT customer_group_id, min_quantity, price FROM product_tier_prices WHERE product_id = ? ORDER BY customer_group_id, min_quantity');
        $stmt->execute([$productId]);
        return array_map(fn ($row) => [
            'group' => $row['customer_group_id'] === null ? null : (int)$row['customer_group_id'], 'quantity' => (int)$row['min_quantity'], 'price' => round((float)$row['price'] * $taxFactor, 2),
        ], $stmt->fetchAll());
    }

    /**
     * What the form of a product sent. Lines without a price are left out.
     *
     * @param Request $request The request being answered
     * @return array<int, array{group: int|null, quantity: int, price: float}>|null Null if the form has no tier prices
     */
    public static function posted(Request $request): ?array
    {
        if (!$request->post('tier_prices_sent')) {
            return null;
        }
        $rows = [];
        [$groups, $quantities] = [(array)$request->post('price_tier_group', []), (array)$request->post('price_tier_quantity', [])];
        foreach ((array)$request->post('price_tier_price', []) as $i => $price) {
            if (is_scalar($price) && trim((string)$price) !== '') {
                $rows[] = ['group' => (int)($groups[$i] ?? 0) ?: null, 'quantity' => max(1, (int)($quantities[$i] ?? 1)), 'price' => round((float)str_replace(',', '.', (string)$price), 2)];
            }
        }
        return $rows;
    }

    /**
     * Replaces the tier prices of a product.
     *
     * @param int   $productId Id of the product
     * @param array<int, array{group: int|null, quantity: int, price: float}> $rows From posted()
     * @param float $taxFactor What turns a price without tax into the one that is typed in
     * @return void
     */
    public function save(int $productId, array $rows, float $taxFactor): void
    {
        $this->pdo->prepare('DELETE FROM product_tier_prices WHERE product_id = ?')->execute([$productId]);
        $stmt = $this->pdo->prepare('INSERT INTO product_tier_prices (product_id, customer_group_id, min_quantity, price) VALUES (?, ?, ?, ?)');
        foreach ($rows as $row) {
            $stmt->execute([$productId, $row['group'], $row['quantity'], round($row['price'] / $taxFactor, 4)]);
        }
    }

    /**
     * The customer groups for the form.
     *
     * @return array<int, string> Id => name
     */
    public function groups(): array
    {
        return $this->pdo->query('SELECT id, name FROM customer_groups ORDER BY name')->fetchAll(\PDO::FETCH_KEY_PAIR);
    }
}
