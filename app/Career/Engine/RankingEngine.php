<?php

declare(strict_types=1);

namespace App\Career\Engine;

use App\Career\Support\GameDate;
use App\Core\Database;

/**
 * Žebříčky podle principu PDC: součet započitatelné prize money v okně platnosti,
 * vždy k hernímu datu. Každý žebříček má vlastní pravidla (pdc_ranking_rules).
 * Transakce mají unikátní klíč, takže se turnaj nikdy nezapočítá dvakrát.
 */
final class RankingEngine
{
    /** @var array<string, array<string, mixed>>|null */
    private ?array $rules = null;

    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string, array<string, mixed>> */
    public function rules(): array
    {
        if ($this->rules === null) {
            $this->rules = [];
            foreach ($this->db->fetchAll('SELECT * FROM pdc_ranking_rules') as $r) {
                $r['tiers'] = json_decode((string) $r['tiers'], true) ?: [];
                $this->rules[$r['ranking_system']] = $r;
            }
        }

        return $this->rules;
    }

    /**
     * Do kterých žebříčků turnaj započítává prize money.
     *
     * @param array<string, mixed> $tournament career_tournaments
     * @return list<string>
     */
    public function systemsFor(array $tournament): array
    {
        $out = [];
        foreach ($this->rules() as $system => $rule) {
            if (in_array($tournament['tier'], $rule['tiers'], true) && (!$rule['ranking_only'] || (int) $tournament['is_ranking'] === 1)) {
                $out[] = $system;
            }
        }

        return $out;
    }

    public function expiresOn(string $system, string $earnedOn, int $season): ?string
    {
        $rule = $this->rules()[$system] ?? null;
        if ($rule === null) {
            return null;
        }
        if ($rule['window_type'] === 'season') {
            // Sezónní žebříček platí do uzavření sezóny (MS končí na začátku ledna)
            return sprintf('%04d-01-20', $season + 1);
        }

        return GameDate::of($earnedOn)->modify('+' . (int) $rule['window_years'] . ' years')->format('Y-m-d');
    }

    /** Připíše prize money do žebříčku. Vrací false, když už transakce existuje. */
    public function credit(int $careerId, int $playerId, ?int $tournamentId, string $system, string $resultKey, float $amount, string $earnedOn, ?string $expiresOn, string $key): bool
    {
        return $this->db->query(
            'INSERT IGNORE INTO career_ranking_transactions (career_id, career_player_id, career_tournament_id, ranking_system, result_key, amount, earned_on, expires_on, tx_key)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$careerId, $playerId, $tournamentId, $system, $resultKey, $amount, $earnedOn, $expiresOn, $key]
        )->rowCount() === 1;
    }

    /**
     * Přepočítá žebříček k datu a uloží pořadí (s předchozí pozicí pro pohyb).
     */
    public function recompute(int $careerId, string $system, string $date): void
    {
        $previous = [];
        foreach ($this->db->fetchAll('SELECT career_player_id, position FROM career_rankings WHERE career_id = ? AND ranking_system = ?', [$careerId, $system]) as $r) {
            $previous[(int) $r['career_player_id']] = (int) $r['position'];
        }
        $rows = $this->db->fetchAll(
            'SELECT t.career_player_id, SUM(t.amount) AS total
             FROM career_ranking_transactions t JOIN career_players p ON p.id = t.career_player_id
             WHERE t.career_id = ? AND t.ranking_system = ? AND t.earned_on <= ? AND (t.expires_on IS NULL OR t.expires_on > ?) AND p.status = \'active\'
             GROUP BY t.career_player_id HAVING total > 0
             ORDER BY total DESC, t.career_player_id',
            [$careerId, $system, $date, $date]
        );
        $this->db->query('DELETE FROM career_rankings WHERE career_id = ? AND ranking_system = ?', [$careerId, $system]);
        $position = 0;
        $last = null;
        $values = [];
        foreach ($rows as $i => $r) {
            // Shodná částka = shodná pozice (jako v tabulkách PDC)
            if ($last === null || (float) $r['total'] !== $last) {
                $position = $i + 1;
                $last = (float) $r['total'];
            }
            $pid = (int) $r['career_player_id'];
            array_push($values, $careerId, $system, $pid, $position, $previous[$pid] ?? null, $r['total'], $date);
        }
        foreach (array_chunk($values, 7 * 300) as $chunk) {
            $n = intdiv(count($chunk), 7);
            $this->db->query(
                'INSERT INTO career_rankings (career_id, ranking_system, career_player_id, position, previous_position, amount, computed_on) VALUES '
                . implode(', ', array_fill(0, $n, '(?, ?, ?, ?, ?, ?, ?)')),
                $chunk
            );
        }
    }

    public function recomputeAll(int $careerId, string $date): void
    {
        foreach (array_keys($this->rules()) as $system) {
            $this->recompute($careerId, $system, $date);
        }
    }

    /** @return array<int, int> career_player_id => pozice */
    /**
     * Pořadí k datu jen pro čtení (kvalifikace). Uložený žebříček ani pohyb v něm nemění.
     *
     * @return list<array{player_id:int, position:int, amount:float}>
     */
    public function standings(int $careerId, string $system, string $date): array
    {
        $rows = $this->db->fetchAll(
            'SELECT t.career_player_id, SUM(t.amount) AS total
             FROM career_ranking_transactions t JOIN career_players p ON p.id = t.career_player_id
             WHERE t.career_id = ? AND t.ranking_system = ? AND t.earned_on <= ? AND (t.expires_on IS NULL OR t.expires_on > ?) AND p.status = \'active\'
             GROUP BY t.career_player_id HAVING total > 0
             ORDER BY total DESC, t.career_player_id',
            [$careerId, $system, $date, $date]
        );
        $out = [];
        $position = 0;
        $last = null;
        foreach ($rows as $i => $r) {
            if ($last === null || (float) $r['total'] !== $last) {
                $position = $i + 1;
                $last = (float) $r['total'];
            }
            $out[] = ['player_id' => (int) $r['career_player_id'], 'position' => $position, 'amount' => (float) $r['total']];
        }

        return $out;
    }

    public function positions(int $careerId, string $system): array
    {
        $out = [];
        foreach ($this->db->fetchAll('SELECT career_player_id, position FROM career_rankings WHERE career_id = ? AND ranking_system = ?', [$careerId, $system]) as $r) {
            $out[(int) $r['career_player_id']] = (int) $r['position'];
        }

        return $out;
    }

    /**
     * Výchozí stav žebříčků z referenčních dat: snímek k začátku sezóny (PDC Order of Merit po MS, ProTour OoM).
     * Částka se rozloží na měsíční díly přes celé okno žebříčku (24 měsíců u OoM, 12 u ProTour), takže stará
     * prize money odpadává postupně jako ve skutečnosti. Rozpis po turnajích k dispozici není, proto jde o přiblížení.
     * Sezónní žebříčky (European Tour, Players Championship, Challenge, Development) začínají prázdné.
     */
    public function seedFromReference(int $careerId, int $season): int
    {
        $count = 0;
        $start = sprintf('%04d-01-01', $season);
        foreach (['pdc_order_of_merit' => 24, 'protour_order_of_merit' => 12] as $system => $months) {
            // Nejbližší snímek k začátku sezóny; když chybí, poslední známý v sezóně
            $asOf = $this->db->fetch('SELECT MAX(as_of) AS d FROM pdc_ranking_history WHERE ranking_system = ? AND as_of <= ?', [$system, sprintf('%04d-01-15', $season)])['d']
                ?? $this->db->fetch('SELECT MIN(as_of) AS d FROM pdc_ranking_history WHERE ranking_system = ? AND as_of <= ?', [$system, sprintf('%04d-12-31', $season)])['d'];
            if ($asOf === null) {
                continue;
            }
            $rows = $this->db->fetchAll(
                'SELECT cp.id AS player_id, h.amount FROM pdc_ranking_history h
                 JOIN career_players cp ON cp.pdc_player_id = h.player_id AND cp.career_id = ?
                 WHERE h.ranking_system = ? AND h.as_of = ? AND h.amount IS NOT NULL AND h.amount > 0',
                [$careerId, $system, $asOf]
            );
            // Na startu sezóny platí celý zveřejněný snímek; díly pak odpadávají měsíc po měsíci (první v lednu).
            $eve = GameDate::addDays($start, -1);
            foreach ($rows as $r) {
                $slice = round((float) $r['amount'] / $months, 2);
                $rest = (float) $r['amount'] - $slice * ($months - 1);
                for ($k = 0; $k < $months; $k++) {
                    $expires = GameDate::of($start)->modify('+' . $k . ' months')->modify('+14 days')->format('Y-m-d');
                    $this->credit($careerId, (int) $r['player_id'], null, $system, 'reference_opening', $k === $months - 1 ? $rest : $slice,
                        $eve, $expires, 'ref:' . $system . ':' . $r['player_id'] . ':' . $k);
                }
            }
            $this->recompute($careerId, $system, $start);
            $count += count($rows);
        }

        return $count;
    }
}
