<?php

namespace ShopRex\Controllers\Storefront;

use ShopRex\Core\Shop;
use ShopRex\Core\Auth\CustomerAuth;
use ShopRex\Core\Container;
use ShopRex\Core\Controller;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Services\Companies;
use ShopRex\Services\AddressBook;
use ShopRex\Services\Mailer;
use ShopRex\Services\Newsletter;
use ShopRex\Services\RateLimiter;

/**
 * /account/profile: name, phone, password, email address and saved
 * addresses. Password and email changes ask for the current password, so an
 * open session alone isn't enough to take over an account; a new email
 * address counts only after the link sent to it was confirmed.
 */
final class ProfileController extends Controller
{
    /** @var \PDO */
    private readonly \PDO $pdo;
    /** @var AddressBook */
    private readonly AddressBook $addresses;
    /** @var RateLimiter */
    private readonly RateLimiter $rateLimiter;

    /**
     * Gets what the actions of this page work with: the database, saved addresses and the limit for
     * attempts. The container hands it out, so that everything in one request shares the same
     * objects.
     *
     * @param Request   $request   The request being answered
     * @param Container $container Hands out the services, see src/container.php
     */
    public function __construct(Request $request, Container $container)
    {
        parent::__construct($request, $container);
        $this->pdo = $container->make(\PDO::class);
        $this->addresses = $container->make(AddressBook::class);
        $this->rateLimiter = $container->make(RateLimiter::class);
    }

    /**
     * GET /account/profile. "a() ?? b()" reads: the answer of the login check if
     * it has one (a redirect), else the page.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function show(Request $request): Response
    {
        return $this->requireCustomerLogin() ?? $this->page([]);
    }

    /**
     * Saves name and phone number.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function save(Request $request): Response
    {
        if ($stop = $this->requireCustomerLogin() ?? $this->requireCsrf()) {
            return $stop;
        }
        $first = trim((string)$request->post('first_name', ''));
        $last = trim((string)$request->post('last_name', ''));
        $phone = trim((string)$request->post('phone', ''));
        if ($first === '' || $last === '') {
            return $this->page([__('validation.full_name_required')]);
        }
        if (mb_strlen($first) > 100 || mb_strlen($last) > 100 || mb_strlen($phone) > 40) {
            return $this->page([__('validation.input_too_long')]);
        }
        $this->pdo->prepare('UPDATE customers SET first_name = ?, last_name = ?, phone = ? WHERE id = ?')->execute([$first, $last, $phone ?: null, $this->customerId()]);
        return $this->done(__('profile.saved'));
    }

    /**
     * Saves the details of the customer's company. A new name or VAT ID has to be approved by the
     * shop.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function saveCompany(Request $request): Response
    {
        if ($stop = $this->requireCustomerLogin() ?? $this->requireCsrf()) {
            return $stop;
        }
        $companies = $this->container->make(Companies::class);
        if (!$companies->isEnabled()) {
            return $this->redirect('/account/profile');
        }
        [$values, $errors] = Companies::read($request->all());
        if ($errors) {
            return $this->page($errors);
        }
        return $this->done(__($companies->apply(CustomerAuth::current(), $values) ? 'company.pending' : 'profile.saved'));
    }

    /**
     * Changes the password, after checking the present one.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function password(Request $request): Response
    {
        if ($stop = $this->requireCustomerLogin() ?? $this->requireCsrf()) {
            return $stop;
        }
        // passwordError() checks the present password; after that come the rules for the new one.
        // The first problem counts.
        $new = (string)$request->post('new_password', '');
        $error = $this->passwordError($request) ?? match (true) {
            strlen($new) < 8 => __('validation.password_min_length'),
            $new !== (string)$request->post('new_password_confirm', '') => __('validation.passwords_mismatch'),
            default => null,
        };
        if ($error) {
            return $this->page([$error]);
        }
        // Only a fingerprint (hash) of the password is stored. A link for a forgotten password
        // stops working as well.
        $hash = password_hash($new, PASSWORD_DEFAULT);
        $this->pdo->prepare('UPDATE customers SET password_hash = ?, password_reset_token = NULL, password_reset_expires_at = NULL WHERE id = ?')->execute([$hash, $this->customerId()]);
        // Signs out every other session: they still carry the old password's fingerprint
        $id = $this->customerId();
        $request->session()->regenerate();
        CustomerAuth::login(['id' => $id, 'password_hash' => $hash]);
        return $this->done(__('profile.password_changed'));
    }

    /**
     * First step to a new email address: a link goes to the new address. Until it
     * is opened, the old one stays valid.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function requestEmail(Request $request): Response
    {
        if ($stop = $this->requireCustomerLogin() ?? $this->requireCsrf()) {
            return $stop;
        }
        $customer = CustomerAuth::current();
        // filter_var() returns the address, or false if it isn't one.
        $email = filter_var(trim((string)$request->post('email', '')), FILTER_VALIDATE_EMAIL);
        if (!$email || strlen($email) > 190) {
            return $this->page([__('validation.valid_email_required')]);
        }
        if ($error = $this->passwordError($request)) {
            return $this->page([$error]);
        }
        // It is the present address, so there is nothing to do.
        if (strcasecmp($email, $customer['email']) === 0) {
            return $this->redirect('/account/profile');
        }
        // Each request sends an email to an address somebody has typed in, so the number is
        // limited.
        $limit = $this->rateLimiter->identifierFor('email change ' . $customer['id']);
        if ($this->rateLimiter->tooManyAttempts($limit, 5, 60)) {
            return $this->page([__('auth.too_many_attempts')]);
        }
        $this->rateLimiter->recordFailedAttempt($limit);
        // Same answer if the address is taken, so nobody can probe for accounts
        if (!$this->emailTaken($email)) {
            // The link contains a random token; the database only gets its fingerprint. Somebody
            // who reads the database can't use it.
            $token = bin2hex(random_bytes(32));
            $this->pdo->prepare('UPDATE customers SET pending_email = ?, pending_email_token = ?, pending_email_expires_at = DATE_ADD(NOW(), INTERVAL 1 DAY) WHERE id = ?')
                ->execute([$email, hash('sha256', $token), $customer['id']]);
            Mailer::sendEmailChange($customer, $email, $token);
        }
        return $this->done(__('profile.email_sent', ['email' => $email]));
    }

    /**
     * The link only opens a page with a button, because mail scanners open links too.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function confirmEmail(Request $request): Response
    {
        $token = (string)$request->get('token', '');
        return $this->render('account/confirm_email', ['token' => $token, 'customer' => $this->byEmailToken($token), 'pageTitle' => __('profile.confirm_title')]);
    }

    /**
     * Second step: the link was opened and confirmed, so the new address takes effect.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function changeEmail(Request $request): Response
    {
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        $customer = $this->byEmailToken((string)$request->post('token', ''));
        if (!$customer || $this->emailTaken($customer['pending_email'])) {
            return $this->render('account/confirm_email', ['token' => '', 'customer' => null, 'pageTitle' => __('profile.confirm_title')]);
        }
        $this->pdo->prepare('UPDATE customers SET email = pending_email, pending_email = NULL, pending_email_token = NULL, pending_email_expires_at = NULL, password_reset_token = NULL WHERE id = ?')->execute([$customer['id']]);
        $this->container->make(Newsletter::class)->move($customer['email'], $customer['pending_email']);
        Mailer::sendEmailChanged($customer);
        $this->flash('success', __('profile.email_changed', ['email' => $customer['pending_email']]));
        return $this->redirect(CustomerAuth::check() ? '/account/profile' : '/login');
    }

    /**
     * The form for a new address, or for a saved one with ?id=5.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function address(Request $request): Response
    {
        if ($stop = $this->requireCustomerLogin()) {
            return $stop;
        }
        $id = (int)$request->get('id', 0);
        $address = $id ? $this->addresses->find($this->customerId(), $id) : null;
        if ($id && !$address) {
            return $this->redirect('/account/profile');
        }
        $customer = CustomerAuth::current();
        return $this->addressForm($id ?: null, $address ?? AddressBook::clean(['full_name' => $customer['first_name'] . ' ' . $customer['last_name']]) + ['is_default' => 0], []);
    }

    /**
     * Saves an address after checking that it belongs to this customer. Never
     * trust an id from a form: anyone can change it.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function saveAddress(Request $request): Response
    {
        if ($stop = $this->requireCustomerLogin() ?? $this->requireCsrf()) {
            return $stop;
        }
        $id = (int)$request->post('id', 0) ?: null;
        if ($id && !$this->addresses->find($this->customerId(), $id)) {
            return $this->redirect('/account/profile');
        }
        $address = AddressBook::clean($request->all());
        $default = (bool)$request->post('is_default');
        if ($errors = AddressBook::errors($address)) {
            return $this->addressForm($id, $address + ['is_default' => (int)$default], $errors);
        }
        $this->addresses->save($this->customerId(), $id, $address, $default);
        return $this->done(__('profile.address_saved'));
    }

    /**
     * Deletes a saved address.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function deleteAddress(Request $request): Response
    {
        if ($stop = $this->requireCustomerLogin() ?? $this->requireCsrf()) {
            return $stop;
        }
        $this->addresses->delete($this->customerId(), (int)$request->post('id', 0));
        return $this->done(__('profile.address_deleted'));
    }

    /**
     * The id of the signed-in customer.
     *
     * @return int
     */
    private function customerId(): int
    {
        return (int)CustomerAuth::current()['id'];
    }

    /**
     * Checks the current password; guessing it is limited like a login.
     *
     * @param Request $request The request being answered
     * @return string|null
     */
    private function passwordError(Request $request): ?string
    {
        $limit = $this->rateLimiter->identifierFor('profile ' . $this->customerId());
        if ($this->rateLimiter->tooManyAttempts($limit)) {
            return __('auth.too_many_attempts');
        }
        if (password_verify((string)$request->post('current_password', ''), CustomerAuth::current()['password_hash'])) {
            $this->rateLimiter->clearAttempts($limit);
            return null;
        }
        $this->rateLimiter->recordFailedAttempt($limit);
        return __('account.delete_wrong_password');
    }

    /**
     * Does another account already use this address?
     *
     * @param string $email Email address
     * @return bool
     */
    private function emailTaken(string $email): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM customers WHERE shop_id = ' . Shop::id() . ' AND email = ?');
        $stmt->execute([$email]);
        return (bool)$stmt->fetchColumn();
    }

    /**
     * The account a confirmation link belongs to. Only a hash of the token is
     * stored, like with passwords.
     *
     * @param string $token The one-time code from the link
     * @return array<string, mixed>|null
     */
    private function byEmailToken(string $token): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM customers WHERE shop_id = " . Shop::id() . " AND pending_email_token = ? AND pending_email_expires_at > NOW() AND status = 'active'");
        $stmt->execute([hash('sha256', $token)]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Reports success and goes back to the profile. The redirect after a POST
     * keeps a reload from sending the form again.
     *
     * @param string $message Text to show, already translated
     * @return Response
     */
    private function done(string $message): Response
    {
        $this->flash('success', $message);
        return $this->redirect('/account/profile');
    }

    /**
     * Shows the profile, with errors if there are any.
     *
     * @param string[] $errors Messages to show
     * @return Response
     */
    private function page(array $errors): Response
    {
        $newsletter = $this->container->make(Newsletter::class);
        return $this->render('account/profile', [
            'newsletterStatus' => $newsletter->isEnabled() ? $newsletter->status(CustomerAuth::current()['email']) : null,
            'customer' => CustomerAuth::current(), 'addresses' => $this->addresses->all($this->customerId()),
            'errors' => $errors, 'pageTitle' => __('profile.title'),
        ]);
    }

    /**
     * Shows the form of an address. compact('id', ...) builds an array from the
     * variables with these names.
     *
     * @param int|null              $id      Id of the address, null for a new one
     * @param array<string, mixed>  $address The address, by field
     * @param array<string, string> $errors  Messages to show
     * @return Response
     */
    private function addressForm(?int $id, array $address, array $errors): Response
    {
        return $this->render('account/address', compact('id', 'address', 'errors') + ['pageTitle' => __('profile.address')]);
    }
}
