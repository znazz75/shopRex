<?php

namespace ShopRex\Services;

use ShopRex\Payment\PaymentSettings;
use ShopRex\Support\ErrorLog;

/**
 * The text an admin sends to whoever repairs the shop: the errors, and what one has to know about
 * the server and the settings to understand them. Nothing about persons and no credentials, only
 * whether there are any; see also Support\ErrorLog.
 */
final class ErrorReport
{
    /**
     * Stores what it is given, for text().
     *
     * @param \PDO               $pdo      Connection to the database
     * @param SettingsRepository $settings The shop's settings
     * @param PaymentSettings    $payment  Credentials of the payment providers
     */
    public function __construct(private readonly \PDO $pdo, private readonly SettingsRepository $settings, private readonly PaymentSettings $payment)
    {
    }

    /**
     * The whole report, in English like the source code.
     *
     * @return string
     */
    public function text(): string
    {
        $lines = ['shopRex error report, ' . date('Y-m-d H:i'), '', '== Server'];
        $folders = array_filter(['uploads/products', 'storage/invoices', 'storage/downloads', 'storage/legal_documents', 'storage/rma', 'storage/logs'], fn ($folder) => !is_writable(dirname(__DIR__, 2) . '/' . $folder));
        foreach ([
            'shopRex' => SHOPREX_VERSION, 'Database structure' => $this->settings->get('db_version', '?'),
            'PHP' => PHP_VERSION . ' (' . PHP_SAPI . '), memory ' . ini_get('memory_limit') . ', time limit ' . ini_get('max_execution_time') . ' s',
            'Extensions' => implode(', ', array_intersect(['pdo_mysql', 'curl', 'gd', 'mbstring', 'iconv', 'intl', 'openssl', 'Zend OPcache'], get_loaded_extensions())),
            'Database' => $this->pdo->getAttribute(\PDO::ATTR_SERVER_VERSION), 'System' => PHP_OS_FAMILY,
            'Address' => parse_url(siteUrl(), PHP_URL_SCHEME) . '://.../' . ltrim((string)parse_url(siteUrl(), PHP_URL_PATH), '/'),
            'Folders without write access' => implode(', ', $folders) ?: 'none',
        ] as $name => $value) {
            $lines[] = "$name: $value";
        }

        $key = $this->payment->stripeSecretKey();
        $isSet = fn (string $value) => $value !== '' && !str_contains($value, 'YOUR_') ? 'set' : 'missing';
        $lines = [...$lines, '', '== Settings', 'PayPal: ' . $this->payment->paypalMode() . ', credentials ' . $isSet($this->payment->paypalClientId()) . '/' . $isSet($this->payment->paypalClientSecret()),
            'Stripe: ' . (preg_match('/^[sr]k_(test|live)_/', $key, $mode) ? "$mode[1] key" : 'key ' . $isSet($key)), 'SMTP server: ' . $isSet((string)$this->settings->get('smtp_host', SMTP_HOST))];
        // Only switches, by their names; other settings may say something about the owner.
        foreach ($this->pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key LIKE '%\\_enabled' OR setting_key IN ('default_language', 'home_country', 'country_price_mode', 'maintenance_mode') ORDER BY setting_key") as $row) {
            $lines[] = "{$row['setting_key']}: " . ErrorLog::clean(mb_substr((string)$row['setting_value'], 0, 30));
        }

        $lines = [...$lines, '', '== Emails that were not sent (without the recipients)'];
        $mails = $this->pdo->query("SELECT template, error_message, COUNT(*) AS n, MAX(created_at) AS last FROM email_log WHERE status = 'failed' GROUP BY template, error_message ORDER BY last DESC LIMIT 30")->fetchAll();
        foreach ($mails as $row) {
            $lines[] = "{$row['n']}x {$row['template']}, last {$row['last']}: " . ErrorLog::clean((string)$row['error_message']);
        }
        if (!$mails) {
            $lines[] = 'none';
        }

        $groups = ErrorLog::groups();
        $lines = [...$lines, '', '== Errors of the last ' . ErrorLog::DAYS . ' days: ' . count($groups)];
        foreach ($groups as $i => $group) {
            $lines = [...$lines, '', '#' . ($i + 1) . ' ' . $group['message'], "   at {$group['place']}", "   {$group['count']}x, first {$group['first']}, last {$group['last']}, shopRex {$group['version']}",
                '   on ' . implode(', ', $group['pages']), ...array_map(fn ($step) => "     $step", $group['trace'])];
        }
        return implode("\n", $lines) . "\n";
    }
}
