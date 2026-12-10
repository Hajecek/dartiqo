<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/** Moments z aplikace: krátká videa ze zápasu přes kameru a údaje k nim. */
final class MomentRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Uloží nebo přepíše údaje Momentu. Video a náhled zůstanou, jak byly.
     *
     * @param array<string, mixed> $columns z MomentPayload::parse
     */
    public function save(int $userId, string $clientId, array $columns): void
    {
        $sets = implode(', ', array_map(static fn (string $c): string => "{$c} = VALUES({$c})", array_keys($columns)));
        $all = ['user_id' => $userId, 'client_id' => $clientId] + $columns;
        $names = array_keys($all);
        $this->db->query(
            sprintf(
                'INSERT INTO moments (%s) VALUES (%s) ON DUPLICATE KEY UPDATE %s',
                implode(', ', $names),
                implode(', ', array_map(static fn (string $c): string => ':' . $c, $names)),
                $sets
            ),
            $all
        );
    }

    /** @return array<string, mixed>|null */
    public function find(int $userId, string $clientId): ?array
    {
        return $this->db->fetch(
            'SELECT * FROM moments WHERE user_id = :user AND client_id = :client',
            ['user' => $userId, 'client' => $clientId]
        );
    }

    public function attachFiles(int $userId, string $clientId, string $video, int $bytes, ?string $thumbnail): void
    {
        $this->db->update(
            'moments',
            ['video_path' => $video, 'video_bytes' => $bytes, 'thumbnail_path' => $thumbnail],
            'user_id = :user AND client_id = :client',
            ['user' => $userId, 'client' => $clientId]
        );
    }

    /**
     * Moments účtu od nejnovějšího, s příznakem, jestli server má i video.
     *
     * @return list<array<string, mixed>>
     */
    public function forUser(int $userId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT * FROM moments WHERE user_id = :user ORDER BY occurred_at DESC, id DESC',
            ['user' => $userId]
        );

        return array_map(self::present(...), $rows);
    }

    /** @return array<string, mixed>|null smazaný řádek, aby šly smazat i soubory */
    public function delete(int $userId, string $clientId): ?array
    {
        $row = $this->find($userId, $clientId);
        if ($row !== null) {
            $this->db->query('DELETE FROM moments WHERE id = :id', ['id' => $row['id']]);
        }

        return $row;
    }

    /**
     * Řádek v podobě, jakou zná aplikace (Moment v MomentStore.swift).
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function present(array $row): array
    {
        $iso = static fn (?string $d): ?string => $d === null ? null : gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($d . ' UTC'));

        return [
            'id' => $row['client_id'],
            'createdAt' => $iso($row['occurred_at']),
            'kind' => $row['kind'],
            'comment' => $row['comment'],
            'matchID' => $row['match_client_id'],
            'matchTitle' => $row['match_title'],
            'matchStartedAt' => $iso($row['match_started_at']),
            'playerName' => $row['player_name'],
            'leg' => (int) $row['leg'],
            'set' => $row['set_no'] === null ? null : (int) $row['set_no'],
            'visitInLeg' => (int) $row['visit_in_leg'],
            'credited' => (int) $row['credited'],
            'remaining' => (int) $row['remaining'],
            'darts' => json_decode((string) $row['darts'], true) ?: [],
            'score' => $row['score'],
            'duration' => ((int) $row['duration_ms']) / 1000,
            'hasVideo' => $row['video_path'] !== null,
            'hasThumbnail' => $row['thumbnail_path'] !== null,
        ];
    }
}
