<?php

namespace ShopRex\Controllers\Storefront;

use ShopRex\Core\Auth\CustomerAuth;
use ShopRex\Core\Container;
use ShopRex\Core\Controller;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Models\Order;
use ShopRex\Models\WithdrawalRequest;
use ShopRex\Services\I18n;
use ShopRex\Services\Mailer;
use ShopRex\Services\NumberSequenceService;
use ShopRex\Services\RateLimiter;
use ShopRex\Services\SettingsRepository;

/**
 * New in The functional self-service right-of-withdrawal flow
 * (see the 'right-of-withdrawal' CMS page for the disclosure text this
 * pairs with). Only the order's own logged-in customer can withdraw
 * (unlike order confirmation's 3-way grant, there's no admin-on-behalf-of
 * or guest-just-placed path here - withdrawing is a customer-initiated
 * legal act, not a viewing permission).
 */
final class WithdrawalController extends Controller
{
    /** @var \PDO */
    private readonly \PDO $pdo; // Raw DB handle for the item-listing query below.
    /** @var SettingsRepository */
    private readonly SettingsRepository $settings; // Read here for whatever setting WithdrawalRequest::calculateDeadline() needs (the withdrawal window length).
    /** @var RateLimiter */
    private readonly RateLimiter $rateLimiter;
    /** @var NumberSequenceService */
    private readonly NumberSequenceService $sequences; // Issues each new request's withdrawal_number (Admin -> Numbering).

    /**
     * Gets what the actions of this page work with: the database, the shop's settings, the limit
     * for attempts and the number ranges. The container hands it out, so that everything in one
     * request shares the same objects.
     *
     * @param Request   $request   The request being answered
     * @param Container $container Hands out the services, see src/container.php
     */
    public function __construct(Request $request, Container $container)
    {
        parent::__construct($request, $container);
        $this->pdo = $container->make(\PDO::class);
        $this->settings = $container->make(SettingsRepository::class);
        $this->rateLimiter = $container->make(RateLimiter::class);
        $this->sequences = $container->make(NumberSequenceService::class);
    }

    /**
     * GET /withdrawal - buyers without an account name their order here. Anyone may open it.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function lookup(Request $request): Response
    {
        return $this->lookupForm((string)$request->get('order', ''), (string)(CustomerAuth::current()['email'] ?? ''), null);
    }

    /**
     * POST /withdrawal - order number and email address together open the order's withdrawal form for this session.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function find(Request $request): Response
    {
        // Stop if the form does not come from a page of this shop, see Core\Csrf.
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        // Order numbers can be guessed, so the email address has to fit as well, and the attempts
        // are limited.
        $number = trim((string)$request->post('order_number', ''));
        $email = trim((string)$request->post('email', ''));
        $attempt = $this->rateLimiter->identifierFor('withdrawal ' . $number);
        $address = $this->rateLimiter->addressIdentifier('withdrawal');
        if ($this->rateLimiter->tooManyAttempts($attempt) || $this->rateLimiter->tooManyAttempts($address, 20)) {
            return $this->lookupForm($number, $email, __('auth.too_many_attempts'));
        }
        $order = Order::findByNumber($number);
        // The same message for a wrong number and a wrong address: it must not tell which orders
        // exist.
        if (!$order || $email === '' || strcasecmp((string)$order->customerEmail, $email) !== 0) {
            $this->rateLimiter->recordFailedAttempt($attempt);
            $this->rateLimiter->recordFailedAttempt($address);
            return $this->lookupForm($number, $email, __('withdrawal.not_found'));
        }
        // Note the order in the session: this visitor may open its form. Only the last ten are
        // kept.
        $session = $request->session();
        $session->set('withdrawal_orders', array_slice([...(array)$session->get('withdrawal_orders', []), $order->id], -10));
        return $this->redirect('/withdrawal/' . rawurlencode($order->orderNumber));
    }

    /**
     * GET /withdrawal/{orderNumber}
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function show(Request $request): Response
    {
        $order = $this->accessibleOrder($request);
        if (!$order) {
            return $this->redirect('/withdrawal?order=' . rawurlencode((string)$request->routeParam('orderNumber', '')));
        }
        $deadline = WithdrawalRequest::calculateDeadline($order, $this->settings);
        return $this->render('withdrawal/show', [
            'order' => $order, 'items' => $this->allItemRows($order), 'existing' => WithdrawalRequest::findByOrder($order->id),
            'deadline' => $deadline, 'pastDeadline' => $deadline !== null && new \DateTimeImmutable() > $deadline,
            'pageTitle' => __('withdrawal.title'),
        ]);
    }

    /**
     * POST /withdrawal/{orderNumber}
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function submit(Request $request): Response
    {
        // Stop if the form does not come from a page of this shop, see Core\Csrf.
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        $order = $this->accessibleOrder($request);
        if (!$order) {
            return $this->redirect('/withdrawal');
        }
        $back = '/withdrawal/' . rawurlencode($order->orderNumber);
        // Only one withdrawal per order, and only within the period
        if (WithdrawalRequest::findByOrder($order->id)) {
            $this->flash('error', __('withdrawal.already_submitted'));
            return $this->redirect($back);
        }
        $deadline = WithdrawalRequest::calculateDeadline($order, $this->settings);
        if ($deadline !== null && new \DateTimeImmutable() > $deadline) {
            $this->flash('error', __('withdrawal.past_deadline'));
            return $this->redirect($back);
        }
        // Never trust the ids: only items of this order that may be returned
        $eligible = array_column(array_filter($this->allItemRows($order), fn ($row) => !$row['excluded']), null, 'id');
        $chosen = array_intersect_key($eligible, array_flip(array_map('intval', array_filter((array)$request->post('items', []), 'is_scalar'))));
        if (!$chosen) {
            $this->flash('error', __('withdrawal.select_at_least_one_item'));
            return $this->redirect($back);
        }

        // Save it. A customer without an account is fine, too.
        $reason = mb_substr(trim((string)$request->post('reason', '')), 0, 2000);
        $customer = $order->customerId !== null ? ['id' => $order->customerId] : null;
        try {
            $withdrawal = WithdrawalRequest::createFor($order, $customer, $reason, array_keys($chosen), $this->pdo, $this->settings, $this->sequences);
        } catch (\PDOException $e) {
            // Error 1062: there is already an entry for this order. The database refuses a second
            // one, even if two requests arrive at the same moment.
            if (($e->errorInfo[1] ?? 0) !== 1062) {
                throw $e;
            }
            $this->flash('error', __('withdrawal.already_submitted')); // in another window, a moment ago
            return $this->redirect($back);
        }
        $this->notify($order, $withdrawal, $chosen, $reason);
        $this->flash('success', __('withdrawal.submitted'));
        return $this->redirect($back);
    }

    /**
     * The confirmation repeats what was declared and when it arrived. A failing email must not undo the withdrawal.
     *
     * @param Order                            $order      The order
     * @param WithdrawalRequest                $withdrawal The withdrawal
     * @param array<int, array<string, mixed>> $items      Rows of the items withdrawn from
     * @param string                           $reason     Why, in the customer's words
     * @return void
     */
    private function notify(Order $order, WithdrawalRequest $withdrawal, array $items, string $reason): void
    {
        try {
            // The list of articles. e() makes text safe for HTML, here and below.
            $list = '<ul>' . implode('', array_map(fn ($item) => '<li>' . (int)$item['quantity'] . ' x ' . e($item['product_name'])
                . ($item['option_summary'] ? ' (' . e($item['option_summary']) . ')' : '') . '</li>', $items)) . '</ul>';
            $vars = [
                'order_number' => e($order->orderNumber), 'request_number' => e($withdrawal->withdrawalNumber), 'withdrawal_items' => $list,
                'customer_name' => e($order->shippingName), 'customer_email' => e($order->customerEmail), 'reason' => nl2br(e($reason ?: '–')),
            ];
            // The customer's email is in the customer's language, the one to the shop in the
            // shop's.
            $received = Mailer::render('withdrawal_request_received', I18n::current(), $vars + ['submitted_at' => I18n::formatLocalDate(date('Y-m-d H:i:s'), true)]);
            Mailer::send((string)$order->customerEmail, $received['subject'], $received['html'], 'withdrawal_request_received', $order->id);
            Mailer::notifyShop('withdrawal_request_notify_shop', $vars + ['submitted_at' => I18n::formatLocalDate(date('Y-m-d H:i:s'), true, Mailer::shopLanguage())], $order->customerEmail, $order->id);
        } catch (\Throwable $e) {
            error_log('Withdrawal request #' . $withdrawal->id . ' created, but notification step failed: ' . $e->getMessage());
        }
    }

    /**
     * The form with which guests find their order, by order number and email address.
     *
     * @param string      $orderNumber Number of the order
     * @param string      $email       Email address
     * @param string|null $error       What went wrong, null if nothing did
     * @return Response
     */
    private function lookupForm(string $orderNumber, string $email, ?string $error): Response
    {
        return $this->render('withdrawal/lookup', compact('orderNumber', 'email', 'error') + ['pageTitle' => __('withdrawal.link')]);
    }

    /**
     * The order from the address if this visitor owns it, just placed it, or named number and email
     * address in lookup().
     *
     * @param Request $request The request being answered
     * @return Order|null
     */
    private function accessibleOrder(Request $request): ?Order
    {
        $order = Order::findByNumber((string)$request->routeParam('orderNumber', ''));
        if (!$order) {
            return null;
        }
        $customer = CustomerAuth::current();
        $session = $request->session();
        $allowed = ($customer && $order->customerId !== null && (int)$order->customerId === (int)$customer['id'])
            || (int)$session->get('last_order_id', 0) === $order->id
            || in_array($order->id, (array)$session->get('withdrawal_orders', []), true);
        return $allowed ? $order : null;
    }

    /**
     * Every item on the order, "excluded" saying why it can't be withdrawn
     * from (null if it can, also if the product was since deleted). The view renders a checkbox for
     * eligible items and a fixed disclosure sentence for the others;
     * submit() re-derives the eligible-id set itself rather than trusting
     * which checkboxes came back.
     *
     * @param Order $order The order
     * @return array<int, array<string, mixed>>
     */
    private function allItemRows(Order $order): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT oi.*, ' . WithdrawalRequest::EXCLUSION . ' AS excluded
             FROM order_items oi JOIN orders o ON o.id = oi.order_id
             LEFT JOIN products p ON p.id = oi.product_id
             WHERE oi.order_id = ?'
        );
        $stmt->execute([$order->id]);
        return $stmt->fetchAll();
    }
}
