<?php

declare(strict_types=1);

namespace App\Career\Engine;

use App\Core\Database;

/** Enginy herního světa nad jedním připojením kariérní DB (jednoduchý kontejner, žádné mikroslužby). */
final class CareerWorld
{
    public readonly CareerRules $rules;
    public readonly CareerChronicle $chronicle;
    public readonly RankingEngine $rankings;
    public readonly FinanceEngine $finance;
    public readonly TournamentEngine $tournaments;
    public readonly MatchEngine $matches;
    public readonly WorldGenerator $generator;
    public readonly SeasonCloser $closer;
    public readonly CareerCalibration $calibration;

    public function __construct(public readonly Database $db, PlayerProfileFactory $profiles)
    {
        $this->rules = new CareerRules($db);
        $this->chronicle = new CareerChronicle($db);
        $this->rankings = new RankingEngine($db);
        $this->finance = new FinanceEngine($db, $this->rules, $this->chronicle);
        $this->tournaments = new TournamentEngine($db, $this->rankings, $this->finance, $this->chronicle, $this->rules);
        $this->calibration = new CareerCalibration($db, $profiles, $this->chronicle);
        $this->matches = new MatchEngine($db, $this->tournaments, $this->calibration);
        $this->generator = new WorldGenerator($db, $profiles);
        $this->closer = new SeasonCloser($db, $this->rankings, $this->rules, $this->chronicle, $this->generator);
    }

    /**
     * Měsíční zpracování: expirace v žebříčcích, sponzoři, exhibice, forma se vrací k průměru.
     *
     * @param array<string, mixed> $career
     */
    public function monthly(array $career, string $date): void
    {
        $careerId = (int) $career['id'];
        // Peníze se obhajují u stejného turnaje o okno později (zrušení turnaje vrací výročí)
        $this->rankings->alignToCorrespondingEvents($careerId);
        foreach (['pdc_order_of_merit', 'protour_order_of_merit', 'european_tour_order_of_merit'] as $system) {
            $this->rankings->recompute($careerId, $system, $date);
        }
        $user = $this->tournaments->userPlayer($careerId);
        if ($user === null) {
            return;
        }
        $rank = $this->rankings->positions($careerId, 'pdc_order_of_merit')[(int) $user['id']] ?? null;
        $hasCard = $user['tour_card_until'] !== null && (int) $user['tour_card_until'] >= (int) $career['current_season'];
        $this->finance->monthly($career, $date, $rank, $hasCard);
        // Forma se bez zápasů vrací k 50, únava odpočinkem klesá
        $this->db->query(
            'UPDATE career_player_attributes SET form = ROUND(CAST(form AS SIGNED) + (50 - CAST(form AS SIGNED)) * 0.3), fatigue = IF(fatigue > 10, fatigue - 10, 0) WHERE career_id = ?',
            [$careerId]
        );
    }
}
