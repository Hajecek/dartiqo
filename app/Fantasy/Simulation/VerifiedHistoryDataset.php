<?php

declare(strict_types=1);

namespace App\Fantasy\Simulation;

use App\Core\Database;
use App\Fantasy\Season\CategoryEngine;

/**
 * Historická data z provozní DB DARTIQO FANTASY – jen čtení a jen OVĚŘENÉ údaje. Kolo = dokončený turnaj s ověřeným
 * termínem, jehož všechny dohrané zápasy jsou VERIFIED. Turnaj s neověřeným zápasem se vynechá celý (neúplné kolo
 * by zkreslilo body); chybějící výsledky ani statistiky se nedomýšlejí – chybějící údaj zůstane null.
 */
final class VerifiedHistoryDataset implements Dataset
{
    /** Pod tímto pokrytím se z výsledků nedělají závěry pro vyvážení. */
    public const MIN_ROUNDS = 10;
    public const MIN_STATS_PCT = 80.0;

    /** @var list<array<string, mixed>>|null */
    private ?array $rounds = null;
    /** @var list<array{key: string, name: string, country: string, rank: int}>|null */
    private ?array $players = null;
    /** @var list<string> */
    private array $notes = [];

    public function __construct(private readonly Database $source, private readonly ?int $proSeason = null)
    {
    }

    public function label(): string
    {
        return 'Ověřená historická data PDC z DB DARTIQO FANTASY' . ($this->proSeason === null ? '' : ' (sezóna ' . $this->proSeason . ')');
    }

    public function synthetic(): bool
    {
        return false;
    }

    public function players(): array
    {
        if ($this->players !== null) {
            return $this->players;
        }
        $asOf = $this->source->fetch(
            "SELECT MAX(as_of) d FROM pro_player_rankings WHERE ranking_system = ? AND verification_status IN ('VERIFIED', 'PROVISIONAL')",
            [CategoryEngine::RANKING_SYSTEM]
        )['d'] ?? null;
        $out = [];
        if ($asOf !== null) {
            foreach ($this->source->fetchAll(
                "SELECT p.id, p.display_name, p.country_code, r.position FROM pro_player_rankings r JOIN pro_players p ON p.id = r.player_id
                 WHERE r.ranking_system = ? AND r.as_of = ? AND p.status = 'ACTIVE' ORDER BY r.position",
                [CategoryEngine::RANKING_SYSTEM, $asOf]
            ) as $r) {
                $out[] = ['key' => 'pro-' . $r['id'], 'name' => (string) $r['display_name'], 'country' => (string) ($r['country_code'] ?? 'ENG'), 'rank' => (int) $r['position']];
            }
        } else {
            $this->notes[] = 'V DB chybí žebříček PDC Order of Merit – nejde určit počáteční kategorie a ceny.';
        }

        return $this->players = $out;
    }

    public function rounds(): array
    {
        if ($this->rounds !== null) {
            return $this->rounds;
        }
        $known = array_fill_keys(array_column($this->players(), 'key'), true);
        $params = [];
        $where = "t.status = 'COMPLETED' AND t.verification_status = 'VERIFIED' AND t.start_date IS NOT NULL";
        if ($this->proSeason !== null) {
            $where .= ' AND t.season = ?';
            $params[] = $this->proSeason;
        }
        $rounds = [];
        $skipped = 0;
        foreach ($this->source->fetchAll("SELECT t.* FROM pro_tournaments t WHERE {$where} ORDER BY t.start_date, t.id", $params) as $t) {
            $matches = $this->source->fetchAll("SELECT * FROM pro_matches WHERE tournament_id = ? AND status = 'FINISHED' ORDER BY id", [(int) $t['id']]);
            if ($matches === [] || array_filter($matches, static fn (array $m): bool => $m['verification_status'] !== 'VERIFIED') !== []) {
                $skipped++;
                continue;
            }
            $stats = [];
            foreach ($this->source->fetchAll(
                "SELECT s.* FROM pro_match_statistics s JOIN pro_matches m ON m.id = s.match_id WHERE m.tournament_id = ? AND s.verification_status = 'VERIFIED'",
                [(int) $t['id']]
            ) as $s) {
                $stats[(int) $s['match_id']][(int) $s['player_id']] = $s;
            }
            $out = [];
            $entries = [];
            foreach ($matches as $m) {
                $a = 'pro-' . $m['player_a_id'];
                $b = $m['player_b_id'] === null ? null : 'pro-' . $m['player_b_id'];
                if (!isset($known[$a]) || ($b !== null && !isset($known[$b]))) {
                    continue;
                }
                $entries[$a] = true;
                if ($b !== null) {
                    $entries[$b] = true;
                }
                $out[] = [
                    'a' => $a, 'b' => $b, 'round' => (string) $m['round_code'], 'best_of' => $m['best_of_legs'] === null ? null : (int) $m['best_of_legs'],
                    'legs_a' => $m['legs_a'] === null ? null : (int) $m['legs_a'], 'legs_b' => $m['legs_b'] === null ? null : (int) $m['legs_b'],
                    'type' => (string) ($m['result_type'] ?? 'PLAYED'), 'winner' => $m['winner'] === 'PLAYER_B' ? 'B' : 'A',
                    'stats_a' => self::stats($stats[(int) $m['id']][(int) $m['player_a_id']] ?? null),
                    'stats_b' => $m['player_b_id'] === null ? null : self::stats($stats[(int) $m['id']][(int) $m['player_b_id']] ?? null),
                ];
            }
            $rounds[] = ['name' => (string) $t['name'], 'major' => $t['category'] === 'MAJOR', 'entries' => array_keys($entries), 'matches' => $out];
        }
        if ($skipped > 0) {
            $this->notes[] = $skipped . ' dokončených turnajů vynecháno: nejsou ověřené všechny zápasy.';
        }

        return $this->rounds = $rounds;
    }

    /** @return array{average: float|null, 180: int|null, ton: int|null, 170: int|null, nine: int|null}|null */
    private static function stats(?array $s): ?array
    {
        if ($s === null) {
            return null;
        }
        $i = static fn (mixed $v): ?int => $v === null ? null : (int) $v;

        return ['average' => $s['average'] === null ? null : (float) $s['average'], '180' => $i($s['maximums_180']), 'ton' => $i($s['checkouts_100_169']),
            '170' => $i($s['checkouts_170']), 'nine' => $i($s['nine_darters'])];
    }

    public function coverage(): array
    {
        $rounds = $this->rounds();
        $matches = array_merge([], ...array_map(static fn (array $r): array => $r['matches'], $rounds));
        $played = array_filter($matches, static fn (array $m): bool => $m['type'] === 'PLAYED');
        $withStats = count(array_filter($played, static fn (array $m): bool => $m['stats_a'] !== null && $m['stats_b'] !== null));
        $pct = $played === [] ? 0.0 : round($withStats / count($played) * 100, 1);
        $notes = $this->notes;
        $total = $this->source->fetch('SELECT COUNT(*) t, SUM(status = \'COMPLETED\') c, SUM(verification_status = \'VERIFIED\') v FROM pro_tournaments') ?? [];
        $notes[] = sprintf('Turnajů v DB: %d, dokončených: %d, s ověřeným termínem: %d.', (int) ($total['t'] ?? 0), (int) ($total['c'] ?? 0), (int) ($total['v'] ?? 0));
        $vm = $this->source->fetch("SELECT COUNT(*) c FROM pro_matches WHERE verification_status = 'VERIFIED'")['c'] ?? 0;
        $notes[] = 'Ověřených zápasů v DB celkem: ' . (int) $vm . '.';
        $sufficient = count($rounds) >= self::MIN_ROUNDS && $pct >= self::MIN_STATS_PCT;
        if (!$sufficient) {
            $notes[] = sprintf('Pro závěry k vyvážení je potřeba aspoň %d kompletně ověřených turnajů a %.0f %% zápasů se statistikami.', self::MIN_ROUNDS, self::MIN_STATS_PCT);
        }

        return ['rounds' => count($rounds), 'matches' => count($matches), 'matches_with_stats' => $withStats, 'stats_complete_pct' => $pct, 'sufficient' => $sufficient, 'notes' => $notes];
    }
}
