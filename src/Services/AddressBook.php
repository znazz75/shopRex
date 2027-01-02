<?php

namespace ShopRex\Services;

/** Delivery addresses a customer saved (customer_addresses). Exactly one of them is the default. */
final class AddressBook
{
    /** Field => longest value, as in the orders table. */
    public const FIELDS = ['full_name' => 150, 'address_line1' => 200, 'address_line2' => 200, 'postal_code' => 20, 'city' => 100, 'country' => 100];
    private const MAX_ADDRESSES = 20;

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
     * All saved addresses of a customer, the preferred one first.
     *
     * @param int $customerId Id of the customer
     * @return array<int, array<string, mixed>> The default address first.
     */
    public function all(int $customerId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM customer_addresses WHERE customer_id = ? ORDER BY is_default DESC, id');
        $stmt->execute([$customerId]);
        return $stmt->fetchAll();
    }

    /**
     * One address. The customer's id is part of the question, so nobody gets to see somebody else's.
     *
     * @param int $customerId Id of the customer
     * @param int $id         Id of the address
     * @return array<string, mixed>|null
     */
    public function find(int $customerId, int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM customer_addresses WHERE customer_id = ? AND id = ?');
        $stmt->execute([$customerId, $id]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Takes only the fields of an address from a form and removes spaces at both ends. Everything
     * else that was sent is dropped.
     *
     * @param array<string, mixed> $input The submitted form
     * @return array<string, string> Only the known fields, trimmed.
     */
    public static function clean(array $input): array
    {
        return array_map(fn ($field) => is_scalar($input[$field] ?? null) ? trim((string)$input[$field]) : '', array_combine(array_keys(self::FIELDS), array_keys(self::FIELDS)));
    }

    /**
     * Checks a cleaned address and returns the first problem, by field. Only the second address
     * line may be empty.
     *
     * @param array<string, string> $address The address, by field
     * @return array<string, string> Validation errors of a cleaned address, by field.
     */
    public static function errors(array $address): array
    {
        foreach (self::FIELDS as $field => $max) {
            if ($address[$field] === '' && $field !== 'address_line2') {
                return [$field => __('checkout.missing_address')];
            }
            if (mb_strlen($address[$field]) > $max) {
                return [$field => __('validation.input_too_long')];
            }
        }
        return [];
    }

    /**
     * Adds ($id = null) or changes an address. An identical address is not stored twice.
     *
     * @param int                   $customerId Id of the customer
     * @param int|null              $id         Id of the address, null for a new one
     * @param array<string, string> $address    The address, by field
     * @param bool                  $default    Whether it becomes the default address
     * @return void
     */
    public function save(int $customerId, ?int $id, array $address, bool $default): void
    {
        $existing = $this->all($customerId);
        // A new address that is the same as a saved one: use that one instead.
        if ($id === null) {
            foreach ($existing as $row) {
                if (self::clean($row) === $address) {
                    $id = (int)$row['id'];
                }
            }
            // Enough is enough: nobody needs more, but a script could fill the database.
            if ($id === null && count($existing) >= self::MAX_ADDRESSES) {
                return;
            }
        }
        $values = [...array_values($address), $customerId];
        if ($id === null) {
            $this->pdo->prepare('INSERT INTO customer_addresses (full_name, address_line1, address_line2, postal_code, city, country, customer_id) VALUES (?, ?, ?, ?, ?, ?, ?)')->execute($values);
            $id = (int)$this->pdo->lastInsertId();
        } else {
            // The customer's id is part of the condition, so nobody can change somebody else's
            // address.
            $this->pdo->prepare('UPDATE customer_addresses SET full_name = ?, address_line1 = ?, address_line2 = ?, postal_code = ?, city = ?, country = ? WHERE customer_id = ? AND id = ?')->execute([...$values, $id]);
        }
        // There is exactly one preferred address: "is_default = (id = ?)" sets it for this one and
        // removes it from all others.
        if ($default || !$existing) {
            $this->pdo->prepare('UPDATE customer_addresses SET is_default = (id = ?) WHERE customer_id = ?')->execute([$id, $customerId]);
        }
    }

    /**
     * Deletes an address. If it was the default one, the next one takes over.
     *
     * @param int $customerId Id of the customer
     * @param int $id         Id of the address
     * @return void
     */
    public function delete(int $customerId, int $id): void
    {
        $this->pdo->prepare('DELETE FROM customer_addresses WHERE customer_id = ? AND id = ?')->execute([$customerId, $id]);
        $left = $this->all($customerId);
        if ($left && !$left[0]['is_default']) {
            $this->pdo->prepare('UPDATE customer_addresses SET is_default = 1 WHERE id = ?')->execute([$left[0]['id']]);
        }
    }
}
