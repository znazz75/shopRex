<?php

namespace ShopRex\Controllers\Storefront;

use ShopRex\Core\Auth\CustomerAuth;
use ShopRex\Core\Container;
use ShopRex\Core\Controller;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Models\ContactMessage;
use ShopRex\Services\I18n;
use ShopRex\Services\Mailer;
use ShopRex\Services\RateLimiter;

/**
 * Powers the storefront "Contact us" form - a customer or anonymous
 * visitor can send a message to the shop, optionally referencing an order.
 * Honeypot field + Services\RateLimiter (5/60min, IP+email
 * keyed, same pattern as login) + CSRF - no external spam service, matching
 * the project's zero-dependency posture.
 */
final class ContactController extends Controller
{
    /** @var \PDO */
    private readonly \PDO $pdo; // Raw DB handle, passed through to ContactMessage::submit() for the insert.
    /** @var RateLimiter */
    private readonly RateLimiter $rateLimiter; // A dedicated instance (see the 'RateLimiter.contact' binding below) so contact-form throttling is tracked separately from login throttling.

    /**
     * Gets what the actions of this page work with: the database and the limit for attempts. The
     * container hands it out, so that everything in one request shares the same objects.
     *
     * @param Request   $request   The request being answered
     * @param Container $container Hands out the services, see src/container.php
     */
    public function __construct(Request $request, Container $container)
    {
        parent::__construct($request, $container);
        $this->pdo = $container->make(\PDO::class);
        // 'RateLimiter.contact' is a second, separately-configured
        // RateLimiter instance (bound in src/container.php) so contact-form
        // spam attempts don't share a bucket/table with login throttling.
        $this->rateLimiter = $container->make('RateLimiter.contact');
    }

    /**
     * Shows the empty contact form, pre-filling name/email for a logged-in customer as a convenience.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function show(Request $request): Response
    {
        $customer = CustomerAuth::current();
        return $this->render('contact/show', [
            'errors' => [], 'sent' => $request->get('sent') === '1',
            'name' => trim(($customer['first_name'] ?? '') . ' ' . ($customer['last_name'] ?? '')),
            'email' => $customer['email'] ?? '', 'orderNumber' => '', 'subject' => '', 'message' => '',
            'pageTitle' => __('contact.title'),
        ]);
    }

    /**
     * Validates and stores a submitted contact message, then emails both
     * the shop (notification) and the sender (confirmation). Several
     * layers guard against abuse before anything is stored - honeypot,
     * rate limiting, then normal field validation - see the inline
     * comments below for why each exists.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function submit(Request $request): Response
    {
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }

        $customer = CustomerAuth::current();

        // Honeypot - a real visitor never fills in a field hidden with CSS,
        // a bot filling every field blind does. Silently pretend success
        // rather than telling an attacker what tripped.
        if (trim((string)$request->post('website', '')) !== '') {
            return $this->redirect('/contact?sent=1');
        }

        $name = trim((string)$request->post('name', ''));
        // filter_var(...,FILTER_VALIDATE_EMAIL) returns the email string if
        // valid, or false if not - so $email doubles as both the
        // sanitized value and a validity check below.
        $email = filter_var($request->post('email', ''), FILTER_VALIDATE_EMAIL);
        $subject = trim((string)$request->post('subject', ''));
        $message = trim((string)$request->post('message', ''));
        $orderNumber = trim((string)$request->post('order_number', ''));

        $errors = [];
        if ($name === '') {
            $errors['name'] = __('validation.full_name_required');
        }
        if (!$email) {
            $errors['email'] = __('validation.valid_email_required');
        }
        if ($message === '') {
            $errors['message'] = __('contact.message_required');
        }

        // Only check the rate limit once the basic fields are valid - no
        // point burning an attempt against the limiter for a submission
        // that would be rejected anyway.
        if (mb_strlen($name) > 150 || mb_strlen($subject) > 200 || mb_strlen($orderNumber) > 32 || mb_strlen($message) > 10000 || ($email && strlen($email) > 190)) {
            $errors[] = __('validation.input_too_long');
        }
        // The confirmation goes to whatever address was typed in, so the
        // sender's own address is limited too - not only sender + email.
        $addressId = $this->rateLimiter->addressIdentifier('contact');
        if (!$errors) {
            $rateLimitId = $this->rateLimiter->identifierFor($email);
            if ($this->rateLimiter->tooManyAttempts($rateLimitId, 5, 60) || $this->rateLimiter->tooManyAttempts($addressId, 10, 60)) {
                $errors[] = __('auth.too_many_attempts');
            }
        }

        if ($errors) {
            return $this->render('contact/show', [
                'errors' => $errors, 'sent' => false, 'name' => $name, 'email' => (string)$request->post('email', ''),
                'orderNumber' => $orderNumber, 'subject' => $subject, 'message' => $message,
                'pageTitle' => __('contact.title'),
            ]);
        }

        // Record this as a "used attempt" toward the 5-per-60-minutes cap,
        // named recordFailedAttempt() because it's the same RateLimiter
        // class login throttling uses (there, every login try - success or
        // not - counts toward the limit; here, every genuine submission does).
        $this->rateLimiter->recordFailedAttempt($this->rateLimiter->identifierFor($email));
        $this->rateLimiter->recordFailedAttempt($addressId);

        $contactMessage = ContactMessage::submit([
            'name' => $name, 'email' => $email, 'subject' => $subject, 'message' => $message,
            'order_number' => $orderNumber, 'customer_id' => $customer['id'] ?? null, 'ip_address' => $request->ip(),
        ], $this->pdo);

        $lang = I18n::current();

        // Two separate emails: one alerting the shop to the new message,
        // one confirming receipt to the person who sent it. e()/nl2br(e())
        // escape the user-supplied text before it's embedded in HTML email,
        // preventing it from injecting markup into the email template.
        Mailer::notifyShop('contact_form_notify_shop', [
            'name' => e($name), 'email' => e($email), 'subject' => e($subject ?: '–'), 'message' => nl2br(e($message)),
        ], $email);

        $confirmation = Mailer::render('contact_form_confirmation', $lang, ['name' => e($name)]);
        Mailer::send($email, $confirmation['subject'], $confirmation['html'], 'contact_form_confirmation');

        return $this->redirect('/contact?sent=1');
    }
}
