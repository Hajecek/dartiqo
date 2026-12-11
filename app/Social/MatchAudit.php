<?php

declare(strict_types=1);

namespace App\Social;

/**
 * Kontrola lokálního zápasu před započítáním do výzvy. Statistiky počítá server z návštěv
 * (průměr = body / počet šipek, šipky na leg z počtu šipek), takže stačí ověřit návštěvy hráče:
 * skóre, šipky (počet i součet), řetěz zbývajících bodů mezi návštěvami a zavření.
 * Režimy mimo X01 nemají co kontrolovat (výhru tam hlídá ChallengeRecorder přes result).
 */
final class MatchAudit
{
    /** Skóre, které třemi šipkami hodit nejde. */
    private const IMPOSSIBLE = [163, 166, 169, 172, 173, 175, 176, 178, 179];

    /** @param array<string, mixed> $log log zápasu z tabulky matches */
    public function trusted(array $log, int $player): bool
    {
        $config = $log['config'] ?? null;
        $players = $log['players'] ?? null;
        $visits = $log['visits'] ?? null;
        if (!is_array($config) || !is_array($players) || !is_array($visits) || !is_array($players[$player] ?? null)) {
            return false;
        }
        if (($config['mode'] ?? null) !== 'x01') {
            return true;
        }
        $me = $players[$player];
        $handicap = is_array($me['handicap'] ?? null) ? $me['handicap'] : [];
        $start = $handicap['startingScore'] ?? $config['startingScore'] ?? null;
        $outRule = $handicap['outRule'] ?? $config['outRule'] ?? 'double';
        $doubleIn = (bool) ($handicap['doubleIn'] ?? $config['doubleIn'] ?? false);
        if (!is_int($start)) {
            return false;
        }

        $left = [];
        foreach ($visits as $visit) {
            if (!is_array($visit) || ($visit['player'] ?? null) !== $player) {
                continue;
            }
            if (!$this->visit($visit, $left, $start, (string) $outRule, $doubleIn)) {
                return false;
            }
        }

        if (($me['result'] ?? null) === 'won') {
            $last = end($visits);
            if (!is_array($last) || ($last['player'] ?? null) !== $player || ($last['checkout'] ?? false) !== true) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string, mixed> $visit
     * @param array<int, int> $left zbývající body hráče podle legu (po poslední návštěvě)
     */
    private function visit(array $visit, array &$left, int $start, string $outRule, bool $doubleIn): bool
    {
        $score = $visit['score'] ?? null;
        $before = $visit['before'] ?? null;
        $after = $visit['after'] ?? null;
        $leg = $visit['leg'] ?? null;
        $darts = $visit['darts'] ?? [];
        if (!is_int($score) || !is_int($before) || !is_int($after) || !is_int($leg) || !is_array($darts)) {
            return false;
        }
        if ($score < 0 || $score > 180 || in_array($score, self::IMPOSSIBLE, true)) {
            return false;
        }
        // Řetěz: první návštěva legu začíná na startu, další tam, kde předchozí skončila. Po zavření se v legu nehází.
        $expected = $left[$leg] ?? $start;
        if ($before !== $expected || $expected === 0) {
            return false;
        }
        $bust = ($visit['bust'] ?? false) === true;
        $checkout = ($visit['checkout'] ?? false) === true;
        // U nahraného logu MatchStats dopočítá before ze zbytku a skóre, takže tohle jen hlídá tvar
        // (bust bez bodů, nezakázaný zbytek). Skutečnou ochranou je řetěz výše a součet šipek níže.
        if ($bust) {
            if ($score !== 0 || $after !== $before || $checkout) {
                return false;
            }
        } elseif ($after !== $before - $score || $after < 0 || ($after === 1 && $outRule !== 'straight')) {
            return false;
        }
        if ($checkout !== ($after === 0)) {
            return false;
        }

        $points = [];
        foreach ($darts as $label) {
            $dart = is_string($label) ? self::dart($label) : null;
            if ($dart === null) {
                return false;
            }
            $points[] = $dart;
        }
        // Aplikace uloží kratší návštěvu jen při bustu nebo zavření; jinak má vždy 3 šipky
        // (i zadání součtem doplní MISS). Kratší návštěva by uměle zvedla průměr.
        $count = count($points);
        if ($count < 1 || $count > 3 || (!$bust && !$checkout && $count !== 3)) {
            return false;
        }
        // Součet šipek platí i pro zadání součtem: aplikace ukládá skutečnou cestu doplněnou MISS.
        if (!$bust && self::credited($points, $doubleIn && $before === $start) !== $score) {
            return false;
        }
        if ($checkout) {
            $closing = $points[count($points) - 1];
            $allowed = match ($outRule) {
                'double' => $closing[1] === 2,
                'master' => $closing[1] >= 2,
                default => true,
            };
            if (!$allowed) {
                return false;
            }
        }
        $left[$leg] = $after;

        return true;
    }

    /**
     * Body návštěvy. Při double-in před otevřením se počítá až od prvního doublu.
     *
     * @param list<array{0: int, 1: int}> $darts [hodnota pole, násobek]
     */
    private static function credited(array $darts, bool $waitForDouble): int
    {
        $sum = 0;
        $open = !$waitForDouble;
        foreach ($darts as [$value, $multiplier]) {
            $open = $open || $multiplier === 2;
            if ($open) {
                $sum += $value * $multiplier;
            }
        }

        return $sum;
    }

    /** @return array{0: int, 1: int}|null [hodnota pole, násobek] ze štítku MISS, 25, BULL, S20, D16, T19 */
    private static function dart(string $label): ?array
    {
        if ($label === 'MISS') {
            return [0, 1];
        }
        if ($label === '25') {
            return [25, 1];
        }
        if ($label === 'BULL') {
            return [25, 2];
        }
        if (preg_match('/^([SDT])([1-9]|1\d|20)$/', $label, $m) !== 1) {
            return null;
        }

        return [(int) $m[2], ['S' => 1, 'D' => 2, 'T' => 3][$m[1]]];
    }
}
