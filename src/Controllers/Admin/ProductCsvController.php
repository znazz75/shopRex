<?php

namespace ShopRex\Controllers\Admin;

use ShopRex\Core\AdminController;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Services\ProductCsv;
use ShopRex\Support\Csv;
use ShopRex\Support\Upload;

/** Products as a CSV file: export, and import in two steps (upload and check, then confirm). */
final class ProductCsvController extends AdminController
{
    private const MAX_BYTES = 5_000_000;

    /**
     * Downloads all products as a CSV file, which any spreadsheet program can open.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function export(Request $request): Response
    {
        return Csv::download($this->container->make(ProductCsv::class)->export(), 'products');
    }

    /**
     * The page to upload a CSV file.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function form(Request $request): Response
    {
        return $this->page();
    }

    /**
     * First shows what the file would change, and only carries it out after a
     * second click. Meanwhile the file waits in the server's temporary folder, and
     * the session remembers where.
     *
     * @param Request $request The request being answered
     * @return Response
     * @throws \RuntimeException
     */
    public function import(Request $request): Response
    {
        // Stop if the form does not come from a page of this shop, see Core\Csrf.
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        $service = $this->container->make(ProductCsv::class);
        $session = $request->session();
        try {
            // Second click: the file was checked before and is waiting in a temporary folder.
            // pull() also removes it from the session, so that it is only imported once.
            if ($request->post('confirm')) {
                $file = (string)$session->pull('import_file', '');
                if ($file === '' || !is_file($file)) {
                    throw new \RuntimeException(__('admin.import.again'));
                }
                $content = (string)file_get_contents($file);
                unlink($file);
                $result = $service->import($content, $this->admin['id']);
                $this->flash('success', __('admin.import.done', ['new' => $result['new'], 'changed' => $result['changed']]));
                return $this->redirect('/admin/products');
            }
            // First click: take the uploaded file and keep it for the second one.
            $upload = $request->file('file');
            if (!$upload || $upload['error'] !== UPLOAD_ERR_OK || $upload['size'] > self::MAX_BYTES) {
                throw new \RuntimeException(__('admin.import.no_file'));
            }
            $file = (string)tempnam(sys_get_temp_dir(), 'shoprex');
            if (!Upload::move($upload['tmp_name'], $file)) {
                throw new \RuntimeException(__('admin.import.no_file'));
            }
            // Check it without changing anything. If it can't be read, it isn't needed any longer.
            try {
                $preview = $service->preview((string)file_get_contents($file));
            } catch (\Throwable $e) {
                unlink($file);
                throw $e;
            }
            // Delete a file from an earlier attempt that was never confirmed.
            if (is_file($old = (string)$session->get('import_file', ''))) {
                unlink($old);
            }
            $session->set('import_file', $file);
            return $this->page($preview);
        } catch (\RuntimeException $e) {
            // Problems with the file are explained on the page. Database errors are also
            // RuntimeExceptions, but not for reading, so they are passed on.
            if ($e instanceof \PDOException) {
                throw $e;
            }
            return $this->page(error: $e->getMessage());
        }
    }

    /**
     * Shows the upload form, with a preview or an error if there is one.
     *
     * @param array{rows: array<int, array<string, mixed>>, new: int, changed: int, same: int, errors: int}|null $preview
     *     Result of ProductCsv::preview(), null before a file was sent
     * @param string|null $error What went wrong, null if nothing did
     * @return Response
     */
    private function page(?array $preview = null, ?string $error = null): Response
    {
        return $this->render('products/import', ['preview' => $preview, 'error' => $error, 'columns' => array_keys(ProductCsv::COLUMNS), 'pageTitle' => __('admin.import.title')]);
    }
}
