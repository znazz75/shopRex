<?php

namespace ShopRex\Core;

use ShopRex\Services\FormState;
use ShopRex\Core\Auth\AdminAuth;

/**
 * Base for every admin controller. Per-route capability checks already
 * happen in Router::dispatch() (via Route::capability()) before a
 * controller is even instantiated, but requireLogin() runs again here too
 * as defense-in-depth - matches the old requireAdminLogin()+
 * requireAdminPermission() double-checking nothing, since the intent was
 * always "every admin page independently refuses to run for a logged-out
 * visitor", not "trust the router".
 *
 * In plain terms: every admin controller (ProductAdminController,
 * OrderAdminController, ...) extends this instead of the plain Controller
 * base, which automatically gets it two things every admin page needs: a
 * guaranteed "you must be logged in" check, and easy access to who's
 * logged in via $this->admin.
 */
abstract class AdminController extends Controller
{
    /** The logged-in admin's DB row (id, username, role, ...) - guaranteed non-null by the time a subclass's methods run, since the constructor below calls requireLogin() first. */
    protected readonly array $admin;

    public function __construct(Request $request, Container $container)
    {
        parent::__construct($request, $container);
        // Belt-and-braces check: even though the Router should already have
        // blocked unauthenticated requests before this controller was ever
        // instantiated, this repeats the check so an admin controller is
        // never reachable while logged out, even if a route was registered
        // without a ->capability() call by mistake.
        AdminAuth::requireLogin();
        $this->admin = AdminAuth::current();
    }

    /** What the admin gets to read about a failure: our own messages, but no SQL. */
    protected function reason(\Throwable $e): string
    {
        if (get_class($e) === \RuntimeException::class) {
            return $e->getMessage();
        }
        error_log('shopRex back office: ' . $e);
        return __('error.text_500');
    }

    /**
     * For the list of errors: was the record changed or deleted while its form
     * was open (seenField() in the view)? The form is shown again with the
     * input and the new fingerprint, so saving once more overwrites knowingly.
     *
     * @return string[]
     */
    protected function outdated(string $what, int|string|null ...$key): array
    {
        $outdated = $key[0] && $this->container->make(FormState::class)->outdated($what, $this->request->post('seen'), ...$key);
        return $outdated ? [__('admin.form.outdated')] : [];
    }

    /**
     * For forms with independent fields (seenFields() in the view): merges what was
     * edited here into the current record. See FormState::merge().
     *
     * @param array<string, string> $labels By field
     * @return array{0: array, 1: ?string} The values to save, and a message about fields that were also changed by somebody else
     */
    protected function merge(mixed $seen, array $posted, array $current, array $labels): array
    {
        [$values, $conflicts] = FormState::merge($seen, $posted, $current);
        if (!$conflicts) {
            return [$values, null];
        }
        // Long texts would be lost otherwise: there is nowhere else to copy them from
        $notes = array_filter(array_intersect_key($posted, array_flip($conflicts), ['admin_notes' => 1, 'resolution_notes' => 1]));
        return [$values, trim(__('admin.form.conflict', ['fields' => implode(', ', array_map(fn ($field) => $labels[$field] ?? $field, $conflicts))])
            . ($notes ? ' ' . __('admin.form.conflict_note', ['note' => implode(' / ', $notes)]) : ''))];
    }
}
