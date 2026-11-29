<?php

declare(strict_types=1);

namespace App\Career\Engine;

use App\Career\Support\DeterministicRandom;
use App\Career\Support\GameDate;
use App\Core\Database;

/**
 * Sezóna herního světa: kalendář turnajů a časová osa událostí uživatele.
 *
 * Když pro sezónu existují referenční edice PDC, zkopírují se (is_simulated = 0). Jinak vznikne
 * strukturální kalendář profesionálního okruhu označený jako simulovaný a bez prize money (ADR-6).
 */
final class SeasonEngine
{
    /** Registrace u vygenerovaných turnajů končí týden před startem (simulační pravidlo). */
    public const SIMULATED_REGISTRATION_DAYS = 7;

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @param array<string, mixed> $career řádek career_saves
     * @param array<string, mixed> $player hráč uživatele (career_players)
     * @return array{season:int,is_simulated:bool,source:string,tournaments:int,events:int}
     */
    public function openSeason(array $career, int $season, array $player, string $fromDate): array
    {
        $careerId = (int) $career['id'];
        $editions = $this->referenceEditions($season);
        $simulated = $editions === [];
        $tournaments = $simulated
            ? $this->generatedCalendar($season, (int) $career['simulation_seed'])
            : array_map(fn (array $e): array => $this->fromEdition($e), $editions);
        usort($tournaments, static fn (array $a, array $b): int => [$a['start_date'], $a['name']] <=> [$b['start_date'], $b['name']]);

        $this->db->insert('career_seasons', [
            'career_id' => $careerId,
            'season' => $season,
            'status' => 'active',
            'start_date' => sprintf('%04d-01-01', $season),
            'end_date' => sprintf('%04d-12-31', $season),
            'is_simulated' => $simulated ? 1 : 0,
            'calendar_source' => $simulated ? 'generated' : 'pdc_reference',
        ]);

        $events = 0;
        foreach ($tournaments as $t) {
            $id = $this->db->insert('career_tournaments', [
                'career_id' => $careerId,
                'season' => $season,
                'pdc_edition_id' => $t['pdc_edition_id'],
                'name' => $t['name'],
                'category' => $t['category'],
                'tier' => $t['tier'],
                'start_date' => $t['start_date'],
                'end_date' => $t['end_date'],
                'registration_deadline' => $t['registration_deadline'],
                'venue_name' => $t['venue_name'],
                'city' => $t['city'],
                'field_size' => $t['field_size'],
                'is_ranking' => $t['is_ranking'] ? 1 : 0,
                'entry_requirement' => $t['entry_requirement'],
                'format' => $t['format'] !== null ? json_encode($t['format']) : null,
                'is_simulated' => $simulated ? 1 : 0,
            ]);
            if ($t['start_date'] < $fromDate || !self::eligible($t, $player, (string) $career['start_level'], $season)) {
                continue;
            }
            $registration = max((string) $t['registration_deadline'], $fromDate);
            $this->event($careerId, $registration, 10, 'registration', $id, 'Registrace: ' . $t['name'], 'reg:' . $id, [
                'deadline' => $t['registration_deadline'],
                'deadline_simulated' => $t['deadline_simulated'],
            ], true);
            $this->event($careerId, $t['start_date'], 50, 'tournament_start', $id, 'Začíná ' . $t['name'], 'start:' . $id);
            $events += 2;
        }
        $this->event($careerId, sprintf('%04d-12-31', $season), 900, 'season_end', null, 'Konec sezóny ' . $season, 'season_end:' . $season, [], true);

        return ['season' => $season, 'is_simulated' => $simulated, 'source' => $simulated ? 'generated' : 'pdc_reference', 'tournaments' => count($tournaments), 'events' => $events + 1];
    }

    /**
     * Smí se hráč uživatele na turnaj přihlásit? Úroveň začátku kariéry určuje okruh (fáze 3 to nahradí
     * kvalifikačními pravidly verzovanými podle sezóny).
     *
     * @param array<string, mixed> $t
     * @param array<string, mixed> $player
     */
    public static function eligible(array $t, array $player, string $startLevel, int $season): bool
    {
        $hasCard = $player['tour_card_until'] !== null && (int) $player['tour_card_until'] >= $season;

        return match ($t['entry_requirement']) {
            'invitation' => false,
            'tour_card' => $hasCard,
            'no_tour_card' => !$hasCard && ($t['tier'] === 'qschool' || $startLevel !== 'amateur'),
            default => true,
        };
    }

    /** @return list<array<string, mixed>> */
    private function referenceEditions(int $season): array
    {
        return $this->db->fetchAll(
            'SELECT e.id, e.name, e.start_date, e.end_date, e.field_size, e.format, e.verification_status,
                    t.category, t.is_ranking, v.name AS venue_name, v.city
             FROM pdc_tournament_editions e
             JOIN pdc_tournaments t ON t.id = e.tournament_id
             LEFT JOIN pdc_venues v ON v.id = e.venue_id
             WHERE e.season = ?
             ORDER BY e.start_date, e.id',
            [$season]
        );
    }

    /**
     * @param array<string, mixed> $e
     * @return array<string, mixed>
     */
    private function fromEdition(array $e): array
    {
        $tier = self::tierFor((string) $e['category']);
        $format = $e['format'] !== null ? json_decode((string) $e['format'], true) : null;

        return [
            'pdc_edition_id' => (int) $e['id'],
            'name' => $e['name'],
            'category' => $e['category'],
            'tier' => $tier,
            'start_date' => $e['start_date'],
            'end_date' => $e['end_date'],
            // Oficiální uzávěrky zatím importér nenese – simulační pravidlo, v události je to označené.
            'registration_deadline' => GameDate::addDays((string) $e['start_date'], -self::SIMULATED_REGISTRATION_DAYS),
            'deadline_simulated' => true,
            'venue_name' => $e['venue_name'],
            'city' => $e['city'],
            'field_size' => $e['field_size'] !== null ? (int) $e['field_size'] : null,
            'is_ranking' => (bool) $e['is_ranking'],
            'entry_requirement' => self::requirementFor($tier),
            'format' => $format,
        ];
    }

    public static function tierFor(string $category): string
    {
        $c = strtolower($category);

        return match (true) {
            str_contains($c, 'q-school') || str_contains($c, 'qschool') || str_contains($c, 'qualifying') => 'qschool',
            str_contains($c, 'challenge') => 'challenge',
            str_contains($c, 'development') => 'development',
            str_contains($c, 'players') || str_contains($c, 'protour') || str_contains($c, 'pro-tour') => 'protour',
            str_contains($c, 'european') => 'european',
            str_contains($c, 'major') || str_contains($c, 'world') => 'major',
            str_contains($c, 'regional') || str_contains($c, 'affiliate') || str_contains($c, 'amateur') => 'regional',
            default => 'other',
        };
    }

    public static function requirementFor(string $tier): string
    {
        return match ($tier) {
            'qschool', 'challenge', 'development' => 'no_tour_card',
            'protour', 'european' => 'tour_card',
            'major' => 'invitation',
            default => 'open',
        };
    }

    /**
     * Strukturální kalendář bez oficiálních dat. Názvy jsou obecné, nic se nevydává za skutečný turnaj PDC.
     *
     * @return list<array<string, mixed>>
     */
    private function generatedCalendar(int $season, int $seed): array
    {
        $rng = DeterministicRandom::for($seed, 'calendar', (string) $season);
        $cities = ['Praha', 'Brno', 'Ostrava', 'Plzeň', 'Wien', 'Dortmund', 'Leipzig', 'Rotterdam', 'Antwerpen', 'Milton Keynes', 'Wigan', 'Barnsley', 'Hildesheim', 'Kraków', 'Budapešť'];
        $out = [];
        $add = function (string $name, string $tier, string $start, int $days, ?int $field, bool $ranking) use (&$out, $rng, $cities): void {
            $out[] = [
                'pdc_edition_id' => null,
                'name' => $name,
                'category' => 'generated-' . $tier,
                'tier' => $tier,
                'start_date' => $start,
                'end_date' => GameDate::addDays($start, $days - 1),
                'registration_deadline' => GameDate::addDays($start, -self::SIMULATED_REGISTRATION_DAYS),
                'deadline_simulated' => true,
                'venue_name' => null,
                'city' => $rng->pick($cities),
                'field_size' => $field,
                'is_ranking' => $ranking,
                'entry_requirement' => self::requirementFor($tier),
                'format' => ['play' => 'legs', 'in' => 'straight', 'out' => 'double', 'simulated' => true],
            ];
        };

        // Majory (na pozvánku). Ostatní turnaje se s nimi nesmí překrývat.
        $majors = [
            ['Masters', self::nth($season, 2, 5, 4), 3, 24],
            ['Matchplay', self::nth($season, 7, 6, 3), 9, 32],
            ['Grand Prix', self::nth($season, 10, 1, 1), 7, 32],
            ['Grand Slam', self::nth($season, 11, 6, 2), 9, 32],
            ['Players Finals', self::nth($season, 11, 5, 4), 3, 64],
            ['World Championship', sprintf('%04d-12-10', $season), 21, 128],
        ];
        $blocked = [];
        foreach ($majors as [$name, $start, $days, $field]) {
            $add($name . ' ' . $season, 'major', $start, $days, $field, true);
            $blocked[] = [$start, GameDate::addDays($start, $days - 1)];
        }
        $free = static function (string $start, int $days) use (&$blocked): bool {
            $end = GameDate::addDays($start, $days - 1);
            foreach ($blocked as [$a, $b]) {
                if ($start <= $b && $end >= $a) {
                    return false;
                }
            }
            $blocked[] = [$start, $end];

            return true;
        };

        $add('Qualifying School ' . $season, 'qschool', self::nth($season, 1, 1, 2), 4, null, false);
        $blocked[] = [self::nth($season, 1, 1, 2), GameDate::addDays(self::nth($season, 1, 1, 2), 3)];

        // ProTour: dvojice jednodenních turnajů (pondělí, úterý), únor–listopad
        $n = 0;
        foreach ([2, 3, 4, 5, 6, 7, 8, 9, 10, 11] as $month) {
            foreach ([1, 3] as $week) {
                $monday = self::nth($season, $month, 1, $week);
                if ($n < 30 && $free($monday, 2)) {
                    $add('ProTour Event ' . ++$n, 'protour', $monday, 1, 128, true);
                    $add('ProTour Event ' . ++$n, 'protour', GameDate::addDays($monday, 1), 1, 128, true);
                }
            }
        }
        // Evropská série: víkendy pátek–neděle
        $n = 0;
        foreach ([2, 3, 4, 5, 6, 7, 8, 9, 9, 10, 10, 11] as $i => $month) {
            $friday = self::nth($season, $month, 5, $i % 2 === 0 ? 2 : 4);
            if ($free($friday, 3)) {
                $add('European Series ' . ++$n, 'european', $friday, 3, 48, true);
            }
        }
        // Challenge a Development série (hráči bez Tour Card)
        foreach (['challenge' => [[3, 1], [5, 1], [7, 1], [9, 1], [10, 3]], 'development' => [[3, 3], [5, 3], [7, 3], [9, 3], [10, 1]]] as $tier => $slots) {
            $n = 0;
            foreach ($slots as [$month, $week]) {
                $saturday = self::nth($season, $month, 6, $week);
                if ($free($saturday, 2)) {
                    $add(ucfirst($tier) . ' Series ' . ++$n, $tier, $saturday, 2, 256, true);
                }
            }
        }
        // Regionální open turnaje: každou druhou sobotu, kde je volno
        $n = 0;
        for ($day = self::nth($season, 1, 6, 3); $day <= sprintf('%04d-12-05', $season); $day = GameDate::addDays($day, 14)) {
            if ($free($day, 1)) {
                $add('Regional Open ' . ++$n, 'regional', $day, 1, 64, false);
            }
        }

        return $out;
    }

    /** n-tý den v týdnu (1 = pondělí … 7 = neděle) v měsíci. */
    private static function nth(int $year, int $month, int $weekday, int $n): string
    {
        $first = GameDate::of(sprintf('%04d-%02d-01', $year, $month));
        $offset = ($weekday - (int) $first->format('N') + 7) % 7;

        return $first->modify('+' . ($offset + 7 * ($n - 1)) . ' days')->format('Y-m-d');
    }

    /** @param array<string, mixed> $payload */
    private function event(int $careerId, string $date, int $sequence, string $type, ?int $tournamentId, string $title, string $key, array $payload = [], bool $decision = false): void
    {
        $this->db->insert('career_events', [
            'career_id' => $careerId,
            'game_date' => $date,
            'sequence' => $sequence,
            'type' => $type,
            'status' => 'pending',
            'requires_decision' => $decision ? 1 : 0,
            'career_tournament_id' => $tournamentId,
            'title' => mb_substr($title, 0, 200),
            'payload' => $payload === [] ? null : json_encode($payload, JSON_UNESCAPED_UNICODE),
            'event_key' => $key,
        ]);
    }
}
