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
     * Výchozí stav PDC Order of Merit z referenčních dat: částka z žebříčku k datu se rozloží na dvě poloviny,
     * které vyprší postupně za 1 a 2 roky (dvouleté okno). Přibližné, protože rozpis po turnajích není k dispozici.
     */
    public function seedFromReference(int $careerId, int $season): int
    {
        $asOf = $this->db->fetch(
            'SELECT MAX(as_of) AS d FROM pdc_ranking_history WHERE ranking_system = \'pdc_order_of_merit\' AND as_of < ?',
            [sprintf('%04d-12-31', $season)]
        )['d'] ?? null;
        if ($asOf === null) {
            return 0;
        }
        $rows = $this->db->fetchAll(
            'SELECT cp.id AS player_id, h.amount FROM pdc_ranking_history h
             JOIN career_players cp ON cp.pdc_player_id = h.player_id AND cp.career_id = ?
             WHERE h.ranking_system = \'pdc_order_of_merit\' AND h.as_of = ? AND h.amount IS NOT NULL',
            [$careerId, $asOf]
        );
        $start = sprintf('%04d-01-01', $season);
        foreach ($rows as $r) {
            $half = round((float) $r['amount'] / 2, 2);
            $this->credit($careerId, (int) $r['player_id'], null, 'pdc_order_of_merit', 'reference_opening', $half, GameDate::addDays($start, -1), GameDate::addDays($start, 365), 'ref:' . $r['player_id'] . ':a');
            $this->credit($careerId, (int) $r['player_id'], null, 'pdc_order_of_merit', 'reference_opening', (float) $r['amount'] - $half, GameDate::addDays($start, -1), GameDate::addDays($start, 730), 'ref:' . $r['player_id'] . ':b');
        }
        $this->recompute($careerId, 'pdc_order_of_merit', $start);

        return count($rows);
    }
}
