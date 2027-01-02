<?php

namespace ShopRex\Controllers\Admin;

use ShopRex\Core\Auth\AdminAuth;
use ShopRex\Core\Container;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Services\ProductImages;

/**
 * Manages a single product's photo gallery: uploading new images, editing
 * their captions, choosing which one is "primary" (shown first/used as
 * the thumbnail), deleting them, and drag-to-reorder.  keeping them together
 * avoids duplicating the "does this product exist" / "does this image
 * belong to this product" guard logic.
 */
final class ProductImageController extends AdminCrudController
{
    /**
     * Shared PDO connection - product_images rows are read/written directly here.
     *
     * @var \PDO
     */
    private readonly \PDO $pdo;

    /**
     * Gets what the actions of this page work with: the database. The container hands it out, so
     * that everything in one request shares the same objects.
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
     * Shows the image-management screen for one product: its existing images in display order.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function index(Request $request): Response
    {
        $productId = (int)$request->routeParam('id', 0);
        $product = $this->fetchProduct($productId);
        if (!$product) {
            $this->flash('error', __('admin.product_edit.not_found'));
            return $this->redirect('/admin/products');
        }

        $errors = [];
        $stmt = $this->pdo->prepare('SELECT * FROM product_images WHERE product_id = ? ORDER BY sort_order');
        $stmt->execute([$productId]);
        $images = $stmt->fetchAll();

        $pageTitle = __('admin.product_images.title', ['name' => $product['name']]);
        return $this->render('products/images', compact('product', 'productId', 'images', 'errors', 'pageTitle'));
    }

    /**
     * Single form-post handler for every image action (upload/rename/set-primary/delete) on one
     * product - which branch runs depends on the submitted "action" field.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function action(Request $request): Response
    {
        // PHP throws the whole form away if its images exceed post_max_size, the CSRF token included.
        if (!$request->all() && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            $this->flash('error', __('admin.product_images.all_too_large', ['size' => formatFileSize(iniBytes('post_max_size'))]));
            return $this->redirect('/admin/products/' . (int)$request->routeParam('id', 0) . '/images');
        }
        // Blocks a forged image-management submission (CSRF) - relevant here
        // since "upload" writes a file to disk and "delete" removes one - see
        // Controller::requireCsrf().
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        $productId = (int)$request->routeParam('id', 0);
        $product = $this->fetchProduct($productId);
        if (!$product) {
            $this->flash('error', __('admin.product_edit.not_found'));
            return $this->redirect('/admin/products');
        }

        $errors = [];
        $action = (string)$request->post('action', '');

        if ($action === 'upload') {
            $files = ProductImages::uploads($request->file('images'));
            $errors = $files
                ? $this->container->make(ProductImages::class)->add($productId, $files, trim((string)$request->post('description', '')))
                : [__('admin.product_images.choose_file')];
            if ($added = count($files) - count($errors)) {
                $this->flash('success', __($added === 1 ? 'admin.product_images.flash_uploaded' : 'admin.product_images.flash_uploaded_many', ['n' => $added]));
            }
        } elseif ($action === 'update_description') {
            $imageId = (int)$request->post('image_id', 0);
            // AND product_id = ? scopes the update to an image that actually
            // belongs to this product - stops a crafted image_id from editing
            // (or, in the delete/set_primary branches below, deleting/promoting)
            // another product's image.
            $this->pdo->prepare('UPDATE product_images SET description = ? WHERE id = ? AND product_id = ?')
                ->execute([trim((string)$request->post('description', '')), $imageId, $productId]);
            $this->flash('success', __('admin.product_images.flash_description_updated'));
        } elseif ($action === 'set_primary') {
            $imageId = (int)$request->post('image_id', 0);
            // Two-step "only one primary image per product" swap: first clear
            // is_primary on every image for this product, then set it on just
            // the chosen one - simpler than a conditional UPDATE and the table
            // is small enough per product that this is cheap.
            $this->pdo->prepare('UPDATE product_images SET is_primary = 0 WHERE product_id = ?')->execute([$productId]);
            $this->pdo->prepare('UPDATE product_images SET is_primary = 1 WHERE id = ? AND product_id = ?')->execute([$imageId, $productId]);
            $this->flash('success', __('admin.product_images.flash_primary_updated'));
        } elseif ($action === 'delete') {
            $imageId = (int)$request->post('image_id', 0);
            $stmt = $this->pdo->prepare('SELECT * FROM product_images WHERE id = ? AND product_id = ?');
            $stmt->execute([$imageId, $productId]);
            $image = $stmt->fetch();
            if ($image) {
                ProductImages::remove($image['image_path'], $image['cropped_path']);
                $this->pdo->prepare('DELETE FROM product_images WHERE id = ?')->execute([$imageId]);
                // If the deleted image was the primary one, promote whichever
                // image is now first in sort order to primary - otherwise the
                // product would be left with no primary image at all.
                if ((int)$image['is_primary'] === 1) {
                    $next = $this->pdo->prepare('SELECT id FROM product_images WHERE product_id = ? ORDER BY sort_order LIMIT 1');
                    $next->execute([$productId]);
                    if ($nextId = $next->fetchColumn()) {
                        $this->pdo->prepare('UPDATE product_images SET is_primary = 1 WHERE id = ?')->execute([$nextId]);
                    }
                }
                $this->flash('success', __('admin.product_images.flash_deleted'));
            }
        }

        if (!$errors) {
            return $this->redirect('/admin/products/' . $productId . '/images');
        }

        // An error occurred (e.g. bad upload) - re-render the same page with the
        // current image list plus the error, instead of redirecting (which
        // would lose the error message).
        $stmt = $this->pdo->prepare('SELECT * FROM product_images WHERE product_id = ? ORDER BY sort_order');
        $stmt->execute([$productId]);
        $images = $stmt->fetchAll();
        $pageTitle = __('admin.product_images.title', ['name' => $product['name']]);
        return $this->render('products/images', compact('product', 'productId', 'images', 'errors', 'pageTitle'));
    }

    /**
     * AJAX endpoint - JSON 403 on failure, like MenuAdminController::reorder().
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function reorder(Request $request): Response
    {
        // This route isn't declared with ->capability() in the route table (it's
        // an AJAX endpoint called via JS drag-and-drop, not a normal page
        // navigation), so the login+capability checks that would normally
        // happen in the Router are done by hand here instead, returning JSON
        // rather than redirecting to the login page (a redirect would be
        // useless/confusing to an AJAX caller).
        if (!AdminAuth::current() || !AdminAuth::can('products')) {
            return Response::json(['success' => false, 'error' => 'Forbidden'], 403);
        }
        // Same CSRF check as everywhere else, just verified manually and
        // returning JSON instead of using Controller::requireCsrf() (which
        // returns an HTML error response, wrong content-type for an AJAX call).
        if (!$this->csrf->verify($request->post('csrf_token'))) {
            return Response::json(['success' => false, 'error' => 'Invalid CSRF token'], 403);
        }

        $productId = (int)$request->post('product_id', 0);
        // array_map('intval', ...) coerces every submitted id to a real integer
        // up front, so nothing but plain ints ever reaches the SQL below.
        $ids = array_map('intval', (array)$request->post('ids', []));

        if (!$productId || empty($ids)) {
            return Response::json(['success' => false, 'error' => 'Missing product_id or ids'], 400);
        }

        // $index (0, 1, 2, ...) becomes each image's new sort_order, in the
        // order the frontend submitted the ids (i.e. the order the admin
        // dragged them into) - AND product_id = ? again scopes each update to
        // this product only, so an id belonging to a different product can't
        // be reordered via this endpoint.
        $stmt = $this->pdo->prepare('UPDATE product_images SET sort_order = ? WHERE id = ? AND product_id = ?');
        foreach ($ids as $index => $id) {
            $stmt->execute([$index, $id, $productId]);
        }

        return Response::json(['success' => true]);
    }

    /**
     * Looks up one product by id, or null if it doesn't exist.
     *
     * @param int $id Id of the product
     * @return array<string, mixed>|null
     */
    private function fetchProduct(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM products WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }
}
