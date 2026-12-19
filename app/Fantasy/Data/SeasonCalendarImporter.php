<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

use App\Core\Database;
use App\Fantasy\Automation\JobQueue;
use App\Fantasy\Support\Clock;
use App\Fantasy\Support\Text;

/**
 * Automatický import kalendáře sezóny (PDPA → kontrola proti PDC). Termín se nikdy nedomýšlí:
 * datum se uloží jen jako CONFIRMED se zdrojem, „TBC“ zůstane bez data.
 *
 * Ověření termínu: stejně jako u zápasů (shodné nezávislé sběry + oficiální host nebo dvě feed skupiny).
 * Změna ověřeného termínu z oficiálního zdroje = revize CORRECTION + upozornění; ze sekundárního jen kontrola.
 * Z kalendáře vzniká návrh herních kol (gameweeků) a kontrola překryvů.
 */
final class SeasonCalendarImporter
{
    /** Kategorie, ze kterých se skládají běžná fantasy kola. */
    public const FANTASY_CATEGORIES = ['PLAYERS_CHAMPIONSHIP', 'EUROPEAN_TOUR', 'MAJOR'];

    /** Důvod stavu kola založeného z kalendáře; podle něj pozná SeasonPlanner, že ho smí sám zveřejnit. */
    public const PROPOSED = 'Návrh z kalendáře; čeká na ověřenou startovní listinu.';

    public function __construct(
        private readonly Database $db,
        private readonly DataValidator $validator,
        private readonly ImportJournal $journal,
        private readonly FantasyDataCollector $collector,
        private readonly ?JobQueue $queue = null,
    ) {
    }

    /**
     * @return array{import_id: int, created: int, updated: int, confirmed: int, verified: int, kept: int, conflicts: int, review: int, rejected: int, tbc: int, batch_reasons: list<string>}
     */
    public function collect(int $season, DataProvider $provider, ?int $jobId = null, bool $priority = false): array
    {
        ['import_id' => $importId, 'source_id' => $sourceId] = $this->journal->start($provider, 'calendar', 'Kalendář sezóny ' . $season);
        try {
            $result = $provider->seasonCalendar($season, $jobId, $priority);
        } catch (\Throwable $e) {
            $this->journal->finish($importId, 'FAILED', 0, 0, 0, 0, null, $e->getMessage());
            throw $e;
        }
        $this->journal->keepRaw($importId, $result);
        $report = $this->validator->seasonCalendar($season, $result);
        $sum = ['import_id' => $importId, 'created' => 0, 'updated' => 0, 'confirmed' => 0, 'verified' => 0, 'kept' => 0, 'conflicts' => 0, 'review' => 0, 'rejected' => 0, 'tbc' => 0, 'batch_reasons' => $report['batch_reasons']];
        if (!$report['batch_ok']) {
            $this->journal->review('IMPORT', $importId, 'BATCH_REJECTED', 'Kalendář odmítnut: ' . implode(', ', $report['batch_reasons']), $result['data'], $sourceId, $importId);
            $this->journal->finish($importId, 'FAILED', count($result['data']['tournaments'] ?? []), 0, 0, 0, null, implode(', ', $report['batch_reasons']));

            return $sum;
        }
        foreach ($report['items'] as $item) {
            if ($item['status'] !== DataValidator::ACCEPTED) {
                $sum['rejected']++;
                continue;
            }
            // MS v prosinci patří k ročníku, ve kterém začíná, i když ho weby jmenují podle následujícího roku
            if ($item['row']['start_date'] !== null && $this->belongsToPrevious($season, $item['row'])) {
                $sum['kept']++;
                continue;
            }
            if ($item['row']['start_date'] === null) {
                $sum['tbc']++;
            }
            $outcome = $this->db->transaction(fn (): string => $this->persist($season, $item['row'], $item['sources'], $item['has_official'], $sourceId, $importId));
            $sum[$outcome]++;
        }
        $this->journal->finish($importId, $sum['rejected'] + $sum['review'] > 0 ? 'PARTIAL' : 'COMPLETED', count($report['items']), $sum['created'], $sum['updated'] + $sum['confirmed'], $sum['rejected'], hash('sha256', Text::json($result['data'])), null);
        // Počet ověřených = turnaje sezóny, které jsou po tomto sběru VERIFIED
        $sum['verified'] = (int) $this->db->fetch("SELECT COUNT(*) c FROM pro_tournaments WHERE season = ? AND verification_status = 'VERIFIED'", [$season])['c'];

        return $sum;
    }

    /**
     * Návrh herních kol: jedno kolo na turnaj; Players Championship hrané v po sobě jdoucích dnech
     * na stejném místě tvoří jedno kolo. Turnaje bez potvrzeného termínu se do návrhu nedostanou.
     *
     * @return array{gameweeks: list<array{sequence: int, name: string, starts_on: string, ends_on: string, is_major: bool, scoring_profile: string, tournaments: list<array{id: int, name: string, verified: bool}>}>, overlaps: list<array{a: string, b: string}>, missing_dates: list<string>, unverified: int}
     */
    public function proposeGameweeks(int $season): array
    {
        $rows = $this->db->fetchAll(
            "SELECT id, name, category, start_date, end_date, venue, city, verification_status FROM pro_tournaments
             WHERE season = ? AND fantasy_eligible = 1 AND status <> 'CANCELLED' ORDER BY start_date IS NULL, start_date, id",
            [$season]
        );
        $groups = [];
        $missing = [];
        $unverified = 0;
        foreach ($rows as $t) {
            if ($t['start_date'] === null) {
                $missing[] = (string) $t['name'];
                continue;
            }
            $unverified += $t['verification_status'] === 'VERIFIED' ? 0 : 1;
            $last = $groups === [] ? null : count($groups) - 1;
            $prev = $last === null ? null : $groups[$last];
            $sameBlock = $prev !== null && $t['category'] === 'PLAYERS_CHAMPIONSHIP' && $prev['category'] === 'PLAYERS_CHAMPIONSHIP'
                && (new \DateTimeImmutable((string) $prev['ends_on']))->modify('+1 day')->format('Y-m-d') >= (string) $t['start_date']
                && Text::normalizeName((string) ($prev['venue'] ?? '')) === Text::normalizeName((string) ($t['venue'] ?? ''));
            if ($sameBlock) {
                $groups[$last]['ends_on'] = max((string) $prev['ends_on'], (string) ($t['end_date'] ?? $t['start_date']));
                $groups[$last]['tournaments'][] = ['id' => (int) $t['id'], 'name' => (string) $t['name'], 'verified' => $t['verification_status'] === 'VERIFIED'];
                continue;
            }
            $groups[] = [
                'category' => $t['category'], 'venue' => $t['venue'], 'starts_on' => (string) $t['start_date'], 'ends_on' => (string) ($t['end_date'] ?? $t['start_date']),
                'tournaments' => [['id' => (int) $t['id'], 'name' => (string) $t['name'], 'verified' => $t['verification_status'] === 'VERIFIED']],
            ];
        }
        $gameweeks = [];
        foreach ($groups as $i => $g) {
            $names = array_column($g['tournaments'], 'name');
            $gameweeks[] = [
                'sequence' => $i + 1,
                'name' => count($names) > 1 ? $names[0] . ' – ' . preg_replace('/^.*?(\d+)$/', '$1', (string) end($names)) : $names[0],
                'starts_on' => $g['starts_on'], 'ends_on' => $g['ends_on'], 'is_major' => $g['category'] === 'MAJOR',
                // Floor turnaje mají ve zdrojích jen legy a průměry (zjištění fáze 0) → BASIC
                'scoring_profile' => $g['category'] === 'PLAYERS_CHAMPIONSHIP' ? 'BASIC' : 'ADVANCED',
                'tournaments' => $g['tournaments'],
            ];
        }

        return ['gameweeks' => $gameweeks, 'overlaps' => $this->overlaps($gameweeks), 'missing_dates' => $missing, 'unverified' => $unverified];
    }

    /**
     * Založí z návrhu herní kola ve stavu DRAFT (jen turnaje, které ještě v žádném kole nejsou).
     * Otevřít je jde až po ověření startovní listiny (FantasyReadiness).
     * $automatic (CRON): jen ověřené budoucí termíny a jen na konec sezóny; turnaj, který by patřil doprostřed, ohlásí administrátorovi.
     *
     * @return array{created: int, skipped: int}
     */
    public function applyProposal(int $fantasySeasonId, int $proSeason, bool $automatic = false): array
    {
        $proposal = $this->proposeGameweeks($proSeason);

        return $this->db->transaction(function () use ($proposal, $fantasySeasonId, $automatic): array {
            $last = (string) $this->db->fetch("SELECT COALESCE(MAX(DATE(ends_at)), '') d FROM fantasy_gameweeks WHERE season_id = ? AND competition = 'MAIN'", [$fantasySeasonId])['d'];
            $today = Clock::now()->format('Y-m-d');
            $seq = (int) ($this->db->fetch('SELECT COALESCE(MAX(sequence), 0) s FROM fantasy_gameweeks WHERE season_id = ? FOR UPDATE', [$fantasySeasonId])['s'] ?? 0);
            $created = $skipped = 0;
            foreach ($proposal['gameweeks'] as $gw) {
                $ids = array_column($gw['tournaments'], 'id');
                $place = implode(',', array_fill(0, count($ids), '?'));
                $linked = $this->db->fetch("SELECT 1 FROM fantasy_gameweek_tournaments gt JOIN fantasy_gameweeks g ON g.id = gt.gameweek_id WHERE g.season_id = ? AND gt.tournament_id IN ($place)", [$fantasySeasonId, ...$ids]);
                if ($linked !== null) {
                    $skipped++;
                    continue;
                }
                if ($automatic && ($gw['starts_on'] <= $today || in_array(false, array_column($gw['tournaments'], 'verified'), true))) {
                    $skipped++;
                    continue;
                }
                if ($automatic && $last !== '' && $gw['starts_on'] < $last) {
                    $this->queue?->alert('WARN', 'ROUND_MISSING', 'Turnaj ' . $gw['name'] . ' (' . $gw['starts_on'] . ') přibyl doprostřed sezóny a nemá herní kolo. Přidej ho v administraci.', 'round:' . $ids[0]);
                    $skipped++;
                    continue;
                }
                $gwId = $this->db->insert('fantasy_gameweeks', [
                    'season_id' => $fantasySeasonId, 'sequence' => ++$seq, 'name' => mb_substr($gw['name'], 0, 120), 'status' => 'DRAFT',
                    'starts_at' => $gw['starts_on'] . ' 00:00:00', 'ends_at' => $gw['ends_on'] . ' 23:59:59', 'month_key' => substr($gw['starts_on'], 0, 7),
                    'scoring_profile' => $gw['scoring_profile'], 'status_reason' => self::PROPOSED,
                ]);
                foreach ($ids as $tid) {
                    $this->db->insert('fantasy_gameweek_tournaments', ['gameweek_id' => $gwId, 'tournament_id' => $tid, 'is_major' => $gw['is_major'] ? 1 : 0]);
                }
                $created++;
            }

            return ['created' => $created, 'skipped' => $skipped];
        });
    }

    /**
     * @param list<array{name: string, starts_on: string, ends_on: string}> $gameweeks
     * @return list<array{a: string, b: string}>
     */
    private function overlaps(array $gameweeks): array
    {
        $out = [];
        $n = count($gameweeks);
        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 1; $j < $n && $gameweeks[$j]['starts_on'] <= $gameweeks[$i]['ends_on']; $j++) {
                $out[] = ['a' => $gameweeks[$i]['name'], 'b' => $gameweeks[$j]['name']];
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $row
     * @param list<string> $sources
     */
    private function persist(int $season, array $row, array $sources, bool $official, int $sourceId, int $importId): string
    {
        $hash = hash('sha256', Text::json([$row['start_date'], $row['end_date'], $row['start_date'] === null ? 'TBC' : 'CONFIRMED', $row['status'] === 'CANCELLED']));
        $existing = $this->find($season, $row);
        $fields = [
            'name' => $row['name'], 'category' => $row['category'], 'start_date' => $row['start_date'], 'end_date' => $row['end_date'],
            'date_status' => $row['date_status'], 'status' => $row['status'], 'fantasy_eligible' => in_array($row['category'], self::FANTASY_CATEGORIES, true) ? 1 : 0,
            'venue' => $row['venue'], 'city' => $row['city'], 'country_code' => $row['country_code'], 'format_type' => $row['format_type'],
            'registration_deadline' => $row['registration_deadline'], 'prize_fund_gbp' => $row['prize_fund_gbp'], 'last_synced_at' => Clock::now()->format('Y-m-d H:i:s'),
        ];
        if ($existing === null) {
            $id = $this->db->insert('pro_tournaments', $fields + [
                'external_code' => mb_substr($season . ':' . str_replace('-', '_', Text::slug($row['name'])), 0, 120), 'season' => $season,
                'source_id' => $sourceId, 'import_id' => $importId, 'verification_status' => 'PROVISIONAL', 'revision' => 1,
            ]);
            $this->observe($id, $importId, $hash, $row, $sources, $official);
            $this->journal->cite('TOURNAMENT', $id, $importId, $sources);
            $this->revision($id, 1, 'CREATE', null, $fields, $sourceId, $importId, null);
            $this->maybeVerify($id, $hash, $sourceId, $importId);

            return 'created';
        }
        $id = (int) $existing['id'];
        $this->observe($id, $importId, $hash, $row, $sources, $official);
        $this->journal->cite('TOURNAMENT', $id, $importId, $sources);
        $current = $this->currentHash($existing);
        // Doplňkové údaje (místo, formát, uzávěrka, prize fund) se doplní, termín se mění jen podle pravidel ověření
        $extra = array_filter(['venue' => $row['venue'], 'city' => $row['city'], 'country_code' => $row['country_code'], 'registration_deadline' => $row['registration_deadline'], 'prize_fund_gbp' => $row['prize_fund_gbp']], static fn ($v): bool => $v !== null);
        if ($row['format_type'] !== 'UNKNOWN') {
            $extra['format_type'] = $row['format_type'];
        }
        $extra['last_synced_at'] = $fields['last_synced_at'];
        $extra['fantasy_eligible'] = $fields['fantasy_eligible'];
        $this->db->update('pro_tournaments', $extra + ['data_stale' => 0], 'id = :wid', ['wid' => $id]);
        if ($current === $hash) {
            $this->maybeVerify($id, $hash, $sourceId, $importId);

            return 'confirmed';
        }
        if ($row['start_date'] === null && $existing['start_date'] !== null && $row['status'] !== 'CANCELLED') {
            // Zdroj termín neuvádí – známé datum se kvůli tomu nemaže
            return 'confirmed';
        }
        $stored = $this->basis($id, $current);
        $incoming = $this->basis($id, $hash);
        $decision = ConflictResolver::decide(
            // Ověřený nebo sporný termín se mění jen podle pravidel ověření; neověřený se smí upřesnit
            ['status' => in_array($existing['verification_status'], ['VERIFIED', 'CONFLICT'], true) ? 'FINISHED' : 'SCHEDULED', 'verification_status' => (string) $existing['verification_status']],
            ['qualifies' => $this->collector->qualifies($stored), 'official' => $stored['official']],
            ['qualifies' => $this->collector->qualifies($incoming), 'official' => $incoming['official'] || $official],
        );
        if ($decision === ConflictResolver::KEEP) {
            $this->journal->review('TOURNAMENT', $id, 'SECONDARY_DISAGREES', 'Sekundární zdroj uvádí jiný termín než ověřený kalendář; nic se nemění.', ['new' => $row, 'sources' => $sources], $sourceId, $importId);

            return 'kept';
        }
        if ($decision === ConflictResolver::CONFLICT) {
            $this->db->update('pro_tournaments', ['verification_status' => 'CONFLICT'], 'id = :wid', ['wid' => $id]);
            $this->journal->review('TOURNAMENT', $id, 'DATE_CONFLICT', 'Zdroje se neshodnou na termínu turnaje.', ['stored' => [$existing['start_date'], $existing['end_date'], $existing['status']], 'new' => $row, 'sources' => $sources], $sourceId, $importId);

            return 'conflicts';
        }
        $before = ['start_date' => $existing['start_date'], 'end_date' => $existing['end_date'], 'date_status' => $existing['date_status'], 'status' => $existing['status']];
        $status = $row['status'];
        if ($status === 'SCHEDULED' && $decision === ConflictResolver::CORRECT && $existing['start_date'] !== null && $row['start_date'] !== null && $existing['start_date'] !== $row['start_date']) {
            $status = 'RESCHEDULED';
        }
        $this->db->update('pro_tournaments', [
            'start_date' => $row['start_date'], 'end_date' => $row['end_date'], 'date_status' => $row['date_status'], 'status' => $status,
            'revision' => (int) $existing['revision'] + 1, 'import_id' => $importId,
            'verification_status' => in_array($existing['verification_status'], ['VERIFIED', 'CONFLICT'], true) ? 'PROVISIONAL' : $existing['verification_status'],
        ], 'id = :wid', ['wid' => $id]);
        $kind = $decision === ConflictResolver::CORRECT ? 'CORRECTION' : 'STATUS_CHANGE';
        $this->revision($id, (int) $existing['revision'] + 1, $kind, $before, $row, $sourceId, $importId, 'Změna termínu podle ' . implode(', ', $sources));
        if ($decision === ConflictResolver::CORRECT || $existing['verification_status'] === 'VERIFIED' || $this->linkedToGameweek($id)) {
            $this->queue?->alert('WARN', 'SCHEDULE_CHANGED', 'Změna termínu: ' . $existing['name'] . ' (' . ($existing['start_date'] ?? 'TBC') . ' → ' . ($row['start_date'] ?? 'TBC') . ($row['status'] === 'CANCELLED' ? ', zrušeno' : '') . ').', 'schedule:' . $id . ':' . $hash);
        }
        $this->maybeVerify($id, $hash, $sourceId, $importId);

        return 'updated';
    }

    /** @param array<string, mixed> $row */
    private function belongsToPrevious(int $season, array $row): bool
    {
        foreach ($this->db->fetchAll('SELECT name FROM pro_tournaments WHERE season = ? AND category = ? AND ABS(DATEDIFF(start_date, ?)) <= 10', [$season - 1, $row['category'], $row['start_date']]) as $t) {
            if ($row['category'] === 'MAJOR' || Text::normalizeName((string) $t['name']) === Text::normalizeName((string) $row['name'])) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, mixed>|null */
    private function find(int $season, array $row): ?array
    {
        $norm = Text::normalizeName((string) $row['name']);
        foreach ($this->db->fetchAll('SELECT * FROM pro_tournaments WHERE season = ? FOR UPDATE', [$season]) as $t) {
            if (Text::normalizeName((string) $t['name']) === $norm) {
                return $t;
            }
        }
        // Stejná kategorie a stejný první den = týž turnaj pod jiným názvem (např. sponzorský název European Tour)
        if ($row['start_date'] !== null && !in_array($row['category'], ['PLAYERS_CHAMPIONSHIP', 'WOMEN', 'DEVELOPMENT', 'CHALLENGE', 'QUALIFIER'], true)) {
            $same = $this->db->fetchAll('SELECT * FROM pro_tournaments WHERE season = ? AND category = ? AND start_date = ?', [$season, $row['category'], $row['start_date']]);
            if (count($same) === 1) {
                return $same[0];
            }
        }

        return null;
    }

    /** @param array<string, mixed> $t */
    private function currentHash(array $t): string
    {
        $dateStatus = $t['start_date'] === null ? 'TBC' : 'CONFIRMED';

        return hash('sha256', Text::json([$t['start_date'], $t['end_date'], $dateStatus, $t['status'] === 'CANCELLED']));
    }

    /** @param list<string> $sources */
    private function observe(int $tournamentId, int $importId, string $hash, array $row, array $sources, bool $official): void
    {
        $this->db->query(
            'INSERT IGNORE INTO pro_tournament_observations (tournament_id, import_id, content_hash, payload_json, source_urls_json, has_official_source) VALUES (?, ?, ?, ?, ?, ?)',
            [$tournamentId, $importId, $hash, Text::json($row), Text::json($sources), $official ? 1 : 0]
        );
    }

    /** @return array{observations: int, official: bool, domains: list<string>} */
    private function basis(int $tournamentId, string $hash): array
    {
        $imports = [];
        $official = false;
        $groups = [];
        foreach ($this->db->fetchAll('SELECT import_id, has_official_source, source_urls_json FROM pro_tournament_observations WHERE tournament_id = ? AND content_hash = ?', [$tournamentId, $hash]) as $o) {
            $imports[(int) $o['import_id']] = true;
            $official = $official || (int) $o['has_official_source'] === 1;
            foreach ((array) json_decode((string) $o['source_urls_json'], true) as $u) {
                $g = is_string($u) ? $this->validator->corroboratingGroup($u) : null;
                if ($g !== null) {
                    $groups[$g] = true;
                }
            }
        }
        $groups = array_keys($groups);
        sort($groups);

        return ['observations' => count($imports), 'official' => $official, 'domains' => $groups];
    }

    private function maybeVerify(int $id, string $hash, int $sourceId, int $importId): void
    {
        $t = $this->db->fetch('SELECT * FROM pro_tournaments WHERE id = ?', [$id]);
        if ($t === null || $t['verification_status'] === 'VERIFIED' || $t['start_date'] === null || $this->currentHash($t) !== $hash) {
            return;
        }
        $fixture = $this->db->fetch("SELECT 1 FROM pro_data_sources WHERE id = ? AND kind = 'FIXTURE'", [$sourceId]) !== null;
        $basis = $this->basis($id, $hash);
        if (!$fixture && $this->collector->qualifies($basis)) {
            $this->db->update('pro_tournaments', ['verification_status' => 'VERIFIED'], 'id = :wid', ['wid' => $id]);
            $this->revision($id, (int) $t['revision'], 'VERIFY', null, $basis, $sourceId, $importId, null);
        }
    }

    private function linkedToGameweek(int $tournamentId): bool
    {
        return $this->db->fetch('SELECT 1 FROM fantasy_gameweek_tournaments WHERE tournament_id = ?', [$tournamentId]) !== null;
    }

    private function revision(int $id, int $revision, string $kind, mixed $before, mixed $after, int $sourceId, int $importId, ?string $reason): void
    {
        $this->db->insert('pro_data_revisions', [
            'entity_type' => 'TOURNAMENT', 'entity_id' => $id, 'revision' => $revision, 'change_kind' => $kind,
            'before_json' => $before === null ? null : Text::json($before), 'after_json' => $after === null ? null : Text::json($after),
            'reason' => $reason === null ? null : mb_substr($reason, 0, 500), 'source_id' => $sourceId, 'import_id' => $importId, 'actor' => 'PROVIDER',
        ]);
    }
}
