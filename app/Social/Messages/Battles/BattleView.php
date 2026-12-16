<?php

declare(strict_types=1);

namespace App\Social\Messages\Battles;

/** Výzva pro klienta z pohledu hráče: efektivní stav, role a povolené akce. */
final class BattleView
{
    /** Naplánovaný zápas jde spustit tolik sekund před začátkem. */
    public const START_EARLY = 900;

    /**
     * @param array<string, mixed> $battle řádek social_battles
     * @param callable(int): array<string, mixed> $user hráč pro klienta podle id
     * @return array<string, mixed>
     */
    public static function present(array $battle, int $viewer, callable $user, ?int $now = null): array
    {
        $now ??= time();
        $status = self::status($battle, $now);
        $challengerId = (int) $battle['challenger_id'];
        $opponentId = (int) $battle['opponent_id'];
        $role = $viewer === $challengerId ? 'challenger' : ($viewer === $opponentId ? 'opponent' : 'viewer');
        $rules = self::rules($battle);
        $result = self::result($battle);

        return [
            'battleId' => (string) $battle['uuid'],
            'status' => $status,
            'role' => $role,
            'challenger' => $user($challengerId),
            'opponent' => $user($opponentId),
            'rules' => $rules,
            'title' => self::title($rules),
            'scheduledAt' => self::iso($battle['scheduled_at'] ?? null),
            'expiresAt' => self::iso($battle['expires_at'] ?? null),
            'matchId' => $status === 'in_progress' || $status === 'completed' ? ($battle['match_public_id'] ?? null) : null,
            'hostRole' => (int) ($battle['host_id'] ?? 0) === 0 ? null : ((int) $battle['host_id'] === $challengerId ? 'challenger' : 'opponent'),
            'result' => $result === null ? null : self::publicResult($result, $challengerId, $opponentId),
            'actions' => $role === 'viewer' ? [] : self::actions($battle, $status, $viewer, $now),
            'updatedAt' => self::iso($battle['updated_at'] ?? null),
        ];
    }

    /** Stav s ohledem na čas: otevřená výzva po termínu je `expired`, i když ji úklid ještě nepřepsal. */
    public static function status(array $battle, ?int $now = null): string
    {
        $now ??= time();
        $status = (string) $battle['status'];
        if (in_array($status, ['pending', 'accepted', 'scheduled'], true) && strtotime((string) $battle['expires_at'] . ' UTC') <= $now) {
            return 'expired';
        }

        return $status;
    }

    /** @return list<string> */
    public static function actions(array $battle, string $status, int $viewer, int $now): array
    {
        $challenger = $viewer === (int) $battle['challenger_id'];
        return match ($status) {
            'pending' => $challenger ? ['cancel'] : ['accept', 'decline'],
            'accepted' => ['start', 'cancel'],
            'scheduled' => self::startable($battle, $now) ? ['start', 'cancel'] : ['cancel'],
            'in_progress' => (int) ($battle['host_id'] ?? 0) === $viewer ? ['open'] : ['join'],
            'completed', 'declined', 'cancelled', 'expired' => ['rematch'],
            default => [],
        };
    }

    public static function startable(array $battle, int $now): bool
    {
        $at = $battle['scheduled_at'] ?? null;

        return $at === null || strtotime((string) $at . ' UTC') - self::START_EARLY <= $now;
    }

    /** @return array{startingScore:int,outRule:string,legsToWin:int,setsToWin:int,format:string} */
    public static function rules(array $battle): array
    {
        $raw = json_decode((string) $battle['rules'], true);
        $raw = is_array($raw) ? $raw : [];

        return [
            'startingScore' => (int) ($raw['startingScore'] ?? 501),
            'outRule' => (string) ($raw['outRule'] ?? 'double'),
            'legsToWin' => (int) ($raw['legsToWin'] ?? 1),
            'setsToWin' => (int) ($raw['setsToWin'] ?? 1),
            'format' => (string) ($raw['format'] ?? 'firstTo'),
        ];
    }

    /** „501 · First to 3 legy“ / „501 · Best of 5 setů“. @param array<string, mixed> $rules */
    public static function title(array $rules): string
    {
        $sets = (int) $rules['setsToWin'] > 1;
        $count = $sets ? (int) $rules['setsToWin'] : (int) $rules['legsToWin'];
        $best = $rules['format'] === 'bestOf';
        $n = $best ? $count * 2 - 1 : $count;
        $unit = $sets ? self::plural($n, 'set', 'sety', 'setů') : self::plural($n, 'leg', 'legy', 'legů');
        $out = ['double' => '', 'straight' => ' · Straight out', 'master' => ' · Master out'][$rules['outRule']] ?? '';

        return $rules['startingScore'] . ' · ' . ($best ? 'Best of ' : 'First to ') . $n . ' ' . $unit . $out;
    }

    /** @return array<string, mixed>|null */
    public static function result(array $battle): ?array
    {
        $raw = $battle['result'] ?? null;
        $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;

        return is_array($data) ? $data : null;
    }

    /** Výsledek uložený podle users.id → podle rolí (klient id nevidí). @param array<string, mixed> $result */
    private static function publicResult(array $result, int $challengerId, int $opponentId): array
    {
        $players = is_array($result['players'] ?? null) ? $result['players'] : [];
        $winner = (int) ($result['winnerId'] ?? 0);

        return [
            'winner' => $winner === $challengerId ? 'challenger' : ($winner === $opponentId ? 'opponent' : null),
            'forfeit' => (bool) ($result['forfeit'] ?? false),
            'challenger' => $players[(string) $challengerId] ?? null,
            'opponent' => $players[(string) $opponentId] ?? null,
            'finishedAt' => $result['finishedAt'] ?? null,
        ];
    }

    private static function iso(mixed $dateTime): ?string
    {
        if (!is_string($dateTime) || $dateTime === '') {
            return null;
        }

        return gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($dateTime . ' UTC'));
    }

    private static function plural(int $n, string $one, string $few, string $many): string
    {
        return $n === 1 ? $one : ($n >= 2 && $n <= 4 ? $few : $many);
    }
}
