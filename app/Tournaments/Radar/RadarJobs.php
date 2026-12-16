<?php

declare(strict_types=1);

namespace App\Tournaments\Radar;

use App\Tournaments\Ingest\Deduplicator;
use App\Tournaments\Ingest\ImportContext;
use App\Tournaments\Radar\Providers\SearchProvider;
use App\Tournaments\Radar\Providers\SourceProvider;
use App\Tournaments\Radar\Providers\ListingProvider;
use App\Tournaments\Radar\Providers\WebsiteImportProvider;
use App\Tournaments\Support\SafeHttp;
use App\Tournaments\Support\Text;
use App\Tournaments\TournamentHub;
use App\Tournaments\TournamentRepository;

/** Obsah jednotlivých CRON úloh DartRadaru. Každá vrací souhrn pro log a dashboard. */
final class RadarJobs
{
    public function __construct(private readonly TournamentHub $hub)
    {
    }

    /** @return array<string, mixed> */
    public function handle(string $job, int $runId, float $deadline): array
    {
        return match ($job) {
            'known_sources' => $this->knownSources($runId, $deadline),
            'ai_discovery' => $this->searchChannel('web', 'openai_web_search', $this->hub->settings->int('queries_per_run'), $runId, $deadline),
            'facebook_discovery' => $this->facebook($runId, $deadline),
            'verification' => $this->verification($runId, $deadline),
            'maintenance' => $this->maintenance(),
            'find_duplicates' => ['candidates' => $this->findDuplicates()],
            'process_queue' => $this->processQueue($runId, $deadline),
            'refresh_sources' => $this->refreshSources($deadline),
            default => throw new \InvalidArgumentException('Neznámá úloha.'),
        };
    }

    /** 03:00: zařadí známé zdroje, které jsou na řadě, a zpracuje frontu. */
    private function knownSources(int $runId, float $deadline): array
    {
        $since = gmdate('Y-m-d H:i:s', time() - $this->hub->settings->int('source_scan_interval_hours') * 3600);
        $queued = 0;
        foreach ($this->hub->db->fetchAll("SELECT id FROM tournament_sources WHERE status = 'active' AND (last_success_at IS NULL OR last_success_at < ?)
               AND (failures = 0 OR last_checked_at < ?) ORDER BY trust DESC, last_success_at LIMIT 200", [$since, gmdate('Y-m-d H:i:s', time() - 3600)]) as $s) {
            $queued += $this->hub->runner()->enqueue('source_scan', ['source_id' => (int) $s['id']], 'source|' . $s['id'] . '|' . gmdate('Y-m-d-H'), $runId) ? 1 : 0;
        }

        return ['queued' => $queued] + $this->processQueue($runId, $deadline);
    }

    /** 06:00 / 18:00: rotace dotazů přes vyhledávací providery. */
    private function searchChannel(string $channel, string $providerKey, int $limit, int $runId, float $deadline): array
    {
        $stats = ['queries' => 0, 'candidates' => 0, 'created' => 0, 'merged' => 0, 'review' => 0, 'sources' => 0, 'urls' => 0, 'web_search_calls' => 0, 'errors' => 0];
        if (!$this->hub->providers->usable($providerKey)) {
            return $stats + ['note' => 'Provider ' . $providerKey . ' je vypnutý nebo nenastavený.'];
        }
        /** @var SearchProvider $provider */
        $provider = $this->hub->providers->get($providerKey);
        $this->hub->planner->plan();
        foreach ($this->hub->planner->next($channel, $limit) as $q) {
            if (microtime(true) > $deadline) {
                $stats['note'] = 'Časový limit běhu; zbytek příště.';
                break;
            }
            $q['text'] = QueryPlanner::withDate($q, time());
            try {
                $result = $provider->search($q, $runId);
            } catch (BudgetExceeded $e) {
                $stats['note'] = 'Pozastaveno: ' . $e->getMessage();
                break;
            } catch (ProviderUnavailable $e) {
                $stats['errors']++;
                $this->logFailure($providerKey, null, $e->getMessage(), $runId);
                if (!$e->retryable) {
                    $stats['note'] = $e->getMessage();
                    break;
                }
                continue;
            }
            $stats['queries']++;
            $s = $this->consume($result, $providerKey, $runId);
            $this->hub->planner->done($q, count($result->candidates), $s['created']);
            foreach ($s as $k => $v) {
                $stats[$k] = ($stats[$k] ?? 0) + $v;
            }
        }

        return $stats;
    }

    /** 18:00: Facebook (OpenAI web search na facebook.com) + volitelně SerpAPI a Apify. */
    private function facebook(int $runId, float $deadline): array
    {
        $n = $this->hub->settings->int('facebook_queries_per_run');
        $out = ['facebook' => $this->searchChannel('facebook', 'facebook_discovery', $n, $runId, $deadline)];
        foreach (['serpapi', 'apify'] as $optional) {
            if ($this->hub->providers->usable($optional) && microtime(true) < $deadline) {
                $out[$optional] = $this->searchChannel('facebook', $optional, max(1, intdiv($n, 2)), $runId, $deadline);
            }
        }
        // Lokální akce: pár městských dotazů s hospodskými/klubovými výrazy.
        if (microtime(true) < $deadline) {
            $out['local'] = $this->searchChannel('web', 'openai_web_search', min(3, $n), $runId, $deadline);
        }

        return $out;
    }

    /**
     * Zpracuje výsledek provideru: kandidáty do pipeline, nové zdroje jako „pending“, URL do fronty.
     *
     * @return array{candidates: int, created: int, merged: int, review: int, sources: int, urls: int, web_search_calls: int}
     */
    public function consume(DiscoveryResult $result, string $provider, ?int $runId, ?int $sourceId = null): array
    {
        $s = ['candidates' => count($result->candidates), 'created' => 0, 'merged' => 0, 'review' => 0, 'sources' => 0, 'urls' => 0, 'web_search_calls' => $result->webSearchCalls];
        foreach ($result->candidates as $c) {
            $ctx = new ImportContext($provider, $c['source_type'], $c['trust'], $sourceId !== null ? 'known_source' : 'provider', $sourceId, $c['external_id'], $runId);
            $r = $this->hub->pipeline->ingest($c['facts'], $ctx, $c['url']);
            if ($r['outcome'] === 'created') {
                $s['created']++;
            } elseif (in_array($r['outcome'], ['merged', 'updated', 'unchanged'], true)) {
                $s['merged']++;
            } elseif ($r['outcome'] === 'review') {
                $s['review']++;
            }
        }
        foreach ($result->sources as $src) {
            $s['sources'] += $this->addSource($src['name'], $src['url'], $src['kind'], $provider) ? 1 : 0;
        }
        foreach ($result->urls as $u) {
            $s['urls'] += $this->hub->runner()->enqueue('fetch_url', ['url' => $u['url'], 'trust' => $u['trust'], 'text' => $u['text'], 'provider' => $provider], 'url|' . Text::urlHash($u['url']) . '|' . gmdate('Y-m-d'), $runId) ? 1 : 0;
        }

        return $s;
    }

    /** Nový zdroj navržený AI nebo adminem; začíná jako pending (aktivuje se až po ověření). */
    public function addSource(string $name, string $url, string $kind, string $by, int $trust = 45, string $status = 'pending'): bool
    {
        if (SourceCatalog::listingFor($url) !== null) {
            return false; // web s přehledem pokrývá jeden zdroj s vlastním providerem
        }
        try {
            SafeHttp::assertPublicUrl($url);
        } catch (\Throwable) {
            return false;
        }
        $kind = in_array($kind, ['website', 'calendar', 'rss', 'facebook_page', 'organization', 'other'], true) ? $kind : 'website';
        if (DiscoveryResult::sourceType($url) !== 'website') {
            $kind = 'facebook_page';
        }
        $provider = match ($kind) { 'calendar' => 'calendar_import', 'rss' => 'rss_import', 'facebook_page' => 'facebook_discovery', default => 'website_import' };
        $host = (string) parse_url($url, PHP_URL_HOST);

        return $this->hub->db->query(
            'INSERT IGNORE INTO tournament_sources (name, url, url_hash, source_type, provider, country_code, trust, status, discovered_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [mb_substr(trim($name) ?: $host, 0, 190), mb_substr($url, 0, 500), Text::urlHash($url), $kind, $provider,
                str_ends_with($host, '.sk') ? 'SK' : (str_ends_with($host, '.cz') ? 'CZ' : null), $trust, $status, $by]
        )->rowCount() === 1;
    }

    private function processQueue(int $runId, float $deadline): array
    {
        return $this->hub->runner()->processQueue(fn (array $item): array => $this->item($item), $deadline, $this->hub->settings->int('batch_size'));
    }

    /** Jedna položka fronty. @return array<string, mixed> */
    public function item(array $item): array
    {
        $payload = json_decode((string) $item['payload'], true) ?: [];
        $runId = (int) ($item['parent_id'] ?? 0) ?: null;
        if ($item['job'] === 'source_scan') {
            return $this->scanSource((int) ($payload['source_id'] ?? 0), $runId);
        }
        if ($item['job'] === 'fetch_url') {
            /** @var WebsiteImportProvider $web */
            $web = $this->hub->providers->get('website_import');
            $url = (string) ($payload['url'] ?? '');
            try {
                $result = $web->fetch($url, (int) ($payload['trust'] ?? 35), $runId, null, DiscoveryResult::sourceType($url), is_string($payload['text'] ?? null) ? $payload['text'] : null);
            } catch (ProviderUnavailable $e) {
                $this->logFailure((string) ($payload['provider'] ?? 'website_import'), $url, $e->getMessage(), $runId);
                throw $e;
            }

            return $this->consume($result, (string) ($payload['provider'] ?? 'website_import'), $runId);
        }
        throw new ProviderUnavailable('Neznámý typ položky fronty.', false);
    }

    /** @return array<string, mixed> */
    public function scanSource(int $sourceId, ?int $runId): array
    {
        $db = $this->hub->db;
        $source = $db->fetch('SELECT * FROM tournament_sources WHERE id = ?', [$sourceId]);
        if ($source === null || $source['status'] !== 'active') {
            return ['note' => 'Zdroj není aktivní.'];
        }
        $now = gmdate('Y-m-d H:i:s');
        try {
            if ($source['source_type'] === 'facebook_page') {
                if (!$this->hub->providers->usable('facebook_discovery')) {
                    throw new ProviderUnavailable('Facebook Discovery je vypnutý.', false);
                }
                /** @var SearchProvider $fb */
                $fb = $this->hub->providers->get('facebook_discovery');
                $result = $fb->search(['query' => 'site:' . Text::normalizeUrl((string) $source['url']) . ' turnaj šipky', 'text' => 'site:' . Text::normalizeUrl((string) $source['url']) . ' turnaj šipky ' . date('Y'), 'country_code' => $source['country_code']], $runId);
            } else {
                $key = in_array($source['provider'], ['website_import', 'calendar_import', 'rss_import', ...array_keys(SourceCatalog::LISTINGS)], true) ? (string) $source['provider'] : 'website_import';
                if (!$this->hub->providers->enabled($key)) {
                    throw new ProviderUnavailable('Provider ' . $key . ' je vypnutý.', false);
                }
                /** @var SourceProvider $p */
                $p = $this->hub->providers->get($key);
                $result = $p->scan($source, $runId);
            }
        } catch (ProviderUnavailable $e) {
            if ($e->origin === 'openai') {
                // Výpadek nebo nastavení AI není chyba zdroje: zdroj se nepenalizuje.
                $this->logFailure('openai', (string) $source['url'], $e->getMessage(), $runId);
                if ($e->retryable) {
                    throw $e;
                }

                return ['error' => $e->getMessage()];
            }
            $status = !$e->retryable && str_contains($e->getMessage(), 'robots') ? 'blocked' : ((int) $source['failures'] + 1 >= 5 ? 'failed' : 'active');
            $db->update('tournament_sources', ['last_checked_at' => $now, 'last_error' => mb_substr($e->getMessage(), 0, 500), 'failures' => (int) $source['failures'] + 1, 'status' => $status], 'id = :where_id', ['where_id' => $sourceId]);
            $this->logFailure((string) $source['provider'], (string) $source['url'], $e->getMessage(), $runId);
            if ($e->retryable) {
                throw $e;
            }

            return ['error' => $e->getMessage()];
        }
        $update = ['last_checked_at' => $now, 'last_success_at' => $now, 'failures' => 0, 'last_error' => null];
        if ($result->note !== null && preg_match('/hash:([0-9a-f]{64})/', $result->note, $m) === 1) {
            $update['content_hash'] = $m[1];
        }
        $db->update('tournament_sources', $update, 'id = :where_id', ['where_id' => $sourceId]);
        if ($result->unchanged) {
            return ['unchanged' => true];
        }

        return $this->consume($result, (string) $source['provider'], $runId, $sourceId);
    }

    /** 12:00: znovu ověří nadcházející turnaje (nejdéle nekontrolované první). */
    private function verification(int $runId, float $deadline): array
    {
        $stats = ['checked' => 0, 'refetched' => 0, 'ai_checks' => 0, 'unavailable' => 0, 'changed_status' => 0];
        $rows = $this->hub->db->fetchAll(
            "SELECT * FROM tournaments WHERE status IN ('published','updated','postponed','pending_review','verified') AND (start_date IS NULL OR COALESCE(end_date, start_date) >= ?)
             ORDER BY last_checked_at IS NOT NULL, last_checked_at ASC LIMIT " . $this->hub->settings->int('verify_per_run'),
            [gmdate('Y-m-d')]
        );
        /** @var WebsiteImportProvider $web */
        $web = $this->hub->providers->get('website_import');
        foreach ($rows as $t) {
            if (microtime(true) > $deadline) {
                break;
            }
            $id = (int) $t['id'];
            $before = (string) $t['status'];
            $url = $t['primary_source_url'];
            $checked = false;
            $listings = array_keys(SourceCatalog::LISTINGS);
            $in = implode(',', array_fill(0, count($listings), '?'));
            if (SourceCatalog::listingFor($url === null ? null : (string) $url) !== null || $this->hub->db->fetch("SELECT 1 FROM tournament_source_links WHERE tournament_id = ? AND provider IN ({$in}) LIMIT 1", [$id, ...$listings]) !== null) {
                // Turnaje z přehledů (turnaje.org, ČŠO) se ověřují novým čtením přehledu; AI kontrola by byla zbytečný náklad.
                $checked = true;
                $stats['listed'] = ($stats['listed'] ?? 0) + 1;
            }
            if (!$checked && $url !== null && DiscoveryResult::sourceType((string) $url) === 'website' && $this->hub->providers->enabled('website_import')) {
                try {
                    $this->consume($web->fetch((string) $url, (int) $t['source_trust'], $runId), 'website_import', $runId);
                    $stats['refetched']++;
                    $checked = true;
                } catch (BudgetExceeded) {
                    break;
                } catch (\Throwable $e) {
                    $stats['unavailable']++;
                    $this->logFailure('website_import', (string) $url, 'Ověření: ' . $e->getMessage(), $runId, $id);
                }
            }
            if (!$checked && $this->hub->settings->bool('verify_with_ai') && $this->hub->providers->usable('openai_web_search')) {
                // Facebook a nedostupné weby: cílené ověření přes web search (bez přihlášení, jen veřejný obsah).
                try {
                    /** @var SearchProvider $search */
                    $search = $this->hub->providers->get(DiscoveryResult::sourceType((string) $url) === 'website' ? 'openai_web_search' : 'facebook_discovery');
                    $text = 'Ověř šipkový turnaj „' . $t['title'] . '“ ' . ($t['start_date'] ?? '') . ' ' . ($t['city'] ?? '') . ': platí termín a místo, nebyl zrušen nebo odložen?';
                    $this->consume($search->search(['query' => $text, 'text' => $text, 'country_code' => $t['country_code'], 'city' => $t['city']], $runId), $search->key(), $runId);
                    $stats['ai_checks']++;
                    $checked = true;
                } catch (BudgetExceeded) {
                    $stats['note'] = 'Rozpočet vyčerpán, zbytek ověření příště.';
                    break;
                } catch (\Throwable $e) {
                    $stats['unavailable']++;
                    $this->logFailure('openai_web_search', $url, 'Ověření: ' . $e->getMessage(), $runId, $id);
                }
            }
            // Nedostupný zdroj turnaj nemění; jen se zapíše kontrola.
            $this->hub->repo->update($id, ['last_checked_at' => gmdate('Y-m-d H:i:s')]);
            $v = $this->hub->verifier->verify($id, 'recheck');
            $stats['checked']++;
            if ($v['status'] !== $before) {
                $stats['changed_status']++;
            }
        }

        return $stats;
    }

    /** 23:00: archivace, retence, připomínky, geocoding a denní report. */
    private function maintenance(): array
    {
        $db = $this->hub->db;
        $s = $this->hub->settings;
        $cut = gmdate('Y-m-d', time() - $s->int('archive_after_days') * 86400);
        $archived = $db->query(
            "UPDATE tournaments SET status = 'archived', status_reason = 'Turnaj proběhl' WHERE status IN ('published','updated','postponed','cancelled','pending_review','verified','discovered','processing') AND COALESCE(end_date, start_date) < ?",
            [$cut]
        )->rowCount();
        $oldRejected = array_map('intval', array_column($db->fetchAll("SELECT id FROM tournaments WHERE status = 'rejected' AND updated_at < ?", [gmdate('Y-m-d H:i:s', time() - $s->int('retention_rejected_days') * 86400)]), 'id'));
        foreach ($oldRejected as $id) {
            foreach (['tournament_source_links', 'tournament_change_history', 'tournament_verification_logs', 'tournament_reports', 'tournament_comments'] as $table) {
                $db->query("DELETE FROM {$table} WHERE tournament_id = ?", [$id]);
            }
            $db->query('DELETE FROM tournament_duplicate_candidates WHERE tournament_id = ? OR other_id = ?', [$id, $id]);
            $db->query('DELETE FROM tournaments WHERE id = ?', [$id]);
        }
        $pruned = [
            'import_logs' => $db->query('DELETE FROM tournament_import_logs WHERE created_at < ?', [gmdate('Y-m-d H:i:s', time() - $s->int('retention_import_logs_days') * 86400)])->rowCount(),
            'usage' => $db->query('DELETE FROM tournament_api_usage WHERE created_at < ?', [gmdate('Y-m-d H:i:s', time() - $s->int('retention_usage_days') * 86400)])->rowCount(),
            'queue' => $db->query("DELETE FROM tournament_discovery_jobs WHERE kind = 'item' AND status IN ('done','failed','skipped') AND created_at < ?", [gmdate('Y-m-d H:i:s', time() - 30 * 86400)])->rowCount(),
            'cache' => $this->hub->cache->prune(),
            'rate_counters' => $this->hub->rates->prune(),
            'notifications' => $db->query("DELETE FROM tournament_notifications WHERE created_at < ? AND status <> 'queued'", [gmdate('Y-m-d H:i:s', time() - 120 * 86400)])->rowCount(),
        ];
        $reminders = $this->hub->notifier->reminders();
        $geocoded = 0;
        if ($s->bool('geocoding_enabled')) {
            foreach ($db->fetchAll("SELECT * FROM tournaments WHERE lat IS NULL AND city IS NOT NULL AND status IN ('published','updated','pending_review') LIMIT 20") as $t) {
                try {
                    $geo = $this->hub->geocoder->locate($t);
                } catch (\Throwable) {
                    break;
                }
                if ($geo !== null) {
                    $this->hub->repo->update((int) $t['id'], ['lat' => $geo['lat'], 'lng' => $geo['lng'], 'geo_precision' => $geo['precision']]);
                    $geocoded++;
                }
            }
        }
        $today = $this->hub->meter->today();
        $from = gmdate('Y-m-d H:i:s', time() - 86400);
        $report = [
            'new_24h' => (int) ($db->fetch('SELECT COUNT(*) c FROM tournaments WHERE created_at >= ?', [$from])['c'] ?? 0),
            'published_24h' => (int) ($db->fetch('SELECT COUNT(*) c FROM tournaments WHERE published_at >= ?', [$from])['c'] ?? 0),
            'failed_imports_24h' => (int) ($db->fetch("SELECT COUNT(*) c FROM tournament_import_logs WHERE outcome = 'failed' AND created_at >= ?", [$from])['c'] ?? 0),
            'pending_review' => (int) ($db->fetch("SELECT COUNT(*) c FROM tournaments WHERE status = 'pending_review'")['c'] ?? 0),
            'api_cost_today_usd' => $today['cost'], 'web_search_today' => $today['web'], 'tokens_today' => $today['input'] + $today['output'],
            'api_cost_month_usd' => $this->hub->meter->month()['cost'],
        ];

        return ['archived' => $archived, 'deleted_rejected' => count($oldRejected), 'pruned' => $pruned, 'reminders' => $reminders, 'geocoded' => $geocoded, 'report' => $report];
    }

    /** Párové porovnání nadcházejících turnajů ve stejném termínu → kandidáti na ruční kontrolu. */
    public function findDuplicates(): int
    {
        $db = $this->hub->db;
        $rows = $db->fetchAll("SELECT * FROM tournaments WHERE status NOT IN ('rejected','archived') AND start_date >= ? ORDER BY start_date, id LIMIT 3000", [gmdate('Y-m-d', time() - 86400)]);
        $byDate = [];
        foreach ($rows as $r) {
            $byDate[$r['start_date']][] = $r;
        }
        $found = 0;
        $threshold = $this->hub->settings->float('duplicate_review');
        foreach ($rows as $a) {
            $window = array_merge($byDate[$a['start_date']] ?? [], $byDate[gmdate('Y-m-d', strtotime($a['start_date'] . ' +1 day'))] ?? []);
            foreach ($window as $b) {
                if ((int) $b['id'] <= (int) $a['id']) {
                    continue;
                }
                $facts = $b;
                foreach (['start_time', 'registration_time'] as $t) {
                    $facts[$t] = TournamentRepository::value($b, $t);
                }
                $r = Deduplicator::score($facts, $a);
                if ($r['score'] >= $threshold) {
                    $found += $db->query('INSERT IGNORE INTO tournament_duplicate_candidates (tournament_id, other_id, score, reasons) VALUES (?, ?, ?, ?)', [(int) $b['id'], (int) $a['id'], $r['score'], json_encode($r['reasons'], JSON_UNESCAPED_UNICODE)])->rowCount();
                }
            }
        }

        return $found;
    }

    /**
     * Ověření zdrojů před aktivací: dostupnost, robots.txt, skutečný šipkový obsah a strukturované feedy.
     *
     * @return array<string, mixed>
     */
    public function refreshSources(float $deadline, ?int $onlyId = null): array
    {
        $db = $this->hub->db;
        $rows = $onlyId !== null
            ? $db->fetchAll('SELECT * FROM tournament_sources WHERE id = ?', [$onlyId])
            : $db->fetchAll("SELECT * FROM tournament_sources WHERE status IN ('pending','failed') ORDER BY (discovered_by = 'catalog') DESC, last_checked_at IS NOT NULL, last_checked_at LIMIT 15");
        $out = ['checked' => 0, 'active' => 0, 'blocked' => 0, 'failed' => 0, 'pending' => 0];
        foreach ($rows as $src) {
            if (microtime(true) > $deadline) {
                break;
            }
            $r = $this->verifySource($src);
            $db->update('tournament_sources', $r + ['last_checked_at' => gmdate('Y-m-d H:i:s')], 'id = :where_id', ['where_id' => (int) $src['id']]);
            $out['checked']++;
            $out[$r['status']] = ($out[$r['status']] ?? 0) + 1;
        }

        return $out;
    }

    /** @return array{status: string, verification_note: string, structured_url?: ?string, structured_kind?: ?string, provider?: string, last_error?: ?string} */
    private function verifySource(array $src): array
    {
        $url = (string) $src['url'];
        if ($src['source_type'] === 'facebook_page') {
            return ['status' => 'pending', 'verification_note' => 'Facebook stránku ověř ručně (veřejná stránka pořadatele?) a pak ji aktivuj.'];
        }
        if (($listing = SourceCatalog::listingFor($url)) !== null) {
            return $this->verifyListing($src, $listing);
        }
        try {
            SafeHttp::assertPublicUrl($url);
            if (!SafeHttp::robotsAllows($url)) {
                return ['status' => 'blocked', 'verification_note' => 'robots.txt zakazuje automatické čtení.'];
            }
            $res = SafeHttp::get($url, ['timeout' => 15]);
        } catch (\Throwable $e) {
            return ['status' => 'failed', 'verification_note' => 'Nedostupné: ' . mb_substr($e->getMessage(), 0, 200), 'last_error' => mb_substr($e->getMessage(), 0, 500)];
        }
        if ($res['status'] !== 200) {
            return ['status' => 'failed', 'verification_note' => 'HTTP ' . $res['status'], 'last_error' => 'HTTP ' . $res['status']];
        }
        $html = $res['body'];
        $text = HtmlText::text($html, $res['url'], 60000);
        $feeds = HtmlText::feeds($html, $res['url']);
        $events = HtmlText::jsonLdEvents($html);
        $dates = preg_match_all('/\b\d{1,2}\.\s?\d{1,2}\.(\s?20\d\d)?\b|\b20\d\d-\d\d-\d\d\b/u', $text);
        $year = (int) date('Y');
        $recent = str_contains($text, (string) $year) || str_contains($text, (string) ($year + 1));
        $darts = HtmlText::isDarts($text);
        $calendar = null;
        foreach ($feeds as $f) {
            if ($f['kind'] === 'calendar') {
                $calendar = $f;
                break;
            }
        }
        $feed = $calendar ?? ($feeds[0] ?? null);
        $note = sprintf('HTTP 200; šipky: %s; data v textu: %d; aktuální rok: %s; JSON-LD událostí: %d; feedy: %d', $darts ? 'ano' : 'ne', $dates, $recent ? 'ano' : 'ne', count($events), count($feeds));
        if (!$darts || ($dates === 0 && $events === [] && $feed === null)) {
            return ['status' => 'pending', 'verification_note' => $note . ' → nenašel jsem turnajový obsah, zkontroluj ručně.', 'last_error' => null];
        }

        return [
            'status' => 'active', 'verification_note' => $note . ($recent ? '' : ' (pozor: obsah možná neaktuální)'),
            'structured_url' => $feed['url'] ?? null, 'structured_kind' => $feed['kind'] ?? null,
            'provider' => $feed === null ? 'website_import' : ($feed['kind'] === 'calendar' ? 'calendar_import' : 'rss_import'), 'last_error' => null,
        ];
    }

    /** Web s přehledem (turnaje.org, ČŠO): jen hlavní zdroj čte přehled; další adresy webu jsou duplicitní. */
    private function verifyListing(array $src, string $key): array
    {
        /** @var ListingProvider $p */
        $p = $this->hub->providers->get($key);
        if (SourceCatalog::listingKey((string) $src['url']) !== $key) {
            return ['status' => 'blocked', 'verification_note' => 'Tento web se čte jako jeden zdroj „' . $p->label() . '“; tahle adresa je duplicitní.', 'last_error' => null];
        }
        try {
            $rows = $p->probe();
        } catch (ProviderUnavailable $e) {
            return ['status' => $e->retryable ? 'failed' : 'blocked', 'verification_note' => mb_substr($e->getMessage(), 0, 200), 'last_error' => mb_substr($e->getMessage(), 0, 500)];
        }
        if ($rows === 0) {
            return ['status' => 'pending', 'verification_note' => 'Přehled je prázdný nebo se změnila jeho podoba, zkontroluj ručně.', 'last_error' => null];
        }

        return ['status' => 'active', 'verification_note' => $p->label() . ': ' . $rows . ' turnajů na první stránce.', 'provider' => $key, 'structured_url' => null, 'structured_kind' => null, 'last_error' => null];
    }

    private function logFailure(string $provider, ?string $url, string $message, ?int $runId, ?int $tournamentId = null): void
    {
        $this->hub->db->insert('tournament_import_logs', [
            'job_id' => $runId, 'provider' => $provider, 'url' => $url === null ? null : mb_substr($url, 0, 500),
            'outcome' => 'failed', 'tournament_id' => $tournamentId, 'message' => mb_substr($message, 0, 1000),
        ]);
    }
}
