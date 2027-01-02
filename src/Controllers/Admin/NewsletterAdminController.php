<?php

namespace ShopRex\Controllers\Admin;

use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Services\I18n;
use ShopRex\Services\Mailer;
use ShopRex\Services\Newsletter;

/** Admin -> Newsletter: write one, send it to yourself as a test, then to everybody. */
final class NewsletterAdminController extends AdminCrudController
{
    /**
     * Shows all newsletters and the form for one.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function index(Request $request): Response
    {
        return $this->page([], $this->newsletter()->get((int)$request->get('edit', 0)));
    }

    /**
     * Saves, tests, sends or deletes a newsletter, or takes somebody off the list.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function save(Request $request): Response
    {
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        $newsletter = $this->newsletter();
        // 1. The small forms
        if ($deleteId = (int)$request->post('delete_id', 0)) {
            $newsletter->delete($deleteId);
            $this->flash('success', __('admin.newsletter.deleted'));
            return $this->redirect('/admin/newsletter');
        }
        if ($request->post('remove_email') !== null) {
            $isRemoved = $newsletter->remove(mb_strtolower(trim((string)$request->post('remove_email'))));
            $this->flash($isRemoved ? 'success' : 'error', __($isRemoved ? 'admin.newsletter.removed' : 'admin.newsletter.not_on_list'));
            return $this->redirect('/admin/newsletter');
        }
        // 2. The newsletter itself is always saved first, whatever comes then.
        $id = (int)$request->post('id', 0) ?: null;
        $language = (string)$request->post('language', '');
        $values = [
            'subject' => trim((string)$request->post('subject', '')), 'content' => (string)$request->post('content', ''),
            'language' => array_key_exists($language, I18n::enabledLanguages()) ? $language : null,
        ];
        $errors = $this->outdated('newsletter', $id);
        if ($values['subject'] === '' || mb_strlen($values['subject']) > 200) {
            $errors['subject'] = __('admin.newsletter.subject_required');
        }
        if (trim(strip_tags($values['content'], '<img>')) === '') {
            $errors['contentField'] = __('admin.newsletter.content_required');
        }
        if ($id && !empty($newsletter->get($id)['sent_at'])) {
            $errors[] = __('admin.newsletter.sent_already');
        }
        if ($errors) {
            return $this->page($errors, $values + ['id' => $id]);
        }
        $id = $newsletter->save($id, $values);
        // 3. What the button says
        if ($request->post('action') === 'test') {
            // The command line has no address of its own and names one.
            $email = $this->admin['email'] ?: trim((string)$request->post('test_email', ''));
            $isSent = Mailer::sendNewsletter($email, $newsletter->get($id), I18n::current(), null);
            $this->flash($isSent ? 'success' : 'error', __($isSent ? 'admin.newsletter.test_sent' : 'admin.newsletter.test_failed', compact('email')));
        } elseif ($request->post('action') === 'send') {
            $count = $newsletter->send($id);
            $this->flash($count === null ? 'error' : 'success', $count === null ? __('admin.newsletter.sent_already') : __('admin.newsletter.queued', ['n' => $count]));
            return $this->redirect('/admin/newsletter');
        } else {
            $this->flash('success', __('admin.newsletter.saved'));
        }
        return $this->redirect("/admin/newsletter?edit=$id");
    }

    /**
     * The page itself.
     *
     * @param array<int|string, string> $errors Messages to show
     * @param array<string, mixed>|null $edit   Newsletter being written, null for a new one
     * @return Response
     */
    private function page(array $errors, ?array $edit): Response
    {
        return $this->render('newsletter/index', compact('errors', 'edit') + ['newsletters' => $this->newsletter()->all(), 'counts' => $this->newsletter()->counts(), 'languages' => I18n::enabledLanguages(), 'pageTitle' => __('admin.newsletter')]);
    }

    /**
     * The service behind this page.
     *
     * @return Newsletter
     */
    private function newsletter(): Newsletter
    {
        return $this->container->make(Newsletter::class);
    }
}
