<?php

declare(strict_types=1);

namespace App\Social\Messages\Leagues;

use App\Core\Database;

/** Tabulky Group League: social_leagues, social_league_members, social_league_matches. */
final class LeagueRepository
{
    /** Stavy, ve kterých liga drží `open_key` (skupina má nejvýš jednu takovou). */
    public const OPEN = ['setup', 'running'];

    public function __construct(private readonly Database $db)
    {
    }

    public function db(): Database
    {
        return $this->db;
    }

    /** @param callable(): mixed $callback */
    public function transaction(callable $callback): mixed
    {
        return $this->db->transaction(static fn (): mixed => $callback());
    }

    /** @return array<string, mixed>|null */
    public function byUuid(string $uuid): ?array
    {
        return $this->db->fetch('SELECT * FROM social_leagues WHERE uuid = ?', [$uuid]);
    }

    /** @return array<string, mixed>|null */
    public function byId(int $id): ?array
    {
        return $this->db->fetch('SELECT * FROM social_leagues WHERE id = ?', [$id]);
    }

    /** @return array<string, mixed>|null */
    public function byClientKey(int $createdBy, string $clientKey): ?array
    {
        return $this->db->fetch('SELECT * FROM social_leagues WHERE created_by = ? AND client_key = ?', [$createdBy, $clientKey]);
    }

    /** Otevřená (setup / running) liga skupiny. @return array<string, mixed>|null */
    public function openIn(int $conversationId): ?array
    {
        return $this->db->fetch('SELECT * FROM social_leagues WHERE open_key = ?', [$conversationId]);
    }

    /**
     * Ligy skupiny od nejnovější (bez zrušených).
     *
     * @return list<array<string, mixed>>
     */
    public function inConversation(int $conversationId, int $limit): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM social_leagues WHERE conversation_id = ? AND status <> 'cancelled' ORDER BY id DESC LIMIT " . max(1, $limit),
            [$conversationId]
        );
    }

    /**
     * Založí ligu (status setup, drží open_key). Souběh dvou lig ve skupině skončí na unikátním open_key.
     *
     * @param array<string, mixed> $data
     */
    public function insert(array $data): int
    {
        return $this->db->insert('social_leagues', $data);
    }

    /** @param array<string, mixed> $data */
    public function update(int $id, array $data): void
    {
        $this->db->update('social_leagues', $data, 'id = :league_id', ['league_id' => $id]);
    }

    /**
     * Podmíněný přechod: změní ligu jen ze stavů `$from`. Vrátí, jestli se změnila (souběh vyhraje jeden).
     *
     * @param list<string> $from
     * @param array<string, mixed> $data
     */
    public function transition(int $id, array $from, array $data): bool
    {
        $sets = [];
        $params = [];
        foreach ($data as $column => $value) {
            $sets[] = $column . ' = ?';
            $params[] = $value;
        }
        $params[] = $id;
        array_push($params, ...$from);

        return $this->db->query(
            'UPDATE social_leagues SET ' . implode(', ', $sets) . ' WHERE id = ? AND status IN (' . implode(',', array_fill(0, count($from), '?')) . ')',
            $params
        )->rowCount() === 1;
    }

    public function addMember(int $leagueId, int $userId, string $status, ?string $respondedAt = null): void
    {
        $this->db->query(
            'INSERT INTO social_league_members (league_id, user_id, status, responded_at) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE status = status',
            [$leagueId, $userId, $status, $respondedAt]
        );
    }

    public function setMemberStatus(int $leagueId, int $userId, string $status, string $now): void
    {
        $this->db->query('UPDATE social_league_members SET status = ?, responded_at = ? WHERE league_id = ? AND user_id = ?', [$status, $now, $leagueId, $userId]);
    }

    /** @return array<string, mixed>|null */
    public function member(int $leagueId, int $userId): ?array
    {
        return $this->db->fetch('SELECT * FROM social_league_members WHERE league_id = ? AND user_id = ?', [$leagueId, $userId]);
    }

    /**
     * Hráči ligy (všechny stavy), klíčované id hráče.
     *
     * @return array<int, array<string, mixed>>
     */
    public function members(int $leagueId): array
    {
        $out = [];
        foreach ($this->db->fetchAll('SELECT * FROM social_league_members WHERE league_id = ? ORDER BY responded_at IS NULL, responded_at, user_id', [$leagueId]) as $row) {
            $out[(int) $row['user_id']] = $row;
        }

        return $out;
    }

    /** @return list<int> přihlášení hráči */
    public function joinedIds(int $leagueId): array
    {
        return array_map(
            static fn (array $r): int => (int) $r['user_id'],
            $this->db->fetchAll("SELECT user_id FROM social_league_members WHERE league_id = ? AND status = 'joined' ORDER BY user_id", [$leagueId])
        );
    }

    /** @param array<string, mixed> $data */
    public function insertMatch(array $data): int
    {
        return $this->db->insert('social_league_matches', $data);
    }

    /** @return list<array<string, mixed>> */
    public function matches(int $leagueId): array
    {
        return $this->db->fetchAll('SELECT * FROM social_league_matches WHERE league_id = ? ORDER BY round ASC, id ASC', [$leagueId]);
    }

    /** @return array<string, mixed>|null */
    public function matchByUuid(string $uuid): ?array
    {
        return $this->db->fetch('SELECT * FROM social_league_matches WHERE uuid = ?', [$uuid]);
    }

    /** @return array<string, mixed>|null */
    public function matchById(int $id): ?array
    {
        return $this->db->fetch('SELECT * FROM social_league_matches WHERE id = ?', [$id]);
    }

    /** @return array<string, mixed>|null */
    public function matchByPublicId(string $publicId): ?array
    {
        return $this->db->fetch('SELECT * FROM social_league_matches WHERE match_public_id = ?', [$publicId]);
    }

    /** @param array<string, mixed> $data */
    public function updateMatch(int $id, array $data): void
    {
        $this->db->update('social_league_matches', $data, 'id = :match_id', ['match_id' => $id]);
    }

    /**
     * Podmíněný přechod ligového zápasu (jako u ligy).
     *
     * @param list<string> $from
     * @param array<string, mixed> $data
     */
    public function transitionMatch(int $id, array $from, array $data): bool
    {
        $sets = [];
        $params = [];
        foreach ($data as $column => $value) {
            $sets[] = $column . ' = ?';
            $params[] = $value;
        }
        $params[] = $id;
        array_push($params, ...$from);

        return $this->db->query(
            'UPDATE social_league_matches SET ' . implode(', ', $sets) . ' WHERE id = ? AND status IN (' . implode(',', array_fill(0, count($from), '?')) . ')',
            $params
        )->rowCount() === 1;
    }

    /** Zbývá v lize něco k odehrání? */
    public function hasOpenMatches(int $leagueId): bool
    {
        return $this->db->fetch("SELECT 1 AS x FROM social_league_matches WHERE league_id = ? AND status IN ('pending', 'in_progress') LIMIT 1", [$leagueId]) !== null;
    }

    /**
     * Zápasy běžících lig po termínu kola (k propadnutí) a ty, které čekají na připomínku.
     *
     * @return list<array<string, mixed>>
     */
    public function dueMatches(string $until): array
    {
        return $this->db->fetchAll(
            "SELECT lm.* FROM social_league_matches lm JOIN social_leagues l ON l.id = lm.league_id
             WHERE l.status = 'running' AND lm.status IN ('pending', 'in_progress') AND lm.due_at <= ? ORDER BY lm.due_at LIMIT 200",
            [$until]
        );
    }

    /**
     * Běžící ligy, ve kterých nezbývá nic k odehrání (k vyhodnocení).
     *
     * @return list<array<string, mixed>>
     */
    public function finishedRunning(): array
    {
        return $this->db->fetchAll(
            "SELECT l.* FROM social_leagues l WHERE l.status = 'running'
             AND NOT EXISTS (SELECT 1 FROM social_league_matches lm WHERE lm.league_id = l.id AND lm.status IN ('pending', 'in_progress')) LIMIT 50"
        );
    }
}
