<?php

namespace ShopRex\Controllers\Admin;

use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Services\ErrorReport;
use ShopRex\Support\ErrorLog;

/** Admin -> Error Log: a report to read, download and send to whoever repairs the shop. Super Admin only. */
final class ErrorLogAdminController extends AdminCrudController
{
    /**
     * Shows the report.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function index(Request $request): Response
    {
        ErrorLog::purge();
        return $this->render('error_log/index', [
            'report' => $this->container->make(ErrorReport::class)->text(), 'groups' => ErrorLog::groups(),
            'isWritable' => ErrorLog::isWritable(), 'fileName' => self::fileName(), 'pageTitle' => __('admin.error_log'),
        ]);
    }

    /**
     * Sends the report as a text file, exactly as the page shows it.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function download(Request $request): Response
    {
        return Response::html($this->container->make(ErrorReport::class)->text())
            ->withHeader('Content-Type', 'text/plain; charset=utf-8')
            ->withHeader('Content-Disposition', 'attachment; filename="' . self::fileName() . '"');
    }

    /**
     * Empties the log, e.g. after the errors were repaired.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function clear(Request $request): Response
    {
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        ErrorLog::clear();
        $this->flash('success', __('admin.error_log.cleared'));
        return $this->redirect('/admin/error-log');
    }

    /**
     * Name of the downloaded file.
     *
     * @return string
     */
    private static function fileName(): string
    {
        return 'shoprex-errors-' . date('Y-m-d') . '.txt';
    }
}
