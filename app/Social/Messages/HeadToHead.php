<?php

declare(strict_types=1);

namespace App\Social\Messages;

use App\Core\Database;

/**
 * Head to Head dvou hráčů ze skutečně dohraných online zápasů (šipky počítal server).
 * Zápas = dva řádky v matches se stejným client_id (každý hráč má svůj, s vlastním logem).
 * Lokální zápasy se nepočítají: druhý hráč v nich není ověřený účet.
 */
final class HeadToHead
{
    private const TREND = 20;
    public const PAGE = 20;

    public function __construct(private readonly Database $main)
    {
    }

    /**
     * @return array<string, mixed> z pohledu `$me`: souhrn, série, vývoj průměru a první stránka historie
     */
    public function between(int $me, int $them, int $offset = 0): array
    {
        $rows = $this->rows($me, $them);
        $mine = MatchLogStats::empty();
        $theirs = MatchLogStats::empty();
        $history = [];
        $streak = ['holder' => null, 'length' => 0];
        $longest = ['holder' => null, 'length' => 0];
        $run = ['holder' => null, 'length' => 0];
        foreach ($rows as $row) {
            $a = MatchLogStats::owner($row['logMe']);
            $b = MatchLogStats::owner($row['logThem']);
            if ($a === null || $b === null) {
                continue;
            }
            $iWon = $row['resultMe'] === 'won';
            $mine = MatchLogStats::add($mine, $a, $iWon);
            $theirs = MatchLogStats::add($theirs, $b, !$iWon);
            $holder = $iWon ? 'me' : 'them';
            $run = $run['holder'] === $holder ? ['holder' => $holder, 'length' => $run['length'] + 1] : ['holder' => $holder, 'length' => 1];
            if ($run['length'] > $longest['length']) {
                $longest = $run;
            }
            $history[] = [
                'matchId' => $row['clientId'],
                'finishedAt' => $row['finishedAt'],
                'title' => MatchLogStats::title($row['logMe']),
                'ranked' => $row['ranked'],
                'winner' => $holder,
                'forfeit' => ($row['logMe']['forfeit'] ?? false) === true || ($row['logThem']['forfeit'] ?? false) === true,
                'me' => self::line($a),
                'them' => self::line($b),
            ];
        }
        $streak = $run;
        $trend = array_map(static fn (array $h): array => ['at' => $h['finishedAt'], 'me' => $h['me']['average'], 'them' => $h['them']['average']], array_slice($history, -self::TREND));
        $history = array_reverse($history);
        $page = array_slice($history, max(0, $offset), self::PAGE);

        return [
            'total' => $mine['matches'],
            'me' => MatchLogStats::finish($mine),
            'them' => MatchLogStats::finish($theirs),
            'streak' => $streak,
            'longestStreak' => $longest,
            'trend' => $trend,
            'history' => $page,
            'nextOffset' => $offset + self::PAGE < count($history) ? $offset + self::PAGE : null,
        ];
    }

    /** @param array<string, mixed> $line @return array<string, mixed> */
    private static function line(array $line): array
    {
        return [
            'legs' => $line['legsWon'],
            'sets' => $line['setsWon'],
            'average' => $line['darts'] > 0 ? round($line['points'] / $line['darts'] * 3, 2) : null,
            'scores180' => $line['scores180'],
            'bestCheckout' => $line['bestCheckout'],
        ];
    }

    /** @return list<array<string, mixed>> chronologicky (nejstarší první) */
    private function rows(int $me, int $them): array
    {
        $rows = $this->main->fetchAll(
            "SELECT a.client_id, a.finished_at, a.ranked, a.result AS result_me, a.log AS log_me, b.result AS result_them, b.log AS log_them
             FROM matches a
             JOIN matches b ON b.user_id = ? AND b.client_id = a.client_id AND b.kind = 'online'
             WHERE a.user_id = ? AND a.kind = 'online' AND a.status IN ('finished', 'abandoned') AND b.status IN ('finished', 'abandoned')
               AND (a.result = 'won' OR b.result = 'won') AND a.finished_at IS NOT NULL
             ORDER BY a.finished_at ASC, a.id ASC",
            [$them, $me]
        );
        $out = [];
        foreach ($rows as $row) {
            $logMe = json_decode((string) $row['log_me'], true);
            $logThem = json_decode((string) $row['log_them'], true);
            if (!is_array($logMe) || !is_array($logThem)) {
                continue;
            }
            $out[] = [
                'clientId' => (string) $row['client_id'],
                'finishedAt' => gmdate('Y-m-d\TH:i:s\Z', (int) strtotime((string) $row['finished_at'] . ' UTC')),
                'ranked' => (int) $row['ranked'] === 1,
                'resultMe' => (string) $row['result_me'],
                'logMe' => $logMe,
                'logThem' => $logThem,
            ];
        }

        return $out;
    }
}
