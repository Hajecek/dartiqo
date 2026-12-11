<?php

declare(strict_types=1);

namespace App\Social;

use App\Core\Database;
use InvalidArgumentException;

/**
 * Hledám soupeře v DB Dartiqo Social: nabídky hráčů (social_opponent_responses) a stav domluvy v payloadu příspěvku.
 * Každá změna běží v transakci pod zámkem řádku příspěvku, takže nabídka, stažení, přijetí a úprava jdou za sebou.
 */
final class SocialOpponents
{
    /** Jak dlouho platí kód lobby od uložení (sekundy), stejně jako online lobby. */
    public const LOBBY_SECONDS = 900;

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Dávka pro PresentContext: počet nabídek, moje odpověď a (jen u vlastních příspěvků) přihlášení.
     *
     * @param list<int> $postIds
     * @param list<int> $ownPostIds příspěvky, jejichž autorem je divák (jen těm se načtou přihlášení)
     * @return array<int, array{offers: int, responded: int, mine: ?string, applicants: list<array{user_id: int, status: string}>}>
     */
    public function opponents(array $postIds, int $viewerId, array $ownPostIds = []): array
    {
        if ($postIds === []) {
            return [];
        }
        $out = [];
        foreach ($postIds as $id) {
            $out[$id] = ['offers' => 0, 'responded' => 0, 'mine' => null, 'applicants' => []];
        }
        $in = implode(',', array_fill(0, count($postIds), '?'));
        foreach ($this->db->fetchAll(
            "SELECT post_id, COUNT(*) AS responded, SUM(status IN ('offered', 'accepted')) AS offers
             FROM social_opponent_responses WHERE post_id IN ({$in}) GROUP BY post_id",
            $postIds
        ) as $row) {
            $out[(int) $row['post_id']]['responded'] = (int) $row['responded'];
            $out[(int) $row['post_id']]['offers'] = (int) $row['offers'];
        }
        foreach ($this->db->fetchAll("SELECT post_id, status FROM social_opponent_responses WHERE user_id = ? AND post_id IN ({$in})", [$viewerId, ...$postIds]) as $row) {
            $out[(int) $row['post_id']]['mine'] = (string) $row['status'];
        }
        if ($ownPostIds !== []) {
            $inOwn = implode(',', array_fill(0, count($ownPostIds), '?'));
            foreach ($this->db->fetchAll(
                "SELECT post_id, user_id, status FROM social_opponent_responses WHERE status IN ('offered', 'accepted') AND post_id IN ({$inOwn}) ORDER BY created_at, user_id",
                $ownPostIds
            ) as $row) {
                $out[(int) $row['post_id']]['applicants'][] = ['user_id' => (int) $row['user_id'], 'status' => (string) $row['status']];
            }
        }

        return $out;
    }

    /** Nabídka hráče. Opakované volání nic nemění; stažená nabídka se obnoví. */
    public function offer(int $postId, int $userId): void
    {
        $this->db->transaction(function () use ($postId, $userId): void {
            $this->requireStatus($this->lock($postId), 'open');
            $this->db->query(
                "INSERT INTO social_opponent_responses (post_id, user_id, status) VALUES (?, ?, 'offered')
                 ON DUPLICATE KEY UPDATE status = IF(status = 'withdrawn', 'offered', status)",
                [$postId, $userId]
            );
        });
    }

    /**
     * Stažení vlastní nabídky. Přijatý soupeř ji stáhnout nemůže.
     *
     * @throws InvalidArgumentException hráč je přijatý soupeř
     */
    public function withdraw(int $postId, int $userId): void
    {
        $this->db->transaction(function () use ($postId, $userId): void {
            $this->lock($postId);
            $row = $this->db->fetch('SELECT status FROM social_opponent_responses WHERE post_id = ? AND user_id = ? FOR UPDATE', [$postId, $userId]);
            if ($row === null) {
                return;
            }
            if ($row['status'] === 'accepted') {
                throw new InvalidArgumentException('Nabídka už je uzavřená.');
            }
            $this->db->query("UPDATE social_opponent_responses SET status = 'withdrawn' WHERE post_id = ? AND user_id = ? AND status = 'offered'", [$postId, $userId]);
        });
    }

    /**
     * Přijetí hráče, který se nabídl: stav agreed, ostatní nabídky declined. $inTransaction doběhne ve stejné transakci.
     *
     * @throws InvalidArgumentException příspěvek už není open, nebo se hráč nenabídl (nebo nabídku stáhl)
     */
    public function accept(int $postId, int $opponentId, ?callable $inTransaction = null): void
    {
        $this->db->transaction(function () use ($postId, $opponentId, $inTransaction): void {
            $this->requireStatus($this->lock($postId), 'open');
            $row = $this->db->fetch('SELECT status FROM social_opponent_responses WHERE post_id = ? AND user_id = ? FOR UPDATE', [$postId, $opponentId]);
            if ($row === null || $row['status'] !== 'offered') {
                throw new InvalidArgumentException('Tenhle hráč se nenabídl.');
            }
            $this->db->query("UPDATE social_opponent_responses SET status = 'accepted' WHERE post_id = ? AND user_id = ?", [$postId, $opponentId]);
            $this->db->query("UPDATE social_opponent_responses SET status = 'declined' WHERE post_id = ? AND user_id <> ? AND status = 'offered'", [$postId, $opponentId]);
            $this->db->query(
                "UPDATE social_posts SET payload = JSON_SET(payload, '$.opponent.status', 'agreed', '$.opponent.opponentId', ?) WHERE id = ?",
                [$opponentId, $postId]
            );
            if ($inTransaction !== null) {
                $inTransaction();
            }
        });
    }

    /** Autor nabídku zavře (jen z open). */
    public function close(int $postId): void
    {
        $this->db->transaction(function () use ($postId): void {
            $this->requireStatus($this->lock($postId), 'open');
            $this->db->query("UPDATE social_posts SET payload = JSON_SET(payload, '$.opponent.status', 'closed') WHERE id = ?", [$postId]);
        });
    }

    /**
     * Ověří (bez zámku), že jde uložit kód lobby: hra je domluvená a online.
     *
     * @throws InvalidArgumentException hra ještě není domluvená, nebo není online
     */
    public function assertLobbyReady(int $postId): void
    {
        $row = $this->db->fetch('SELECT payload FROM social_posts WHERE id = ?', [$postId]);
        $payload = $row === null || $row['payload'] === null ? null : json_decode((string) $row['payload'], true);
        $this->requireLobbyReady(is_array($payload) && is_array($payload['opponent'] ?? null) ? $payload['opponent'] : []);
    }

    /**
     * Uloží kód lobby a čas uložení (jen domluvená online hra). Kód už ověřila hlavní DB.
     *
     * @throws InvalidArgumentException hra ještě není domluvená, nebo není online
     */
    public function saveLobby(int $postId, string $code): void
    {
        $this->db->transaction(function () use ($postId, $code): void {
            $this->requireLobbyReady($this->lock($postId));
            $this->db->query(
                "UPDATE social_posts SET payload = JSON_SET(payload, '$.opponent.lobbyCode', ?, '$.opponent.lobbyAt', ?) WHERE id = ?",
                [$code, gmdate('Y-m-d\TH:i:s\Z'), $postId]
            );
        });
    }

    /**
     * Zamkne řádek příspěvku (řadí nabídky, přijetí a úpravy za sebou) a vrátí jeho stav domluvy.
     *
     * @return array<string, mixed>
     */
    private function lock(int $postId): array
    {
        $row = $this->db->fetch('SELECT payload FROM social_posts WHERE id = ? FOR UPDATE', [$postId]);
        $payload = $row === null || $row['payload'] === null ? null : json_decode((string) $row['payload'], true);
        $opponent = is_array($payload) ? ($payload['opponent'] ?? null) : null;
        if (!is_array($opponent)) {
            throw new InvalidArgumentException('Tohle není hledání soupeře.');
        }

        return $opponent;
    }

    /** @param array<string, mixed> $opponent */
    private function requireLobbyReady(array $opponent): void
    {
        if (($opponent['status'] ?? null) === 'open') {
            throw new InvalidArgumentException('Nejdřív vyber soupeře.');
        }
        $this->requireStatus($opponent, 'agreed');
        if (($opponent['online'] ?? false) !== true) {
            throw new InvalidArgumentException('Tahle hra není online.');
        }
    }

    /** @param array<string, mixed> $opponent */
    private function requireStatus(array $opponent, string $status): void
    {
        if (($opponent['status'] ?? null) !== $status) {
            throw new InvalidArgumentException('Nabídka už je uzavřená.');
        }
    }

    /** Počet odpovědí na příspěvek pod zámkem jeho řádku; pro úpravy (jen je-li hledání soupeře). */
    public function respondedLocked(int $postId): int
    {
        $this->db->fetch('SELECT id FROM social_posts WHERE id = ? FOR UPDATE', [$postId]);

        return (int) ($this->db->fetch('SELECT COUNT(*) AS n FROM social_opponent_responses WHERE post_id = ?', [$postId])['n'] ?? 0);
    }
}
