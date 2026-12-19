<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

use App\Core\Database;
use App\Fantasy\Fantasy;
use App\Fantasy\Support\Clock;
use App\Fantasy\Support\FantasyException;
use App\Fantasy\Tactical\PlayerIntelligence;
use App\Fantasy\Tactical\PositionScoring;

/**
 * Založí Fantasy sezónu z už odehraného (nebo rozehraného) ročníku: kola z kalendáře, účast a body hráčů ze stažených výsledků.
 *
 * Nic se nedomýšlí ani neoznačuje za ověřené:
 *  - účast plyne jen ze zápasů (kdo hrál, je CONFIRMED se stavem PROVISIONAL); kdo v úplném pavouku chybí, nehrál;
 *    u turnajů, kde zdroj uvádí jen závěrečná kola, zůstává účast ostatních nepotvrzená,
 *  - body kol zůstávají PROVISIONAL, dokud výsledky někdo neověří; sestavy, odměny ani změny cen se zpětně nevytváří,
 *  - kola, která ještě nezačala nebo nemají žádný výsledek, zůstanou DRAFT a otevírají se běžnou cestou.
 *
 * Opakované spuštění nic nezdvojí: doplní nové výsledky a přepočte kola, která ještě neběží normální cestou.
 */
final class PastSeasonImporter
{
    /** Zdroj s nejvýš osmi hráči zná jen závěr turnaje, ne celý pavouk. */
    private const PARTIAL_DRAW = 8;

    /** Počet hráčů v losu: s tolika potvrzenými je pole běžícího turnaje úplné a ostatní v něm nehrají. */
    private const FIELD = ['world_darts_championship' => 128];

    private readonly Database $db;

    public function __construct(private readonly Fantasy $f)
    {
        $this->db = $f->db;
    }

    /**
     * @param callable(string): void|null $log
     * @return array{season_id: int, tournaments: int, entries: int, gameweeks: int, imported: int, rescored: int, future: int}
     */
    public function import(int $year, ?callable $log = null): array
    {
        $log ??= static function (string $line): void {
        };
        $tournaments = $this->prepareTournaments($year);
        if ($tournaments === []) {
            throw FantasyException::conflict('NO_RESULTS', 'Pro rok ' . $year . ' nejsou žádné turnaje s výsledky.');
        }
        $season = $this->season($year, $tournaments);
        $sid = (int) $season['id'];
        $entries = $this->entries($sid, $tournaments);
        $created = $this->f->calendarImporter()->applyProposal($sid, $year)['created'];
        $log('Sezóna ' . $season['code'] . ': nových kol ' . $created . ', záznamů o účasti ' . $entries);

        $imported = $rescored = $future = 0;
        $now = Clock::nowSql();
        foreach ($this->db->fetchAll(
            "SELECT g.*, EXISTS (SELECT 1 FROM fantasy_gameweek_tournaments gt JOIN pro_matches m ON m.tournament_id = gt.tournament_id AND m.status = 'FINISHED' WHERE gt.gameweek_id = g.id) has_results
             FROM fantasy_gameweeks g WHERE g.season_id = ? AND g.competition = 'MAIN' ORDER BY g.sequence", [$sid]
        ) as $gw) {
            if ($gw['status'] === 'DRAFT' && (int) $gw['has_results'] === 1 && (string) $gw['starts_at'] <= $now) {
                $r = $this->f->gameweeks()->importPast((int) $gw['id'], 'Kolo z doby před otevřením Fantasy: body hráčů ze stažených výsledků, bez sestav a odměn.');
                $imported++;
                $log(sprintf('%2d. %s: zápasů %d, hráčů %d', $gw['sequence'], $gw['name'], $r['players']['matches'], $r['players']['players']));
            } elseif ($gw['status'] === 'DRAFT') {
                $future++;
            } elseif (in_array($gw['status'], ['LOCKED', 'IN_PROGRESS', 'VERIFYING', 'COMPLETED'], true)) {
                $this->f->gameweeks()->refreshPast((int) $gw['id']);
                $this->f->gameweeks()->score((int) $gw['id']);
                $rescored++;
            }
        }
        if ($imported + $rescored > 0) {
            // Dovednosti a vhodnost pozic k dnešku; kola výš je počítala vždy ke svému začátku
            (new PlayerIntelligence($this->db))->update($sid, null, ['position_scoring' => PositionScoring::current($this->db)->snapshot]);
        }

        return ['season_id' => $sid, 'tournaments' => count($tournaments), 'entries' => $entries, 'gameweeks' => $created, 'imported' => $imported, 'rescored' => $rescored, 'future' => $future];
    }

    /**
     * Stav turnajů podle výsledků: odehrané finále a uplynulý termín = COMPLETED, první zápasy = IN_PROGRESS.
     *
     * @return list<array<string, mixed>> turnaje hlavní soutěže s aspoň jedním výsledkem
     */
    private function prepareTournaments(int $year): array
    {
        $today = substr(Clock::nowSql(), 0, 10);
        $in = "'" . implode("', '", SeasonCalendarImporter::FANTASY_CATEGORIES) . "'";
        $this->db->query("UPDATE pro_tournaments SET fantasy_eligible = category IN ($in) WHERE season = ? AND fantasy_eligible IS NULL", [$year]);
        $played = "EXISTS (SELECT 1 FROM pro_matches m WHERE m.tournament_id = t.id AND m.status = 'FINISHED'";
        $this->db->query("UPDATE pro_tournaments t SET t.status = 'COMPLETED' WHERE t.season = ? AND t.status IN ('SCHEDULED', 'RESCHEDULED', 'IN_PROGRESS') AND t.end_date < ? AND $played AND m.round_code = 'FINAL')", [$year, $today]);
        $this->db->query("UPDATE pro_tournaments t SET t.status = 'IN_PROGRESS' WHERE t.season = ? AND t.status IN ('SCHEDULED', 'RESCHEDULED') AND t.start_date <= ? AND t.end_date >= ? AND $played)", [$year, $today, $today]);

        return $this->db->fetchAll("SELECT t.* FROM pro_tournaments t WHERE t.season = ? AND t.fantasy_eligible = 1 AND t.status <> 'CANCELLED' AND t.start_date IS NOT NULL AND $played) ORDER BY t.start_date, t.id", [$year]);
    }

    /** @param list<array<string, mixed>> $tournaments @return array<string, mixed> */
    private function season(int $year, array $tournaments): array
    {
        $season = $this->db->fetch('SELECT * FROM fantasy_seasons WHERE code = ?', [(string) $year]);
        if ($season === null) {
            $dates = $this->db->fetch('SELECT MIN(start_date) a, MAX(end_date) b FROM pro_tournaments WHERE season = ? AND fantasy_eligible = 1', [$year]);
            $season = $this->f->seasons->create((string) $year, 'DARTIQO FANTASY ' . $year, $year, $dates['a'], $dates['b'], null);
        }
        $sid = (int) $season['id'];
        $priced = $this->db->fetch('SELECT 1 FROM fantasy_player_prices WHERE season_id = ? LIMIT 1', [$sid]) !== null;
        if (!$priced) {
            $today = substr(Clock::nowSql(), 0, 10);
            $asOf = $this->f->categories->latestRankingDate($today) ?? throw FantasyException::conflict('NO_RANKING', 'Není importovaný žádný Order of Merit.');
            $this->f->categories->categorizeSeason($sid, $asOf, $today);
        }
        if ($season['status'] === 'DRAFT') {
            $this->f->seasons->setStatus($sid, 'ACTIVE', null, 'Import odehraného ročníku ' . $year);
        }

        return $this->f->seasons->find($sid);
    }

    /** @param string $code kód turnaje s ročníkem („2026:world_darts_championship“) */
    public static function field(string $code): ?int
    {
        return self::FIELD[explode(':', $code, 2)[1] ?? ''] ?? null;
    }

    /** @param list<array<string, mixed>> $tournaments */
    private function entries(int $seasonId, array $tournaments): int
    {
        $n = 0;
        foreach ($tournaments as $t) {
            $tid = (int) $t['id'];
            $n += $this->db->query(
                "INSERT INTO pro_tournament_entries (tournament_id, player_id, status, source_id, verification_status)
                 SELECT ?, x.player_id, 'CONFIRMED', MIN(x.source_id), 'PROVISIONAL' FROM (
                    SELECT player_a_id player_id, source_id FROM pro_matches WHERE tournament_id = ? AND status = 'FINISHED' AND verification_status IN ('PROVISIONAL', 'VERIFIED', 'CONFLICT')
                    UNION ALL SELECT player_b_id, source_id FROM pro_matches WHERE tournament_id = ? AND status = 'FINISHED' AND verification_status IN ('PROVISIONAL', 'VERIFIED', 'CONFLICT')
                 ) x WHERE x.player_id IS NOT NULL GROUP BY x.player_id
                 ON DUPLICATE KEY UPDATE status = IF(pro_tournament_entries.verification_status = 'PROVISIONAL', 'CONFIRMED', pro_tournament_entries.status)", [$tid, $tid, $tid]
            )->rowCount();
            $players = (int) $this->db->fetch("SELECT COUNT(*) c FROM pro_tournament_entries WHERE tournament_id = ? AND status = 'CONFIRMED'", [$tid])['c'];
            if (($t['status'] === 'COMPLETED' && $players > self::PARTIAL_DRAW) || $players === self::field((string) $t['external_code'])) {
                $n += $this->db->query(
                    "INSERT IGNORE INTO pro_tournament_entries (tournament_id, player_id, status, verification_status) SELECT ?, player_id, 'NOT_PARTICIPATING', 'PROVISIONAL' FROM fantasy_player_prices WHERE season_id = ?", [$tid, $seasonId]
                )->rowCount();
            }
        }

        return $n;
    }
}
