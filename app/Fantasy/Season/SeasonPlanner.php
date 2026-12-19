<?php

declare(strict_types=1);

namespace App\Fantasy\Season;

use App\Fantasy\Data\CalendarFileProvider;
use App\Fantasy\Data\EntryLists;
use App\Fantasy\Fantasy;
use App\Fantasy\Support\Clock;
use App\Fantasy\Support\FantasyException;
use App\Fantasy\Tactical\PlayerIntelligence;

/**
 * Chod sezóny bez zásahu administrátora (volá ho CRON spolu s postupem kol):
 *  - kola z ověřených termínů: nové turnaje na konec sezóny, zveřejnění, posun časů po změně kalendáře,
 *  - ceny: do vstupu prvního klubu podle nejnovějšího Order of Merit, potom jen doplnění nových držitelů Tour Card,
 *  - konec ročníku: dohraná sezóna FINISHED, připravená další ACTIVE.
 * Termíny ani listiny nedomýšlí; co nejde rozhodnout z ověřených dat, ohlásí administrátorovi.
 */
final class SeasonPlanner
{
    /** Kratší žebříček je jen výřez a ceny by podle něj vyšly špatně. */
    private const MIN_RANKING = 100;

    public function __construct(private readonly Fantasy $f)
    {
    }

    /** @return array<string, mixed> */
    public function run(): array
    {
        $out = [];
        foreach ($this->f->db->fetchAll("SELECT * FROM fantasy_seasons WHERE status IN ('UPCOMING', 'ACTIVE') ORDER BY id") as $season) {
            $r = $this->rounds($season) + $this->prices($season);
            if (array_filter($r) !== []) {
                $out[(string) $season['code']] = array_filter($r);
            }
        }
        foreach ((new EntryLists($this->f->db))->pending(7) as $l) {
            $this->f->queue->alert('WARN', 'ENTRY_LIST_PENDING', 'Startovní listina ' . $l['name'] . ' čeká na potvrzení (' . $l['listed'] . ' hráčů). Bez něj se kolo neotevře.', 'entries:' . $l['id']);
        }

        return $out + array_filter(['rollover' => $this->rollover()]);
    }

    /**
     * Připraví ročník ze souboru kalendáře: turnaje ze dvou zdrojů, sezóna, ceny, kola a stav UPCOMING. Opakované spuštění nic nezdvojí.
     *
     * @param array<string, mixed> $doc obsah database/fantasy/data/calendar-<rok>.json
     * @return array<string, mixed>
     */
    public function prepare(array $doc): array
    {
        $year = (int) $doc['season'];
        $db = $this->f->db;
        $out = ['calendar' => []];
        foreach ([0, 1] as $pass) {
            $out['calendar'][] = array_diff_key($this->f->calendarImporter()->collect($year, new CalendarFileProvider($doc, $pass)), ['import_id' => 1]);
        }
        foreach ($doc['tournaments'] as $t) {
            $db->query('UPDATE pro_tournaments SET series = ?, sequence = ?, timezone = ? WHERE season = ? AND name = ?', [$t['series'], $t['sequence'], $t['timezone'], $year, $t['name']]);
        }
        $start = $db->fetch('SELECT MIN(start_date) d FROM pro_tournaments WHERE season = ? AND fantasy_eligible = 1', [$year])['d'];
        $season = $db->fetch('SELECT * FROM fantasy_seasons WHERE pro_season = ? ORDER BY id LIMIT 1', [$year])
            ?? $this->f->seasons->create((string) $year, 'DARTIQO FANTASY ' . $year, $year, $start, null, null);
        $sid = (int) $season['id'];
        if ($season['starts_on'] === null) {
            $db->query('UPDATE fantasy_seasons SET starts_on = ? WHERE id = ?', [$start, $sid]);
        }
        if ($season['status'] === 'DRAFT') {
            $this->f->seasons->setStatus($sid, 'UPCOMING', null, 'Příprava ročníku ' . $year);
        }
        $season = $this->f->seasons->find($sid);

        return $out + ['season_id' => $sid] + $this->rounds($season) + $this->prices($season);
    }

    /** @param array<string, mixed> $season @return array{created: int, published: int, retimed: int} */
    private function rounds(array $season): array
    {
        $db = $this->f->db;
        $sid = (int) $season['id'];
        $created = $this->f->calendarImporter()->applyProposal($sid, (int) $season['pro_season'], true)['created'];
        $published = $retimed = 0;
        foreach ($db->fetchAll("SELECT id, status, status_reason FROM fantasy_gameweeks WHERE season_id = ? AND competition = 'MAIN' AND status IN ('DRAFT', 'UPCOMING') ORDER BY sequence", [$sid]) as $g) {
            if ($g['status'] === 'UPCOMING') {
                $retimed += $this->f->gameweeks()->retime((int) $g['id']) ? 1 : 0;
                continue;
            }
            // Kolo vrácené na DRAFT administrátorem má jiný důvod a samo se nezveřejní
            $unverified = $db->fetch("SELECT 1 FROM fantasy_gameweek_tournaments gt JOIN pro_tournaments t ON t.id = gt.tournament_id WHERE gt.gameweek_id = ? AND (t.verification_status <> 'VERIFIED' OR t.start_date IS NULL OR t.end_date IS NULL)", [(int) $g['id']]);
            if ($g['status_reason'] === \App\Fantasy\Data\SeasonCalendarImporter::PROPOSED && $unverified === null) {
                $this->f->gameweeks()->publish((int) $g['id']);
                $published++;
            }
        }
        // Konec sezóny je známý, až mají termín všechny turnaje
        $d = $db->fetch("SELECT MIN(start_date) a, MAX(end_date) b, SUM(start_date IS NULL) tbc FROM pro_tournaments WHERE season = ? AND fantasy_eligible = 1 AND status <> 'CANCELLED'", [(int) $season['pro_season']]);
        if ($d['a'] !== null && (int) $d['tbc'] === 0 && $season['ends_on'] !== $d['b']) {
            $db->query('UPDATE fantasy_seasons SET ends_on = ? WHERE id = ?', [$d['b'], $sid]);
        }

        return ['created' => $created, 'published' => $published, 'retimed' => $retimed];
    }

    /** @param array<string, mixed> $season @return array{repriced: string|null, new_prices: int} */
    private function prices(array $season): array
    {
        $db = $this->f->db;
        $sid = (int) $season['id'];
        $today = Clock::now()->format('Y-m-d');
        $used = $db->fetch('SELECT MAX(ranking_as_of) d FROM fantasy_player_category_history WHERE season_id = ?', [$sid])['d'];
        $touched = $db->fetch("SELECT 1 FROM fantasy_club_seasons WHERE season_id = ? UNION SELECT 1 FROM fantasy_gameweeks WHERE season_id = ? AND status NOT IN ('DRAFT', 'UPCOMING') LIMIT 1", [$sid, $sid]) !== null;
        $latest = $this->f->categories->latestRankingDate($today);
        if (!$touched && $latest !== null && ($used === null || $latest > $used) && $this->rankingSize($latest) >= self::MIN_RANKING) {
            $this->f->categories->resetPrices($sid);
            $this->f->categories->categorizeSeason($sid, $latest, $today);
            (new PlayerIntelligence($db))->update($sid, null, []);

            return ['repriced' => $latest, 'new_prices' => 0];
        }
        $missing = $used === null ? null : $db->fetch(
            "SELECT 1 FROM pro_players p WHERE p.status = 'ACTIVE' AND p.has_tour_card = 1 AND NOT EXISTS (SELECT 1 FROM fantasy_player_prices pp WHERE pp.season_id = ? AND pp.player_id = p.id) LIMIT 1", [$sid]
        );

        return ['repriced' => null, 'new_prices' => $missing === null ? 0 : $this->f->categories->addMissing($sid, (string) $used, $today)];
    }

    private function rankingSize(string $asOf): int
    {
        return (int) $this->f->db->fetch('SELECT COUNT(*) c FROM pro_player_rankings WHERE ranking_system = ? AND as_of = ?', [CategoryEngine::RANKING_SYSTEM, $asOf])['c'];
    }

    /** Přechod na další ročník, jakmile je předchozí dohraný a uzavřený. Aktivní smí být jen jedna sezóna. */
    private function rollover(): ?string
    {
        $db = $this->f->db;
        $today = Clock::now()->format('Y-m-d');
        $next = $db->fetch("SELECT * FROM fantasy_seasons WHERE status = 'UPCOMING' AND starts_on IS NOT NULL ORDER BY starts_on, id LIMIT 1");
        $active = $db->fetch("SELECT * FROM fantasy_seasons WHERE status = 'ACTIVE' LIMIT 1");
        if ($next === null) {
            return null;
        }
        if ($active !== null) {
            // Odehrané kolo, do kterého nikdo nenasadil sestavu, na ověření výsledků nečeká: není komu co vyplatit
            $left = (int) $db->fetch(
                "SELECT COUNT(*) c FROM fantasy_gameweeks g WHERE g.season_id = ? AND g.status NOT IN ('COMPLETED', 'CANCELLED')
                   AND NOT (g.status = 'VERIFYING' AND g.ends_at < ? AND NOT EXISTS (SELECT 1 FROM fantasy_gameweek_lineups l WHERE l.gameweek_id = g.id AND l.status <> 'VOID'))",
                [(int) $active['id'], Clock::now()->modify('-2 days')->format('Y-m-d H:i:s')]
            )['c'];
            if ($active['ends_on'] === null || $active['ends_on'] >= $today || $left > 0) {
                if ($next['starts_on'] <= Clock::now()->modify('+10 days')->format('Y-m-d')) {
                    $this->f->queue->alert('ERROR', 'SEASON_BLOCKED', 'Sezóna ' . $next['code'] . ' začíná ' . $next['starts_on'] . ', ale ' . $active['code'] . ' ještě není uzavřená (' . $left . ' kol). Dokonči ji v administraci.', 'rollover:' . $next['id']);
                }

                return null;
            }
        }

        return $db->transaction(function () use ($active, $next): string {
            if ($active !== null) {
                $this->f->seasons->setStatus((int) $active['id'], 'FINISHED', null, 'Všechna kola sezóny jsou uzavřená.');
            }
            $this->f->seasons->setStatus((int) $next['id'], 'ACTIVE', null, 'Navazuje na předchozí ročník.');

            return ($active['code'] ?? '–') . ' → ' . $next['code'];
        });
    }
}
