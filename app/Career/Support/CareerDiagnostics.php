<?php

declare(strict_types=1);

namespace App\Career\Support;

use App\Core\Database;

/**
 * Kontrola integrity uložených her (Career Administration). Jen čte.
 * Vazbu na uživatele hlavní DB ověřuje přes hlavní připojení (cross-DB FK neexistuje, ADR-2).
 */
final class CareerDiagnostics
{
    public function __construct(private readonly Database $careerDb, private readonly ?Database $mainDb = null)
    {
    }

    /** @return array<string, mixed> */
    public function overview(): array
    {
        $totals = $this->careerDb->fetch(
            'SELECT COUNT(*) AS careers, SUM(status = \'active\') AS active, SUM(status = \'deleted\') AS deleted,
                    COUNT(DISTINCT user_id) AS users, SUM(game_status = \'awaiting_decision\') AS awaiting
             FROM career_saves'
        ) ?? [];

        return ['totals' => array_map('intval', $totals), 'problems' => $this->problems()];
    }

    /** @return list<array{career:string,user_id:int,problem:string}> */
    public function problems(int $limit = 100): array
    {
        $out = [];
        $add = static function (array $rows, string $problem) use (&$out): void {
            foreach ($rows as $r) {
                $out[] = ['career' => (string) $r['public_id'], 'user_id' => (int) $r['user_id'], 'problem' => $problem];
            }
        };
        $add($this->careerDb->fetchAll(
            'SELECT s.public_id, s.user_id FROM career_saves s
             WHERE s.status = \'active\' AND NOT EXISTS (SELECT 1 FROM career_players p WHERE p.career_id = s.id AND p.is_user = 1)
             LIMIT ' . $limit
        ), 'Chybí hráč uživatele.');
        $add($this->careerDb->fetchAll(
            'SELECT s.public_id, s.user_id FROM career_saves s
             LEFT JOIN career_events e ON e.id = s.active_event_id AND e.career_id = s.id
             WHERE s.status = \'active\' AND s.game_status = \'awaiting_decision\' AND (e.id IS NULL OR e.status <> \'awaiting_user\')
             LIMIT ' . $limit
        ), 'Čeká na rozhodnutí, ale aktivní událost neexistuje nebo už je vyřízená.');
        $add($this->careerDb->fetchAll(
            'SELECT s.public_id, s.user_id FROM career_saves s
             WHERE s.status = \'active\' AND s.game_status = \'idle\'
               AND EXISTS (SELECT 1 FROM career_events e WHERE e.career_id = s.id AND e.status = \'awaiting_user\')
             LIMIT ' . $limit
        ), 'Stav je volný, ale nějaká událost visí ve stavu „čeká na uživatele“.');
        $add($this->careerDb->fetchAll(
            'SELECT s.public_id, s.user_id FROM career_saves s
             WHERE s.status = \'active\' AND EXISTS (
                SELECT 1 FROM career_events e WHERE e.career_id = s.id AND e.status = \'pending\' AND e.game_date < s.current_game_date)
             LIMIT ' . $limit
        ), 'Nezpracovaná událost leží před aktuálním herním datem.');
        $add($this->careerDb->fetchAll(
            'SELECT s.public_id, s.user_id FROM career_saves s
             WHERE s.status = \'active\' AND NOT EXISTS (SELECT 1 FROM career_save_checkpoints c WHERE c.career_id = s.id AND c.state_version = s.state_version)
             LIMIT ' . $limit
        ), 'Chybí checkpoint aktuální verze stavu.');

        if ($this->mainDb !== null) {
            $userIds = array_map(static fn (array $r): int => (int) $r['user_id'], $this->careerDb->fetchAll('SELECT DISTINCT user_id FROM career_saves WHERE status = \'active\''));
            foreach (array_chunk($userIds, 500) as $chunk) {
                $found = array_map(static fn (array $r): int => (int) $r['id'], $this->mainDb->fetchAll(
                    'SELECT id FROM users WHERE id IN (' . implode(',', array_fill(0, count($chunk), '?')) . ')',
                    $chunk
                ));
                $missing = array_values(array_diff($chunk, $found));
                if ($missing !== []) {
                    $add($this->careerDb->fetchAll(
                        'SELECT public_id, user_id FROM career_saves WHERE status = \'active\' AND user_id IN (' . implode(',', array_fill(0, count($missing), '?')) . ')',
                        $missing
                    ), 'Uživatel v hlavní DB Dartiqo neexistuje (osiřelá kariéra).');
                }
            }
        }

        return array_slice($out, 0, $limit);
    }
}
