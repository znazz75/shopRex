<?php

namespace ShopRex\Services;

use ShopRex\Core\Auth\AdminAuth;
use ShopRex\Core\Request;

/**
 * What signed-in staff do in the back office (and on the command line), in
 * `admin_action_log`. Written in one place, Core\Router::dispatch(), so new
 * controllers are covered without doing anything: every form sent (POST),
 * every page marked ->audited() (exports), and every page somebody isn't
 * allowed to open. Signing out is recorded by AdminAuthController.
 *
 * Data protection - keep it this way:
 * - Staff only. Nobody signed in: nothing recorded, so no failed sign-ins
 *   and nothing visitors or customers do.
 * - Only who, when, what, on which record, and whether it worked. No form
 *   contents, no IP address, no names or addresses of customers; a customer
 *   appears as a number, which means nothing once the account is deleted.
 * - Entries are deleted after `audit_log_days` (at most MAX_DAYS). That
 *   happens with every new entry, when the page is opened and in cron:gdpr.
 */
final class AuditLogService
{
    public const DEFAULT_DAYS = 90;
    public const MAX_DAYS = 365;
    public const RESULTS = ['ok', 'failed', 'denied'];

    /** Values of a form's "action" or "decision" field worth telling apart; anything else a form sends is not stored. */
    private const ACTIONS = ['delete', 'upload', 'renew', 'send', 'approved', 'rejected', 'start', 'confirm', 'codes', 'disable', 'delivery', 'packing', 'status'];

    /** What a record is called, by section. Only things of the shop and its staff, never customers. */
    private const SUBJECTS = [
        'products' => ['products', 'sku'], 'images' => ['product_images i JOIN products p ON p.id = i.product_id', 'p.sku', 'i.id'], 'categories' => ['categories', 'name'],
        'coupons' => ['coupons', 'code'], 'customer-groups' => ['customer_groups', 'name'], 'pages' => ['pages', 'slug'], 'shipping' => ['shipping_methods', 'name'],
        'tax-rates' => ['tax_rates', 'name'], 'admins' => ['admin_users', 'username'], 'orders' => ['orders', 'order_number'],
    ];

    /**
     * Stores what it is given, for the functions below. PHP does that by itself for parameters
     * marked "private" or "public", so there is nothing left to do here.
     *
     * @param \PDO               $pdo      Connection to the database
     * @param SettingsRepository $settings The shop's settings
     */
    public function __construct(private readonly \PDO $pdo, private readonly SettingsRepository $settings)
    {
    }

    /**
     * What the request is about. The words come from the route, never from the
     * address, which could contain anything. Asked before the request runs,
     * since afterwards a deleted record has no name any more.
     *
     * @param Request $request The request being answered
     * @param string  $pattern Pattern of the route, e.g. "/admin/orders/{id}"
     * @return array{section: string, action: string, id: int, subject: string|null}
     */
    public function prepare(Request $request, string $pattern): array
    {
        // 1. The section ("orders") and the id come from the address: /admin/orders/15/cancel.
        //    Without an id there, look in the form.
        $parts = explode('/', trim($request->path(), '/'));
        $section = $parts[1] ?? '';
        $delete = $request->post('delete_id');
        $id = $parts[2] ?? '';
        if (!ctype_digit($id)) {
            $id = is_scalar($delete ?? $request->post('id')) ? (string)($delete ?? $request->post('id')) : '';
        }
        // Only a real number counts.
        $id = ctype_digit($id) && strlen($id) < 10 ? (int)$id : 0;

        // 2. The action. The words of the route's pattern after the section, without placeholders:
        //    /admin/orders/{id}/cancel gives "cancel".
        $words = array_values(array_filter(array_slice(explode('/', trim($pattern, '/')), 2), fn ($part) => $part[0] !== '{'));
        // Several sources, the most exact one first. A name sent by the form only counts if it is
        // in the list of known ones.
        $sent = $request->post('action') ?? $request->post('decision');
        if ($section === 'login') {
            $action = 'login';
        } elseif ($delete !== null) {
            $action = 'delete';
        } elseif (is_string($sent) && in_array($sent, self::ACTIONS, true)) {
            $action = $sent;
        } elseif ($words) {
            $action = end($words);
        } elseif ($request->method() !== 'POST') {
            $action = 'view';
        } else {
            $action = !$id && isset(self::SUBJECTS[$section]) ? 'create' : 'save';
        }
        return ['section' => $section, 'action' => mb_substr($action, 0, 40), 'id' => $id, 'subject' => $id ? $this->subject($section, $id) : null];
    }

    /**
     * Does nothing when nobody is signed in. $entry comes from prepare().
     *
     * @param array{section: string, action: string, id: int, subject: string|null} $entry Entry from prepare()
     * @param string $result "ok", "failed" or "denied"
     * @param string|null $location Page the answer leads to, null for none
     * @return void
     */
    public function record(array $entry, string $result, ?string $location = null): void
    {
        $admin = AdminAuth::current();
        if (!$admin) {
            return;
        }
        if ($entry['action'] === 'create' && $result === 'ok' && !$entry['id'] && isset(self::SUBJECTS[$entry['section']])) {
            $table = strtok(self::SUBJECTS[$entry['section']][0], ' ');
            // Orders are also created by customers at any moment, but lead to their page; the other sections are locked (Core\Router)
            $entry['id'] = preg_match('~/admin/' . $entry['section'] . '/(\d+)~', (string)$location, $m) ? (int)$m[1] : (int)$this->pdo->query("SELECT MAX(id) FROM $table")->fetchColumn();
            $entry['subject'] = $this->subject($entry['section'], $entry['id']);
        }
        $this->pdo->prepare('INSERT INTO admin_action_log (admin_id, username, role, section, action, record_id, subject, result) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$admin['id'], $admin['username'], $admin['role'], mb_substr($entry['section'], 0, 40), $entry['action'], $entry['id'] ?: null, $entry['subject'], $result]);
        $this->purge();
    }

    /**
     * How many days entries are kept: the setting, but never less than one day or more than the maximum.
     *
     * @return int
     */
    public function days(): int
    {
        return min(self::MAX_DAYS, max(1, (int)$this->settings->get('audit_log_days', (string)self::DEFAULT_DAYS)));
    }

    /**
     * Deletes what is older than allowed.
     *
     * @return int Number of entries deleted
     */
    public function purge(): int
    {
        return (int)$this->pdo->exec('DELETE FROM admin_action_log WHERE created_at < NOW() - INTERVAL ' . $this->days() . ' DAY');
    }

    /**
     * In words: "Bestellungen SR20270101-AB12CD: storniert".
     *
     * @param array<string, mixed> $entry Row from the admin_action_log table
     * @return string
     */
    public static function describe(array $entry): string
    {
        $action = self::word($entry['action']);
        if (in_array($entry['section'], ['login', 'logout'], true)) {
            return __('admin.audit_log.do.' . $entry['section']);
        }
        $name = $entry['subject'] ?? ($entry['record_id'] !== null ? __('admin.audit_log.number', ['n' => $entry['record_id']]) : null);
        return I18n::withColon(self::sectionLabel($entry['section']) . ($name !== null ? ' ' . $name : '')) . ' ' . $action;
    }

    /**
     * The name of a section of the back office in the reader's language, taken from the menu.
     *
     * @param string $section First part of the address below /admin, e.g. "orders"
     * @return string
     */
    public static function sectionLabel(string $section): string
    {
        $key = 'admin.' . (['' => 'dashboard', 'admins' => 'admin_accounts', 'images' => 'products'][$section] ?? str_replace('-', '_', $section));
        $label = __($key);
        return $label === $key ? $section : $label;
    }

    /**
     * Page of the record, if it has one.
     *
     * @param array<string, mixed> $entry Row from the admin_action_log table
     * @return string|null
     */
    public static function link(array $entry): ?string
    {
        $page = ['orders' => '/admin/orders/%d', 'products' => '/admin/products/%d/edit', 'customers' => '/admin/customers/%d', 'withdrawals' => '/admin/withdrawals/%d', 'rma-tickets' => '/admin/rma-tickets/%d', 'contact-messages' => '/admin/contact-messages/%d'][$entry['section']] ?? null;
        $gone = in_array($entry['action'], ['delete', 'gdpr-delete', 'delete-test-account'], true) && $entry['result'] === 'ok';
        return $page && $entry['record_id'] !== null && !$gone ? sprintf($page, $entry['record_id']) : null;
    }

    /**
     * What was done, as a word in the reader's language. __() returns the key
     * itself if there is no text for it.
     *
     * @param string $action Internal name of what was done
     * @return string
     */
    private static function word(string $action): string
    {
        $key = 'admin.audit_log.do.' . $action;
        $text = __($key);
        return $text === $key ? $action : $text;
    }

    /**
     * What the change was about, e.g. the number of an order. Null if it doesn't exist (any more).
     *
     * @param string $section First part of the address below /admin, e.g. "orders"
     * @param int    $id      Id of the record
     * @return string|null
     */
    private function subject(string $section, int $id): ?string
    {
        if (!isset(self::SUBJECTS[$section])) {
            return null;
        }
        [$from, $column, $key] = self::SUBJECTS[$section] + [2 => 'id'];
        $stmt = $this->pdo->prepare("SELECT $column FROM $from WHERE $key = ?");
        $stmt->execute([$id]);
        $name = $stmt->fetchColumn();
        return $name === false || $name === null || $name === '' ? null : mb_substr((string)$name, 0, 150);
    }
}
