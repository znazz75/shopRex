<?php

namespace ShopRex\Services;

use ShopRex\Core\Shop;
use ShopRex\Support\DbLock;

/**
 * Emails to many people at once. A mail server accepts only so many at a time,
 * and nobody wants to wait for a page that sends thousands. So they are noted
 * in a table and sent in portions: by bin/shoprex cron:mails, or with the
 * button on the dashboard.
 */
final class MailQueue
{
    /** Newsletters wait while the shop has switched them off. */
    private const MAY_GO = "(kind <> 'newsletter' OR EXISTS (SELECT 1 FROM newsletters n JOIN settings s ON s.shop_id = n.shop_id AND s.setting_key = 'newsletter_enabled' AND s.setting_value = '1' WHERE n.id = mail_queue.ref_id))";

    /** How many emails one run sends if nothing else is asked for. */
    public const PORTION = 200;
    /** After this many failures an email is given up; the reason is in the email log. */
    private const ATTEMPTS = 3;

    /**
     * Stores what it is given, for the functions below. PHP does that by itself for parameters
     * marked "private" or "public", so there is nothing left to do here.
     *
     * @param \PDO $pdo Connection to the database
     */
    public function __construct(private readonly \PDO $pdo)
    {
    }

    /**
     * Notes one email for each customer that a query finds. Who is in the queue for the same thing
     * already isn't added again.
     *
     * @param string $kind  What kind of email, see send()
     * @param int    $refId Id of what the email is about
     * @param string $query SQL that returns the ids of the customers; never with input from outside
     * @return int Number of emails added
     */
    public function add(string $kind, int $refId, string $query): int
    {
        $stmt = $this->pdo->prepare("INSERT IGNORE INTO mail_queue (kind, ref_id, customer_id) SELECT ?, ?, q.id FROM ($query) q");
        $stmt->execute([$kind, $refId]);
        return $stmt->rowCount();
    }

    /**
     * Notes a newsletter for everybody who has confirmed that they want it.
     *
     * @param int         $newsletterId Id of the newsletter
     * @param string|null $language     Only for subscribers of this language, null for all
     * @return int Number of emails added
     */
    public function addSubscribers(int $newsletterId, ?string $language): int
    {
        $stmt = $this->pdo->prepare("INSERT IGNORE INTO mail_queue (kind, ref_id, subscriber_id) SELECT 'newsletter', ?, id FROM newsletter_subscribers WHERE shop_id = (SELECT shop_id FROM newsletters WHERE id = ?) AND confirmed_at IS NOT NULL AND (? IS NULL OR language = ?)");
        $stmt->execute([$newsletterId, $newsletterId, $language, $language]);
        return $stmt->rowCount();
    }

    /**
     * How many emails are still waiting.
     *
     * @return int
     */
    public function waiting(): int
    {
        return (int)$this->pdo->query('SELECT COUNT(*) FROM mail_queue WHERE ' . self::MAY_GO)->fetchColumn();
    }

    /**
     * Sends the next portion. Stops early when the time is up, because a web server ends requests
     * that take too long.
     *
     * @param int      $limit   Number of emails at most
     * @param int|null $seconds Time limit in seconds, null for none
     * @return array{sent: int, failed: int, waiting: int, already_running?: bool}
     */
    public function run(int $limit = self::PORTION, ?int $seconds = null): array
    {
        // Two runs at the same time would send the same emails twice.
        if (!DbLock::take($this->pdo, 'cron-mails', 0)) {
            return ['sent' => 0, 'failed' => 0, 'waiting' => $this->waiting(), 'already_running' => true];
        }
        $end = $seconds === null ? PHP_INT_MAX : time() + $seconds;
        $result = ['sent' => 0, 'failed' => 0];
        try {
            // What failed before comes last, so that it doesn't hold up the others.
            $stmt = $this->pdo->prepare('SELECT * FROM mail_queue WHERE ' . self::MAY_GO . ' ORDER BY attempts, id LIMIT ' . max(1, $limit));
            $stmt->execute();
            foreach ($stmt->fetchAll() as $row) {
                if (time() >= $end) {
                    break;
                }
                // Counted before sending: if the program breaks off in between, the email isn't
                // tried for ever.
                $this->pdo->prepare('UPDATE mail_queue SET attempts = attempts + 1 WHERE id = ?')->execute([$row['id']]);
                $sent = $this->send($row);
                $result[$sent ? 'sent' : 'failed']++;
                if ($sent || $row['attempts'] + 1 >= self::ATTEMPTS) {
                    $this->pdo->prepare('DELETE FROM mail_queue WHERE id = ?')->execute([$row['id']]);
                }
            }
        } finally {
            DbLock::release($this->pdo, 'cron-mails');
        }
        return $result + ['waiting' => $this->waiting()];
    }

    /**
     * Sends one email. Anything it needs is read only now, so a customer who has changed their
     * address in the meantime gets it at the new one.
     *
     * @param array<string, mixed> $row Row from the mail_queue table
     * @return bool
     */
    private function send(array $row): bool
    {
        if ($row['kind'] === 'newsletter') {
            $stmt = $this->pdo->prepare('SELECT s.email, s.language AS reads_in, s.token, n.* FROM newsletter_subscribers s JOIN newsletters n ON n.id = ? WHERE s.id = ?');
            $stmt->execute([$row['ref_id'], $row['subscriber_id']]);
            $newsletter = $stmt->fetch();
            return $newsletter && Shop::during((int)$newsletter['shop_id'], fn () => Mailer::sendNewsletter($newsletter['email'], $newsletter, $newsletter['reads_in'], Newsletter::url($newsletter['token'])));
        }
        $stmt = $this->pdo->prepare('SELECT * FROM customers WHERE id = ?');
        $stmt->execute([$row['customer_id']]);
        $customer = $stmt->fetch();
        if ($row['kind'] === 'terms') {
            $stmt = $this->pdo->prepare('SELECT must_accept FROM terms_versions WHERE id = ?');
            $stmt->execute([$row['ref_id']]);
            return $customer && Shop::during((int)$customer['shop_id'], fn () => Mailer::sendTermsChanged($customer, (bool)$stmt->fetchColumn()));
        }
        return false;
    }
}
