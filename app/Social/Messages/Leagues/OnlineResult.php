<?php

declare(strict_types=1);

namespace App\Social\Messages\Leagues;

use App\Core\Database;
use App\Social\Messages\Battles\BattleService;

/** Výsledek dohraného online zápasu dvou hráčů z řádků `matches` hlavní DB (zapisuje je jen server). */
final class OnlineResult
{
    /** @return array{winnerId: int, forfeit: bool, finishedAt: ?string, players: array<string, array<string, mixed>>}|null */
    public static function read(Database $main, string $publicId, int $a, int $b): ?array
    {
        $rows = $main->fetchAll(
            "SELECT user_id, status, result, finished_at, log FROM matches
             WHERE client_id = ? AND kind = 'online' AND user_id IN (?, ?) AND status IN ('finished', 'abandoned')",
            [$publicId, $a, $b]
        );
        $winnerId = 0;
        $players = [];
        $forfeit = false;
        $finishedAt = null;
        foreach ($rows as $row) {
            $userId = (int) $row['user_id'];
            if ($row['result'] === 'won') {
                $winnerId = $userId;
            }
            $log = json_decode((string) $row['log'], true);
            $log = is_array($log) ? $log : [];
            $forfeit = $forfeit || ($log['forfeit'] ?? false) === true;
            $finishedAt ??= $row['finished_at'] === null ? null : gmdate('Y-m-d\TH:i:s\Z', (int) strtotime((string) $row['finished_at'] . ' UTC'));
            foreach (is_array($log['players'] ?? null) ? $log['players'] : [] as $player) {
                if (is_array($player) && ($player['kind'] ?? '') === 'owner') {
                    $players[(string) $userId] = BattleService::playerLine($player);
                }
            }
        }
        if ($winnerId !== $a && $winnerId !== $b) {
            return null;
        }

        return ['winnerId' => $winnerId, 'forfeit' => $forfeit, 'finishedAt' => $finishedAt, 'players' => $players];
    }
}
