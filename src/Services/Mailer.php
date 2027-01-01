<?php

namespace ShopRex\Services;

/**
 * Mailer with editable, multi-language templates.
 *
 * Every email is: {{_header}} + body_html (from email_templates, with
 * {{token}} substitution) + {{_footer}}. Header/footer and every
 * template's subject/body are editable in Admin -> Email Templates
 * per language, with English as the fallback whenever a language has no
 * override for a given key.
 *
 * Uses PHP's built-in mail() out of the box so the framework has zero
 * required dependencies. For real-world delivery (Gmail/SendGrid/Mailgun/
 * etc.) swap the transport in deliver() for SMTP - see README.md. Every
 * attempt (success or failure) is written to the email_log table.
 *
 * Static-methods-only by design (no per-request state, same as
 * Support\Slugger/Pagination) - CheckoutService and every controller that
 * sends an email call these send*()/render() entry points directly.
 */
final class Mailer
{
    /**
     * Raw send + log. Prefer the send*() convenience methods below, which
     * render a template first; this is also used directly by anything
     * that already has a fully-built subject/HTML body.
     *
     * Never throws: an email that can't be sent must not undo or hide what
     * it is about (an order, a registration, a warranty ticket). Callers
     * get false, and the reason is in email_log.
     */
    public static function send(?string $to, string $subject, string $htmlBody, string $template, ?int $orderId = null, ?string $attachmentPath = null, ?string $attachmentName = null, ?string $replyTo = null): bool
    {
        try {
            [$success, $error] = self::deliver((string)$to, $subject, $htmlBody, $attachmentPath, $attachmentName, $replyTo);
        } catch (\Throwable $e) {
            [$success, $error] = [false, $e->getMessage()];
        }
        if (!$success) {
            error_log("shopRex: email \"$template\" was not sent: $error");
        }

        // Every attempt is logged, success or failure - $template/$orderId
        // are just metadata for the admin's email log, not part of the
        // message itself.
        try {
            $stmt = db()->prepare(
                'INSERT INTO email_log (recipient, subject, template, order_id, status, error_message)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([mb_substr((string)$to, 0, 190), mb_substr($subject, 0, 255), $template, $orderId, $success ? 'sent' : 'failed', $error === null ? null : mb_substr($error, 0, 500)]);
        } catch (\Throwable $e) {
            error_log('shopRex: could not write to email_log: ' . $e->getMessage());
        }

        return $success;
    }

    /**
     * Who the emails come from. MAIL_FROM wins if it was configured (config
     * or environment); otherwise the address from Admin -> Settings is used
     * instead of the example address nobody can reply to.
     */
    private static function sender(): string
    {
        $shopEmail = trim((string)getSetting('shop_email', ''));
        return MAIL_FROM === 'shop@example.com' && filter_var($shopEmail, FILTER_VALIDATE_EMAIL) ? $shopEmail : MAIL_FROM;
    }

    /**
     * The actual transport call - builds the message, hands it to PHP's
     * built-in mail() and returns [success, error message or null].
     *
     * Every message has a plain-text and an HTML version (spam filters and
     * text-only mail programs expect both). All bodies are encoded as
     * quoted-printable: mail servers may cut lines longer than 998
     * characters, and an order table easily is one.
     */
    private static function deliver(string $to, string $subject, string $htmlBody, ?string $attachmentPath, ?string $attachmentName, ?string $replyTo = null): array
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return [false, 'No valid recipient address.'];
        }
        $attachment = null;
        if ($attachmentPath !== null) {
            $attachment = is_file($attachmentPath) ? file_get_contents($attachmentPath) : false;
            if ($attachment === false) {
                return [false, 'The attachment could not be read: ' . basename($attachmentPath)];
            }
        }

        $from = self::sender();
        $shopName = trim((string)preg_replace('/[\r\n]+/', ' ', (string)getSetting('shop_name', MAIL_FROM_NAME)));
        // Mail headers are ASCII only - umlauts etc. need encoding.
        $headers = [
            'From: ' . self::encodeName($shopName, 6) . ' <' . $from . '>',
            'Date: ' . date('r'),
            'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . (substr((string)strrchr($from, '@'), 1) ?: 'localhost') . '>',
            // Asks holiday replies and the like not to answer.
            'Auto-Submitted: auto-generated',
            'MIME-Version: 1.0',
        ];
        // Notifications to the shop carry the customer's address here, so
        // "reply" reaches the customer; everything else can be answered to
        // the shop. Validated because it ends up in a raw mail header.
        $replyTo ??= (string)getSetting('shop_email', '');
        if ($replyTo !== $from && $replyTo !== 'shop@example.com' && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
            $headers[] = 'Reply-To: ' . $replyTo;
        }

        $part = fn (string $type, string $content) => "Content-Type: $type; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n"
            . quoted_printable_encode((string)preg_replace('/\r\n|\r|\n/', "\r\n", $content)) . "\r\n";
        // Random, so a boundary can't occur inside the parts themselves.
        $boundary = 'shopRex-' . bin2hex(random_bytes(12));
        $type = 'multipart/alternative; boundary="' . $boundary . '"';
        $body = "--$boundary\r\n" . $part('text/plain', self::plainText($htmlBody))
            . "--$boundary\r\n" . $part('text/html', $htmlBody)
            . "--$boundary--\r\n";

        if ($attachment !== null) {
            $name = preg_replace('/[^A-Za-z0-9._-]+/', '-', $attachmentName ?: 'invoice.pdf');
            $outer = 'shopRex-' . bin2hex(random_bytes(12));
            $body = "--$outer\r\nContent-Type: $type\r\n\r\n$body"
                . "--$outer\r\n"
                . "Content-Type: application/pdf; name=\"$name\"\r\n"
                . "Content-Transfer-Encoding: base64\r\n"
                . "Content-Disposition: attachment; filename=\"$name\"\r\n\r\n"
                . chunk_split(base64_encode($attachment))
                . "--$outer--\r\n";
            $type = 'multipart/mixed; boundary="' . $outer . '"';
        }
        $headers[] = 'Content-Type: ' . $type;

        $subject = mb_encode_mimeheader((string)preg_replace('/[\r\n]+/', ' ', $subject), 'UTF-8', 'B', "\r\n", 9);
        // @ suppresses PHP's own warning - the reason ends up in email_log instead.
        error_clear_last();
        if (@mail($to, $subject, $body, implode("\r\n", $headers))) {
            return [true, null];
        }
        return [false, error_get_last()['message'] ?? 'mail() returned false (no local MTA configured?)'];
    }

    /** A display name for a mail header: encoded if it isn't ASCII, otherwise quoted, since e.g. a comma would start a second address. */
    private static function encodeName(string $name, int $indent): string
    {
        return preg_match('/[^\x20-\x7e]/', $name)
            ? mb_encode_mimeheader($name, 'UTF-8', 'B', "\r\n", $indent)
            : '"' . addcslashes($name, '"\\') . '"';
    }

    /** The plain-text version of an HTML email: same words, links written out, table rows on lines of their own. */
    public static function plainText(string $html): string
    {
        $text = (string)preg_replace('~<(style|script|head)\b.*?</\1>~is', '', $html);
        $text = (string)preg_replace('/\s+/', ' ', $text);
        $text = (string)preg_replace_callback('~<a\b[^>]*?href=(["\'])(.*?)\1[^>]*>(.*?)</a>~i', function ($m) {
            $label = trim(strip_tags($m[3]));
            return $label === '' || $label === $m[2] ? $m[2] : "$label: $m[2]";
        }, $text);
        $text = (string)preg_replace('~<li\b[^>]*>~i', "\n- ", $text);
        $text = (string)preg_replace('~</t[dh]>\s*<t[dh]\b[^>]*>~i', '  |  ', $text);
        $text = (string)preg_replace('~</(p|h[1-6]|table|ul|ol|div)>~i', "\n\n", $text);
        $text = (string)preg_replace('~<br\b[^>]*>|</tr>~i', "\n", $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = (string)preg_replace('/[ \t]*\n[ \t]*/', "\n", $text);
        return trim((string)preg_replace('/\n{3,}/', "\n\n", $text)) . "\n";
    }

    /**
     * Fetch a template row for $key, preferring $language and falling back
     * to English, then to an empty stand-in so a missing template never
     * fatals - it just sends a mostly-blank (still logged) email.
     */
    private static function getTemplate(string $key, string $language): array
    {
        $stmt = db()->prepare('SELECT * FROM email_templates WHERE template_key = ? AND language = ?');
        $stmt->execute([$key, $language]);
        $row = $stmt->fetch();
        if ($row) {
            return $row;
        }
        // Requested language has no override for this template - fall back
        // to the English row (every template is expected to have one).
        if ($language !== 'en') {
            $stmt->execute([$key, 'en']);
            $row = $stmt->fetch();
            if ($row) {
                return $row;
            }
        }
        // Neither the requested language nor English has this template at
        // all - return a blank stand-in rather than null/throwing, so
        // render() below can still produce a (mostly empty) email instead
        // of a fatal error.
        return ['subject' => '', 'body_html' => ''];
    }

    /**
     * Replaces every {{name}} placeholder in $text with its value from
     * $vars; one that nobody filled (e.g. an admin's typo) is removed. All
     * in a single pass, so a value that happens to contain "{{...}}" - a
     * customer may write that in the contact form - is left as it is.
     */
    private static function applyTokens(string $text, array $vars): string
    {
        return (string)preg_replace_callback('/\{\{([a-z0-9_]+)\}\}/i', fn ($m) => (string)($vars[$m[1]] ?? ''), $text);
    }

    /**
     * Render $key in $language: header + body (with tokens applied to both
     * subject and body) + footer. Any {{token}} left over after $vars is
     * applied (e.g. an admin typo) is simply removed rather than shown raw.
     */
    public static function render(string $key, string $language, array $vars = []): array
    {
        // Every template can reference {{shop_name}} without every caller
        // having to remember to pass it in - merged in first so an
        // explicit entry in $vars (if any) would still win via array_merge's
        // "later array wins" rule, though no caller currently overrides it.
        $vars = array_merge(['shop_name' => e((string)getSetting('shop_name', SITE_NAME))], $vars);

        $template = self::getTemplate($key, $language);
        // '_header'/'_footer' are special template_key rows (not a real
        // email on their own) shared by every message - editable once in
        // Admin -> Email Templates rather than duplicated into each template.
        $header = self::getTemplate('_header', $language)['body_html'] ?? '';
        $footer = self::getTemplate('_footer', $language)['body_html'] ?? '';

        // Token values are HTML-escaped for the body; a subject line is plain
        // text, so entities are turned back into characters - and line
        // breaks removed, which would otherwise start a new mail header.
        $subject = html_entity_decode(self::applyTokens($template['subject'] ?? '', $vars), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $subject = trim((string)preg_replace('/[\r\n]+/', ' ', $subject));
        // Final email body is always header + this template's body + footer,
        // each with {{token}} substitution applied independently.
        $body = self::applyTokens($header, $vars)
            . self::applyTokens($template['body_html'] ?? '', $vars)
            . self::applyTokens($footer, $vars);

        // Wrap the assembled body in a minimal, inline-styled HTML shell -
        // inline CSS is used throughout because most email clients strip
        // <style> blocks / external stylesheets.
        $html = '<!doctype html><html lang="' . e($language) . '"><head><meta charset="utf-8"><title>' . e($subject) . '</title></head><body style="font-family: Arial, sans-serif; color:#222; background:#f5f5f5; padding:24px;">'
            . '<div style="max-width:600px;margin:0 auto;background:#fff;border-radius:8px;overflow:hidden;">' . $body . '</div>'
            . '</body></html>';

        return ['subject' => $subject, 'html' => $html];
    }

    /**
     * Builds the HTML order-items table + totals summary that fills the
     * {{order_items_table}} token in the order_confirmation template.
     * Column headers/labels reuse the exact same translation keys as the
     * storefront order confirmation page (src/Views/storefront/order/
     * confirmation.php), via the global __() helper, so the wording a
     * customer sees on-screen right after checkout matches what lands in
     * their inbox a moment later. __() renders in the current language, so
     * callers wrap this in I18n::withLanguage() with the order's own.
     */
    private static function renderOrderItemsTable(array $order, array $items): string
    {
        $rows = '';
        foreach ($items as $item) {
            // Chosen option combination (if any) shown as a small grey
            // subtitle under the product name, same idea as the invoice PDF.
            $option = $item['option_summary'] ? '<br><small style="color:#666;">' . e($item['option_summary']) . '</small>' : '';
            $rows .= '<tr style="border-bottom:1px solid #e5e7eb;">'
                . '<td style="padding:8px 4px;">' . e($item['product_name']) . $option . '</td>'
                . '<td style="padding:8px 4px;">' . (int)$item['quantity'] . '</td>'
                . '<td style="padding:8px 4px;text-align:right;">' . formatPrice((float)$item['total_price']) . '</td>'
                . '</tr>';
        }

        // Same "Shipping (Method Name)" pattern as the storefront cart/
        // checkout pages - only appends the method name when one's known.
        $shippingLabel = e(__('common.shipping')) . (!empty($order['shipping_method_name']) ? ' (' . e($order['shipping_method_name']) . ')' : '');

        return '<table style="width:100%;border-collapse:collapse;margin-top:16px;">'
            . '<thead><tr style="text-align:left;border-bottom:2px solid #e5e7eb;"><th style="padding:8px 4px;">' . e(__('order.item')) . '</th><th style="padding:8px 4px;">' . e(__('common.quantity')) . '</th><th style="padding:8px 4px;text-align:right;">' . e(__('common.price')) . '</th></tr></thead>'
            . '<tbody>' . $rows . '</tbody></table>'
            . '<table style="width:100%;margin-top:12px;">'
            . '<tr><td>' . e(__('common.subtotal')) . '</td><td style="text-align:right;">' . formatPrice((float)$order['subtotal']) . '</td></tr>'
            . ($order['coupon_code'] ? '<tr><td>' . e(__('coupon.discount', ['code' => $order['coupon_code']])) . '</td><td style="text-align:right;">' . ((float)$order['discount_total'] > 0 ? '-' . formatPrice((float)$order['discount_total']) : e(__('coupon.free_shipping'))) . '</td></tr>' : '')
            . '<tr><td>' . $shippingLabel . '</td><td style="text-align:right;">' . formatPrice((float)$order['shipping_cost']) . '</td></tr>'
            . '<tr><td>' . e(__('common.tax')) . '</td><td style="text-align:right;">' . formatPrice((float)$order['tax_total']) . '</td></tr>'
            . '<tr style="font-weight:bold;font-size:16px;"><td style="padding-top:8px;">' . e(__('common.total')) . '</td><td style="text-align:right;padding-top:8px;">' . formatPrice((float)$order['total']) . '</td></tr>'
            . '</table>';
    }

    /**
     * Sends the order confirmation email right after checkout completes,
     * with the PDF invoice attached when one already exists for this
     * order. Bank-transfer/invoice payment methods get their payment
     * instructions inlined into the email since there's no external
     * payment page to send the customer to.
     */
    public static function sendOrderConfirmation(array $order, array $items): bool
    {
        $lang = $order['language'] ?? 'en';
        return I18n::withLanguage($lang, fn () => self::orderConfirmation($order, $items, $lang));
    }

    private static function orderConfirmation(array $order, array $items, string $lang): bool
    {
        // Reuses the existing {{bank_transfer_details}} template token for
        // both payment methods that get no gateway redirect (bank transfer
        // and invoice) - avoids needing a second token in every language's
        // order_confirmation template row (see sql/schema.sql email_templates seed).
        // Same translation keys (and the same {amount}-token phrasing) as
        // the equivalent block on the storefront order confirmation page
        // (src/Views/storefront/order/confirmation.php).
        $bankDetails = '';
        if ($order['payment_method'] === 'bank_transfer') {
            $bankDetails = '<div style="background:#f3f4f6;border-radius:6px;padding:16px;margin-top:12px;">'
                . '<p style="margin:0 0 8px;font-weight:bold;">' . e(__('order.bank_transfer_instructions', ['amount' => formatPrice((float)$order['total'])])) . '</p>'
                . '<p style="margin:0;">' . e(__('order.bank_account_holder')) . ': ' . e(getSetting('bank_account_holder', BANK_ACCOUNT_HOLDER)) . '<br>' . e(__('order.bank_iban')) . ': ' . e(getSetting('bank_iban', BANK_IBAN))
                . '<br>' . e(__('order.bank_bic')) . ': ' . e(getSetting('bank_bic', BANK_BIC)) . '<br>' . e(__('order.bank_name')) . ': ' . e(getSetting('bank_name', BANK_NAME)) . '<br>' . e(__('order.bank_reference')) . ': ' . e($order['order_number']) . '<br><br>' . e(__('order.will_ship_on_payment')) . '</p></div>';
        } elseif ($order['payment_method'] === 'invoice') {
            $bankDetails = '<div style="background:#f3f4f6;border-radius:6px;padding:16px;margin-top:12px;">'
                . '<p style="margin:0;">' . e(__('order.invoice_instructions')) . '</p></div>';
        }

        $rendered = self::render('order_confirmation', $lang, [
            'customer_name'         => e(trim($order['shipping_name'] ?? '')),
            'order_number'          => $order['order_number'],
            'order_items_table'     => self::renderOrderItemsTable($order, $items),
            'bank_transfer_details' => $bankDetails,
        ]);

        // Attach the order's invoice PDF if one has already been generated
        // (InvoiceGenerator runs before this in the checkout flow) and the
        // file still exists on disk - silently sends without an attachment
        // otherwise, since a missing invoice shouldn't block the order
        // confirmation from going out at all.
        $invoicePath = null;
        $invoiceName = null;
        $stmt = db()->prepare('SELECT * FROM invoices WHERE order_id = ? LIMIT 1');
        $stmt->execute([$order['id']]);
        $invoice = $stmt->fetch();
        // No matching row (e.g. InvoiceGenerator failed earlier and was
        // already error_log()'d by CheckoutService) or the file's gone
        // missing from disk - either way, a missing invoice shouldn't
        // block the order confirmation itself from going out.
        if ($invoice && ($path = InvoiceGenerator::file($invoice))) {
            $invoicePath = $path;
            $invoiceName = $invoice['invoice_number'] . '.pdf';
        }

        return self::send($order['customer_email'], $rendered['subject'], $rendered['html'], 'order_confirmation', (int)$order['id'], $invoicePath, $invoiceName);
    }

    /**
     * Re-sends an order's already-generated invoice PDF to the customer -
     * an explicit admin action (Admin -> Orders -> [order] -> "Resend
     * Invoice Email"), distinct from the automatic copy
     * sendOrderConfirmation() attaches right after checkout.
     */
    public static function sendInvoiceEmail(array $order, array $invoice): bool
    {
        $lang = $order['language'] ?? 'en';
        $rendered = self::render('invoice_resend', $lang, [
            'customer_name'  => e(trim($order['shipping_name'] ?? '')),
            'order_number'   => $order['order_number'],
            'invoice_number' => $invoice['invoice_number'],
        ]);

        return self::send(
            $order['customer_email'],
            $rendered['subject'],
            $rendered['html'],
            'invoice_resend',
            (int)$order['id'],
            InvoiceGenerator::file($invoice) ?? INVOICE_DIR . $invoice['pdf_path'],
            $invoice['invoice_number'] . '.pdf'
        );
    }

    /**
     * Sends a "your order is still unpaid" reminder - Services\PaymentReminderService
     * is the only caller (both the automatic cron path and the manual
     * "Send Reminder Now" admin action go through it, never this method
     * directly), which is also what stamps orders.payment_reminder_sent_at
     * afterwards.
     */
    public static function sendPaymentReminder(array $order, int $daysSinceOrder): bool
    {
        $lang = $order['language'] ?? 'en';
        $rendered = self::render('payment_reminder', $lang, [
            'customer_name'    => e(trim($order['shipping_name'] ?? '')),
            'order_number'     => $order['order_number'],
            'order_date'       => I18n::formatLocalDate((string)$order['created_at'], false, $lang),
            'order_total'      => formatPrice((float)$order['total']),
            'days_since_order' => $daysSinceOrder,
        ]);
        return self::send($order['customer_email'], $rendered['subject'], $rendered['html'], 'payment_reminder', (int)$order['id']);
    }

    /** Notifies a customer that their order's status changed (e.g. "shipped") - includes any admin-written note verbatim, HTML-escaped with line breaks preserved. */
    public static function sendOrderStatusUpdate(array $order): bool
    {
        $lang = $order['language'] ?? 'en';
        // nl2br() turns the admin's plain-text newlines into <br> tags so
        // multi-line notes still look right in HTML email; e() escapes the
        // note's actual text first so an admin's note can't inject markup.
        $notes = !empty($order['admin_notes']) ? '<p>' . nl2br(e($order['admin_notes'])) . '</p>' : '';
        $tracking = \ShopRex\Models\Order::trackingHtml($order['tracking_carrier'] ?? null, $order['tracking_number'] ?? null);
        $rendered = self::render('order_status_update', $lang, [
            'order_number' => $order['order_number'],
            'status'       => e(I18n::label($order['status'], $lang)),
            'tracking'     => $tracking !== '' ? '<p>' . e(I18n::t('order.tracking', [], $lang)) . ': ' . $tracking . '</p>' : '',
            'admin_notes'  => $notes,
        ]);
        return self::send($order['customer_email'], $rendered['subject'], $rendered['html'], 'order_status_update', (int)$order['id']);
    }

    /** Sends the "welcome, here's your account" email right after a new customer registers. Returns false without sending if the customer id doesn't exist. */
    public static function sendRegistrationWelcome(int $customerId): bool
    {
        $stmt = db()->prepare('SELECT * FROM customers WHERE id = ?');
        $stmt->execute([$customerId]);
        $customer = $stmt->fetch();
        if (!$customer) {
            return false;
        }

        $rendered = self::render('registration_welcome', $customer['language'] ?? 'en', [
            'customer_name' => e($customer['first_name']),
            'account_url'   => rtrim(SITE_URL, '/') . '/account',
        ]);
        return self::send($customer['email'], $rendered['subject'], $rendered['html'], 'registration_welcome');
    }

    /** Sends a "click here to reset your password" email containing a one-time reset link built from $token (already generated/stored by the caller). */
    public static function sendPasswordReset(array $customer, string $token, string $page = '/reset-password'): bool
    {
        // urlencode() so a token containing URL-unsafe characters can't
        // break the query string it's embedded in.
        $resetLink = rtrim(SITE_URL, '/') . $page . '?token=' . urlencode($token);
        $rendered = self::render('password_reset', $customer['language'] ?? 'en', [
            'customer_name' => e($customer['first_name']),
            'reset_link'    => $resetLink,
        ]);
        return self::send($customer['email'], $rendered['subject'], $rendered['html'], 'password_reset');
    }

    /** Link to the new address that makes it the account's address. */
    public static function sendEmailChange(array $customer, string $newEmail, string $token): bool
    {
        $rendered = self::render('email_change_confirm', $customer['language'] ?? 'en', [
            'customer_name' => e($customer['first_name']),
            'confirm_link'  => rtrim(SITE_URL, '/') . '/account/email/confirm?token=' . urlencode($token),
        ]);
        return self::send($newEmail, $rendered['subject'], $rendered['html'], 'email_change_confirm');
    }

    /** Tells the previous address, in case somebody else did it. $customer is the row from before the change. */
    public static function sendEmailChanged(array $customer): bool
    {
        $rendered = self::render('email_changed', $customer['language'] ?? 'en', [
            'customer_name' => e($customer['first_name']),
            'shop_email'    => e((string)getSetting('shop_email', ADMIN_EMAIL)),
        ]);
        return self::send($customer['email'], $rendered['subject'], $rendered['html'], 'email_changed');
    }

    /** Sends the GDPR inactivity-deletion warning email (see Services\GdprService::runInactivityCleanup()) telling a customer their account will be erased on $deletionDate unless they log back in. */
    public static function sendAccountDeletionWarning(array $customer, string $deletionDate): bool
    {
        $rendered = self::render('account_deletion_warning', $customer['language'] ?? 'en', [
            'customer_name' => e($customer['first_name']),
            'deletion_date' => $deletionDate,
            'login_url'     => rtrim(SITE_URL, '/') . '/login',
        ]);
        return self::send($customer['email'], $rendered['subject'], $rendered['html'], 'account_deletion_warning');
    }

    /** Notifies the shop itself (new contact message, withdrawal, warranty ticket) - in the shop's language, not in the one the customer happens to browse in. "Reply" goes to the customer. */
    public static function notifyShop(string $template, array $vars, ?string $replyTo, ?int $orderId = null): bool
    {
        $rendered = self::render($template, self::shopLanguage(), $vars);
        return self::send((string)getSetting('shop_email', ADMIN_EMAIL), $rendered['subject'], $rendered['html'], $template, $orderId, replyTo: $replyTo);
    }

    public static function shopLanguage(): string
    {
        return (string)getSetting('default_language', 'en');
    }
}
