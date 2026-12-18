<?php

declare(strict_types=1);

namespace App\Fantasy\Admin;

use App\Fantasy\Fantasy;
use App\Fantasy\Support\FantasyException;
use App\Fantasy\Support\Text;
use App\Fantasy\Tactical\PlayerIntelligence;
use App\Fantasy\Tactical\Positions;
use App\Fantasy\Tactical\PositionScoring;
use App\Fantasy\Tactical\SkillEngine;

/**
 * Administrace Tactical Five: pozice, verze matice bodů, dovednosti hráčů, doporučení a vyvážení hry.
 * Aktivovaná verze matice je neměnná a kolo si ji při otevření uloží do svých pravidel; každý zásah jde do auditu.
 */
final class TacticalAdmin
{
    /** Barva pozice smí být jen #RRGGBB; ikony, které umí aplikace. */
    public const ICONS = ['crown', 'bolt', 'target', 'scope', 'swords'];

    public function __construct(private readonly Fantasy $f)
    {
    }

    // ───────────────────────── Pozice ─────────────────────────

    /** @return array<string, mixed> */
    public function positions(): array
    {
        return ['positions' => Positions::catalog($this->f->db), 'scoring' => PositionScoring::current($this->f->db, $this->nextSequence())->payload()];
    }

    /** @param array<string, string> $v */
    public function updatePosition(int $adminId, string $code, array $v, string $reason): void
    {
        $this->reason($reason);
        $old = $this->f->db->fetch('SELECT name, short_code, icon, color, tagline, description FROM fantasy_positions WHERE code = ?', [$code]) ?? throw FantasyException::notFound('Pozice neexistuje.');
        $new = [];
        foreach (['name' => 40, 'short_code' => 4, 'icon' => 40, 'color' => 7, 'tagline' => 120, 'description' => 255] as $k => $max) {
            $new[$k] = trim((string) ($v[$k] ?? ''));
            if ($new[$k] === '' || mb_strlen($new[$k]) > $max) {
                throw FantasyException::invalid('INVALID_POSITION', "Pole „{$k}“ je povinné, nejvýš {$max} znaků.");
            }
        }
        if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $new['color'])) {
            throw FantasyException::invalid('INVALID_COLOR', 'Barva musí být ve tvaru #RRGGBB.');
        }
        if (!in_array($new['icon'], self::ICONS, true)) {
            throw FantasyException::invalid('INVALID_ICON', 'Tuto ikonu aplikace neumí zobrazit.');
        }
        $this->f->db->query('UPDATE fantasy_positions SET name = ?, short_code = ?, icon = ?, color = ?, tagline = ?, description = ? WHERE code = ?', [...array_values($new), $code]);
        $this->f->audit->record('ADMIN', $adminId, 'position.update', 'position', Positions::IDS[$code], $old, $new, $reason);
    }

    // ───────────────────────── Matice bodů ─────────────────────────

    /** @return array<string, mixed> */
    public function scoring(int $simulate = 0): array
    {
        $versions = [];
        foreach ($this->f->db->fetchAll(
            'SELECT v.*, (SELECT COUNT(DISTINCT m.gameweek_id) FROM fantasy_player_match_position_points m WHERE m.scoring_version_id = v.id) gameweeks FROM fantasy_position_scoring_versions v ORDER BY v.version DESC'
        ) as $v) {
            $versions[] = $v + ['matrix' => PositionScoring::version($this->f->db, (int) $v['id'])->snapshot];
        }
        // Historie změn: rozdíly proti předchozí verzi
        foreach ($versions as $i => $v) {
            $versions[$i]['changes'] = isset($versions[$i + 1]) ? self::diff($versions[$i + 1]['matrix'], $v['matrix']) : [];
        }

        return ['versions' => $versions, 'events' => PositionScoring::EVENTS, 'next_sequence' => $this->nextSequence(), 'simulation' => $simulate > 0 ? $this->simulate($simulate) : null];
    }

    /**
     * Nová verze jako DRAFT: kopie výchozí verze s upravenými body.
     *
     * @param array<string, mixed> $matrix [base][UDÁLOST], [positions][POZICE][UDÁLOST], [fallback][POZICE][UDÁLOST]; vynechané hodnoty zůstávají
     */
    public function createVersion(int $adminId, int $fromId, string $name, array $matrix, ?int $effectiveFrom, string $notes): int
    {
        $source = PositionScoring::version($this->f->db, $fromId)->snapshot;
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 80) {
            throw FantasyException::invalid('INVALID_NAME', 'Název verze je povinný, nejvýš 80 znaků.');
        }
        if ($effectiveFrom !== null && ($effectiveFrom < 1 || $effectiveFrom > 65000)) {
            throw FantasyException::invalid('INVALID_SEQUENCE', 'Platnost od kola musí být kladné číslo.');
        }
        $value = static function (mixed $new, float $old, string $where): float {
            if ($new === null || $new === '') {
                return $old;
            }
            $new = str_replace(',', '.', is_scalar($new) ? (string) $new : 'x');
            if (!is_numeric($new) || abs((float) $new) > 100) {
                throw FantasyException::invalid('INVALID_POINTS', $where . ': body musí být číslo od −100 do 100.');
            }

            return round((float) $new, 2);
        };
        $rows = [];
        foreach (PositionScoring::EVENTS as $e) {
            $rows[] = ['BASE', 0, $e, $value($matrix['base'][$e] ?? null, (float) $source['base'][$e], "Základ, $e")];
            foreach (Positions::IDS as $code => $id) {
                $rows[] = ['POSITION', $id, $e, $value($matrix['positions'][$code][$e] ?? null, (float) $source['positions'][$code][$e], "$code, $e")];
                if (isset($source['fallback'][$code])) {
                    $rows[] = ['FALLBACK', $id, $e, $value($matrix['fallback'][$code][$e] ?? null, (float) $source['fallback'][$code][$e], "Náhradní $code, $e")];
                }
            }
        }
        $config = array_diff_key($source, array_flip(['version_id', 'version', 'name', 'base', 'positions', 'fallback']));

        return $this->f->db->transaction(function () use ($adminId, $name, $effectiveFrom, $notes, $rows, $config, $fromId): int {
            $version = (int) $this->f->db->fetch('SELECT MAX(version) + 1 v FROM fantasy_position_scoring_versions FOR UPDATE')['v'];
            $id = $this->f->db->insert('fantasy_position_scoring_versions', ['version' => $version, 'name' => $name, 'status' => 'DRAFT', 'config_json' => Text::json($config),
                'notes' => mb_substr(trim($notes), 0, 500) ?: null, 'effective_from_sequence' => $effectiveFrom, 'created_by_user_id' => $adminId]);
            foreach ($rows as [$scope, $position, $event, $points]) {
                $this->f->db->insert('fantasy_position_scoring_rules', ['version_id' => $id, 'scope' => $scope, 'position_id' => $position, 'event_code' => $event, 'points' => $points]);
            }
            $this->f->audit->record('ADMIN', $adminId, 'position_scoring.create', 'position_scoring', $id, ['from_version_id' => $fromId],
                ['version' => $version, 'effective_from_sequence' => $effectiveFrom, 'changes' => self::diff(PositionScoring::version($this->f->db, $fromId)->snapshot, PositionScoring::version($this->f->db, $id)->snapshot)], $notes);

            return $id;
        });
    }

    /** Aktivace konceptu. Platí pro kola otevřená od teď, případně až od zvoleného pořadí; do té doby platí dosavadní verze. */
    public function activateVersion(int $adminId, int $id, string $reason): void
    {
        $this->reason($reason);
        $this->f->db->transaction(function () use ($adminId, $id, $reason): void {
            $v = $this->f->db->fetch('SELECT * FROM fantasy_position_scoring_versions WHERE id = ? FOR UPDATE', [$id]) ?? throw FantasyException::notFound('Verze neexistuje.');
            if ($v['status'] !== 'DRAFT') {
                throw FantasyException::conflict('NOT_DRAFT', 'Aktivovat jde jen koncept.');
            }
            $before = PositionScoring::current($this->f->db, $this->nextSequence())->snapshot['version'];
            $from = $v['effective_from_sequence'] === null ? null : (int) $v['effective_from_sequence'];
            if ($from === null || $from <= $this->nextSequence()) {
                $this->f->db->query("UPDATE fantasy_position_scoring_versions SET status = 'RETIRED' WHERE status = 'ACTIVE'");
            } else {
                // Naplánované verze se stejnou nebo pozdější platností nahradí tahle
                $this->f->db->query("UPDATE fantasy_position_scoring_versions SET status = 'RETIRED' WHERE status = 'ACTIVE' AND effective_from_sequence >= ?", [$from]);
            }
            $this->f->db->query("UPDATE fantasy_position_scoring_versions SET status = 'ACTIVE', activated_by_user_id = ?, activated_at = UTC_TIMESTAMP() WHERE id = ?", [$adminId, $id]);
            $this->f->audit->record('ADMIN', $adminId, 'position_scoring.activate', 'position_scoring', $id, ['active_version' => $before], ['active_version' => (int) $v['version'], 'effective_from_sequence' => $from], $reason);
        });
    }

    public function deleteDraft(int $adminId, int $id): void
    {
        $this->f->db->transaction(function () use ($adminId, $id): void {
            $v = $this->f->db->fetch('SELECT version, status FROM fantasy_position_scoring_versions WHERE id = ? FOR UPDATE', [$id]) ?? throw FantasyException::notFound('Verze neexistuje.');
            if ($v['status'] !== 'DRAFT') {
                throw FantasyException::conflict('NOT_DRAFT', 'Smazat jde jen koncept; použité verze zůstávají kvůli dohledatelnosti.');
            }
            $this->f->db->query('DELETE FROM fantasy_position_scoring_rules WHERE version_id = ?', [$id]);
            $this->f->db->query('DELETE FROM fantasy_position_scoring_versions WHERE id = ?', [$id]);
            $this->f->audit->record('ADMIN', $adminId, 'position_scoring.delete_draft', 'position_scoring', $id, ['version' => (int) $v['version']], null, null);
        });
    }

    /**
     * Historická simulace: posledních 10 uzavřených kol sezóny přepočtených jinou maticí. Jen výpočet, nic neukládá.
     * Počty událostí se berou z řádku Sniper, který boduje každou událost; tituly a normalizace tak sedí přesně.
     *
     * @return array<string, mixed>
     */
    public function simulate(int $versionId): array
    {
        $new = PositionScoring::version($this->f->db, $versionId);
        $season = $this->season();
        $gws = $season === 0 ? [] : $this->f->db->fetchAll(
            "SELECT g.id, r.rules_json FROM fantasy_gameweeks g JOIN fantasy_gameweek_rules r ON r.gameweek_id = g.id WHERE g.season_id = ? AND g.status = 'COMPLETED' AND g.lineup_template = ? ORDER BY g.sequence DESC LIMIT 10", [$season, Positions::MODE]
        );
        $sum = array_fill_keys(Positions::codes(), ['now' => 0.0, 'new' => 0.0, 'n' => 0]);
        $teams = ['now' => 0.0, 'new' => 0.0, 'n' => 0];
        foreach ($gws as $g) {
            $old = new PositionScoring((array) (((array) json_decode((string) $g['rules_json'], true))['position_scoring'] ?? []));
            $points = [];
            foreach ($this->f->db->fetchAll('SELECT player_id, events_json, is_fallback FROM fantasy_player_gameweek_position_points WHERE gameweek_id = ? AND position_id = ?', [$g['id'], Positions::IDS['SNIPER']]) as $r) {
                $sniper = (int) $r['is_fallback'] === 1 ? $old->snapshot['fallback']['SNIPER'] : $old->snapshot['positions']['SNIPER'];
                foreach ((array) json_decode((string) $r['events_json'], true) as $event => $p) {
                    $qty = ($sniper[$event] ?? 0.0) == 0.0 ? 0.0 : (float) $p / $sniper[$event];
                    foreach (Positions::codes() as $c) {
                        $points[(int) $r['player_id']][$c] = ($points[(int) $r['player_id']][$c] ?? 0.0) + $qty * $new->snapshot['positions'][$c][$event];
                    }
                }
            }
            $line = [];
            foreach ($this->f->db->fetchAll(
                "SELECT l.id, lp.player_id, lp.position_id, JSON_VALUE(lp.breakdown_json, '$.position_points') p, JSON_VALUE(lp.breakdown_json, '$.fallback') fb FROM fantasy_gameweek_lineup_players lp JOIN fantasy_gameweek_lineups l ON l.id = lp.lineup_id WHERE l.gameweek_id = ? AND l.is_valid = 1 AND l.status <> 'VOID'", [$g['id']]
            ) as $r) {
                $c = (string) Positions::code($r['position_id']);
                $now = (float) $r['p'];
                // Kolo s náhradním profilem se simuluje jen u pozic s vlastní statistikou
                $then = in_array($r['fb'], ['1', 'true'], true) ? $now : ($points[(int) $r['player_id']][$c] ?? 0.0);
                $sum[$c]['now'] += $now;
                $sum[$c]['new'] += $then;
                $sum[$c]['n']++;
                $line[(int) $r['id']] = true;
                $teams['now'] += $now;
                $teams['new'] += $then;
            }
            $teams['n'] += count($line);
        }
        $avg = static fn (array $v): array => ['now' => $v['n'] ? round($v['now'] / $v['n'], 2) : null, 'new' => $v['n'] ? round($v['new'] / $v['n'], 2) : null];

        return ['version' => (int) $new->snapshot['version'], 'gameweeks' => count($gws), 'lineups' => $teams['n'], 'positions' => array_map($avg, $sum), 'team' => $avg($teams)];
    }

    // ───────────────────────── Dovednosti ─────────────────────────

    /** @return array<string, mixed> */
    public function skills(string $query, int $playerId = 0): array
    {
        $db = $this->f->db;
        $like = '%' . addcslashes(trim($query), '%_\\') . '%';
        $total = $db->fetch("SELECT COUNT(*) n, SUM(s.data_status = 'OK') ok, SUM(s.ovr IS NULL) none, MAX(s.computed_at) at FROM fantasy_player_skills s JOIN pro_players p ON p.id = s.player_id AND p.status = 'ACTIVE'");
        $cov = $db->fetch(
            "SELECT COUNT(*) n, AVG(s.average IS NOT NULL) avg_, AVG(s.maximums_180 IS NOT NULL) m180, AVG(s.checkouts_100_169 IS NOT NULL) co FROM pro_matches m JOIN pro_match_statistics s ON s.match_id = m.id WHERE m.status = 'FINISHED' AND m.verification_status = 'VERIFIED'"
        );

        return [
            'query' => $query, 'weights' => SkillEngine::WEIGHTS, 'ovr_weights' => SkillEngine::OVR, 'min_matches' => SkillEngine::MIN_MATCHES, 'algorithm' => SkillEngine::VERSION,
            'totals' => ['players' => (int) $total['n'], 'complete' => (int) $total['ok'], 'unrated' => (int) $total['none'], 'computed_at' => $total['at']],
            'coverage' => ['rows' => (int) $cov['n'], 'average' => (float) $cov['avg_'], 'maximums' => (float) $cov['m180'], 'checkouts' => (float) $cov['co']],
            'players' => $db->fetchAll('SELECT s.*, p.display_name FROM fantasy_player_skills s JOIN pro_players p ON p.id = s.player_id WHERE p.display_name LIKE ? ORDER BY s.ovr IS NULL, s.ovr DESC, p.display_name LIMIT 100', [$like]),
            'player' => $playerId === 0 ? null : [
                'row' => $db->fetch('SELECT s.*, p.display_name FROM fantasy_player_skills s JOIN pro_players p ON p.id = s.player_id WHERE s.player_id = ?', [$playerId]),
                'history' => $db->fetchAll('SELECT * FROM fantasy_player_skill_history WHERE player_id = ? ORDER BY as_of DESC LIMIT 30', [$playerId]),
            ],
        ];
    }

    /** Ruční přepočet dovedností, vhodnosti a očekávaných bodů. Do bodů ani cen už odehraných kol nezasahuje. @return array{players: int, rated: int} */
    public function recalculate(int $adminId, string $reason): array
    {
        $this->reason($reason);
        $season = $this->season();
        if ($season === 0) {
            throw FantasyException::conflict('NO_SEASON', 'Není založená žádná sezóna.');
        }
        $gw = $this->f->db->fetch("SELECT g.id, r.rules_json FROM fantasy_gameweeks g JOIN fantasy_gameweek_rules r ON r.gameweek_id = g.id WHERE g.season_id = ? AND g.status = 'OPEN' AND g.lineup_template = ? ORDER BY g.sequence LIMIT 1", [$season, Positions::MODE]);
        $r = (new PlayerIntelligence($this->f->db))->update($season, $gw === null ? null : (int) $gw['id'], $gw === null ? [] : (array) json_decode((string) $gw['rules_json'], true));
        $this->f->audit->record('ADMIN', $adminId, 'player_intelligence.recalculate', 'season', $season, null, $r, $reason);

        return $r;
    }

    // ───────────────────────── Doporučení ─────────────────────────

    /** Nejvhodnější hráči na pozice a přesnost očekávaných bodů proti skutečnosti. @return array<string, mixed> */
    public function intelligence(): array
    {
        $db = $this->f->db;
        $season = $this->season();
        $gw = (int) ($db->fetch('SELECT MAX(x.gameweek_id) g FROM fantasy_player_expected_points x JOIN fantasy_gameweeks g ON g.id = x.gameweek_id WHERE g.season_id = ?', [$season])['g'] ?? 0);
        $top = $accuracy = [];
        foreach (Positions::IDS as $code => $id) {
            $top[$code] = $db->fetchAll(
                'SELECT f.player_id, p.display_name, f.fit, f.is_best, x.expected_points, x.is_reliable, v.value_score, pp.price FROM fantasy_player_position_fit f JOIN pro_players p ON p.id = f.player_id
                 LEFT JOIN fantasy_player_prices pp ON pp.season_id = f.season_id AND pp.player_id = f.player_id LEFT JOIN fantasy_player_expected_points x ON x.gameweek_id = ? AND x.player_id = f.player_id AND x.position_id = f.position_id
                 LEFT JOIN fantasy_player_value_scores v ON v.gameweek_id = ? AND v.player_id = f.player_id AND v.position_id = f.position_id WHERE f.season_id = ? AND f.position_id = ? AND f.fit IS NOT NULL ORDER BY f.fit DESC, x.expected_points DESC LIMIT 10', [$gw, $gw, $season, $id]
            );
        }
        foreach ($db->fetchAll(
            "SELECT x.position_id, COUNT(*) n, AVG(x.expected_points) e, AVG(r.points) a, AVG(ABS(x.expected_points - r.points)) mae, AVG(x.expected_points * r.points) er, AVG(x.expected_points * x.expected_points) ee, AVG(r.points * r.points) rr
             FROM fantasy_player_expected_points x JOIN fantasy_player_gameweek_position_points r ON r.gameweek_id = x.gameweek_id AND r.player_id = x.player_id AND r.position_id = x.position_id
             JOIN fantasy_gameweeks g ON g.id = x.gameweek_id AND g.status = 'COMPLETED' WHERE g.season_id = ? AND x.is_reliable = 1 GROUP BY x.position_id ORDER BY x.position_id", [$season]
        ) as $r) {
            $sd = sqrt(max(0.0, ((float) $r['ee'] - (float) $r['e'] ** 2) * ((float) $r['rr'] - (float) $r['a'] ** 2)));
            $accuracy[(string) Positions::code($r['position_id'])] = ['samples' => (int) $r['n'], 'expected' => (float) $r['e'], 'actual' => (float) $r['a'], 'error' => (float) $r['mae'],
                'correlation' => $sd > 0.0001 ? ((float) $r['er'] - (float) $r['e'] * (float) $r['a']) / $sd : null];
        }

        return ['top' => $top, 'accuracy' => $accuracy, 'weights' => PlayerIntelligence::FIT_WEIGHTS, 'gameweek_id' => $gw];
    }

    // ───────────────────────── Vyvážení ─────────────────────────

    /** @return array<string, mixed> */
    public function balance(): array
    {
        $db = $this->f->db;
        $season = $this->season();
        $from = "FROM fantasy_gameweek_lineup_players lp JOIN fantasy_gameweek_lineups l ON l.id = lp.lineup_id AND l.is_valid = 1 AND l.status <> 'VOID' JOIN fantasy_gameweeks g ON g.id = l.gameweek_id AND g.season_id = ? AND g.competition = 'MAIN' WHERE lp.position_id IS NOT NULL";
        $positions = [];
        $cost = $points = 0.0;
        foreach ($db->fetchAll("SELECT lp.position_id, COUNT(*) n, AVG(lp.points) points, AVG(lp.base_points) base, AVG(lp.specialization_points) spec, AVG(lp.price_at_lock) price $from GROUP BY lp.position_id ORDER BY lp.position_id", [$season]) as $r) {
            $positions[(string) Positions::code($r['position_id'])] = array_map('floatval', $r);
            $cost += (float) $r['price'];
            $points += (float) $r['points'];
        }
        foreach ($positions as $c => $p) {
            $positions[$c] += ['cost_share' => $cost > 0 ? 100 * $p['price'] / $cost : 0.0, 'points_share' => $points > 0 ? 100 * $p['points'] / $points : 0.0];
        }
        $popular = [];
        foreach (Positions::IDS as $code => $id) {
            $popular[$code] = $db->fetchAll("SELECT p.display_name, COUNT(*) n, AVG(lp.points) points FROM fantasy_gameweek_lineup_players lp JOIN fantasy_gameweek_lineups l ON l.id = lp.lineup_id AND l.is_valid = 1 AND l.status <> 'VOID' JOIN fantasy_gameweeks g ON g.id = l.gameweek_id AND g.season_id = ?
                JOIN pro_players p ON p.id = lp.player_id WHERE lp.position_id = ? GROUP BY lp.player_id, p.display_name ORDER BY n DESC LIMIT 5", [$season, $id]);
        }
        $lineups = $db->fetchAll(
            "SELECT names, COUNT(*) n, AVG(points) points FROM (SELECT l.id, GROUP_CONCAT(p.display_name ORDER BY lp.position_id SEPARATOR ' · ') names, SUM(lp.points) points FROM fantasy_gameweek_lineup_players lp
                JOIN fantasy_gameweek_lineups l ON l.id = lp.lineup_id AND l.is_valid = 1 AND l.status <> 'VOID' JOIN fantasy_gameweeks g ON g.id = l.gameweek_id AND g.season_id = ? JOIN pro_players p ON p.id = lp.player_id WHERE lp.position_id IS NOT NULL GROUP BY l.id) x
             GROUP BY names ORDER BY n DESC, points DESC LIMIT 10", [$season]
        );
        // Dominantní strategie: kam tým dal nejdražšího hráče
        $strategies = array_map(static fn (array $r): array => ['position' => (string) Positions::code($r['position_id']), 'lineups' => (int) $r['n'], 'points' => (float) $r['points']], $db->fetchAll(
            "SELECT lp.position_id, COUNT(*) n, AVG(t.points) points FROM (SELECT l.id, MAX(lp.price_at_lock) top, SUM(lp.points) points FROM fantasy_gameweek_lineup_players lp JOIN fantasy_gameweek_lineups l ON l.id = lp.lineup_id AND l.is_valid = 1 AND l.status <> 'VOID'
                JOIN fantasy_gameweeks g ON g.id = l.gameweek_id AND g.season_id = ? WHERE lp.position_id IS NOT NULL GROUP BY l.id) t JOIN fantasy_gameweek_lineup_players lp ON lp.lineup_id = t.id AND lp.price_at_lock = t.top GROUP BY lp.position_id ORDER BY n DESC", [$season]
        ));
        $price = $db->fetch("SELECT AVG(p.price) now, AVG(h.new_price) start, COUNT(*) n FROM fantasy_player_prices p JOIN fantasy_player_price_history h ON h.season_id = p.season_id AND h.player_id = p.player_id AND h.kind = 'INITIAL' WHERE p.season_id = ?", [$season]);

        return ['positions' => $positions, 'popular' => $popular, 'lineups' => $lineups, 'strategies' => $strategies,
            'inflation' => (float) $price['start'] > 0 ? 100 * ((float) $price['now'] / (float) $price['start'] - 1) : null, 'average_price' => (int) round((float) $price['now']), 'availability' => $this->availability($season)];
    }

    /** Kolik potvrzených hráčů mají poslední kola a za kolik jde složit nejlevnější tým. @return list<array<string, mixed>> */
    private function availability(int $season): array
    {
        $out = [];
        $budget = (int) ($this->f->db->fetch('SELECT starting_budget b FROM fantasy_seasons WHERE id = ?', [$season])['b'] ?? 0);
        foreach ($this->f->db->fetchAll("SELECT id, sequence, name FROM fantasy_gameweeks WHERE season_id = ? AND lineup_template = ? ORDER BY sequence DESC LIMIT 8", [$season, Positions::MODE]) as $g) {
            $prices = array_map('intval', array_column($this->f->db->fetchAll("SELECT price FROM fantasy_gameweek_players WHERE gameweek_id = ? AND entry_status = 'CONFIRMED' ORDER BY price", [$g['id']]), 'price'));
            $cheapest = count($prices) >= 5 ? array_sum(array_slice($prices, 0, 5)) : null;
            $out[] = ['sequence' => (int) $g['sequence'], 'name' => (string) $g['name'], 'players' => count($prices), 'cheapest' => $cheapest, 'dearest' => $cheapest === null ? null : array_sum(array_slice($prices, -5)),
                'ok' => $cheapest !== null && $cheapest <= $budget];
        }

        return $out;
    }

    // ───────────────────────── Pomocné ─────────────────────────

    private function season(): int
    {
        return (int) (($this->f->seasons->current() ?? $this->f->db->fetch("SELECT id FROM fantasy_seasons WHERE status <> 'ARCHIVED' ORDER BY FIELD(status, 'UPCOMING', 'DRAFT', 'FINISHED'), id DESC LIMIT 1"))['id'] ?? 0);
    }

    /** Pořadí prvního kola, které se teprve otevře. */
    private function nextSequence(): int
    {
        return (int) ($this->f->db->fetch("SELECT MIN(sequence) s FROM fantasy_gameweeks WHERE season_id = ? AND competition = 'MAIN' AND status IN ('DRAFT', 'UPCOMING')", [$this->season()])['s'] ?? 0);
    }

    /** @return array<string, array{from: float, to: float}> */
    private static function diff(array $old, array $new): array
    {
        $flat = static function (array $m): array {
            $out = [];
            foreach ($m['base'] as $e => $v) {
                $out['BASE · ' . $e] = (float) $v;
            }
            foreach (['positions' => '', 'fallback' => ' (náhradní)'] as $k => $suffix) {
                foreach ($m[$k] as $c => $row) {
                    foreach ($row as $e => $v) {
                        $out[$c . $suffix . ' · ' . $e] = (float) $v;
                    }
                }
            }

            return $out;
        };
        $a = $flat($old);
        $out = [];
        foreach ($flat($new) as $k => $v) {
            if (($a[$k] ?? 0.0) !== $v) {
                $out[$k] = ['from' => $a[$k] ?? 0.0, 'to' => $v];
            }
        }

        return $out;
    }

    private function reason(string $reason): void
    {
        if (mb_strlen(trim($reason)) < 5) {
            throw FantasyException::invalid('REASON_REQUIRED', 'Uveď důvod zásahu (aspoň 5 znaků) – zapíše se do auditu.');
        }
    }
}
