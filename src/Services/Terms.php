<?php

namespace ShopRex\Services;

use ShopRex\Core\Shop;
use ShopRex\Support\DbLock;

/**
 * The general terms and conditions as something customers agree to.
 *
 * The text itself is an ordinary page (Admin -> Pages, "terms-conditions").
 * This class keeps a copy of every version of it, so that the shop can show
 * years later which text belonged to an order, and remembers who agreed to
 * which version. Whoever edits the page decides in each case whether customers
 * have to agree again and whether they get an email about it.
 */
final class Terms
{
    /** Address of the page that holds the text. */
    public const SLUG = 'terms-conditions';

    /**
     * Stores what it is given, for the functions below. PHP does that by itself for parameters
     * marked "private" or "public", so there is nothing left to do here.
     *
     * @param \PDO               $pdo      Connection to the database
     * @param SettingsRepository $settings The shop's settings
     * @param MailQueue          $queue    Emails that are sent bit by bit
     */
    public function __construct(
        private readonly \PDO $pdo,
        private readonly SettingsRepository $settings,
        private readonly MailQueue $queue,
    ) {
    }

    /**
     * Whether customers have to tick a box. There must be a text they can agree to.
     *
     * @return bool
     */
    public function isRequired(): bool
    {
        return $this->settings->get('terms_consent_enabled', '1') === '1' && $this->texts() !== [];
    }

    /**
     * Whether a submitted form lacks the agreement. The command line is excepted: there somebody
     * from the shop acts for a customer and can't agree for them.
     *
     * @param array<string, mixed> $post The submitted form
     * @return bool
     */
    public function isMissing(array $post): bool
    {
        return empty($post['terms']) && PHP_SAPI !== 'cli' && $this->isRequired();
    }

    /**
     * The id of the present version. If the text has changed since the last one - or if there is
     * none yet - the present text is kept as a new version first.
     *
     * @return int
     */
    public function current(): int
    {
        $texts = $this->texts();
        $hash = hash('sha256', (string)json_encode($texts));
        if (($latest = $this->latest()) && $latest['text_hash'] === $hash) {
            return (int)$latest['id'];
        }
        // Two customers at the same moment must not create two versions. Whoever comes second finds
        // the one of the first.
        DbLock::take($this->pdo, 'terms', 10);
        try {
            if (($latest = $this->latest()) && $latest['text_hash'] === $hash) {
                return (int)$latest['id'];
            }
            $this->pdo->prepare('INSERT INTO terms_versions (shop_id, text_hash) VALUES (?, ?)')->execute([Shop::id(), $hash]);
            $id = (int)$this->pdo->lastInsertId();
            $stmt = $this->pdo->prepare('INSERT INTO terms_version_texts (terms_version_id, language, title, content) VALUES (?, ?, ?, ?)');
            foreach ($texts as $text) {
                $stmt->execute([$id, $text['language'], $text['title'], $text['content']]);
            }
            return $id;
        } finally {
            DbLock::release($this->pdo, 'terms');
        }
    }

    /**
     * Called after the page was saved: keeps the version and does what the editor has ticked.
     * Without $notify no email is ever sent.
     *
     * @param bool     $mustAccept Whether customers with an account have to agree again
     * @param bool     $notify     Whether they get an email about it
     * @param int|null $adminId    Id of the admin who does it, null for the command line
     * @return int Number of emails that are waiting to be sent now
     */
    public function publish(bool $mustAccept, bool $notify, ?int $adminId): int
    {
        $id = $this->current();
        $this->pdo->prepare('UPDATE terms_versions SET must_accept = GREATEST(must_accept, ?), created_by = COALESCE(created_by, ?) WHERE id = ?')->execute([$mustAccept ? 1 : 0, $adminId, $id]);
        if (!$notify) {
            return 0;
        }
        // "notified_at IS NULL" lets only one of two clicks through: nobody gets the email twice.
        $stmt = $this->pdo->prepare('UPDATE terms_versions SET notified_at = NOW() WHERE id = ? AND notified_at IS NULL');
        $stmt->execute([$id]);
        return $stmt->rowCount() ? $this->queue->add('terms', $id, "SELECT id FROM customers WHERE shop_id = " . Shop::id() . " AND status = 'active' AND is_test_account = 0") : 0;
    }

    /**
     * Whether this customer has to agree again before using their account: there is a version that
     * demands it, and it is newer than the one they agreed to.
     *
     * @param array<string, mixed>|null $customer Row from the customers table, null for a guest
     * @return bool
     */
    public function isPendingFor(?array $customer): bool
    {
        if (!$customer || PHP_SAPI === 'cli' || !$this->isRequired()) {
            return false;
        }
        $stmt = $this->pdo->prepare('SELECT 1 FROM terms_versions WHERE shop_id = ? AND must_accept = 1 AND id > ? LIMIT 1');
        $stmt->execute([Shop::id(), (int)$customer['terms_version_id']]);
        return (bool)$stmt->fetchColumn();
    }

    /**
     * Notes that a customer has agreed to the present version, and when.
     *
     * @param int $customerId Id of the customer
     * @return void
     */
    public function accept(int $customerId): void
    {
        $this->pdo->prepare('UPDATE customers SET terms_version_id = ?, terms_accepted_at = NOW() WHERE id = ?')->execute([$this->current(), $customerId]);
    }

    /**
     * One version with its text in all languages, to look up later what somebody agreed to.
     *
     * @param int $id Id of the version
     * @return array{version: array<string, mixed>, texts: array<int, array<string, mixed>>}|null
     */
    public function version(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM terms_versions WHERE id = ? AND shop_id = ?');
        $stmt->execute([$id, Shop::id()]);
        $version = $stmt->fetch();
        $stmt = $this->pdo->prepare('SELECT language, title, content FROM terms_version_texts WHERE terms_version_id = ? ORDER BY language');
        $stmt->execute([$id]);
        return $version ? ['version' => $version, 'texts' => $stmt->fetchAll()] : null;
    }

    /**
     * All versions, newest first, with the number of customers whose latest agreement is this one.
     *
     * @return array<int, array<string, mixed>>
     */
    public function versions(): array
    {
        return $this->pdo->query('SELECT v.id, v.created_at, v.must_accept, v.notified_at, (SELECT COUNT(*) FROM customers WHERE terms_version_id = v.id) AS customers,
            (SELECT COUNT(*) FROM orders WHERE terms_version_id = v.id) AS orders FROM terms_versions v WHERE v.shop_id = ' . Shop::id() . ' ORDER BY v.id DESC')->fetchAll();
    }

    /**
     * The newest version.
     *
     * @return array<string, mixed>|null Row from the terms_versions table, null if there is none
     */
    private function latest(): ?array
    {
        return $this->pdo->query('SELECT * FROM terms_versions WHERE shop_id = ' . Shop::id() . ' ORDER BY id DESC LIMIT 1')->fetch() ?: null;
    }

    /**
     * The present text in every language.
     *
     * @return array<int, array{language: string, title: string, content: string}>
     */
    private function texts(): array
    {
        $stmt = $this->pdo->prepare('SELECT language, title, COALESCE(content, \'\') AS content FROM pages WHERE shop_id = ? AND slug = ? ORDER BY language');
        $stmt->execute([Shop::id(), self::SLUG]);
        return $stmt->fetchAll();
    }
}
