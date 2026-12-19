<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

use App\Core\Database;
use App\Fantasy\Automation\JobQueue;
use App\Fantasy\Gameweek\GameweekEngine;
use App\Fantasy\Pro\PlayerMatcher;
use App\Fantasy\Support\Clock;

/**
 * Denní sběr turnaje z dartscores.co.uk (CRON sync_dartscores): výsledky, statistiky, los a začátek prvního zápasu. Zdarma, bez OpenAI.
 *
 * Stáhne jednu stránku turnaje a průběh legů jen u zápasů, které databáze ještě nemá. Zápas s neúplnými statistikami
 * zkouší znovu RETRY_DAYS dní po odehrání. Když nic nového není, nezaloží ani záznam importu.
 */
final class DartScoresSync
{
    /** Kolik dní po zápase se zkouší doplnit neúplné statistiky. */
    private const RETRY_DAYS = 3;

    /** @var callable(string): array{status: int, body: string} */
    private $http;

    /** @var array<int, list<string>|null> adresy turnajů v mapě webu podle roku */
    private array $sitemap = [];

    /** @param callable(string): array{status: int, body: string}|null $http v testech podvržené */
    public function __construct(
        private readonly Database $db,
        private readonly SourceRegistry $registry,
        private readonly FantasyDataCollector $collector,
        private readonly PlayerMatcher $matcher,
        private readonly JobQueue $queue,
        private readonly GameweekEngine $gameweeks,
        ?callable $http = null,
    ) {
        $this->http = $http ?? self::fetch(...);
    }

    /** @return array<string, mixed> */
    public function run(int $tournamentId): array
    {
        $src = $this->registry->byCode('dartscores');
        if ($src === null || (int) $src['is_active'] !== 1 || (int) $src['automation_allowed'] !== 1) {
            throw new ProviderUnavailable('Zdroj dartscores je vypnutý.', false);
        }
        $t = $this->db->fetch('SELECT * FROM pro_tournaments WHERE id = ?', [$tournamentId]) ?? throw new ProviderUnavailable('Turnaj neexistuje.', false);
        if ($t['start_date'] === null) {
            throw new ProviderUnavailable('Turnaj nemá termín.', false);
        }
        $page = $this->page($t);
        if ($page === null) {
            return ['published' => false, 'new' => 0];
        }
        [$url, $html] = $page;
        $matches = DartScoresEvent::matches($t, $html);
        $new = $this->unseen($tournamentId, $matches);
        $out = ['published' => true, 'matches' => count($matches), 'new' => count($new)];
        foreach ($new as $i => $m) {
            $visits = $m['id'] === null ? null : $this->get(DartScoresEvent::BASE . '/api/match-visits.php?match=' . $m['id']);
            $new[$i] = $visits === null ? $m : DartScoresPage::withVisits($m, (array) json_decode($visits, true), DartScoresEvent::sets($t));
        }
        if ($new !== []) {
            $s = $this->collector->collectMatchResults($tournamentId, new DartScoresFileProvider(DartScoresEvent::doc($t, $url, $new)));
            $out['results'] = array_diff_key($s, ['finished_ids' => 1]);
            $this->db->query("UPDATE pro_tournaments SET status = 'IN_PROGRESS' WHERE id = ? AND status IN ('SCHEDULED', 'RESCHEDULED')", [$tournamentId]);
            if ($s['created'] + $s['confirmed'] + $s['corrected'] > 0) {
                $this->queue->enqueue('calculate_fantasy_points', 't:' . $tournamentId, ['tournament_id' => $tournamentId, 'reason' => 'dartscores'], 1);
            }
        }
        $this->registry->recordResult('dartscores', true);

        return $out + $this->draw($t, $url, $html);
    }

    /**
     * Los: hráči a začátek prvního zápasu. Po začátku turnaje už začátek nic nemění.
     *
     * @param array<string, mixed> $t
     * @return array<string, mixed>
     */
    private function draw(array $t, string $url, string $html): array
    {
        $tid = (int) $t['id'];
        $out = [];
        // Premier League má na webu jednu stránku pro celý ročník, los jednoho večera z ní nepoznáme
        $entrants = $t['category'] === 'PREMIER_LEAGUE' ? [] : DartScoresPage::entrants($html);
        $known = array_map('intval', array_column($this->db->fetchAll("SELECT player_id FROM pro_tournament_entries WHERE tournament_id = ? AND status IN ('CONFIRMED', 'UNCONFIRMED', 'WITHDRAWN')", [$tid]), 'player_id'));
        $fresh = array_filter($entrants, fn (string $n): bool => ($id = $this->matcher->match($n)['player_id']) === null ? !$this->inReview($tid, $n) : !in_array($id, $known, true));
        if ($fresh !== []) {
            $e = $this->collector->collectEntryList($tid, new DartScoresFileProvider(DartScoresEvent::doc($t, $url, [], array_values($fresh))));
            $out['entrants'] = ['new' => $e['upserted'], 'review' => $e['review'], 'rejected' => $e['rejected']];
            $this->db->query('UPDATE pro_tournaments SET draw_published = 1 WHERE id = ?', [$tid]);
        }
        $now = Clock::nowSql();
        $first = DartScoresPage::firstStart($html, (int) substr((string) $t['start_date'], 0, 4));
        if ($t['category'] !== 'PREMIER_LEAGUE' && $first !== null && $first > $now && substr($first, 0, 10) === $t['start_date'] && $first !== $t['first_match_at']) {
            $this->db->query('UPDATE pro_tournaments SET first_match_at = ? WHERE id = ?', [$first, $tid]);
            $out['first_match_at'] = $first;
            foreach ($this->db->fetchAll("SELECT g.id FROM fantasy_gameweek_tournaments gt JOIN fantasy_gameweeks g ON g.id = gt.gameweek_id WHERE gt.tournament_id = ? AND g.status = 'UPCOMING'", [$tid]) as $g) {
                $this->gameweeks->retime((int) $g['id']);
            }
        }

        return $out;
    }

    /**
     * Zápasy, které v databázi chybí, mají jiný výsledek, nebo jim krátce po odehrání chybí statistiky.
     *
     * @param list<array<string, mixed>> $matches
     * @return list<array<string, mixed>>
     */
    private function unseen(int $tournamentId, array $matches): array
    {
        $seen = [];
        foreach ($this->db->fetchAll(
            "SELECT m.external_ref, m.player_a_id, m.player_b_id, m.format, m.legs_a, m.legs_b, m.sets_a, m.sets_b, m.result_type,
                (SELECT COUNT(*) FROM pro_match_statistics s WHERE s.match_id = m.id AND s.coverage = 'ADVANCED') full
             FROM pro_matches m WHERE m.tournament_id = ? AND m.status = 'FINISHED'", [$tournamentId]
        ) as $r) {
            $score = $r['format'] === 'SETS' ? [$r['sets_a'], $r['sets_b']] : [$r['legs_a'], $r['legs_b']];
            $done = (int) $r['full'] === 2 || $r['result_type'] !== 'PLAYED';
            $seen[self::pair((int) $r['player_a_id'], (int) $r['player_b_id'], (int) $score[0], (int) $score[1])] = $done;
            if ($r['external_ref'] !== null) {
                $seen['#' . $r['external_ref'] . '|' . max((int) $score[0], (int) $score[1]) . ':' . min((int) $score[0], (int) $score[1])] = $done;
            }
        }
        $retry = Clock::now()->modify('-' . self::RETRY_DAYS . ' days')->format('Y-m-d');
        // Zápas, kterému nejde přiřadit hráč, čeká na ruční kontrolu; po několika dnech už ho neposílat znovu
        $stuck = Clock::now()->modify('-' . 2 * self::RETRY_DAYS . ' days')->format('Y-m-d');

        return array_values(array_filter($matches, function (array $m) use ($seen, $retry, $stuck): bool {
            [$a, $b] = array_map(fn (string $n): ?int => $this->matcher->match($n)['player_id'], $m['players']);
            $known = $seen['#' . $m['id'] . '|' . max($m['score']) . ':' . min($m['score'])] ?? ($a === null || $b === null ? null : $seen[self::pair($a, $b, $m['score'][0], $m['score'][1])] ?? null);
            if ($known === null) {
                return ($a !== null && $b !== null) || $m['date'] === null || $m['date'] >= $stuck;
            }

            return !$known && $m['date'] !== null && $m['date'] >= $retry;
        }));
    }

    /** Čeká hráč, kterého nejde přiřadit, už na ruční kontrolu? Nezakládat mu každý den další. */
    private function inReview(int $tournamentId, string $name): bool
    {
        foreach ($this->db->fetchAll("SELECT payload_json FROM fantasy_data_review_queue WHERE entity_type = 'ENTRY' AND status = 'PENDING' AND payload_json LIKE ?", ['%"_tournament_id":' . $tournamentId . '%']) as $r) {
            if ((json_decode((string) $r['payload_json'], true)['name'] ?? null) === $name) {
                return true;
            }
        }

        return false;
    }

    private static function pair(int $a, int $b, int $scoreA, int $scoreB): string
    {
        return $a < $b ? "$a:$scoreA-$b:$scoreB" : "$b:$scoreB-$a:$scoreA";
    }

    /**
     * Stránka turnaje; null = web ji ještě nemá. Adresu ověří v mapě webu, aby se nezkoušely stránky, které neexistují.
     *
     * @param array<string, mixed> $t
     * @return array{0: string, 1: string}|null
     */
    private function page(array $t): ?array
    {
        $year = DartScoresEvent::year($t);
        if (!array_key_exists($year, $this->sitemap)) {
            $xml = $this->get(DartScoresEvent::BASE . '/sitemap-events-' . $year . '.xml');
            preg_match_all('#<loc>\s*[^<]*/events/\d+/([a-z0-9-]+)\s*</loc>#', (string) $xml, $found);
            $this->sitemap[$year] = $found[1] === [] ? null : $found[1];
        }
        $slugs = DartScoresEvent::slugs($t);
        $listed = $this->sitemap[$year] === null ? [] : array_values(array_intersect($slugs, $this->sitemap[$year]));
        // Mapa webu se může zpozdit: turnaj, který už začal, zkusit i tak
        if ($listed === [] && $this->sitemap[$year] !== null && $t['start_date'] > Clock::now()->format('Y-m-d')) {
            return null;
        }
        foreach ($listed === [] ? $slugs : $listed as $slug) {
            $url = DartScoresEvent::url($t, $slug);
            $html = $this->get($url);
            if ($html !== null) {
                return [$url, $html];
            }
        }

        return null;
    }

    /** Tělo odpovědi; null = stránka neexistuje. Výpadek webu je dočasná chyba a úloha se zopakuje. */
    private function get(string $url): ?string
    {
        $r = ($this->http)($url);
        if ($r['status'] === 404 || $r['status'] === 410) {
            return null;
        }
        if ($r['status'] !== 200 || $r['body'] === '') {
            $this->registry->recordResult('dartscores', false, 'HTTP ' . $r['status']);
            throw new ProviderUnavailable('Dartscores odpovědělo ' . $r['status'] . ' (' . $url . ').', true, $r['status']);
        }

        return $r['body'];
    }

    /** Nejvýš jeden požadavek za sekundu. @return array{status: int, body: string} */
    private static function fetch(string $url): array
    {
        static $last = 0.0;
        $wait = 1.0 - (microtime(true) - $last);
        if ($wait > 0) {
            usleep((int) ($wait * 1e6));
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_TIMEOUT => 60, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_ENCODING => '', CURLOPT_USERAGENT => 'DartsDataImporter/1.0']);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $last = microtime(true);

        return ['status' => $status, 'body' => is_string($body) ? $body : ''];
    }
}
