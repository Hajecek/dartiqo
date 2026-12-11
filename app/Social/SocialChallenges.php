<?php

declare(strict_types=1);

namespace App\Social;

use App\Core\Database;
use InvalidArgumentException;

/** Tabulky výzev v DB Dartiqo Social: výzva, účastníci, jejich započítané zápasy a žebříček. */
final class SocialChallenges
{
    /** Nejvíc položek žebříčku na kartě příspěvku. */
    public const TOP = 3;

    public function __construct(private readonly Database $db)
    {
    }

    /** @param array<string, mixed> $data validované údaje z SocialPayload::challenge() */
    public function insert(int $postId, array $data): void
    {
        $this->db->insert('social_challenges', [
            'post_id' => $postId,
            'discipline' => $data['discipline'],
            'format' => $data['format'],
            'goal_value' => $data['goal'],
            'description' => $data['description'],
            'starts_at' => $data['starts_at'],
            'ends_at' => $data['ends_at'],
        ]);
    }

    /**
     * Dávka pro PresentContext: výzva, moje zapojení (i s pořadím) a u žebříčku první tři.
     *
     * @param list<int> $postIds
     * @return array<int, array{challenge: array<string, mixed>, me: ?array<string, mixed>, rank: ?int, top: list<array{rank: int, user_id: int, value: float}>}>
     */
    public function challenges(array $postIds, int $viewerId): array
    {
        if ($postIds === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($postIds), '?'));
        $out = [];
        foreach ($this->db->fetchAll("SELECT * FROM social_challenges WHERE post_id IN ({$in})", $postIds) as $row) {
            $out[(int) $row['post_id']] = ['challenge' => $row, 'me' => null, 'rank' => null, 'top' => []];
        }
        if ($out === []) {
            return [];
        }
        $ids = array_keys($out);
        $in = implode(',', array_fill(0, count($ids), '?'));
        foreach ($this->db->fetchAll("SELECT * FROM social_challenge_entries WHERE user_id = ? AND post_id IN ({$in})", [$viewerId, ...$ids]) as $entry) {
            $postId = (int) $entry['post_id'];
            $out[$postId]['me'] = $entry;
            if ($entry['value'] !== null) {
                $out[$postId]['rank'] = $this->rank($out[$postId]['challenge'], $entry);
            }
        }
        foreach ($out as $postId => $item) {
            if ($item['challenge']['format'] !== 'leaderboard') {
                continue;
            }
            foreach ($this->leaderboard($postId, self::TOP) as $line) {
                if ($line['rank'] !== null) {
                    $out[$postId]['top'][] = ['rank' => $line['rank'], 'user_id' => $line['user_id'], 'value' => $line['value']];
                }
            }
        }

        return $out;
    }

    /**
     * Žebříček výzvy: podle hodnoty (u legDarts vzestupně, jinak sestupně), při shodě dřívější reached_at.
     * Hráči bez hodnoty jsou na konci a mají pořadí null. Shodná hodnota i čas mají stejné pořadí.
     *
     * @return list<array{rank: ?int, user_id: int, value: ?float, reached_at: ?string, completed_at: ?string}>
     */
    public function leaderboard(int $postId, int $limit): array
    {
        $challenge = $this->db->fetch('SELECT discipline FROM social_challenges WHERE post_id = ?', [$postId]);
        if ($challenge === null) {
            return [];
        }
        $direction = $challenge['discipline'] === 'legDarts' ? 'ASC' : 'DESC';
        $rows = $this->db->fetchAll(
            "SELECT user_id, value, reached_at, completed_at FROM social_challenge_entries WHERE post_id = ?
             ORDER BY value IS NULL, value {$direction}, reached_at IS NULL, reached_at ASC, user_id ASC LIMIT " . max(0, $limit),
            [$postId]
        );
        $out = [];
        $position = 0;
        $previous = null;
        $rank = null;
        foreach ($rows as $row) {
            $position++;
            if ($row['value'] === null) {
                $rank = null;
            } else {
                $key = $row['value'] . '|' . ($row['reached_at'] ?? '');
                if ($key !== $previous) {
                    $rank = $position;
                    $previous = $key;
                }
            }
            $out[] = [
                'rank' => $rank,
                'user_id' => (int) $row['user_id'],
                'value' => $row['value'] === null ? null : (float) $row['value'],
                'reached_at' => $row['reached_at'],
                'completed_at' => $row['completed_at'],
            ];
        }

        return $out;
    }

    /**
     * Pořadí jednoho hráče s hodnotou: 1 + počet hráčů, kteří jsou přede mnou.
     *
     * @param array<string, mixed> $challenge
     * @param array<string, mixed> $entry
     */
    private function rank(array $challenge, array $entry): int
    {
        $cmp = $challenge['discipline'] === 'legDarts' ? '<' : '>';
        $never = '9999-12-31 23:59:59';
        $row = $this->db->fetch(
            "SELECT COUNT(*) AS ahead FROM social_challenge_entries WHERE post_id = ? AND value IS NOT NULL
             AND (value {$cmp} ? OR (value = ? AND COALESCE(reached_at, ?) < ?))",
            [$entry['post_id'], $entry['value'], $entry['value'], $never, $entry['reached_at'] ?? $never]
        );

        return 1 + (int) ($row['ahead'] ?? 0);
    }

    /**
     * Zapojení do výzvy. Opakované volání nic nemění. Po konci výzvy nejde.
     *
     * @throws InvalidArgumentException Výzva už skončila
     */
    public function join(int $postId, int $userId): void
    {
        $this->db->transaction(function () use ($postId, $userId): void {
            $this->openChallenge($postId);
            $inserted = $this->db->query(
                'INSERT IGNORE INTO social_challenge_entries (post_id, user_id, joined_at) VALUES (?, ?, UTC_TIMESTAMP())',
                [$postId, $userId]
            )->rowCount();
            if ($inserted > 0) {
                $this->db->query('UPDATE social_challenges SET participant_count = participant_count + 1 WHERE post_id = ?', [$postId]);
            }
        });
    }

    /**
     * Odchod z výzvy: smaže zapojení i započítané zápasy a upraví počty. Po konci výzvy nejde.
     *
     * @throws InvalidArgumentException Výzva už skončila
     */
    public function leave(int $postId, int $userId): void
    {
        $this->db->transaction(function () use ($postId, $userId): void {
            $this->openChallenge($postId);
            $entry = $this->db->fetch('SELECT completed_at FROM social_challenge_entries WHERE post_id = ? AND user_id = ? FOR UPDATE', [$postId, $userId]);
            if ($entry === null) {
                return;
            }
            $this->db->query('DELETE FROM social_challenge_matches WHERE post_id = ? AND user_id = ?', [$postId, $userId]);
            $this->db->query('DELETE FROM social_challenge_entries WHERE post_id = ? AND user_id = ?', [$postId, $userId]);
            $this->db->query(
                'UPDATE social_challenges SET participant_count = GREATEST(participant_count, 1) - 1,
                 completed_count = completed_count - IF(? = 1, 1, 0) WHERE post_id = ?',
                [$entry['completed_at'] === null ? 0 : 1, $postId]
            );
        });
    }

    /** Zamkne řádek výzvy (řadí zapojení, odchod a úpravy za sebou) a ověří, že ještě běží. */
    private function openChallenge(int $postId): void
    {
        $row = $this->db->fetch('SELECT ends_at FROM social_challenges WHERE post_id = ? FOR UPDATE', [$postId]);
        if ($row === null) {
            throw new InvalidArgumentException('Tohle není výzva.');
        }
        if (strtotime($row['ends_at'] . ' UTC') <= time()) {
            throw new InvalidArgumentException('Výzva už skončila.');
        }
    }

    /** Počet účastníků pod zámkem řádku výzvy; pro úpravy příspěvku (jen je-li výzva). */
    public function participantsLocked(int $postId): int
    {
        $row = $this->db->fetch('SELECT participant_count FROM social_challenges WHERE post_id = ? FOR UPDATE', [$postId]);

        return (int) ($row['participant_count'] ?? 0);
    }
}
