<?php

namespace ShopRex\Controllers\Admin;

use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Services\AuditLogService;

/** Admin -> Audit Log: what staff did, newest first, Super Admin only. Nothing can be changed here - see Services\AuditLogService. */
final class AuditLogAdminController extends AdminCrudController
{
    private const PER_PAGE = 50;

    /**
     * Shows who changed what in the back office, with filters for person, section, result and date.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function index(Request $request): Response
    {
        $pdo = $this->container->make(\PDO::class);
        $log = $this->container->make(AuditLogService::class);
        $log->purge();

        $day = fn (string $field) => preg_match('/^\d{4}-\d\d-\d\d$/', $value = trim((string)$request->get($field, ''))) && checkdate((int)substr($value, 5, 2), (int)substr($value, 8), (int)$value) ? $value : '';
        $result = (string)$request->get('result', '');
        $filters = [
            'admin' => trim((string)$request->get('admin', '')), 'section' => trim((string)$request->get('section', '')),
            'result' => in_array($result, AuditLogService::RESULTS, true) ? $result : '', 'from' => $day('from'), 'to' => $day('to'),
        ];
        $conditions = ['admin' => 'username = ?', 'section' => 'section = ?', 'result' => 'result = ?', 'from' => 'created_at >= ?', 'to' => 'created_at < ? + INTERVAL 1 DAY'];
        $filters = array_filter($filters, fn ($value) => $value !== '');
        $where = $filters ? 'WHERE ' . implode(' AND ', array_intersect_key($conditions, $filters)) : '';

        $count = $pdo->prepare("SELECT COUNT(*) FROM admin_action_log $where");
        $count->execute(array_values($filters));
        $totalPages = max(1, (int)ceil((int)$count->fetchColumn() / self::PER_PAGE));
        $page = min($totalPages, max(1, (int)$request->get('page', 1)));
        $entries = $pdo->prepare("SELECT * FROM admin_action_log $where ORDER BY id DESC LIMIT " . self::PER_PAGE . ' OFFSET ' . ($page - 1) * self::PER_PAGE);
        $entries->execute(array_values($filters));

        // From the log itself, so that deleted accounts can be chosen too
        $sections = [];
        foreach ($pdo->query("SELECT DISTINCT section FROM admin_action_log WHERE section NOT IN ('login', 'logout')")->fetchAll(\PDO::FETCH_COLUMN) as $section) {
            $sections[$section] = AuditLogService::sectionLabel($section);
        }
        asort($sections);

        return $this->render('audit_log/index', [
            'entries' => $entries->fetchAll(), 'filters' => $filters, 'sections' => $sections, 'days' => $log->days(),
            'adminUsernames' => $pdo->query('SELECT DISTINCT username FROM admin_action_log ORDER BY username')->fetchAll(\PDO::FETCH_COLUMN),
            'page' => $page, 'totalPages' => $totalPages, 'pageTitle' => __('admin.audit_log'),
        ]);
    }
}
