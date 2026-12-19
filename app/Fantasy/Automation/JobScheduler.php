<?php

declare(strict_types=1);

namespace App\Fantasy\Automation;

use App\Core\Database;
use App\Fantasy\Data\EntryLists;
use App\Fantasy\FantasySettings;
use App\Fantasy\Support\Clock;

/**
 * Plánovač (CRON tick): podle fantasy_sync_schedule zařadí úlohy, jejichž interval uplynul.
 * Rozsah úloh se odvozuje od kalendáře (turnaje, které právě běží nebo brzy začínají), takže se
 * neplatí za dotazy na turnaje, kde se nic neděje. DAILY = jednou denně (nebo v jeden den týdne) po run_at v pásmu cron_timezone;
 * když server v tu dobu neběžel, úloha se zařadí při nejbližším spuštění. Duplicitě brání dedupe_key s časovým oknem.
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
        foreach ($this->db->fetchAll("SELECT * FROM fantasy_sync_schedule WHERE enabled = 1 AND implemented = 1 AND trigger_kind IN ('INTERVAL', 'DAILY') ORDER BY sort_order") as $s) {
            $interval = max(5, (int) $s['interval_minutes']);
            $slot = $s['trigger_kind'] === 'DAILY' ? $this->slot((string) ($s['run_at'] ?? '06:00:00'), $s['weekday'] === null ? null : (int) $s['weekday']) : null;
            if ($slot !== null ? $s['last_enqueued_at'] !== null && (string) $s['last_enqueued_at'] >= $slot->format('Y-m-d H:i:s') : $s['last_enqueued_at'] !== null && (new \DateTimeImmutable((string) $s['last_enqueued_at'], new \DateTimeZone('UTC')))->modify('+' . $interval . ' minutes') > $now) {
                continue;
            }
            $window = $slot !== null ? $slot->format('Y-m-d H:i') : intdiv($now->getTimestamp(), $interval * 60);
            foreach ($this->scopes((string) $s['job_type']) as $scope) {
                $r = $this->queue->enqueue((string) $s['job_type'], $scope['key'], $scope['payload'], (int) $s['priority'] - ($scope['active'] ? 1 : 0), $s['job_type'] . '|' . $scope['key'] . '|' . ($scope['once'] ?? $window));
                if ($r['created']) {
                    $enqueued++;
                    $jobs[] = $s['job_type'] . ' ' . $scope['key'];
                } else {
                    $skipped++;
                }
            }
            $this->db->query('UPDATE fantasy_sync_schedule SET last_enqueued_at = ? WHERE job_type = ?', [$now->format('Y-m-d H:i:s'), $s['job_type']]);
        }
        return ['enqueued' => $enqueued, 'skipped' => $skipped, 'paused' => false, 'jobs' => $jobs];
    }

    /** Poslední okamžik (UTC), kdy se měla denní nebo týdenní úloha spustit. */
    private function slot(string $runAt, ?int $weekday): \DateTimeImmutable
    {
        $local = Clock::now()->setTimezone(new \DateTimeZone($this->settings->string('cron_timezone')));
        [$h, $m] = array_map('intval', explode(':', $runAt));
        $slot = $local->setTime($h, $m);
        if ($slot > $local) {
            $slot = $slot->modify('-1 day');
        }
        while ($weekday !== null && (int) $slot->format('N') !== $weekday) {
            $slot = $slot->modify('-1 day');
        }

        return $slot->setTimezone(new \DateTimeZone('UTC'));
    }

    /** @return list<array{key: string, payload: array<string, mixed>, active: bool, once?: string}> */
    public function scopes(string $type): array
    {
        $now = Clock::now();
        $today = $now->format('Y-m-d');
        $in = static fn (int $days): string => $now->modify(sprintf('%+d days', $days))->format('Y-m-d');
        $tournaments = function (string $where, array $params) {
            return $this->db->fetchAll("SELECT id, external_code, season, start_date, end_date, category, field_size FROM pro_tournaments WHERE (fantasy_eligible = 1 OR EXISTS (SELECT 1 FROM fantasy_gameweek_tournaments gt WHERE gt.tournament_id = pro_tournaments.id)) AND status NOT IN ('CANCELLED', 'COMPLETED') AND $where ORDER BY start_date", $params);
        };
        $scope = static fn (array $rows, bool $active = false): array => array_map(static fn (array $t): array => ['key' => 't:' . $t['id'], 'payload' => ['tournament_id' => (int) $t['id']], 'active' => $active || ($t['start_date'] <= $today && ($t['end_date'] ?? $t['start_date']) >= $today)], $rows);

        return match ($type) {
            // Ročník, kde už nic nezačne, se neptá; příští ročník od října
            'sync_season_calendar' => array_map(static fn (int $y): array => ['key' => 's:' . $y, 'payload' => ['season' => $y], 'active' => false],
                array_values(array_filter(array_unique([(int) $now->format('Y'), (int) $now->format('n') >= 10 ? (int) $now->format('Y') + 1 : (int) $now->format('Y')]), fn (int $y): bool => $this->calendarOpen($y, $today)))),
            // Tour Card se rozdávají v lednu (Q-School)
            'sync_professional_players' => (int) $now->format('n') > 2 ? [] : [['key' => 'tour_card_holders', 'payload' => ['system' => 'tour_card_holders'], 'active' => false]],
            'sync_pdc_rankings' => [['key' => 'pdc_order_of_merit', 'payload' => ['system' => 'pdc_order_of_merit'], 'active' => false]],
            // Změny termínů jen pokud v nejbližších 3 týdnech něco začíná
            'sync_upcoming_tournaments' => $tournaments('start_date BETWEEN ? AND ?', [$today, $in(21)]) === [] ? [] : [['key' => 's:' . $now->format('Y'), 'payload' => ['season' => (int) $now->format('Y'), 'type' => 'schedule_changes'], 'active' => false]],
            // Dartscores: los od 7 dnů předem, výsledky každý den turnaje a po něm, dokud není uzavřený. Players Championship se losuje až v den turnaje.
            'sync_dartscores' => $scope($tournaments("start_date <= IF(category = 'PLAYERS_CHAMPIONSHIP', ?, ?) AND COALESCE(end_date, start_date) >= ?", [$today, $in(7), $in(-30)])),
            // Listina přes placené hledání: jen do 7 dnů před začátkem a jen dokud není známé celé pole
            'sync_entry_lists' => $scope(array_values(array_filter($tournaments("category <> 'PLAYERS_CHAMPIONSHIP' AND start_date > ? AND start_date <= ?", [$today, $in(7)]), fn (array $t): bool => !$this->fieldKnown($t)))),
            // Odhlášení: jednou, v posledních dvou hodinách před uzávěrkou otevřeného kola
            'sync_withdrawals' => array_map(static fn (array $g): array => ['key' => 't:' . $g['tournament_id'], 'payload' => ['tournament_id' => (int) $g['tournament_id']], 'active' => true, 'once' => 'deadline:' . $g['id']],
                $this->db->fetchAll("SELECT g.id, gt.tournament_id FROM fantasy_gameweeks g JOIN fantasy_gameweek_tournaments gt ON gt.gameweek_id = g.id WHERE g.status = 'OPEN' AND g.deadline_at > ? AND g.deadline_at <= ?",
                    [$now->format('Y-m-d H:i:s'), $now->modify('+2 hours')->format('Y-m-d H:i:s')])),
            // Po skončení každý den znovu, dokud není turnaj kompletně ověřený
            'verify_completed_tournament' => $scope($tournaments('COALESCE(end_date, start_date) < ? AND COALESCE(end_date, start_date) >= ?', [$today, $in(-30)])),
            'sync_tournament_draws' => $scope($tournaments('((start_date BETWEEN ? AND ? AND draw_published = 0) OR (start_date <= ? AND COALESCE(end_date, start_date) >= ?))', [$today, $in(2), $today, $today])),
            'sync_active_matches' => $scope($tournaments('start_date <= ? AND COALESCE(end_date, start_date) >= ?', [$today, $today]), true),
            // Ověření: turnaje s dokončenými, ale neověřenými zápasy (posledních 30 dní)
            'verify_pending_results' => array_map(static fn (array $t): array => ['key' => 't:' . $t['tournament_id'], 'payload' => ['tournament_id' => (int) $t['tournament_id']], 'active' => false],
                $this->db->fetchAll("SELECT DISTINCT m.tournament_id FROM pro_matches m JOIN pro_tournaments t ON t.id = m.tournament_id
                    WHERE m.status = 'FINISHED' AND m.verification_status = 'PROVISIONAL' AND COALESCE(t.end_date, t.start_date) >= ?
                      AND (t.fantasy_eligible = 1 OR EXISTS (SELECT 1 FROM fantasy_gameweek_tournaments gt WHERE gt.tournament_id = t.id)) ORDER BY m.tournament_id LIMIT 10", [$now->modify('-14 days')->format('Y-m-d')])),
            'advance_gameweeks' => [['key' => 'all', 'payload' => [], 'active' => false]],
            'fantasy_notifications' => [['key' => 'all', 'payload' => [], 'active' => false]],
            default => [],
        };
    }

    /** Je pole turnaje kompletní? Když počet hráčů neznáme ani z minulého ročníku, stačí 32. @param array<string, mixed> $t */
    private function fieldKnown(array $t): bool
    {
        return (int) $this->db->fetch("SELECT COUNT(*) c FROM pro_tournament_entries WHERE tournament_id = ? AND status IN ('CONFIRMED', 'UNCONFIRMED')", [(int) $t['id']])['c'] >= ((new EntryLists($this->db))->expected($t) ?? 32);
    }

    private function calendarOpen(int $season, string $today): bool
    {
        return $this->db->fetch('SELECT 1 FROM pro_tournaments WHERE season = ? LIMIT 1', [$season]) === null
            || $this->db->fetch("SELECT 1 FROM pro_tournaments WHERE season = ? AND fantasy_eligible = 1 AND status <> 'CANCELLED' AND (start_date IS NULL OR start_date > ?) LIMIT 1", [$season, $today]) !== null;
    }
}
