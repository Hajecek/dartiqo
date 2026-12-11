<?php

declare(strict_types=1);

namespace App\Social;

use Throwable;

/**
 * Započítá dohraný zápas do výzev, kterých se hráč účastní. Volá se po nahrání lokálního zápasu
 * a po dohrání online zápasu. Nikdy nevyhodí chybu: zápas se uloží, i když výzvy selžou.
 */
final class ChallengeRecorder
{
    /** Disciplíny, kde se hodnoty zápasů sčítají. */
    public const SUMS = ['oneEighties', 'wins'];

    public function __construct(
        private readonly SocialMatchReader $matches,
        private readonly MatchAudit $audit,
        private readonly SocialChallenges $challenges,
    ) {
    }

    public function recordMatch(int $userId, string $clientId): void
    {
        try {
            $match = $this->matches->finished($userId, $clientId);
            if ($match === null) {
                return;
            }
            $player = self::player($match['log'], $userId);
            if ($player === null) {
                return;
            }
            $trusted = null;
            foreach ($this->challenges->activeFor($userId, $match['finishedAt']) as $challenge) {
                $value = self::value((string) $challenge['discipline'], $match['log'], $player);
                if ($value === null) {
                    continue;
                }
                // Online zápas počítal server, lokální musí projít kontrolou.
                $trusted ??= $match['kind'] === 'online' || $this->audit->trusted($match['log'], $player);
                if (!$trusted) {
                    return;
                }
                try {
                    $this->challenges->record($challenge, $userId, $clientId, $value, $match['finishedAt']);
                } catch (Throwable $e) {
                    error_log('ChallengeRecorder: výzva ' . $challenge['post_id'] . ', zápas ' . $clientId . ': ' . $e->getMessage());
                }
            }
        } catch (Throwable $e) {
            error_log('ChallengeRecorder: zápas ' . $clientId . ': ' . $e->getMessage());
        }
    }

    /**
     * Hodnota zápasu pro disciplínu, nebo null, když se zápas do disciplíny nepočítá.
     * Statistické disciplíny: X01 od 501 bez handicapu. Výhry: aspoň 2 hráči, bez bota a ghosta.
     *
     * @param array<string, mixed> $log
     */
    public static function value(string $discipline, array $log, int $player): ?float
    {
        $me = $log['players'][$player] ?? null;
        $config = $log['config'] ?? null;
        if (!is_array($me) || !is_array($config)) {
            return null;
        }
        if ($discipline === 'wins') {
            $players = (array) ($log['players'] ?? []);
            $kinds = array_map(static fn (mixed $p): mixed => is_array($p) ? ($p['kind'] ?? null) : null, $players);
            $cheap = in_array('bot', $kinds, true) || in_array('ghost', $kinds, true) || ($log['ghost'] ?? null) !== null;

            return count($players) >= 2 && !$cheap && ($me['result'] ?? null) === 'won' ? 1.0 : null;
        }
        $handicap = is_array($me['handicap'] ?? null) ? array_filter($me['handicap'], static fn (mixed $v): bool => $v !== null) : [];
        if (($config['mode'] ?? null) !== 'x01' || ($config['startingScore'] ?? null) !== 501 || $handicap !== []) {
            return null;
        }
        $stats = is_array($me['stats'] ?? null) ? $me['stats'] : [];
        $raw = match ($discipline) {
            'average' => $stats['average'] ?? null,
            'oneEighties' => $stats['scores180'] ?? null,
            'checkout' => $stats['bestCheckout'] ?? null,
            'legDarts' => $stats['bestLegDarts'] ?? null,
            default => null,
        };
        if (!is_int($raw) && !is_float($raw)) {
            return null;
        }
        $value = round((float) $raw, 2);

        return $value > 0 ? $value : null;
    }

    /**
     * Pozice hráče v logu: ten, kdo je u svého řádku vlastníkem (owner) s jeho userId.
     *
     * @param array<string, mixed> $log
     */
    private static function player(array $log, int $userId): ?int
    {
        foreach ((array) ($log['players'] ?? []) as $index => $p) {
            if (is_array($p) && ($p['kind'] ?? null) === 'owner' && (int) ($p['userId'] ?? 0) === $userId) {
                return (int) $index;
            }
        }

        return null;
    }
}
