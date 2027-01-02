<?php

namespace ShopRex\Controllers\Admin;

use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Models\Product;
use ShopRex\Services\Downloads;

/** The files customers get when they buy a digital product. */
final class ProductFileController extends AdminCrudController
{
    /**
     * GET /admin/products/{id}/files
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function index(Request $request): Response
    {
        if (!$product = Product::find((int)$request->routeParam('id', 0))) {
            return $this->unknownProduct();
        }
        $downloads = $this->container->make(Downloads::class);
        return $this->render('products/files', [
            'product' => $product->toRow(), 'files' => $downloads->files($product->id), 'incoming' => $downloads->incoming(),
            'uploadLimit' => Downloads::uploadLimit(), 'pageTitle' => __('admin.product_files.title', ['name' => $product->name]),
        ]);
    }

    /**
     * POST /admin/products/{id}/files - action=upload (file_id: replace that one) or delete
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function action(Request $request): Response
    {
        $path = '/admin/products/' . (int)$request->routeParam('id', 0) . '/files';
        // PHP throws the whole form away if a file exceeds post_max_size, the CSRF token included.
        if (!$request->all() && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            $this->flash('error', __('admin.product_files.too_large', ['size' => formatFileSize(Downloads::uploadLimit())]));
            return $this->redirect($path);
        }
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        if (!$product = Product::find((int)$request->routeParam('id', 0))) {
            return $this->unknownProduct();
        }
        $downloads = $this->container->make(Downloads::class);
        $fileId = (int)$request->post('file_id', 0);
        // The file is either uploaded in the browser or chosen from the folder storage/incoming/,
        // for files that are too big for an upload.
        try {
            if ($request->post('action') === 'delete') {
                $downloads->delete($product->id, $fileId);
                $this->flash('success', __('admin.product_files.deleted'));
            } elseif ($request->post('action') === 'upload') {
                $incoming = (string)$request->post('incoming', '');
                $downloads->save($product->id, $incoming !== '' ? $incoming : ($request->file('file') ?? []), $fileId ?: null);
                $this->flash('success', __($fileId ? 'admin.product_files.replaced' : 'admin.product_files.added'));
            }
        } catch (\RuntimeException $e) {
            if (get_class($e) !== \RuntimeException::class) {
                throw $e; // a database error is not for reading
            }
            $this->flash('error', $e->getMessage());
        }
        return $this->redirect($path);
    }

    /**
     * The product was deleted meanwhile, or the address is wrong: back to the list.
     *
     * @return Response
     */
    private function unknownProduct(): Response
    {
        $this->flash('error', __('admin.product_edit.not_found'));
        return $this->redirect('/admin/products');
    }
}
