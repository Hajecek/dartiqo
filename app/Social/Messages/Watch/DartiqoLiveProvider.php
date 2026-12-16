<?php

declare(strict_types=1);

namespace App\Social\Messages\Watch;

use App\Core\Database;
use App\Social\SocialPeople;

/**
 * Živé zápasy hráčů Dartiqo z hlavní DB (jen čtení):
 *  - online X01 (`matches.kind = online`, stav ve `state`, posouvá ho jen server),
 *  - živý přenos lokálního zápasu (`matches.status = live`, snímek v `log.board`).
 * Sdílet smí jen hráč, který v zápase hraje (cizí zápas nikdo nesdílí).
 */
final class DartiqoLiveProvider implements WatchProvider
{
    /** Živý přenos bez aktualizace déle než tohle už „neběží“. */
    private const STALE_SECONDS = 45 * 60;

    public function __construct(private readonly Database $main, private readonly SocialPeople $people)
    {
    }

    public function source(): string
    {
        return 'dartiqo';
    }

    public function available(): bool
    {
        return true;
    }

    public function label(): string
    {
        return 'Zápasy na Dartiqo';
    }

    public function shareable(int $viewer): array
    {
        $out = [];
        $online = $this->main->fetchAll(
            "SELECT DISTINCT client_id FROM matches WHERE user_id = ? AND kind = 'online' AND updated_at > UTC_TIMESTAMP() - INTERVAL 3 HOUR",
            [$viewer]
        );
        foreach ($online as $row) {
            $match = $this->match((string) $row['client_id'], $viewer);
            if ($match !== null && in_array($match['status'], ['scheduled', 'live'], true)) {
                $out[] = $match;
            }
        }
        $local = $this->main->fetchAll(
            "SELECT public_id FROM matches WHERE user_id = ? AND kind <> 'online' AND status = 'live' AND player_count >= 2
             AND JSON_EXTRACT(log, '$.board') IS NOT NULL AND updated_at > UTC_TIMESTAMP() - INTERVAL 45 MINUTE ORDER BY updated_at DESC LIMIT 5",
            [$viewer]
        );
        foreach ($local as $row) {
            $match = $this->match((string) $row['public_id'], $viewer);
            if ($match !== null) {
                $out[] = $match;
            }
        }

        return $out;
    }

    public function match(string $ref, int $sharer): ?array
    {
        if (preg_match('/^[a-f0-9]{24}$/', $ref) !== 1) {
            return null;
        }
        $row = $this->main->fetch(
            'SELECT public_id, user_id, kind, status, title, state, rules, log, started_at, updated_at, finished_at FROM matches WHERE public_id = ?',
            [$ref]
        );
        if ($row === null) {
            return null;
        }

        return $row['kind'] === 'online' ? $this->online($row, $sharer) : $this->local($row, $sharer);
    }

    /** @param array<string, mixed> $row @return array<string, mixed>|null */
    private function online(array $row, int $sharer): ?array
    {
        $state = json_decode((string) $row['state'], true);
        $players = is_array($state['players'] ?? null) ? array_values(array_filter($state['players'], 'is_array')) : [];
        $ids = array_map(static fn (array $p): int => (int) ($p['userId'] ?? 0), $players);
        if (!in_array($sharer, $ids, true)) {
            return null;
        }
        $rules = json_decode((string) $row['rules'], true);
        $rules = is_array($rules) ? $rules : [];
        $users = $this->people->users(array_values(array_filter($ids)));
        $side = static function (?array $p) use ($users, $rules): ?array {
            if ($p === null) {
                return null;
            }
            $darts = (int) ($p['darts'] ?? 0);

            return [
                'name' => (string) ($p['name'] ?? ''),
                'player' => $users[(int) ($p['userId'] ?? 0)] ?? null,
                'photo' => null,
                'score' => (int) ($p['remaining'] ?? ($rules['startingScore'] ?? 501)),
                'legs' => (int) ($p['legs'] ?? 0),
                'sets' => (int) ($p['sets'] ?? 0),
                'average' => $darts > 0 ? round((int) ($p['points'] ?? 0) / $darts * 3, 2) : null,
                'darts' => $darts,
            ];
        };
        $status = match ((string) $row['status']) {
            'lobby' => 'scheduled',
            'live' => 'live',
            'finished' => 'finished',
            default => 'unavailable',
        };
        $winner = is_int($state['winner'] ?? null) ? ((int) $state['winner'] === 0 ? 'home' : 'away') : null;
        $legs = (int) ($rules['legsToWin'] ?? 1);

        return self::shape([
            'ref' => (string) $row['public_id'],
            'title' => self::rulesTitle($rules),
            'tournament' => 'Dartiqo Online',
            'status' => $status,
            'startsAt' => $row['started_at'] === null ? null : self::iso((string) $row['started_at']),
            'home' => $side($players[0] ?? null),
            'away' => $side($players[1] ?? null),
            'winner' => $status === 'finished' ? $winner : null,
            'format' => ['legsToWin' => $legs, 'setsToWin' => (int) ($rules['setsToWin'] ?? 1)],
            'updatedAt' => self::iso((string) $row['updated_at']),
        ]);
    }

    /** @param array<string, mixed> $row @return array<string, mixed>|null */
    private function local(array $row, int $sharer): ?array
    {
        if ((int) $row['user_id'] !== $sharer) {
            return null;
        }
        $log = json_decode((string) $row['log'], true);
        $board = is_array($log['board'] ?? null) ? $log['board'] : null;
        if ($board === null) {
            return null;
        }
        $players = is_array($board['players'] ?? null) ? array_values(array_filter($board['players'], 'is_array')) : [];
        if (count($players) < 2) {
            return null;
        }
        $owner = $this->people->users([$sharer])[$sharer] ?? null;
        $side = static function (array $p, bool $first) use ($owner): array {
            $score = $p['score'] ?? null;

            return [
                'name' => (string) ($p['name'] ?? ''),
                // Lokální zápas: profil známe jen u majitele zařízení (první hráč), ostatní jsou jména.
                'player' => $first ? $owner : null,
                'photo' => null,
                'score' => is_numeric($score) ? (int) $score : null,
                'legs' => (int) ($p['legs'] ?? 0),
                'sets' => (int) ($p['sets'] ?? 0),
                'average' => isset($p['average']) && (float) $p['average'] > 0 ? round((float) $p['average'], 2) : null,
                'darts' => (int) ($p['darts'] ?? 0),
            ];
        };
        $fresh = strtotime((string) $row['updated_at'] . ' UTC') > time() - self::STALE_SECONDS;
        $status = match (true) {
            $row['status'] === 'finished' => 'finished',
            $row['status'] === 'live' && $fresh => 'live',
            default => 'unavailable',
        };
        $winner = is_int($board['winner'] ?? null) ? ((int) $board['winner'] === 0 ? 'home' : ((int) $board['winner'] === 1 ? 'away' : null)) : null;

        return self::shape([
            'ref' => (string) $row['public_id'],
            'title' => (string) ($board['title'] ?? $row['title'] ?? 'Zápas'),
            'tournament' => 'Dartiqo',
            'status' => $status,
            'startsAt' => $row['started_at'] === null ? null : self::iso((string) $row['started_at']),
            'home' => $side($players[0], true),
            'away' => $side($players[1], false),
            'winner' => $status === 'finished' ? $winner : null,
            'format' => ['legsToWin' => (int) ($board['legsToWin'] ?? 1), 'setsToWin' => (int) ($board['setsToWin'] ?? 1)],
            'updatedAt' => self::iso((string) $row['updated_at']),
        ]);
    }

    /** @param array<string, mixed> $match @return array<string, mixed>|null */
    private static function shape(array $match): ?array
    {
        if ($match['home'] === null || $match['away'] === null) {
            return null;
        }
        $stats = [];
        foreach (['average' => 'Průměr', 'darts' => 'Šipky'] as $key => $label) {
            if ($match['home'][$key] !== null || $match['away'][$key] !== null) {
                $stats[] = ['label' => $label, 'home' => $match['home'][$key], 'away' => $match['away'][$key]];
            }
        }

        return $match + ['source' => 'dartiqo', 'stats' => $stats, 'detailUrl' => null, 'realtime' => true];
    }

    /** @param array<string, mixed> $rules */
    private static function rulesTitle(array $rules): string
    {
        $start = (int) ($rules['startingScore'] ?? 501);
        $legs = (int) ($rules['legsToWin'] ?? 1);
        $sets = (int) ($rules['setsToWin'] ?? 1);
        $format = ($rules['format'] ?? 'firstTo') === 'bestOf' ? 'Best of ' : 'First to ';
        $count = $sets > 1 ? $sets . ' ' . ($sets >= 5 ? 'setů' : 'sety') : $legs . ' ' . ($legs === 1 ? 'leg' : ($legs <= 4 ? 'legy' : 'legů'));

        return $start . ' · ' . $format . $count;
    }

    private static function iso(string $dateTime): string
    {
        return gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($dateTime . ' UTC'));
    }
}
