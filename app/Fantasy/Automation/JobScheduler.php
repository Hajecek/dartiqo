<?php

declare(strict_types=1);

namespace App\Fantasy\Automation;

use App\Core\Database;
use App\Fantasy\FantasySettings;
use App\Fantasy\Support\Clock;

/**
 * Plánovač (CRON tick): podle fantasy_sync_schedule zařadí úlohy, jejichž interval uplynul.
 * Rozsah úloh se odvozuje od kalendáře (turnaje, které právě běží nebo brzy začínají), takže se
 * neplatí za dotazy na turnaje, kde se nic neděje. Duplicitě brání dedupe_key s časovým oknem.
 */
final class JobScheduler
{
    public function __construct(private readonly Database $db, private readonly JobQueue $queue, private readonly FantasySettings $settings)
    {
    }

    /** @return array{enqueued: int, skipped: int, paused: bool, jobs: list<string>} */
    public function tick(): array
    {
        if ($this->settings->bool('automation_paused')) {
            return ['enqueued' => 0, 'skipped' => 0, 'paused' => true, 'jobs' => []];
        }
        $now = Clock::now();
        $enqueued = $skipped = 0;
        $jobs = [];
        foreach ($this->db->fetchAll("SELECT * FROM fantasy_sync_schedule WHERE enabled = 1 AND implemented = 1 AND trigger_kind = 'INTERVAL' ORDER BY sort_order") as $s) {
            $interval = max(5, (int) $s['interval_minutes']);
            if ($s['last_enqueued_at'] !== null && (new \DateTimeImmutable((string) $s['last_enqueued_at'], new \DateTimeZone('UTC')))->modify('+' . $interval . ' minutes') > $now) {
                continue;
            }
            $window = intdiv($now->getTimestamp(), $interval * 60);
            foreach ($this->scopes((string) $s['job_type']) as $scope) {
                $r = $this->queue->enqueue((string) $s['job_type'], $scope['key'], $scope['payload'], (int) $s['priority'] - ($scope['active'] ? 1 : 0), $s['job_type'] . '|' . $scope['key'] . '|' . $window);
                if ($r['created']) {
                    $enqueued++;
                    $jobs[] = $s['job_type'] . ' ' . $scope['key'];
                } else {
                    $skipped++;
                }
            }
            $this->db->query('UPDATE fantasy_sync_schedule SET last_enqueued_at = ? WHERE job_type = ?', [$now->format('Y-m-d H:i:s'), $s['job_type']]);
        }
        // Událost „turnaj skončil“ → kontrola úplnosti a ověření (jednou na turnaj)
        foreach ($this->db->fetchAll("SELECT id FROM pro_tournaments WHERE fantasy_eligible = 1 AND end_date IS NOT NULL AND end_date < ? AND end_date >= ? AND status <> 'CANCELLED'", [$now->format('Y-m-d'), $now->modify('-14 days')->format('Y-m-d')]) as $t) {
            if ($this->eventEnabled('verify_completed_tournament') && $this->queue->enqueue('verify_completed_tournament', 't:' . $t['id'], ['tournament_id' => (int) $t['id']], 3, 'vct|' . $t['id'])['created']) {
                $enqueued++;
                $jobs[] = 'verify_completed_tournament t:' . $t['id'];
            }
        }

        return ['enqueued' => $enqueued, 'skipped' => $skipped, 'paused' => false, 'jobs' => $jobs];
    }

    /** @return list<array{key: string, payload: array<string, mixed>, active: bool}> */
    public function scopes(string $type): array
    {
        $now = Clock::now();
        $today = $now->format('Y-m-d');
        $in = static fn (int $days): string => $now->modify('+' . $days . ' days')->format('Y-m-d');
        $tournaments = function (string $where, array $params) {
            return $this->db->fetchAll("SELECT id, start_date, end_date FROM pro_tournaments WHERE fantasy_eligible = 1 AND status NOT IN ('CANCELLED', 'COMPLETED') AND $where ORDER BY start_date", $params);
        };
        $scope = static fn (array $rows, bool $active = false): array => array_map(static fn (array $t): array => ['key' => 't:' . $t['id'], 'payload' => ['tournament_id' => (int) $t['id']], 'active' => $active || ($t['start_date'] <= $today && ($t['end_date'] ?? $t['start_date']) >= $today)], $rows);

        return match ($type) {
            'sync_season_calendar' => array_map(static fn (int $y): array => ['key' => 's:' . $y, 'payload' => ['season' => $y], 'active' => false],
                array_values(array_unique([(int) $now->format('Y'), (int) $now->format('n') >= 10 ? (int) $now->format('Y') + 1 : (int) $now->format('Y')]))),
            'sync_professional_players' => [['key' => 'tour_card_holders', 'payload' => ['system' => 'tour_card_holders'], 'active' => false]],
            'sync_pdc_rankings' => [['key' => 'pdc_order_of_merit', 'payload' => ['system' => 'pdc_order_of_merit'], 'active' => false]],
            // Změny termínů jen pokud v nejbližších 3 týdnech něco začíná
            'sync_upcoming_tournaments' => $tournaments('start_date BETWEEN ? AND ?', [$today, $in(21)]) === [] ? [] : [['key' => 's:' . $now->format('Y'), 'payload' => ['season' => (int) $now->format('Y'), 'type' => 'schedule_changes'], 'active' => false]],
            // Listina: turnaje do 14 dnů, dokud nejsou všichni potvrzení hráči ověření
            'sync_entry_lists' => $scope(array_values(array_filter($tournaments('start_date BETWEEN ? AND ?', [$today, $in(14)]), fn (array $t): bool => !$this->entryListVerified((int) $t['id'])))),
            'sync_withdrawals' => $scope($tournaments('start_date <= ? AND COALESCE(end_date, start_date) >= ?', [$in(3), $today])),
            'sync_tournament_draws' => $scope($tournaments('((start_date BETWEEN ? AND ? AND draw_published = 0) OR (start_date <= ? AND COALESCE(end_date, start_date) >= ?))', [$today, $in(2), $today, $today])),
            'sync_active_matches' => $scope($tournaments('start_date <= ? AND COALESCE(end_date, start_date) >= ?', [$today, $today]), true),
            // Ověření: turnaje s dokončenými, ale neověřenými zápasy (posledních 30 dní)
            'verify_pending_results' => array_map(static fn (array $t): array => ['key' => 't:' . $t['tournament_id'], 'payload' => ['tournament_id' => (int) $t['tournament_id']], 'active' => false],
                $this->db->fetchAll("SELECT DISTINCT m.tournament_id FROM pro_matches m JOIN pro_tournaments t ON t.id = m.tournament_id
                    WHERE m.status = 'FINISHED' AND m.verification_status = 'PROVISIONAL' AND t.start_date >= ? LIMIT 10", [$now->modify('-30 days')->format('Y-m-d')])),
            'advance_gameweeks' => [['key' => 'all', 'payload' => [], 'active' => false]],
            'fantasy_notifications' => [['key' => 'all', 'payload' => [], 'active' => false]],
            default => [],
        };
    }

    private function entryListVerified(int $tournamentId): bool
    {
        $r = $this->db->fetch("SELECT COUNT(*) c, SUM(verification_status = 'VERIFIED') v FROM pro_tournament_entries WHERE tournament_id = ? AND status = 'CONFIRMED'", [$tournamentId]);

        return (int) $r['c'] > 0 && (int) $r['v'] === (int) $r['c'];
    }

    private function eventEnabled(string $type): bool
    {
        return $this->db->fetch('SELECT 1 FROM fantasy_sync_schedule WHERE job_type = ? AND enabled = 1', [$type]) !== null;
    }
}
