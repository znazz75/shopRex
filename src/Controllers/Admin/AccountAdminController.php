<?php

namespace ShopRex\Controllers\Admin;

use ShopRex\Core\AdminController;
use ShopRex\Core\Auth\AdminAuth;
use ShopRex\Core\Container;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Services\RateLimiter;
use ShopRex\Services\TwoFactor;
use ShopRex\Support\QrCode;
use ShopRex\Support\Totp;

/** /admin/account: every back-office user's own password and two-factor sign-in. */
final class AccountAdminController extends AdminController
{
    /** @var \PDO */
    private readonly \PDO $pdo;
    /** @var TwoFactor */
    private readonly TwoFactor $twoFactor;
    /** @var RateLimiter */
    private readonly RateLimiter $rateLimiter;

    /**
     * Gets what the actions of this page work with: the database, two-factor sign-in and the limit
     * for attempts. The container hands it out, so that everything in one request shares the same
     * objects.
     *
     * @param Request   $request   The request being answered
     * @param Container $container Hands out the services, see src/container.php
     */
    public function __construct(Request $request, Container $container)
    {
        parent::__construct($request, $container);
        $this->pdo = $container->make(\PDO::class);
        $this->twoFactor = $container->make(TwoFactor::class);
        $this->rateLimiter = $container->make(RateLimiter::class);
    }

    /**
     * GET /admin/account: the signed-in person's own account.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function show(Request $request): Response
    {
        return $this->page();
    }

    /**
     * Changes one's own password. The present one has to be entered as well, in
     * case somebody else sits at the open computer.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function password(Request $request): Response
    {
        // Stop if the form does not come from a page of this shop, see Core\Csrf.
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        // passwordError() checks the present password; after that come the rules for the new one.
        // The first problem counts.
        $new = (string)$request->post('new_password', '');
        $error = $this->passwordError() ?? match (true) {
            strlen($new) < 8 => __('validation.password_min_length'),
            $new !== (string)$request->post('new_password_confirm', '') => __('validation.passwords_mismatch'),
            default => null,
        };
        if ($error) {
            return $this->page(error: $error);
        }
        // Only a fingerprint (hash) of the password is stored. A link for a forgotten password
        // stops working as well.
        $hash = password_hash($new, PASSWORD_DEFAULT);
        $this->pdo->prepare('UPDATE admin_users SET password_hash = ?, password_reset_token = NULL, password_reset_expires_at = NULL WHERE id = ?')->execute([$hash, $this->admin['id']]);
        // A new session id, and sign in again with the new fingerprint: all other open sessions
        // still have the old one and end.
        $request->session()->regenerate();
        AdminAuth::login(['id' => $this->admin['id'], 'password_hash' => $hash]);
        $this->flash('success', __('profile.password_changed'));
        return $this->redirect('/admin/account');
    }

    /**
     * One form per action: start, confirm, codes (new recovery codes) and disable.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function twoFactor(Request $request): Response
    {
        // Stop if the form does not come from a page of this shop, see Core\Csrf.
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        $id = (int)$this->admin['id'];
        $action = (string)$request->post('action', '');
        $session = $request->session();
        // Which actions make sense depends on whether two-factor sign-in is on. Anything else is an
        // old page or a made-up request.
        $on = $this->admin['totp_secret'] !== null;
        if (!$id || !in_array($action, $on ? ['codes', 'disable'] : ['start', 'confirm'], true)) {
            return $this->redirect('/admin/account');
        }
        // Second step of switching it on: only if the app shows the right code has it been set up
        // correctly. Until then the secret is only in the session.
        if ($action === 'confirm') {
            $secret = (string)$session->get('totp_setup', '');
            $code = (string)preg_replace('/\D/', '', (string)$request->post('code', ''));
            $step = $secret !== '' ? Totp::verify($secret, $code) : null;
            if (!$step) {
                return $this->page(error: __('admin.two_factor.wrong_code'), setup: $secret);
            }
            $session->remove('totp_setup');
            return $this->page(codes: $this->twoFactor->enable($id, $secret, $step));
        }
        // Everything else needs the password, in case somebody else sits at the open screen.
        if ($error = $this->passwordError()) {
            return $this->page(error: $error);
        }
        // First step: make a secret and show it as a QR code.
        if ($action === 'start') {
            $session->set('totp_setup', $secret = Totp::newSecret());
            return $this->page(setup: $secret);
        }
        // New codes and switching off also need a code from the app. Wrong ones are counted, so
        // that nobody can try them all.
        $limit = 'admin-code|' . $id;
        if ($this->rateLimiter->tooManyAttempts($limit) || !$this->twoFactor->accept($id, (string)$request->post('code', ''))) {
            $this->rateLimiter->recordFailedAttempt($limit);
            return $this->page(error: __('admin.two_factor.wrong_code'));
        }
        if ($action === 'codes') {
            return $this->page(codes: $this->twoFactor->newRecoveryCodes($id));
        }
        $this->twoFactor->disable($id);
        $this->flash('success', __('admin.two_factor.disabled'));
        return $this->redirect('/admin/account');
    }

    /**
     * Checks the present password. Returns what is wrong, or null. Wrong attempts
     * are counted, so that nobody can try out thousands of them.
     *
     * @return string|null
     */
    private function passwordError(): ?string
    {
        $limit = 'admin-password|' . $this->admin['id'];
        if ($this->rateLimiter->tooManyAttempts($limit)) {
            return __('auth.too_many_attempts');
        }
        if (password_verify((string)$this->request->post('current_password', ''), (string)($this->admin['password_hash'] ?? ''))) {
            $this->rateLimiter->clearAttempts($limit);
            return null;
        }
        $this->rateLimiter->recordFailedAttempt($limit);
        return __('account.delete_wrong_password');
    }

    /**
     * Shows the page "My account". All actions above end here if there is something to show, such
     * as an error, the QR code or new recovery codes.
     *
     * @param string|null $error What went wrong, null if nothing did
     * @param string      $setup Secret to scan.
     * @param string[]    $codes New recovery codes to show once.
     * @return Response
     */
    private function page(?string $error = null, string $setup = '', array $codes = []): Response
    {
        // The account has just been changed, so read it again instead of using the remembered one.
        AdminAuth::forget();
        $admin = AdminAuth::current() ?? $this->admin;
        $shop = (string)getSetting('shop_name', SITE_NAME) ?: SITE_NAME;
        return $this->render('account/index', [
            'logDays' => $this->container->make(\ShopRex\Services\AuditLogService::class)->days(),
            'on' => ($admin['totp_secret'] ?? null) !== null, 'left' => count(json_decode((string)($admin['totp_recovery'] ?? ''), true) ?: []),
            'error' => $error, 'setup' => $setup, 'codes' => $codes, 'email' => $admin['email'] ?? '',
            'qr' => $setup !== '' ? QrCode::svg(Totp::uri($setup, $shop, $admin['username'])) : null,
            'pageTitle' => __('admin.account'),
        // no-store: the browser must not keep a copy of a page with secrets on it.
        ])->withHeader('Cache-Control', 'no-store');
    }
}
