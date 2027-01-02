<?php

namespace ShopRex\Controllers\Storefront;

use ShopRex\Core\Shop;
use ShopRex\Core\Auth\CustomerAuth;
use ShopRex\Core\Auth\Password;
use ShopRex\Core\Container;
use ShopRex\Core\Controller;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Services\Companies;
use ShopRex\Services\I18n;
use ShopRex\Services\Mailer;
use ShopRex\Services\Newsletter;
use ShopRex\Services\NumberSequenceService;
use ShopRex\Services\RateLimiter;
use ShopRex\Services\Terms;

/**
 * Everything a storefront visitor needs to manage their own customer
 * account credentials: sign in, register, sign out, and the forgot/reset
 * password flow. Kept as one controller (rather than splitting login vs.
 * registration vs. password reset into separate classes) because they're
 * all small, closely related "authentication" actions sharing the same
 * rate-limiter and CSRF/session patterns.  
 */
final class AuthController extends Controller
{
    /** @var \PDO */
    private readonly \PDO $pdo; // Raw DB handle for the hand-written customer lookup/update queries below.
    /** @var RateLimiter */
    private readonly RateLimiter $rateLimiter; // Throttles login attempts and password-reset requests per email/IP to slow down brute-force guessing (docs/SECURITY_AUDIT.md finding #5).
    /** @var NumberSequenceService */
    private readonly NumberSequenceService $sequences; // Issues this new customer's customer_number (Admin -> Numbering) at registration.

    /**
     * Gets what the actions of this page work with: the database, the limit for attempts and the
     * number ranges. The container hands it out, so that everything in one request shares the same
     * objects.
     *
     * @param Request   $request   The request being answered
     * @param Container $container Hands out the services, see src/container.php
     */
    public function __construct(Request $request, Container $container)
    {
        parent::__construct($request, $container);
        $this->pdo = $container->make(\PDO::class);
        $this->rateLimiter = $container->make(RateLimiter::class);
        $this->sequences = $container->make(NumberSequenceService::class);
    }

    /**
     * Shows the login form - redirects away if the visitor is already signed in, since there's nothing to log in to.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function showLogin(Request $request): Response
    {
        if (CustomerAuth::check()) {
            return $this->redirect('/account');
        }
        return $this->render('auth/login', ['error' => null, 'pageTitle' => __('auth.sign_in')]);
    }

    /**
     * Verifies the submitted email/password against the customers table
     * and establishes a session on success. Rate-limited per email to
     * blunt brute-force password guessing, and takes the usual
     * session-fixation defenses (regenerating the session id and rotating
     * the CSRF token) right at the moment of privilege escalation - see
     * claude_architecture.md's "Security posture" section.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function login(Request $request): Response
    {
        if (CustomerAuth::check()) {
            return $this->redirect('/account');
        }
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }

        $email = trim((string)$request->post('email', ''));
        $password = (string)$request->post('password', '');
        $rateLimitId = $this->rateLimiter->identifierFor(Shop::id() . ' ' . $email);

        $error = null;
        $addressId = $this->rateLimiter->addressIdentifier('login');
        if ($this->rateLimiter->tooManyAttempts($rateLimitId) || $this->rateLimiter->tooManyAttempts($addressId, 30)) {
            $error = __('auth.too_many_attempts');
        } else {
            // status = 'active' excludes disabled/deleted accounts from
            // logging in at all, even with the correct password.
            $stmt = $this->pdo->prepare("SELECT * FROM customers WHERE shop_id = " . Shop::id() . " AND email = ? AND status = 'active'");
            $stmt->execute([$email]);
            $customer = $stmt->fetch();

            // password_verify() does the bcrypt comparison. It is slow on
            // purpose, so it also runs (against a hash no password matches)
            // when there is no such customer - otherwise the response time
            // would tell which email addresses have an account.
            if (Password::verify($password, $customer['password_hash'] ?? null)) {
                $this->rateLimiter->clearAttempts($rateLimitId);
                // Session-fixation defense: issue a brand new session id and
                // CSRF token at the moment of login, so a session id an
                // attacker may have fixed/known before authentication is
                // never valid afterward.
                $this->request->session()->regenerate();
                $this->csrf->rotate();
                $customer['password_hash'] = Password::upgrade($this->pdo, 'customers', $customer, $password);
                CustomerAuth::login($customer);
                // deletion_warning_sent_at = NULL cancels any pending GDPR
                // inactivity-deletion warning now that the customer has
                // proven the account is still in use.
                $this->pdo->prepare('UPDATE customers SET last_login_at = NOW(), deletion_warning_sent_at = NULL WHERE id = ?')->execute([$customer['id']]);
                return $this->redirect('/account');
            }
            $this->rateLimiter->recordFailedAttempt($rateLimitId);
            $this->rateLimiter->recordFailedAttempt($addressId);
            $error = __('auth.invalid_credentials');
        }

        return $this->render('auth/login', ['error' => $error, 'pageTitle' => __('auth.sign_in')]);
    }

    /**
     * Shows the registration form - redirects away if the visitor is already signed in.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function showRegister(Request $request): Response
    {
        if (CustomerAuth::check()) {
            return $this->redirect('/account');
        }
        return $this->registerPage([], []);
    }

    /**
     * The registration form, empty or with what was entered before.
     *
     * @param array<string, string> $errors Messages by field
     * @param array<string, string> $old    What was entered before, by field
     * @return Response
     */
    private function registerPage(array $errors, array $old): Response
    {
        return $this->render('auth/register', ['errors' => $errors, 'old' => $old, 'newsletterEnabled' => $this->container->make(Newsletter::class)->isEnabled(), 'termsRequired' => $this->container->make(Terms::class)->isRequired(), 'companiesEnabled' => $this->container->make(Companies::class)->isEnabled(), 'pageTitle' => __('nav.create_account')]);
    }

    /**
     * Validates and creates a new customer account, then immediately logs them in (same
     * session-fixation defenses as login()) and sends a welcome email.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function register(Request $request): Response
    {
        if (CustomerAuth::check()) {
            return $this->redirect('/account');
        }
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }

        $firstName = trim((string)$request->post('first_name', ''));
        $lastName = trim((string)$request->post('last_name', ''));
        $email = filter_var($request->post('email', ''), FILTER_VALIDATE_EMAIL);
        $password = (string)$request->post('password', '');

        $old = ['first_name' => $firstName, 'last_name' => $lastName, 'email' => (string)$request->post('email', '')]; // to show them again after an error
        $errors = [];
        if (!$firstName || !$lastName) {
            $errors[$firstName ? 'last_name' : 'first_name'] = __('validation.full_name_required');
        }
        if (!$email) {
            $errors['email'] = __('validation.valid_email_required');
        }
        if (strlen($password) < 8) {
            $errors['password'] = __('validation.password_min_length');
        }

        // For a company: its details, which the shop has to approve
        $companies = $this->container->make(Companies::class);
        $company = null;
        if ($request->post('is_company') && $companies->isEnabled()) {
            [$company, $companyErrors] = Companies::read($request->all());
            $errors += $companyErrors;
            $old += $company + ['is_company' => '1'];
        }

        $terms = $this->container->make(Terms::class);
        if ($terms->isMissing(['terms' => $request->post('terms')])) {
            $errors['terms'] = __('terms.required');
        }

        if (mb_strlen($firstName) > 100 || mb_strlen($lastName) > 100 || ($email && strlen($email) > 190)) {
            $errors[] = __('validation.input_too_long');
        }
        // Every account means an email to the given address - a limit keeps
        // this form from being used to flood other people's mailboxes.
        $addressId = $this->rateLimiter->addressIdentifier('register');
        if (!$errors && $this->rateLimiter->tooManyAttempts($addressId, 10, 60)) {
            $errors[] = __('auth.too_many_attempts');
        }

        // Only check for a duplicate email once the basic fields are
        // already valid - no point querying the DB for a submission that
        // would be rejected anyway.
        if (!$errors) {
            $stmt = $this->pdo->prepare('SELECT id FROM customers WHERE shop_id = ' . Shop::id() . ' AND email = ?');
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
                $errors['email'] = __('validation.email_already_exists');
            }
        }

        if (!$errors) {
            // password_hash(...,PASSWORD_DEFAULT) is bcrypt (PHP's
            // currently-recommended default algorithm) - the plaintext
            // password itself is never stored.
            $this->rateLimiter->recordFailedAttempt($addressId);
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            $customerNumber = $this->sequences->next('customer');
            $stmt = $this->pdo->prepare('INSERT INTO customers (shop_id, customer_number, first_name, last_name, email, password_hash, language) VALUES (' . Shop::id() . ', ?, ?, ?, ?, ?, ?)');
            try {
                $stmt->execute([$customerNumber, $firstName, $lastName, $email, $passwordHash, I18n::current()]);
            } catch (\PDOException $e) {
                if (($e->errorInfo[1] ?? 0) !== 1062) {
                    throw $e;
                }
                // Sent twice at the same moment: the other one was faster
                return $this->registerPage(['email' => __('validation.email_already_exists')], $old);
            }
            $newCustomerId = (int)$this->pdo->lastInsertId();
            if ($company) {
                $companies->apply(['id' => $newCustomerId, 'first_name' => $firstName, 'last_name' => $lastName, 'email' => $email, 'company_status' => 'none'], $company);
                $this->flash('success', __('company.pending'));
            }
            // Same session-fixation defenses as login() - a freshly
            // registered account is a fresh authentication event too.
            $this->request->session()->regenerate();
            $this->csrf->rotate();
            if ($request->post('terms') && $terms->isRequired()) {
                $terms->accept($newCustomerId);
            }
            CustomerAuth::login(['id' => $newCustomerId, 'password_hash' => $passwordHash]);
            $this->flash('success', __('auth.welcome', ['name' => $firstName]));
            Mailer::sendRegistrationWelcome($newCustomerId);
            // The address could be somebody else's, so it has to be confirmed by email as well
            $newsletter = $this->container->make(Newsletter::class);
            if ($request->post('newsletter_consent') && $newsletter->isEnabled()) {
                $newsletter->subscribe($email, I18n::current());
                $this->flash('success', __('newsletter.check_mail'));
            }
            return $this->redirect('/account');
        }

        return $this->registerPage($errors, $old);
    }

    /**
     * Ends the customer's session and sends them back to the storefront home page.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function logout(Request $request): Response
    {
        // A link on somebody else's website must not sign people out.
        if ($request->header('Sec-Fetch-Site') !== 'cross-site') {
            CustomerAuth::logout();
            $this->request->session()->regenerate();
            $this->csrf->rotate();
            $this->flash('success', __('auth.signed_out'));
        }
        return $this->redirect('/');
    }

    /**
     * Shows the "enter your email to reset your password" form.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function showForgotPassword(Request $request): Response
    {
        return $this->render('auth/forgot_password', ['submitted' => false, 'pageTitle' => __('auth.reset_password')]);
    }

    /**
     * Emails a password-reset link to the given address if an active
     * account exists for it - but always shows the same "check your
     * email" response either way, and rate-limits attempts, so this form
     * can't be used to discover which email addresses have accounts or to
     * spam a victim's inbox with reset emails.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function forgotPassword(Request $request): Response
    {
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }

        $email = trim((string)$request->post('email', ''));
        $rateLimitId = $this->rateLimiter->identifierFor(Shop::id() . ' ' . $email);

        // Also throttled (not just login) - otherwise this form is an
        // unlimited email-bombing / token-guessing surface on its own,
        // even though the "check your email" response never confirms the
        // address exists.
        $addressId = $this->rateLimiter->addressIdentifier('reset');
        if (!$this->rateLimiter->tooManyAttempts($rateLimitId, 5, 15) && !$this->rateLimiter->tooManyAttempts($addressId, 20, 60)) {
            $this->rateLimiter->recordFailedAttempt($rateLimitId);
            $this->rateLimiter->recordFailedAttempt($addressId);

            $stmt = $this->pdo->prepare("SELECT * FROM customers WHERE shop_id = " . Shop::id() . " AND email = ? AND status = 'active'");
            $stmt->execute([$email]);
            $customer = $stmt->fetch();

            if ($customer) {
                // random_bytes(32) is a cryptographically secure random
                // value (32 bytes = 256 bits) - bin2hex() turns it into a
                // URL-safe hex string; unguessable, unlike e.g. a short
                // numeric code. The token expires after 1 hour so an old,
                // unused reset link/email can't be replayed indefinitely.
                // Only its hash is stored: a copy of the database (a backup,
                // say) must not contain working links into accounts.
                $token = bin2hex(random_bytes(32));
                $this->pdo->prepare('UPDATE customers SET password_reset_token = ?, password_reset_expires_at = DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE id = ?')
                    ->execute([hash('sha256', $token), $customer['id']]);
                Mailer::sendPasswordReset($customer, $token);
            }
        }

        // Always show the same "check your email" message whether or not
        // the address exists (or the request was throttled) - avoids
        // leaking which emails have accounts.
        return $this->render('auth/forgot_password', ['submitted' => true, 'pageTitle' => __('auth.reset_password')]);
    }

    /**
     * Shows the "set a new password" form for a reset link's token - resetPasswordView() looks the
     * token up so the view can tell an expired/invalid link from a valid one.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function showResetPassword(Request $request): Response
    {
        return $this->resetPasswordView($request, [], false);
    }

    /**
     * Validates the reset token (present and not yet expired) and the new
     * password, then updates the customer's password and invalidates the
     * token so it can't be reused. This does NOT log the customer in
     * automatically - they're shown a success message and go to the
     * normal login form next.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function resetPassword(Request $request): Response
    {
        $token = $request->post('token', '') ?: $request->get('token', '');

        // password_reset_expires_at > NOW() means an expired token simply
        // fails to match any row here, same as a wrong/unknown token -
        // both end up with $customer === null below.
        $stmt = $this->pdo->prepare(
            "SELECT * FROM customers WHERE shop_id = " . Shop::id() . " AND password_reset_token = ? AND password_reset_expires_at > NOW() AND status = 'active'"
        );
        $stmt->execute([hash('sha256', $token)]);
        $customer = $stmt->fetch();

        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }

        $errors = [];
        if (!$customer) {
            $errors[] = __('auth.reset_link_invalid');
        } else {
            $password = (string)$request->post('password', '');
            $confirm = (string)$request->post('password_confirm', '');
            if (strlen($password) < 8) {
                $errors['password'] = __('validation.password_min_length');
            }
            if ($password !== $confirm) {
                $errors['password_confirm'] = __('validation.passwords_mismatch');
            }

            if (!$errors) {
                // Clearing password_reset_token/expires_at on success means
                // this same link can never be used a second time, even
                // within its 1-hour window.
                $this->pdo->prepare('UPDATE customers SET password_hash = ?, password_reset_token = NULL, password_reset_expires_at = NULL WHERE id = ?')
                    ->execute([password_hash($password, PASSWORD_DEFAULT), $customer['id']]);
                return $this->render('auth/reset_password', [
                    'success' => true, 'customer' => $customer, 'errors' => [], 'token' => $token,
                    'pageTitle' => __('auth.reset_password'),
                ]);
            }
        }

        return $this->render('auth/reset_password', [
            'success' => false, 'customer' => $customer, 'errors' => $errors, 'token' => $token,
            'pageTitle' => __('auth.reset_password'),
        ]);
    }

    /**
     * Shared lookup-and-render for the reset password view (used by both showResetPassword() and as
     * the fallback render inside resetPassword()) - looks up the token so the template can tell an
     * unknown/expired link apart from a valid one still awaiting a new password.
     *
     * @param Request  $request The request being answered
     * @param string[] $errors  Messages to show
     * @param bool     $success Whether it worked
     * @return Response
     */
    private function resetPasswordView(Request $request, array $errors, bool $success): Response
    {
        $token = $request->get('token', '') ?: $request->post('token', '');
        $stmt = $this->pdo->prepare(
            "SELECT * FROM customers WHERE shop_id = " . Shop::id() . " AND password_reset_token = ? AND password_reset_expires_at > NOW() AND status = 'active'"
        );
        $stmt->execute([hash('sha256', $token)]);
        $customer = $stmt->fetch();

        return $this->render('auth/reset_password', [
            'success' => $success, 'customer' => $customer, 'errors' => $errors, 'token' => $token,
            'pageTitle' => __('auth.reset_password'),
        ]);
    }
}
