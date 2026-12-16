<?php

declare(strict_types=1);

namespace App\Social\Messages\Streaks;

use App\Core\Database;
use App\Social\Messages\Battles\BattleRepository;
use Closure;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Dart Streak: série dní, kdy dvojice spolu něco dohrála (online zápas, Daily Duel dohraný oběma).
 * Aktivita se zapisuje jen ze serverových událostí, takže série nejde „nahonit“ klientem.
 * Den se počítá v Europe/Prague; série trvá, dokud je poslední společný den dnes nebo včera.
 */
final class PairStreaks
{
    public const TIMEZONE = 'Europe/Prague';
    public const MILESTONES = [3, 7, 14, 30, 50, 100, 365];
    private const HISTORY_DAYS = 28;

    /** @var Closure(int, string, string, array<string, mixed>): int|null systémová zpráva do konverzace */
    private ?Closure $postSystem = null;
    /** @var Closure(int, int, string, string): void push milníku: komu, konverzace (id), uuid konverzace, text */
    private Closure $push;

    public function __construct(private readonly Database $db, ?Closure $push = null)
    {
        $this->push = $push ?? static function (int $to, int $conversationId, string $uuid, string $text): void {
            \App\Social\SocialPush::make()->streak($to, $conversationId, $uuid, $text);
        };
    }

    public function setPostSystem(Closure $postSystem): void
    {
        $this->postSystem = $postSystem;
    }

    /** Náhradní push (testy). */
    public function setPush(Closure $push): void
    {
        $this->push = $push;
    }

    /**
     * Zapíše společnou aktivitu (opakování se stejným `source:ref` nic nezmění) a přepočítá sérii.
     * Nový milník oslaví systémovou zprávou a pushem (kdo má upozornění na sérii zapnutá).
     */
    public function record(int $conversationId, string $source, string $ref, ?int $at = null): void
    {
        $day = self::day($at ?? time());
        $stmt = $this->db->query(
            'INSERT IGNORE INTO social_pair_activity (conversation_id, day, source, ref) VALUES (?, ?, ?, ?)',
            [$conversationId, $day, $source, substr($ref, 0, 64)]
        );
        if ($stmt->rowCount() === 0) {
            return;
        }
        $reached = $this->recompute($conversationId);
        if ($reached !== null) {
            $this->celebrate($conversationId, $reached);
        }
    }

    /**
     * Dohraný online zápas dvojice (hook po dohrání, volá se pro každého hráče – zápis je idempotentní).
     * Skreč (kontumace bez hry) se nepočítá; dvojice bez konverzace sérii nemá.
     */
    public function recordMatch(Database $main, string $clientId): void
    {
        $rows = $main->fetchAll(
            "SELECT user_id, status, finished_at, JSON_EXTRACT(log, '$.forfeit') AS forfeit FROM matches
             WHERE client_id = ? AND kind = 'online' AND status IN ('finished', 'abandoned')",
            [$clientId]
        );
        if (count($rows) !== 2) {
            return;
        }
        foreach ($rows as $row) {
            if (in_array((string) ($row['forfeit'] ?? ''), ['true', '1'], true)) {
                return;
            }
        }
        if (!in_array('finished', array_column($rows, 'status'), true)) {
            return;
        }
        $a = (int) $rows[0]['user_id'];
        $b = (int) $rows[1]['user_id'];
        $conversation = $this->db->fetch('SELECT id FROM social_conversations WHERE user_low = ? AND user_high = ?', [min($a, $b), max($a, $b)]);
        if ($conversation === null) {
            return;
        }
        $at = null;
        foreach ($rows as $row) {
            if ($row['finished_at'] !== null) {
                $at = (int) strtotime((string) $row['finished_at'] . ' UTC');
            }
        }
        $this->record((int) $conversation['id'], 'match', $clientId, $at);
    }

    /**
     * Souhrn série pro hlavičku chatu a hub.
     *
     * @return array{current: int, longest: int, lastDay: ?string, today: bool, atRisk: bool, next: ?int}
     */
    public function summary(int $conversationId, ?int $now = null): array
    {
        $row = $this->db->fetch('SELECT * FROM social_streaks WHERE conversation_id = ?', [$conversationId]);

        return self::present($row, $now ?? time());
    }

    /**
     * Souhrny více konverzací najednou (seznam konverzací): [conversation_id => summary].
     *
     * @param list<int> $conversationIds
     * @return array<int, array{current: int, longest: int, lastDay: ?string, today: bool, atRisk: bool, next: ?int}>
     */
    public function summaries(array $conversationIds, ?int $now = null): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $conversationIds), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->fetchAll('SELECT * FROM social_streaks WHERE conversation_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids) as $row) {
            $out[(int) $row['conversation_id']] = self::present($row, $now ?? time());
        }

        return $out;
    }

    /**
     * Detail pro hub: souhrn, posledních 28 dní a milníky.
     *
     * @return array<string, mixed>
     */
    public function details(int $conversationId, ?int $now = null): array
    {
        $now ??= time();
        $row = $this->db->fetch('SELECT * FROM social_streaks WHERE conversation_id = ?', [$conversationId]);
        $summary = self::present($row, $now);
        $today = new DateTimeImmutable(self::day($now), new DateTimeZone(self::TIMEZONE));
        $from = $today->modify('-' . (self::HISTORY_DAYS - 1) . ' days')->format('Y-m-d');
        $active = [];
        foreach ($this->db->fetchAll(
            'SELECT day, COUNT(*) AS n FROM social_pair_activity WHERE conversation_id = ? AND day >= ? GROUP BY day',
            [$conversationId, $from]
        ) as $r) {
            $active[(string) $r['day']] = (int) $r['n'];
        }
        $history = [];
        for ($i = self::HISTORY_DAYS - 1; $i >= 0; $i--) {
            $d = $today->modify('-' . $i . ' days')->format('Y-m-d');
            $history[] = ['day' => $d, 'count' => $active[$d] ?? 0];
        }
        $celebrated = self::milestonesOf($row);
        $milestones = array_map(static fn (int $m): array => [
            'days' => $m,
            'reached' => $summary['current'] >= $m,
            'best' => $summary['longest'] >= $m,
            'celebrated' => in_array($m, $celebrated, true),
        ], self::MILESTONES);

        return $summary + ['history' => $history, 'milestones' => $milestones];
    }

    /** Přepočet ze dní aktivity; vrací nově dosažený milník (nejvyšší), nebo null. */
    public function recompute(int $conversationId): ?int
    {
        $days = array_map(static fn (array $r): string => (string) $r['day'], $this->db->fetchAll(
            'SELECT DISTINCT day FROM social_pair_activity WHERE conversation_id = ? ORDER BY day DESC LIMIT 800',
            [$conversationId]
        ));
        if ($days === []) {
            return null;
        }
        [$current, $started, $longest] = self::runs($days);
        $row = $this->db->fetch('SELECT * FROM social_streaks WHERE conversation_id = ?', [$conversationId]);
        // Nová série (jiný začátek) začíná bez oslavených milníků.
        $milestones = $row !== null && ($row['started_on'] ?? null) === $started ? self::milestonesOf($row) : [];
        $reached = null;
        foreach (self::MILESTONES as $m) {
            if ($current >= $m && !in_array($m, $milestones, true)) {
                $milestones[] = $m;
                $reached = $m;
            }
        }
        $data = [
            'current_days' => $current,
            'longest_days' => max($longest, (int) ($row['longest_days'] ?? 0)),
            'started_on' => $started,
            'last_day' => $days[0],
            'milestones' => json_encode(array_values($milestones), JSON_THROW_ON_ERROR),
            'updated_at' => BattleRepository::now3(),
        ];
        if ($row === null) {
            $this->db->query(
                'INSERT INTO social_streaks (conversation_id, current_days, longest_days, started_on, last_day, milestones, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE current_days = VALUES(current_days), longest_days = GREATEST(longest_days, VALUES(longest_days)),
                 started_on = VALUES(started_on), last_day = VALUES(last_day), milestones = VALUES(milestones), updated_at = VALUES(updated_at)',
                [$conversationId, $data['current_days'], $data['longest_days'], $data['started_on'], $data['last_day'], $data['milestones'], $data['updated_at']]
            );
        } else {
            $this->db->update('social_streaks', $data, 'conversation_id = :cid', ['cid' => $conversationId]);
        }

        return $reached;
    }

    /**
     * Série z dní (sestupně): [délka poslední série, její začátek, nejdelší].
     *
     * @param list<string> $days Y-m-d, sestupně, bez duplicit
     * @return array{0: int, 1: string, 2: int}
     */
    public static function runs(array $days): array
    {
        $current = 0;
        $started = $days[0];
        $longest = 0;
        $run = 0;
        $prev = null;
        $first = true;
        foreach ($days as $day) {
            $ts = strtotime($day . ' 12:00:00 UTC');
            if ($prev !== null && (int) round(($prev - $ts) / 86400) === 1) {
                $run++;
            } else {
                if ($prev !== null) {
                    $first = false;
                }
                $run = 1;
            }
            if ($first) {
                $current = $run;
                $started = $day;
            }
            $longest = max($longest, $run);
            $prev = $ts;
        }

        return [$current, $started, $longest];
    }

    /** Den v Europe/Prague (Y-m-d). */
    public static function day(int $at): string
    {
        return (new DateTimeImmutable('@' . $at))->setTimezone(new DateTimeZone(self::TIMEZONE))->format('Y-m-d');
    }

    /**
     * @param array<string, mixed>|null $row
     * @return array{current: int, longest: int, lastDay: ?string, today: bool, atRisk: bool, next: ?int}
     */
    private static function present(?array $row, int $now): array
    {
        $today = self::day($now);
        $yesterday = self::day($now - 86400);
        $last = $row === null ? null : (string) $row['last_day'];
        $alive = $last === $today || $last === $yesterday;
        $current = $alive ? (int) $row['current_days'] : 0;
        $next = null;
        foreach (self::MILESTONES as $m) {
            if ($m > $current) {
                $next = $m;
                break;
            }
        }

        return [
            'current' => $current,
            'longest' => (int) ($row['longest_days'] ?? 0),
            'lastDay' => $last,
            'today' => $last === $today,
            // Série trvá, ale dnes ještě nic: bez dnešní hry o ni přijdou.
            'atRisk' => $current > 0 && $last === $yesterday,
            'next' => $next,
        ];
    }

    /** @param array<string, mixed>|null $row @return list<int> */
    private static function milestonesOf(?array $row): array
    {
        $raw = $row === null ? null : json_decode((string) ($row['milestones'] ?? '[]'), true);

        return is_array($raw) ? array_values(array_map('intval', $raw)) : [];
    }

    private function celebrate(int $conversationId, int $days): void
    {
        $text = 'Společná série ' . $days . ' ' . self::daysWord($days) . ' v řadě! 🔥';
        if ($this->postSystem !== null) {
            ($this->postSystem)($conversationId, 'streak:' . $conversationId . ':' . $days . ':' . self::day(time()), 'system_event', [
                'type' => 'streak_milestone', 'text' => $text, 'icon' => 'flame.fill', 'days' => $days,
            ]);
        }
        $conversation = $this->db->fetch('SELECT uuid, user_low, user_high FROM social_conversations WHERE id = ?', [$conversationId]);
        if ($conversation === null) {
            return;
        }
        foreach ([(int) $conversation['user_low'], (int) $conversation['user_high']] as $member) {
            ($this->push)($member, $conversationId, (string) $conversation['uuid'], $text);
        }
    }

    public static function daysWord(int $days): string
    {
        return $days === 1 ? 'den' : ($days >= 2 && $days <= 4 ? 'dny' : 'dní');
    }
}
