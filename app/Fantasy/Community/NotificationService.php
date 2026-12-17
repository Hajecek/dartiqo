<?php

declare(strict_types=1);

namespace App\Fantasy\Community;

use App\Core\Database;
use App\Fantasy\FantasySettings;
use App\Fantasy\Support\Clock;
use App\Fantasy\Support\FantasyException;
use App\Fantasy\Support\Text;

/**
 * Herní notifikace: seznam v aplikaci (fantasy_notifications) a push přes existující PushService Dartiqo.
 *  - každý typ jde vypnout (fantasy_notification_preferences; výchozí zapnuto),
 *  - opakování brání dedupe_key (jedna událost = jedna notifikace),
 *  - push má denní strop a stará notifikace se už jako push neposílá; v aplikaci zůstane.
 */
final class NotificationService
{
    /** @var array<string, array{label: string, group: string}> */
    public const TYPES = [
        'GAMEWEEK_OPEN' => ['label' => 'Otevřené nové kolo', 'group' => 'Kolo'],
        'DEADLINE_24H' => ['label' => 'Zbývá 24 hodin do uzávěrky', 'group' => 'Kolo'],
        'DEADLINE_2H' => ['label' => 'Zbývají 2 hodiny do uzávěrky', 'group' => 'Kolo'],
        'LINEUP_INVALID' => ['label' => 'Sestava není platná', 'group' => 'Sestava'],
        'PLAYER_WITHDRAWN' => ['label' => 'Hráč ze sestavy se odhlásil', 'group' => 'Sestava'],
        'PLAYER_UNAVAILABLE' => ['label' => 'Hráč ze sestavy není dostupný', 'group' => 'Sestava'],
        'PLAYER_PERFORMANCE' => ['label' => 'Výjimečný výkon tvého hráče', 'group' => 'Výsledky'],
        'RESULTS_UPDATED' => ['label' => 'Oprava výsledků a bodů', 'group' => 'Výsledky'],
        'GAMEWEEK_RESULT' => ['label' => 'Výsledek kola', 'group' => 'Výsledky'],
        'REWARD' => ['label' => 'Rozpočtová odměna', 'group' => 'Výsledky'],
        'PRICE_CHANGE' => ['label' => 'Změna ceny tvých hráčů', 'group' => 'Trh'],
        'LEAGUE_INVITE' => ['label' => 'Pozvánka do ligy', 'group' => 'Komunita'],
        'TROPHY' => ['label' => 'Nová trofej', 'group' => 'Komunita'],
    ];

    /** @var array<int, array<string, bool>> */
    private array $prefCache = [];

    public function __construct(private readonly Database $db, private readonly FantasySettings $settings, private readonly Community $community)
    {
    }

    /**
     * Zapíše notifikaci, pokud ji uživatel nemá vypnutou a stejná událost ještě nebyla.
     *
     * @param array<string, scalar|null> $payload odkaz pro aplikaci (gameweek_id, league_id…)
     */
    public function notify(int $userId, string $type, string $title, string $body, array $payload, string $dedupeKey): bool
    {
        if (!isset(self::TYPES[$type]) || $userId < 1 || !$this->enabled($userId, $type)) {
            return false;
        }

        return $this->db->query(
            'INSERT IGNORE INTO fantasy_notifications (user_id, type, title, body, payload_json, dedupe_key, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$userId, $type, mb_substr($title, 0, 120), mb_substr($body, 0, 500), Text::json($payload), mb_substr($dedupeKey, 0, 96), Clock::nowSql()]
        )->rowCount() === 1;
    }

    public function enabled(int $userId, string $type): bool
    {
        if (!isset($this->prefCache[$userId])) {
            $this->prefCache[$userId] = [];
            foreach ($this->db->fetchAll('SELECT type, enabled FROM fantasy_notification_preferences WHERE user_id = ?', [$userId]) as $r) {
                $this->prefCache[$userId][(string) $r['type']] = (bool) $r['enabled'];
            }
        }

        return $this->prefCache[$userId][$type] ?? true;
    }

    /** @return array{notifications: list<array<string, mixed>>, unread: int, page: int, has_more: bool} */
    public function list(int $userId, int $page = 1, int $perPage = 30): array
    {
        $perPage = max(1, min(100, $perPage));
        $page = max(1, $page);
        $rows = $this->db->fetchAll('SELECT * FROM fantasy_notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT ? OFFSET ?', [$userId, $perPage + 1, ($page - 1) * $perPage]);
        $more = count($rows) > $perPage;

        return [
            'notifications' => array_map(static fn (array $r): array => [
                'id' => (int) $r['id'], 'type' => (string) $r['type'], 'title' => (string) $r['title'], 'body' => (string) $r['body'],
                'payload' => $r['payload_json'] === null ? (object) [] : (object) (json_decode((string) $r['payload_json'], true) ?: []),
                'read' => $r['read_at'] !== null, 'created_at' => (string) $r['created_at'],
            ], array_slice($rows, 0, $perPage)),
            'unread' => $this->unread($userId), 'page' => $page, 'has_more' => $more,
        ];
    }

    public function unread(int $userId): int
    {
        return (int) ($this->db->fetch('SELECT COUNT(*) c FROM fantasy_notifications WHERE user_id = ? AND read_at IS NULL', [$userId])['c'] ?? 0);
    }

    /** @param list<int>|null $ids null = všechny */
    public function markRead(int $userId, ?array $ids): int
    {
        if ($ids === null) {
            return $this->db->query('UPDATE fantasy_notifications SET read_at = ? WHERE user_id = ? AND read_at IS NULL', [Clock::nowSql(), $userId])->rowCount();
        }
        $ids = array_values(array_filter(array_map('intval', $ids), static fn (int $i): bool => $i > 0));
        if ($ids === []) {
            return 0;
        }

        return $this->db->query('UPDATE fantasy_notifications SET read_at = ? WHERE user_id = ? AND read_at IS NULL AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')',
            [Clock::nowSql(), $userId, ...$ids])->rowCount();
    }

    /** @return list<array{type: string, label: string, group: string, enabled: bool}> */
    public function preferences(int $userId): array
    {
        $out = [];
        foreach (self::TYPES as $type => $t) {
            $out[] = ['type' => $type, 'label' => $t['label'], 'group' => $t['group'], 'enabled' => $this->enabled($userId, $type)];
        }

        return $out;
    }

    /** @param array<string, mixed> $changes typ => bool */
    public function setPreferences(int $userId, array $changes): array
    {
        foreach ($changes as $type => $enabled) {
            if (!isset(self::TYPES[$type])) {
                throw FantasyException::invalid('UNKNOWN_NOTIFICATION_TYPE', 'Neznámý typ notifikace.');
            }
            $this->db->query('INSERT INTO fantasy_notification_preferences (user_id, type, enabled) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE enabled = VALUES(enabled)',
                [$userId, $type, filter_var($enabled, FILTER_VALIDATE_BOOL) ? 1 : 0]);
        }
        unset($this->prefCache[$userId]);

        return $this->preferences($userId);
    }

    /**
     * Odešle čekající notifikace jako push. Denní strop na uživatele; starší než max. stáří se už neposílají
     * (v aplikaci zůstanou). Notifikace přečtená dřív, než se poslala, se nepošle.
     *
     * @return array{sent: int, skipped: int}
     */
    public function dispatch(int $limit = 300): array
    {
        $now = Clock::now();
        $cap = $this->settings->int('notification_daily_push_cap');
        $oldest = $now->modify('-' . $this->settings->int('notification_push_max_age_hours') . ' hours')->format('Y-m-d H:i:s');
        $dayStart = $now->format('Y-m-d 00:00:00');
        $sent = $skipped = 0;
        $todayCount = [];
        foreach ($this->db->fetchAll("SELECT * FROM fantasy_notifications WHERE status = 'PENDING' ORDER BY created_at, id LIMIT ?", [$limit]) as $n) {
            $uid = (int) $n['user_id'];
            $todayCount[$uid] ??= (int) ($this->db->fetch("SELECT COUNT(*) c FROM fantasy_notifications WHERE user_id = ? AND status = 'SENT' AND sent_at >= ?", [$uid, $dayStart])['c'] ?? 0);
            $skip = $n['read_at'] !== null || (string) $n['created_at'] < $oldest || $todayCount[$uid] >= $cap;
            if ($skip) {
                $this->db->query("UPDATE fantasy_notifications SET status = 'SKIPPED' WHERE id = ? AND status = 'PENDING'", [(int) $n['id']]);
                $skipped++;
                continue;
            }
            // Nejdřív stav (souběžný běh by jinak poslal dvakrát), pak push
            if ($this->db->query("UPDATE fantasy_notifications SET status = 'SENT', sent_at = ? WHERE id = ? AND status = 'PENDING'", [$now->format('Y-m-d H:i:s'), (int) $n['id']])->rowCount() !== 1) {
                continue;
            }
            $data = ['kind' => (string) $n['type'], 'notification_id' => (string) $n['id']];
            foreach ((array) (json_decode((string) ($n['payload_json'] ?? '{}'), true) ?: []) as $k => $v) {
                if (is_scalar($v)) {
                    $data['fantasy_' . $k] = (string) $v;
                }
            }
            $this->community->push($uid, (string) $n['title'], (string) $n['body'], $data);
            $todayCount[$uid]++;
            $sent++;
        }

        return ['sent' => $sent, 'skipped' => $skipped];
    }
}
