<?php

namespace ShopRex\Controllers\Storefront;

use ShopRex\Core\Auth\CustomerAuth;
use ShopRex\Core\Controller;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Services\I18n;
use ShopRex\Services\Newsletter;

/** Subscribing to the newsletter and leaving it. */
final class NewsletterController extends Controller
{
    /**
     * POST /newsletter: the form at the bottom of every page.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function subscribe(Request $request): Response
    {
        $newsletter = $this->container->make(Newsletter::class);
        if (!$newsletter->isEnabled()) {
            return $this->redirect('/');
        }
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        // People don't see the field "website", so only a program fills it in. It isn't told.
        $isProgram = trim((string)$request->post('website', '')) !== '';
        $email = mb_strtolower(trim((string)$request->post('email', '')));
        if (!$isProgram && (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190)) {
            return $this->page(null, __('validation.valid_email_required'));
        }
        if (!$isProgram && !$request->post('newsletter_consent')) {
            return $this->page(null, __('newsletter.consent_required'));
        }
        if (!$isProgram && !$this->request($email)) {
            return $this->page(null, __('auth.too_many_attempts'));
        }
        // The same answer for everybody: whether an address is on the list is private.
        return $this->page(null, '', __('newsletter.check_mail'));
    }

    /**
     * POST /account/newsletter: subscribing and leaving for somebody who is signed in.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function saveAccount(Request $request): Response
    {
        if ($stop = $this->requireCustomerLogin() ?? $this->requireCsrf()) {
            return $stop;
        }
        $newsletter = $this->container->make(Newsletter::class);
        $email = mb_strtolower(CustomerAuth::current()['email']);
        // Leaving always works, even if the newsletter has been switched off in the meantime.
        if ($request->post('action') === 'leave') {
            $newsletter->remove($email);
            $this->flash('success', __('newsletter.left'));
        } elseif (!$newsletter->isEnabled()) {
            return $this->redirect('/account/profile');
        } elseif (!$request->post('newsletter_consent')) {
            $this->flash('error', __('newsletter.consent_required'));
        } elseif (!$this->request($email)) {
            $this->flash('error', __('auth.too_many_attempts'));
        } else {
            $this->flash('success', __('newsletter.check_mail'));
        }
        return $this->redirect('/account/profile');
    }

    /**
     * Sends the email for confirming an address. It goes to any address that is entered, so nobody
     * may cause many of them.
     *
     * @param string $email Email address, checked
     * @return bool False if there were too many
     */
    private function request(string $email): bool
    {
        $limiter = $this->container->make('RateLimiter.contact');
        $address = $limiter->addressIdentifier('newsletter');
        $account = $limiter->identifierFor("newsletter:$email");
        if ($limiter->tooManyAttempts($account, 3, 60) || $limiter->tooManyAttempts($address, 10, 60)) {
            return false;
        }
        $limiter->recordFailedAttempt($account);
        $limiter->recordFailedAttempt($address);
        $this->container->make(Newsletter::class)->subscribe($email, I18n::current());
        return true;
    }

    /**
     * GET /newsletter/{token}: where the links in the emails lead. It only shows a button, because
     * some mail programs open every link by themselves to check it.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function show(Request $request): Response
    {
        $newsletter = $this->container->make(Newsletter::class);
        $subscriber = $newsletter->find((string)$request->routeParam('token', ''));
        if ($subscriber && $subscriber['confirmed_at'] === null && !$newsletter->isEnabled()) {
            return $this->page(null, __('newsletter.switched_off'));
        }
        return $this->page($subscriber, $subscriber ? '' : __('newsletter.unknown'));
    }

    /**
     * POST /newsletter/{token}: confirms, or leaves. There is no CSRF check, because mail programs
     * send this form themselves when somebody presses their "unsubscribe" button; who knows the
     * code in the address may do it.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function answer(Request $request): Response
    {
        $newsletter = $this->container->make(Newsletter::class);
        $subscriber = $newsletter->find((string)$request->routeParam('token', ''));
        if (!$subscriber) { // has left already
            return $this->page(null, '', __('newsletter.left'));
        }
        if ($request->post('action') === 'confirm') {
            if (!$newsletter->isEnabled()) {
                return $this->page(null, __('newsletter.switched_off'));
            }
            $newsletter->confirm((int)$subscriber['id']);
            return $this->page(null, '', __('newsletter.confirmed'));
        }
        $newsletter->remove($subscriber['email']);
        return $this->page(null, '', __('newsletter.left'));
    }

    /**
     * The page for all of it.
     *
     * @param array<string, mixed>|null $subscriber Row from the newsletter_subscribers table, null for none
     * @param string                    $error      What is wrong, empty if nothing is
     * @param string                    $message    What has been done, empty for nothing
     * @return Response
     */
    private function page(?array $subscriber, string $error, string $message = ''): Response
    {
        return $this->render('newsletter/show', compact('subscriber', 'error', 'message') + ['pageTitle' => __('newsletter.title'), 'noIndex' => true]);
    }
}
