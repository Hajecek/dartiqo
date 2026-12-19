<?php

declare(strict_types=1);

namespace App\Fantasy\Season;

use App\Core\Database;
use App\Fantasy\FantasySettings;
use App\Fantasy\Support\Audit;
use App\Fantasy\Support\FantasyException;
use App\Fantasy\Support\Money;
use App\Fantasy\Support\Text;

/** Sezóny Fantasy a vstupní kapitál nováčků. */
final class SeasonService
{
    public const STATUSES = ['DRAFT', 'UPCOMING', 'ACTIVE', 'FINISHED', 'ARCHIVED'];

    public function __construct(private readonly Database $db, private readonly FantasySettings $settings, private readonly Audit $audit)
    {
    }

    /**
     * Založí sezónu. Pravidla ze settings se zkopírují do rules_json a od té chvíle platí pro celou sezónu.
     *
     * @return array<string, mixed>
     */
    public function create(string $code, string $name, int $proSeason, ?string $startsOn, ?string $endsOn, ?int $adminId): array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{2,16}$/', $code)) {
            throw FantasyException::invalid('INVALID_CODE', 'Kód sezóny: 2–16 znaků A–Z, 0–9, _ nebo -.');
        }
        if ($this->db->fetch('SELECT id FROM fantasy_seasons WHERE code = ?', [$code]) !== null) {
            throw FantasyException::conflict('SEASON_EXISTS', 'Sezóna s tímto kódem už existuje.');
        }
        foreach ([$startsOn, $endsOn] as $d) {
            if ($d !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
                throw FantasyException::invalid('INVALID_DATE', 'Datum ve formátu YYYY-MM-DD.');
            }
        }
        $min = $this->settings->int('newcomer_budget_min');
        $max = $this->settings->int('newcomer_budget_max');
        if ($min > $max) {
            throw FantasyException::invalid('INVALID_SETTINGS', 'Minimum kapitálu nováčka je vyšší než maximum.');
        }
        $rules = [
            'game_mode' => $this->settings->string('game_mode'),
            // Tactical Five má vždy pět pozic, tedy pět hráčů
            'squad_size' => $this->settings->string('game_mode') === \App\Fantasy\Tactical\Positions::MODE ? 5 : $this->settings->int('squad_size'),
            'free_transfers_per_gameweek' => $this->settings->int('free_transfers_per_gameweek'),
            'paid_transfer_penalty' => $this->settings->float('paid_transfer_penalty'),
            'profit_share_pct' => $this->settings->int('profit_share_pct'),
            'rotation' => ['enabled' => $this->settings->bool('rotation_enabled'), 'max_uses' => $this->settings->int('rotation_max_uses'), 'window' => $this->settings->int('rotation_window')],
            'reward_bands' => $this->settings->rewardBands(),
            'min_managers_for_rewards' => $this->settings->int('min_managers_for_rewards'),
            'deadline_minutes_before' => $this->settings->int('deadline_minutes_before'),
        ];
        $id = $this->db->insert('fantasy_seasons', [
            'code' => $code, 'name' => mb_substr($name, 0, 80), 'pro_season' => $proSeason, 'status' => 'DRAFT',
            'starts_on' => $startsOn, 'ends_on' => $endsOn,
            'starting_budget' => $this->settings->int('starting_budget'),
            'max_reward_total' => $this->settings->int('max_season_rewards'),
            'newcomer_budget_min' => $min, 'newcomer_budget_max' => $max,
            'rules_json' => Text::json($rules),
        ]);
        $season = $this->find($id);
        $this->audit->record($adminId === null ? 'SYSTEM' : 'ADMIN', $adminId, 'season.create', 'season', $id, null, $season);

        return $season;
    }

    public function setStatus(int $seasonId, string $status, ?int $adminId, string $reason): void
    {
        if (!in_array($status, self::STATUSES, true)) {
            throw FantasyException::invalid('INVALID_STATUS', 'Neplatný stav sezóny.');
        }
        $before = $this->find($seasonId);
        $allowed = [
            'DRAFT' => ['UPCOMING', 'ACTIVE'], 'UPCOMING' => ['ACTIVE', 'DRAFT'], 'ACTIVE' => ['FINISHED'],
            'FINISHED' => ['ARCHIVED'], 'ARCHIVED' => [],
        ];
        if (!in_array($status, $allowed[$before['status']], true)) {
            throw FantasyException::conflict('INVALID_TRANSITION', 'Přechod ' . $before['status'] . ' → ' . $status . ' není povolený.');
        }
        if ($status === 'ACTIVE' && $this->db->fetch("SELECT id FROM fantasy_seasons WHERE status = 'ACTIVE' AND id <> ?", [$seasonId]) !== null) {
            throw FantasyException::conflict('ACTIVE_SEASON_EXISTS', 'Aktivní může být jen jedna sezóna.');
        }
        $this->db->update('fantasy_seasons', ['status' => $status], 'id = :wid', ['wid' => $seasonId]);
        $this->audit->record($adminId === null ? 'SYSTEM' : 'ADMIN', $adminId, 'season.status', 'season', $seasonId, ['status' => $before['status']], ['status' => $status], $reason);
    }

    /** @return array<string, mixed> */
    public function find(int $id): array
    {
        $row = $this->db->fetch('SELECT * FROM fantasy_seasons WHERE id = ?', [$id]);
        if ($row === null) {
            throw FantasyException::notFound('Sezóna neexistuje.');
        }

        return $row;
    }

    /** Sezóna, do které se teď vstupuje: ACTIVE, jinak nejbližší UPCOMING. @return array<string, mixed>|null */
    public function current(): ?array
    {
        return $this->db->fetch("SELECT * FROM fantasy_seasons WHERE status = 'ACTIVE' LIMIT 1")
            ?? $this->db->fetch("SELECT * FROM fantasy_seasons WHERE status = 'UPCOMING' ORDER BY starts_on IS NULL, starts_on, id LIMIT 1");
    }

    /** @return list<array<string, mixed>> */
    public function listPublic(): array
    {
        return $this->db->fetchAll("SELECT id, code, name, pro_season, status, starts_on, ends_on, starting_budget, max_reward_total FROM fantasy_seasons WHERE status IN ('UPCOMING', 'ACTIVE', 'FINISHED', 'ARCHIVED') ORDER BY pro_season DESC, id DESC");
    }

    /**
     * Počáteční kapitál nováčka = medián realizovatelné hodnoty aktivních klubů (hotovost + prodejní cena sestavy
     * podle zveřejněných cen), omezený na [min, max] sezóny a zaokrouhlený dolů na £0,25M. Nerealizovaný růst
     * cen se do realizovatelné hodnoty počítá jen z 50 % (stejně jako při prodeji), takže nováček nedostane víc,
     * než by existující manažer skutečně uvolnil.
     */
    public function newcomerCapital(array $season): int
    {
        $min = (int) $season['newcomer_budget_min'];
        $max = (int) $season['newcomer_budget_max'];
        $values = [];
        $rows = $this->db->fetchAll(
            "SELECT cs.id, cs.cash FROM fantasy_club_seasons cs JOIN fantasy_clubs c ON c.id = cs.club_id
             WHERE cs.season_id = ? AND cs.status = 'ACTIVE' AND c.status = 'ACTIVE'",
            [(int) $season['id']]
        );
        if ($rows === []) {
            return max($min, min($max, (int) $season['starting_budget']));
        }
        $squads = [];
        foreach ($this->db->fetchAll(
            'SELECT s.club_season_id, sp.purchase_price, COALESCE(pp.price, sp.purchase_price) market
             FROM fantasy_squads s JOIN fantasy_squad_players sp ON sp.squad_id = s.id
             JOIN fantasy_club_seasons cs ON cs.id = s.club_season_id
             LEFT JOIN fantasy_player_prices pp ON pp.season_id = cs.season_id AND pp.player_id = sp.player_id
             WHERE cs.season_id = ?',
            [(int) $season['id']]
        ) as $r) {
            $squads[(int) $r['club_season_id']] = ($squads[(int) $r['club_season_id']] ?? 0) + Money::sellingPrice((int) $r['purchase_price'], (int) $r['market']);
        }
        foreach ($rows as $r) {
            $values[] = (int) $r['cash'] + ($squads[(int) $r['id']] ?? 0);
        }
        sort($values);
        $n = count($values);
        $median = $n % 2 === 1 ? $values[intdiv($n, 2)] : intdiv($values[$n / 2 - 1] + $values[$n / 2], 2);

        return max($min, min($max, Money::floorToStep($median)));
    }

    /** @return array<string, mixed> */
    public static function payload(array $s): array
    {
        return [
            'id' => (int) $s['id'], 'code' => (string) $s['code'], 'name' => (string) $s['name'], 'pro_season' => (int) $s['pro_season'],
            'status' => (string) $s['status'], 'starts_on' => $s['starts_on'], 'ends_on' => $s['ends_on'],
            'starting_budget' => Money::payload((int) $s['starting_budget']), 'max_reward_total' => Money::payload((int) $s['max_reward_total']),
            'game_mode' => (string) (json_decode((string) ($s['rules_json'] ?? '{}'), true)['game_mode'] ?? \App\Fantasy\Tactical\Positions::CLASSIC),
        ];
    }
}
