<?php

declare(strict_types=1);

namespace App\Safety\Admin;

use App\Core\Database;
use App\Safety\Media\ExternalTools;
use App\Safety\ModerationState;
use App\Safety\Quarantine;
use App\Safety\SafetyShield;
use App\Safety\Severity;

/**
 * Read model Trust & Safety Center: všechny přehledy, fronty a seznamy pro admina.
 * Nic nemění (jen audit přístupu ke kritickému obsahu); zápisy jdou přes služby Safety Shieldu.
 * Hráči jsou v hlavní DB, moderace v DB Social: jména se dotahují dávkově podle id.
 */
final class TrustCenter
{
    public const PERIODS = ['24h' => 24, '7d' => 168, '30d' => 720, '90d' => 2160];
    public const QUEUE_DEFAULT = [ModerationState::UNDER_REVIEW, ModerationState::APPEALED, ModerationState::ERROR];
    public const PAGE = 25;

    private readonly Database $db;

    public function __construct(private readonly SafetyShield $shield)
    {
        $this->db = $shield->social();
    }

    /** Je DB Social zmigrovaná na Safety Shield? (bez tabulek se ukáže jen návod) */
    public function installed(): bool
    {
        return self::installedIn($this->db);
    }

    /** Bez vytvoření Shieldu (ten už při startu čte moderation_settings). */
    public static function installedIn(Database $db): bool
    {
        return $db->fetch("SHOW TABLES LIKE 'moderation_jobs'") !== null
            && $db->fetch("SHOW TABLES LIKE 'moderation_settings'") !== null
            && $db->fetch("SHOW TABLES LIKE 'moderation_admin_notes'") !== null;
    }

    // ------------------------------------------------------------------ Přehled

    /** @return array<string, mixed> */
/**
     * Kolik čeká na člověka: obsah k posouzení, nahlášený obsah, odvolání. Pro odznaky v menu admina.
     * Bez nainstalovaných tabulek nebo při chybě DB vrátí nuly, menu se kvůli tomu nesmí rozbít.
     *
     * @return array{queue: int, reports: int, appeals: int, total: int}
     */
    public static function pendingCounts(): array
    {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }
        $zero = ['queue' => 0, 'reports' => 0, 'appeals' => 0, 'total' => 0];
        try {
            $db = social_db();
            if (!self::installedIn($db)) {
                return $cached = $zero;
            }
            $queue = (int) ($db->fetch("SELECT COUNT(*) AS n FROM moderation_jobs WHERE superseded = 0 AND state IN ('UNDER_REVIEW', 'ERROR')")['n'] ?? 0);
            $reports = (int) ($db->fetch("SELECT COUNT(*) AS n FROM (SELECT 1 FROM moderation_reports WHERE status IN ('open', 'reviewing') GROUP BY content_type, content_id) g")['n'] ?? 0);
            $appeals = (int) ($db->fetch("SELECT COUNT(*) AS n FROM moderation_appeals WHERE status = 'pending'")['n'] ?? 0);

            return $cached = ['queue' => $queue, 'reports' => $reports, 'appeals' => $appeals, 'total' => $queue + $reports + $appeals];
        } catch (\Throwable) {
            return $cached = $zero;
        }
    }

        public function overview(string $period): array
    {
        $hours = self::PERIODS[$period] ?? self::PERIODS['7d'];
        $since = gmdate('Y-m-d H:i:s', time() - $hours * 3600);
        $t = (array) $this->db->fetch(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(state = 'APPROVED'), 0) AS approved,
                    COALESCE(SUM(state = 'REJECTED'), 0) AS rejected,
                    COALESCE(SUM(state = 'REMOVED'), 0) AS removed,
                    COALESCE(SUM(critical = 1), 0) AS critical,
                    AVG(processing_ms) AS avg_ms,
                    MAX(processing_ms) AS max_ms
             FROM moderation_jobs WHERE created_at >= ?",
            [$since]
        );
        $now = (array) $this->db->fetch(
            "SELECT COALESCE(SUM(state IN ('PENDING', 'SCANNING', 'ERROR')), 0) AS pending,
                    COALESCE(SUM(state = 'ERROR'), 0) AS failed,
                    COALESCE(SUM(state = 'UNDER_REVIEW'), 0) AS review,
                    COALESCE(SUM(state = 'APPEALED'), 0) AS appealed,
                    COALESCE(SUM(critical = 1 AND state IN ('UNDER_REVIEW', 'APPEALED', 'PENDING', 'SCANNING', 'ERROR')), 0) AS critical_open
             FROM moderation_jobs WHERE superseded = 0"
        );
        // Automatická rozhodnutí v období (první rozhodnutí po kontrole, bez moderátora).
        $auto = (array) $this->db->fetch(
            "SELECT COUNT(*) AS decided, COALESCE(SUM(d.to_state = 'APPROVED'), 0) AS approved,
                    COALESCE(SUM(d.to_state = 'APPROVED' AND EXISTS (
                        SELECT 1 FROM moderation_decisions h WHERE h.job_id = d.job_id AND h.id > d.id AND h.actor_id IS NOT NULL AND h.to_state IN ('REJECTED', 'REMOVED')
                    )), 0) AS reverted
             FROM moderation_decisions d WHERE d.from_state = 'SCANNING' AND d.actor_id IS NULL AND d.created_at >= ?",
            [$since]
        );
        $decided = (int) $auto['decided'];
        $autoApproved = (int) $auto['approved'];

        return [
            'period' => isset(self::PERIODS[$period]) ? $period : '7d',
            'total' => (int) $t['total'],
            'approved' => (int) $t['approved'],
            'rejected' => (int) $t['rejected'],
            'removed' => (int) $t['removed'],
            'critical' => (int) $t['critical'],
            'avg_ms' => $t['avg_ms'] === null ? null : (int) round((float) $t['avg_ms']),
            'max_ms' => $t['max_ms'] === null ? null : (int) $t['max_ms'],
            'pending' => (int) $now['pending'],
            'failed' => (int) $now['failed'],
            'review' => (int) $now['review'],
            'appealed' => (int) $now['appealed'],
            'critical_open' => (int) $now['critical_open'],
            'restrictions' => (int) ($this->db->fetch("SELECT COUNT(*) AS n FROM user_restrictions WHERE status = 'active' AND (ends_at IS NULL OR ends_at > UTC_TIMESTAMP())")['n'] ?? 0),
            'reports_open' => (int) ($this->db->fetch("SELECT COUNT(*) AS n FROM moderation_reports WHERE status IN ('open', 'reviewing')")['n'] ?? 0),
            'appeals_pending' => (int) ($this->db->fetch("SELECT COUNT(*) AS n FROM moderation_appeals WHERE status = 'pending'")['n'] ?? 0),
            'auto_decided' => $decided,
            'auto_approved' => $autoApproved,
            'auto_reverted' => (int) $auto['reverted'],
            'auto_rate' => $decided > 0 ? round($autoApproved / $decided * 100, 1) : null,
            'auto_precision' => $autoApproved > 0 ? round(($autoApproved - (int) $auto['reverted']) / $autoApproved * 100, 1) : null,
            'series' => $this->series($hours),
            'categories' => $this->categoryBreakdown($since),
            'types' => $this->db->fetchAll(
                "SELECT content_type, COUNT(*) AS total, COALESCE(SUM(state = 'APPROVED'), 0) AS approved,
                        COALESCE(SUM(state IN ('REJECTED', 'REMOVED')), 0) AS rejected,
                        COALESCE(SUM(state IN ('UNDER_REVIEW', 'APPEALED')), 0) AS review,
                        COALESCE(SUM(state IN ('PENDING', 'SCANNING', 'ERROR')), 0) AS pending
                 FROM moderation_jobs WHERE created_at >= ? GROUP BY content_type ORDER BY total DESC",
                [$since]
            ),
        ];
    }

    /**
     * Počty podle aktuálního stavu jobů v časových úsecích (24 h po hodinách, jinak po dnech).
     *
     * @return list<array{label: string, approved: int, rejected: int, review: int}>
     */
    private function series(int $hours): array
    {
        $hourly = $hours <= 24;
        $step = $hourly ? 3600 : 86400;
        $count = $hourly ? 24 : intdiv($hours, 24);
        $end = $hourly ? (intdiv(time(), 3600) + 1) * 3600 : strtotime(gmdate('Y-m-d', time()) . ' 00:00:00 UTC') + 86400;
        $start = $end - $count * $step;
        $format = $hourly ? '%Y-%m-%d %H:00' : '%Y-%m-%d';
        $rows = $this->db->fetchAll(
            "SELECT DATE_FORMAT(created_at, '{$format}') AS bucket,
                    COALESCE(SUM(state = 'APPROVED'), 0) AS approved,
                    COALESCE(SUM(state IN ('REJECTED', 'REMOVED')), 0) AS rejected,
                    COALESCE(SUM(state IN ('UNDER_REVIEW', 'APPEALED')), 0) AS review
             FROM moderation_jobs WHERE created_at >= ? GROUP BY bucket",
            [gmdate('Y-m-d H:i:s', $start)]
        );
        $byBucket = array_column($rows, null, 'bucket');
        $out = [];
        for ($i = 0; $i < $count; $i++) {
            $ts = $start + $i * $step;
            $key = $hourly ? gmdate('Y-m-d H:00', $ts) : gmdate('Y-m-d', $ts);
            $row = $byBucket[$key] ?? null;
            $out[] = [
                'label' => $hourly ? gmdate('H', $ts) . ':00' : gmdate('j. n.', $ts),
                'approved' => (int) ($row['approved'] ?? 0),
                'rejected' => (int) ($row['rejected'] ?? 0),
                'review' => (int) ($row['review'] ?? 0),
            ];
        }

        return $out;
    }

    /** @return list<array{category: string, count: int}> kategorie zachycené kontrolou (z categories, jinak reason_code) */
    private function categoryBreakdown(string $since): array
    {
        $counts = [];
        $rows = $this->db->fetchAll(
            "SELECT categories, reason_code FROM moderation_jobs
             WHERE created_at >= ? AND ((categories IS NOT NULL AND categories NOT IN ('[]', '{}')) OR reason_code IS NOT NULL)
             ORDER BY id DESC LIMIT 20000",
            [$since]
        );
        foreach ($rows as $row) {
            $cats = json_decode((string) ($row['categories'] ?? ''), true);
            $keys = is_array($cats) && $cats !== [] ? (array_is_list($cats) ? array_map('strval', $cats) : array_map('strval', array_keys($cats))) : [];
            if ($keys === [] && $row['reason_code'] !== null) {
                $keys = [(string) $row['reason_code']];
            }
            foreach (array_unique($keys) as $key) {
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }
        }
        arsort($counts);

        return array_map(static fn (string $k, int $n): array => ['category' => $k, 'count' => $n], array_keys($counts), array_values($counts));
    }

    // ------------------------------------------------------------------ Fronta

    /**
     * @param array{states?: list<string>, type?: string, severity?: string, page?: int} $f
     * @return array{items: list<array<string, mixed>>, total: int, page: int, pages: int}
     */
    public function queue(array $f, int $adminId): array
    {
        $states = array_values(array_intersect($f['states'] ?? self::QUEUE_DEFAULT, ModerationState::ALL));
        $states = $states === [] ? self::QUEUE_DEFAULT : $states;
        $where = ['j.superseded = 0', 'j.state IN (' . implode(',', array_fill(0, count($states), '?')) . ')'];
        $params = $states;
        if (($f['type'] ?? '') !== '' && in_array($f['type'], $this->shield->types(), true)) {
            $where[] = 'j.content_type = ?';
            $params[] = $f['type'];
        }
        if (($f['severity'] ?? '') !== '' && Severity::valid($f['severity'])) {
            $where[] = 'j.severity = ?';
            $params[] = $f['severity'];
        }
        $sql = implode(' AND ', $where);
        $total = (int) ($this->db->fetch("SELECT COUNT(*) AS n FROM moderation_jobs j WHERE {$sql}", $params)['n'] ?? 0);
        [$page, $pages, $offset] = self::paging($f['page'] ?? 1, $total);
        $jobs = $this->db->fetchAll(
            "SELECT j.* FROM moderation_jobs j WHERE {$sql} ORDER BY j.critical DESC, j.priority ASC, j.created_at ASC, j.id ASC LIMIT " . self::PAGE . ' OFFSET ' . $offset,
            $params
        );

        return ['items' => $this->hydrateJobs($jobs, $adminId), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /** Jeden job s detailem (pro odkazy z reportů, odvolání a historie hráče). @return array<string, mixed>|null */
    public function jobDetail(string $publicId, int $adminId): ?array
    {
        $job = $this->shield->jobByPublicId($publicId);

        return $job === null ? null : $this->hydrateJobs([$job], $adminId)[0];
    }

    /**
     * Doplní k jobům autora, výsledky kroků, historii rozhodnutí, reporty, odvolání a náhled obsahu.
     *
     * @param list<array<string, mixed>> $jobs
     * @return list<array<string, mixed>>
     */
    public function hydrateJobs(array $jobs, int $adminId): array
    {
        if ($jobs === []) {
            return [];
        }
        $ids = array_map(static fn (array $j): int => (int) $j['id'], $jobs);
        $in = implode(',', $ids);
        $results = [];
        foreach ($this->db->fetchAll("SELECT * FROM moderation_results WHERE job_id IN ({$in}) ORDER BY id") as $r) {
            $detail = json_decode((string) ($r['detail'] ?? ''), true);
            $r['detail'] = is_array($detail) ? $detail : [];
            $results[(int) $r['job_id']][] = $r;
        }
        $decisions = [];
        $actorIds = [];
        foreach ($this->db->fetchAll("SELECT * FROM moderation_decisions WHERE job_id IN ({$in}) ORDER BY id") as $d) {
            $decisions[(int) $d['job_id']][] = $d;
            if ($d['actor_id'] !== null) {
                $actorIds[] = (int) $d['actor_id'];
            }
        }
        $appeals = [];
        foreach ($this->db->fetchAll("SELECT * FROM moderation_appeals WHERE job_id IN ({$in})") as $a) {
            $appeals[(int) $a['job_id']] = $a;
        }
        $reports = [];
        foreach ($jobs as $j) {
            $key = $j['content_type'] . '|' . $j['content_id'];
            if (!isset($reports[$key])) {
                $reports[$key] = $this->db->fetch(
                    "SELECT COUNT(*) AS total, COALESCE(SUM(status IN ('open', 'reviewing')), 0) AS open, COALESCE(SUM(CASE WHEN status IN ('open', 'reviewing') THEN weight ELSE 0 END), 0) AS weight,
                            GROUP_CONCAT(DISTINCT reason ORDER BY reason SEPARATOR ',') AS reasons
                     FROM moderation_reports WHERE content_type = ? AND content_id = ?",
                    [$j['content_type'], $j['content_id']]
                );
            }
        }
        $users = $this->users([...array_map(static fn (array $j): int => (int) $j['author_id'], $jobs), ...$actorIds]);
        $canCritical = $this->isCriticalReviewer($adminId);
        $out = [];
        foreach ($jobs as $j) {
            $id = (int) $j['id'];
            $critical = (int) $j['critical'] === 1;
            $preview = null;
            $previewError = null;
            if (!$critical || $canCritical) {
                try {
                    $payload = $j['pending_payload'] === null ? null : json_decode((string) $j['pending_payload'], true);
                    $preview = $this->shield->adapter((string) $j['content_type'])->describe((string) $j['content_id'], is_array($payload) ? $payload : null);
                    $preview['media'] = array_map(fn (array $m, int $i): array => [
                        'kind' => (string) $m['kind'],
                        'index' => $i,
                        'exists' => is_file((string) $m['path']),
                        'restricted' => $this->isCriticalPath((string) $m['path']) && !$canCritical,
                    ], $preview['media'], array_keys($preview['media']));
                } catch (\Throwable $e) {
                    $previewError = 'Náhled nejde načíst: ' . mb_substr($e->getMessage(), 0, 160);
                }
                if ($critical) {
                    $this->shield->audit()->record($adminId, 'critical.view', (string) $j['content_type'], (string) $j['content_id'], null, null, 'Náhled kritického obsahu v Trust & Safety Center', ['job_id' => $id]);
                }
            }
            $cats = json_decode((string) ($j['categories'] ?? ''), true);
            $out[] = $j + [
                'author' => $users[(int) $j['author_id']] ?? null,
                'category_map' => is_array($cats) ? $cats : [],
                'results' => $results[$id] ?? [],
                'decisions' => array_map(static fn (array $d): array => $d + ['actor' => $d['actor_id'] === null ? null : ($users[(int) $d['actor_id']] ?? null)], $decisions[$id] ?? []),
                'appeal' => $appeals[$id] ?? null,
                'reports' => $reports[$j['content_type'] . '|' . $j['content_id']] ?? null,
                'preview' => $preview,
                'preview_error' => $previewError,
                'preview_restricted' => $critical && !$canCritical,
            ];
        }

        return $out;
    }

    // ------------------------------------------------------------------ Reporty

    /**
     * Reporty seskupené podle obsahu (identita nahlašujících jen tady, jen pro admina).
     *
     * @return array{groups: list<array<string, mixed>>, total: int, page: int, pages: int}
     */
    public function reports(string $status, int $page = 1): array
    {
        $statuses = match ($status) {
            'closed' => ['actioned', 'dismissed'],
            'all' => ['open', 'reviewing', 'actioned', 'dismissed'],
            default => ['open', 'reviewing'],
        };
        $marks = implode(',', array_fill(0, count($statuses), '?'));
        $total = (int) ($this->db->fetch("SELECT COUNT(*) AS n FROM (SELECT 1 FROM moderation_reports WHERE status IN ({$marks}) GROUP BY content_type, content_id) g", $statuses)['n'] ?? 0);
        [$page, $pages, $offset] = self::paging($page, $total);
        $groups = $this->db->fetchAll(
            "SELECT content_type, content_id, MAX(target_user_id) AS target_user_id, COUNT(*) AS reports, SUM(weight) AS weight,
                    MIN(created_at) AS first_at, MAX(created_at) AS last_at, MAX(job_id) AS job_id,
                    GROUP_CONCAT(DISTINCT status ORDER BY status SEPARATOR ',') AS statuses
             FROM moderation_reports WHERE status IN ({$marks}) GROUP BY content_type, content_id
             ORDER BY SUM(weight) DESC, MAX(created_at) DESC LIMIT " . self::PAGE . ' OFFSET ' . $offset,
            $statuses
        );
        $userIds = array_map(static fn (array $g): int => (int) $g['target_user_id'], $groups);
        foreach ($groups as $i => $g) {
            $rows = $this->db->fetchAll(
                "SELECT id, public_id, reporter_id, reason, note, weight, status, resolved_by, resolved_at, created_at FROM moderation_reports
                 WHERE content_type = ? AND content_id = ? AND status IN ({$marks}) ORDER BY id",
                [$g['content_type'], $g['content_id'], ...$statuses]
            );
            $reasons = [];
            foreach ($rows as $r) {
                $reasons[(string) $r['reason']] = ($reasons[(string) $r['reason']] ?? 0) + 1;
                $userIds[] = (int) $r['reporter_id'];
            }
            arsort($reasons);
            $groups[$i]['items'] = $rows;
            $groups[$i]['reasons'] = $reasons;
            $groups[$i]['job'] = $g['job_id'] !== null
                ? $this->shield->job((int) $g['job_id'])
                : $this->shield->latest((string) $g['content_type'], (string) $g['content_id']);
        }
        $users = $this->users($userIds);
        foreach ($groups as $i => $g) {
            $groups[$i]['target'] = $users[(int) $g['target_user_id']] ?? null;
            foreach ($g['items'] as $k => $r) {
                $groups[$i]['items'][$k]['reporter'] = $users[(int) $r['reporter_id']] ?? null;
            }
        }

        return ['groups' => $groups, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    // ------------------------------------------------------------------ Hráči

    /** @return list<array<string, mixed>> */
    public function searchUsers(string $q): array
    {
        $q = trim(mb_substr($q, 0, 60));
        if ($q === '') {
            return [];
        }
        $like = '%' . addcslashes(ltrim($q, '@'), '%_\\') . '%';

        return $this->shield->main()->fetchAll(
            'SELECT id, public_id, username, first_name, last_name, role, status, created_at FROM users
             WHERE public_id = ? OR username LIKE ? OR CONCAT(first_name, \' \', last_name) LIKE ? ORDER BY username = ? DESC, username LIMIT 30',
            [$q, $like, $like, ltrim($q, '@')]
        );
    }

    /** @return array<string, mixed>|null */
    public function userCase(int $userId): ?array
    {
        $user = $this->shield->main()->fetch('SELECT id, public_id, username, first_name, last_name, role, status, avatar_path, created_at FROM users WHERE id = ?', [$userId]);
        if ($user === null) {
            return null;
        }
        $strikes = $this->db->fetchAll('SELECT * FROM user_strikes WHERE user_id = ? ORDER BY id DESC LIMIT 200', [$userId]);
        foreach ($strikes as $i => $s) {
            if ($s['status'] === 'active' && $s['expires_at'] !== null && strtotime($s['expires_at'] . ' UTC') <= time()) {
                $strikes[$i]['status'] = 'expired';
            }
        }
        $restrictions = $this->db->fetchAll('SELECT * FROM user_restrictions WHERE user_id = ? ORDER BY id DESC LIMIT 200', [$userId]);
        foreach ($restrictions as $i => $r) {
            if ($r['status'] === 'active' && $r['ends_at'] !== null && strtotime($r['ends_at'] . ' UTC') <= time()) {
                $restrictions[$i]['status'] = 'expired';
            }
        }
        $notes = $this->db->fetchAll('SELECT * FROM moderation_admin_notes WHERE user_id = ? ORDER BY id DESC LIMIT 100', [$userId]);
        $appeals = $this->db->fetchAll('SELECT a.*, j.public_id AS job_public_id, j.content_type FROM moderation_appeals a LEFT JOIN moderation_jobs j ON j.id = a.job_id WHERE a.user_id = ? ORDER BY a.id DESC LIMIT 100', [$userId]);
        $jobs = $this->db->fetchAll('SELECT id, public_id, content_type, content_id, state, severity, reason_code, critical, superseded, trigger_source, report_count, created_at, decided_at FROM moderation_jobs WHERE author_id = ? ORDER BY id DESC LIMIT 100', [$userId]);
        $users = $this->users([
            ...array_map(static fn (array $n): int => (int) $n['author_id'], $notes),
            ...array_filter(array_map(static fn (array $s): int => (int) $s['created_by'], $strikes)),
            ...array_filter(array_map(static fn (array $r): int => (int) $r['created_by'], $restrictions)),
        ]);
        foreach ($notes as $i => $n) {
            $notes[$i]['author'] = $users[(int) $n['author_id']] ?? null;
        }
        $reports = (array) $this->db->fetch(
            "SELECT COUNT(*) AS against, COALESCE(SUM(status = 'actioned'), 0) AS actioned,
                    (SELECT COUNT(*) FROM moderation_reports WHERE reporter_id = ?) AS filed,
                    (SELECT COUNT(*) FROM moderation_reports WHERE reporter_id = ? AND status = 'dismissed') AS filed_dismissed
             FROM moderation_reports WHERE target_user_id = ?",
            [$userId, $userId, $userId]
        );

        return [
            'user' => $user,
            'standing' => $this->shield->strikes()->standing($userId),
            'strikes' => $strikes,
            'restrictions' => $restrictions,
            'notes' => $notes,
            'appeals' => $appeals,
            'jobs' => $jobs,
            'reports' => $reports,
            'people' => $users,
        ];
    }

    // ------------------------------------------------------------------ Odvolání

    /** @return list<array<string, mixed>> */
    public function appeals(string $status, int $adminId): array
    {
        $status = in_array($status, ['pending', 'upheld', 'overturned'], true) ? $status : 'pending';
        $rows = $this->db->fetchAll('SELECT * FROM moderation_appeals WHERE status = ? ORDER BY id ' . ($status === 'pending' ? 'ASC' : 'DESC') . ' LIMIT 100', [$status]);
        $jobIds = array_filter(array_map(static fn (array $a): int => (int) $a['job_id'], $rows));
        $jobs = [];
        if ($jobIds !== []) {
            foreach ($this->hydrateJobs($this->db->fetchAll('SELECT * FROM moderation_jobs WHERE id IN (' . implode(',', $jobIds) . ')'), $adminId) as $j) {
                $jobs[(int) $j['id']] = $j;
            }
        }
        $users = $this->users([...array_map(static fn (array $a): int => (int) $a['user_id'], $rows), ...array_filter(array_map(static fn (array $a): int => (int) $a['reviewer_id'], $rows))]);
        foreach ($rows as $i => $a) {
            $rows[$i]['user'] = $users[(int) $a['user_id']] ?? null;
            $rows[$i]['reviewer'] = $a['reviewer_id'] === null ? null : ($users[(int) $a['reviewer_id']] ?? null);
            $rows[$i]['job'] = $a['job_id'] === null ? null : ($jobs[(int) $a['job_id']] ?? null);
            $rows[$i]['restriction'] = $a['restriction_id'] === null ? null : $this->db->fetch('SELECT * FROM user_restrictions WHERE id = ?', [(int) $a['restriction_id']]);
        }

        return $rows;
    }

    // ------------------------------------------------------------------ Slovník, pravidla, nastavení

    /**
     * @param array{list?: string, language?: string, active?: string, q?: string, page?: int} $f
     * @return array{items: list<array<string, mixed>>, total: int, page: int, pages: int, counts: array<string, int>}
     */
    public function keywords(array $f): array
    {
        $where = ['1 = 1'];
        $params = [];
        if (in_array($f['list'] ?? '', KeywordRepository::LISTS, true)) {
            $where[] = 'list = ?';
            $params[] = $f['list'];
        }
        if (in_array($f['language'] ?? '', KeywordRepository::LANGUAGES, true)) {
            $where[] = 'language = ?';
            $params[] = $f['language'];
        }
        if (($f['active'] ?? '') === '1' || ($f['active'] ?? '') === '0') {
            $where[] = 'active = ?';
            $params[] = (int) $f['active'];
        }
        if (trim((string) ($f['q'] ?? '')) !== '') {
            $where[] = '(term LIKE ? OR category LIKE ? OR note LIKE ?)';
            $like = '%' . addcslashes(trim(mb_substr((string) $f['q'], 0, 120)), '%_\\') . '%';
            array_push($params, $like, $like, $like);
        }
        $sql = implode(' AND ', $where);
        $total = (int) ($this->db->fetch("SELECT COUNT(*) AS n FROM moderation_keywords WHERE {$sql}", $params)['n'] ?? 0);
        $per = 50;
        $pages = max(1, (int) ceil($total / $per));
        $page = max(1, min($pages, (int) ($f['page'] ?? 1)));
        $counts = (array) $this->db->fetch("SELECT COUNT(*) AS total, COALESCE(SUM(list = 'blacklist'), 0) AS blacklist, COALESCE(SUM(list = 'whitelist'), 0) AS whitelist, COALESCE(SUM(active = 0), 0) AS inactive FROM moderation_keywords");

        return [
            'items' => $this->db->fetchAll("SELECT * FROM moderation_keywords WHERE {$sql} ORDER BY list, language, term LIMIT {$per} OFFSET " . (($page - 1) * $per), $params),
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'counts' => array_map('intval', $counts),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function rules(): array
    {
        return $this->db->fetchAll('SELECT * FROM moderation_rules ORDER BY group_key, category');
    }

    // ------------------------------------------------------------------ Stav systému

    /** @return array<string, mixed> */
    public function health(): array
    {
        $settings = $this->shield->settings();
        $since = gmdate('Y-m-d H:i:s', time() - 86400);
        $calls = $this->db->fetchAll(
            "SELECT provider, COUNT(*) AS calls, COALESCE(SUM(ok = 0), 0) AS errors, COALESCE(SUM(rate_limited = 1), 0) AS rate_limited,
                    COALESCE(SUM(cached = 1), 0) AS cached, AVG(CASE WHEN cached = 0 THEN latency_ms END) AS avg_latency, MAX(created_at) AS last_at
             FROM moderation_api_calls WHERE created_at >= ? GROUP BY provider ORDER BY provider",
            [$since]
        );
        $jobs = (array) $this->db->fetch(
            "SELECT COALESCE(SUM(state = 'PENDING'), 0) AS pending, COALESCE(SUM(state = 'SCANNING'), 0) AS scanning, COALESCE(SUM(state = 'ERROR'), 0) AS failed,
                    COALESCE(SUM(state = 'SCANNING' AND locked_until < UTC_TIMESTAMP()), 0) AS stale_locks,
                    MIN(CASE WHEN state IN ('PENDING', 'SCANNING', 'ERROR') THEN created_at END) AS oldest_open,
                    COALESCE(SUM(attempts > 1), 0) AS retried, MAX(attempts) AS max_attempts
             FROM moderation_jobs WHERE superseded = 0"
        );
        $cache = (array) $this->db->fetch('SELECT COUNT(*) AS entries, COALESCE(SUM(hits), 0) AS hits, COALESCE(SUM(expires_at < UTC_TIMESTAMP()), 0) AS expired FROM moderation_cache');
        $openai = $this->db->fetch("SELECT COUNT(*) AS calls, COALESCE(SUM(cached = 1), 0) AS cached FROM moderation_api_calls WHERE provider = 'openai' AND created_at >= ?", [$since]);
        $heartbeat = null;
        $file = Quarantine::root() . '/worker.json';
        if (is_file($file)) {
            $data = json_decode((string) @file_get_contents($file), true);
            $heartbeat = is_array($data) ? $data : null;
        }

        return [
            'ai_configured' => $settings->aiConfigured(),
            'model' => (string) $settings->get('openai_model'),
            'ai_missing_policy' => (string) $settings->get('ai_missing_policy'),
            'calls' => $calls,
            'last_errors' => $this->db->fetchAll('SELECT provider, operation, http_status, rate_limited, error, created_at FROM moderation_api_calls WHERE ok = 0 ORDER BY id DESC LIMIT 10'),
            'cache' => array_map('intval', $cache),
            'cache_ratio' => (int) ($openai['calls'] ?? 0) > 0 ? round((int) $openai['cached'] / (int) $openai['calls'] * 100, 1) : null,
            'openai_calls' => (int) ($openai['calls'] ?? 0),
            'ocr' => $this->shield->ocr()->available(),
            'tesseract' => ExternalTools::tesseract(),
            'ffmpeg' => ExternalTools::ffmpeg(),
            'ffprobe' => ExternalTools::ffprobe(),
            'video' => $this->shield->video()->available(),
            'jobs' => $jobs,
            'oldest_open_age' => $jobs['oldest_open'] === null ? null : max(0, time() - (int) strtotime($jobs['oldest_open'] . ' UTC')),
            'recent_failures' => $this->db->fetchAll("SELECT public_id, content_type, attempts, last_error, updated_at FROM moderation_jobs WHERE state = 'ERROR' AND superseded = 0 ORDER BY updated_at DESC LIMIT 10"),
            'max_attempts_setting' => $settings->int('max_attempts'),
            'inline_processing' => $settings->bool('inline_processing'),
            'worker' => $heartbeat,
            'ruleset_version' => $settings->rulesetVersion(),
        ];
    }

    // ------------------------------------------------------------------ Audit

    /**
     * @param array{actor?: string, action?: string, subject_type?: string, subject_id?: string, page?: int} $f
     * @return array{items: list<array<string, mixed>>, total: int, page: int, pages: int, actions: list<string>, types: list<string>}
     */
    public function audit(array $f): array
    {
        $where = ['1 = 1'];
        $params = [];
        $actor = trim((string) ($f['actor'] ?? ''));
        if ($actor === 'system') {
            $where[] = 'actor_id IS NULL';
        } elseif ($actor !== '') {
            $found = ctype_digit($actor) ? (int) $actor : (int) ($this->shield->main()->fetch('SELECT id FROM users WHERE username = ? OR public_id = ?', [ltrim($actor, '@'), $actor])['id'] ?? -1);
            $where[] = 'actor_id = ?';
            $params[] = $found;
        }
        if (trim((string) ($f['action'] ?? '')) !== '') {
            $where[] = 'action LIKE ?';
            $params[] = addcslashes(trim(mb_substr((string) $f['action'], 0, 48)), '%_\\') . '%';
        }
        if (trim((string) ($f['subject_type'] ?? '')) !== '') {
            $where[] = 'subject_type = ?';
            $params[] = mb_substr(trim((string) $f['subject_type']), 0, 24);
        }
        if (trim((string) ($f['subject_id'] ?? '')) !== '') {
            $where[] = 'subject_id = ?';
            $params[] = mb_substr(trim((string) $f['subject_id']), 0, 64);
        }
        $sql = implode(' AND ', $where);
        $total = (int) ($this->db->fetch("SELECT COUNT(*) AS n FROM moderation_audit_logs WHERE {$sql}", $params)['n'] ?? 0);
        $per = 50;
        $pages = max(1, (int) ceil($total / $per));
        $page = max(1, min($pages, (int) ($f['page'] ?? 1)));
        $items = $this->db->fetchAll("SELECT * FROM moderation_audit_logs WHERE {$sql} ORDER BY id DESC LIMIT {$per} OFFSET " . (($page - 1) * $per), $params);
        $users = $this->users(array_filter(array_map(static fn (array $r): int => (int) $r['actor_id'], $items)));
        foreach ($items as $i => $r) {
            $items[$i]['actor'] = $r['actor_id'] === null ? null : ($users[(int) $r['actor_id']] ?? null);
        }

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'actions' => array_column($this->db->fetchAll('SELECT DISTINCT action FROM moderation_audit_logs ORDER BY action LIMIT 200'), 'action'),
            'types' => array_column($this->db->fetchAll('SELECT DISTINCT subject_type FROM moderation_audit_logs ORDER BY subject_type LIMIT 100'), 'subject_type'),
        ];
    }

    // ------------------------------------------------------------------ Média pro admina

    /**
     * Soubor média jobu pro admina. Cesta se nikdy nebere z požadavku: jen z adaptéru obsahu
     * a musí ležet v uploads/ nebo storage/ projektu. Kritický obsah jen pro critical_reviewer_ids;
     * každý přístup (i odmítnutý) jde do auditu.
     *
     * @return array{status: 'ok'|'missing'|'restricted', path?: string, kind?: string}
     */
    public function media(string $jobPublicId, int $index, int $adminId): array
    {
        $this->shield->assertAdmin($adminId);
        $job = $this->shield->jobByPublicId($jobPublicId);
        if ($job === null) {
            return ['status' => 'missing'];
        }
        $allowed = $this->isCriticalReviewer($adminId);
        if ((int) $job['critical'] === 1 && !$allowed) {
            $this->shield->audit()->record($adminId, 'critical.media_denied', (string) $job['content_type'], (string) $job['content_id'], null, null, null, ['job_id' => (int) $job['id'], 'index' => $index]);

            return ['status' => 'restricted'];
        }
        $payload = $job['pending_payload'] === null ? null : json_decode((string) $job['pending_payload'], true);
        try {
            $media = $this->shield->adapter((string) $job['content_type'])->describe((string) $job['content_id'], is_array($payload) ? $payload : null)['media'];
        } catch (\Throwable) {
            return ['status' => 'missing'];
        }
        $item = $media[$index] ?? null;
        if ($item === null) {
            return ['status' => 'missing'];
        }
        if ((int) $job['critical'] === 1 || $this->isCriticalPath((string) $item['path'])) {
            $this->shield->audit()->record($adminId, $allowed ? 'critical.media_view' : 'critical.media_denied', (string) $job['content_type'], (string) $job['content_id'], null, null, null, ['job_id' => (int) $job['id'], 'index' => $index]);
            if (!$allowed) {
                return ['status' => 'restricted'];
            }
        }
        $path = self::safePath((string) $item['path']);
        if ($path === null) {
            return ['status' => 'missing'];
        }

        return ['status' => 'ok', 'path' => $path, 'kind' => (string) $item['kind']];
    }

    /** Absolutní cesta uvnitř uploads/ nebo storage/ projektu, jinak null (ochrana proti path traversal). */
    public static function safePath(string $path): ?string
    {
        $real = realpath($path);
        if ($real === false || !is_file($real)) {
            return null;
        }
        $root = (string) realpath(dirname(__DIR__, 3));
        foreach (['uploads', 'storage'] as $dir) {
            $base = realpath($root . '/' . $dir);
            if ($base !== false && str_starts_with($real, $base . DIRECTORY_SEPARATOR)) {
                return $real;
            }
        }

        return null;
    }

    public function isCriticalPath(string $path): bool
    {
        $critical = Quarantine::root() . '/critical';
        $real = realpath($path);
        $base = realpath($critical);

        return str_contains($path, Quarantine::ROOT . '/critical/') || ($real !== false && $base !== false && str_starts_with($real, $base . DIRECTORY_SEPARATOR));
    }

    public function isCriticalReviewer(int $adminId): bool
    {
        return in_array($adminId, array_map('intval', (array) $this->shield->settings()->get('critical_reviewer_ids')), true);
    }

    // ------------------------------------------------------------------ Pomocné

    /**
     * @param list<int> $ids
     * @return array<int, array<string, mixed>> hráči z hlavní DB podle id
     */
    public function users(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            foreach ($this->shield->main()->fetchAll('SELECT id, public_id, username, first_name, last_name, role, status FROM users WHERE id IN (' . implode(',', $chunk) . ')') as $u) {
                $out[(int) $u['id']] = $u;
            }
        }

        return $out;
    }

    /** @return array{0: int, 1: int, 2: int} stránka, počet stránek, offset */
    private static function paging(mixed $page, int $total): array
    {
        $pages = max(1, (int) ceil($total / self::PAGE));
        $page = max(1, min($pages, (int) $page));

        return [$page, $pages, ($page - 1) * self::PAGE];
    }
}
