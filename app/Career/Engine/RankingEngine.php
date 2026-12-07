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

        // PDC počítá okno v týdnech: světový žebříček 104 týdnů, ProTour 52 týdnů (rok = 52 týdnů)
        return GameDate::of($earnedOn)->modify('+' . self::windowWeeks($rule) . ' weeks')->format('Y-m-d');
    }

    /** @param array<string, mixed> $rule */
    public static function windowWeeks(array $rule): int
    {
        return 52 * (int) $rule['window_years'];
    }

    /** Posun termínu, nad který se turnaj bere jako přesunutý a peníze platí do výročí (pravidlo PDC). */
    public const CALENDAR_SHIFT_DAYS = 92;

    /**
     * Obhajoba prize money jako v PDC: peníze z turnaje vypadnou z klouzavého žebříčku s koncem
     * stejného turnaje o okno později (světový žebříček o 104 týdnů, ProTour o 52 týdnů), ne k přesnému konci okna.
     * Hráč je tak „obhajuje“: po skončení turnaje stará částka zmizí a nová přibude najednou.
     * Během turnaje (nasazení, los) stará částka ještě platí, stejně jako v oficiálním žebříčku PDC.
     *
     * Když stejný turnaj v kalendáři není (nehraje se, byl zrušen) nebo se v kalendáři výrazně posunul,
     * platí peníze celé okno od výhry (104 nebo 52 týdnů), jako to PDC dělá u turnajů, které z kalendáře vypadnou nebo změní termín.
     * Úvodní referenční částky (bez turnaje) se nemění. Idempotentní, volá se po otevření sezóny a každý měsíc.
     *
     * @return int počet upravených dvojic turnaj–žebříček
     */
    public function alignToCorrespondingEvents(int $careerId): int
    {
        $rolling = array_filter($this->rules(), static fn (array $r): bool => $r['window_type'] === 'rolling_years' && (int) $r['window_years'] > 0);
        if ($rolling === []) {
            return 0;
        }
        $tournaments = $this->tournamentsWithKeys($careerId);
        // Stejný turnaj v jiné sezóně: podle edice PDC (turnaj + pořadí v sérii), jinak podle názvu bez letopočtu
        $ends = [];
        foreach ($tournaments as $t) {
            if ($t['status'] !== 'cancelled') {
                $ends[$t['key'] . '@' . $t['season']] ??= (string) $t['end_date'];
            }
        }
        $credited = $this->db->fetchAll(
            'SELECT career_tournament_id, ranking_system, MIN(earned_on) AS earned_on, MIN(expires_on) AS expires_on, COUNT(DISTINCT expires_on) AS variants
             FROM career_ranking_transactions
             WHERE career_id = ? AND career_tournament_id IS NOT NULL AND ranking_system IN (' . implode(', ', array_fill(0, count($rolling), '?')) . ')
             GROUP BY career_tournament_id, ranking_system',
            array_merge([$careerId], array_keys($rolling))
        );
        $byId = array_column($tournaments, null, 'id');
        $changed = 0;
        foreach ($credited as $c) {
            $t = $byId[$c['career_tournament_id']] ?? null;
            if ($t === null) {
                continue;
            }
            $system = (string) $c['ranking_system'];
            $earned = (string) $c['earned_on'];
            $anniversary = (string) $this->expiresOn($system, $earned, (int) $t['season']);
            $expires = $anniversary;
            $next = $ends[$t['key'] . '@' . ((int) $t['season'] + (int) $rolling[$system]['window_years'])] ?? null;
            if ($next !== null && $next > $earned && abs(GameDate::diffDays($next, $anniversary)) <= self::CALENDAR_SHIFT_DAYS) {
                $expires = $next;
            }
            if ((int) $c['variants'] === 1 && $c['expires_on'] === $expires) {
                continue;
            }
            $this->db->query(
                'UPDATE career_ranking_transactions SET expires_on = ? WHERE career_id = ? AND career_tournament_id = ? AND ranking_system = ?',
                [$expires, $careerId, (int) $t['id'], $system]
            );
            $changed++;
        }

        return $changed;
    }

    /**
     * Prize money, kterou hráči u turnaje obhajují: co získali u stejného turnaje před oknem žebříčku
     * a co se s koncem tohoto turnaje ze žebříčku odečte.
     *
     * @return array<int, float> career_player_id => částka
     */
    public function defending(int $careerId, int $tournamentId, string $system = 'pdc_order_of_merit'): array
    {
        $t = $this->db->fetch('SELECT end_date FROM career_tournaments WHERE id = ? AND career_id = ?', [$tournamentId, $careerId]);
        if ($t === null) {
            return [];
        }
        $out = [];
        foreach ($this->db->fetchAll(
            'SELECT career_player_id, SUM(amount) AS total FROM career_ranking_transactions
             WHERE career_id = ? AND ranking_system = ? AND career_tournament_id IS NOT NULL AND career_tournament_id <> ? AND expires_on = ?
             GROUP BY career_player_id',
            [$careerId, $system, $tournamentId, $t['end_date']]
        ) as $r) {
            $out[(int) $r['career_player_id']] = (float) $r['total'];
        }

        return $out;
    }

    /**
     * Co jeden hráč obhajuje, po turnajích: turnaj, se kterým mu peníze z dřívějšího ročníku odpadnou.
     * Jen peníze, které skutečně odpadnou s koncem stejného turnaje (ne k výročí).
     *
     * @return array<int, array{amount:float, result:?string, season:int, tournament_id:int}> career_tournament_id => obhajoba
     */
    public function defendingFor(int $careerId, int $playerId, string $system = 'pdc_order_of_merit'): array
    {
        $years = (int) ($this->rules()[$system]['window_years'] ?? 0);
        if ($years <= 0 || ($this->rules()[$system]['window_type'] ?? '') !== 'rolling_years') {
            return [];
        }
        $won = $this->db->fetchAll(
            'SELECT career_tournament_id, MIN(expires_on) AS expires_on, SUM(amount) AS total,
                    MAX(IF(result_key = \'night_winner_bonus\', NULL, result_key)) AS result_key
             FROM career_ranking_transactions
             WHERE career_id = ? AND career_player_id = ? AND ranking_system = ? AND career_tournament_id IS NOT NULL AND expires_on IS NOT NULL
             GROUP BY career_tournament_id',
            [$careerId, $playerId, $system]
        );
        if ($won === []) {
            return [];
        }
        $tournaments = $this->tournamentsWithKeys($careerId);
        $byId = array_column($tournaments, null, 'id');
        $byKey = [];
        foreach ($tournaments as $t) {
            $byKey[$t['key'] . '@' . $t['season'] . '@' . $t['end_date']] ??= (int) $t['id'];
        }
        $out = [];
        foreach ($won as $w) {
            $t = $byId[$w['career_tournament_id']] ?? null;
            $next = $t !== null ? ($byKey[$t['key'] . '@' . ((int) $t['season'] + $years) . '@' . $w['expires_on']] ?? null) : null;
            if ($next !== null) {
                $out[$next] = ['amount' => (float) $w['total'], 'result' => $w['result_key'], 'season' => (int) $t['season'], 'tournament_id' => (int) $t['id']];
            }
        }

        return $out;
    }

    /** @return list<array<string, mixed>> turnaje kariéry s klíčem „stejného turnaje“ napříč sezónami */
    private function tournamentsWithKeys(int $careerId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT t.id, t.season, t.name, t.start_date, t.end_date, t.status, e.tournament_id AS pdc_tournament_id, e.series, e.edition_no
             FROM career_tournaments t LEFT JOIN pdc_tournament_editions e ON e.id = t.pdc_edition_id
             WHERE t.career_id = ?',
            [$careerId]
        );
        foreach ($rows as &$r) {
            $r['key'] = self::eventKey($r);
        }

        return $rows;
    }

    /** @param array<string, mixed> $t */
    private static function eventKey(array $t): string
    {
        if ($t['pdc_tournament_id'] !== null) {
            return 'pdc:' . $t['pdc_tournament_id'] . ':' . ($t['series'] ?? '') . ':' . $t['edition_no'];
        }

        return 'name:' . mb_strtolower(trim((string) preg_replace('/\s+(19|20)\d{2}$/', '', (string) $t['name'])));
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
    public function standings(int $careerId, string $system, string $date, ?string $validOn = null): array
    {
        $rows = $this->db->fetchAll(
            'SELECT t.career_player_id, SUM(t.amount) AS total
             FROM career_ranking_transactions t JOIN career_players p ON p.id = t.career_player_id
             WHERE t.career_id = ? AND t.ranking_system = ? AND t.earned_on <= ? AND (t.expires_on IS NULL OR t.expires_on > ?) AND p.status = \'active\'
             GROUP BY t.career_player_id HAVING total > 0
             ORDER BY total DESC, t.career_player_id',
            [$careerId, $system, $date, $validOn ?? $date]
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

    /**
     * Kde hráč v žebříčku je teď a kde bude po skončení turnaje, když už nic dalšího nezíská
     * (odpadnou obhajované peníze i vše ostatní, co do konce turnaje vyprší).
     *
     * @return array{position_now:?int, amount_now:float, position_after:?int, amount_after:float}
     */
    public function defenceProjection(int $careerId, int $playerId, string $system, string $today, string $endDate): array
    {
        $find = static function (array $rows) use ($playerId): array {
            foreach ($rows as $r) {
                if ($r['player_id'] === $playerId) {
                    return [$r['position'], $r['amount']];
                }
            }

            return [null, 0.0];
        };
        [$now, $amountNow] = $find($this->standings($careerId, $system, $today));
        [$after, $amountAfter] = $find($this->standings($careerId, $system, $today, max($today, $endDate)));

        return ['position_now' => $now, 'amount_now' => $amountNow, 'position_after' => $after, 'amount_after' => $amountAfter];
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
