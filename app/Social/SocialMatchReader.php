<?php

declare(strict_types=1);

namespace App\Social;

use App\Core\Database;

/** Dohrané zápasy pro výzvy Social: čte hlavní DB, nic v ní nemění. */
final class SocialMatchReader
{
    public function __construct(private readonly Database $main)
    {
    }

    /** Čeká v hlavní DB online lobby s tímto kódem, kterou založil tenhle hráč? */
    public function lobbyOf(int $userId, string $code): bool
    {
        return $this->main->fetch(
            "SELECT 1 AS found FROM matches WHERE code = ? AND user_id = ? AND status = 'lobby' AND kind = 'online'",
            [$code, $userId]
        ) !== null;
    }

    /**
     * Dohraný zápas hráče (jen status finished), nebo null.
     *
     * @return array{kind: string, finishedAt: string, log: array<string, mixed>}|null finishedAt je UTC 'Y-m-d H:i:s'
     */
    public function finished(int $userId, string $clientId): ?array
    {
        $row = $this->main->fetch(
            "SELECT kind, finished_at, log FROM matches WHERE user_id = ? AND client_id = ? AND status = 'finished' AND finished_at IS NOT NULL",
            [$userId, $clientId]
        );
        if ($row === null) {
            return null;
        }
        $log = json_decode((string) $row['log'], true);
        if (!is_array($log)) {
            return null;
        }

        return ['kind' => (string) $row['kind'], 'finishedAt' => (string) $row['finished_at'], 'log' => $log];
    }
}
