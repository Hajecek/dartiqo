<?php

declare(strict_types=1);

namespace App\Career\Engine;

use App\Career\Support\DeterministicRandom;
use App\Career\Support\GameDate;
use App\Core\Database;

/**
 * Sezóna herního světa: kalendář turnajů a časová osa událostí uživatele.
 *
 * Když pro sezónu existují referenční edice PDC, zkopírují se (is_simulated = 0). Sezóny bez vlastních
 * dat opakují poslední známý kalendář PDC: stejné turnaje, stejná prize money, termíny posunuté o roky
 * na stejný den v týdnu (datum označené jako odhadnuté). Každý turnaj se tak hraje každý rok a hráči
 * v něm obhajují prize money jako ve skutečnosti. Bez jakýchkoli referenčních dat vznikne strukturální
 * kalendář označený jako simulovaný (ADR-6).
 */
final class SeasonEngine
{
    /** Registrace u vygenerovaných turnajů končí týden před startem (simulační pravidlo). */
    public const SIMULATED_REGISTRATION_DAYS = 7;

    /**
     * Úrovně, které kariéra nehraje. Women's Series: hráči ve světě nemají pohlaví, pole by zůstalo
     * prázdné a turnaj by se jen zrušil. Do kalendáře se proto nedostanou a nejde se na ně přihlásit.
     */
    public const UNPLAYED_TIERS = ['womens'];

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @param array<string, mixed> $career řádek career_saves
     * @param array<string, mixed> $player hráč uživatele (career_players)
     * @return array{season:int,is_simulated:bool,source:string,tournaments:int,events:int,season_end:string}
     */
    public function openSeason(array $career, int $season, array $player, string $fromDate): array
    {
        $careerId = (int) $career['id'];
        $editions = $this->referenceEditions($season);
        $source = 'pdc_reference';
        if ($editions === []) {
            $editions = $this->repeatedEditions($season);
            $source = 'pdc_repeated';
        }
        $simulated = $editions === [];
        $tournaments = $simulated
            ? $this->generatedCalendar($season, (int) $career['simulation_seed'])
            : $this->placeEditions(array_map(function (array $e): array {
                $t = $this->fromEdition($e);
                $t['date_simulated'] = $t['date_simulated'] || !empty($e['repeated']);

                return $t;
            }, $editions), $season);
        $source = $simulated ? 'generated' : $source;
        usort($tournaments, static fn (array $a, array $b): int => [$a['start_date'], $a['name']] <=> [$b['start_date'], $b['name']]);
        $seasonEnd = sprintf('%04d-12-31', $season);
        foreach ($tournaments as $t) {
            $seasonEnd = max($seasonEnd, (string) $t['end_date']);
        }

        $this->db->insert('career_seasons', [
            'career_id' => $careerId,
            'season' => $season,
            'status' => 'active',
            'start_date' => $fromDate,
            'end_date' => $seasonEnd,
            'is_simulated' => $simulated || $source === 'pdc_repeated' ? 1 : 0,
            'calendar_source' => $source,
        ]);

        $events = 0;
        foreach ($tournaments as $t) {
            if (in_array($t['tier'], self::UNPLAYED_TIERS, true)) {
                continue;
            }
            if ($t['start_date'] < $fromDate) {
                // Turnaj začal před vstupem do sezóny (např. MS přes Nový rok) – ve světě se neodehraje
                continue;
            }
            $id = $this->db->insert('career_tournaments', [
                'career_id' => $careerId,
                'season' => $season,
                'pdc_edition_id' => $t['pdc_edition_id'],
                'name' => $t['name'],
                'category' => $t['category'],
                'tier' => $t['tier'],
                'start_date' => $t['start_date'],
                'end_date' => $t['end_date'],
                'date_simulated' => !empty($t['date_simulated']) ? 1 : 0,
                'registration_deadline' => $t['registration_deadline'],
                'venue_name' => $t['venue_name'],
                'city' => $t['city'],
                'field_size' => $t['field_size'],
                'is_ranking' => $t['is_ranking'] ? 1 : 0,
                'entry_requirement' => $t['entry_requirement'],
                'format' => $t['format'] !== null ? json_encode($t['format']) : null,
                'prize_fund' => $t['prize_fund'] ?? null,
                'prize_money' => isset($t['prize_money']) && $t['prize_money'] !== [] ? json_encode($t['prize_money']) : null,
                'is_simulated' => $simulated ? 1 : 0,
            ]);
            // Každý turnaj světa se odehraje, i když v něm uživatel není
            $this->event($careerId, $t['start_date'], 50, 'tournament_start', $id, 'Začíná ' . $t['name'], 'start:' . $id);
            $events++;
            if (!self::eligible($t, $player, (string) $career['start_level'], $season)) {
                continue;
            }
            $registration = max((string) $t['registration_deadline'], $fromDate);
            $this->event($careerId, $registration, 10, 'registration', $id, 'Registrace: ' . $t['name'], 'reg:' . $id, [
                'deadline' => $t['registration_deadline'],
                'deadline_simulated' => $t['deadline_simulated'],
            ], true);
            $events++;
        }
        // Měsíční zpracování (sponzoři, exhibice, expirace v žebříčcích)
        for ($month = GameDate::of(substr($fromDate, 0, 7) . '-01')->modify('+1 month'); $month->format('Y-m-d') <= $seasonEnd; $month = $month->modify('+1 month')) {
            $this->event($careerId, $month->format('Y-m-d'), 5, 'month', null, 'Nový měsíc', 'month:' . $month->format('Y-m'));
            $events++;
        }
        $this->event($careerId, $seasonEnd, 900, 'season_end', null, 'Konec sezóny ' . $season, 'season_end:' . $season, [], true);

        return ['season' => $season, 'is_simulated' => $simulated, 'source' => $source, 'tournaments' => count($tournaments), 'events' => $events + 1, 'season_end' => $seasonEnd];
    }

    /**
     * Starší uložené hry (fáze 1) mají události jen pro turnaje uživatele. Doplní chybějící starty
     * a měsíční události, aby se svět odehrál. Idempotentní.
     */
    public function ensureWorldEvents(int $careerId, string $fromDate): void
    {
        $this->db->query(
            'INSERT IGNORE INTO career_events (career_id, game_date, sequence, type, status, requires_decision, career_tournament_id, title, event_key)
             SELECT t.career_id, t.start_date, 50, \'tournament_start\', \'pending\', 0, t.id, CONCAT(\'Začíná \', t.name), CONCAT(\'start:\', t.id)
             FROM career_tournaments t WHERE t.career_id = ? AND t.status = \'scheduled\' AND t.start_date >= ?',
            [$careerId, $fromDate]
        );
        $this->db->query(
            'UPDATE career_events SET requires_decision = 0 WHERE career_id = ? AND type = \'tournament_start\' AND status = \'pending\'',
            [$careerId]
        );
    }

    /**
     * Smí se hráč uživatele na turnaj přihlásit? Turnaje na pozvánku se neregistrují (pozvánka podle žebříčku).
     *
     * @param array<string, mixed> $t
     * @param array<string, mixed> $player
     */
    public static function eligible(array $t, array $player, string $startLevel, int $season): bool
    {
        if (in_array($t['tier'] ?? '', self::UNPLAYED_TIERS, true)) {
            return false;
        }
        $hasCard = $player['tour_card_until'] !== null && (int) $player['tour_card_until'] >= $season;

        return match ($t['entry_requirement']) {
            'invitation' => false,
            'tour_card' => $hasCard,
            'no_tour_card' => !$hasCard && ($t['tier'] === 'qschool' || $startLevel !== 'amateur' || $t['tier'] === 'development'),
            default => !$hasCard || $t['tier'] === 'regional',
        };
    }

    /** @return list<array<string, mixed>> */
    private function referenceEditions(int $season): array
    {
        $rows = $this->db->fetchAll(
            'SELECT e.id, e.name, e.series, e.edition_no, e.start_date, e.end_date, e.date_status, e.field_size, e.format, e.prize_fund,
                    e.verification_status, t.category, t.is_ranking, t.name AS tournament_name, v.name AS venue_name, v.city
             FROM pdc_tournament_editions e
             JOIN pdc_tournaments t ON t.id = e.tournament_id
             LEFT JOIN pdc_venues v ON v.id = e.venue_id
             WHERE e.season = ?
             ORDER BY e.start_date IS NULL, e.start_date, e.series, e.edition_no, e.id',
            [$season]
        );
        foreach ($rows as &$r) {
            $r['prize_money'] = [];
            foreach ($this->db->fetchAll('SELECT code, prize_amount FROM pdc_tournament_rounds WHERE edition_id = ? AND prize_amount IS NOT NULL ORDER BY round_order', [(int) $r['id']]) as $round) {
                $r['prize_money'][$round['code']] = (float) $round['prize_amount'];
            }
            $r['series_total'] = $r['series'] !== null ? (int) ($this->db->fetch('SELECT COUNT(*) AS n FROM pdc_tournament_editions WHERE season = ? AND series = ?', [$season, $r['series']])['n'] ?? 1) : 1;
        }

        return $rows;
    }

    /**
     * Kalendář sezóny bez vlastních dat: edice poslední dřívější sezóny s daty, posunuté o celé roky
     * na stejný den v týdnu. Edice zůstává stejná (pdc_edition_id), takže jde o tentýž turnaj jako
     * v předchozích letech, včetně formátu a prize money.
     *
     * @return list<array<string, mixed>>
     */
    private function repeatedEditions(int $season): array
    {
        $base = $this->db->fetch('SELECT MAX(season) AS s FROM pdc_tournament_editions WHERE season < ?', [$season])['s'] ?? null;
        if ($base === null) {
            return [];
        }
        $years = $season - (int) $base;
        $out = [];
        foreach ($this->referenceEditions((int) $base) as $e) {
            if ($e['start_date'] !== null) {
                $start = self::sameWeekdayLater((string) $e['start_date'], $years);
                $e['end_date'] = GameDate::addDays($start, GameDate::diffDays((string) $e['start_date'], (string) $e['end_date']));
                $e['start_date'] = $start;
            }
            $e['repeated'] = true;
            $out[] = $e;
        }

        return $out;
    }

    /** Datum o $years let později ve stejný den v týdnu (nejbližší, nejvýš ±3 dny). */
    public static function sameWeekdayLater(string $date, int $years): string
    {
        $original = GameDate::of($date);
        $later = $original->modify('+' . $years . ' years');
        $shift = ((int) $original->format('N') - (int) $later->format('N') + 7) % 7;

        return $later->modify(($shift > 3 ? $shift - 7 : $shift) . ' days')->format('Y-m-d');
    }

    /**
     * @param array<string, mixed> $e
     * @return array<string, mixed>
     */
    private function fromEdition(array $e): array
    {
        $tier = self::tierFor((string) $e['category'], (string) $e['name'], (string) ($e['series'] ?? ''));
        $format = $e['format'] !== null ? json_decode((string) $e['format'], true) : null;

        return [
            'pdc_edition_id' => (int) $e['id'],
            'name' => $e['name'],
            'category' => $e['category'],
            'series' => $e['series'],
            'sequence' => (int) $e['edition_no'],
            'series_total' => (int) $e['series_total'],
            'tier' => $tier,
            'start_date' => $e['start_date'],
            'end_date' => $e['end_date'],
            'date_simulated' => $e['start_date'] === null,
            'registration_deadline' => $e['start_date'] !== null ? GameDate::addDays((string) $e['start_date'], -self::SIMULATED_REGISTRATION_DAYS) : null,
            'deadline_simulated' => true,
            'venue_name' => $e['venue_name'],
            'city' => $e['city'],
            'field_size' => $e['field_size'] !== null ? (int) $e['field_size'] : null,
            'is_ranking' => (bool) $e['is_ranking'],
            'entry_requirement' => self::requirementFor($tier),
            'format' => $format,
            'prize_fund' => $e['prize_fund'] !== null ? (float) $e['prize_fund'] : null,
            'prize_money' => $e['prize_money'],
        ];
    }

    /**
     * Turnajům bez ověřeného data přidělí typický termín v sezóně (simulované datum, v UI označené)
     * tak, aby se nepřekrývaly s turnaji, které datum mají.
     *
     * @param list<array<string, mixed>> $tournaments
     * @return list<array<string, mixed>>
     */
    private function placeEditions(array $tournaments, int $season): array
    {
        $blocked = [];
        foreach ($tournaments as $t) {
            if ($t['start_date'] !== null && in_array($t['tier'], ['major', 'world_series', 'european'], true)) {
                $blocked[] = [$t['start_date'], $t['end_date']];
            }
        }
        $collides = static function (string $start, string $end) use (&$blocked): bool {
            foreach ($blocked as [$a, $b]) {
                if ($start <= $b && $end >= $a) {
                    return true;
                }
            }

            return false;
        };
        foreach ($tournaments as &$t) {
            if ($t['start_date'] !== null) {
                continue;
            }
            [$start, $days] = $this->typicalSlot($t, $season);
            $end = GameDate::addDays($start, $days - 1);
            // Liga večerů se hraje souběžně s ostatními turnaji: neposouvá se a nic neblokuje
            $eveningLeague = self::isEveningLeague($t);
            for ($tries = 0; !$eveningLeague && $tries < 8 && $collides($start, $end) && in_array($t['tier'], ['major', 'world_series', 'european', 'protour'], true); $tries++) {
                $start = GameDate::addDays($start, 7);
                $end = GameDate::addDays($start, $days - 1);
            }
            if (!$eveningLeague && in_array($t['tier'], ['major', 'world_series', 'european'], true)) {
                $blocked[] = [$start, $end];
            }
            $t['start_date'] = $start;
            $t['end_date'] = $end;
            $t['registration_deadline'] = GameDate::addDays($start, -self::SIMULATED_REGISTRATION_DAYS);
        }

        return $tournaments;
    }

    /** @return array{0:string,1:int} [začátek, počet dní] – typický termín podle názvu a série */
    private function typicalSlot(array $t, int $season): array
    {
        $name = strtolower((string) $t['name'] . ' ' . (string) $t['category']);
        $seq = max(1, (int) ($t['sequence'] ?? 1));
        $total = max($seq, (int) ($t['series_total'] ?? 1));
        $spread = static function (int $firstMonth, int $lastMonth, int $weekday, int $days) use ($season, $seq, $total): array {
            $from = GameDate::of(sprintf('%04d-%02d-01', $season, $firstMonth));
            $to = GameDate::of(sprintf('%04d-%02d-28', $season, $lastMonth));
            $span = max(1, (int) $from->diff($to)->format('%a'));
            $day = $from->modify('+' . (int) round(($seq - 1) / max(1, $total - 1) * $span) . ' days');
            $offset = ($weekday - (int) $day->format('N') + 7) % 7;

            return [$day->modify('+' . $offset . ' days')->format('Y-m-d'), $days];
        };

        return match (true) {
            str_contains($name, 'q-school') || str_contains($name, 'q_school') || str_contains($name, 'qualifying school') => [self::nth($season, 1, 1, 2), 4],
            str_contains($name, 'masters') => [self::nth($season, 1, 3, 4), 5],
            str_contains($name, 'uk open') => [self::nth($season, 3, 5, 1), 3],
            // Liga večerů: první čtvrtek v únoru, jednou týdně, play-off po posledním večeru
            self::isEveningLeague($t) => [self::nth($season, 2, 4, 1), 7 * 16 + 1],
            str_contains($name, 'world cup') => [self::nth($season, 6, 4, 2), 4],
            str_contains($name, 'matchplay') => [self::nth($season, 7, 6, 3), 9],
            str_contains($name, 'grand prix') => [self::nth($season, 10, 1, 1), 7],
            str_contains($name, 'european championship') => [self::nth($season, 10, 4, 4), 4],
            str_contains($name, 'grand slam') => [self::nth($season, 11, 6, 2), 9],
            str_contains($name, 'players championship finals') || str_contains($name, 'players championship final') => [self::nth($season, 11, 5, 4), 3],
            str_contains($name, 'world series') => $spread(5, 10, 5, 2),
            $t['tier'] === 'protour' => $spread(2, 11, 1, 1),
            $t['tier'] === 'european' => $spread(3, 10, 5, 3),
            $t['tier'] === 'challenge' => $spread(3, 11, 6, 1),
            $t['tier'] === 'development' => $spread(3, 11, 6, 1),
            $t['tier'] === 'womens' => $spread(3, 11, 6, 1),
            $t['tier'] === 'qschool' => [self::nth($season, 1, 1, 2), 4],
            default => $spread(3, 11, 6, 1),
        };
    }

    /** Premier League PDC (liga večerů); regionální ligy jako ANZ Premier League jsou běžné turnaje. */
    private static function isEveningLeague(array $t): bool
    {
        return ($t['tier'] ?? '') === 'major' && stripos((string) $t['name'], 'premier league') !== false;
    }

    public static function tierFor(string $category, string $name = '', string $series = ''): string
    {
        $c = strtolower($category . ' ' . $name . ' ' . $series);

        return match (true) {
            str_contains($c, 'affiliate') || str_contains($c, 'regional') || str_contains($c, 'amateur') => 'regional',
            str_contains($c, 'q-school') || str_contains($c, 'q_school') || str_contains($c, 'qschool') || str_contains($c, 'qualifying') => 'qschool',
            str_contains($c, 'challenge') => 'challenge',
            str_contains($c, 'development') || str_contains($c, 'youth') => 'development',
            str_contains($c, 'women') => 'womens',
            str_contains($c, 'players championship final') => 'major',
            // World Series of Darts (Nordic, US, Bahrain … Darts Masters) jsou exhibice na pozvánku, ne majory; finále ano
            (str_contains($c, 'world_series') || str_contains($c, 'world series')) && !str_contains($c, 'finals') => 'world_series',
            str_contains($c, 'european tour') || str_contains($c, 'european_tour') => 'european',
            str_contains($c, 'players') || str_contains($c, 'protour') || str_contains($c, 'pro-tour') || str_contains($c, 'pro_tour') => 'protour',
            str_contains($c, 'major') || str_contains($c, 'world') || str_contains($c, 'premier') || str_contains($c, 'invitation') || str_contains($c, 'non_ranked') || str_contains($c, 'masters') => 'major',
            str_contains($c, 'european') => 'european',
            default => 'other',
        };
    }

    public static function requirementFor(string $tier): string
    {
        return match ($tier) {
            'qschool', 'challenge', 'development', 'womens' => 'no_tour_card',
            'protour', 'european' => 'tour_card',
            'major', 'world_series' => 'invitation',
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
                'prize_fund' => null,
                'prize_money' => [],
                'date_simulated' => true,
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
