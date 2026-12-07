<?php

declare(strict_types=1);

namespace App\Career\Engine;

use App\Career\Support\DeterministicRandom;
use App\Core\Database;

/**
 * Kvalifikace na turnaje na pozvánku z žebříčků (pdc_qualification_rules, verzováno sezónou).
 * Zdroje se berou postupně, každý přidá hráče, kteří ještě nepostoupili jinou cestou (jako u PDC
 * „top 16 OoM + top 16 ProTour non-qualified“). Pořadí se počítá k datu startu turnaje.
 */
final class QualificationEngine
{
    /** @var list<array<string, mixed>>|null */
    private ?array $rules = null;


    public function __construct(private readonly Database $db, private readonly RankingEngine $rankings)
    {
    }

    /** @return array<string, mixed>|null pravidlo pro turnaj (majory a World Series na pozvánku, turnaje European Tour) */
    public function ruleFor(array $t): ?array
    {
        if (!in_array($t['tier'] ?? '', ['major', 'world_series', 'european'], true)) {
            return null;
        }
        if ($this->rules === null) {
            $this->rules = array_map(static function (array $r): array {
                $r['patterns'] = json_decode((string) $r['patterns'], true) ?: [];
                $r['sources'] = json_decode((string) $r['sources'], true) ?: [];

                return $r;
            }, $this->db->fetchAll('SELECT * FROM pdc_qualification_rules ORDER BY season IS NULL, season DESC, id'));
        }
        $slug = strtolower(trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', (string) $t['name']), '-'));
        foreach ($this->rules as $rule) {
            if (($rule['season'] !== null && (int) $rule['season'] !== (int) $t['season']) || ($rule['tier'] ?? 'major') !== $t['tier']) {
                continue;
            }
            foreach ($rule['patterns'] as $pattern) {
                if (@preg_match('/' . str_replace('/', '\/', (string) $pattern) . '/', $slug) === 1) {
                    return $rule;
                }
            }
        }

        return null;
    }

    /**
     * Sestaví pole turnaje.
     *
     * @param array<string, mixed> $t career_tournaments
     * @return array{ids: list<int>, via: array<int, string>, cutoffs: list<array<string, mixed>>}
     */
    public function select(int $careerId, array $t, array $rule): array
    {
        $date = (string) $t['start_date'];
        $season = (int) $t['season'];
        $size = (int) $rule['field_size'];
        $players = [];
        foreach ($this->db->fetchAll(
            'SELECT p.id, p.tour_card_until FROM career_players p WHERE p.career_id = ? AND p.status = \'active\'',
            [$careerId]
        ) as $p) {
            $players[(int) $p['id']] = $p['tour_card_until'] !== null && (int) $p['tour_card_until'] >= $season;
        }
        $selected = [];
        $via = [];
        $cutoffs = [];
        $standings = [];
        $table = function (string $system) use (&$standings, $careerId, $date): array {
            return $standings[$system] ??= $this->rankings->standings($careerId, $system, $date);
        };
        $take = function (array $source, ?int $limit) use (&$selected, &$via, $players, $size, $table, $careerId, $t): ?int {
            $added = 0;
            $lastPosition = null;
            $label = (string) ($source['label'] ?? $source['system'] ?? '');
            if (isset($source['random_tour_card'])) {
                // Kvalifikace držitelů Tour Card: los ze seedu kariéry a turnaje (stejný výsledek při opakování)
                $seed = (int) ($this->db->fetch('SELECT simulation_seed FROM career_saves WHERE id = ?', [$careerId])['simulation_seed'] ?? 0);
                $rng = DeterministicRandom::for($seed, 'qualifier', (string) ($t['id'] ?? 0));
                $pool = array_values(array_filter(array_keys($players), static fn (int $pid): bool => $players[$pid] && !isset($via[$pid])));
                sort($pool);
                for ($n = 0; $n < (int) $source['random_tour_card'] && $pool !== [] && count($selected) < $size; $n++) {
                    $i = $rng->int(0, count($pool) - 1);
                    $selected[] = $pool[$i];
                    $via[$pool[$i]] = $label;
                    array_splice($pool, $i, 1);
                }

                return null;
            }
            if (!empty($source['tour_card_holders'])) {
                $order = array_column($table('pdc_order_of_merit'), 'position', 'player_id') + array_map(static fn (): int => PHP_INT_MAX, $players);
                asort($order);
                foreach (array_keys($order) as $pid) {
                    if (count($selected) >= $size) {
                        break;
                    }
                    if (($players[$pid] ?? false) && !isset($via[$pid])) {
                        $selected[] = $pid;
                        $via[$pid] = $label;
                    }
                }

                return null;
            }
            foreach ($table((string) $source['system']) as $row) {
                if (count($selected) >= $size || ($limit !== null && $added >= $limit)) {
                    break;
                }
                $pid = $row['player_id'];
                if (!isset($players[$pid]) || isset($via[$pid])) {
                    continue;
                }
                if (array_key_exists('tour_card', $source) && $players[$pid] !== (bool) $source['tour_card']) {
                    continue;
                }
                $selected[] = $pid;
                $via[$pid] = $label;
                $added++;
                $lastPosition = $row['position'];
            }

            return $lastPosition;
        };
        foreach ($rule['sources'] as $source) {
            $last = $take($source, isset($source['count']) ? (int) $source['count'] : null);
            $cutoffs[] = ['label' => (string) ($source['label'] ?? ''), 'system' => $source['system'] ?? null, 'tour_card' => $source['tour_card'] ?? null, 'last_position' => $last];
        }
        // Nenaplněné pole (málo hráčů v žebříčcích) doplní další podle žebříčků
        foreach (['pdc_order_of_merit', 'protour_order_of_merit', 'challenge_tour_order_of_merit', 'development_tour_order_of_merit', 'regional_order_of_merit'] as $system) {
            if (count($selected) >= $size) {
                break;
            }
            $take(['system' => $system, 'label' => 'Doplnění pole'], null);
        }
        // Málo hráčů s penězi v žebříčcích (začátek sezóny): doplní nejsilnější zbývající, nejdřív držitelé Tour Card
        if (count($selected) < $size) {
            foreach ($this->db->fetchAll(
                'SELECT p.id FROM career_players p JOIN career_player_attributes a ON a.career_player_id = p.id
                 WHERE p.career_id = ? AND p.status = \'active\' AND p.is_user = 0
                 ORDER BY (p.tour_card_until IS NOT NULL AND p.tour_card_until >= ?) DESC, a.three_dart_average DESC, p.id',
                [$careerId, $season]
            ) as $p) {
                if (count($selected) >= $size) {
                    break;
                }
                $pid = (int) $p['id'];
                if (!isset($via[$pid])) {
                    $selected[] = $pid;
                    $via[$pid] = 'Doplnění pole';
                }
            }
        }

        return ['ids' => $selected, 'via' => $via, 'cutoffs' => $cutoffs];
    }

    /**
     * Kvalifikace hráče: postupuje? Kterou cestou? Když ne, nejbližší cesta (pozice vs. poslední postupující).
     *
     * @return array<string, mixed>|null
     */
    public function status(int $careerId, array $t, int $playerId): ?array
    {
        $rule = $this->ruleFor($t);
        if ($rule === null) {
            return null;
        }
        $result = $this->select($careerId, $t, $rule);
        $paths = [];
        foreach ($result['cutoffs'] as $c) {
            if ($c['system'] === null) {
                continue;
            }
            $standing = null;
            foreach ($this->rankings->standings($careerId, (string) $c['system'], (string) $t['start_date']) as $row) {
                if ($row['player_id'] === $playerId) {
                    $standing = $row;
                    break;
                }
            }
            $paths[] = [
                'label' => $c['label'],
                'system' => $c['system'],
                'position' => $standing['position'] ?? null,
                'amount' => $standing['amount'] ?? 0.0,
                'last_position' => $c['last_position'],
            ];
        }

        return [
            'rule' => $rule['name'],
            'field_size' => (int) $rule['field_size'],
            'notes' => $rule['notes'],
            'verification' => $rule['verification_status'],
            'sources' => array_map(static fn (array $s): string => (string) ($s['label'] ?? ''), $rule['sources']),
            'qualified' => isset($result['via'][$playerId]),
            'via' => $result['via'][$playerId] ?? null,
            'paths' => $paths,
            'as_of' => $t['start_date'],
        ];
    }
}
