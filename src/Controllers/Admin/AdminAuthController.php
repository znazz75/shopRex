<?php

namespace ShopRex\Controllers\Admin;

use ShopRex\Core\Auth\AdminAuth;
use ShopRex\Core\Auth\Password;
use ShopRex\Core\Container;
use ShopRex\Core\Controller;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Services\AuditLogService;
use ShopRex\Services\I18n;
use ShopRex\Services\Mailer;
use ShopRex\Services\RateLimiter;
use ShopRex\Services\TwoFactor;

/**
 * Extends the plain
 * Controller, not AdminController - AdminController::__construct() always
 * calls AdminAuth::requireLogin(), which would make the login page itself
 * unreachable (redirect to itself forever) for a visitor who isn't logged
 * in yet.
 *
 * Shares the exact same RateLimiter binding (the login_attempts table) as
 * Controllers\Storefront\AuthController's customer login.
 */
final class AdminAuthController extends Controller
{
    /**
     * Shared PDO connection, used directly here (not via a Model) to look up
     * and update the admin_users row by hand during login.
     *
     * @var \PDO
     */
    private readonly \PDO $pdo;
    /**
     * Shared brute-force guard - counts failed attempts per identifier and
     * temporarily blocks further tries once a threshold is hit.
     *
     * @var RateLimiter
     */
    private readonly RateLimiter $rateLimiter;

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
        $this->rateLimiter = $container->make(RateLimiter::class);
    }

    /**
     * Shows the admin login form, or bounces an already-logged-in admin straight to the dashboard
     * instead of showing them a login page they don't need.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function showLogin(Request $request): Response
    {
        if (AdminAuth::current()) {
            return $this->redirect('/admin');
        }
        return $this->renderStandalone('auth/login', ['error' => null, 'pageTitle' => __('admin.sign_in')]);
    }

    /**
     * Validates the submitted username/password, applying rate limiting and CSRF protection, and
     * starts a fresh authenticated session on success.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function login(Request $request): Response
    {
        if (AdminAuth::current()) {
            return $this->redirect('/admin');
        }
        // Blocks a forged login submission from a page the admin didn't intend
        // to submit (CSRF) - see Controller::requireCsrf().
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }

        $username = trim((string)$request->post('username', ''));
        $password = (string)$request->post('password', '');
        // Rate limiting is keyed by the submitted username (not IP alone) so
        // repeated guesses against one account get throttled even from
        // different IPs/proxies - see RateLimiter::identifierFor().
        $rateLimitId = $this->rateLimiter->identifierFor($username);

        $error = null;
        $addressId = $this->rateLimiter->addressIdentifier('admin-login');
        if ($this->rateLimiter->tooManyAttempts($rateLimitId) || $this->rateLimiter->tooManyAttempts($addressId, 20)) {
            // Too many recent failed attempts for this identifier - refuse to even
            // check the password, to slow down brute-force/credential-stuffing
            // attempts.
            $error = __('auth.too_many_attempts');
        } else {
            // status = 'active' excludes disabled admin accounts from logging in
            // at all, even with a correct password.
            $stmt = $this->pdo->prepare("SELECT * FROM admin_users WHERE username = ? AND status = 'active'");
            $stmt->execute([$username]);
            $admin = $stmt->fetch();

            // password_verify() compares the submitted password against the
            // stored bcrypt hash - never a plain-text comparison, and timing-safe.
            // Password::verify() takes equally long when there is no such account.
            if (Password::verify($password, $admin['password_hash'] ?? null)) {
                $this->rateLimiter->clearAttempts($rateLimitId);
                // Session-fixation defense: issue a brand new session id and CSRF
                // token on every successful login, so a session id an attacker
                // knew about beforehand (e.g. planted via a shared/public
                // computer) can't be reused to hijack this now-authenticated
                // session - see claude_architecture.md's Security posture section.
                $this->request->session()->regenerate();
                $this->csrf->rotate();
                $admin['password_hash'] = Password::upgrade($this->pdo, 'admin_users', $admin, $password);
                if ($admin['totp_secret'] !== null) {
                    // Signed in only after the second step
                    $this->request->session()->set('admin_two_factor', ['id' => (int)$admin['id'], 'key' => $admin['password_hash'], 'until' => time() + 600]);
                    return $this->redirect('/admin/login/code');
                }
                $this->finishLogin($admin);
                return $this->redirect('/admin');
            }
            $this->rateLimiter->recordFailedAttempt($rateLimitId);
            $this->rateLimiter->recordFailedAttempt($addressId);
            // Deliberately the same generic error whether the username didn't
            // exist, the account is inactive, or the password was wrong - avoids
            // telling an attacker which part was correct.
            $error = __('auth.invalid_credentials');
        }

        return $this->renderStandalone('auth/login', ['error' => $error, 'pageTitle' => __('admin.sign_in')]);
    }

    /**
     * Password (and code, if needed) were right: signs the person in and notes the time.
     *
     * @param array<string, mixed> $admin Row from the admin_users table
     * @return void
     */
    private function finishLogin(array $admin): void
    {
        AdminAuth::login($admin);
        $this->pdo->prepare('UPDATE admin_users SET last_login = NOW() WHERE id = ?')->execute([$admin['id']]);
    }

    /**
     * Whoever entered the right password a moment ago; the password must not have changed since.
     *
     * @return array<string, mixed>|null
     */
    private function waitingForCode(): ?array
    {
        $waiting = $this->request->session()->get('admin_two_factor');
        if (!$waiting || $waiting['until'] < time()) {
            return null;
        }
        $stmt = $this->pdo->prepare("SELECT * FROM admin_users WHERE id = ? AND status = 'active'");
        $stmt->execute([$waiting['id']]);
        $admin = $stmt->fetch();
        return $admin && hash_equals($admin['password_hash'], $waiting['key']) ? $admin : null;
    }

    /**
     * GET /admin/login/code - second step: the code of the authenticator app.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function showCode(Request $request): Response
    {
        return $this->waitingForCode() ? $this->codeForm(null) : $this->redirect('/admin/login');
    }

    /**
     * The second step of signing in: checks the code from the authenticator app.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function code(Request $request): Response
    {
        // Stop if the form does not come from a page of this shop, see Core\Csrf.
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        // Who has already entered the right password? Without that step there is nothing to
        // confirm.
        $admin = $this->waitingForCode();
        if (!$admin) {
            return $this->redirect('/admin/login');
        }
        // Six digits could be tried out, so the attempts are limited.
        $limit = 'admin-code|' . $admin['id'];
        if ($this->rateLimiter->tooManyAttempts($limit)) {
            return $this->codeForm(__('auth.too_many_attempts'));
        }
        if (!$this->container->make(TwoFactor::class)->accept((int)$admin['id'], (string)$request->post('code', ''))) {
            $this->rateLimiter->recordFailedAttempt($limit);
            return $this->codeForm(__('admin.two_factor.wrong_code'));
        }
        // Signed in. A new session id and a new form token make everything from before useless, in
        // case somebody has seen it.
        $this->rateLimiter->clearAttempts($limit);
        $request->session()->remove('admin_two_factor');
        $request->session()->regenerate();
        $this->csrf->rotate();
        $this->finishLogin($admin);
        return $this->redirect('/admin');
    }

    /**
     * The form that asks for the email address to send a reset link to.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function showForgot(Request $request): Response
    {
        return $this->step(__('auth.forgot_password'), __('admin.forgot_hint'), '/admin/forgot-password', ['email' => __('common.email')], __('common.continue'));
    }

    /**
     * Sends a link valid for one hour. The answer is the same whether or not the account exists.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function forgot(Request $request): Response
    {
        // Stop if the form does not come from a page of this shop, see Core\Csrf.
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        $email = trim((string)$request->post('email', ''));
        // Limited twice: for this email address (nobody gets flooded with emails) and for the
        // computer that asks (it can't try one email address after another).
        $limit = $this->rateLimiter->identifierFor('admin-reset ' . $email);
        $address = $this->rateLimiter->addressIdentifier('admin-reset');
        if (!$this->rateLimiter->tooManyAttempts($limit) && !$this->rateLimiter->tooManyAttempts($address, 20, 60)) {
            $this->rateLimiter->recordFailedAttempt($limit);
            $this->rateLimiter->recordFailedAttempt($address);
            // Only an active account gets an email. The page looks the same in every case.
            $stmt = $this->pdo->prepare("SELECT * FROM admin_users WHERE email = ? AND status = 'active'");
            $stmt->execute([$email]);
            if ($admin = $stmt->fetch()) {
                // The link contains a random token; the database only gets its fingerprint.
                // Somebody who reads the database can't use it.
                $token = bin2hex(random_bytes(32));
                $this->pdo->prepare('UPDATE admin_users SET password_reset_token = ?, password_reset_expires_at = DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE id = ?')->execute([hash('sha256', $token), $admin['id']]);
                Mailer::sendPasswordReset(['first_name' => $admin['username'], 'email' => $admin['email'], 'language' => I18n::current()], $token, '/admin/reset-password');
            }
        }
        return $this->step(__('auth.forgot_password'), __('auth.reset_email_sent'));
    }

    /**
     * Opened through the link in the email: the form for a new password, if the link is still valid.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function showReset(Request $request): Response
    {
        $token = (string)$request->get('token', '');
        return $this->byResetToken($token) ? $this->resetForm($token, null) : $this->step(__('auth.reset_password'), '', error: __('auth.reset_link_invalid'));
    }

    /**
     * Sets the new password. Two-factor sign-in stays on: the link alone must not get anyone in.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function reset(Request $request): Response
    {
        // Stop if the form does not come from a page of this shop, see Core\Csrf.
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        $token = (string)$request->post('token', '');
        $password = (string)$request->post('password', '');
        // Is the link known and not older than one hour?
        if (!$admin = $this->byResetToken($token)) {
            return $this->step(__('auth.reset_password'), '', error: __('auth.reset_link_invalid'));
        }
        if (strlen($password) < 8) {
            return $this->resetForm($token, __('validation.password_min_length'));
        }
        if ($password !== (string)$request->post('password_confirm', '')) {
            return $this->resetForm($token, __('validation.passwords_mismatch'));
        }
        // Delete the token together with the change, so that the link works only once.
        $this->pdo->prepare('UPDATE admin_users SET password_hash = ?, password_reset_token = NULL, password_reset_expires_at = NULL WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $admin['id']]);
        return $this->step(__('auth.reset_password'), __('profile.password_changed'));
    }

    /**
     * The account this reset link belongs to. The database only holds a hash of
     * the token, so someone who can read the database still can't use the links.
     *
     * @param string $token The one-time code from the link
     * @return array<string, mixed>|null
     */
    private function byResetToken(string $token): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM admin_users WHERE password_reset_token = ? AND password_reset_expires_at > NOW() AND status = 'active'");
        $stmt->execute([hash('sha256', $token)]);
        return $stmt->fetch() ?: null;
    }

    /**
     * The form for the six-digit code.
     *
     * @param string|null $error What went wrong, null if nothing did
     * @return Response
     */
    private function codeForm(?string $error): Response
    {
        return $this->step(__('admin.two_factor'), __('admin.two_factor.login_hint'), '/admin/login/code', ['code' => __('admin.two_factor.code')], __('admin.sign_in'), $error);
    }

    /**
     * The form for the new password. The token travels along in a hidden field.
     *
     * @param string      $token The one-time code from the link
     * @param string|null $error What went wrong, null if nothing did
     * @return Response
     */
    private function resetForm(string $token, ?string $error): Response
    {
        return $this->step(__('auth.reset_password'), '', '/admin/reset-password', ['password' => __('profile.new_password'), 'password_confirm' => __('profile.repeat_password')], __('common.save'), $error, $token);
    }

    /**
     * A small page like the sign-in form. Without an action it only shows a text.
     *
     * @param string                $pageTitle Title of the page
     * @param string                $text      Explanation above the form
     * @param string                $action    Address the form is sent to
     * @param array<string, string> $fields    Fields to fill in: name => label
     * @param string                $button    Label of the button
     * @param string|null           $error     What went wrong, null if nothing did
     * @param string                $token     The one-time code from the link
     * @return Response
     */
    private function step(string $pageTitle, string $text, string $action = '', array $fields = [], string $button = '', ?string $error = null, string $token = ''): Response
    {
        return $this->renderStandalone('auth/step', compact('pageTitle', 'text', 'action', 'fields', 'button', 'error', 'token'));
    }

    /**
     * Ends the admin's session and sends them back to the login page.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function logout(Request $request): Response
    {
        // A link on somebody else's website must not sign admins out.
        if ($request->header('Sec-Fetch-Site') === 'cross-site') {
            return $this->redirect('/admin');
        }
        $this->container->make(AuditLogService::class)->record(['section' => 'logout', 'action' => 'logout', 'id' => 0, 'subject' => null], 'ok');
        AdminAuth::logout();
        $this->request->session()->regenerate();
        $this->csrf->rotate();
        return $this->redirect('/admin/login');
    }
}
