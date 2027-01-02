<?php

namespace ShopRex\Services;

use ShopRex\Core\Shop;

/**
 * The newsletter: who gets it, and sending it.
 *
 * Nobody gets one without having asked for it: after entering an address, an email with a link
 * comes first, and only who confirms there is on the list (double opt-in). Every newsletter has a
 * link to leave, which works without signing in, and who leaves is deleted.
 */
final class Newsletter
{
    /** Days after which an address that nobody confirmed is deleted */
    private const WAIT_DAYS = 7;

    /**
     * Stores what it is given, for the functions below.
     *
     * @param \PDO               $pdo      Connection to the database
     * @param SettingsRepository $settings The shop's settings
     * @param MailQueue          $queue    Sends emails to many people
     */
    public function __construct(private readonly \PDO $pdo, private readonly SettingsRepository $settings, private readonly MailQueue $queue)
    {
    }

    /**
     * Whether the shop has one.
     *
     * @return bool
     */
    public function isEnabled(): bool
    {
        return $this->settings->get('newsletter_enabled', '0') === '1';
    }

    // ---------------------------------------------------------- subscribers

    /**
     * Notes an address and sends the link for confirming it. For one that is on the list already
     * nothing happens; the page doesn't tell, because that is nobody else's business.
     *
     * @param string $email    Email address, checked
     * @param string $language Language code, e.g. "de"
     * @return void
     */
    public function subscribe(string $email, string $language): void
    {
        $this->deleteUnconfirmed();
        $this->pdo->prepare('INSERT IGNORE INTO newsletter_subscribers (shop_id, email, language, token) VALUES (?, ?, ?, ?)')->execute([Shop::id(), $email, $language, bin2hex(random_bytes(16))]);
        $stmt = $this->pdo->prepare('SELECT * FROM newsletter_subscribers WHERE shop_id = ? AND email = ? AND confirmed_at IS NULL');
        $stmt->execute([Shop::id(), $email]);
        if ($subscriber = $stmt->fetch()) {
            Mailer::sendNewsletterConfirm($email, $language, self::url($subscriber['token']));
        }
    }

    /**
     * The subscriber a link belongs to.
     *
     * @param string $token The code from the link
     * @return array<string, mixed>|null Row from the newsletter_subscribers table
     */
    public function find(string $token): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM newsletter_subscribers WHERE shop_id = ? AND token = ?');
        $stmt->execute([Shop::id(), $token]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Whether an address is on the list. Only for showing it to its owner.
     *
     * @param string $email Email address
     * @return string "on", "waiting" for the confirmation, or "off"
     */
    public function status(string $email): string
    {
        $stmt = $this->pdo->prepare('SELECT confirmed_at IS NOT NULL FROM newsletter_subscribers WHERE shop_id = ? AND email = ?');
        $stmt->execute([Shop::id(), $email]);
        $confirmed = $stmt->fetchColumn();
        return $confirmed === false ? 'off' : ($confirmed ? 'on' : 'waiting');
    }

    /**
     * A customer has a new, confirmed email address: the newsletter goes there from now on, and
     * the old address is off the list. If the new one is on it already, that entry stays.
     *
     * @param string $old Address until now
     * @param string $new New address
     * @return void
     */
    public function move(string $old, string $new): void
    {
        $this->pdo->prepare('UPDATE IGNORE newsletter_subscribers SET email = ? WHERE shop_id = ? AND email = ?')->execute([$new, Shop::id(), $old]);
        if (strcasecmp($old, $new) !== 0) {
            $this->remove($old);
        }
    }

    /**
     * Puts an address on the list.
     *
     * @param int $id Id of the subscriber
     * @return void
     */
    public function confirm(int $id): void
    {
        $this->pdo->prepare('UPDATE newsletter_subscribers SET confirmed_at = NOW() WHERE id = ? AND confirmed_at IS NULL')->execute([$id]);
    }

    /**
     * Takes an address off the list. Emails to it that are still waiting go as well (foreign key).
     *
     * @param string $email Email address
     * @return bool Whether it was on the list
     */
    public function remove(string $email): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM newsletter_subscribers WHERE shop_id = ? AND email = ?');
        $stmt->execute([Shop::id(), $email]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Deletes addresses whose owner never confirmed them; they may have been entered by somebody else.
     *
     * @return int Number of deleted addresses
     */
    public function deleteUnconfirmed(): int
    {
        return (int)$this->pdo->exec('DELETE FROM newsletter_subscribers WHERE confirmed_at IS NULL AND created_at < NOW() - INTERVAL ' . self::WAIT_DAYS . ' DAY');
    }

    /**
     * How many people get the newsletter in each language.
     *
     * @return array<string, int> Language code => number
     */
    public function counts(): array
    {
        return array_map(intval(...), $this->pdo->query('SELECT language, COUNT(*) FROM newsletter_subscribers WHERE shop_id = ' . Shop::id() . ' AND confirmed_at IS NOT NULL GROUP BY language ORDER BY language')->fetchAll(\PDO::FETCH_KEY_PAIR));
    }

    /**
     * Where somebody confirms or leaves.
     *
     * @param string $token The code of the subscriber
     * @return string
     */
    public static function url(string $token): string
    {
        return siteUrl() . '/newsletter/' . $token;
    }

    // ---------------------------------------------------------- newsletters

    /**
     * All newsletters, the newest first, with how many emails are still waiting.
     *
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        return $this->pdo->query("SELECT n.*, (SELECT COUNT(*) FROM mail_queue q WHERE q.kind = 'newsletter' AND q.ref_id = n.id) AS waiting FROM newsletters n WHERE n.shop_id = " . Shop::id() . " ORDER BY n.id DESC")->fetchAll();
    }

    /**
     * One newsletter.
     *
     * @param int $id Its id
     * @return array<string, mixed>|null Row from the newsletters table
     */
    public function get(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM newsletters WHERE id = ? AND shop_id = ?');
        $stmt->execute([$id, Shop::id()]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Saves a draft.
     *
     * @param int|null $id Its id, null for a new one
     * @param array{subject: string, language: string|null, content: string} $values What was entered
     * @return int Its id
     */
    public function save(?int $id, array $values): int
    {
        if ($id) { // what was sent can't be changed any more
            $this->pdo->prepare('UPDATE newsletters SET subject = ?, language = ?, content = ? WHERE id = ? AND shop_id = ? AND sent_at IS NULL')->execute([$values['subject'], $values['language'], $values['content'], $id, Shop::id()]);
            return $id;
        }
        $this->pdo->prepare('INSERT INTO newsletters (shop_id, subject, language, content) VALUES (?, ?, ?, ?)')->execute([Shop::id(), $values['subject'], $values['language'], $values['content']]);
        return (int)$this->pdo->lastInsertId();
    }

    /**
     * Deletes a newsletter, and with it the emails that haven't been sent yet.
     *
     * @param int $id Its id
     * @return void
     */
    public function delete(int $id): void
    {
        if (!$this->get($id)) {
            return; // not one of this shop
        }
        $this->pdo->prepare("DELETE FROM mail_queue WHERE kind = 'newsletter' AND ref_id = ?")->execute([$id]);
        $this->pdo->prepare('DELETE FROM newsletters WHERE id = ?')->execute([$id]);
    }

    /**
     * Sends a newsletter to everybody who wants it in its language. The emails are only noted here
     * and sent bit by bit, see MailQueue.
     *
     * @param int $id Its id
     * @return int|null Number of emails, null if it has been sent already
     */
    public function send(int $id): ?int
    {
        // Two clicks at the same time: only the first one changes sent_at.
        $stmt = $this->pdo->prepare('UPDATE newsletters SET sent_at = NOW() WHERE id = ? AND shop_id = ? AND sent_at IS NULL');
        $stmt->execute([$id, Shop::id()]);
        if ($stmt->rowCount() === 0) {
            return null;
        }
        $count = $this->queue->addSubscribers($id, $this->get($id)['language']);
        $this->pdo->prepare('UPDATE newsletters SET recipients = ? WHERE id = ?')->execute([$count, $id]);
        return $count;
    }
}
