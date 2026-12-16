<?php

declare(strict_types=1);

namespace App\Tournaments\Admin;

use App\Tournaments\Ingest\Facts;
use App\Tournaments\Ingest\ImportContext;
use App\Tournaments\Radar\JobRunner;
use App\Tournaments\Support\Text;
use App\Tournaments\TournamentHub;
use App\Tournaments\TournamentRepository;
use App\Tournaments\TournamentSettings;
use InvalidArgumentException;

/**
 * Tournament Radar Control Center: přehled, správa turnajů, slučování, konflikty, zdroje, providery,
 * nastavení a export. Každý zásah jde do auditu.
 */
final class RadarAdmin
{
    /** Stavy, které admin nastavuje ručně. */
    public const ADMIN_STATUSES = ['published', 'pending_review', 'postponed', 'cancelled', 'rejected', 'archived'];

    public function __construct(private readonly TournamentHub $hub)
    {
    }

    /** @return array<string, mixed> */
    public function dashboard(): array
    {
        $db = $this->hub->db;
        $one = static fn (string $sql, array $p = []): int => (int) ($db->fetch($sql, $p)['c'] ?? 0);
        $today = gmdate('Y-m-d 00:00:00', time() - 0);
        $statuses = [];
        foreach ($db->fetchAll('SELECT status, COUNT(*) c FROM tournaments WHERE is_test = 0 GROUP BY status') as $r) {
            $statuses[(string) $r['status']] = (int) $r['c'];
        }
        $sources = [];
        foreach ($db->fetchAll('SELECT status, COUNT(*) c FROM tournament_sources GROUP BY status') as $r) {
            $sources[(string) $r['status']] = (int) $r['c'];
        }
        $byType = [];
        foreach ($db->fetchAll("SELECT dart_type, COUNT(*) c FROM tournaments WHERE is_test = 0 AND status IN ('published','updated','postponed') AND start_date >= CURDATE() GROUP BY dart_type") as $r) {
            $byType[(string) $r['dart_type']] = (int) $r['c'];
        }
        $byCountry = [];
        foreach ($db->fetchAll("SELECT COALESCE(country_code, '?') cc, COUNT(*) c FROM tournaments WHERE is_test = 0 AND status IN ('published','updated','postponed') AND start_date >= CURDATE() GROUP BY cc") as $r) {
            $byCountry[(string) $r['cc']] = (int) $r['c'];
        }
        $providers = [];
        foreach ($this->hub->providers->all() as $key => $p) {
            $providers[] = ['key' => $key, 'label' => $p->label(), 'enabled' => $this->hub->providers->enabled($key), 'usable' => $this->hub->providers->usable($key),
                'reason' => $p->unavailableReason(), 'paid' => $p->paid()];
        }

        return [
            'statuses' => $statuses,
            'total' => array_sum($statuses),
            'foundToday' => $one('SELECT COUNT(*) c FROM tournaments WHERE is_test = 0 AND discovered_at >= ?', [$today]),
            'upcoming30' => $one("SELECT COUNT(*) c FROM tournaments WHERE is_test = 0 AND status IN ('published','updated','postponed') AND start_date BETWEEN CURDATE() AND CURDATE() + INTERVAL 30 DAY"),
            'byType' => $byType,
            'byCountry' => $byCountry,
            'sources' => $sources,
            'providers' => $providers,
            'openDuplicates' => $one("SELECT COUNT(*) c FROM tournament_duplicate_candidates WHERE status = 'open'"),
            'openConflicts' => $one("SELECT COUNT(*) c FROM tournament_change_history WHERE state = 'conflict'"),
            'openReports' => $one("SELECT COUNT(*) c FROM tournament_reports WHERE status = 'open'"),
            'pendingClaims' => $one("SELECT COUNT(*) c FROM tournament_claim_requests WHERE status = 'pending'"),
            'queue' => ['queued' => $one("SELECT COUNT(*) c FROM tournament_discovery_jobs WHERE kind = 'item' AND status = 'queued'"),
                'failed' => $one("SELECT COUNT(*) c FROM tournament_discovery_jobs WHERE kind = 'item' AND status = 'failed'"),
                'running' => $one("SELECT COUNT(*) c FROM tournament_discovery_jobs WHERE status = 'running'")],
            'errors24h' => $one("SELECT COUNT(*) c FROM tournament_import_logs WHERE outcome = 'failed' AND created_at >= ?", [gmdate('Y-m-d H:i:s', time() - 86400)])
                + $one("SELECT COUNT(*) c FROM tournament_discovery_jobs WHERE status = 'failed' AND created_at >= ?", [gmdate('Y-m-d H:i:s', time() - 86400)]),
            'costToday' => $this->hub->meter->today(),
            'costMonth' => $this->hub->meter->month(),
            'budget' => ['daily' => $this->hub->settings->float('daily_budget_usd'), 'monthly' => $this->hub->settings->float('monthly_budget_usd'),
                'webSearch' => $this->hub->settings->int('daily_web_search_limit')],
            'estimate' => $this->estimate(),
            'paused' => $this->hub->settings->bool('radar_paused'),
            'openAiConfigured' => \App\Tournaments\Radar\OpenAiClient::configured(),
            'nextRuns' => $this->hub->runner()->nextRuns(),
            'lastRuns' => $db->fetchAll("SELECT * FROM tournament_discovery_jobs WHERE kind = 'run' ORDER BY id DESC LIMIT 12"),
            'lastSuccess' => $db->fetch("SELECT finished_at FROM tournament_discovery_jobs WHERE kind = 'run' AND status = 'done' ORDER BY id DESC LIMIT 1")['finished_at'] ?? null,
        ];
    }

    /**
     * Odhad měsíčních nákladů z průměru posledních 7 dní a z nastavení (počet dotazů × cena web search).
     *
     * @return array{avgDaily: float, monthProjection: float, plannedDaily: float}
     */
    public function estimate(): array
    {
        $week = $this->hub->meter->since(gmdate('Y-m-d H:i:s', time() - 7 * 86400));
        $avg = round((float) ($week['cost'] ?? 0) / 7, 4);
        $s = $this->hub->settings;
        $searches = $s->int('queries_per_run') + $s->int('facebook_queries_per_run');
        $planned = round($searches * $s->float('price_web_search_per_k') / 1000 + $searches * 0.004, 4);

        return ['avgDaily' => $avg, 'monthProjection' => round(max($avg, $planned) * 30, 2), 'plannedDaily' => $planned];
    }

    /**
     * @param array<string, mixed> $f
     * @return array{items: list<array<string, mixed>>, total: int, page: int, pages: int}
     */
    public function tournaments(array $f, int $perPage = 40): array
    {
        $where = ['1 = 1'];
        $p = [];
        $status = (string) ($f['status'] ?? '');
        if ($status === 'visible') {
            $where[] = "t.status IN ('published','updated','postponed','cancelled')";
        } elseif (in_array($status, TournamentRepository::STATUSES, true)) {
            $where[] = 't.status = ?';
            $p[] = $status;
        }
        if (in_array($f['type'] ?? '', Facts::DART_TYPES, true)) {
            $where[] = 't.dart_type = ?';
            $p[] = $f['type'];
        }
        if (is_string($f['country'] ?? null) && preg_match('/^[A-Z]{2}$/', $f['country']) === 1) {
            $where[] = 't.country_code = ?';
            $p[] = $f['country'];
        }
        if (($f['when'] ?? '') === 'upcoming') {
            $where[] = 't.start_date >= CURDATE()';
        } elseif (($f['when'] ?? '') === 'past') {
            $where[] = 't.start_date < CURDATE()';
        }
        if (($f['conflict'] ?? '') === '1') {
            $where[] = "t.verification_status = 'conflict'";
        }
        if (($f['test'] ?? '') !== '1') {
            $where[] = 't.is_test = 0';
        }
        $q = Text::clean($f['q'] ?? null, 120);
        if ($q !== null) {
            if (ctype_digit($q)) {
                $where[] = 't.id = ?';
                $p[] = (int) $q;
            } else {
                $where[] = '(t.title LIKE ? OR t.city LIKE ? OR t.venue_name LIKE ? OR t.primary_source_url LIKE ?)';
                $like = '%' . addcslashes($q, '%_\\') . '%';
                array_push($p, $like, $like, $like, $like);
            }
        }
        $sql = implode(' AND ', $where);
        $total = (int) ($this->hub->db->fetch("SELECT COUNT(*) c FROM tournaments t WHERE $sql", $p)['c'] ?? 0);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($pages, max(1, (int) ($f['page'] ?? 1)));
        $order = ($f['sort'] ?? '') === 'new' ? 't.id DESC' : 't.start_date IS NULL, t.start_date, t.id';
        $items = $this->hub->db->fetchAll("SELECT t.*, (SELECT COUNT(*) FROM tournament_source_links l WHERE l.tournament_id = t.id) AS link_count FROM tournaments t WHERE $sql ORDER BY $order LIMIT $perPage OFFSET " . (($page - 1) * $perPage), $p);

        return ['items' => $items, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /** @return array<string, mixed> */
    public function tournament(int $id): array
    {
        $t = $this->hub->repo->find($id) ?? throw new InvalidArgumentException('Turnaj nenalezen.');
        $db = $this->hub->db;

        return [
            'tournament' => $t,
            'links' => $this->hub->repo->links($id),
            'verification' => $db->fetchAll('SELECT * FROM tournament_verification_logs WHERE tournament_id = ? ORDER BY id DESC LIMIT 10', [$id]),
            'changes' => $db->fetchAll('SELECT * FROM tournament_change_history WHERE tournament_id = ? ORDER BY id DESC LIMIT 60', [$id]),
            'imports' => $db->fetchAll('SELECT id, job_id, provider, url, outcome, message, created_at FROM tournament_import_logs WHERE tournament_id = ? ORDER BY id DESC LIMIT 30', [$id]),
            'reports' => $db->fetchAll('SELECT * FROM tournament_reports WHERE tournament_id = ? ORDER BY id DESC LIMIT 30', [$id]),
            'duplicates' => $db->fetchAll("SELECT d.*, o.title AS other_title, o.start_date AS other_date, o.city AS other_city, o.status AS other_status FROM tournament_duplicate_candidates d JOIN tournaments o ON o.id = IF(d.tournament_id = ?, d.other_id, d.tournament_id) WHERE (d.tournament_id = ? OR d.other_id = ?) ORDER BY d.id DESC LIMIT 20", [$id, $id, $id]),
            'evaluation' => $this->hub->verifier->evaluate($t),
            'counts' => $db->fetch("SELECT (SELECT COUNT(*) FROM tournament_favorites WHERE tournament_id = ?) AS saved, (SELECT COUNT(*) FROM tournament_attendees WHERE tournament_id = ? AND status = 'going') AS going, (SELECT COUNT(*) FROM tournament_attendees WHERE tournament_id = ? AND status = 'interested') AS interested", [$id, $id, $id]),
        ];
    }

    /** Ruční změna stavu (schválení, zamítnutí, zrušení, odklad, archivace). */
    public function setStatus(int $adminId, int $id, string $status, ?string $reason): void
    {
        if (!in_array($status, self::ADMIN_STATUSES, true)) {
            throw new InvalidArgumentException('Neplatný stav.');
        }
        $t = $this->hub->repo->find($id) ?? throw new InvalidArgumentException('Turnaj nenalezen.');
        if ($status === 'published' && ($t['start_date'] === null || ($t['city'] === null && $t['venue_name'] === null) || $t['primary_source_url'] === null)) {
            throw new InvalidArgumentException('Turnaj bez data, místa nebo zdroje nelze zveřejnit. Doplň údaje.');
        }
        $old = (string) $t['status'];
        $this->hub->repo->recordChange($id, 'status', $old, $status, 'admin', null, $adminId);
        $this->hub->repo->setStatus($id, $status, Text::clean($reason, 255));
        $extra = ['locked_fields' => array_values(array_unique(array_merge(TournamentRepository::locked($t), ['status'])))];
        if ($status === 'published') {
            $extra['verification_status'] = in_array($t['verification_status'], ['organizer_verified'], true) ? $t['verification_status'] : 'admin_verified';
        }
        $this->hub->repo->update($id, $extra);
        $this->hub->db->insert('tournament_verification_logs', ['tournament_id' => $id, 'kind' => 'admin', 'decision' => $status, 'score' => null,
            'checks' => json_encode(['reason' => Text::clean($reason, 255)], JSON_UNESCAPED_UNICODE), 'actor_id' => $adminId]);
        $wasVisible = in_array($old, TournamentRepository::VISIBLE, true);
        if ($status === 'published' && !$wasVisible) {
            $this->hub->notifier->published($id);
        } elseif (in_array($status, ['cancelled', 'postponed'], true) && $wasVisible && $old !== $status) {
            $this->hub->notifier->changed($id, [$status]);
        }
        $this->hub->audit->record($adminId, 'tournament_status', 'tournament', $id, $old . ' → ' . $status);
    }

    /** Spustí znovu automatické ověření jednoho turnaje. @return array<string, mixed> */
    public function reverify(int $adminId, int $id): array
    {
        $out = $this->hub->verifier->verify($id, 'recheck', $adminId);
        $this->hub->audit->record($adminId, 'tournament_reverify', 'tournament', $id, (string) ($out['decision'] ?? ''));

        return $out;
    }

    /**
     * Úprava adminem. Změněná pole se zamknou (import je nepřepíše) a zapíšou do historie.
     *
     * @param array<string, mixed> $in pole z Claims::EDITABLE + country_code
     * @return list<string>
     */
    public function edit(int $adminId, int $id, array $in): array
    {
        $t = $this->hub->repo->find($id) ?? throw new InvalidArgumentException('Turnaj nenalezen.');
        $fields = array_merge(\App\Tournaments\Community\Claims::EDITABLE, ['country_code', 'district']);
        $in = array_intersect_key(array_map(static fn (mixed $v): mixed => is_string($v) && trim($v) === '' ? null : $v, $in), array_flip($fields));
        $merged = [];
        foreach (Facts::FIELDS as $f) {
            $merged[$f] = array_key_exists($f, $in) ? $in[$f] : TournamentRepository::value($t, $f);
        }
        $merged['title'] = $in['title'] ?? $t['title'];
        $facts = Facts::normalize($merged, $t['primary_source_url']);
        $changes = [];
        $update = [];
        foreach ($fields as $f) {
            if (!array_key_exists($f, $in) || !array_key_exists($f, $facts)) {
                continue;
            }
            $old = TournamentRepository::value($t, $f);
            $new = $facts[$f];
            if ((string) $old === (string) $new) {
                continue;
            }
            $update[$f] = $new;
            $changes[] = $f;
            $this->hub->repo->recordChange($id, $f, $old, $new, 'admin', null, $adminId);
        }
        if ($changes === []) {
            return [];
        }
        $update['locked_fields'] = array_values(array_unique(array_merge(TournamentRepository::locked($t), $changes)));
        $update['last_changed_at'] = gmdate('Y-m-d H:i:s');
        if (array_intersect($changes, ['street', 'venue_name', 'city', 'postal_code', 'country_code']) !== []) {
            $update['lat'] = null;
            $update['lng'] = null;
            $update['geo_precision'] = 'none';
        }
        $this->hub->repo->update($id, $update);
        if (isset($update['lat'])) {
            $this->hub->pipeline->geocode($id, true);
        }
        $notify = array_values(array_intersect($changes, Facts::NOTIFY_FIELDS));
        if ($notify !== [] && in_array($t['status'], TournamentRepository::VISIBLE, true)) {
            if (in_array($t['status'], ['published'], true)) {
                $this->hub->repo->setStatus($id, 'updated', 'Upraveno administrátorem');
            }
            $this->hub->notifier->changed($id, $notify);
        }
        $this->hub->audit->record($adminId, 'tournament_edit', 'tournament', $id, implode(',', $changes));

        return $changes;
    }

    /** Odemkne zamčená pole (import je zase smí aktualizovat). @param list<string> $fields */
    public function unlock(int $adminId, int $id, array $fields): void
    {
        $t = $this->hub->repo->find($id) ?? throw new InvalidArgumentException('Turnaj nenalezen.');
        $this->hub->repo->update($id, ['locked_fields' => array_values(array_diff(TournamentRepository::locked($t), $fields))]);
        $this->hub->audit->record($adminId, 'tournament_unlock', 'tournament', $id, implode(',', $fields));
    }

    /**
     * Ruční přidání turnaje adminem (přes stejnou pipeline: deduplikace, ověření, upozornění).
     *
     * @param array<string, mixed> $in
     * @return array{outcome: string, tournament_id: int|null, message: string}
     */
    public function create(int $adminId, array $in): array
    {
        $url = Text::normalizeUrl((string) ($in['source_url'] ?? ''));
        if ($url === null) {
            throw new InvalidArgumentException('Zadej odkaz na zdroj (web pořadatele, Facebook událost, plakát…). Bez zdroje turnaj nezveřejníme.');
        }
        unset($in['source_url']);
        $in = array_map(static fn (mixed $v): mixed => is_string($v) && trim($v) === '' ? null : $v, $in);
        $in['confidence'] = 1.0;
        $out = $this->hub->pipeline->ingest($in, new ImportContext('manual_import', 'manual', 90, 'manual_admin', null, null, null, $adminId,
            ($in['is_test'] ?? null) === '1'), $url);
        $this->hub->audit->record($adminId, 'tournament_create', 'tournament', $out['tournament_id'], $out['outcome']);

        return $out;
    }

    /**
     * Sloučí `$dropId` do `$keepId`: přesune zdroje, uložení, účasti, komentáře, aktuality a nahlášení,
     * doplní chybějící údaje a odstraněný záznam označí jako zamítnutý.
     */
    public function merge(int $adminId, int $keepId, int $dropId): void
    {
        if ($keepId === $dropId) {
            throw new InvalidArgumentException('Vyber dva různé turnaje.');
        }
        $keep = $this->hub->repo->find($keepId) ?? throw new InvalidArgumentException('Turnaj nenalezen.');
        $drop = $this->hub->repo->find($dropId) ?? throw new InvalidArgumentException('Turnaj nenalezen.');
        if ($drop['status'] === 'rejected' && str_starts_with((string) $drop['status_reason'], 'Sloučeno')) {
            throw new InvalidArgumentException('Tento turnaj už byl sloučen.');
        }
        $db = $this->hub->db;
        $db->transaction(function () use ($db, $keep, $drop, $keepId, $dropId, $adminId): void {
            $db->query('UPDATE IGNORE tournament_source_links SET tournament_id = ?, is_primary = 0 WHERE tournament_id = ?', [$keepId, $dropId]);
            $db->query('DELETE FROM tournament_source_links WHERE tournament_id = ?', [$dropId]);
            $db->query('INSERT IGNORE INTO tournament_favorites (user_id, tournament_id, created_at) SELECT user_id, ?, created_at FROM tournament_favorites WHERE tournament_id = ?', [$keepId, $dropId]);
            $db->query('DELETE FROM tournament_favorites WHERE tournament_id = ?', [$dropId]);
            $db->query('INSERT IGNORE INTO tournament_attendees (user_id, tournament_id, status, visibility, created_at) SELECT user_id, ?, status, visibility, created_at FROM tournament_attendees WHERE tournament_id = ?', [$keepId, $dropId]);
            $db->query('DELETE FROM tournament_attendees WHERE tournament_id = ?', [$dropId]);
            foreach (['tournament_comments', 'tournament_updates'] as $table) {
                $db->query("UPDATE $table SET tournament_id = ? WHERE tournament_id = ?", [$keepId, $dropId]);
            }
            $db->query('UPDATE IGNORE tournament_reports SET tournament_id = ? WHERE tournament_id = ?', [$keepId, $dropId]);
            $fill = [];
            $locked = TournamentRepository::locked($keep);
            foreach (Facts::FIELDS as $f) {
                if (in_array($f, $locked, true) || !array_key_exists($f, $keep)) {
                    continue;
                }
                if (($keep[$f] === null || $keep[$f] === '' || ($f === 'dart_type' && $keep[$f] === 'UNKNOWN')) && $drop[$f] !== null && $drop[$f] !== '' && !($f === 'dart_type' && $drop[$f] === 'UNKNOWN')) {
                    $fill[$f] = $drop[$f];
                    $this->hub->repo->recordChange($keepId, $f, null, $drop[$f], 'admin', null, $adminId);
                }
            }
            foreach (['lat', 'lng', 'geo_precision', 'poster_path'] as $f) {
                if ($keep[$f] === null || $keep[$f] === 'none') {
                    if ($drop[$f] !== null && $drop[$f] !== 'none') {
                        $fill[$f] = $drop[$f];
                    }
                }
            }
            if ((int) ($keep['claimed_by_user_id'] ?? 0) === 0 && (int) ($drop['claimed_by_user_id'] ?? 0) > 0) {
                $fill['claimed_by_user_id'] = $drop['claimed_by_user_id'];
            }
            $fill['source_trust'] = max((int) $keep['source_trust'], (int) $drop['source_trust']);
            $this->hub->repo->update($keepId, $fill);
            $this->hub->repo->setStatus($dropId, 'rejected', 'Sloučeno do #' . $keepId);
            $db->query("UPDATE tournament_duplicate_candidates SET status = 'merged', resolved_by = ?, resolved_at = ? WHERE status = 'open' AND ((tournament_id = ? AND other_id = ?) OR (tournament_id = ? AND other_id = ?))",
                [$adminId, gmdate('Y-m-d H:i:s'), $keepId, $dropId, $dropId, $keepId]);
            $db->query("UPDATE tournament_duplicate_candidates SET tournament_id = IF(tournament_id = ?, ?, tournament_id), other_id = IF(other_id = ?, ?, other_id) WHERE status = 'open' AND (tournament_id = ? OR other_id = ?) AND NOT (tournament_id = ? AND other_id = ?)",
                [$dropId, $keepId, $dropId, $keepId, $dropId, $dropId, $keepId, $keepId]);
            $this->hub->repo->recordChange($dropId, 'status', $drop['status'], 'rejected', 'admin', null, $adminId);
        });
        $this->hub->audit->record($adminId, 'tournament_merge', 'tournament', $keepId, 'Sloučeno #' . $dropId);
    }

    /** Rozhodnutí o kandidátovi na duplicitu: `merge` (ponechá $keepId) nebo `distinct`. */
    public function duplicate(int $adminId, int $candidateId, string $decision, ?int $keepId = null): void
    {
        $c = $this->hub->db->fetch("SELECT * FROM tournament_duplicate_candidates WHERE id = ? AND status = 'open'", [$candidateId]) ?? throw new InvalidArgumentException('Kandidát nenalezen nebo už vyřízený.');
        if ($decision === 'distinct') {
            $this->hub->db->update('tournament_duplicate_candidates', ['status' => 'distinct', 'resolved_by' => $adminId, 'resolved_at' => gmdate('Y-m-d H:i:s')], 'id = :where_id', ['where_id' => $candidateId]);
            $this->hub->audit->record($adminId, 'duplicate_distinct', 'tournament', (int) $c['tournament_id'], '#' . $c['other_id']);

            return;
        }
        $a = (int) $c['tournament_id'];
        $b = (int) $c['other_id'];
        $keep = $keepId === $b ? $b : $a;
        $this->merge($adminId, $keep, $keep === $a ? $b : $a);
    }

    /** Konflikt zdrojů: `accept` použije novou hodnotu (a pole zamkne), `dismiss` ponechá stávající. */
    public function conflict(int $adminId, int $changeId, bool $accept): void
    {
        $c = $this->hub->db->fetch("SELECT * FROM tournament_change_history WHERE id = ? AND state = 'conflict'", [$changeId]) ?? throw new InvalidArgumentException('Konflikt nenalezen nebo už vyřízený.');
        $id = (int) $c['tournament_id'];
        if ($accept) {
            $field = (string) $c['field'];
            if ($field === 'status') {
                $this->setStatus($adminId, $id, (string) $c['new_value'], 'Potvrzeno z konfliktu');
            } else {
                $this->edit($adminId, $id, [$field => $c['new_value']]);
            }
        }
        $this->hub->db->update('tournament_change_history', ['state' => $accept ? 'resolved' : 'dismissed', 'actor_id' => $adminId], 'id = :where_id', ['where_id' => $changeId]);
        if ((int) ($this->hub->db->fetch("SELECT COUNT(*) c FROM tournament_change_history WHERE tournament_id = ? AND state = 'conflict'", [$id])['c'] ?? 0) === 0) {
            $this->hub->db->query("UPDATE tournaments SET verification_status = IF(claimed_by_user_id IS NULL, 'admin_verified', 'organizer_verified') WHERE id = ? AND verification_status = 'conflict'", [$id]);
        }
        $this->hub->audit->record($adminId, $accept ? 'conflict_accept' : 'conflict_dismiss', 'tournament', $id, (string) $c['field']);
    }

    public function report(int $adminId, int $reportId, bool $resolve): void
    {
        $r = $this->hub->db->fetch("SELECT * FROM tournament_reports WHERE id = ? AND status = 'open'", [$reportId]) ?? throw new InvalidArgumentException('Hlášení nenalezeno nebo už vyřízené.');
        $this->hub->db->update('tournament_reports', ['status' => $resolve ? 'resolved' : 'dismissed', 'resolved_by' => $adminId, 'resolved_at' => gmdate('Y-m-d H:i:s')], 'id = :where_id', ['where_id' => $reportId]);
        $this->hub->audit->record($adminId, $resolve ? 'report_resolve' : 'report_dismiss', 'tournament', (int) $r['tournament_id'], (string) $r['reason']);
    }

    // ------------------------------------------------------------------ Zdroje, providery, dotazy, nastavení

    public function addSource(int $adminId, string $name, string $url, string $kind, int $trust): void
    {
        $url = Text::normalizeUrl($url) ?? throw new InvalidArgumentException('Neplatná adresa zdroje.');
        if (!$this->hub->jobs()->addSource($name, $url, $kind, 'admin', max(0, min(100, $trust)))) {
            throw new InvalidArgumentException('Zdroj už existuje nebo adresa není veřejná.');
        }
        $this->hub->audit->record($adminId, 'source_add', 'source', null, $url);
    }

    public function sourceStatus(int $adminId, int $sourceId, string $status): void
    {
        if (!in_array($status, ['active', 'paused', 'pending'], true)) {
            throw new InvalidArgumentException('Neplatný stav zdroje.');
        }
        $this->hub->db->update('tournament_sources', ['status' => $status, 'failures' => 0, 'last_error' => null], 'id = :where_id', ['where_id' => $sourceId]);
        $this->hub->audit->record($adminId, 'source_status', 'source', $sourceId, $status);
    }

    public function sourceTrust(int $adminId, int $sourceId, int $trust): void
    {
        $this->hub->db->update('tournament_sources', ['trust' => max(0, min(100, $trust))], 'id = :where_id', ['where_id' => $sourceId]);
        $this->hub->audit->record($adminId, 'source_trust', 'source', $sourceId, (string) $trust);
    }

    /** @return array<string, mixed> */
    public function verifySource(int $adminId, int $sourceId): array
    {
        $out = $this->hub->jobs()->refreshSources(microtime(true) + 60, $sourceId);
        $this->hub->audit->record($adminId, 'source_verify', 'source', $sourceId, json_encode($out, JSON_UNESCAPED_UNICODE) ?: null);

        return $out;
    }

    /** @return array<string, mixed> */
    public function scanSource(int $adminId, int $sourceId): array
    {
        $out = $this->hub->jobs()->scanSource($sourceId, null);
        $this->hub->audit->record($adminId, 'source_scan', 'source', $sourceId, null);

        return $out;
    }

    public function provider(int $adminId, string $key, bool $on): void
    {
        $this->hub->providers->get($key);
        $this->hub->providers->setEnabled($key, $on, $adminId);
        $this->hub->audit->record($adminId, $on ? 'provider_enable' : 'provider_disable', 'provider', null, $key);
    }

    /** Konfigurace provideru (JSON objekt). Klíče API sem nepatří – jsou jen v .env. */
    public function providerConfig(int $adminId, string $key, string $json): void
    {
        $this->hub->providers->get($key);
        $config = json_decode($json, true);
        if (!is_array($config)) {
            throw new InvalidArgumentException('Konfigurace musí být platný JSON objekt.');
        }
        foreach (array_keys($config) as $k) {
            if (preg_match('/(key|token|secret|password)/i', (string) $k) === 1) {
                throw new InvalidArgumentException('API klíče a tokeny patří do .env na serveru, ne do konfigurace.');
            }
        }
        $this->hub->providers->setConfig($key, $config, $adminId);
        $this->hub->audit->record($adminId, 'provider_config', 'provider', null, $key);
    }

    public function addQuery(int $adminId, string $query, string $channel, ?string $country, int $priority): void
    {
        $query = Text::clean($query, 255) ?? throw new InvalidArgumentException('Zadej dotaz.');
        if (!in_array($channel, ['web', 'facebook'], true)) {
            throw new InvalidArgumentException('Neplatný kanál.');
        }
        $country = is_string($country) && preg_match('/^[A-Z]{2}$/', $country) === 1 ? $country : null;
        $this->hub->planner->add($query, $channel, $country, null, null, null, null, max(1, min(100, $priority)), 'custom');
        $this->hub->audit->record($adminId, 'query_add', 'query', null, $query);
    }

    public function queryActive(int $adminId, int $queryId, bool $on): void
    {
        $this->hub->db->update('tournament_search_queries', ['active' => $on ? 1 : 0], 'id = :where_id', ['where_id' => $queryId]);
        $this->hub->audit->record($adminId, 'query_toggle', 'query', $queryId, $on ? 'on' : 'off');
    }

    /** @param array<string, mixed> $in @return list<string> změněná nastavení */
    public function saveSettings(int $adminId, array $in): array
    {
        $changed = [];
        $current = $this->hub->settings->all();
        $errors = [];
        foreach (TournamentSettings::SCHEMA as $key => $def) {
            if ($def['type'] === 'bool') {
                if (!array_key_exists('__present_' . $key, $in)) {
                    continue;
                }
                $value = isset($in[$key]);
            } elseif (!array_key_exists($key, $in)) {
                continue;
            } else {
                $value = $in[$key];
            }
            try {
                $cast = TournamentSettings::cast($key, $value);
            } catch (InvalidArgumentException $e) {
                $errors[] = $e->getMessage();
                continue;
            }
            if ($cast != $current[$key]) {
                $this->hub->settings->set($key, $cast, $adminId);
                $changed[] = $key;
            }
        }
        if ($changed !== []) {
            $this->hub->audit->record($adminId, 'settings', 'settings', null, implode(',', $changed));
        }
        if ($errors !== []) {
            throw new InvalidArgumentException(implode(' ', $errors) . ($changed !== [] ? ' Ostatní změny se uložily.' : ''));
        }

        return $changed;
    }

    public function pause(int $adminId, bool $paused): void
    {
        $this->hub->settings->set('radar_paused', $paused, $adminId);
        $this->hub->audit->record($adminId, $paused ? 'radar_pause' : 'radar_resume', 'radar', null, null);
    }

    /** Vrátí do fronty selhané položky (ruční retry). */
    public function retryFailed(int $adminId): int
    {
        $n = $this->hub->db->query("UPDATE tournament_discovery_jobs SET status = 'queued', attempts = 0, next_attempt_at = NULL, last_error = NULL WHERE kind = 'item' AND status = 'failed'")->rowCount();
        $this->hub->audit->record($adminId, 'queue_retry', 'queue', null, (string) $n);

        return $n;
    }

    // ------------------------------------------------------------------ Export

    public const EXPORT_FIELDS = ['uuid', 'title', 'status', 'verification_status', 'dart_type', 'category', 'start_date', 'end_date', 'start_time', 'registration_time',
        'registration_deadline', 'country_code', 'region', 'city', 'venue_name', 'street', 'postal_code', 'lat', 'lng', 'organizer_name', 'website_url',
        'registration_url', 'entry_fee', 'currency', 'max_players', 'prize_money', 'availability', 'primary_source_url', 'source_trust', 'ai_confidence', 'discovered_at', 'published_at'];

    /** @param array<string, mixed> $f @return list<array<string, mixed>> */
    public function export(array $f): array
    {
        $rows = [];
        $page = 1;
        do {
            $res = $this->tournaments(['page' => $page] + $f, 500);
            foreach ($res['items'] as $r) {
                $rows[] = array_intersect_key($r, array_flip(self::EXPORT_FIELDS));
            }
            $page++;
        } while ($page <= $res['pages'] && $page <= 40);

        return $rows;
    }

    /** CSV s ochranou proti vzorcům (Excel/Sheets: =, +, -, @ na začátku). @param list<array<string, mixed>> $rows */
    public static function csv(array $rows): string
    {
        $h = fopen('php://temp', 'r+');
        fputcsv($h, self::EXPORT_FIELDS, ',', '"', '\\');
        foreach ($rows as $r) {
            $line = [];
            foreach (self::EXPORT_FIELDS as $f) {
                $v = $r[$f] ?? '';
                $v = (string) $v;
                if ($v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) && !is_numeric($v)) {
                    $v = "'" . $v;
                }
                $line[] = $v;
            }
            fputcsv($h, $line, ',', '"', '\\');
        }
        rewind($h);
        $out = (string) stream_get_contents($h);
        fclose($h);

        return "\xEF\xBB\xBF" . $out;
    }

    /**
     * Ruční spuštění úlohy z administrace. Když server dovolí spustit proces na pozadí, úloha běží v CLI
     * (stejně jako CRON, se zámkem a časovým limitem) a stránka nečeká. Jinak proběhne hned v požadavku.
     *
     * @return array{background: bool, status: string, result?: array<string, mixed>}
     */
    public function launch(int $adminId, string $job): array
    {
        if (!isset(JobRunner::JOBS[$job])) {
            throw new InvalidArgumentException('Neznámá úloha.');
        }
        $php = getenv('TOURNAMENTS_PHP_CLI') ?: PHP_BINDIR . '/php';
        $script = dirname(__DIR__, 3) . '/scripts/tournaments-cron.php';
        $canSpawn = function_exists('exec') && !in_array('exec', array_map('trim', explode(',', (string) ini_get('disable_functions'))), true)
            && is_executable($php) && is_file($script) && getenv('TOURNAMENTS_TESTING') !== '1';
        if ($canSpawn) {
            $cmd = escapeshellarg($php) . ' ' . escapeshellarg($script) . ' run ' . escapeshellarg($job) . ' --actor=' . $adminId . ' > /dev/null 2>&1 &';
            exec($cmd, $o, $code);
            if ($code === 0) {
                return ['background' => true, 'status' => 'started'];
            }
        }
        ignore_user_abort(true);
        $out = $this->hub->runner()->run($job, 'manual', $adminId);

        return ['background' => false, 'status' => $out['status'], 'result' => $out['result']];
    }
}
