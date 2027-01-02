<?php

namespace ShopRex\Controllers\Admin;

use ShopRex\Core\Shop;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Services\Coupons;
use ShopRex\Support\Csv;

/** Admin -> Coupons: list and form on one page. */
final class CouponAdminController extends AdminCrudController
{
    /**
     * Lists the coupons; ?edit=5 puts number 5 into the form.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function index(Request $request): Response
    {
        $edit = null;
        if ($id = (int)$request->get('edit', 0)) {
            $stmt = $this->pdo()->prepare('SELECT * FROM coupons WHERE id = ? AND shop_id = ' . Shop::id());
            $stmt->execute([$id]);
            if (!$edit = $stmt->fetch()) {
                $this->flash('error', __('admin.coupons.not_found'));
                return $this->redirect('/admin/coupons');
            }
        }
        return $this->page([], $edit);
    }

    /**
     * Creates, changes or deletes a coupon, depending on which field the button sent along.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function save(Request $request): Response
    {
        // Stop if the form does not come from a page of this shop, see Core\Csrf.
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        $pdo = $this->pdo();
        // The delete button sends the id of its row.
        if ($request->post('delete_id') !== null) {
            $pdo->prepare('DELETE FROM coupons WHERE id = ? AND shop_id = ' . Shop::id())->execute([(int)$request->post('delete_id')]);
            $this->flash('success', __('admin.coupons.deleted'));
            return $this->redirect('/admin/coupons');
        }
        // Collect the fields as they will be stored. An empty field means "no limit" and becomes
        // NULL.
        $id = (int)$request->post('id', 0);
        $type = (string)$request->post('type', '');
        $text = fn (string $field) => trim((string)$request->post($field, ''));
        $row = [
            'code' => Coupons::clean($text('code')), 'type' => $type, 'value' => $type === 'shipping' ? 0.0 : Csv::number($text('value')),
            'min_order_value' => $text('min_order_value') === '' ? null : Csv::number($text('min_order_value')),
            'starts_at' => $text('starts_at') ?: null, 'ends_at' => $text('ends_at') ?: null,
            'max_uses' => $text('max_uses') === '' ? null : (int)$text('max_uses'),
            'once_per_customer' => $request->post('once_per_customer') ? 1 : 0, 'is_active' => $request->post('is_active') ? 1 : 0,
        ];
        // Check them one by one. The key is the field's name, so that the message appears next to
        // it.
        $errors = [];
        if (!preg_match('/^[\p{L}\p{N}_-]{3,40}$/u', $row['code'])) {
            $errors['code'] = __('admin.coupons.bad_code');
        }
        // A percentage ends at 100; free shipping needs no value.
        if (!in_array($type, Coupons::TYPES, true) || ($type !== 'shipping' && ($row['value'] === null || $row['value'] <= 0 || $row['value'] > ($type === 'percent' ? 100 : 99999999)))) {
            $errors['value'] = __('admin.coupons.bad_value');
        }
        if (($text('min_order_value') !== '' && ($row['min_order_value'] === null || $row['min_order_value'] < 0 || $row['min_order_value'] > 99999999)) || ($row['max_uses'] !== null && ($row['max_uses'] < 1 || $row['max_uses'] > 4000000000))) {
            $errors['min_order_value'] = __('admin.coupons.bad_limits');
        }
        // The text has to be a date that exists. PHP would turn "2027-02-31" into March 3, so
        // compare the result with what was typed.
        $isDate = fn (?string $d) => $d === null || (($parsed = \DateTime::createFromFormat('!Y-m-d', $d)) && $parsed->format('Y-m-d') === $d);
        if (!$isDate($row['starts_at']) || !$isDate($row['ends_at']) || ($row['starts_at'] && $row['ends_at'] && $row['ends_at'] < $row['starts_at'])) {
            $errors['starts_at'] = __('admin.coupons.bad_dates');
        }
        // Has somebody else saved the same coupon since this page was opened?
        $errors = [...$errors, ...$this->outdated('coupon', $id)];
        // Two coupons can't have the same code.
        if (!$errors) {
            $double = $pdo->prepare('SELECT 1 FROM coupons WHERE code = ? AND id <> ? AND shop_id = ' . Shop::id());
            $double->execute([$row['code'], $id]);
            if ($double->fetchColumn()) {
                $errors['code'] = __('admin.coupons.double');
            }
        }
        // Show the form again, with the numbers as they were typed.
        if ($errors) {
            return $this->page($errors, ['id' => $id ?: null, 'value' => $text('value'), 'min_order_value' => $text('min_order_value')] + $row);
        }
        // The column names are the keys of $row above, never anything from the form.
        if ($id) {
            $pdo->prepare('UPDATE coupons SET ' . implode(', ', array_map(fn ($c) => "$c = ?", array_keys($row))) . ' WHERE id = ? AND shop_id = ' . Shop::id())->execute([...array_values($row), $id]);
        } else {
            $pdo->prepare('INSERT INTO coupons (' . implode(', ', array_keys($row)) . ', shop_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([...array_values($row), Shop::id()]);
        }
        $this->flash('success', __('admin.coupons.saved'));
        return $this->redirect('/admin/coupons');
    }

    /**
     * Shows list and form. After an error $edit holds what was entered, so nothing has to be typed again.
     *
     * @param array<int|string, string> $errors Messages to show
     * @param array<string, mixed>|null $edit   Values for the form, null for an empty one
     * @return Response
     */
    private function page(array $errors, ?array $edit): Response
    {
        $coupons = $this->pdo()->query("SELECT c.*, (SELECT COUNT(*) FROM orders o WHERE o.coupon_code = c.code AND o.shop_id = c.shop_id AND o.status <> 'cancelled' AND o.is_test_order = 0) AS uses FROM coupons c WHERE c.shop_id = " . Shop::id() . " ORDER BY c.is_active DESC, c.id DESC")->fetchAll();
        return $this->render('coupons/index', ['errors' => $errors, 'edit' => $edit, 'coupons' => $coupons, 'pageTitle' => __('admin.coupons')]);
    }

    /**
     * The database connection.
     *
     * @return \PDO
     */
    private function pdo(): \PDO
    {
        return $this->container->make(\PDO::class);
    }
}
