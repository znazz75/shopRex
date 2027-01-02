<?php

namespace ShopRex\Services;

use ShopRex\Core\Registry;
use ShopRex\Models\Page;
use ShopRex\Support\ShopDetails;
use PHPMailer\PHPMailer\Exception as MailException;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Mailer with editable, multi-language templates.
 *
 * Every email is: {{_header}} + body_html (from email_templates, with
 * {{token}} substitution) + {{_footer}}. Header/footer and every
 * template's subject/body are editable in Admin -> Email Templates
 * per language, with English as the fallback whenever a language has no
 * override for a given key.
 *
 * PHPMailer (src/vendor/phpmailer/) sends them, through the mail server from
 * Admin -> Settings or, without one, PHP's mail(). Every attempt (success or
 * failure) is written to the email_log table.
 *
 * Static-methods-only by design (no per-request state, same as
 * Support\Slugger/Pagination) - CheckoutService and every controller that
 * sends an email call these send*()/render() entry points directly.
 */
final class Mailer
{
    /** How long email_log is kept. At least a week, because the dashboard counts the failed emails of the last 7 days. */
    public const LOG_DAYS = 90;
    public const LOG_MIN_DAYS = 7;
    public const LOG_MAX_DAYS = 365;

    /**
     * Raw send + log. Prefer the send*() convenience methods below, which
     * render a template first; this is also used directly by anything
     * that already has a fully-built subject/HTML body.
     *
     * Never throws: an email that can't be sent must not undo or hide what
     * it is about (an order, a registration, a warranty ticket). Callers
     * get false, and the reason is in email_log.
     *
     * @param string|null $to             Address of the recipient
     * @param string      $subject        Subject of the email
     * @param string      $htmlBody       The content as HTML
     * @param string      $template       Key of the template, for the log
     * @param int|null    $orderId        Id of the order it belongs to, null for none
     * @param string|null $attachmentPath Path of the file to attach, null for none
     * @param string|null $attachmentName Name the recipient sees for the attached file
     * @param string|null $replyTo        Address that answers go to, null for the sender's
     * @param string|null $unsubscribeUrl Where the reader can leave the newsletter, null for other emails
     * @return bool
     */
    public static function send(?string $to, string $subject, string $htmlBody, string $template, ?int $orderId = null, ?string $attachmentPath = null, ?string $attachmentName = null, ?string $replyTo = null, ?string $unsubscribeUrl = null): bool
    {
        // Staff read the reason of a failure, not the customer whose language may be in use here
        $errorLanguage = $template === 'test' ? I18n::current() : (string)getSetting('default_language', 'en');
        try {
            [$success, $error] = self::deliver((string)$to, $subject, $htmlBody, $attachmentPath, $attachmentName, $replyTo, $errorLanguage, $unsubscribeUrl);
        } catch (\Throwable $e) {
            [$success, $error] = [false, $e->getMessage()];
        }
        if (!$success) {
            \ShopRex\Support\ErrorLog::write("email \"$template\" was not sent: $error");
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
            \ShopRex\Support\ErrorLog::write('could not write to email_log', $e);
        }
        try {
            self::purgeLog();
        } catch (\Throwable $e) {
            \ShopRex\Support\ErrorLog::write('could not delete old entries of email_log', $e);
        }

        return $success;
    }

    /**
     * The log holds email addresses, so entries are deleted after
     * `email_log_days`: after every email and in cron:gdpr. Failed payment
     * reminders of an unpaid order only lose their contents, because
     * PaymentReminderService counts them to know when to give up.
     *
     * @return int Number of entries deleted
     */
    public static function purgeLog(): int
    {
        $days = min(self::LOG_MAX_DAYS, max(self::LOG_MIN_DAYS, (int)getSetting('email_log_days', (string)self::LOG_DAYS)));
        $old = "created_at < NOW() - INTERVAL $days DAY";
        // Asked first: reading doesn't make emails sent at the same moment wait.
        if (!db()->query("SELECT 1 FROM email_log WHERE $old LIMIT 1")->fetchColumn()) {
            return 0;
        }
        $counted = "l.template = 'payment_reminder' AND l.status = 'failed' AND o.payment_status = 'pending' AND o.status NOT IN ('cancelled', 'refunded')";
        db()->exec("UPDATE email_log l JOIN orders o ON o.id = l.order_id SET l.recipient = '', l.subject = '', l.error_message = NULL WHERE l.$old AND l.recipient <> '' AND $counted");
        return (int)db()->exec("DELETE l FROM email_log l LEFT JOIN orders o ON o.id = l.order_id WHERE l.$old AND NOT COALESCE($counted, FALSE)");
    }

    /**
     * Who the emails come from. MAIL_FROM wins if it was configured (config
     * or environment); otherwise the address from Admin -> Settings is used
     * instead of the example address nobody can reply to.
     *
     * @return string
     */
    private static function sender(): string
    {
        $shopEmail = trim((string)getSetting('shop_email', ''));
        return MAIL_FROM === 'shop@example.com' && filter_var($shopEmail, FILTER_VALIDATE_EMAIL) ? $shopEmail : MAIL_FROM;
    }

    /**
     * Builds the message with PHPMailer and hands it to the mail server from
     * Admin -> Settings or, without one, to PHP's mail(). Returns
     * [success, error message or null].
     *
     * Every message has a plain-text and an HTML version (spam filters and
     * text-only mail programs expect both).
     *
     * @param string      $to             Address of the recipient
     * @param string      $subject        Subject of the email
     * @param string      $htmlBody       The content as HTML
     * @param string|null $attachmentPath Path of the file to attach, null for none
     * @param string|null $attachmentName Name the recipient sees for the attached file
     * @param string|null $replyTo        Address that answers go to, null for the sender's
     * @param string      $errorLanguage  Language for error messages
     * @param string|null $unsubscribeUrl See send()
     * @return array{0: bool, 1: string|null}
     */
    private static function deliver(string $to, string $subject, string $htmlBody, ?string $attachmentPath, ?string $attachmentName, ?string $replyTo, string $errorLanguage, ?string $unsubscribeUrl = null): array
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return [false, I18n::t('mail_error.no_recipient', [], $errorLanguage)];
        }
        $attachment = null;
        if ($attachmentPath !== null) {
            $attachment = is_file($attachmentPath) ? file_get_contents($attachmentPath) : false;
            if ($attachment === false) {
                return [false, I18n::t('mail_error.attachment', ['file' => basename($attachmentPath)], $errorLanguage)];
            }
        }

        $from = self::sender();
        $mail = self::mailer($errorLanguage);
        self::useServer($mail);
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        // Mail servers may cut lines longer than 998 characters, and an order
        // table easily is one.
        $mail->Encoding = PHPMailer::ENCODING_QUOTED_PRINTABLE;
        $mail->XMailer = null; // nobody needs to know which version runs here
        $mail->setFrom($from, (string)getSetting('shop_name', MAIL_FROM_NAME), false);
        $mail->addAddress($to);
        $mail->MessageID = '<' . bin2hex(random_bytes(16)) . '@' . (substr((string)strrchr($from, '@'), 1) ?: 'localhost') . '>';
        // Asks holiday replies and the like not to answer.
        $mail->addCustomHeader('Auto-Submitted', 'auto-generated');
        if ($unsubscribeUrl !== null) { // mail programs show a button for it then (RFC 8058)
            $mail->addCustomHeader('List-Unsubscribe', "<$unsubscribeUrl>");
            $mail->addCustomHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
        }
        // Notifications to the shop carry the customer's address here, so
        // "reply" reaches the customer; everything else can be answered to
        // the shop.
        $replyTo ??= (string)getSetting('shop_email', '');
        if ($replyTo !== $from && $replyTo !== 'shop@example.com' && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
            $mail->addReplyTo($replyTo);
        }
        $mail->Subject = trim((string)preg_replace('/[\r\n]+/', ' ', $subject));
        $mail->isHTML();
        $mail->Body = $htmlBody;
        $mail->AltBody = self::plainText($htmlBody);
        if ($attachment !== null) {
            $mail->addStringAttachment($attachment, (string)preg_replace('/[^A-Za-z0-9._-]+/', '-', $attachmentName ?: 'invoice.pdf'), PHPMailer::ENCODING_BASE64, 'application/pdf');
            // An invoice for an authority comes with its data as a file, see InvoiceGenerator.
            $xmlPath = substr((string)$attachmentPath, 0, -4) . '.xml';
            if (is_file($xmlPath)) {
                $mail->addAttachment($xmlPath, '', PHPMailer::ENCODING_BASE64, 'application/xml');
            }
        }

        error_clear_last();
        try {
            $mail->send();
            return [true, null];
        } catch (MailException $e) {
            // mail() itself only says "no"; PHP's own warning knows more.
            return [false, $e->getMessage() . ($mail->Mailer === 'mail' ? ' ' . (error_get_last()['message'] ?? I18n::t('mail_error.no_local_server', [], $errorLanguage)) : '')];
        }
    }

    /**
     * The mail server: Admin -> Settings first, then SMTP_* in the
     * configuration. All values come from the same place, so a password never
     * goes to a server it wasn't entered for.
     *
     * @param PHPMailer $mail The email being built
     * @return void
     */
    private static function useServer(PHPMailer $mail): void
    {
        $server = trim((string)getSetting('smtp_host', '')) !== ''
            ? array_map(fn ($key) => (string)getSetting("smtp_$key", ''), ['host' => 'host', 'port' => 'port', 'encryption' => 'encryption', 'user' => 'user', 'password' => 'password'])
            : ['host' => SMTP_HOST, 'port' => SMTP_PORT, 'encryption' => SMTP_ENCRYPTION, 'user' => SMTP_USER, 'password' => SMTP_PASS];
        // No server set: PHPMailer then uses PHP's own mail().
        if ($server['host'] === '') {
            return;
        }
        // Port 587 with STARTTLS is what most providers expect. "none" really means none, so
        // PHPMailer must not try encryption on its own.
        $mail->isSMTP();
        $mail->Host = $server['host'];
        $mail->Port = (int)$server['port'] ?: 587;
        $mail->SMTPSecure = ['ssl' => PHPMailer::ENCRYPTION_SMTPS, 'none' => ''][$server['encryption']] ?? PHPMailer::ENCRYPTION_STARTTLS;
        $mail->SMTPAutoTLS = $server['encryption'] !== 'none';
        // Sign in only if there is a user name.
        $mail->SMTPAuth = $server['user'] !== '';
        $mail->Username = $server['user'];
        $mail->Password = $server['password'];
        $mail->Hostname = (string)parse_url(SITE_URL, PHP_URL_HOST);
        // Customers wait for this: a dead server must not hold up an order for minutes.
        $mail->Timeout = 10;
        $mail->getSMTPInstance()->Timelimit = 20;
    }

    /**
     * PHPMailer with its error messages in this language. Problems are thrown, send() logs them.
     *
     * @param string $language Language code, e.g. "de"
     * @return PHPMailer
     */
    private static function mailer(string $language): PHPMailer
    {
        $mail = new class (true) extends PHPMailer {
            /**
             * Leaves addresses in headers as they are. PHPMailer would encode long ones, and then
             * mail programs don't find the button for leaving the newsletter.
             *
             * @param string $str      Value of the header
             * @param string $position What kind of value it is
             * @return string
             */
            public function encodeHeader($str, $position = 'text')
            {
                return preg_match('~^<https?://[!-;=?-\~]+>$~', $str) ? $str : parent::encodeHeader($str, $position);
            }

            /**
             * Puts PHPMailer's error messages into the reader's language. $text is
             * a function that returns the text for a key.
             *
             * @param callable(string): string $text Gets the key of a message, returns its text
             * @return void
             */
            public static function translate(callable $text): void
            {
                self::setLanguage('en');
                foreach (array_keys(self::$language) as $key) {
                    $translated = $text("mail_error.$key");
                    self::$language[$key] = $translated === "mail_error.$key" ? self::$language[$key] : $translated;
                }
            }
        };
        $mail::translate(fn (string $key) => I18n::t($key, [], $language));
        return $mail;
    }

    /**
     * A complete HTML document around a short text that has no template.
     *
     * @param string $html The HTML
     * @return string
     */
    public static function page(string $html): string
    {
        return '<!doctype html><html lang="' . I18n::current() . '"><head><meta charset="utf-8"></head><body style="font-family: Arial, sans-serif;">' . $html . '</body></html>';
    }

    /**
     * The plain-text version of an HTML email: same words, links written out, table rows on lines of their own.
     *
     * @param string $html The HTML
     * @return string
     */
    public static function plainText(string $html): string
    {
        // The language decides how a colon is written, e.g. with a space before it in French.
        $language = preg_match('~<html\b[^>]*\blang="([a-z]+)~i', $html, $m) ? $m[1] : null;
        // Remove what nobody reads, and make every line break a space, as a browser does.
        $text = (string)preg_replace('~<(style|script|head)\b.*?</\1>~is', '', $html);
        $text = (string)preg_replace('/\s+/', ' ', $text);
        // A link becomes "label: address". If the label is the address, once is enough.
        $text = (string)preg_replace_callback('~<a\b[^>]*?href=(["\'])(.*?)\1[^>]*>(.*?)</a>~i', function ($m) use ($language) {
            $label = trim(strip_tags($m[3]));
            return $label === '' || $label === $m[2] ? $m[2] : I18n::withColon($label, $language) . ' ' . $m[2];
        }, $text);
        // Now turn the structure into line breaks: lists, table cells, paragraphs, lines.
        $text = (string)preg_replace('~<li\b[^>]*>~i', "\n- ", $text);
        $text = (string)preg_replace('~</t[dh]>\s*<t[dh]\b[^>]*>~i', '  |  ', $text);
        $text = (string)preg_replace('~</(p|h[1-6]|table|ul|ol|div)>~i', "\n\n", $text);
        $text = (string)preg_replace('~<br\b[^>]*>|</tr>~i', "\n", $text);
        // Remove all remaining tags, turn &amp; into &, and tidy up the spaces and empty lines.
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = (string)preg_replace('/[ \t]*\n[ \t]*/', "\n", $text);
        return trim((string)preg_replace('/\n{3,}/', "\n\n", $text)) . "\n";
    }

    /**
     * Fetch a template row for $key, preferring $language and falling back
     * to English, then to an empty stand-in so a missing template never
     * fatals - it just sends a mostly-blank (still logged) email.
     *
     * @param string $key      Key of the template, e.g. "order_confirmation"
     * @param string $language Language code, e.g. "de"
     * @return array<string, mixed>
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
     *
     * @param string               $text Text with {{placeholders}}
     * @param array<string, mixed> $vars Values for the placeholders in the text, by name
     * @return string
     */
    private static function applyTokens(string $text, array $vars): string
    {
        return (string)preg_replace_callback('/\{\{([a-z0-9_]+)\}\}/i', fn ($m) => (string)($vars[$m[1]] ?? ''), $text);
    }

    /**
     * Render $key in $language: header + body (with tokens applied to both
     * subject and body) + footer. Any {{token}} left over after $vars is
     * applied (e.g. an admin typo) is simply removed rather than shown raw.
     *
     * @param string               $key      Key of the template, e.g. "order_confirmation"
     * @param string               $language Language code, e.g. "de"
     * @param array<string, mixed> $vars     Values for the placeholders in the text, by name
     * @return array{subject: string, html: string}
     */
    public static function render(string $key, string $language, array $vars = []): array
    {
        // Every template can reference {{shop_name}} without every caller
        // having to remember to pass it in - merged in first so an
        // explicit entry in $vars (if any) would still win via array_merge's
        // "later array wins" rule, though no caller currently overrides it.
        $vars = array_merge([
            'shop_name' => e((string)getSetting('shop_name', SITE_NAME)),
            'shop_details' => implode('<br>', array_map(e(...), ShopDetails::lines($language))),
        ], $vars);

        $template = self::getTemplate($key, $language);
        // '_header'/'_footer' are special template_key rows (not a real
        // email on their own) shared by every message - editable once in
        // Admin -> Email Templates rather than duplicated into each template.
        $header = self::getTemplate('_header', $language)['body_html'] ?? '';
        // The shop itself needs neither "just reply to this email" nor its own address.
        $footer = str_ends_with($key, '_notify_shop') ? '</div>' : self::getTemplate('_footer', $language)['body_html'] ?? '';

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
     *
     * @param array<string, mixed>             $order Row from the orders table
     * @param array<int, array<string, mixed>> $items Rows from the order_items table
     * @return string
     */
    private static function renderOrderItemsTable(array $order, array $items): string
    {
        $sums = ShownSums::ofOrder($order, $items);
        $rows = '';
        foreach ($items as $item) {
            // Chosen option combination (if any) shown as a small grey
            // subtitle under the product name, same idea as the invoice PDF.
            $option = $item['option_summary'] ? '<br><small style="color:#666;">' . e($item['option_summary']) . '</small>' : '';
            $rows .= '<tr style="border-bottom:1px solid #e5e7eb;">'
                . '<td style="padding:8px 4px;">' . e($item['product_name']) . $option . '</td>'
                . '<td style="padding:8px 4px;">' . (int)$item['quantity'] . '</td>'
                . '<td style="padding:8px 4px;text-align:right;">' . formatPrice(ShownSums::line($item, $sums['net'])['total'], $order['currency']) . '</td>'
                . '</tr>';
        }

        // Same "Shipping (Method Name)" pattern as the storefront cart/
        // checkout pages - only appends the method name when one's known.
        $shippingLabel = e(__('common.shipping')) . (!empty($order['shipping_method_name']) ? ' (' . e($order['shipping_method_name']) . ')' : '');

        $taxes = '';
        foreach (taxLines($sums, $order['currency']) as $label => $amount) {
            $taxes .= '<tr style="color:#666;font-size:13px;"><td>' . e($label) . '</td><td style="text-align:right;">' . $amount . '</td></tr>';
        }

        return '<table style="width:100%;border-collapse:collapse;margin-top:16px;">'
            . '<thead><tr style="text-align:left;border-bottom:2px solid #e5e7eb;"><th scope="col" style="padding:8px 4px;">' . e(__('order.item')) . '</th><th scope="col" style="padding:8px 4px;">' . e(__('common.quantity')) . '</th><th scope="col" style="padding:8px 4px;text-align:right;">' . e(__('common.price')) . '</th></tr></thead>'
            . '<tbody>' . $rows . '</tbody></table>'
            . '<table role="presentation" style="width:100%;margin-top:12px;">'
            . '<tr><td>' . e(__('common.subtotal')) . '</td><td style="text-align:right;">' . formatPrice($sums['subtotal'], $order['currency']) . '</td></tr>'
            . ($order['coupon_code'] ? '<tr><td>' . e(__('coupon.discount', ['code' => $order['coupon_code']])) . '</td><td style="text-align:right;">' . ((float)$order['discount_total'] > 0 ? '-' . formatPrice($sums['discount'], $order['currency']) : e(__('coupon.free_shipping'))) . '</td></tr>' : '')
            . (needsShipping($items) ? '<tr><td>' . $shippingLabel . '</td><td style="text-align:right;">' . formatPrice($sums['shipping'], $order['currency']) . '</td></tr>' : '')
            . ($sums['net'] ? $taxes : '')
            . '<tr style="font-weight:bold;font-size:16px;"><td style="padding-top:8px;">' . e(__('common.total')) . '</td><td style="text-align:right;padding-top:8px;">' . formatPrice((float)$order['total'], $order['currency']) . '</td></tr>'
            . ($sums['net'] ? '' : $taxes) . '</table>' . (($note = taxFreeNote($order['tax_treatment'])) ? '<p style="color:#666;font-size:13px;">' . e($note) . '</p>' : '');
    }

    /**
     * Sends the order confirmation email right after checkout completes,
     * with the PDF invoice attached when one already exists for this
     * order. Bank-transfer/invoice payment methods get their payment
     * instructions inlined into the email since there's no external
     * payment page to send the customer to.
     *
     * @param array<string, mixed>             $order Row from the orders table
     * @param array<int, array<string, mixed>> $items Rows from the order_items table
     * @return bool
     */
    public static function sendOrderConfirmation(array $order, array $items): bool
    {
        $lang = $order['language'] ?? 'en';
        return I18n::withLanguage($lang, fn () => self::orderConfirmation($order, $items, $lang));
    }

    /**
     * Sends the confirmation of an order, with payment details where the customer
     * has to transfer the money.
     *
     * @param array<string, mixed>             $order Row from the orders table
     * @param array<int, array<string, mixed>> $items Rows from the order_items table
     * @param string                           $lang  Language code, e.g. "de"
     * @return bool
     */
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
                . '<p style="margin:0 0 8px;font-weight:bold;">' . e(__('order.bank_transfer_instructions', ['amount' => formatPrice((float)$order['total'], $order['currency'])])) . '</p>'
                . '<p style="margin:0;">' . e(withColon(__('order.bank_account_holder'))) . ' ' . e(getSetting('bank_account_holder', BANK_ACCOUNT_HOLDER)) . '<br>' . e(withColon(__('order.bank_iban'))) . ' ' . e(getSetting('bank_iban', BANK_IBAN))
                . '<br>' . e(withColon(__('order.bank_bic'))) . ' ' . e(getSetting('bank_bic', BANK_BIC)) . '<br>' . e(withColon(__('order.bank_name'))) . ' ' . e(getSetting('bank_name', BANK_NAME)) . '<br>' . e(withColon(__('order.bank_reference'))) . ' ' . e($order['order_number']) . '<br><br>' . e(__(needsShipping($items) ? 'order.will_ship_on_payment' : 'order.download_on_payment')) . '</p></div>';
        } elseif (in_array($order['payment_method'], ['invoice', 'cash_on_pickup', 'cash_on_delivery'], true)) {
            $bankDetails = '<div style="background:#f3f4f6;border-radius:6px;padding:16px;margin-top:12px;">'
                . '<p style="margin:0;">' . e(__('order.' . $order['payment_method'] . '_instructions', ['amount' => formatPrice((float)$order['total'], $order['currency'])])) . '</p></div>';
        }

        $rendered = self::render('order_confirmation', $lang, [
            'customer_name'         => e(trim($order['shipping_name'] ?? '')),
            'order_number'          => $order['order_number'],
            'order_items_table'     => self::renderOrderItemsTable($order, $items),
            'bank_transfer_details' => $bankDetails,
            'legal_info'            => self::downloadConsent($order) . self::legalInfo($lang),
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
        // already logged by CheckoutService) or the file's gone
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
     *
     * @param array<string, mixed> $order   Row from the orders table
     * @param array<string, mixed> $invoice Row from the invoices table
     * @return bool
     */
    public static function sendInvoiceEmail(array $order, array $invoice): bool
    {
        // The customer's language, as it was when the order was placed
        $lang = $order['language'] ?? 'en';
        $rendered = self::render('invoice_resend', $lang, [
            'customer_name'  => e(trim($order['shipping_name'] ?? '')),
            'order_number'   => $order['order_number'],
            'invoice_number' => $invoice['invoice_number'],
        ]);

        // The PDF is attached under the number of the invoice.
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
     *
     * @param array<string, mixed> $order          Row from the orders table
     * @param int                  $daysSinceOrder Days since the order was placed
     * @return bool
     */
    public static function sendPaymentReminder(array $order, int $daysSinceOrder): bool
    {
        $lang = $order['language'] ?? 'en';
        $rendered = self::render('payment_reminder', $lang, [
            'customer_name'    => e(trim($order['shipping_name'] ?? '')),
            'order_number'     => $order['order_number'],
            'order_date'       => I18n::formatLocalDate((string)$order['created_at'], false, $lang),
            'order_total'      => formatPrice((float)$order['total'], $order['currency']),
            'days_since_order' => $daysSinceOrder,
        ]);
        return self::send($order['customer_email'], $rendered['subject'], $rendered['html'], 'payment_reminder', (int)$order['id']);
    }

    /**
     * Notifies a customer that their order's status changed (e.g. "shipped") - includes any
     * admin-written note verbatim, HTML-escaped with line breaks preserved.
     *
     * @param array<string, mixed> $order Row from the orders table
     * @return bool
     */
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
            'tracking'     => $tracking !== '' ? '<p>' . e(withColon(I18n::t('order.tracking', [], $lang), $lang)) . ' ' . $tracking . '</p>' : '',
            'admin_notes'  => $notes,
        ]);
        return self::send($order['customer_email'], $rendered['subject'], $rendered['html'], 'order_status_update', (int)$order['id']);
    }

    /**
     * Sends the "welcome, here's your account" email right after a new customer registers. Returns
     * false without sending if the customer id doesn't exist.
     *
     * @param int $customerId Id of the customer
     * @return bool
     */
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

    /**
     * Sends a "click here to reset your password" email containing a one-time reset link built from
     * $token (already generated/stored by the caller).
     *
     * @param array<string, mixed> $customer Row from the customers table
     * @param string               $token    The one-time code from the link
     * @param string               $page     Path of the page the link opens
     * @return bool
     */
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

    /**
     * Link to the new address that makes it the account's address.
     *
     * @param array<string, mixed> $customer Row from the customers table
     * @param string               $newEmail The new email address
     * @param string               $token    The one-time code from the link
     * @return bool
     */
    public static function sendEmailChange(array $customer, string $newEmail, string $token): bool
    {
        $rendered = self::render('email_change_confirm', $customer['language'] ?? 'en', [
            'customer_name' => e($customer['first_name']),
            'confirm_link'  => rtrim(SITE_URL, '/') . '/account/email/confirm?token=' . urlencode($token),
        ]);
        return self::send($newEmail, $rendered['subject'], $rendered['html'], 'email_change_confirm');
    }

    /**
     * Tells the previous address, in case somebody else did it. $customer is the row from before the change.
     *
     * @param array<string, mixed> $customer Row from the customers table
     * @return bool
     */
    public static function sendEmailChanged(array $customer): bool
    {
        $rendered = self::render('email_changed', $customer['language'] ?? 'en', [
            'customer_name' => e($customer['first_name']),
            'shop_email'    => e((string)getSetting('shop_email', ADMIN_EMAIL)),
        ]);
        return self::send($customer['email'], $rendered['subject'], $rendered['html'], 'email_changed');
    }

    /**
     * Sends the GDPR inactivity-deletion warning email (see
     * Services\GdprService::runInactivityCleanup()) telling a customer their account will be erased on
     * $deletionDate unless they log back in.
     *
     * @param array<string, mixed> $customer     Row from the customers table
     * @param string               $deletionDate Day on which the account is deleted
     * @return bool
     */
    public static function sendAccountDeletionWarning(array $customer, string $deletionDate): bool
    {
        $rendered = self::render('account_deletion_warning', $customer['language'] ?? 'en', [
            'customer_name' => e($customer['first_name']),
            'deletion_date' => $deletionDate,
            'login_url'     => rtrim(SITE_URL, '/') . '/login',
        ]);
        return self::send($customer['email'], $rendered['subject'], $rendered['html'], 'account_deletion_warning');
    }

    /**
     * Tells a customer that the terms have changed.
     *
     * @param array<string, mixed> $customer   Row from the customers table
     * @param bool                 $mustAccept Whether the customer has to agree again
     * @return bool
     */
    public static function sendTermsChanged(array $customer, bool $mustAccept): bool
    {
        $language = $customer['language'] ?? 'en';
        $rendered = self::render('terms_changed', $language, [
            'customer_name' => e($customer['first_name']),
            'terms_url'     => e(rtrim(SITE_URL, '/') . '/page/' . Terms::SLUG . '?lang=' . $language),
            'what_to_do'    => e(I18n::t($mustAccept ? 'terms.mail_accept' : 'terms.mail_info', [], $language)),
        ]);
        return self::send($customer['email'], $rendered['subject'], $rendered['html'], 'terms_changed');
    }

    /**
     * Asks whether an address that was entered for the newsletter is right.
     *
     * @param string $email    Where to send it
     * @param string $language Language code, e.g. "de"
     * @param string $url      Where to confirm it
     * @return bool
     */
    public static function sendNewsletterConfirm(string $email, string $language, string $url): bool
    {
        $rendered = self::render('newsletter_confirm', $language, ['confirm_url' => e($url)]);
        return self::send($email, $rendered['subject'], $rendered['html'], 'newsletter_confirm');
    }

    /**
     * Sends a newsletter to one address.
     *
     * @param string               $email      Where to send it
     * @param array<string, mixed> $newsletter Row from the newsletters table
     * @param string               $language   Language code of the reader
     * @param string|null          $url        Where the reader can leave, null for a test
     * @return bool
     */
    public static function sendNewsletter(string $email, array $newsletter, string $language, ?string $url): bool
    {
        // Images and links of the shop need its full address: an email has none of its own.
        $origin = (string)preg_replace('~^(https?://[^/]+).*$~', '$1', SITE_URL);
        $content = (string)preg_replace('~\b(src|href)="/(?!/)~i', '$1="' . $origin . '/', (string)$newsletter['content']);
        $rendered = self::render('newsletter', $newsletter['language'] ?? $language, ['newsletter_subject' => e($newsletter['subject']), 'newsletter_content' => $content, 'unsubscribe_url' => e($url ?? rtrim(SITE_URL, '/') . '/')]);
        // Nobody may get a newsletter without a way out, even if somebody has deleted the link
        // from the template.
        if ($url !== null && !str_contains($rendered['html'], e($url))) {
            $link = '<p style="font-size:12px;text-align:center;"><a href="' . e($url) . '">' . e(I18n::t('newsletter.leave', [], $newsletter['language'] ?? $language)) . '</a></p>';
            $rendered['html'] = str_contains($rendered['html'], '</body>') ? str_replace('</body>', $link . '</body>', $rendered['html']) : $rendered['html'] . $link;
        }
        return self::send($email, $rendered['subject'], $rendered['html'], 'newsletter', unsubscribeUrl: $url);
    }

    /**
     * Sends a customer one of the templates that only need some values, in the customer's language.
     *
     * @param string                $template Key of the template
     * @param array<string, mixed>  $customer Row from the customers table
     * @param array<string, string> $vars     Values for the placeholders in the text, by name, as HTML
     * @return bool
     */
    public static function sendToCustomer(string $template, array $customer, array $vars): bool
    {
        $rendered = self::render($template, $customer['language'] ?? 'en', $vars + ['customer_name' => e($customer['first_name'])]);
        return self::send($customer['email'], $rendered['subject'], $rendered['html'], $template);
    }

    /**
     * The law wants the customer's consent confirmed in writing (§ 312f Abs. 3 BGB, Art. 8(7) of
     * Directive 2011/83/EU).
     *
     * @param array<string, mixed> $order Row from the orders table
     * @return string
     */
    private static function downloadConsent(array $order): string
    {
        return empty($order['download_consent_at']) ? ''
            : '<p style="color:#555;font-size:13px;margin-top:24px;">' . e(__('download.consent_given', ['date' => I18n::formatLocalDate((string)$order['download_consent_at'], true)])) . '</p>';
    }

    /**
     * Sends the customer the link to the downloads of an order, with a list of the files.
     *
     * @param \ShopRex\Models\Order            $order Row from the orders table
     * @param array<int, array<string, mixed>> $files Services\Downloads::forOrder()
     * @param array<int, array{id: int, name: string, keys: string[], missing: int}> $keys  Its license keys, from Services\Downloads::keysOf()
     * @return bool
     */
    public static function sendDownloads(\ShopRex\Models\Order $order, array $files, array $keys = []): bool
    {
        $list = '<ul>' . implode('', array_map(fn ($f) => '<li>' . e(withColon($f['product_name'] . ($f['option_summary'] ? ' (' . $f['option_summary'] . ')' : ''))) . ' ' . e($f['file_name']) . ' (' . e(formatFileSize((int)$f['file_size'])) . ')</li>', $files)) . '</ul>';
        $list .= self::keyList($keys);
        $rendered = self::render('download_ready', $order->language, [
            'customer_name'  => e(trim((string)$order->shippingName)),
            'order_number'   => e($order->orderNumber),
            'download_files' => $list,
            'download_url'   => e(rtrim(SITE_URL, '/') . '/download/' . $order->downloadToken),
            'download_terms' => e($order->downloadsUntil ? __('download.until', ['date' => I18n::formatLocalDate($order->downloadsUntil)]) : __('download.for_ever')),
        ]);
        return self::send((string)$order->customerEmail, $rendered['subject'], $rendered['html'], 'download_ready', (int)$order->id);
    }

    /**
     * Sends the customer license keys that weren't there yet when the downloads were.
     *
     * @param \ShopRex\Models\Order $order The order
     * @param array<int, array{id: int, name: string, keys: string[], missing: int}> $keys Services\Downloads::keysOf()
     * @return bool
     */
    public static function sendLicenseKeys(\ShopRex\Models\Order $order, array $keys): bool
    {
        $rendered = self::render('license_keys', $order->language, [
            'customer_name' => e(trim((string)$order->shippingName)),
            'order_number'  => e($order->orderNumber),
            'license_keys'  => self::keyList($keys),
            'download_url'  => e(rtrim(SITE_URL, '/') . '/download/' . $order->downloadToken),
        ]);
        return self::send((string)$order->customerEmail, $rendered['subject'], $rendered['html'], 'license_keys', (int)$order->id);
    }

    /**
     * The license keys of an order as HTML.
     *
     * @param array<int, array{id: int, name: string, keys: string[], missing: int}> $keys Services\Downloads::keysOf()
     * @return string
     */
    private static function keyList(array $keys): string
    {
        $html = '';
        foreach ($keys as $line) {
            $html .= '<p><strong>' . e(withColon(__('license.keys_for', ['product' => $line['name']]))) . '</strong><br>' . implode('<br>', array_map(fn ($key) => '<code style="font-size:15px;">' . e($key) . '</code>', $line['keys']))
                . ($line['missing'] ? ($line['keys'] ? '<br>' : '') . e(__('license.missing', ['n' => $line['missing']])) : '') . '</p>';
        }
        return $html;
    }

    /**
     * Terms and right of withdrawal in full: the customer has to get them in a form they can keep.
     *
     * @param string $lang Language code, e.g. "de"
     * @return string
     */
    private static function legalInfo(string $lang): string
    {
        $html = '';
        foreach (['terms-conditions', 'right-of-withdrawal'] as $slug) {
            $page = Page::findForSlugAndLanguage($slug, $lang, Registry::container()->make(SettingsRepository::class));
            if ($page && trim(strip_tags($page->content)) !== '') {
                $html .= '<div style="border-top:1px solid #e5e7eb;margin-top:24px;padding-top:12px;color:#555;font-size:12px;"><h2 style="font-size:15px;">' . e($page->title) . '</h2>' . $page->content . '</div>';
            }
        }
        return $html;
    }

    /**
     * Tells the shop about a new order, in its own language. "Reply" goes to the customer.
     *
     * @param array<string, mixed>             $order Row from the orders table
     * @param array<int, array<string, mixed>> $items Rows from the order_items table
     * @return bool
     */
    public static function sendNewOrderNotice(array $order, array $items): bool
    {
        // withLanguage() switches the language for the time this runs, because the customer may use
        // another one than the shop.
        return I18n::withLanguage(self::shopLanguage(), fn () => self::notifyShop('order_notify_shop', [
            'order_number'      => e($order['order_number']),
            'customer_name'     => e(trim($order['shipping_name'] ?? '')),
            'customer_email'    => e($order['customer_email']),
            'shipping_address'  => implode('<br>', array_map(e(...), array_filter([
                $order['shipping_name'] ?? '', $order['shipping_address1'] ?? '', $order['shipping_address2'] ?? '',
                trim(($order['shipping_postal_code'] ?? '') . ' ' . ($order['shipping_city'] ?? '')), $order['shipping_country'] ?? '',
            ]))),
            'payment_method'    => e(I18n::label((string)$order['payment_method'])) . (empty($order['is_test_order']) ? '' : ' - <strong>' . e(__('nav.test_mode_title')) . '</strong>'),
            'customer_notes'    => empty($order['customer_notes']) ? '' : '<p><strong>' . e(withColon(__('admin.order_view.customer_notes'))) . '</strong><br>' . nl2br(e($order['customer_notes'])) . '</p>',
            'order_items_table' => self::renderOrderItemsTable($order, $items),
            'order_url'         => e(rtrim(SITE_URL, '/') . '/admin/orders/' . (int)$order['id']),
        ], $order['customer_email'], (int)$order['id']));
    }

    /**
     * Notifies the shop itself (new contact message, withdrawal, warranty ticket) - in the shop's
     * language, not in the one the customer happens to browse in. "Reply" goes to the customer.
     *
     * @param string                $template Key of the template
     * @param array<string, string> $vars     Values for the placeholders in the text, by name
     * @param string|null           $replyTo  Address that answers go to, null for the sender's
     * @param int|null              $orderId  Id of the order it belongs to, null for none
     * @return bool
     */
    public static function notifyShop(string $template, array $vars, ?string $replyTo, ?int $orderId = null): bool
    {
        $rendered = self::render($template, self::shopLanguage(), $vars);
        return self::send((string)getSetting('shop_email', ADMIN_EMAIL), $rendered['subject'], $rendered['html'], $template, $orderId, replyTo: $replyTo);
    }

    /**
     * The shop's own language, for emails to people whose language isn't known.
     *
     * @return string
     */
    public static function shopLanguage(): string
    {
        return (string)getSetting('default_language', 'en');
    }
}
