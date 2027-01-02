<?php

namespace ShopRex\Controllers\Admin;

use ShopRex\Core\Auth\AdminShops;
use ShopRex\Core\AdminController;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Services\Reviews;

/** Admin -> Reviews: approve, reject or delete what customers wrote. The text itself is never changed. */
final class ReviewAdminController extends AdminController
{
    private const STATUSES = ['pending', 'approved', 'rejected'];

    /**
     * Lists the reviews. Those waiting for a decision come first: a comparison in
     * ORDER BY counts as 1 (true) or 0.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function index(Request $request): Response
    {
        $status = (string)$request->get('status', '');
        $status = in_array($status, self::STATUSES, true) ? $status : '';
        $stmt = $this->container->make(\PDO::class)->prepare('SELECT r.*, p.name AS product_name, p.slug FROM product_reviews r JOIN products p ON p.id = r.product_id'
            . ' WHERE ' . AdminShops::sql('r.shop_id') . ($status !== '' ? ' AND r.status = ?' : '') . " ORDER BY r.status = 'pending' DESC, r.created_at DESC, r.id DESC LIMIT 500");
        $stmt->execute($status !== '' ? [$status] : []);
        return $this->render('reviews/index', ['reviews' => $stmt->fetchAll(), 'statuses' => self::STATUSES, 'statusFilter' => $status, 'enabled' => $this->container->make(Reviews::class)->enabled(), 'pageTitle' => __('admin.reviews')]);
    }

    /**
     * Publishes, rejects or deletes a review.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function decide(Request $request): Response
    {
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        $decision = (string)$request->post('decision', '');
        $known = in_array($decision, ['approved', 'rejected', 'delete'], true)
            && $this->container->make(Reviews::class)->decide((int)$request->routeParam('id', 0), $decision === 'delete' ? null : $decision);
        $this->flash($known ? 'success' : 'error', __($known ? 'admin.reviews.done' : 'admin.reviews.not_found'));
        return $this->redirect('/admin/reviews');
    }
}
