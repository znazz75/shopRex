<?php

namespace ShopRex\Controllers\Admin;

use ShopRex\Core\Auth\AdminShops;
use ShopRex\Core\Container;
use ShopRex\Core\Request;
use ShopRex\Core\Response;

/**
 * Admin -> Customer Groups: what the customers in a group get, such as a
 * discount or prices without tax. Which group a customer is in is set with the
 * customer, and tier prices for a group with the product.
 */
final class CustomerGroupAdminController extends AdminCrudController
{
    /** @var \PDO */
    private readonly \PDO $pdo;

    /**
     * Gets what the actions of this page work with. The container hands it out, so that everything
     * in one request shares the same objects.
     *
     * @param Request   $request   The request being answered
     * @param Container $container Hands out the services, see src/container.php
     */
    public function __construct(Request $request, Container $container)
    {
        parent::__construct($request, $container);
        $this->pdo = $container->make(\PDO::class);
    }

    /**
     * Shows the groups, and the form for a new one or the one being edited.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function index(Request $request): Response
    {
        $stmt = $this->pdo->prepare('SELECT * FROM customer_groups WHERE id = ?');
        $stmt->execute([(int)$request->get('edit', 0)]);
        return $this->page([], $stmt->fetch() ?: null);
    }

    /**
     * Saves or deletes a group.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function save(Request $request): Response
    {
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        // The prices of a group apply in every shop.
        if (!AdminShops::seesAll()) {
            $this->flash('error', __('admin.shops.needs_all'));
            return $this->redirect('/admin/customer-groups');
        }
        if ($deleteId = (int)$request->post('delete_id', 0)) {
            // Its customers stay, without a group; its tier prices go with it (foreign keys).
            $this->pdo->prepare('DELETE FROM customer_groups WHERE id = ?')->execute([$deleteId]);
            $this->flash('success', __('admin.customer_groups.deleted'));
            return $this->redirect('/admin/customer-groups');
        }
        // 1. Read and check the form.
        $id = (int)$request->post('id', 0) ?: null;
        $number = fn (string $field): string => str_replace(',', '.', trim((string)$request->post($field, '')));
        $values = [
            'name' => trim((string)$request->post('name', '')), 'discount_percent' => $number('discount_percent') ?: '0', 'shows_net' => $request->post('shows_net') ? 1 : 0,
            'min_order_value' => $number('min_order_value') === '' ? null : $number('min_order_value'),
        ];
        $errors = $this->outdated('customer_group', $id);
        if ($values['name'] === '' || mb_strlen($values['name']) > 100) {
            $errors['name'] = __('admin.customer_groups.name_required');
        }
        if (!is_numeric($values['discount_percent']) || $values['discount_percent'] < 0 || $values['discount_percent'] > 100) {
            $errors['discount_percent'] = __('admin.customer_groups.discount_range');
        }
        if ($values['min_order_value'] !== null && (!is_numeric($values['min_order_value']) || $values['min_order_value'] < 0)) {
            $errors['min_order_value'] = __('admin.customer_groups.min_order_invalid');
        }
        // 2. Save it. Two groups can't have the same name.
        if (!$errors) {
            try {
                $sql = $id ? 'UPDATE customer_groups SET name = ?, discount_percent = ?, shows_net = ?, min_order_value = ? WHERE id = ?' : 'INSERT INTO customer_groups (name, discount_percent, shows_net, min_order_value) VALUES (?, ?, ?, ?)';
                $this->pdo->prepare($sql)->execute([...array_values($values), ...($id ? [$id] : [])]);
                $this->flash('success', __('admin.customer_groups.saved'));
                return $this->redirect('/admin/customer-groups');
            } catch (\PDOException $e) {
                if (($e->errorInfo[1] ?? 0) !== 1062) {
                    throw $e;
                }
                $errors['name'] = __('admin.customer_groups.name_taken');
            }
        }
        return $this->page($errors, $values + ['id' => $id]);
    }

    /**
     * The page itself.
     *
     * @param array<int|string, string> $errors Messages to show
     * @param array<string, mixed>|null $edit   Group being changed, null for a new one
     * @return Response
     */
    private function page(array $errors, ?array $edit): Response
    {
        $groups = $this->pdo->query('SELECT g.*, (SELECT COUNT(*) FROM customers WHERE customer_group_id = g.id) AS customers FROM customer_groups g ORDER BY g.name')->fetchAll();
        return $this->render('customer-groups/index', compact('errors', 'edit', 'groups') + ['pageTitle' => __('admin.customer_groups')]);
    }
}
