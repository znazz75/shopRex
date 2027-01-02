<?php

namespace ShopRex\Controllers\Admin;

use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Services\MailQueue;
use ShopRex\Services\Terms;

/**
 * Admin -> Pages -> versions of the terms: what customers agreed to at a given
 * time. Also the button that sends the next emails from the queue.
 */
final class TermsAdminController extends AdminCrudController
{
    /**
     * Lists all versions and shows the text of one of them.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function index(Request $request): Response
    {
        $terms = $this->container->make(Terms::class);
        $shown = $request->get('version') ? $terms->version((int)$request->get('version')) : null;
        return $this->render('pages/terms', ['versions' => $terms->versions(), 'shown' => $shown, 'pageTitle' => __('admin.terms.versions')]);
    }

    /**
     * Sends the next portion of waiting emails, for shops without a cron job.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function sendMails(Request $request): Response
    {
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        $result = $this->container->make(MailQueue::class)->run(seconds: 20);
        $this->flash($result['failed'] ? 'error' : 'success', __('admin.mail_queue.result', $result));
        return $this->redirect('/admin');
    }
}
