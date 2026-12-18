<?php

declare(strict_types=1);

namespace App\Fantasy\Scoring;

use App\Core\Database;
use App\Fantasy\Support\Clock;
use App\Fantasy\Support\Text;
use App\Fantasy\Tactical\Positions;
use App\Fantasy\Tactical\PositionScoring;
use App\Fantasy\Team\RotationEngine;

/**
 * Fantasy Scoring Engine – deterministický backend (GPT body nikdy nepřiděluje).
 *
 * 1. Bodové události ze zápasů kola (unikátní event_key = kolo|zápas|revize|hráč|typ → nic se nezdvojí;
 *    oprava výsledku = nová revize, staré události superseded).
 * 2. Jednotné datové pokrytí: statistika, která chybí u kteréhokoli odehraného zápasu kola, se v kole
 *    nepočítá nikomu (NULL ≠ 0, žádná výhoda hráčům s bohatším zdrojem).
 * 3. Normalizace délky zápasu (body za legy a počítané statistiky přepočtené na best of 11, mez 0,5–1,5).
 * 4. Sestavy ze snapshotu uzávěrky: role → kategorie → kapitán (vicekapitán, když kapitán nenastoupil)
 *    → karta → násobič turnaje → součet → mise → penalizace za přestupy. Zaokrouhlení na 2 místa (HALF_UP).
 * 5. TACTICAL FIVE (šablona kola TACTICAL_FIVE): místo rolí, kategorií a násobiče kapitána rozhoduje matice pozic ze
 *    snímku kola. Body za všech pět pozic se počítají jednou pro zápas, sestava dostane hodnotu své uzamčené pozice.
 *    Obě větve se nikdy nesčítají; odehraná kola CLASSIC se dál počítají postaru.
 */
final class ScoringEngine
{
    public function __construct(private readonly Database $db, private readonly RotationEngine $rotation)
    {
    }

    /** @return array<string, mixed> pravidla bodování zafixovaná v kole */
    public function scoringRules(int $gameweekId): array
    {
        $r = $this->db->fetch(
            'SELECT r.scoring_rule_id, r.rules_json, s.rules_json scoring_json, s.profile FROM fantasy_gameweek_rules r JOIN fantasy_scoring_rules s ON s.id = r.scoring_rule_id WHERE r.gameweek_id = ?',
            [$gameweekId]
        ) ?? throw new \RuntimeException('Kolo ' . $gameweekId . ' nemá zafixovaná pravidla bodování.');

        $snapshot = (array) json_decode((string) $r['rules_json'], true);
        if (Positions::active($snapshot)) {
            $tactical = new PositionScoring((array) $snapshot['position_scoring']);

            return ['id' => (int) $r['scoring_rule_id'], 'profile' => (string) $r['profile'], 'tactical' => $tactical] + $tactical->engineRules();
        }

        return ['id' => (int) $r['scoring_rule_id'], 'profile' => (string) $r['profile'], 'tactical' => null] + (array) json_decode((string) $r['scoring_json'], true);
    }

    /**
     * Přepočet bodů hráčů z výsledků kola (idempotentní).
     *
     * @return array{matches: int, players: int, events: int, disabled: list<string>, verified: bool}
     */
    public function scorePlayers(int $gameweekId): array
    {
        $rules = $this->scoringRules($gameweekId);
        $matches = $this->db->fetchAll(
            "SELECT m.* FROM pro_matches m JOIN fantasy_gameweek_tournaments gt ON gt.tournament_id = m.tournament_id
             WHERE gt.gameweek_id = ? AND m.status = 'FINISHED' AND m.verification_status IN ('PROVISIONAL', 'VERIFIED') ORDER BY m.id",
            [$gameweekId]
        );
        $stats = [];
        foreach ($matches === [] ? [] : $this->db->fetchAll(
            'SELECT * FROM pro_match_statistics WHERE match_id IN (' . implode(',', array_map(static fn (array $m): int => (int) $m['id'], $matches)) . ')'
        ) as $s) {
            $stats[(int) $s['match_id']][(int) $s['player_id']] = $s;
        }
        $disabled = $this->uncoveredEvents($rules, $matches, $stats);
        $keys = [];
        $perMatch = [];
        $verified = true;
        /** @var PositionScoring|null $tactical */
        $tactical = $rules['tactical'];
        $positionRows = $positionTotals = [];
        foreach ($matches as $m) {
            $verified = $verified && $m['verification_status'] === 'VERIFIED';
            $factor = self::normalization($rules, $m);
            $final = $m['round_code'] === 'FINAL';
            foreach (['PLAYER_A' => 'player_a_id', 'PLAYER_B' => 'player_b_id'] as $side => $col) {
                if ($m[$col] === null) {
                    continue;
                }
                $p = (int) $m[$col];
                $won = $m['winner'] === $side;
                $events = self::matchEvents($rules, $m, $stats[(int) $m['id']][$p] ?? null, $won, $final, $disabled);
                $played = in_array($m['result_type'], ['PLAYED', 'RETIREMENT'], true);
                $raw = $norm = 0.0;
                $breakdown = [];
                foreach ($events as $type => $qty) {
                    $base = $qty * (float) ($rules['events'][$type] ?? 0);
                    $applies = in_array($type, (array) ($rules['normalization']['applies_to'] ?? ['LEG_WON']), true);
                    $points = $applies ? $base * $factor : $base;
                    $raw += $base;
                    $norm += $points;
                    $breakdown[$type] = ['qty' => $qty, 'base' => round($base, 2), 'points' => round($points, 2)];
                    $key = hash('sha256', $gameweekId . '|' . $m['id'] . '|' . $m['revision'] . '|' . $p . '|' . $type);
                    $keys[] = $key;
                    $this->db->query(
                        'INSERT IGNORE INTO fantasy_scoring_events (gameweek_id, match_id, match_revision, player_id, event_type, quantity, base_points, scoring_rule_id, event_key) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                        [$gameweekId, (int) $m['id'], (int) $m['revision'], $p, $type, $qty, round($base, 2), $rules['id'], $key]
                    );
                }
                $this->db->query(
                    'INSERT INTO fantasy_player_match_points (gameweek_id, match_id, player_id, match_revision, raw_points, normalization_factor, normalized_points, breakdown_json, scoring_rule_id, computed_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE match_revision = VALUES(match_revision), raw_points = VALUES(raw_points), normalization_factor = VALUES(normalization_factor),
                        normalized_points = VALUES(normalized_points), breakdown_json = VALUES(breakdown_json), scoring_rule_id = VALUES(scoring_rule_id), computed_at = VALUES(computed_at)',
                    [$gameweekId, (int) $m['id'], $p, (int) $m['revision'], round($raw, 2), round($factor, 4), round($norm, 2), Text::json(['events' => $breakdown, 'played' => $played]), $rules['id'], Clock::nowSql()]
                );
                foreach ($tactical === null ? [] : $tactical->points($events, $factor, $disabled) as $position => $byType) {
                    $positionRows[] = [$gameweekId, (int) $m['id'], $p, Positions::IDS[$position], $tactical->versionId(), round(array_sum($byType), 2), round($norm, 2), $tactical->isFallback($position, $disabled) ? 1 : 0, Clock::nowSql()];
                    foreach ($byType as $type => $v) {
                        $positionTotals[$p][$position][$type] = ($positionTotals[$p][$position][$type] ?? 0.0) + $v;
                    }
                }
                $perMatch[$p][] = ['points' => $norm, 'breakdown' => $breakdown, 'played' => $played, 'verified' => $m['verification_status'] === 'VERIFIED'];
            }
        }
        // Události starých revizí (oprava výsledku) se nepočítají
        if ($keys === []) {
            $this->db->query('UPDATE fantasy_scoring_events SET superseded = 1 WHERE gameweek_id = ?', [$gameweekId]);
        } else {
            $this->db->query('UPDATE fantasy_scoring_events SET superseded = 1 WHERE gameweek_id = ? AND event_key NOT IN (' . implode(',', array_fill(0, count($keys), '?')) . ')', [$gameweekId, ...$keys]);
            $this->db->query('UPDATE fantasy_scoring_events SET superseded = 0 WHERE gameweek_id = ? AND event_key IN (' . implode(',', array_fill(0, count($keys), '?')) . ')', [$gameweekId, ...$keys]);
        }
        $this->db->query('DELETE FROM fantasy_player_match_points WHERE gameweek_id = ? AND match_id NOT IN (SELECT m.id FROM pro_matches m JOIN fantasy_gameweek_tournaments gt ON gt.tournament_id = m.tournament_id WHERE gt.gameweek_id = ? AND m.status = \'FINISHED\' AND m.verification_status IN (\'PROVISIONAL\', \'VERIFIED\'))', [$gameweekId, $gameweekId]);
        $this->db->query('DELETE FROM fantasy_player_gameweek_points WHERE gameweek_id = ?', [$gameweekId]);
        foreach ($perMatch as $p => $rows) {
            $types = [];
            foreach ($rows as $r) {
                foreach ($r['breakdown'] as $type => $b) {
                    $types[$type] = round(($types[$type] ?? 0) + $b['points'], 2);
                }
            }
            $this->db->insert('fantasy_player_gameweek_points', [
                'gameweek_id' => $gameweekId, 'player_id' => $p, 'matches_played' => count(array_filter($rows, static fn (array $r): bool => $r['played'])),
                'raw_points' => round(array_sum(array_map(static fn (array $r): float => array_sum(array_column($r['breakdown'], 'base')), $rows)), 2),
                'normalized_points' => round(array_sum(array_column($rows, 'points')), 2),
                'breakdown_json' => Text::json(['events' => $types, 'disabled' => $disabled]),
                'data_status' => array_filter($rows, static fn (array $r): bool => !$r['verified']) === [] ? 'VERIFIED' : 'PROVISIONAL',
                'computed_at' => Clock::nowSql(),
            ]);
        }

        if ($tactical !== null) {
            $this->storePositionPoints($gameweekId, $tactical, $disabled, $positionRows, $positionTotals, $perMatch);
        }

        return ['matches' => count($matches), 'players' => count($perMatch), 'events' => count($keys), 'disabled' => $disabled, 'verified' => $verified && $matches !== []];
    }

    /**
     * Body za pět pozic: zápas a součet kola. Přepis celého kola – oprava výsledku nic nezdvojí.
     *
     * @param list<string> $disabled
     * @param list<list<int|float|string>> $rows
     * @param array<int, array<string, array<string, float>>> $totals
     * @param array<int, list<array<string, mixed>>> $perMatch
     */
    private function storePositionPoints(int $gameweekId, PositionScoring $tactical, array $disabled, array $rows, array $totals, array $perMatch): void
    {
        $this->db->query('DELETE FROM fantasy_player_match_position_points WHERE gameweek_id = ?', [$gameweekId]);
        $this->db->query('DELETE FROM fantasy_player_gameweek_position_points WHERE gameweek_id = ?', [$gameweekId]);
        foreach (array_chunk($rows, 200) as $chunk) {
            $this->db->query('INSERT INTO fantasy_player_match_position_points (gameweek_id, match_id, player_id, position_id, scoring_version_id, points, base_points, is_fallback, computed_at) VALUES '
                . implode(', ', array_fill(0, count($chunk), '(?, ?, ?, ?, ?, ?, ?, ?, ?)')), array_merge(...$chunk));
        }
        $gw = [];
        foreach ($totals as $player => $positions) {
            $base = round(array_sum(array_column($perMatch[$player], 'points')), 2);
            foreach ($positions as $position => $byType) {
                $gw[] = [$gameweekId, $player, Positions::IDS[$position], round(array_sum($byType), 2), $base, Text::json(array_map(static fn (float $v): float => round($v, 2), $byType)),
                    $tactical->isFallback($position, $disabled) ? 1 : 0, Clock::nowSql()];
            }
        }
        foreach (array_chunk($gw, 200) as $chunk) {
            $this->db->query('INSERT INTO fantasy_player_gameweek_position_points (gameweek_id, player_id, position_id, points, base_points, events_json, is_fallback, computed_at) VALUES '
                . implode(', ', array_fill(0, count($chunk), '(?, ?, ?, ?, ?, ?, ?, ?)')), array_merge(...$chunk));
        }
    }

    /**
     * Tactical Five: body hráčů sestavy podle uzamčené pozice. Karta přidá svou část jednou, nic se dál nenásobí
     * (kromě násobiče turnaje). Triple Captain = základní body navíc (Captain už má v matici 2×).
     *
     * @param list<array<string, mixed>> $players
     * @param array<int, array<string, array{points: float, base: float, events: array<string, float>, fallback: bool}>> $positionPoints
     * @param array<int, array{played: bool, events: array<string, float>}> $points
     * @param array<string, mixed>|null $chip účinek karty
     * @return array{0: float, 1: float, 2: array<int, float>, 3: int|null} součet, součet bez karet, body hráčů, kapitán
     */
    private function tacticalPlayers(int $gameweekId, array $lineup, array $players, array $positionPoints, array $points, ?array $chip, float $T, bool $final): array
    {
        $sum = $sumNoChip = 0.0;
        $details = [];
        $captain = null;
        foreach ($players as $p) {
            $id = (int) $p['player_id'];
            if (str_contains((string) $p['breakdown_json'], 'benched')) {
                $this->db->query('UPDATE fantasy_gameweek_lineup_players SET played = 0, points = 0 WHERE id = ?', [(int) $p['id']]);
                $details[$id] = 0.0;
                continue;
            }
            $position = (string) Positions::code($p['position_id']);
            $played = $points[$id]['played'] ?? false;
            $pp = $positionPoints[$id][$position] ?? ['points' => 0.0, 'base' => 0.0, 'events' => [], 'fallback' => false];
            if ($position === 'CAPTAIN' && $played) {
                $captain = $id;
            }
            $extra = 0.0;
            $type = $chip['type'] ?? '';
            if ($type === 'captain_factor' && $position === 'CAPTAIN') {
                $extra = $pp['base'] * ((float) $chip['factor'] - 2);
            } elseif ($type === 'position_events' && $position === $chip['position']) {
                foreach ((array) $chip['events'] as $e) {
                    $extra += ($pp['events'][$e] ?? 0.0) * (float) $chip['extra'];
                }
            }
            $total = round(($pp['points'] + $extra) * $T, 2);
            $noChip = round($pp['points'] * $T, 2);
            $sum += $total;
            $sumNoChip += $noChip;
            $details[$id] = $total;
            $special = round($pp['points'] - $pp['base'], 2);
            $this->db->query('UPDATE fantasy_gameweek_lineup_players SET played = ?, points = ?, base_points = ?, specialization_points = ?, breakdown_json = ? WHERE id = ?', [$played ? 1 : 0, $total, round($pp['base'], 2), $special, Text::json([
                'position' => $position, 'events' => $pp['events'], 'base' => round($pp['base'], 2), 'position_points' => round($pp['points'], 2), 'specialization' => $special, 'fallback' => $pp['fallback'],
                'chip_extra' => round($extra, 2), 'tournament_multiplier' => $T, 'total' => $total,
            ]), (int) $p['id']]);
            if ($final) {
                $this->rotation->settle($gameweekId, (int) $lineup['club_id'], $id, $played);
            }
        }

        return [$sum, $sumNoChip, $details, $captain];
    }

    /**
     * Body sestav kola ze snapshotu uzávěrky. FINAL = všechny zápasy kola ověřené a kolo ve VERIFYING/COMPLETED.
     *
     * @return array{lineups: int, final: bool}
     */
    public function scoreLineups(int $gameweekId, bool $final): array
    {
        $gw = $this->db->fetch('SELECT * FROM fantasy_gameweeks WHERE id = ?', [$gameweekId]);
        $T = (float) $gw['tournament_multiplier'];
        $points = [];
        foreach ($this->db->fetchAll('SELECT player_id, matches_played, breakdown_json FROM fantasy_player_gameweek_points WHERE gameweek_id = ?', [$gameweekId]) as $r) {
            $points[(int) $r['player_id']] = ['played' => (int) $r['matches_played'] > 0, 'events' => (array) (json_decode((string) $r['breakdown_json'], true)['events'] ?? [])];
        }
        $roles = [];
        foreach ($this->db->fetchAll('SELECT code, effect_json FROM fantasy_roles') as $r) {
            $roles[(string) $r['code']] = (array) json_decode((string) $r['effect_json'], true);
        }
        $catMult = array_column($this->db->fetchAll('SELECT code, score_multiplier FROM fantasy_player_categories'), 'score_multiplier', 'code');
        $chips = [];
        foreach ($this->db->fetchAll('SELECT code, effect_json FROM fantasy_chips') as $c) {
            $chips[(string) $c['code']] = (array) json_decode((string) $c['effect_json'], true);
        }
        $lineups = $this->db->fetchAll("SELECT l.*, cs.club_id, cs.season_id FROM fantasy_gameweek_lineups l JOIN fantasy_club_seasons cs ON cs.id = l.club_season_id WHERE l.gameweek_id = ? AND l.status <> 'VOID'", [$gameweekId]);
        // 9. týmové mise kola (stejné pro všechny, pevně dané od otevření)
        $missionEngine = new \App\Fantasy\Progression\MissionEngine($this->db);
        $missions = $missionEngine->rows($gameweekId);
        $counts = $missions === [] ? [] : $missionEngine->eventCounts($gameweekId);
        $tactical = (string) $gw['lineup_template'] === Positions::MODE;
        $positionPoints = [];
        foreach ($tactical ? $this->db->fetchAll('SELECT player_id, position_id, points, base_points, events_json, is_fallback FROM fantasy_player_gameweek_position_points WHERE gameweek_id = ?', [$gameweekId]) : [] as $r) {
            $positionPoints[(int) $r['player_id']][(string) Positions::code($r['position_id'])] = ['points' => (float) $r['points'], 'base' => (float) $r['base_points'],
                'events' => array_map('floatval', (array) json_decode((string) $r['events_json'], true)), 'fallback' => (bool) $r['is_fallback']];
        }
        foreach ($lineups as $l) {
            $players = $this->db->fetchAll('SELECT * FROM fantasy_gameweek_lineup_players WHERE lineup_id = ? ORDER BY id', [(int) $l['id']]);
            $chip = $l['chip_code'] === null ? null : ($chips[(string) $l['chip_code']] ?? null);
            $captain = $l['captain_player_id'] === null ? null : (int) $l['captain_player_id'];
            $vice = $l['vice_captain_player_id'] === null ? null : (int) $l['vice_captain_player_id'];
            $benched = static fn (array $p): bool => str_contains((string) $p['breakdown_json'], 'benched');
            $playedOf = static fn (int $id) => ($points[$id]['played'] ?? false);
            $deployed = [];
            foreach ($players as $p) {
                $deployed[(int) $p['player_id']] = !$benched($p);
            }
            $effective = null;
            if ($captain !== null && $deployed[$captain] && $playedOf($captain)) {
                $effective = $captain;
            } elseif ($vice !== null && ($deployed[$vice] ?? false) && $playedOf($vice)) {
                $effective = $vice;
            }
            $sum = $sumNoChip = 0.0;
            $details = [];
            if ($tactical) {
                [$sum, $sumNoChip, $details, $effective] = $this->tacticalPlayers($gameweekId, $l, $players, $positionPoints, $points, $chip, $T, $final);
            }
            foreach ($tactical ? [] : $players as $p) {
                $id = (int) $p['player_id'];
                if (!$deployed[$id]) {
                    $this->db->query('UPDATE fantasy_gameweek_lineup_players SET played = 0, points = 0 WHERE id = ?', [(int) $p['id']]);
                    $details[$id] = 0.0;
                    continue;
                }
                $ev = $points[$id]['events'] ?? [];
                $played = $points[$id]['played'] ?? false;
                $base = array_sum($ev);
                // 3. role (vicekapitán, který převzal kapitána, svůj běžný bonus ztrácí)
                $roleBonus = 0.0;
                $role = $p['role_code'] === null || $id === $effective && $id !== $captain ? null : ($roles[(string) $p['role_code']] ?? null);
                if ($role !== null && ($role['type'] ?? '') === 'bonus_events') {
                    foreach ((array) $role['events'] as $e) {
                        $roleBonus += (float) ($ev[$e] ?? 0) * (float) $role['factor'];
                    }
                }
                // 4. kategorie, 5. kapitán
                $afterCat = ($base + $roleBonus) * (float) ($catMult[(string) $p['category_code']] ?? 1);
                $capFactorNoChip = $id === $effective ? 2.0 : 1.0;
                $capFactor = $id === $effective && $chip !== null && ($chip['type'] ?? '') === 'captain_factor' ? (float) $chip['factor'] : $capFactorNoChip;
                // 6. karta – jen základní body, bez dalších násobičů (žádné nechtěné násobení bonusů)
                $chipExtra = 0.0;
                if ($chip !== null && ($chip['type'] ?? '') === 'event_factor') {
                    foreach ((array) $chip['events'] as $e) {
                        $chipExtra += (float) ($ev[$e] ?? 0) * ((float) $chip['factor'] - 1);
                    }
                } elseif ($chip !== null && ($chip['type'] ?? '') === 'category_factor' && $p['category_code'] === $chip['category']) {
                    $chipExtra += $base * ((float) $chip['factor'] - 1);
                }
                // 7. turnajový násobič
                $total = round(($afterCat * $capFactor + $chipExtra) * $T, 2);
                $totalNoChip = round($afterCat * $capFactorNoChip * $T, 2);
                $sum += $total;
                $sumNoChip += $totalNoChip;
                $details[$id] = $total;
                $this->db->query('UPDATE fantasy_gameweek_lineup_players SET played = ?, points = ?, breakdown_json = ? WHERE id = ?', [$played ? 1 : 0, $total, Text::json([
                    'events' => $ev, 'base' => round($base, 2), 'role_bonus' => round($roleBonus, 2), 'category_multiplier' => (float) ($catMult[(string) $p['category_code']] ?? 1),
                    'captain_factor' => $capFactor, 'chip_extra' => round($chipExtra, 2), 'tournament_multiplier' => $T, 'total' => $total,
                ]), (int) $p['id']]);
                if ($final) {
                    $this->rotation->settle($gameweekId, (int) $l['club_id'], $id, $played);
                }
            }
            // 8. součet, karta týmu (All In), 9. mise, 10. penalizace
            $allIn = $chip !== null && ($chip['type'] ?? '') === 'team_positive_factor' ? round(max(0.0, $sum) * ((float) $chip['factor'] - 1), 2) : 0.0;
            $missionPoints = 0.0;
            if ($missions !== [] && (int) $l['is_valid'] === 1) {
                $mp = [];
                foreach ($players as $p) {
                    $id = (int) $p['player_id'];
                    $mp[$id] = ['category' => (string) $p['category_code'], 'points' => (float) $details[$id], 'played' => (bool) ($points[$id]['played'] ?? false), 'deployed' => $deployed[$id]]
                        + ($tactical ? ['position' => Positions::code($p['position_id']), 'specialization' => ($positionPoints[$id][(string) Positions::code($p['position_id'])]['points'] ?? 0.0) - ($positionPoints[$id][(string) Positions::code($p['position_id'])]['base'] ?? 0.0)] : []);
                }
                $missionPoints = $missionEngine->evaluate($missions, (int) $l['club_season_id'], $mp, $effective, (int) $l['paid_transfers'], $counts, $final);
            }
            $penalty = (float) $l['transfer_penalty'];
            $adjust = (float) ($this->db->fetch('SELECT COALESCE(SUM(points), 0) s FROM fantasy_score_adjustments WHERE club_season_id = ? AND gameweek_id = ?', [(int) $l['club_season_id'], $gameweekId])['s'] ?? 0);
            $total = round($sum + $allIn + $missionPoints - $penalty + $adjust, 2);
            $this->db->query(
                'INSERT INTO fantasy_club_gameweek_points (gameweek_id, club_season_id, lineup_id, players_points, mission_points, transfer_penalty, adjustments, total_points, base_points_without_chips, paid_transfers, status, breakdown_json, computed_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE players_points = VALUES(players_points), mission_points = VALUES(mission_points), transfer_penalty = VALUES(transfer_penalty), adjustments = VALUES(adjustments), total_points = VALUES(total_points),
                    base_points_without_chips = VALUES(base_points_without_chips), paid_transfers = VALUES(paid_transfers), status = VALUES(status), breakdown_json = VALUES(breakdown_json), computed_at = VALUES(computed_at)',
                [$gameweekId, (int) $l['club_season_id'], (int) $l['id'], round($sum + $allIn, 2), $missionPoints, $penalty, $adjust, $total, round($sumNoChip + $missionPoints - $penalty + $adjust, 2), (int) $l['paid_transfers'],
                    $final ? 'FINAL' : 'PROVISIONAL', Text::json(['players' => $details, 'effective_captain' => $effective, 'chip' => $l['chip_code'], 'all_in' => $allIn, 'missions' => $missionPoints]), Clock::nowSql()]
            );
            $this->db->query('UPDATE fantasy_gameweek_lineups SET effective_captain_player_id = ?, status = ? WHERE id = ?', [$effective, $final ? 'SCORED' : 'LOCKED', (int) $l['id']]);
        }
        $this->rank($gameweekId);

        return ['lineups' => count($lineups), 'final' => $final];
    }

    /**
     * Pořadí v kole jen z platných sestav: body po penalizacích ↓, základní body bez karet ↓, placené přestupy ↑;
     * při shodě všech tří sdílené pořadí. Percentil = pořadí / účastníci × 100.
     */
    private function rank(int $gameweekId): void
    {
        $rows = $this->db->fetchAll(
            'SELECT p.id, p.total_points, p.base_points_without_chips, p.paid_transfers FROM fantasy_club_gameweek_points p
             JOIN fantasy_gameweek_lineups l ON l.id = p.lineup_id WHERE p.gameweek_id = ? AND l.is_valid = 1
             ORDER BY p.total_points DESC, p.base_points_without_chips DESC, p.paid_transfers ASC', [$gameweekId]
        );
        $n = count($rows);
        $rank = 0;
        $prev = null;
        foreach ($rows as $i => $r) {
            $key = $r['total_points'] . '|' . $r['base_points_without_chips'] . '|' . $r['paid_transfers'];
            if ($key !== $prev) {
                $rank = $i + 1;
                $prev = $key;
            }
            $this->db->query('UPDATE fantasy_club_gameweek_points SET gameweek_rank = ?, percentile = ? WHERE id = ?', [$rank, round($rank / $n * 100, 4), (int) $r['id']]);
        }
        $this->db->query('UPDATE fantasy_club_gameweek_points p JOIN fantasy_gameweek_lineups l ON l.id = p.lineup_id SET p.gameweek_rank = NULL, p.percentile = NULL WHERE p.gameweek_id = ? AND l.is_valid = 0', [$gameweekId]);
    }

    /**
     * @param array<string, mixed> $rules
     * @param list<array<string, mixed>> $matches
     * @param array<int, array<int, array<string, mixed>>> $stats
     * @return list<string> události vypnuté v kole kvůli nerovnoměrnému pokrytí
     */
    private function uncoveredEvents(array $rules, array $matches, array $stats): array
    {
        $disabled = [];
        foreach (array_keys((array) $rules['events']) as $type) {
            $col = PositionScoring::EVENT_STAT[$type] ?? null;
            if ($col === null) {
                continue;
            }
            foreach ($matches as $m) {
                if (!in_array($m['result_type'], ['PLAYED', 'RETIREMENT'], true)) {
                    continue;
                }
                foreach (['player_a_id', 'player_b_id'] as $c) {
                    if ($m[$c] !== null && (($stats[(int) $m['id']][(int) $m[$c]][$col] ?? null) === null)) {
                        $disabled[$type] = true;
                        break 2;
                    }
                }
            }
        }

        return array_keys($disabled);
    }

    /**
     * @param array<string, mixed> $rules
     * @param array<string, mixed>|null $s statistiky hráče v zápase
     * @param list<string> $disabled
     * @return array<string, float> typ události => množství
     */
    public static function matchEvents(array $rules, array $m, ?array $s, bool $won, bool $final, array $disabled): array
    {
        $e = [];
        $on = static fn (string $t): bool => array_key_exists($t, (array) $rules['events']) && !in_array($t, $disabled, true);
        $type = (string) $m['result_type'];
        if ($type === 'BYE') {
            return $won && $on('BYE') ? ['BYE' => 1.0] : [];
        }
        if ($type === 'WALKOVER') {
            // Výhra bez hry: žádné legy ani statistiky
            return $won && $on('WALKOVER_WIN') ? ['WALKOVER_WIN' => 1.0] : [];
        }
        if ($type === 'RETIREMENT') {
            if ($won && $on('WALKOVER_WIN')) {
                $e['WALKOVER_WIN'] = 1.0;
            }
        } else {
            $e[$won ? 'MATCH_WIN' : 'MATCH_LOSS'] = 1.0;
        }
        if ($s !== null) {
            if ($on('LEG_WON') && $s['legs_won'] !== null && (int) $s['legs_won'] > 0) {
                $e['LEG_WON'] = (float) $s['legs_won'];
            }
            foreach (['MAXIMUM_180' => 'maximums_180', 'CHECKOUT_100_169' => 'checkouts_100_169', 'CHECKOUT_170' => 'checkouts_170', 'NINE_DARTER' => 'nine_darters'] as $t => $col) {
                if ($on($t) && $s[$col] !== null && (int) $s[$col] > 0) {
                    $e[$t] = (float) $s[$col];
                }
            }
            if ($s['average'] !== null) {
                // Pásma průměru se nesčítají: jen nejvyšší splněné
                foreach ((array) ($rules['average_bands'] ?? []) as $band) {
                    if ((float) $s['average'] >= (float) $band['min'] && $on((string) $band['event'])) {
                        $e[(string) $band['event']] = 1.0;
                        break;
                    }
                }
            }
        }
        if ($final && $won && $on('TOURNAMENT_WIN')) {
            $e['TOURNAMENT_WIN'] = 1.0;
        }

        return array_filter($e, static fn (float $q): bool => $q > 0);
    }

    /** Délka zápasu v legech (sety × ekvivalent) vůči referenčnímu best of 11, s mezemi. */
    public static function normalization(array $rules, array $m): float
    {
        $n = (array) ($rules['normalization'] ?? []);
        $ref = (float) ($n['reference_best_of_legs'] ?? 11);
        $length = $m['format'] === 'SETS'
            ? ((int) $m['best_of_sets'] > 0 ? (int) $m['best_of_sets'] * (float) ($n['set_leg_equivalent'] ?? 3) : 0)
            : (int) $m['best_of_legs'];
        if ($length <= 0) {
            return 1.0;
        }

        return max((float) ($n['min_factor'] ?? 0.5), min((float) ($n['max_factor'] ?? 1.5), $ref / $length));
    }
}
