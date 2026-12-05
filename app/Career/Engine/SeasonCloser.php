<?php

declare(strict_types=1);

namespace App\Career\Engine;

use App\Career\Support\DeterministicRandom;
use App\Career\Support\GameDate;
use App\Core\Database;

/**
 * Konec sezóny (SeasonEngine + TourCardEngine + PlayerDevelopmentEngine):
 * shrnutí sezóny, Tour Card (top 64, Challenge a Development Tour, propadlé karty),
 * vývoj a stárnutí hráčů, konce kariér a noví talenti. Idempotentní přes shrnutí sezóny.
 */
final class SeasonCloser
{
    public function __construct(
        private readonly Database $db,
        private readonly RankingEngine $rankings,
        private readonly CareerRules $rules,
        private readonly CareerChronicle $chronicle,
        private readonly WorldGenerator $generator,
    ) {
    }

    /** @param array<string, mixed> $career */
    public function close(array $career, int $season, string $date): array
    {
        $careerId = (int) $career['id'];
        if ($this->db->fetch('SELECT 1 FROM career_season_summaries WHERE career_id = ? AND season = ?', [$careerId, $season]) !== null) {
            return ['already_closed' => true];
        }
        $this->rankings->recomputeAll($careerId, $date);
        $summary = $this->summary($careerId, $season);
        $cards = $this->tourCards($career, $season, $date);
        $developed = $this->develop($career, $season);
        $retired = $this->retirements($career, $season, $date);
        $talents = $this->generator->generate($careerId, (int) $career['simulation_seed'], 30, 'talent', $season + 1, 'talents-' . ($season + 1), (float) ($career['strength_scale'] ?? 1.0));
        $summary['world'] = ['tour_cards' => $cards, 'developed' => $developed, 'retired' => $retired, 'new_talents' => $talents];
        $this->db->insert('career_season_summaries', ['career_id' => $careerId, 'season' => $season, 'summary' => json_encode($summary, JSON_UNESCAPED_UNICODE)]);
        $this->chronicle->news($careerId, $date, 'season', 'Sezóna ' . $season . ' skončila',
            'Do další sezóny jde ' . $cards['holders_next'] . ' držitelů Tour Card. ' . $talents . ' nových talentů, ' . $retired . ' hráčů ukončilo kariéru.', 'season-end:' . $season, 2);

        return $summary;
    }

    /** @return array<string, mixed> */
    private function summary(int $careerId, int $season): array
    {
        $user = $this->db->fetch('SELECT * FROM career_players WHERE career_id = ? AND is_user = 1', [$careerId]);
        if ($user === null) {
            return [];
        }
        $uid = (int) $user['id'];
        $matches = $this->db->fetchAll(
            'SELECT m.* FROM career_matches m JOIN career_tournaments t ON t.id = m.career_tournament_id
             WHERE m.career_id = ? AND t.season = ? AND m.status = \'completed\' AND (m.player1_id = ? OR m.player2_id = ?)',
            [$careerId, $season, $uid, $uid]
        );
        $won = 0;
        $avgs = [];
        $best = null;
        foreach ($matches as $m) {
            $first = (int) $m['player1_id'] === $uid;
            $won += (int) $m['winner_id'] === $uid ? 1 : 0;
            $a = $first ? $m['p1_average'] : $m['p2_average'];
            if ($a !== null) {
                $avgs[] = (float) $a;
                $best = max($best ?? 0, (float) $a);
            }
        }
        $ranks = [];
        foreach ($this->db->fetchAll('SELECT ranking_system, position, amount FROM career_rankings WHERE career_id = ? AND career_player_id = ?', [$careerId, $uid]) as $r) {
            $ranks[$r['ranking_system']] = ['position' => (int) $r['position'], 'amount' => (float) $r['amount']];
        }
        $earned = (float) ($this->db->fetch(
            'SELECT COALESCE(SUM(amount), 0) AS s FROM career_financial_transactions WHERE career_id = ? AND type = \'prize_money\' AND game_date BETWEEN ? AND ?',
            [$careerId, sprintf('%04d-01-01', $season), sprintf('%04d-01-31', $season + 1)]
        )['s'] ?? 0);
        $titles = (int) ($this->db->fetch(
            'SELECT COUNT(*) AS n FROM career_tournaments WHERE career_id = ? AND season = ? AND winner_player_id = ?',
            [$careerId, $season, $uid]
        )['n'] ?? 0);

        return [
            'season' => $season,
            'matches' => count($matches),
            'won' => $won,
            'average' => $avgs === [] ? null : round(array_sum($avgs) / count($avgs), 2),
            'best_average' => $best,
            'titles' => $titles,
            'prize_money' => $earned,
            'rankings' => $ranks,
            'tour_card_until' => $user['tour_card_until'] !== null ? (int) $user['tour_card_until'] : null,
        ];
    }

    /**
     * Tour Card pro další sezónu: top N PDC Order of Merit, nejlepší z Challenge a Development Tour.
     * Ostatním končící karta propadne.
     *
     * @param array<string, mixed> $career
     * @return array<string, int>
     */
    private function tourCards(array $career, int $season, string $date): array
    {
        $careerId = (int) $career['id'];
        $next = $season + 1;
        $years = (int) $this->rules->get('tour_card_years', $next, 2);
        $until = $next + $years - 1;
        $top = (int) $this->rules->get('tour_card_retain_top', $next, 64);
        $user = $this->db->fetch('SELECT * FROM career_players WHERE career_id = ? AND is_user = 1', [$careerId]);
        $uid = (int) ($user['id'] ?? 0);
        $userHadCard = $user !== null && $user['tour_card_until'] !== null && (int) $user['tour_card_until'] >= $season;
        $granted = 0;

        $grant = function (int $pid, string $route) use ($careerId, $next, $until, $uid, $date, &$granted): void {
            $p = $this->db->fetch('SELECT tour_card_until FROM career_players WHERE id = ?', [$pid]);
            if ($p['tour_card_until'] !== null && (int) $p['tour_card_until'] >= $until) {
                return;
            }
            $this->db->update('career_players', ['tour_card_until' => $until, 'tour_card_route' => $route], 'id = :pid', ['pid' => $pid]);
            $granted++;
            if ($pid === $uid) {
                $this->chronicle->achievement($careerId, $date, 'tour_card', 'Tour Card: ' . $route, 'Platnost ' . $next . '–' . $until . '.', 'tour_card:' . $next);
                $this->chronicle->news($careerId, $date, 'tour_card', 'Máš Tour Card na sezóny ' . $next . '–' . $until, $route, 'tc-user:' . $next, 3, true);
            }
        };
        foreach ($this->db->fetchAll(
            'SELECT career_player_id FROM career_rankings WHERE career_id = ? AND ranking_system = \'pdc_order_of_merit\' AND position <= ? ORDER BY position',
            [$careerId, $top]
        ) as $r) {
            $grant((int) $r['career_player_id'], 'Top ' . $top . ' Order of Merit');
        }
        foreach ([['challenge_tour_order_of_merit', 'challenge_tour_cards', 'Challenge Tour'], ['development_tour_order_of_merit', 'development_tour_cards', 'Development Tour']] as [$system, $rule, $label]) {
            $n = (int) $this->rules->get($rule, $next, 2);
            $given = 0;
            foreach ($this->db->fetchAll(
                'SELECT r.career_player_id, p.tour_card_until FROM career_rankings r JOIN career_players p ON p.id = r.career_player_id
                 WHERE r.career_id = ? AND r.ranking_system = ? ORDER BY r.position',
                [$careerId, $system]
            ) as $r) {
                if ($given >= $n) {
                    break;
                }
                if ($r['tour_card_until'] !== null && (int) $r['tour_card_until'] >= $next) {
                    continue;
                }
                $grant((int) $r['career_player_id'], $season . ' ' . $label);
                $given++;
            }
        }
        $lost = (int) ($this->db->fetch(
            'SELECT COUNT(*) AS n FROM career_players WHERE career_id = ? AND tour_card_until = ? AND status = \'active\'',
            [$careerId, $season]
        )['n'] ?? 0);
        if ($userHadCard && $user !== null) {
            $now = $this->db->fetch('SELECT tour_card_until FROM career_players WHERE id = ?', [$uid]);
            if ((int) $now['tour_card_until'] < $next) {
                $this->chronicle->news($careerId, $date, 'tour_card', 'Přišel jsi o Tour Card', 'Cesta zpět vede přes Q-School nebo Challenge Tour.', 'tc-lost:' . $season, 3, true);
            }
        }
        $holders = (int) ($this->db->fetch('SELECT COUNT(*) AS n FROM career_players WHERE career_id = ? AND status = \'active\' AND tour_card_until >= ?', [$careerId, $next])['n'] ?? 0);

        return ['granted' => $granted, 'lost' => $lost, 'holders_next' => $holders];
    }

    /** Stárnutí a vývoj: mladí se zlepšují, po třicítce pomalu klesají. */
    private function develop(array $career, int $season): int
    {
        $careerId = (int) $career['id'];
        $rows = $this->db->fetchAll(
            'SELECT p.id, p.is_user, p.birth_date, a.three_dart_average, a.first9_average, a.checkout_pct, a.consistency
             FROM career_players p JOIN career_player_attributes a ON a.career_player_id = p.id
             WHERE p.career_id = ? AND p.status = \'active\'',
            [$careerId]
        );
        foreach ($rows as $r) {
            $rng = DeterministicRandom::for((int) $career['simulation_seed'], 'develop', (string) $season, (string) $r['id']);
            $age = GameDate::ageOn($r['birth_date'], sprintf('%04d-12-31', $season));
            $delta = match (true) {
                $age === null => $rng->gaussian(0.0, 0.6),
                $age < 21 => $rng->gaussian(2.2, 1.2),
                $age < 25 => $rng->gaussian(1.2, 0.9),
                $age < 30 => $rng->gaussian(0.3, 0.7),
                $age < 36 => $rng->gaussian(-0.3, 0.6),
                $age < 42 => $rng->gaussian(-0.9, 0.6),
                default => $rng->gaussian(-1.6, 0.7),
            };
            if ((int) $r['is_user'] === 1) {
                // Uživatel roste hlavně tréninkem; věk působí jen polovinou
                $delta /= 2;
            } else {
                // Soupeři žijí v přepočteném světě: vývoj se zmenší stejným měřítkem
                $delta *= (float) ($career['strength_scale'] ?? 1.0);
            }
            $avg = max(20.0, min(110.0, (float) $r['three_dart_average'] + $delta));
            $this->db->query(
                'UPDATE career_player_attributes SET three_dart_average = ?, first9_average = ?, checkout_pct = ?,
                    scoring = ?, consistency = ?, form = 50, fatigue = 0 WHERE career_player_id = ?',
                [round($avg, 2), round(max(20.0, (float) $r['first9_average'] + $delta * 1.05), 2), round(max(5.0, min(60.0, (float) $r['checkout_pct'] + $delta * 0.3)), 2),
                    (int) round(max(1, min(99, ($avg * 1.06 - 30) / 85 * 100))), (int) max(1, min(99, (int) $r['consistency'] + (int) round($delta / 2))), (int) $r['id']]
            );
        }

        return count($rows);
    }

    private function retirements(array $career, int $season, string $date): int
    {
        $careerId = (int) $career['id'];
        $retired = 0;
        $rows = $this->db->fetchAll(
            'SELECT p.id, p.birth_date, p.first_name, p.last_name, p.tour_card_until, p.origin FROM career_players p
             WHERE p.career_id = ? AND p.status = \'active\' AND p.is_user = 0',
            [$careerId]
        );
        foreach ($rows as $r) {
            $age = GameDate::ageOn($r['birth_date'], sprintf('%04d-12-31', $season));
            $card = $r['tour_card_until'] !== null && (int) $r['tour_card_until'] > $season;
            $chance = match (true) {
                $age === null => $card ? 0.0 : 0.02,
                $age >= 58 => 0.6,
                $age >= 50 => $card ? 0.1 : 0.3,
                $age >= 44 => $card ? 0.03 : 0.12,
                default => $card ? 0.0 : 0.03,
            };
            $rng = DeterministicRandom::for((int) $career['simulation_seed'], 'retire', (string) $season, (string) $r['id']);
            if ($chance > 0 && $rng->float() < $chance) {
                $this->db->update('career_players', ['status' => 'retired', 'retired_on' => $date], 'id = :pid', ['pid' => (int) $r['id']]);
                $retired++;
                if ($r['origin'] === 'pdc_reference') {
                    $this->chronicle->news($careerId, $date, 'retirement', $r['first_name'] . ' ' . $r['last_name'] . ' končí kariéru', 'Herní událost, ne skutečná zpráva.', 'retire:' . $r['id']);
                }
            }
        }

        return $retired;
    }
}
