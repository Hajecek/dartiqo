<?php

declare(strict_types=1);

namespace App\Social\Messages\Duels;

/**
 * Duel pro klienta z pohledu hráče: stav, role, výsledky obou a povolené akce.
 * Skóre soupeře je skryté, dokud hráč sám nedohrál (nebo duel neskončil) – nikdo nehraje „na jistotu“.
 */
final class DuelView
{
    /**
     * @param array<string, mixed> $duel řádek social_duels
     * @param array<int, array<string, mixed>> $attempts [user_id => pokus]
     * @param callable(int): array<string, mixed> $user hráč pro klienta podle id
     * @return array<string, mixed>
     */
    public static function present(array $duel, array $attempts, int $viewer, callable $user, ?int $now = null): array
    {
        $now ??= time();
        $challengerId = (int) $duel['challenger_id'];
        $opponentId = (int) $duel['opponent_id'];
        $role = $viewer === $challengerId ? 'challenger' : ($viewer === $opponentId ? 'opponent' : 'viewer');
        $status = self::status($duel, $now);
        $otherId = $viewer === $challengerId ? $opponentId : $challengerId;
        $mine = $attempts[$viewer] ?? null;
        $ended = $status !== 'open';
        $reveal = $ended || ($mine !== null && $mine['status'] === 'finished');
        $result = json_decode((string) ($duel['result'] ?? 'null'), true);
        $winnerId = is_array($result) ? ($result['winnerId'] ?? null) : null;

        return [
            'duelId' => (string) $duel['uuid'],
            'status' => $status,
            'role' => $role,
            'challenge' => DuelChallenges::info((string) $duel['challenge']),
            'me' => self::line($user($viewer), $mine, true),
            'them' => self::line($user($otherId), $attempts[$otherId] ?? null, $reveal),
            'expiresAt' => self::iso($duel['expires_at'] ?? null),
            'winner' => $status !== 'completed' ? null : (($result['draw'] ?? false) ? 'draw' : ($winnerId === null ? null : ((int) $winnerId === $viewer ? 'me' : 'them'))),
            'walkover' => (bool) ($result['walkover'] ?? false),
            'actions' => $role === 'viewer' ? [] : self::actions($duel, $status, $viewer, $mine, $attempts[$otherId] ?? null),
            'updatedAt' => self::iso($duel['updated_at'] ?? null),
        ];
    }

    /** Otevřený duel po termínu je `expired`, než ho úklid uzavře (pak `completed`, pokud někdo dohrál). */
    public static function status(array $duel, ?int $now = null): string
    {
        $status = (string) $duel['status'];

        return $status === 'open' && strtotime((string) $duel['expires_at'] . ' UTC') <= ($now ?? time()) ? 'expired' : $status;
    }

    /**
     * @param array<string, mixed>|null $mine
     * @param array<string, mixed>|null $theirs
     * @return list<string>
     */
    private static function actions(array $duel, string $status, int $viewer, ?array $mine, ?array $theirs): array
    {
        if ($status !== 'open') {
            return $status === 'completed' ? ['rematch', 'share'] : ['rematch'];
        }
        $out = [];
        if ($mine === null) {
            $out[] = 'play';
        } elseif ($mine['status'] === 'playing') {
            $out[] = 'continue';
        }
        if ($mine === null && $viewer === (int) $duel['opponent_id']) {
            $out[] = 'decline';
        }
        if ($viewer === (int) $duel['challenger_id'] && $theirs === null) {
            $out[] = 'cancel';
        }

        return $out;
    }

    /**
     * Stav hráče: none / playing / finished. Hodnota jen když ji smí divák vidět.
     *
     * @param array<string, mixed> $player
     * @param array<string, mixed>|null $attempt
     * @return array<string, mixed>
     */
    private static function line(array $player, ?array $attempt, bool $reveal): array
    {
        $state = $attempt === null ? null : json_decode((string) ($attempt['state'] ?? 'null'), true);
        $progress = $attempt === null ? 'none' : (string) $attempt['status'];
        $show = $reveal && is_array($state);

        return [
            'player' => $player,
            'progress' => $progress,
            'hidden' => !$reveal && $attempt !== null,
            'value' => $show ? (int) $state['value'] : null,
            'display' => $show ? (string) $state['display'] : null,
            'darts' => $show ? (int) $state['darts'] : null,
        ];
    }

    private static function iso(mixed $datetime): ?string
    {
        return $datetime === null ? null : gmdate('Y-m-d\TH:i:s\Z', (int) strtotime((string) $datetime . ' UTC'));
    }
}
