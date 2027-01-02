<?php

namespace ShopRex\Controllers\Admin;

use ShopRex\Core\Shop;
use ShopRex\Core\Container;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Services\I18n;

/**
 * Lets a Super Admin customize the wording of every outgoing transactional
 * email (order confirmations, status updates, password resets, ...), per
 * language, overriding the built-in defaults.   Exists as its own controller because email
 * template editing is a distinct concern from settings/pages - it has its
 * own storage table (email_templates) and its own per-key/per-language
 * addressing scheme (see templateKeysMeta()) rather than fitting the
 * simple key/value shape of Services\SettingsRepository.
 */
final class EmailTemplateAdminController extends AdminCrudController
{
    /**
     * Shared PDO connection used for the raw email_templates queries below.
     *
     * @var \PDO
     */
    private readonly \PDO $pdo;

    /**
     * Gets what the actions of this page work with: the database. The container hands it out, so
     * that everything in one request shares the same objects.
     *
     * @param Request   $request   The request being answered
     * @param Container $container Hands out the services, see src/container.php
     */
    public function __construct(Request $request, Container $container)
    {
        parent::__construct($request, $container);
        $this->pdo = $container->make(\PDO::class);
    }

    /**
     * Template keys the UI knows about, with a human label and the tokens
     * each one's body/subject can use (shown as a hint while editing).
     *
     * @return array<string, array{label: string, tokens: string[], has_subject: bool}>
     */
    private function templateKeysMeta(): array
    {
        // Texts like {{order_number}} in a template are replaced when the email is sent. "tokens"
        // lists the ones each email knows; _header and _footer surround all of them and have no
        // subject.
        return [
            '_header'                  => ['label' => __('admin.email_templates.key_header'), 'tokens' => ['shop_name'], 'has_subject' => false],
            '_footer'                  => ['label' => __('admin.email_templates.key_footer'), 'tokens' => ['shop_name', 'shop_details'], 'has_subject' => false],
            'order_confirmation'       => ['label' => __('admin.email_templates.key_order_confirmation'), 'tokens' => ['shop_name', 'customer_name', 'order_number', 'order_items_table', 'bank_transfer_details', 'legal_info'], 'has_subject' => true],
            'order_notify_shop'        => ['label' => __('admin.email_templates.key_order_notify_shop'), 'tokens' => ['shop_name', 'order_number', 'customer_name', 'customer_email', 'shipping_address', 'payment_method', 'customer_notes', 'order_items_table', 'order_url'], 'has_subject' => true],
            'payment_problem_notify_shop' => ['label' => __('admin.email_templates.key_payment_problem_notify_shop'), 'tokens' => ['shop_name', 'order_number', 'problem', 'order_url'], 'has_subject' => true],
            'download_ready'           => ['label' => __('admin.email_templates.key_download_ready'), 'tokens' => ['shop_name', 'customer_name', 'order_number', 'download_files', 'download_url', 'download_terms'], 'has_subject' => true],
            'invoice_resend'           => ['label' => __('admin.email_templates.key_invoice_resend'), 'tokens' => ['shop_name', 'customer_name', 'order_number', 'invoice_number'], 'has_subject' => true],
            'order_status_update'      => ['label' => __('admin.email_templates.key_order_status_update'), 'tokens' => ['shop_name', 'order_number', 'status', 'tracking', 'admin_notes'], 'has_subject' => true],
            'registration_welcome'     => ['label' => __('admin.email_templates.key_registration_welcome'), 'tokens' => ['shop_name', 'customer_name', 'account_url'], 'has_subject' => true],
            'password_reset'           => ['label' => __('admin.email_templates.key_password_reset'), 'tokens' => ['shop_name', 'customer_name', 'reset_link'], 'has_subject' => true],
            'email_change_confirm'     => ['label' => __('admin.email_templates.key_email_change_confirm'), 'tokens' => ['shop_name', 'customer_name', 'confirm_link'], 'has_subject' => true],
            'email_changed'            => ['label' => __('admin.email_templates.key_email_changed'), 'tokens' => ['shop_name', 'customer_name', 'shop_email'], 'has_subject' => true],
            'account_deletion_warning' => ['label' => __('admin.email_templates.key_account_deletion_warning'), 'tokens' => ['shop_name', 'customer_name', 'deletion_date', 'login_url'], 'has_subject' => true],
            'license_keys' => ['label' => __('admin.email_templates.key_license_keys'), 'tokens' => ['shop_name', 'customer_name', 'order_number', 'license_keys', 'download_url'], 'has_subject' => true],
            'newsletter_confirm' => ['label' => __('admin.email_templates.key_newsletter_confirm'), 'tokens' => ['shop_name', 'confirm_url'], 'has_subject' => true],
            'newsletter' => ['label' => __('admin.email_templates.key_newsletter'), 'tokens' => ['shop_name', 'newsletter_subject', 'newsletter_content', 'unsubscribe_url'], 'has_subject' => true],
            'terms_changed' => ['label' => __('admin.email_templates.key_terms_changed'), 'tokens' => ['shop_name', 'customer_name', 'terms_url', 'what_to_do'], 'has_subject' => true],
            'company_request_notify_shop' => ['label' => __('admin.email_templates.key_company_request_notify_shop'), 'tokens' => ['shop_name', 'customer_name', 'company', 'vat_id', 'admin_url'], 'has_subject' => true],
            'company_approved' => ['label' => __('admin.email_templates.key_company_approved'), 'tokens' => ['shop_name', 'customer_name', 'company', 'login_url'], 'has_subject' => true],
            'company_rejected' => ['label' => __('admin.email_templates.key_company_rejected'), 'tokens' => ['shop_name', 'customer_name', 'company'], 'has_subject' => true],
            'quote_request_notify_shop' => ['label' => __('admin.email_templates.key_quote_request_notify_shop'), 'tokens' => ['shop_name', 'quote_number', 'customer_name', 'message', 'admin_url'], 'has_subject' => true],
            'quote_offered' => ['label' => __('admin.email_templates.key_quote_offered'), 'tokens' => ['shop_name', 'customer_name', 'quote_number', 'valid_until', 'answer', 'quote_url'], 'has_subject' => true],
            'quote_rejected' => ['label' => __('admin.email_templates.key_quote_rejected'), 'tokens' => ['shop_name', 'customer_name', 'quote_number', 'answer'], 'has_subject' => true],
            'payment_reminder' => ['label' => __('admin.email_templates.key_payment_reminder'), 'tokens' => ['shop_name', 'customer_name', 'order_number', 'order_date', 'order_total', 'days_since_order'], 'has_subject' => true],
            'contact_form_notify_shop' => ['label' => __('admin.email_templates.key_contact_form_notify_shop'), 'tokens' => ['shop_name', 'name', 'email', 'subject', 'message'], 'has_subject' => true],
            'contact_form_confirmation' => ['label' => __('admin.email_templates.key_contact_form_confirmation'), 'tokens' => ['shop_name', 'name'], 'has_subject' => true],
            'withdrawal_request_received' => ['label' => __('admin.email_templates.key_withdrawal_request_received'), 'tokens' => ['shop_name', 'customer_name', 'order_number', 'request_number', 'submitted_at', 'withdrawal_items', 'reason'], 'has_subject' => true],
            'withdrawal_request_notify_shop' => ['label' => __('admin.email_templates.key_withdrawal_request_notify_shop'), 'tokens' => ['shop_name', 'order_number', 'request_number', 'customer_name', 'customer_email', 'submitted_at', 'withdrawal_items', 'reason'], 'has_subject' => true],
            'withdrawal_request_approved' => ['label' => __('admin.email_templates.key_withdrawal_request_approved'), 'tokens' => ['shop_name', 'customer_name', 'order_number', 'admin_notes'], 'has_subject' => true],
            'withdrawal_request_rejected' => ['label' => __('admin.email_templates.key_withdrawal_request_rejected'), 'tokens' => ['shop_name', 'customer_name', 'order_number', 'admin_notes'], 'has_subject' => true],
            'rma_ticket_received' => ['label' => __('admin.email_templates.key_rma_ticket_received'), 'tokens' => ['shop_name', 'customer_name', 'order_number', 'product_name'], 'has_subject' => true],
            'rma_ticket_notify_shop' => ['label' => __('admin.email_templates.key_rma_ticket_notify_shop'), 'tokens' => ['shop_name', 'order_number', 'product_name', 'warranty_claim_type', 'defect_description'], 'has_subject' => true],
            'rma_ticket_status_update' => ['label' => __('admin.email_templates.key_rma_ticket_status_update'), 'tokens' => ['shop_name', 'order_number', 'status', 'resolution_notes'], 'has_subject' => true],
        ];
    }

    /**
     * Shows the template list, and - if a specific template key was requested via ?key= - loads that
     * template/language's current saved override (or blank defaults) into the edit form.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function index(Request $request): Response
    {
        // Only languages the shop currently has enabled are offered here (see
        // claude_architecture.md's i18n section on enabledLanguages() vs availableLanguages())
        // - editing a template for a disabled language wouldn't be useful.
        $availableLangs = I18n::enabledLanguages();
        $lang = (string)$request->get('lang', getSetting('default_language', 'en'));
        if (!array_key_exists($lang, $availableLangs)) {
            $lang = 'en';
        }

        $templateKeys = $this->templateKeysMeta();

        $editKey = $request->get('key');
        if ($editKey && !array_key_exists($editKey, $templateKeys)) {
            // Someone navigated to an unrecognized ?key= (typo, stale link, or
            // tampered URL) - bounce back rather than trying to render an edit
            // form for a template that doesn't exist.
            $this->flash('error', __('admin.email_templates.unknown_template'));
            return $this->redirect('/admin/email-templates');
        }

        $current = null;
        if ($editKey) {
            $stmt = $this->pdo->prepare('SELECT * FROM email_templates WHERE template_key = ? AND language = ? AND shop_id = ' . Shop::id());
            $stmt->execute([$editKey, $lang]);
            // If no row exists yet, this key/language combo has never been
            // customized - fall back to an empty shell so the edit form still
            // has something to bind to (the actual default wording lives
            // elsewhere, e.g. Mailer's built-in templates, and is used at send
            // time when no override row exists).
            $current = $stmt->fetch() ?: ['template_key' => $editKey, 'language' => $lang, 'subject' => '', 'body_html' => ''];
        }

        return $this->page($lang, $editKey, $current);
    }

    /**
     * Shows the list of templates and, if one is chosen, the form to edit it.
     *
     * @param string                    $lang    Language code, e.g. "de"
     * @param string|null               $editKey Key of the template being edited, null if none is
     * @param array<string, mixed>|null $current The template being edited, null if none is
     * @param string[]                  $errors  Messages to show
     * @return Response
     */
    private function page(string $lang, ?string $editKey, ?array $current, array $errors = []): Response
    {
        $availableLangs = I18n::enabledLanguages();
        $templateKeys = $this->templateKeysMeta();
        // [template_key][language] => whether somebody changed it
        $existing = [];
        foreach ($this->pdo->query('SELECT template_key, language, is_customized FROM email_templates WHERE shop_id = ' . Shop::id())->fetchAll() as $row) {
            $existing[$row['template_key']][$row['language']] = (bool)$row['is_customized'];
        }

        // The template being edited is null if only the list is shown.
        return $this->render('email_templates/index', [
            'lang'           => $lang,
            'availableLangs' => $availableLangs,
            'templateKeys'   => $templateKeys,
            'editKey'        => $editKey,
            'current'        => $current,
            'existing'       => $existing,
            'errors'         => $errors,
            'pageTitle'      => __('admin.email_templates'),
        ]);
    }

    /**
     * Saves (inserts or overwrites) one template's subject/body for a specific language.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function save(Request $request): Response
    {
        // Blocks a forged template-edit submission (CSRF) - see Controller::requireCsrf().
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }

        $availableLangs = I18n::enabledLanguages();
        $templateKeys = $this->templateKeysMeta();

        $key = (string)$request->post('template_key', '');
        $postLang = (string)$request->post('language', 'en');
        // Whitelist check: both the template key and the language must be ones
        // this installation actually knows about/has enabled - stops a
        // tampered form from writing rows for a made-up template key or a
        // disabled language.
        if (!array_key_exists($key, $templateKeys) || !array_key_exists($postLang, $availableLangs)) {
            $this->flash('error', __('admin.email_templates.invalid_template_or_lang'));
            return $this->redirect('/admin/email-templates');
        }

        $subject = trim((string)$request->post('subject', ''));
        $body = (string)$request->post('body_html', '');
        if ($errors = $this->outdated('email_template', $key, $postLang)) {
            return $this->page($postLang, $key, ['template_key' => $key, 'language' => $postLang, 'subject' => $subject, 'body_html' => $body], $errors);
        }
        // "Upsert" - one query either creates the first override for this
        // key/language pair or overwrites the existing one, keyed on
        // (template_key, language) presumably being a unique constraint in
        // the schema.
        $stmt = $this->pdo->prepare(
            'INSERT INTO email_templates (shop_id, template_key, language, subject, body_html, is_customized) VALUES (' . Shop::id() . ', ?, ?, ?, ?, 1)
             ON DUPLICATE KEY UPDATE is_customized = is_customized OR NOT (BINARY subject <=> BINARY VALUES(subject) AND BINARY body_html <=> BINARY VALUES(body_html)), subject = VALUES(subject), body_html = VALUES(body_html)'
        );
        $stmt->execute([$key, $postLang, $subject, $body]);

        $this->flash('success', __('admin.email_templates.flash_saved'));
        // Redirects back to the list with the just-edited language pre-selected
        // (?lang=...) so the admin lands back where they were instead of
        // resetting to the default language.
        return Response::redirect(adminUrl() . '/admin/email-templates?lang=' . urlencode($postLang));
    }
}
