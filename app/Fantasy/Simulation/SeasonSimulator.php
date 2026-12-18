<?php

declare(strict_types=1);

namespace App\Fantasy\Simulation;

use App\Core\Database;
use App\Fantasy\Fantasy;
use App\Fantasy\Support\Clock;
use App\Fantasy\Support\FantasyException;
use App\Fantasy\Support\Text;
use App\Fantasy\Tactical\LineupOptimizer;
use App\Fantasy\Tactical\Positions;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

/**
 * Simulace celé sezóny nad ODDĚLENOU simulační DB. Kola, uzávěrky, bodování, rotace, odměny a ceny běží přes
 * skutečné služby DARTIQO FANTASY (GameweekEngine, TeamService, ScoringEngine, RewardEngine, PriceEngine) –
 * simulované jsou jen rozhodování manažerů a vstupní data. Výsledkem jsou surová data pro SimulationReport.
 */
final class SeasonSimulator
{
    private const SEASON_START = '2099-01-03';
    private const RANKING_AS_OF = '2098-12-31';

    private int $sourceId = 0;
    /** @var array<string, int> klíč hráče → player_id */
    private array $players = [];
    /** @var list<array{strategy: ManagerStrategy, user: int, club_season: array<string, mixed>|null}> */
    private array $managers = [];
    /** @var array<string, float> */
    private array $multipliers = [];
    /** @var array<string, int> */
    private array $counters = [];

    /** @var array<string, array{n: int, total_ms: float, max_ms: float}> */
    private array $timings = [];

    /** @var (callable(array<string, mixed>, list<array<string, mixed>>): void)|null */
    private $beforeLock = null;

    /** @param (callable(string): void)|null $progress */
    public function __construct(private readonly Fantasy $f, private readonly Database $db, private $progress = null)
    {
        $name = (string) $db->pdo()->query('SELECT DATABASE()')->fetchColumn();
        if (!str_ends_with($name, '_sim') && !str_ends_with($name, '_test')) {
            throw new RuntimeException('Simulace smí běžet jen v DB *_sim nebo *_test (je ' . $name . ').');
        }
    }

    /**
     * @param array{seed?: int, managers_per_strategy?: int, strategies?: list<string>, starting_budget?: int,
     *     rules?: array<string, mixed>, multipliers?: array<string, float>, major_multiplier?: float, advanced_majors?: bool} $config
     * @return array<string, mixed> surová data běhu
     */
    public function run(Dataset $dataset, array $config = []): array
    {
        $started = microtime(true);
        $seed = (int) ($config['seed'] ?? 1);
        $rounds = $dataset->rounds();
        if ($rounds === []) {
            throw new RuntimeException('Zdroj dat nemá žádné použitelné kolo – simulaci nejde spustit.');
        }
        $world = $this->setup($dataset, $config);
        $perStrategy = max(1, (int) ($config['managers_per_strategy'] ?? 8));
        $i = 0;
        foreach ($config['strategies'] ?? ($world['tactical'] ? ManagerStrategy::TACTICAL : ManagerStrategy::ALL) as $kind) {
            for ($n = 0; $n < $perStrategy; $n++) {
                $i++;
                $this->managers[] = ['strategy' => new ManagerStrategy($kind, new Rng($seed * 100_003 + $i)), 'user' => 700_000 + $i, 'club_season' => null];
            }
        }
        $snapshots = [];
        $gwMeta = [];
        foreach ($world['gameweeks'] as $idx => $gw) {
            $this->say(sprintf('Kolo %d/%d …', $idx + 1, count($world['gameweeks'])));
            $gwMeta[] = $this->playGameweek($gw, $rounds[$idx], count($rounds));
            $snapshots[] = $this->snapshot($gw);
        }
        Clock::freeze(null);

        return [
            'dataset' => ['label' => $dataset->label(), 'synthetic' => $dataset->synthetic(), 'coverage' => $dataset->coverage()],
            'config' => ['seed' => $seed, 'managers_per_strategy' => $perStrategy] + array_diff_key($config, ['seed' => 1, 'managers_per_strategy' => 1]),
            'season_id' => $world['season_id'],
            'managers' => array_map(static fn (array $m): array => ['user' => $m['user'], 'strategy' => $m['strategy']->kind,
                'club_season_id' => $m['club_season'] === null ? null : (int) $m['club_season']['id'], 'joined_at' => $m['strategy']->joinsAt(count($rounds))], $this->managers),
            'gameweeks' => $gwMeta,
            'snapshots' => $snapshots,
            'counters' => $this->counters,
            'timings' => $this->timings,
            'seconds' => round(microtime(true) - $started, 1),
        ];
    }

    private function say(string $msg): void
    {
        if ($this->progress !== null) {
            ($this->progress)($msg);
        }
    }

    /** Měření doby operace (zátěžový test): počet, součet, maximum v ms. */
    private function time(string $key, float $started): void
    {
        $ms = (microtime(true) - $started) * 1000;
        $t = &$this->timings[$key];
        $t ??= ['n' => 0, 'total_ms' => 0.0, 'max_ms' => 0.0];
        $t['n']++;
        $t['total_ms'] += $ms;
        $t['max_ms'] = max($t['max_ms'], $ms);
    }

    /** Háček po rozhodnutí manažerů a před uzávěrkou kola (zátěžový test: souběžné požadavky). */
    public function beforeLock(callable $fn): void
    {
        $this->beforeLock = $fn;
    }

    private function count(string $key, int $by = 1): void
    {
        $this->counters[$key] = ($this->counters[$key] ?? 0) + $by;
    }

    // ───────────────────────── Svět ─────────────────────────

    /** @return array{season_id: int, gameweeks: list<array<string, mixed>>} */
    private function setup(Dataset $dataset, array $config): array
    {
        $db = $this->db;
        Clock::freeze('2098-12-20 12:00:00');
        $this->sourceId = (int) $db->insert('pro_data_sources', ['code' => 'simulation_dataset', 'name' => mb_substr($dataset->label(), 0, 160), 'kind' => 'FIXTURE',
            'trust_score' => 100, 'license_status' => 'ALLOWED', 'automation_allowed' => 0]);
        foreach ($dataset->players() as $p) {
            $id = (int) $db->insert('pro_players', ['slug' => mb_substr($p['key'], 0, 96), 'first_name' => mb_substr($p['name'], 0, 80), 'last_name' => '', 'display_name' => mb_substr($p['name'], 0, 160),
                'country_code' => $p['country'], 'status' => 'ACTIVE', 'has_tour_card' => 1, 'source_id' => $this->sourceId, 'verification_status' => 'VERIFIED']);
            $this->players[$p['key']] = $id;
            $db->insert('pro_player_rankings', ['player_id' => $id, 'ranking_system' => \App\Fantasy\Season\CategoryEngine::RANKING_SYSTEM, 'as_of' => self::RANKING_AS_OF,
                'position' => $p['rank'], 'source_id' => $this->sourceId, 'verification_status' => 'VERIFIED']);
        }
        foreach ((array) ($config['multipliers'] ?? []) as $code => $m) {
            $db->query('UPDATE fantasy_player_categories SET score_multiplier = ? WHERE code = ?', [(float) $m, (string) $code]);
        }
        $this->multipliers = array_map('floatval', array_column($db->fetchAll('SELECT code, score_multiplier FROM fantasy_player_categories'), 'score_multiplier', 'code'));
        if (isset($config['major_multiplier'])) {
            foreach ($db->fetchAll("SELECT id, rules_json FROM fantasy_scoring_rules WHERE status = 'ACTIVE'") as $r) {
                $rules = (array) json_decode((string) $r['rules_json'], true);
                $rules['major_multiplier'] = (float) $config['major_multiplier'];
                $db->query('UPDATE fantasy_scoring_rules SET rules_json = ? WHERE id = ?', [Text::json($rules), (int) $r['id']]);
            }
        }
        // Zkoušená matice pozic: {POZICE|BASE|FALLBACK:POZICE: {UDÁLOST: body}} (jen v simulační DB, jako nová verze)
        if (isset($config['position_scoring'])) {
            $vid = (int) $db->insert('fantasy_position_scoring_versions', ['version' => 2, 'name' => 'Varianta simulace', 'status' => 'DRAFT', 'config_json' => (string) $db->fetch('SELECT config_json FROM fantasy_position_scoring_versions WHERE id = 1')['config_json']]);
            $db->query('INSERT INTO fantasy_position_scoring_rules (version_id, scope, position_id, event_code, points) SELECT ?, scope, position_id, event_code, points FROM fantasy_position_scoring_rules WHERE version_id = 1', [$vid]);
            foreach ($config['position_scoring'] as $key => $events) {
                [$scope, $code] = str_contains((string) $key, ':') ? explode(':', (string) $key) : ['POSITION', (string) $key];
                foreach ($events as $event => $points) {
                    $db->query('UPDATE fantasy_position_scoring_rules SET points = ? WHERE version_id = ? AND scope = ? AND position_id = ? AND event_code = ?', [(float) $points, $vid, $scope, Positions::IDS[$code], (string) $event]);
                }
            }
            $db->query("UPDATE fantasy_position_scoring_versions SET status = 'ACTIVE' WHERE id = ?", [$vid]);
        }
        $season = $this->f->seasons->create('SIM', 'Simulace', 2099, '2099-01-01', '2099-12-31', null);
        $sid = (int) $season['id'];
        $rules = array_replace_recursive((array) json_decode((string) $season['rules_json'], true), (array) ($config['rules'] ?? []));
        $update = ['status' => 'ACTIVE', 'rules_json' => Text::json($rules)];
        if (isset($config['starting_budget'])) {
            $update += ['starting_budget' => (int) $config['starting_budget'], 'newcomer_budget_min' => (int) $config['starting_budget'],
                'newcomer_budget_max' => (int) round($config['starting_budget'] * 1.15)];
        }
        $db->update('fantasy_seasons', $update, 'id = :wid', ['wid' => $sid]);
        $this->f->categories->categorizeSeason($sid, self::RANKING_AS_OF, '2099-01-01');

        $gameweeks = [];
        $start = new DateTimeImmutable(self::SEASON_START, new DateTimeZone('UTC'));
        foreach ($dataset->rounds() as $g => $round) {
            $date = $start->modify('+' . (7 * $g) . ' days')->format('Y-m-d');
            $tid = (int) $db->insert('pro_tournaments', ['external_code' => 'sim:' . ($g + 1), 'season' => 2099, 'name' => mb_substr($round['name'], 0, 160),
                'category' => $round['major'] ? 'MAJOR' : 'PLAYERS_CHAMPIONSHIP', 'format_type' => 'LEGS', 'start_date' => $date, 'end_date' => $date,
                'status' => 'SCHEDULED', 'source_id' => $this->sourceId, 'verification_status' => 'VERIFIED', 'fantasy_eligible' => 1,
                'first_match_at' => $date . ' 12:00:00', 'timezone' => 'Europe/London']);
            foreach ($round['entries'] as $key) {
                if (isset($this->players[$key])) {
                    $db->insert('pro_tournament_entries', ['tournament_id' => $tid, 'player_id' => $this->players[$key], 'status' => 'CONFIRMED', 'source_id' => $this->sourceId, 'verification_status' => 'VERIFIED']);
                }
            }
            $profile = $round['major'] && ($config['advanced_majors'] ?? true) ? 'ADVANCED' : 'BASIC';
            $gwId = (int) $db->insert('fantasy_gameweeks', ['season_id' => $sid, 'sequence' => $g + 1, 'name' => 'Kolo ' . ($g + 1), 'status' => 'DRAFT', 'scoring_profile' => $profile]);
            $db->insert('fantasy_gameweek_tournaments', ['gameweek_id' => $gwId, 'tournament_id' => $tid, 'is_major' => $round['major'] ? 1 : 0]);
            $gameweeks[] = ['id' => $gwId, 'sequence' => $g + 1, 'tournament_id' => $tid, 'date' => $date, 'major' => $round['major'], 'season_id' => $sid, 'profile' => $profile];
        }

        return ['season_id' => $sid, 'gameweeks' => $gameweeks, 'tactical' => ($rules['game_mode'] ?? '') === Positions::MODE];
    }

    // ───────────────────────── Kolo ─────────────────────────

    /** @return array<string, mixed> */
    private function playGameweek(array $gw, array $round, int $totalRounds): array
    {
        $f = $this->f;
        Clock::freeze((new DateTimeImmutable($gw['date'] . ' 08:00:00', new DateTimeZone('UTC')))->modify('-3 days')->format('Y-m-d H:i:s'));
        $readiness = $f->readiness()->check($gw['id']);
        $season = $f->seasons->find($gw['season_id']);
        $newcomerCapital = $f->seasons->newcomerCapital($season);
        if (!$readiness['ready']) {
            // Kolo, které server odmítne otevřít (např. Major jen pro TOP 32 → chybí kategorie): neodehraje se
            $this->count('round_not_ready');

            return ['id' => $gw['id'], 'sequence' => $gw['sequence'], 'major' => $gw['major'], 'profile' => $gw['profile'], 'played' => false,
                'not_ready_reasons' => $readiness['reasons'], 'entries' => count($round['entries']), 'matches' => count($round['matches']),
                'cheapest_team' => $readiness['cheapest_team'], 'budget' => $readiness['budget'], 'ready' => false, 'newcomer_capital' => $newcomerCapital,
                'acted' => 0, 'skipped' => 0, 'failed' => 0, 'rewards' => null, 'prices' => null];
        }
        $t0 = microtime(true);
        $f->gameweeks()->publish($gw['id']);
        $f->gameweeks()->open($gw['id']);
        $this->time('open', $t0);
        $tactical = $f->gameweeks()->find($gw['id'])['lineup_template'] === Positions::MODE;
        $market = $tactical ? $this->tacticalMarket($gw) : $this->market($gw);
        $acted = $skipped = $failed = 0;
        foreach ($this->managers as $k => $m) {
            if ($m['club_season'] === null) {
                if ($m['strategy']->joinsAt($totalRounds) > $gw['sequence']) {
                    continue;
                }
                $club = $f->clubs->create($m['user'], ['name' => sprintf('Sim Klub %04d', $m['user'] - 700_000), 'emblem' => 'bullseye'], 'CZE');
                $this->managers[$k]['club_season'] = $f->clubs->clubSeason((int) $club['id'], $gw['season_id']);
                $m = $this->managers[$k];
            }
            $t0 = microtime(true);
            $r = $tactical ? $this->actTactical($m, $gw, $market) : $this->act($m, $gw, $market);
            $this->time('manager_decision', $t0);
            $r === 'ok' ? $acted++ : ($r === 'skipped' ? $skipped++ : $failed++);
        }
        if ($this->beforeLock !== null) {
            ($this->beforeLock)($gw, $this->managers);
        }
        // Uzávěrka → výsledky → vyhodnocení
        $row = $this->db->fetch('SELECT deadline_at, ends_at FROM fantasy_gameweeks WHERE id = ?', [$gw['id']]);
        Clock::freeze((new DateTimeImmutable((string) $row['deadline_at'], new DateTimeZone('UTC')))->modify('+1 minute')->format('Y-m-d H:i:s'));
        $t0 = microtime(true);
        $f->gameweeks()->tick();
        $this->time('lock', $t0);
        $this->results($gw, $round);
        $this->db->query("UPDATE pro_tournaments SET status = 'COMPLETED' WHERE id = ?", [$gw['tournament_id']]);
        Clock::freeze((new DateTimeImmutable((string) $row['ends_at'], new DateTimeZone('UTC')))->modify('+1 minute')->format('Y-m-d H:i:s'));
        $t0 = microtime(true);
        $f->gameweeks()->tick();
        $f->gameweeks()->tick();
        $this->time('in_progress_verifying', $t0);
        $t0 = microtime(true);
        $settle = $f->gameweeks()->settle($gw['id']);
        $this->time('settle', $t0);

        return [
            'id' => $gw['id'], 'sequence' => $gw['sequence'], 'major' => $gw['major'], 'profile' => $gw['profile'], 'played' => true, 'not_ready_reasons' => [],
            'entries' => count($round['entries']), 'matches' => count($round['matches']),
            'cheapest_team' => $readiness['cheapest_team'], 'budget' => $readiness['budget'], 'ready' => $readiness['ready'], 'newcomer_capital' => $newcomerCapital,
            'acted' => $acted, 'skipped' => $skipped, 'failed' => $failed,
            'rewards' => $settle['rewards'], 'prices' => $settle['prices'],
        ];
    }

    /**
     * Veřejný trh kola: cena, kategorie, účast, forma (průměr bodů z posledních 3 odehraných kol)
     * a očekávání podle ceny (průměrná forma kategorie × cena / průměrná cena kategorie).
     *
     * @return array<int, array<string, mixed>>
     */
    private function market(array $gw): array
    {
        $rows = $this->db->fetchAll("SELECT player_id, category_code, price, entry_status FROM fantasy_gameweek_players WHERE gameweek_id = ?", [$gw['id']]);
        $form = [];
        foreach ($this->db->fetchAll(
            'SELECT player_id, AVG(normalized_points) f FROM (SELECT player_id, normalized_points, ROW_NUMBER() OVER (PARTITION BY player_id ORDER BY gameweek_id DESC) rn
             FROM fantasy_player_gameweek_points WHERE matches_played > 0) x WHERE rn <= 3 GROUP BY player_id'
        ) as $r) {
            $form[(int) $r['player_id']] = (float) $r['f'];
        }
        $catForm = $catPrice = [];
        foreach ($rows as $r) {
            $c = (string) $r['category_code'];
            $catPrice[$c][] = (int) $r['price'];
            if (isset($form[(int) $r['player_id']])) {
                $catForm[$c][] = $form[(int) $r['player_id']];
            }
        }
        $out = [];
        foreach ($rows as $r) {
            $c = (string) $r['category_code'];
            $p = (int) $r['player_id'];
            $avgPrice = array_sum($catPrice[$c]) / count($catPrice[$c]);
            $avgForm = isset($catForm[$c]) ? array_sum($catForm[$c]) / count($catForm[$c]) : 10.0;
            $out[$p] = ['player_id' => $p, 'category' => $c, 'price' => (int) $r['price'], 'entry' => (string) $r['entry_status'],
                'form' => $form[$p] ?? null, 'expected' => $avgForm * (int) $r['price'] / $avgPrice, 'mult' => $this->multipliers[$c] ?? 1.0];
        }

        return $out;
    }

    /** Hráči blokovaní rotací pro klub v kole (stejné pravidlo jako RotationEngine). @return array<int, true> */
    private function blocked(array $cs, array $gw): array
    {
        $rule = (array) json_decode((string) $this->db->fetch('SELECT rules_json FROM fantasy_gameweek_rules WHERE gameweek_id = ?', [$gw['id']])['rules_json'], true)['rotation'];
        $out = [];
        foreach ($this->db->fetchAll(
            "SELECT player_id, COUNT(*) c FROM fantasy_player_usage WHERE season_id = ? AND club_id = ? AND gameweek_sequence >= ? AND gameweek_sequence < ? AND status IN ('RESERVED', 'CONSUMED') GROUP BY player_id",
            [$gw['season_id'], (int) $cs['club_id'], $gw['sequence'] - (int) $rule['window'] + 1, $gw['sequence']]
        ) as $r) {
            if ((int) $r['c'] >= (int) $rule['max_uses']) {
                $out[(int) $r['player_id']] = true;
            }
        }

        return $out;
    }

    /** Rozhodnutí manažera a potvrzení přes TeamService (server ověří vše stejně jako z aplikace). */
    private function act(array $m, array $gw, array $market): string
    {
        /** @var ManagerStrategy $s */
        $s = $m['strategy'];
        $cs = $this->db->fetch('SELECT * FROM fantasy_club_seasons WHERE id = ?', [(int) $m['club_season']['id']]);
        $view = $this->f->teams->view($cs);
        if ($s->skips($view['players'] !== [])) {
            $this->count('skipped_rounds');

            return 'skipped';
        }
        $blocked = $this->blocked($cs, $gw);
        $budget = (int) $view['finance']['total_available_value']['amount'];
        $initial = (bool) $view['transfers']['initial_phase'];
        $free = (int) $view['transfers']['free_left'];
        $maxVol = $initial ? 99 : $s->maxVoluntary($free);
        $penalty = (float) $view['transfers']['penalty_per_transfer'] * $s->penaltyWeight();
        $current = [];
        foreach ($view['players'] as $p) {
            $current[(string) $p['slot']] = $p;
        }
        $team = $this->optimize($s, $market, $blocked, $current, $budget, $maxVol, $initial ? 99 : $free, $penalty);
        if ($team === null) {
            $this->count('no_valid_team');

            return 'failed';
        }
        $input = $this->input($s, $team, $current, $market, $gw);
        $plan = $this->f->teams->preview($cs, $input);
        if ($plan['errors'] !== []) {
            foreach ($plan['errors'] as $e) {
                $this->count('preview_error:' . $e['code']);
            }
            // Záloha: jen nutné výměny za nejlevnější dostupné hráče
            $team = $this->optimize(new ManagerStrategy(ManagerStrategy::CONSERVATIVE, new Rng(1)), array_map(static fn (array $p): array => ['form' => -$p['price'] / 1e6, 'expected' => 0.0, 'mult' => 1.0] + $p, $market), $blocked, $current, $budget, 0, 0, 0.0);
            if ($team === null) {
                return 'failed';
            }
            $input = $this->input($s, $team, $current, $market, $gw);
            if ($this->f->teams->preview($cs, $input)['errors'] !== []) {
                return 'failed';
            }
        }
        try {
            $this->f->teams->confirm($cs, $input, sprintf('sim-%d-%d-%s', (int) $cs['id'], $gw['id'], bin2hex(random_bytes(3))), (int) $cs['user_id']);
        } catch (FantasyException $e) {
            $this->count('confirm_error:' . $e->errorCode);

            return 'failed';
        }
        $this->chip($s, $cs, $gw, $team, $market);

        return 'ok';
    }

    /** Veřejný trh Tactical Five: ceny potvrzených hráčů a očekávané body na pozicích, jak je vidí manažer v aplikaci. @return array<string, mixed> */
    private function tacticalMarket(array $gw): array
    {
        $prices = [];
        foreach ($this->db->fetchAll("SELECT player_id, price FROM fantasy_gameweek_players WHERE gameweek_id = ? AND entry_status = 'CONFIRMED'", [$gw['id']]) as $r) {
            $prices[(int) $r['player_id']] = (int) $r['price'];
        }

        return ['prices' => $prices, 'matrix' => LineupOptimizer::matrix($this->db, $gw['id'], array_keys($prices))];
    }

    /** Rozhodnutí manažera Tactical Five: první tým do rozpočtu, pak nutné a výhodné výměny a rozmístění pozic. */
    private function actTactical(array $m, array $gw, array $market): string
    {
        /** @var ManagerStrategy $s */
        $s = $m['strategy'];
        $cs = $this->db->fetch('SELECT * FROM fantasy_club_seasons WHERE id = ?', [(int) $m['club_season']['id']]);
        $view = $this->f->teams->view($cs);
        if ($s->skips($view['players'] !== [])) {
            $this->count('skipped_rounds');

            return 'skipped';
        }
        $prices = $market['prices'];
        $value = [];
        foreach ($market['matrix']['values'] as $p => $row) {
            foreach ($row as $c => $v) {
                $value[$p][$c] = isset($prices[$p]) ? $s->positional($c, $v, $prices[$p] / 1e6) : 0.0;
            }
        }
        $matrix = ['values' => array_intersect_key($value, $prices)];
        if (!$view['complete']) {
            $team = LineupOptimizer::best($matrix, $prices, (int) $view['finance']['total_available_value']['amount']);
            if ($team === null) {
                $this->count('no_valid_team');

                return 'failed';
            }
            $input = ['transfers' => array_map(static fn (string $c, int $p): array => ['in' => $p, 'position' => $c], array_keys($team), $team)];
        } else {
            $input = $this->tacticalChanges($s, $view, $matrix, $prices);
        }
        try {
            $this->f->teams->confirm($cs, $input, sprintf('sim-%d-%d-%s', (int) $cs['id'], $gw['id'], bin2hex(random_bytes(3))), (int) $cs['user_id']);
        } catch (FantasyException $e) {
            $this->count('confirm_error:' . $e->errorCode);

            return 'failed';
        }
        if ($s->kind !== ManagerStrategy::PATIENT && $gw['major']) {
            foreach (['TRIPLE_CAPTAIN', 'ALL_IN'] as $chip) {
                try {
                    $this->f->teams->activateChip($cs, ['chip' => $chip], (int) $cs['user_id']);
                    $this->count('chip:' . $chip);
                    break;
                } catch (FantasyException) {
                }
            }
        }

        return 'ok';
    }

    /**
     * Přestupy: hráče, který nehraje, nahradí vždy; dál jen výměny (i dvojice), které se podle stylu vyplatí.
     *
     * @param array<string, mixed> $view
     * @param array{values: array<int, array<string, float>>} $matrix
     * @param array<int, int> $prices
     * @return array<string, mixed>
     */
    private function tacticalChanges(ManagerStrategy $s, array $view, array $matrix, array $prices): array
    {
        $cash = (int) $view['finance']['cash']['amount'];
        $pos = $sell = $must = [];
        foreach ($view['players'] as $p) {
            $pos[$p['position']] = (int) $p['player_id'];
            $sell[(int) $p['player_id']] = (int) $p['selling_price']['amount'];
            if ($p['mandatory_transfer'] !== null) {
                $must[$p['position']] = true;
            }
        }
        $v = static fn (int $p, string $c): float => $matrix['values'][$p][$c] ?? 0.0;
        $sorted = $prices;
        asort($sorted);
        $transfers = [];
        $swap = static function (string $c, int $in) use (&$pos, &$cash, &$transfers, $sell, $prices): void {
            $transfers[] = ['out' => $pos[$c], 'in' => $in];
            $cash += $sell[$pos[$c]] - $prices[$in];
            $pos[$c] = $in;
        };
        $left = count($must);
        foreach (array_keys($must) as $c) {
            $left--;
            $budget = $cash + $sell[$pos[$c]] - $left * 3_000_000;
            $best = null;
            foreach ($sorted as $id => $price) {
                if ($price <= $budget && !in_array($id, $pos, true) && ($best === null || $v($id, $c) > $v($best, $c))) {
                    $best = $id;
                }
            }
            if ($best !== null) {
                $swap($c, $best);
            }
        }
        $free = (int) $view['transfers']['free_left'];
        $max = $view['transfers']['initial_phase'] ? 5 : $s->maxVoluntary($free);
        $penalty = (float) $view['transfers']['penalty_per_transfer'] * $s->penaltyWeight();
        for ($done = 0; $done < $max;) {
            $bought = array_column($transfers, 'in');
            $open = array_values(array_filter(Positions::codes(), static fn (string $c): bool => !in_array($pos[$c], $bought, true)));
            $best = ['gain' => 1.0, 'moves' => []];
            $cost = static fn (int $n): float => max(0, $done + $n - $free) * $penalty - max(0, $done - $free) * $penalty;
            $top = [];
            foreach ($open as $c) {
                // Kandidáti: nejlepší na pozici v každém cenovém pásmu £3M
                $band = [];
                foreach ($sorted as $id => $price) {
                    if (!in_array($id, $pos, true)) {
                        $b = intdiv($price, 3_000_000);
                        if (!isset($band[$b]) || $v($id, $c) > $v($band[$b], $c)) {
                            $band[$b] = $id;
                        }
                    }
                }
                $top[$c] = $band;
                foreach ($band as $id) {
                    $gain = $v($id, $c) - $v($pos[$c], $c) - $cost(1);
                    if ($prices[$id] <= $cash + $sell[$pos[$c]] && $gain > $best['gain']) {
                        $best = ['gain' => $gain, 'moves' => [$c => $id]];
                    }
                }
            }
            if ($done + 2 <= $max) {
                foreach ($open as $i => $c) {
                    foreach (array_slice($open, $i + 1) as $d) {
                        $budget = $cash + $sell[$pos[$c]] + $sell[$pos[$d]];
                        foreach ($top[$c] as $x) {
                            foreach ($top[$d] as $y) {
                                $gain = $v($x, $c) + $v($y, $d) - $v($pos[$c], $c) - $v($pos[$d], $d) - $cost(2);
                                if ($x !== $y && $prices[$x] + $prices[$y] <= $budget && $gain > $best['gain']) {
                                    $best = ['gain' => $gain, 'moves' => [$c => $x, $d => $y]];
                                }
                            }
                        }
                    }
                }
            }
            if ($best['moves'] === []) {
                break;
            }
            $moves = $best['moves'];
            // Nejdřív výměna, která uvolní peníze
            uksort($moves, static fn (string $a, string $b): int => ($prices[$moves[$a]] - $sell[$pos[$a]]) <=> ($prices[$moves[$b]] - $sell[$pos[$b]]));
            foreach ($moves as $c => $in) {
                $swap($c, $in);
                $done++;
            }
        }
        $assign = LineupOptimizer::assign(['values' => array_map(static fn (int $p): array => $matrix['values'][$p] ?? array_fill_keys(Positions::codes(), 0.0), array_combine($pos, $pos))]);

        return ['transfers' => $transfers, 'positions' => $assign];
    }

    /**
     * Výběr sestavy (jeden hráč na kategorii) s rozpočtem a limitem dobrovolných přestupů – Paretova fronta
     * přes kategorie. Povinné výměny (hráč nehraje, rotace, změna kategorie) limit nečerpají.
     *
     * @param array<int, array<string, mixed>> $market
     * @param array<int, true> $blocked
     * @param array<string, array<string, mixed>> $current slot → hráč z view
     * @return array<string, int>|null slot → player_id
     */
    private function optimize(ManagerStrategy $s, array $market, array $blocked, array $current, int $budget, int $maxVol, int $free, float $penalty): ?array
    {
        $byCat = [];
        foreach ($market as $p) {
            if ($p['entry'] === 'CONFIRMED' && !isset($blocked[$p['player_id']])) {
                $byCat[$p['category']][] = $p + ['score' => $s->score($p)];
            }
        }
        $states = [['cost' => 0, 'score' => 0.0, 'vol' => 0, 'picks' => []]];
        foreach (array_keys($this->multipliers) as $cat) {
            $cur = $current[$cat] ?? null;
            $opts = $byCat[$cat] ?? [];
            usort($opts, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);
            $cheap = $opts;
            usort($cheap, static fn (array $a, array $b): int => $a['price'] <=> $b['price']);
            $cands = [];
            foreach (array_merge(array_slice($opts, 0, 10), array_slice($cheap, 0, 3)) as $o) {
                $cands[$o['player_id']] = ['player_id' => $o['player_id'], 'cost' => $o['price'], 'score' => $o['score'], 'change' => true];
            }
            $mandatory = $cur !== null && $cur['mandatory_transfer'] !== null;
            if ($cur !== null) {
                $pid = (int) $cur['player_id'];
                $plays = isset($market[$pid]) && $market[$pid]['entry'] === 'CONFIRMED' && !isset($blocked[$pid]);
                $cands[$pid] = ['player_id' => $pid, 'cost' => (int) $cur['selling_price']['amount'],
                    'score' => $plays ? $s->score($market[$pid]) : 0.0, 'change' => false];
            }
            if ($cands === []) {
                return null;
            }
            $next = [];
            foreach ($states as $st) {
                foreach ($cands as $c) {
                    $vol = $st['vol'] + ($c['change'] && $cur !== null && !$mandatory ? 1 : 0);
                    $cost = $st['cost'] + $c['cost'];
                    if ($vol > $maxVol || $cost > $budget) {
                        continue;
                    }
                    $score = $st['score'] + $c['score'] - ($c['change'] && $cur !== null && !$mandatory && $vol > $free ? $penalty : 0.0);
                    $next[] = ['cost' => $cost, 'score' => $score, 'vol' => $vol, 'picks' => $st['picks'] + [$cat => $c['player_id']]];
                }
            }
            $states = self::pareto($next);
            if ($states === []) {
                return null;
            }
        }
        usort($states, static fn (array $a, array $b): int => [$b['score'], $a['cost']] <=> [$a['score'], $b['cost']]);

        return $states[0]['picks'];
    }

    /**
     * Ponechá nedominované stavy: stav je zbytečný, když jiný stojí nejvýš stejně, má nejvýš stejně přestupů
     * a aspoň stejné ohodnocení. Řazení podle ceny zaručí, že všechny dřív zpracované jsou levnější. Nejvýš 300.
     *
     * @param list<array<string, mixed>> $states
     * @return list<array<string, mixed>>
     */
    private static function pareto(array $states): array
    {
        usort($states, static fn (array $a, array $b): int => [$a['cost'], $a['vol'], -$a['score']] <=> [$b['cost'], $b['vol'], -$b['score']]);
        $out = [];
        $best = [];
        foreach ($states as $s) {
            $dominated = false;
            foreach ($best as $vol => $score) {
                if ($vol <= $s['vol'] && $score >= $s['score']) {
                    $dominated = true;
                    break;
                }
            }
            if (!$dominated) {
                $out[] = $s;
                $best[$s['vol']] = max($best[$s['vol']] ?? -INF, $s['score']);
            }
        }
        if (count($out) > 300) {
            usort($out, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);
            $out = array_slice($out, 0, 300);
        }

        return $out;
    }

    /** @param array<string, int> $team @return array<string, mixed> */
    private function input(ManagerStrategy $s, array $team, array $current, array $market, array $gw): array
    {
        $transfers = [];
        foreach ($team as $cat => $pid) {
            $cur = isset($current[$cat]) ? (int) $current[$cat]['player_id'] : null;
            if ($cur !== $pid) {
                $transfers[] = $cur === null ? ['in' => $pid] : ['out' => $cur, 'in' => $pid];
            }
        }
        $ranked = array_values($team);
        usort($ranked, fn (int $a, int $b): int => (isset($market[$b]) ? $s->expected($market[$b]) : 0) <=> (isset($market[$a]) ? $s->expected($market[$a]) : 0));
        $input = ['transfers' => $transfers, 'captain' => $ranked[0], 'vice_captain' => $ranked[1] ?? null];
        if ($s->usesRoles()) {
            $roles = [];
            foreach ($this->f->teams->rolesFor($gw['profile']) as $i => $role) {
                if (isset($ranked[$i])) {
                    $roles[$ranked[$i]] = $role;
                }
            }
            $input['roles'] = $roles;
        }

        return $input;
    }

    /** @param array<string, int> $team */
    private function chip(ManagerStrategy $s, array $cs, array $gw, array $team, array $market): void
    {
        $available = array_column(array_filter($this->f->teams->chips($cs), static fn (array $c): bool => $c['available_now']), 'code');
        $underdog = $team['UNDERDOG'] ?? null;
        $forms = array_filter(array_map(static fn (array $p): ?float => $p['category'] === 'UNDERDOG' ? $p['form'] : null, $market), static fn (?float $f): bool => $f !== null);
        rsort($forms);
        $hot = $underdog !== null && ($market[$underdog]['form'] ?? null) !== null && $forms !== [] && $market[$underdog]['form'] >= ($forms[(int) floor(count($forms) / 4)] ?? INF);
        $code = $s->chip($available, $gw['major'], $hot, $gw['sequence']);
        if ($code === null) {
            return;
        }
        try {
            $this->f->teams->activateChip($cs, ['chip' => $code], (int) $cs['user_id']);
            $this->count('chip:' . $code);
        } catch (FantasyException $e) {
            $this->count('chip_error:' . $e->errorCode);
        }
    }

    /** Výsledky kola do simulační DB (ověřené, se statistikami podle zdroje – chybějící údaj zůstane null). */
    private function results(array $gw, array $round): void
    {
        $date = $gw['date'];
        foreach ($round['matches'] as $i => $m) {
            $a = $this->players[$m['a']] ?? null;
            $b = $m['b'] === null ? null : ($this->players[$m['b']] ?? null);
            if ($a === null) {
                continue;
            }
            $played = $m['type'] === 'PLAYED' || $m['type'] === 'RETIREMENT';
            $id = (int) $this->db->insert('pro_matches', [
                'tournament_id' => $gw['tournament_id'], 'match_key' => hash('sha256', 'sim|' . $gw['id'] . '|' . $i), 'round_code' => $m['round'],
                'player_a_id' => $a, 'player_b_id' => $b, 'status' => 'FINISHED', 'result_type' => $m['type'], 'format' => 'LEGS', 'best_of_legs' => $m['best_of'],
                'legs_a' => $played ? $m['legs_a'] : null, 'legs_b' => $played ? $m['legs_b'] : null, 'winner' => $m['winner'] === 'B' ? 'PLAYER_B' : 'PLAYER_A',
                'verification_status' => 'VERIFIED', 'verification_method' => 'CORROBORATED', 'revision' => 1, 'source_id' => $this->sourceId, 'finished_at' => $date . ' 20:00:00',
            ]);
            if (!$played) {
                continue;
            }
            foreach ([[$a, $m['legs_a'], $m['stats_a']], [$b, $m['legs_b'], $m['stats_b']]] as [$p, $legs, $s]) {
                if ($p === null || $s === null) {
                    continue;
                }
                $this->db->insert('pro_match_statistics', ['match_id' => $id, 'player_id' => $p, 'legs_won' => $legs, 'average' => $s['average'], 'maximums_180' => $s['180'],
                    'checkouts_100_169' => $s['ton'], 'checkouts_170' => $s['170'], 'nine_darters' => $s['nine'], 'source_id' => $this->sourceId, 'verification_status' => 'VERIFIED']);
            }
        }
    }

    /** Stav klubů po kole: body, hotovost, hodnota sestavy (podle nových cen). @return array<int, array<string, mixed>> */
    private function snapshot(array $gw): array
    {
        $points = [];
        foreach ($this->db->fetchAll('SELECT p.club_season_id, p.total_points, l.is_valid FROM fantasy_club_gameweek_points p JOIN fantasy_gameweek_lineups l ON l.id = p.lineup_id WHERE p.gameweek_id = ?', [$gw['id']]) as $r) {
            $points[(int) $r['club_season_id']] = ['points' => (float) $r['total_points'], 'valid' => (bool) $r['is_valid']];
        }
        $out = [];
        foreach ($this->managers as $m) {
            if ($m['club_season'] === null) {
                continue;
            }
            $csId = (int) $m['club_season']['id'];
            $view = $this->f->teams->view($this->db->fetch('SELECT * FROM fantasy_club_seasons WHERE id = ?', [$csId]));
            $out[$csId] = [
                'points' => $points[$csId]['points'] ?? null, 'valid' => $points[$csId]['valid'] ?? false,
                'cash' => (int) $view['finance']['cash']['amount'], 'market' => (int) $view['finance']['squad_market_value']['amount'],
                'available' => (int) $view['finance']['total_available_value']['amount'],
            ];
        }

        return $out;
    }
}
