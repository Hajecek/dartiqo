<?php

declare(strict_types=1);

namespace App\Fantasy\Admin;

use App\Fantasy\Fantasy;
use App\Fantasy\FantasySettings;
use App\Fantasy\Support\Clock;
use App\Fantasy\Support\FantasyException;
use App\Fantasy\Support\SecretStore;
use App\Fantasy\Support\Text;

/**
 * Administrace › Fantasy › Datové zdroje: data pro záložky a zásahy administrátora.
 * Každý zásah jde do fantasy_audit_logs. Tajné klíče se nikdy nevrací (jen poslední 4 znaky).
 */
final class DataAdmin
{
    /** Nastavení, která patří do této sekce (zbytek fantasy nastavení spravuje herní administrace). */
    public const SETTING_GROUPS = ['Provoz', 'OpenAI', 'Rozpočet API', 'Data'];

    /** Herní přepínače, které sem nepatří. */
    private const EXCLUDED_SETTINGS = ['game_open'];

    public function __construct(private readonly Fantasy $f)
    {
    }

    /** @return array<string, mixed> */
    public function overview(): array
    {
        $db = $this->f->db;
        $now = Clock::now();

        return [
            'today' => $this->f->usage->today(),
            'month' => $this->f->usage->month(),
            'month_pct' => $this->f->usage->monthPct(),
            'budget' => ['monthly' => $this->f->settings->float('monthly_budget_usd'), 'daily' => $this->f->settings->float('daily_budget_usd'), 'web_limit' => $this->f->settings->int('daily_web_search_limit')],
            'queue' => array_column($db->fetchAll('SELECT status, COUNT(*) n FROM fantasy_sync_jobs GROUP BY status'), 'n', 'status'),
            'review' => (int) $db->fetch("SELECT COUNT(*) c FROM fantasy_data_review_queue WHERE status = 'PENDING'")['c'],
            'alerts' => $db->fetchAll('SELECT * FROM fantasy_admin_alerts WHERE acknowledged_at IS NULL ORDER BY id DESC LIMIT 20'),
            'matches' => array_column($db->fetchAll('SELECT verification_status s, COUNT(*) n FROM pro_matches GROUP BY verification_status'), 'n', 's'),
            'stale' => $db->fetchAll('SELECT id, name, start_date, last_synced_at FROM pro_tournaments WHERE data_stale = 1 ORDER BY start_date LIMIT 20'),
            'active' => $db->fetchAll("SELECT id, name, start_date, end_date, last_synced_at, data_stale FROM pro_tournaments WHERE fantasy_eligible = 1 AND status NOT IN ('CANCELLED') AND start_date <= ? AND COALESCE(end_date, start_date) >= ? ORDER BY start_date", [$now->modify('+7 days')->format('Y-m-d'), $now->modify('-1 day')->format('Y-m-d')]),
            'sources' => $this->f->sources->all(),
            'last_cron' => $db->fetch('SELECT * FROM fantasy_cron_runs ORDER BY id DESC LIMIT 1'),
            'paused' => $this->f->settings->bool('automation_paused'),
            'openai' => $this->f->openAiClient()->available(),
        ];
    }

    /** @return array<string, mixed> */
    public function sources(): array
    {
        return ['sources' => $this->f->sources->all(), 'matrix' => $this->f->sources->matrix(), 'types' => \App\Fantasy\Data\SourceRegistry::DATA_TYPES,
            'plans' => array_map(fn (string $t): array => $this->f->sources->plan($t), array_combine(array_keys(\App\Fantasy\Data\SourceRegistry::DATA_TYPES), array_keys(\App\Fantasy\Data\SourceRegistry::DATA_TYPES)))];
    }

    /** @return array<string, mixed> */
    public function schedule(array $filters): array
    {
        $db = $this->f->db;
        $where = '1 = 1';
        $params = [];
        if (in_array($filters['status'] ?? '', ['QUEUED', 'RUNNING', 'SUCCEEDED', 'FAILED', 'DEAD', 'SKIPPED'], true)) {
            $where .= ' AND status = ?';
            $params[] = $filters['status'];
        }

        return [
            'schedule' => $db->fetchAll('SELECT * FROM fantasy_sync_schedule ORDER BY sort_order'),
            'jobs' => $db->fetchAll("SELECT * FROM fantasy_sync_jobs WHERE $where ORDER BY id DESC LIMIT 80", $params),
            'tournaments' => $db->fetchAll("SELECT id, season, name, start_date FROM pro_tournaments WHERE fantasy_eligible = 1 AND status <> 'CANCELLED' ORDER BY start_date IS NULL, start_date DESC LIMIT 200"),
            'estimate' => $this->estimate(),
            'cron_timezone' => $this->f->settings->string('cron_timezone'),
        ];
    }

    /** @return array<string, mixed> */
    public function review(): array
    {
        return ['items' => $this->f->db->fetchAll(
            "SELECT q.*, s.code source_code FROM fantasy_data_review_queue q LEFT JOIN pro_data_sources s ON s.id = q.source_id
             WHERE q.status = 'PENDING' ORDER BY q.id DESC LIMIT 100"
        )];
    }

    /** @return array<string, mixed> */
    public function data(int $season, int $tournamentId): array
    {
        $db = $this->f->db;
        $out = [
            'season' => $season,
            'seasons' => array_column($db->fetchAll('SELECT DISTINCT season FROM pro_tournaments ORDER BY season DESC'), 'season'),
            'tournaments' => $db->fetchAll(
                "SELECT t.*, (SELECT COUNT(*) FROM pro_matches m WHERE m.tournament_id = t.id) matches,
                        (SELECT COUNT(*) FROM pro_matches m WHERE m.tournament_id = t.id AND m.verification_status = 'VERIFIED') verified,
                        (SELECT COUNT(*) FROM pro_tournament_entries e WHERE e.tournament_id = t.id AND e.status = 'CONFIRMED') entries
                 FROM pro_tournaments t WHERE t.season = ? ORDER BY t.start_date IS NULL, t.start_date, t.id",
                [$season]
            ),
            'proposal' => $this->f->calendarImporter()->proposeGameweeks($season),
            'fantasySeasons' => $db->fetchAll('SELECT id, code, name, pro_season, status FROM fantasy_seasons ORDER BY id DESC'),
            'detail' => null,
        ];
        if ($tournamentId > 0) {
            $t = $db->fetch('SELECT * FROM pro_tournaments WHERE id = ?', [$tournamentId]);
            if ($t !== null) {
                $out['detail'] = [
                    't' => $t,
                    'matches' => $db->fetchAll(
                        'SELECT m.*, pa.display_name a_name, pb.display_name b_name FROM pro_matches m LEFT JOIN pro_players pa ON pa.id = m.player_a_id LEFT JOIN pro_players pb ON pb.id = m.player_b_id
                         WHERE m.tournament_id = ? ORDER BY m.round_order DESC, m.id',
                        [$tournamentId]
                    ),
                    'coverage' => $this->f->collector()->statCoverage($tournamentId),
                    'citations' => $db->fetchAll("SELECT url, domain, source_tier, is_official, retrieved_at FROM pro_source_citations WHERE entity_type = 'TOURNAMENT' AND entity_id = ? ORDER BY id DESC LIMIT 20", [$tournamentId]),
                    'entries' => $db->fetchAll('SELECT e.*, p.display_name FROM pro_tournament_entries e JOIN pro_players p ON p.id = e.player_id WHERE e.tournament_id = ? ORDER BY e.status, e.seed IS NULL, e.seed, p.display_name', [$tournamentId]),
                ];
            }
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function logs(): array
    {
        $db = $this->f->db;

        return [
            'imports' => $db->fetchAll('SELECT i.id, i.kind, i.provider, i.status, i.model, i.records_seen, i.records_created, i.records_updated, i.records_rejected, i.error, i.notes, i.started_at, i.finished_at FROM pro_data_imports i ORDER BY i.id DESC LIMIT 60'),
            'usage' => $db->fetchAll('SELECT DATE(created_at) d, operation, model, SUM(requests) req, SUM(input_tokens) i, SUM(output_tokens) o, SUM(web_search_calls) w, SUM(cost_usd) cost, SUM(ok = 0) errors FROM fantasy_api_usage WHERE created_at >= ? GROUP BY d, operation, model ORDER BY d DESC, cost DESC LIMIT 120', [Clock::now()->modify('-30 days')->format('Y-m-d')]),
            'logs' => $db->fetchAll('SELECT * FROM fantasy_sync_logs ORDER BY id DESC LIMIT 60'),
            'cron' => $db->fetchAll('SELECT * FROM fantasy_cron_runs ORDER BY id DESC LIMIT 20'),
            'audit' => $db->fetchAll('SELECT * FROM fantasy_audit_logs ORDER BY id DESC LIMIT 40'),
            'cache' => $db->fetch('SELECT COUNT(*) n, COALESCE(SUM(hits), 0) hits FROM fantasy_data_cache WHERE expires_at > ?', [Clock::now()->format('Y-m-d H:i:s')]),
        ];
    }

    /** @return array<string, mixed> */
    public function settings(): array
    {
        $schema = array_filter(FantasySettings::SCHEMA, static fn (array $d, string $k): bool => in_array($d['group'] ?? '', self::SETTING_GROUPS, true) && !in_array($k, self::EXCLUDED_SETTINGS, true), ARRAY_FILTER_USE_BOTH);
        $secrets = [];
        foreach (SecretStore::NAMES as $name => $def) {
            $secrets[$name] = ['label' => $def['label']] + $this->f->secrets->status($name);
        }

        return ['schema' => $schema, 'settings' => $this->f->settings->all(), 'secrets' => $secrets, 'encryption' => SecretStore::encryptionAvailable()];
    }

    /**
     * Odhad měsíčních nákladů harmonogramu (hrubý: průměrná cena volání z posledních 30 dní × počet volání).
     *
     * @return array{per_call: float, calls: int, cost: float, rows: list<array{job: string, calls: int}>}
     */
    public function estimate(): array
    {
        $db = $this->f->db;
        $avg = $db->fetch('SELECT COALESCE(SUM(cost_usd) / NULLIF(SUM(requests), 0), 0) a FROM fantasy_api_usage WHERE ok = 1 AND created_at >= ?', [Clock::now()->modify('-30 days')->format('Y-m-d')]);
        $perCall = (float) ($avg['a'] ?? 0) ?: 0.08;
        $rows = [];
        $calls = 0;
        foreach ($db->fetchAll("SELECT * FROM fantasy_sync_schedule WHERE enabled = 1 AND implemented = 1 AND uses_openai = 1 AND trigger_kind IN ('INTERVAL', 'DAILY')") as $s) {
            $runs = $s['trigger_kind'] === 'DAILY' ? ($s['weekday'] === null ? 30 : 4) : (int) floor(30 * 1440 / max(5, (int) $s['interval_minutes']));
            // Odhlášení se hledá jednou za kolo, ne při každém průchodu
            $runs = $s['job_type'] === 'sync_withdrawals' ? 6 : $runs;
            $scopes = max(1, count($this->f->scheduler()->scopes((string) $s['job_type'])));
            // Turnajové úlohy běží jen při turnaji: odhad 2 turnajové dny v týdnu (≈ 26 % měsíce)
            $share = in_array($s['job_type'], ['sync_active_matches', 'sync_tournament_draws', 'sync_withdrawals'], true) ? 0.26 : 1.0;
            $n = (int) round($runs * $scopes * $share * 1.5); // ×1,5: primární + občas sekundární běh
            $rows[] = ['job' => (string) $s['job_type'], 'calls' => $n];
            $calls += $n;
        }

        return ['per_call' => round($perCall, 4), 'calls' => $calls, 'cost' => round($calls * $perCall, 2), 'rows' => $rows];
    }

    // ───────── Zásahy ─────────

    /** @param array<string, mixed> $in */
    public function updateSource(int $adminId, string $code, array $in): void
    {
        $fields = [];
        foreach (['name', 'tier', 'priority', 'trust_score', 'domains', 'feed_group', 'license_status', 'license_notes', 'api_base_url'] as $k) {
            if (isset($in[$k]) && is_string($in[$k])) {
                $fields[$k] = $in[$k];
            }
        }
        foreach (['is_active', 'search_enabled', 'automation_allowed', 'corroborates'] as $k) {
            if (isset($in['__present_' . $k])) {
                $fields[$k] = isset($in[$k]) ? '1' : '0';
            }
        }
        if (($fields['search_enabled'] ?? '0') === '1' && in_array($fields['license_status'] ?? '', ['FORBIDDEN'], true)) {
            throw FantasyException::invalid('LICENSE_FORBIDDEN', 'Zdroj se zakázanou licencí nejde zapnout pro web search.');
        }
        if (($fields['automation_allowed'] ?? '0') === '1' && ($fields['license_status'] ?? '') !== 'ALLOWED') {
            throw FantasyException::invalid('LICENSE_NOT_ALLOWED', 'Automatizované využití (API / přímé stahování) jde povolit až se schválenou licencí (ALLOWED).');
        }
        $this->f->sources->update($code, $fields, $adminId);
    }

    public function addSource(int $adminId, string $code, string $name, string $domains, string $feedGroup): void
    {
        $this->f->sources->add($code, $name, $domains, $feedGroup === '' ? null : $feedGroup, $adminId);
    }

    public function setPriority(int $adminId, string $type, string $code, int $rank): void
    {
        $this->f->sources->setPriority($type, $code, $rank, $adminId);
    }

    public function updateSchedule(int $adminId, string $type, int $interval, bool $enabled, int $priority): void
    {
        $row = $this->f->db->fetch('SELECT * FROM fantasy_sync_schedule WHERE job_type = ?', [$type]) ?? throw FantasyException::notFound('Neznámá úloha.');
        $interval = max(5, min(43200, $interval));
        $this->f->db->query('UPDATE fantasy_sync_schedule SET interval_minutes = ?, enabled = ?, priority = ? WHERE job_type = ?', [$interval, $enabled ? 1 : 0, max(1, min(9, $priority)), $type]);
        $this->f->audit->record('ADMIN', $adminId, 'schedule.update', 'schedule', null,
            ['job' => $type, 'interval' => (int) $row['interval_minutes'], 'enabled' => (int) $row['enabled'], 'priority' => (int) $row['priority']],
            ['job' => $type, 'interval' => $interval, 'enabled' => $enabled ? 1 : 0, 'priority' => $priority]);
    }

    /** @param array<string, mixed> $payload @return array{id: int, created: bool} */
    public function enqueue(int $adminId, string $type, array $payload): array
    {
        $known = $this->f->db->fetch('SELECT 1 FROM fantasy_sync_schedule WHERE job_type = ?', [$type]);
        if ($known === null) {
            throw FantasyException::invalid('UNKNOWN_JOB', 'Neznámá úloha.');
        }
        $scope = isset($payload['tournament_id']) ? 't:' . (int) $payload['tournament_id'] : (isset($payload['season']) ? 's:' . (int) $payload['season'] : (string) ($payload['system'] ?? 'manual'));
        $r = $this->f->queue->enqueue($type, $scope, $payload, 2);
        $this->f->audit->record('ADMIN', $adminId, 'job.enqueue', 'sync_job', $r['id'], null, ['type' => $type, 'payload' => $payload]);

        return $r;
    }

    /** Spustí úlohu na pozadí (CRON skript), jinak synchronně. @return array{background: bool, status: string} */
    public function launch(int $adminId, int $jobId): array
    {
        $this->f->audit->record('ADMIN', $adminId, 'job.run', 'sync_job', $jobId);
        $php = getenv('FANTASY_PHP_CLI') ?: PHP_BINDIR . '/php';
        $script = dirname(__DIR__, 3) . '/scripts/fantasy-cron.php';
        $canSpawn = function_exists('exec') && !in_array('exec', array_map('trim', explode(',', (string) ini_get('disable_functions'))), true)
            && is_executable($php) && is_file($script);
        if ($canSpawn) {
            exec(escapeshellarg($php) . ' ' . escapeshellarg($script) . ' job ' . (int) $jobId . ' > /dev/null 2>&1 &', $o, $code);
            if ($code === 0) {
                return ['background' => true, 'status' => 'started'];
            }
        }
        ignore_user_abort(true);
        set_time_limit(600);

        return ['background' => false, 'status' => $this->f->runner()->runNow($jobId)];
    }

    public function resolveReview(int $adminId, int $id, string $decision, string $note): void
    {
        if (!in_array($decision, ['RESOLVED', 'REJECTED'], true)) {
            throw FantasyException::invalid('INVALID_DECISION', 'Neplatné rozhodnutí.');
        }
        $row = $this->f->db->fetch("SELECT * FROM fantasy_data_review_queue WHERE id = ? AND status = 'PENDING'", [$id]) ?? throw FantasyException::notFound('Položka už je vyřízená.');
        $this->f->db->query('UPDATE fantasy_data_review_queue SET status = ?, resolution = ?, resolved_by_user_id = ?, resolved_at = ? WHERE id = ?',
            [$decision, mb_substr($note, 0, 500), $adminId, Clock::now()->format('Y-m-d H:i:s'), $id]);
        $this->f->audit->record('ADMIN', $adminId, 'review.' . strtolower($decision), 'review', $id, ['reason' => $row['reason_code']], ['note' => $note]);
    }

    /** Ruční ověření zápasu administrátorem (po kontrole zdrojů). Zapíše revizi s autorem. */
    public function verifyMatch(int $adminId, int $matchId, string $note): void
    {
        if (mb_strlen(trim($note)) < 5) {
            throw FantasyException::invalid('NOTE_REQUIRED', 'Napiš, podle čeho výsledek ověřuješ (zdroj).');
        }
        $this->f->db->transaction(function () use ($adminId, $matchId, $note): void {
            $m = $this->f->db->fetch('SELECT * FROM pro_matches WHERE id = ? FOR UPDATE', [$matchId]) ?? throw FantasyException::notFound('Zápas neexistuje.');
            if ($m['status'] !== 'FINISHED') {
                throw FantasyException::invalid('NOT_FINISHED', 'Ověřit jde jen dokončený zápas.');
            }
            $this->f->db->update('pro_matches', ['verification_status' => 'VERIFIED', 'verification_method' => 'ADMIN', 'verified_at' => Clock::now()->format('Y-m-d H:i:s')], 'id = :wid', ['wid' => $matchId]);
            $this->f->db->query("UPDATE pro_match_statistics SET verification_status = 'VERIFIED' WHERE match_id = ?", [$matchId]);
            $this->f->db->insert('pro_data_revisions', [
                'entity_type' => 'MATCH', 'entity_id' => $matchId, 'revision' => (int) $m['revision'], 'change_kind' => 'VERIFY',
                'before_json' => Text::json(['verification_status' => $m['verification_status']]), 'after_json' => Text::json(['verification_status' => 'VERIFIED', 'method' => 'ADMIN']),
                'reason' => mb_substr($note, 0, 500), 'actor' => 'ADMIN', 'actor_user_id' => $adminId,
            ]);
            $this->f->db->query("UPDATE fantasy_data_review_queue SET status = 'RESOLVED', resolution = ?, resolved_by_user_id = ?, resolved_at = ? WHERE entity_type = 'MATCH' AND entity_id = ? AND status = 'PENDING'",
                ['Ověřeno ručně: ' . mb_substr($note, 0, 400), $adminId, Clock::now()->format('Y-m-d H:i:s'), $matchId]);
            $this->f->audit->record('ADMIN', $adminId, 'match.verify', 'match', $matchId, ['verification_status' => $m['verification_status']], ['verification_status' => 'VERIFIED'], $note);
            $this->f->queue->enqueue('calculate_fantasy_points', 't:' . (int) $m['tournament_id'], ['tournament_id' => (int) $m['tournament_id'], 'reason' => 'admin_verify'], 1);
        });
    }

    /** Založí hráče z položky UNKNOWN_PLAYER (rozhodnutí administrátora, ne GPT). */
    public function createPlayer(int $adminId, int $reviewId): int
    {
        $row = $this->f->db->fetch("SELECT * FROM fantasy_data_review_queue WHERE id = ? AND status = 'PENDING' AND reason_code = 'UNKNOWN_PLAYER'", [$reviewId]) ?? throw FantasyException::notFound('Položka neexistuje nebo je vyřízená.');
        $p = (array) json_decode((string) $row['payload_json'], true);
        $name = trim((string) ($p['name'] ?? ''));
        if ($name === '' || $this->f->matcher->match($name, $p['country'] ?? null)['status'] !== 'UNKNOWN') {
            throw FantasyException::conflict('PLAYER_EXISTS', 'Hráč už v databázi je nebo jméno není jednoznačné – přiřaď ho ručně.');
        }
        $parts = preg_split('/\s+/', $name) ?: [$name];
        $last = (string) array_pop($parts);
        $slug = Text::slug($name);
        if ($this->f->db->fetch('SELECT 1 FROM pro_players WHERE slug = ?', [$slug]) !== null) {
            $slug .= '-' . strtolower((string) ($p['country'] ?? 'x'));
        }
        $src = (int) $this->f->db->fetch("SELECT id FROM pro_data_sources WHERE code = 'admin_manual'")['id'];
        $id = $this->f->db->insert('pro_players', [
            'slug' => mb_substr($slug, 0, 96), 'first_name' => mb_substr(implode(' ', $parts), 0, 80), 'last_name' => mb_substr($last, 0, 80), 'display_name' => mb_substr($name, 0, 160),
            'country_code' => is_string($p['country'] ?? null) ? substr((string) $p['country'], 0, 3) : null, 'status' => 'ACTIVE', 'source_id' => $src, 'verification_status' => 'PROVISIONAL',
        ]);
        $this->resolveReview($adminId, $reviewId, 'RESOLVED', 'Hráč založen (#' . $id . ')');
        $this->f->audit->record('ADMIN', $adminId, 'player.create', 'player', $id, null, ['name' => $name]);

        return $id;
    }

    /** @return array{created: int, skipped: int} */
    public function applyProposal(int $adminId, int $fantasySeasonId, int $proSeason): array
    {
        $r = $this->f->calendarImporter()->applyProposal($fantasySeasonId, $proSeason);
        $this->f->audit->record('ADMIN', $adminId, 'gameweeks.propose', 'season', $fantasySeasonId, null, $r + ['pro_season' => $proSeason]);

        return $r;
    }

    public function ackAlert(int $adminId, int $id): void
    {
        $this->f->db->query('UPDATE fantasy_admin_alerts SET acknowledged_at = ?, acknowledged_by_user_id = ? WHERE id = ? AND acknowledged_at IS NULL', [Clock::now()->format('Y-m-d H:i:s'), $adminId, $id]);
    }

    /** @param array<string, mixed> $in */
    public function saveSettings(int $adminId, array $in): int
    {
        $changed = 0;
        foreach (FantasySettings::SCHEMA as $key => $def) {
            if (!in_array($def['group'] ?? '', self::SETTING_GROUPS, true) || in_array($key, self::EXCLUDED_SETTINGS, true)) {
                continue;
            }
            if ($def['type'] === 'bool') {
                if (!isset($in['__present_' . $key])) {
                    continue;
                }
                $value = isset($in[$key]) ? '1' : '0';
            } elseif (!isset($in[$key]) || !is_string($in[$key])) {
                continue;
            } else {
                $value = $in[$key];
            }
            $before = $this->f->settings->get($key);
            $this->f->settings->set($key, $value, $adminId);
            $after = $this->f->settings->get($key);
            if ($before !== $after) {
                $changed++;
                $this->f->audit->record('ADMIN', $adminId, 'settings.update', 'setting', null, [$key => $before], [$key => $after]);
            }
        }

        return $changed;
    }

    public function setSecret(int $adminId, string $name, string $value): void
    {
        $this->f->secrets->set($name, $value, $adminId);
        // Do auditu jen fakt změny, nikdy hodnota
        $this->f->audit->record('ADMIN', $adminId, 'secret.set', 'secret', null, null, ['name' => $name]);
    }

    public function deleteSecret(int $adminId, string $name): void
    {
        if (!isset(SecretStore::NAMES[$name])) {
            throw FantasyException::invalid('UNKNOWN_SECRET', 'Neznámý klíč.');
        }
        $this->f->secrets->delete($name);
        $this->f->audit->record('ADMIN', $adminId, 'secret.delete', 'secret', null, null, ['name' => $name]);
    }

    public function pause(int $adminId, bool $paused): void
    {
        $this->f->settings->set('automation_paused', $paused ? '1' : '0', $adminId);
        $this->f->audit->record('ADMIN', $adminId, $paused ? 'automation.pause' : 'automation.resume', 'setting', null);
    }

    /** @return array<string, int> */
    public function reverify(int $adminId): array
    {
        $r = $this->f->collector()->reassessOfficialSources();
        $this->f->audit->record('ADMIN', $adminId, 'data.reverify', 'match', null, null, $r);

        return $r;
    }

    public function clearCache(int $adminId): int
    {
        $n = $this->f->cache->clear();
        $this->f->audit->record('ADMIN', $adminId, 'cache.clear', 'cache', null, null, ['rows' => $n]);

        return $n;
    }
}
