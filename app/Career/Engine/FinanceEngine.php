<?php

declare(strict_types=1);

namespace App\Career\Engine;

use App\Career\Support\CareerException;
use App\Career\Support\DeterministicRandom;
use App\Career\Support\GameDate;
use App\Core\Database;

/**
 * Virtuální ekonomika kariéry (jen herní měna). Každý pohyb je transakce s unikátním klíčem,
 * zůstatek a celkové výdělky jsou na career_saves. Simulační částky jsou tak označené.
 */
final class FinanceEngine
{
    public const TRAINING = [
        'light' => ['cost' => 0, 'gain' => 0.15, 'fatigue' => 2],
        'normal' => ['cost' => 40, 'gain' => 0.3, 'fatigue' => 5],
        'hard' => ['cost' => 100, 'gain' => 0.5, 'fatigue' => 9],
    ];
    public const EQUIPMENT = [
        'darts' => ['name' => 'Nové šipky na míru', 'cost' => 180, 'consistency' => 2],
        'board' => ['name' => 'Turnajový terč a osvětlení', 'cost' => 400, 'scoring' => 1, 'consistency' => 1],
        'coach' => ['name' => 'Sezóna s osobním koučem', 'cost' => 2500, 'finishing' => 2, 'mental' => 2],
    ];

    public function __construct(private readonly Database $db, private readonly CareerRules $rules, private readonly CareerChronicle $chronicle)
    {
    }

    /** Zapíše pohyb a upraví zůstatek. Vrací false, když už se transakce zapsala dřív (idempotence). */
    public function book(int $careerId, string $date, string $type, float $amount, string $description, string $key, bool $simulated = false, bool $ranking = false, ?int $tournamentId = null): bool
    {
        $added = $this->db->query(
            'INSERT IGNORE INTO career_financial_transactions (career_id, game_date, type, amount, is_ranking, description, simulated_value, career_tournament_id, tx_key)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$careerId, $date, $type, $amount, $ranking ? 1 : 0, mb_substr($description, 0, 200), $simulated ? 1 : 0, $tournamentId, mb_substr($key, 0, 120)]
        )->rowCount() === 1;
        if ($added) {
            $earn = in_array($type, ['prize_money', 'sponsor', 'bonus', 'exhibition'], true) && $amount > 0 ? $amount : 0;
            $this->db->query('UPDATE career_saves SET balance = balance + ?, career_earnings = career_earnings + ? WHERE id = ?', [$amount, $earn, $careerId]);
        }

        return $added;
    }

    public function balance(int $careerId): float
    {
        return (float) ($this->db->fetch('SELECT balance FROM career_saves WHERE id = ?', [$careerId])['balance'] ?? 0);
    }

    /** Startovné při přihlášce. V realistické kariéře bez peněz nejde přihláška zaplatit. */
    public function entryFee(array $career, array $tournament, string $date): void
    {
        $fee = (float) (($this->rules->get('entry_fees', (int) $tournament['season'], [])[$tournament['tier']] ?? 0));
        if ($fee <= 0) {
            return;
        }
        if ($career['career_type'] === 'realistic' && $this->balance((int) $career['id']) < $fee) {
            throw new CareerException('Na startovné ' . number_format($fee, 0, ',', ' ') . ' £ nemáš dost peněz.', 409, 'insufficient_funds');
        }
        $this->book((int) $career['id'], $date, 'entry_fee', -$fee, 'Startovné: ' . $tournament['name'], 'fee:' . $tournament['id'], true, false, (int) $tournament['id']);
    }

    public function refundEntry(array $career, array $tournament, string $date): void
    {
        $paid = $this->db->fetch('SELECT amount FROM career_financial_transactions WHERE career_id = ? AND tx_key = ?', [(int) $career['id'], 'fee:' . $tournament['id']]);
        if ($paid !== null) {
            $this->book((int) $career['id'], $date, 'entry_fee', -(float) $paid['amount'], 'Vrácené startovné: ' . $tournament['name'], 'fee-refund:' . $tournament['id'], true, false, (int) $tournament['id']);
        }
    }

    public function travel(array $career, array $tournament, string $date): void
    {
        $cost = (float) (($this->rules->get('travel_costs', (int) $tournament['season'], [])[$tournament['tier']] ?? 0));
        if ($cost > 0) {
            $this->book((int) $career['id'], $date, 'travel', -$cost, 'Cesta a ubytování: ' . $tournament['name'], 'travel:' . $tournament['id'], true, false, (int) $tournament['id']);
        }
    }

    public function membership(array $career, int $season, string $date): void
    {
        $fee = (float) ($this->rules->get('membership_fee', $season, [])['tour_card'] ?? 0);
        if ($fee > 0) {
            $this->book((int) $career['id'], $date, 'membership', -$fee, 'Členský poplatek hráčské asociace ' . $season, 'membership:' . $season, true);
        }
    }

    /**
     * Měsíční zpracování: výplata sponzorů, konec smluv, nabídky nových sponzorů, občas exhibice.
     *
     * @param array<string, mixed> $career
     */
    public function monthly(array $career, string $date, ?int $userRank, bool $hasCard): void
    {
        $careerId = (int) $career['id'];
        foreach ($this->db->fetchAll('SELECT * FROM career_sponsors WHERE career_id = ? AND status = \'active\'', [$careerId]) as $s) {
            if ($s['end_date'] !== null && $s['end_date'] < $date) {
                $this->db->query('UPDATE career_sponsors SET status = \'expired\' WHERE id = ?', [(int) $s['id']]);
                $this->chronicle->news($careerId, $date, 'sponsor', 'Smlouva se sponzorem ' . $s['name'] . ' skončila', null, 'sponsor-end:' . $s['id'], 1, true);
                continue;
            }
            $this->book($careerId, $date, 'sponsor', (float) $s['monthly_amount'], 'Sponzor ' . $s['name'] . ' (' . substr($date, 0, 7) . ')', 'sponsor:' . $s['id'] . ':' . substr($date, 0, 7), true);
        }
        $rng = DeterministicRandom::for((int) $career['simulation_seed'], 'monthly', $date);
        $active = (int) ($this->db->fetch('SELECT COUNT(*) AS n FROM career_sponsors WHERE career_id = ? AND status IN (\'active\', \'offered\')', [$careerId])['n'] ?? 0);
        if ($active < 2) {
            $tier = match (true) {
                $userRank !== null && $userRank <= 16 => ['global', 6000, 2500],
                $userRank !== null && $userRank <= 64 => ['national', 1800, 1000],
                $hasCard => ['regional', 600, 300],
                default => ['local', 120, 50],
            };
            $titles = (int) ($this->db->fetch('SELECT COUNT(*) AS n FROM career_achievements WHERE career_id = ? AND type = \'title\'', [$careerId])['n'] ?? 0);
            $chance = 0.18 + min(0.3, $titles * 0.05) + ($hasCard ? 0.1 : 0);
            if ($rng->float() < $chance) {
                $brands = ['Arrowline', 'Bullseye Energy', 'Triple Gear', 'Oche Pro', 'Checkout Club', 'Flight Lab', 'Tungsten Works', 'Double Top Drinks', 'Stage Wear', 'Steel Point'];
                $name = $rng->pick($brands);
                $amount = round($tier[1] * $rng->gaussian(1.0, 0.12) / 10) * 10;
                $this->db->insert('career_sponsors', [
                    'career_id' => $careerId,
                    'name' => $name,
                    'tier' => $tier[0],
                    'monthly_amount' => max(50, $amount),
                    'win_bonus' => $tier[2],
                    'status' => 'offered',
                    'offered_on' => $date,
                ]);
                $this->chronicle->news($careerId, $date, 'sponsor', 'Nabídka sponzora: ' . $name, number_format($amount, 0, ',', ' ') . ' £ měsíčně na 12 měsíců. Simulovaná nabídka.', 'sponsor-offer:' . $date . ':' . $name, 2, true);
            }
        }
        if ($userRank !== null && $userRank <= 32 && $rng->float() < 0.15) {
            $this->book($careerId, $date, 'exhibition', 2000, 'Exhibice (pozvánka podle žebříčku)', 'exhibition:' . substr($date, 0, 7), true);
        }
    }

    public function decideSponsor(int $careerId, int $sponsorId, bool $accept, string $date): void
    {
        $s = $this->db->fetch('SELECT * FROM career_sponsors WHERE id = ? AND career_id = ? FOR UPDATE', [$sponsorId, $careerId]);
        if ($s === null || $s['status'] !== 'offered') {
            throw new CareerException('Nabídka sponzora už neplatí.', 409, 'not_available');
        }
        $this->db->update('career_sponsors', $accept
            ? ['status' => 'active', 'start_date' => $date, 'end_date' => GameDate::addDays($date, 365)]
            : ['status' => 'declined'], 'id = :sid', ['sid' => $sponsorId]);
        if ($accept) {
            $this->chronicle->news($careerId, $date, 'sponsor', 'Podepsal jsi smlouvu se sponzorem ' . $s['name'], null, 'sponsor-sign:' . $sponsorId, 2, true);
        }
    }

    /** Bonus sponzorů za titul. */
    public function winBonus(int $careerId, string $date, int $tournamentId, string $name): void
    {
        foreach ($this->db->fetchAll('SELECT * FROM career_sponsors WHERE career_id = ? AND status = \'active\' AND win_bonus > 0', [$careerId]) as $s) {
            $this->book($careerId, $date, 'bonus', (float) $s['win_bonus'], 'Bonus od ' . $s['name'] . ' za titul: ' . $name, 'bonus:' . $s['id'] . ':' . $tournamentId, true, false, $tournamentId);
        }
    }
}
