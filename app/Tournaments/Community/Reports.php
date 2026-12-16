<?php

declare(strict_types=1);

namespace App\Tournaments\Community;

use App\Core\Database;
use App\Tournaments\Support\Text;
use InvalidArgumentException;

/** Nahlášení nesprávných informací. Víc hlášení „zrušeno/falešné“ pošle turnaj ke kontrole adminovi. */
final class Reports
{
    public const REASONS = ['wrong_date' => 'Špatné datum nebo čas', 'wrong_place' => 'Špatné místo', 'cancelled' => 'Turnaj je zrušený',
        'duplicate' => 'Duplicita', 'fake' => 'Falešný nebo neexistující turnaj', 'wrong_type' => 'Špatný typ šipek', 'other' => 'Jiný problém'];

    public function __construct(private readonly Database $db)
    {
    }

    public function report(int $userId, int $tournamentId, string $reason, ?string $note): void
    {
        if (!isset(self::REASONS[$reason])) {
            throw new InvalidArgumentException('Vyber důvod nahlášení.');
        }
        $this->db->query(
            "INSERT INTO tournament_reports (tournament_id, user_id, reason, note) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE note = VALUES(note), status = 'open', created_at = CURRENT_TIMESTAMP",
            [$tournamentId, $userId, $reason, Text::clean($note, 1000)]
        );
        $serious = (int) ($this->db->fetch("SELECT COUNT(DISTINCT user_id) c FROM tournament_reports WHERE tournament_id = ? AND status = 'open' AND reason IN ('cancelled','fake')", [$tournamentId])['c'] ?? 0);
        if ($serious >= 3) {
            // Turnaj zůstává viditelný (hlášení může být chybné), ale dostane se na začátek fronty admina.
            $this->db->query("UPDATE tournaments SET verification_status = 'conflict' WHERE id = ? AND verification_status <> 'organizer_verified'", [$tournamentId]);
        }
    }
}
