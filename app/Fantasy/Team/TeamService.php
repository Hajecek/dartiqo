<?php

declare(strict_types=1);

namespace App\Fantasy\Team;

use App\Core\Database;
use App\Fantasy\Economy\Ledger;
use App\Fantasy\Pro\PlayerPhoto;
use App\Fantasy\Support\Audit;
use App\Fantasy\Support\Clock;
use App\Fantasy\Support\FantasyException;
use App\Fantasy\Support\Money;
use App\Fantasy\Support\Text;
use App\Fantasy\Tactical\LineupOptimizer;
use App\Fantasy\Tactical\Positions;
use App\Fantasy\Tactical\TacticalMarket;

/**
 * Team Builder + přestupový trh + kapitán, role a karty pro otevřené herní kolo.
 *
 * Vše rozhoduje server:
 * - nakupuje se jen za zafixovanou cenu kola (fantasy_gameweek_players), prodává se za prodejní cenu
 *   (50 % zhodnocení, celá ztráta), hotovost nikdy neklesne pod nulu (ledger + CHECK);
 * - TACTICAL_FIVE = pět různých hráčů na pěti pozicích, slot = kód pozice; kdokoli smí na kteroukoli pozici a výměna
 *   pozic je do uzávěrky volná (žádný přestup, nákupní cena se nemění). Kapitán = hráč na pozici CAPTAIN, role nejsou;
 * - STANDARD (CLASSIC) = jeden hráč z každé kategorie, slot = kód kategorie;
 * - do první uzamčené sestavy klubu v sezóně jsou změny volné (INITIAL), pak 2 bezplatné přestupy na kolo,
 *   každý další = penalizace v bodech, povinná výměna konkrétního neplatného hráče je zdarma (jen jednou);
 * - po uzávěrce kola nejde nic změnit (kontroluje se v transakci se zámkem klubu);
 * - jedna změna = jedna DB transakce s idempotency key, souběžné požadavky čekají na zámek klubu.
 */
final class TeamService
{
    public const BUYABLE_STATUSES = ['CONFIRMED', 'UNCONFIRMED', 'AVAILABLE'];
    public const MANDATORY_STATUSES = ['WITHDRAWN', 'NOT_PARTICIPATING', 'NOT_QUALIFIED'];

    public function __construct(
        private readonly Database $db,
        private readonly Ledger $ledger,
        private readonly RotationEngine $rotation,
        private readonly Audit $audit,
    ) {
    }

    // ───────────────────────── Kontext ─────────────────────────

    /** @return array<string, mixed>|null otevřené kolo hlavní soutěže, jehož uzávěrka ještě neproběhla */
    public function editableGameweek(int $seasonId): ?array
    {
        return $this->db->fetch(
            "SELECT * FROM fantasy_gameweeks WHERE season_id = ? AND competition = 'MAIN' AND status = 'OPEN' AND deadline_at > ? ORDER BY sequence LIMIT 1",
            [$seasonId, Clock::nowSql()]
        );
    }

    /** @return array<string, mixed> zafixovaná pravidla kola (squad_size, transfers, rotation, profile…) */
    public function rules(array $gw): array
    {
        $row = $this->db->fetch('SELECT rules_json FROM fantasy_gameweek_rules WHERE gameweek_id = ?', [(int) $gw['id']]);
        if ($row === null) {
            throw FantasyException::conflict('GAMEWEEK_NOT_OPEN', 'Herní kolo ještě není otevřené.');
        }

        return (array) json_decode((string) $row['rules_json'], true);
    }

    /** @return array<string, mixed> řádek squadu (vznikne při vstupu do sezóny) */
    private function squad(int $clubSeasonId): array
    {
        return $this->db->fetch('SELECT * FROM fantasy_squads WHERE club_season_id = ?', [$clubSeasonId])
            ?? throw FantasyException::notFound('Klub nemá sestavu.');
    }

    /** @return list<array<string, mixed>> */
    private function squadPlayers(int $squadId): array
    {
        return $this->db->fetchAll('SELECT * FROM fantasy_squad_players WHERE squad_id = ? ORDER BY id', [$squadId]);
    }

    /** @return array<string, mixed>|null snapshot hráče v kole (kategorie, cena, účast) */
    private function gwPlayer(int $gwId, int $playerId): ?array
    {
        return $this->db->fetch(
            'SELECT gp.*, p.display_name, p.country_code, ' . PlayerPhoto::columns('p') . ' FROM fantasy_gameweek_players gp JOIN pro_players p ON p.id = gp.player_id WHERE gp.gameweek_id = ? AND gp.player_id = ?',
            [$gwId, $playerId]
        );
    }

    private function hasLockedLineup(int $clubSeasonId): bool
    {
        return $this->db->fetch("SELECT 1 FROM fantasy_gameweek_lineups WHERE club_season_id = ? AND status <> 'VOID' LIMIT 1", [$clubSeasonId]) !== null;
    }

    /** @return array{free_total: int, free_used: int, paid_used: int} */
    private function allowance(int $clubSeasonId, array $gw, array $rules, bool $forUpdate = false): array
    {
        $this->db->query('INSERT IGNORE INTO fantasy_transfer_allowances (club_season_id, gameweek_id, free_total) VALUES (?, ?, ?)', [$clubSeasonId, (int) $gw['id'], (int) $rules['free_transfers_per_gameweek']]);
        $a = $this->db->fetch('SELECT free_total, free_used, paid_used FROM fantasy_transfer_allowances WHERE club_season_id = ? AND gameweek_id = ?' . ($forUpdate ? ' FOR UPDATE' : ''), [$clubSeasonId, (int) $gw['id']]);

        return ['free_total' => (int) $a['free_total'], 'free_used' => (int) $a['free_used'], 'paid_used' => (int) $a['paid_used']];
    }

    /** Kategorie, ve kterých klub nemá žádného účastníka kola bez blokace rotace → nezbytné uvolnění. @return list<string> */
    private function reliefCategories(array $clubSeason, array $gw, array $rules): array
    {
        $out = [];
        if (Positions::active($rules) || !($rules['rotation']['enabled'] ?? true)) {
            return $out;
        }
        foreach ($this->db->fetchAll("SELECT category_code, GROUP_CONCAT(player_id) ids FROM fantasy_gameweek_players WHERE gameweek_id = ? AND entry_status = 'CONFIRMED' GROUP BY category_code", [(int) $gw['id']]) as $row) {
            $free = false;
            foreach (array_map('intval', explode(',', (string) $row['ids'])) as $p) {
                if (!$this->rotation->status((int) $clubSeason['season_id'], (int) $clubSeason['club_id'], $p, (int) $gw['sequence'], $rules['rotation'])['blocked']) {
                    $free = true;
                    break;
                }
            }
            if (!$free) {
                $out[] = (string) $row['category_code'];
            }
        }

        return $out;
    }

    /**
     * Práva na povinnou výměnu: konkrétní hráč sestavy, který kolo nehraje, je blokovaný rotací
     * nebo změnil kategorii. Vznikají jen po první uzamčené sestavě (předtím jsou změny volné).
     *
     * @return array<int, string> player_id => důvod (jen OPEN)
     */
    public function syncMandatoryRights(array $clubSeason, array $gw, array $rules): array
    {
        $csId = (int) $clubSeason['id'];
        if ($this->hasLockedLineup($csId)) {
            $squad = $this->squad($csId);
            foreach ($this->squadPlayers((int) $squad['id']) as $sp) {
                $p = (int) $sp['player_id'];
                $gp = $this->gwPlayer((int) $gw['id'], $p);
                $reason = null;
                if ($gp === null || in_array($gp['entry_status'], self::MANDATORY_STATUSES, true)) {
                    $reason = $gp !== null && $gp['entry_status'] === 'WITHDRAWN' ? 'WITHDRAWN' : 'NOT_PARTICIPATING';
                } elseif (!Positions::active($rules) && $gp['category_code'] !== $sp['slot_code']) {
                    $reason = 'CATEGORY_CHANGED';
                } elseif ($this->rotation->status((int) $clubSeason['season_id'], (int) $clubSeason['club_id'], $p, (int) $gw['sequence'], $rules['rotation'])['blocked']) {
                    $reason = 'ROTATION_LOCKED';
                }
                if ($reason !== null) {
                    $this->db->query('INSERT IGNORE INTO fantasy_mandatory_transfer_rights (club_season_id, gameweek_id, player_id, reason) VALUES (?, ?, ?, ?)', [$csId, (int) $gw['id'], $p, $reason]);
                }
            }
        }
        $out = [];
        foreach ($this->db->fetchAll("SELECT player_id, reason FROM fantasy_mandatory_transfer_rights WHERE club_season_id = ? AND gameweek_id = ? AND status = 'OPEN'", [$csId, (int) $gw['id']]) as $r) {
            $out[(int) $r['player_id']] = (string) $r['reason'];
        }

        return $out;
    }

    // ───────────────────────── Čtení ─────────────────────────

    /** @return array<string, mixed> stav týmu pro klienta (vše spočítané serverem) */
    public function view(array $clubSeason): array
    {
        $csId = (int) $clubSeason['id'];
        $squad = $this->squad($csId);
        $gw = $this->editableGameweek((int) $clubSeason['season_id']);
        $rules = $gw === null ? null : $this->rules($gw);
        $rights = $gw === null ? [] : $this->syncMandatoryRights($clubSeason, $gw, $rules);
        $players = [];
        $selling = $market = 0;
        foreach ($this->squadPlayers((int) $squad['id']) as $sp) {
            $p = (int) $sp['player_id'];
            $gp = $gw === null ? null : $this->gwPlayer((int) $gw['id'], $p);
            $price = $gp !== null ? (int) $gp['price'] : (int) ($this->db->fetch('SELECT price FROM fantasy_player_prices WHERE season_id = ? AND player_id = ?', [(int) $clubSeason['season_id'], $p])['price'] ?? $sp['purchase_price']);
            $sell = Money::sellingPrice((int) $sp['purchase_price'], $price);
            $selling += $sell;
            $market += $price;
            $pro = $gp ?? $this->db->fetch('SELECT display_name, country_code, ' . PlayerPhoto::columns('p') . ' FROM pro_players p WHERE id = ?', [$p]);
            $players[] = [
                'player_id' => $p, 'name' => (string) ($pro['display_name'] ?? ''), 'photo' => PlayerPhoto::payload($pro), 'slot' => (string) $sp['slot_code'], 'position' => Positions::code($sp['position_id']), 'country' => $pro['country_code'] ?? null,
                'category' => $gp['category_code'] ?? ($sp['position_id'] === null ? $sp['slot_code'] : $this->seasonCategory((int) $clubSeason['season_id'], $p)),
                'role' => $sp['role_code'], 'is_captain' => (int) $squad['captain_player_id'] === $p, 'is_vice_captain' => (int) $squad['vice_captain_player_id'] === $p,
                'purchase_price' => Money::payload((int) $sp['purchase_price']), 'market_price' => Money::payload($price), 'selling_price' => Money::payload($sell),
                'purchased_at' => (string) $sp['purchased_at'],
                'entry_status' => $gp['entry_status'] ?? null, 'events' => $gp === null ? null : ['entered' => (int) $gp['events_entered'], 'total' => (int) $gp['events_total']],
                'rotation' => $gw === null ? null : $this->rotation->status((int) $clubSeason['season_id'], (int) $clubSeason['club_id'], $p, (int) $gw['sequence'], $rules['rotation']),
                'mandatory_transfer' => $rights[$p] ?? null,
            ];
        }
        $mode = $this->mode($clubSeason, $rules);
        if ($mode === Positions::MODE && $players !== []) {
            $market5 = new TacticalMarket($this->db);
            $cards = $market5->cards((int) $clubSeason['season_id'], $gw === null ? (int) ($market5->gameweek((int) $clubSeason['season_id'])['id'] ?? 0) : (int) $gw['id'], array_column($players, 'player_id'));
            $players = array_map(static fn (array $p): array => $p + ['tactical' => isset($cards[$p['player_id']]) ? TacticalMarket::public($cards[$p['player_id']]) : null], $players);
            usort($players, static fn (array $a, array $b): int => (Positions::IDS[$a['position'] ?? ''] ?? 9) <=> (Positions::IDS[$b['position'] ?? ''] ?? 9));
        }
        $cash = $this->ledger->balance($csId);
        $allowance = $gw === null ? null : $this->allowance($csId, $gw, $rules);
        $chip = $gw === null ? null : $this->db->fetch("SELECT chip_code, status, target_player_id, payload_json FROM fantasy_chip_usage WHERE club_season_id = ? AND gameweek_id = ? AND status <> 'CANCELLED'", [$csId, (int) $gw['id']]);

        return [
            'gameweek' => $gw === null ? null : ['id' => (int) $gw['id'], 'sequence' => (int) $gw['sequence'], 'name' => (string) $gw['name'], 'deadline_at' => (string) $gw['deadline_at'],
                'scoring_profile' => (string) $gw['scoring_profile'], 'lineup_template' => (string) $gw['lineup_template'], 'status' => (string) $gw['status']],
            'mode' => $mode,
            'positions_status' => (string) $squad['positions_status'],
            'editable' => $gw !== null,
            'players' => $players,
            'squad_size' => $rules['squad_size'] ?? null,
            'slots' => $rules['slots'] ?? null,
            'complete' => $rules !== null && count($players) === (int) $rules['squad_size'],
            'version' => (int) $squad['version'],
            'finance' => ['cash' => Money::payload($cash), 'squad_market_value' => Money::payload($market), 'squad_selling_value' => Money::payload($selling), 'total_available_value' => Money::payload($cash + $selling)],
            'transfers' => $allowance === null ? null : [
                'initial_phase' => !$this->hasLockedLineup($csId),
                'free_left' => max(0, $allowance['free_total'] - $allowance['free_used']), 'free_total' => $allowance['free_total'], 'paid' => $allowance['paid_used'],
                'penalty_per_transfer' => (float) $rules['paid_transfer_penalty'], 'penalty_total' => round($allowance['paid_used'] * (float) $rules['paid_transfer_penalty'], 2),
            ],
            'chip' => $chip === null ? null : ['code' => (string) $chip['chip_code'], 'status' => (string) $chip['status'], 'target_player_id' => $chip['target_player_id'] === null ? null : (int) $chip['target_player_id'],
                'temporary' => $this->temporaryPayload(json_decode((string) ($chip['payload_json'] ?? 'null'), true), $players)],
        ];
    }

    private function seasonCategory(int $seasonId, int $playerId): string
    {
        return (string) ($this->db->fetch('SELECT category_code FROM fantasy_player_prices WHERE season_id = ? AND player_id = ?', [$seasonId, $playerId])['category_code'] ?? '');
    }

    /** Režim hry: podle otevřeného kola, jinak podle sezóny. */
    private function mode(array $clubSeason, ?array $rules): string
    {
        if ($rules !== null) {
            return Positions::active($rules) ? Positions::MODE : Positions::CLASSIC;
        }

        return (string) (json_decode((string) $this->db->fetch('SELECT rules_json FROM fantasy_seasons WHERE id = ?', [(int) $clubSeason['season_id']])['rules_json'], true)['game_mode'] ?? Positions::CLASSIC);
    }

    /** Money Boost pro klienta: {pozice|kategorie: dočasný hráč}. @param list<array<string, mixed>> $players */
    private function temporaryPayload(mixed $payload, array $players): mixed
    {
        if (!is_array($payload) || !isset($payload['replace'])) {
            return $payload;
        }
        $out = [];
        foreach ($players as $p) {
            if (isset($payload['replace'][$p['player_id']])) {
                $out[$p['slot']] = (int) $payload['replace'][$p['player_id']];
            }
        }

        return $out;
    }

    // ───────────────────────── Změny ─────────────────────────

    /**
     * Náhled změny (nic nezapíše): přestupy {out?, in?}, kapitán, vicekapitán, role.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function preview(array $clubSeason, array $input): array
    {
        $gw = $this->editableGameweek((int) $clubSeason['season_id']) ?? throw FantasyException::conflict('NO_OPEN_GAMEWEEK', 'Žádné herní kolo teď není otevřené pro změny.');

        return $this->plan($clubSeason, $gw, $this->rules($gw), $input);
    }

    /**
     * Potvrzení změny v jedné transakci. Uzávěrka i stav se kontrolují znovu po zamčení klubu.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function confirm(array $clubSeason, array $input, string $idempotencyKey, int $userId): array
    {
        if (!preg_match('/^[A-Za-z0-9_.:-]{8,64}$/', $idempotencyKey)) {
            throw FantasyException::invalid('IDEMPOTENCY_KEY_REQUIRED', 'Chybí nebo je neplatný Idempotency-Key.');
        }
        $csId = (int) $clubSeason['id'];

        return $this->db->transaction(function () use ($clubSeason, $csId, $input, $idempotencyKey, $userId): array {
            $cs = $this->db->fetch('SELECT * FROM fantasy_club_seasons WHERE id = ? FOR UPDATE', [$csId]) ?? throw FantasyException::notFound('Klub v sezóně neexistuje.');
            if ($cs['status'] !== 'ACTIVE') {
                throw FantasyException::conflict('CLUB_INACTIVE', 'Klub není aktivní.');
            }
            $done = $this->db->fetchAll('SELECT id FROM fantasy_transfers WHERE club_season_id = ? AND idempotency_key LIKE ?', [$csId, $idempotencyKey . '%']);
            if ($done !== [] || $this->db->fetch("SELECT 1 FROM fantasy_audit_logs WHERE action = 'team.confirm' AND entity_id = ? AND reason = ?", [$csId, 'idem:' . $idempotencyKey]) !== null) {
                return ['duplicate' => true] + $this->view($cs);
            }
            $gw = $this->db->fetch(
                "SELECT * FROM fantasy_gameweeks WHERE season_id = ? AND competition = 'MAIN' AND status = 'OPEN' AND deadline_at > ? ORDER BY sequence LIMIT 1 FOR UPDATE",
                [(int) $cs['season_id'], Clock::nowSql()]
            ) ?? throw FantasyException::conflict('DEADLINE_PASSED', 'Uzávěrka kola proběhla, sestavu už nelze měnit.');
            $rules = $this->rules($gw);
            $squad = $this->db->fetch('SELECT * FROM fantasy_squads WHERE club_season_id = ? FOR UPDATE', [$csId]);
            $expected = $input['expected_version'] ?? $input['version'] ?? null;
            if ($expected !== null && (int) $expected !== (int) $squad['version']) {
                throw FantasyException::conflict('SQUAD_CHANGED', 'Sestava se mezitím změnila (jiné zařízení). Načti ji znovu.', ['version' => (int) $squad['version']]);
            }
            $plan = $this->plan($cs, $gw, $rules, $input);
            if ($plan['errors'] !== []) {
                throw FantasyException::invalid($plan['errors'][0]['code'], $plan['errors'][0]['message'], ['errors' => $plan['errors']]);
            }
            $allow = $this->allowance($csId, $gw, $rules, true);
            foreach ($plan['transfers'] as $i => $t) {
                $this->applyTransfer($cs, $squad, $gw, $t, $idempotencyKey . ':' . $i, $userId);
            }
            if ($plan['counts']['free'] > 0 || $plan['counts']['paid'] > 0) {
                $this->db->query('UPDATE fantasy_transfer_allowances SET free_used = free_used + ?, paid_used = paid_used + ? WHERE club_season_id = ? AND gameweek_id = ?',
                    [$plan['counts']['free'], $plan['counts']['paid'], $csId, (int) $gw['id']]);
            }
            if (Positions::active($rules)) {
                $this->savePositions($csId, $squad, $gw, $plan, $userId);
            }
            $roles = $plan['final']['roles'];
            $this->db->query('UPDATE fantasy_squad_players SET role_code = NULL WHERE squad_id = ?', [(int) $squad['id']]);
            foreach ($roles as $playerId => $role) {
                $this->db->query('UPDATE fantasy_squad_players SET role_code = ? WHERE squad_id = ? AND player_id = ?', [$role, (int) $squad['id'], (int) $playerId]);
            }
            $this->db->query('UPDATE fantasy_squads SET captain_player_id = ?, vice_captain_player_id = ?, version = version + 1 WHERE id = ?',
                [$plan['final']['captain'], $plan['final']['vice_captain'], (int) $squad['id']]);
            $this->audit->record('USER', $userId, 'team.confirm', 'club_season', $csId, ['allowance' => $allow], ['transfers' => $plan['transfers'], 'captain' => $plan['final']['captain'], 'roles' => $roles, 'positions' => $plan['final']['positions']], 'idem:' . $idempotencyKey);

            return ['duplicate' => false, 'penalty' => $plan['penalty']] + $this->view($this->db->fetch('SELECT * FROM fantasy_club_seasons WHERE id = ?', [$csId]));
        });
    }

    /**
     * Zápis pozic po přestupech: uvolní pozice, nastaví nové a zapíše historii změn. Přestup se nespotřebuje
     * a nákupní ceny zůstávají.
     *
     * @param array<string, mixed> $plan
     */
    private function savePositions(int $csId, array $squad, array $gw, array $plan, int $userId): void
    {
        $squadId = (int) $squad['id'];
        $history = function (int $player, ?string $from, ?string $to, string $reason) use ($csId, $gw, $userId): void {
            $this->db->insert('fantasy_position_change_history', ['club_season_id' => $csId, 'gameweek_id' => (int) $gw['id'], 'player_id' => $player,
                'from_position_id' => $from === null ? null : (Positions::IDS[$from] ?? null), 'to_position_id' => $to === null ? null : Positions::IDS[$to], 'reason' => $reason, 'user_id' => $userId, 'created_at' => Clock::nowSql()]);
        };
        foreach ($plan['final']['sold'] as $player => $from) {
            $history((int) $player, $from, null, 'SALE');
        }
        $this->writePositions($squadId, $plan['final']['positions']);
        foreach ($plan['final']['positions'] as $player => $to) {
            $from = $plan['final']['before'][$player] ?? null;
            if ($from !== $to) {
                $history((int) $player, $from, $to, isset($plan['final']['before'][$player]) ? 'SWITCH' : 'PURCHASE');
            }
        }
        $this->db->query("UPDATE fantasy_squads SET positions_status = 'CONFIRMED' WHERE id = ?", [$squadId]);
    }

    /** @param array<int, string> $positions player_id => pozice (každá nejvýš jednou) */
    private function writePositions(int $squadId, array $positions): void
    {
        // Nejdřív uvolnit unikátní klíče, aby prošla i cyklická výměna
        $this->db->query("UPDATE fantasy_squad_players SET position_id = NULL, slot_code = CONCAT('#', LPAD(CONV(id, 10, 36), 12, '0')) WHERE squad_id = ?", [$squadId]);
        foreach ($positions as $player => $code) {
            $this->db->query('UPDATE fantasy_squad_players SET position_id = ?, slot_code = ?, role_code = NULL WHERE squad_id = ? AND player_id = ?', [Positions::IDS[$code], $code, $squadId, (int) $player]);
        }
    }

    /**
     * Přechod z kategorií: sestavy bez pozic dostanou návrh (největší součet očekávaných bodů, bez dat podle vhodnosti
     * a ceny). Hráči, nákupní ceny ani hotovost se nemění; manažer návrh potvrdí nebo upraví, jinak platí navržený.
     */
    public function proposePositions(int $seasonId, int $gwId): int
    {
        $n = 0;
        foreach ($this->db->fetchAll(
            "SELECT DISTINCT s.id, s.club_season_id FROM fantasy_squads s JOIN fantasy_club_seasons cs ON cs.id = s.club_season_id AND cs.season_id = ?
             JOIN fantasy_squad_players sp ON sp.squad_id = s.id AND sp.position_id IS NULL", [$seasonId]
        ) as $s) {
            $ids = array_map('intval', array_column($this->squadPlayers((int) $s['id']), 'player_id'));
            $before = array_column($this->squadPlayers((int) $s['id']), 'position_id', 'player_id');
            $positions = LineupOptimizer::assign(LineupOptimizer::matrix($this->db, $gwId, $ids));
            $this->writePositions((int) $s['id'], $positions);
            foreach ($positions as $player => $code) {
                $this->db->insert('fantasy_position_change_history', ['club_season_id' => (int) $s['club_season_id'], 'gameweek_id' => $gwId, 'player_id' => (int) $player,
                    'from_position_id' => $before[$player] ?? null, 'to_position_id' => Positions::IDS[$code], 'reason' => 'MIGRATION', 'created_at' => Clock::nowSql()]);
            }
            $captain = array_search('CAPTAIN', $positions, true);
            $this->db->query("UPDATE fantasy_squads SET positions_status = 'PROPOSED', captain_player_id = ?, vice_captain_player_id = NULL, version = version + 1 WHERE id = ?", [$captain === false ? null : $captain, (int) $s['id']]);
            $n++;
        }

        return $n;
    }

    /**
     * Simulace změny: projde přestupy nad kopií stavu a ověří výsledek.
     *
     * @param array<string, mixed> $input
     * @return array{transfers: list<array<string, mixed>>, final: array<string, mixed>, counts: array{initial: int, mandatory: int, free: int, paid: int}, penalty: float, cash_after: int, errors: list<array{code: string, message: string}>}
     */
    private function plan(array $clubSeason, array $gw, array $rules, array $input): array
    {
        $csId = (int) $clubSeason['id'];
        $tactical = Positions::active($rules);
        $squad = $this->squad($csId);
        $owned = $before = $sold = [];
        foreach ($this->squadPlayers((int) $squad['id']) as $sp) {
            if ($tactical && $sp['position_id'] !== null) {
                $before[(int) $sp['player_id']] = (string) $sp['slot_code'];
            }
            $owned[(int) $sp['player_id']] = ['slot' => (string) $sp['slot_code'], 'purchase' => (int) $sp['purchase_price'], 'role' => $sp['role_code']];
        }
        $errors = [];
        $err = static function (string $code, string $message) use (&$errors): void {
            $errors[] = ['code' => $code, 'message' => $message];
        };
        if ($tactical) {
            foreach (['roles' => 'Role', 'captain' => 'Samostatný kapitán', 'vice_captain' => 'Vicekapitán'] as $key => $label) {
                if (!empty($input[$key])) {
                    $err('NOT_IN_TACTICAL_FIVE', $label . ' v Tactical Five není – rozhodují pozice. Aktualizuj aplikaci.');
                }
            }
        }
        $activeChip = (string) ($this->db->fetch("SELECT chip_code FROM fantasy_chip_usage WHERE club_season_id = ? AND gameweek_id = ? AND status = 'PENDING'", [$csId, (int) $gw['id']])['chip_code'] ?? '');
        $initial = !$this->hasLockedLineup($csId);
        $rights = $this->syncMandatoryRights($clubSeason, $gw, $rules);
        $allow = $this->allowance($csId, $gw, $rules);
        $freeLeft = max(0, $allow['free_total'] - $allow['free_used']);
        $relief = $this->reliefCategories($clubSeason, $gw, $rules);
        $cash = $this->ledger->balance($csId);
        $counts = ['initial' => 0, 'mandatory' => 0, 'free' => 0, 'paid' => 0];
        $transfers = [];
        $raw = $input['transfers'] ?? [];
        if (!is_array($raw) || count($raw) > 10) {
            $err('INVALID_TRANSFERS', 'Přestupy: seznam nejvýš 10 položek {out, in}.');
            $raw = [];
        }
        $soldThisPlan = [];
        foreach (array_values($raw) as $i => $t) {
            $out = isset($t['out']) && $t['out'] !== null && $t['out'] !== '' ? (int) $t['out'] : null;
            $in = isset($t['in']) && $t['in'] !== null && $t['in'] !== '' ? (int) $t['in'] : null;
            if ($out === null && $in === null) {
                continue;
            }
            if (!$initial && ($out === null || $in === null)) {
                $err('SWAP_REQUIRED', 'Po prvním kole jde jen výměna hráče za hráče (prodej i nákup).');
                continue;
            }
            if ($tactical && $activeChip === 'MONEY_BOOST') {
                // Dočasný rozpočet se počítal z téhle sestavy a hotovosti
                $err('MONEY_BOOST_ACTIVE', 'S aktivním Money Boost nejde přestupovat. Nejdřív kartu zruš.');
                break;
            }
            $row = ['out' => $out, 'in' => $in, 'kind' => 'INITIAL', 'mandatory_reason' => null, 'sold_price' => null, 'sold_market' => null, 'sold_purchase' => null, 'bought_price' => null, 'slot' => null, 'penalty' => 0.0];
            if ($out !== null) {
                if (!isset($owned[$out])) {
                    $err('NOT_OWNED', 'Hráče #' . $out . ' v sestavě nemáš.');
                    continue;
                }
                $gpOut = $this->gwPlayer((int) $gw['id'], $out);
                $market = $gpOut !== null ? (int) $gpOut['price'] : $owned[$out]['purchase'];
                $row['sold_purchase'] = $owned[$out]['purchase'];
                $row['sold_market'] = $market;
                $row['sold_price'] = Money::sellingPrice($owned[$out]['purchase'], $market);
                $row['slot'] = $owned[$out]['slot'];
                $cash += $row['sold_price'];
                if (isset($before[$out])) {
                    $sold[$out] = $before[$out];
                }
                unset($owned[$out]);
                $soldThisPlan[$out] = true;
            }
            if ($in !== null) {
                $gpIn = $this->gwPlayer((int) $gw['id'], $in);
                if ($gpIn === null) {
                    $err('PLAYER_NOT_IN_GAMEWEEK', 'Hráč #' . $in . ' není na trhu tohoto kola.');
                    continue;
                }
                if (isset($owned[$in])) {
                    $err('DUPLICATE_PLAYER', $gpIn['display_name'] . ' už v sestavě je.');
                    continue;
                }
                if (!in_array($gpIn['entry_status'], self::BUYABLE_STATUSES, true)) {
                    $err('PLAYER_NOT_AVAILABLE', $gpIn['display_name'] . ' v tomto kole nehraje (' . $gpIn['entry_status'] . ').');
                    continue;
                }
                $rot = $this->rotation->status((int) $clubSeason['season_id'], (int) $clubSeason['club_id'], $in, (int) $gw['sequence'], $rules['rotation']);
                if ($rot['blocked'] && !in_array($gpIn['category_code'], $relief, true) && !$this->freePassFor($csId, (int) $gw['id'], $in)) {
                    $err('ROTATION_LOCKED', $gpIn['display_name'] . ' vyčerpal limit rotace (' . $rot['used'] . '/' . $rot['max'] . '), znovu od kola ' . $rot['available_from_sequence'] . '.');
                    continue;
                }
                $slot = (string) $gpIn['category_code'];
                if ($tactical) {
                    // Pozice: požadovaná, jinak po prodaném hráči; bez určení dostane na konci první volnou
                    $slot = isset($t['position']) && $t['position'] !== '' ? strtoupper((string) $t['position']) : $row['slot'];
                    if ($slot !== null && !isset(Positions::IDS[$slot])) {
                        $err('INVALID_POSITION', 'Neznámá pozice ' . mb_substr($slot, 0, 16) . '.');
                        continue;
                    }
                } elseif ($row['slot'] !== null && $row['slot'] !== $slot) {
                    $err('CATEGORY_MISMATCH', 'Výměna musí zůstat ve stejné kategorii (' . $row['slot'] . ' → ' . $slot . ').');
                    continue;
                }
                if (!$tactical && in_array($slot, array_column($owned, 'slot'), true)) {
                    $err('SLOT_TAKEN', 'Kategorie ' . $slot . ' už v sestavě obsazená je.');
                    continue;
                }
                $row['slot'] = $slot;
                $row['bought_price'] = (int) $gpIn['price'];
                $cash -= (int) $gpIn['price'];
                $owned[$in] = ['slot' => $slot, 'purchase' => (int) $gpIn['price'], 'role' => null];
            }
            if (!$initial) {
                if ($out !== null && isset($rights[$out])) {
                    $row['kind'] = 'MANDATORY';
                    $row['mandatory_reason'] = $rights[$out];
                    unset($rights[$out]);
                    $counts['mandatory']++;
                } elseif ($activeChip === 'WILDCARD') {
                    $row['kind'] = 'WILDCARD';
                } elseif ($freeLeft > 0) {
                    $row['kind'] = 'FREE';
                    $freeLeft--;
                    $counts['free']++;
                } else {
                    $row['kind'] = 'PAID';
                    $row['penalty'] = (float) $rules['paid_transfer_penalty'];
                    $counts['paid']++;
                }
            } else {
                $counts['initial']++;
            }
            if ($cash < 0) {
                $err('INSUFFICIENT_FUNDS', 'Nedostatek hotovosti (chybí ' . Money::format(-$cash) . ').');
            }
            $transfers[] = $row;
        }
        if (count($owned) > (int) $rules['squad_size']) {
            $err('SQUAD_TOO_LARGE', 'Sestava má nejvýš ' . $rules['squad_size'] . ' hráčů.');
        }
        $positions = [];
        if ($tactical) {
            $positions = $this->planPositions($owned, $input['positions'] ?? [], $err);
        }
        // Kapitán, vicekapitán a role
        $captain = array_key_exists('captain', $input) ? ($input['captain'] === null ? null : (int) $input['captain']) : ($squad['captain_player_id'] === null ? null : (int) $squad['captain_player_id']);
        $vice = array_key_exists('vice_captain', $input) ? ($input['vice_captain'] === null ? null : (int) $input['vice_captain']) : ($squad['vice_captain_player_id'] === null ? null : (int) $squad['vice_captain_player_id']);
        if ($captain !== null && !isset($owned[$captain])) {
            if (isset($input['captain'])) {
                $err('CAPTAIN_NOT_IN_SQUAD', 'Kapitán musí být v sestavě.');
            }
            $captain = null;
        }
        if ($vice !== null && (!isset($owned[$vice]) || $vice === $captain)) {
            if (isset($input['vice_captain'])) {
                $err('INVALID_VICE_CAPTAIN', 'Vicekapitán musí být jiný hráč ze sestavy.');
            }
            $vice = null;
        }
        if ($tactical) {
            $captain = array_search('CAPTAIN', $positions, true);
            $captain = $captain === false ? null : $captain;
            $vice = null;
            unset($input['roles']);
        }
        $roles = [];
        foreach ($tactical ? [] : $owned as $p => $o) {
            if ($o['role'] !== null) {
                $roles[$p] = (string) $o['role'];
            }
        }
        if (isset($input['roles'])) {
            $roles = [];
            $allowed = $this->rolesFor((string) $gw['scoring_profile']);
            foreach ((array) $input['roles'] as $p => $role) {
                $p = (int) $p;
                $role = $role === null || $role === '' ? null : strtoupper((string) $role);
                if ($role === null) {
                    continue;
                }
                if (!isset($owned[$p])) {
                    $err('ROLE_PLAYER_NOT_IN_SQUAD', 'Roli lze dát jen hráči ze sestavy.');
                } elseif (!in_array($role, $allowed, true)) {
                    $err('ROLE_NOT_AVAILABLE', 'Role ' . $role . ' není v tomto kole (' . $gw['scoring_profile'] . ') k dispozici.');
                } elseif (in_array($role, $roles, true)) {
                    $err('ROLE_DUPLICATE', 'Každá role smí být v sestavě jen jednou.');
                } else {
                    $roles[$p] = $role;
                }
            }
        }
        $complete = count($owned) === (int) $rules['squad_size'];
        if ($complete && $captain === null) {
            $err('CAPTAIN_REQUIRED', 'Vyber kapitána.');
        }
        $penalty = array_sum(array_column($transfers, 'penalty'));

        return [
            'transfers' => $transfers, 'counts' => $counts, 'penalty' => $penalty, 'cash_after' => $cash, 'errors' => $errors,
            'final' => ['players' => array_keys($owned), 'captain' => $captain, 'vice_captain' => $vice, 'roles' => $roles, 'complete' => $complete, 'positions' => $positions, 'before' => $before, 'sold' => $sold],
            'preview' => ['cash_after' => Money::payload($cash), 'penalty_points' => $penalty, 'free_left_after' => $freeLeft, 'valid' => $errors === []],
        ];
    }

    /**
     * Výsledné pozice: dosavadní + požadované změny, zbylí hráči na první volné. Každá pozice právě jednou.
     *
     * @param array<int, array<string, mixed>> $owned
     * @param callable(string, string): void $err
     * @return array<int, string>
     */
    private function planPositions(array $owned, mixed $requested, callable $err): array
    {
        $out = [];
        foreach ($owned as $p => $o) {
            $out[$p] = isset(Positions::IDS[(string) $o['slot']]) ? (string) $o['slot'] : null;
        }
        foreach (is_array($requested) ? $requested : [] as $p => $code) {
            $code = strtoupper((string) $code);
            if (!isset($owned[(int) $p])) {
                $err('NOT_OWNED', 'Pozici jde dát jen hráči ze sestavy.');
            } elseif (!isset(Positions::IDS[$code])) {
                $err('INVALID_POSITION', 'Neznámá pozice ' . mb_substr($code, 0, 16) . '.');
            } else {
                $out[(int) $p] = $code;
            }
        }
        $taken = [];
        foreach ($out as $code) {
            if ($code !== null && isset($taken[$code])) {
                $err('POSITION_TAKEN', 'Pozice ' . $code . ' už je obsazená. Každá pozice patří právě jednomu hráči.');

                return array_filter($out);
            }
            if ($code !== null) {
                $taken[$code] = true;
            }
        }
        $free = array_values(array_diff(Positions::codes(), array_keys($taken)));
        foreach ($out as $p => $code) {
            if ($code === null) {
                $out[$p] = array_shift($free);
            }
        }

        return array_filter($out);
    }

    /** @param array<string, mixed> $t */
    private function applyTransfer(array $cs, array $squad, array $gw, array $t, string $key, int $userId): void
    {
        $csId = (int) $cs['id'];
        $before = $this->ledger->balance($csId);
        $id = $this->db->insert('fantasy_transfers', [
            'club_season_id' => $csId, 'gameweek_id' => (int) $gw['id'], 'kind' => $t['kind'], 'mandatory_reason' => $t['mandatory_reason'],
            'sold_player_id' => $t['out'], 'sold_purchase_price' => $t['sold_purchase'], 'sold_market_price' => $t['sold_market'], 'sold_price' => $t['sold_price'],
            'realized_profit' => $t['out'] === null ? null : $t['sold_price'] - $t['sold_purchase'],
            'bought_player_id' => $t['in'], 'bought_price' => $t['bought_price'], 'penalty_points' => $t['penalty'],
            'cash_before' => $before, 'cash_after' => $before + (int) $t['sold_price'] - (int) $t['bought_price'], 'idempotency_key' => mb_substr($key, 0, 64),
        ]);
        if ($t['out'] !== null) {
            $this->ledger->append($csId, 'SALE', (int) $t['sold_price'], 'sale:' . $id, 'transfer', $id, 'Prodej hráče #' . $t['out'], 'USER', $userId);
            $this->db->query('DELETE FROM fantasy_squad_players WHERE squad_id = ? AND player_id = ?', [(int) $squad['id'], (int) $t['out']]);
            if ($t['kind'] === 'MANDATORY') {
                $this->db->query("UPDATE fantasy_mandatory_transfer_rights SET status = 'USED', transfer_id = ? WHERE club_season_id = ? AND gameweek_id = ? AND player_id = ? AND status = 'OPEN'",
                    [$id, $csId, (int) $gw['id'], (int) $t['out']]);
            }
        }
        if ($t['in'] !== null) {
            $this->ledger->append($csId, 'PURCHASE', -(int) $t['bought_price'], 'purchase:' . $id, 'transfer', $id, 'Nákup hráče #' . $t['in'], 'USER', $userId);
            $this->db->insert('fantasy_squad_players', ['squad_id' => (int) $squad['id'], 'player_id' => (int) $t['in'],
                // Tactical Five: konečnou pozici zapíše savePositions() po všech přestupech
                'slot_code' => Positions::active($this->rules($gw)) ? '+' . $id : $t['slot'],
                'purchase_price' => (int) $t['bought_price'], 'purchased_at' => Clock::nowSql(), 'purchase_transfer_id' => $id]);
        }
    }

    /** @return list<string> role nabízené v kole (ADVANCED role jen v ADVANCED kole) */
    public function rolesFor(string $profile): array
    {
        return array_column($this->db->fetchAll(
            "SELECT code FROM fantasy_roles WHERE is_active = 1 AND is_captaincy = 0 AND (requires_profile = 'BASIC' OR ? = 'ADVANCED') ORDER BY sort_order",
            [$profile]
        ), 'code');
    }

    private function freePassFor(int $csId, int $gwId, int $playerId): bool
    {
        return $this->db->fetch("SELECT 1 FROM fantasy_chip_usage WHERE club_season_id = ? AND gameweek_id = ? AND chip_code = 'FREE_PASS' AND target_player_id = ? AND status IN ('PENDING', 'LOCKED')", [$csId, $gwId, $playerId]) !== null;
    }

    /** @return list<array<string, mixed>> */
    public function transferHistory(int $clubSeasonId, int $limit = 50): array
    {
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'], 'gameweek_id' => $r['gameweek_id'] === null ? null : (int) $r['gameweek_id'], 'kind' => (string) $r['kind'], 'mandatory_reason' => $r['mandatory_reason'],
            'out' => $r['sold_player_id'] === null ? null : ['player_id' => (int) $r['sold_player_id'], 'name' => $r['out_name'], 'price' => Money::payload((int) $r['sold_price']), 'profit' => Money::payload((int) $r['realized_profit'])],
            'in' => $r['bought_player_id'] === null ? null : ['player_id' => (int) $r['bought_player_id'], 'name' => $r['in_name'], 'price' => Money::payload((int) $r['bought_price'])],
            'penalty_points' => (float) $r['penalty_points'], 'at' => (string) $r['created_at'],
        ], $this->db->fetchAll(
            'SELECT t.*, po.display_name out_name, pi.display_name in_name FROM fantasy_transfers t
             LEFT JOIN pro_players po ON po.id = t.sold_player_id LEFT JOIN pro_players pi ON pi.id = t.bought_player_id
             WHERE t.club_season_id = ? ORDER BY t.id DESC LIMIT ?', [$clubSeasonId, max(1, min(200, $limit))]
        ));
    }

    // ───────────────────────── Karty ─────────────────────────

    /** @return list<array<string, mixed>> */
    public function chips(array $clubSeason): array
    {
        $gw = $this->editableGameweek((int) $clubSeason['season_id']);
        $mode = $this->mode($clubSeason, $gw === null ? null : $this->rules($gw));
        $active = $gw === null ? null : $this->db->fetch("SELECT chip_code FROM fantasy_chip_usage WHERE club_season_id = ? AND gameweek_id = ? AND status <> 'CANCELLED'", [(int) $clubSeason['id'], (int) $gw['id']]);

        return array_map(fn (array $c): array => [
            'code' => (string) $c['code'], 'name' => (string) $c['name'], 'description' => (string) $c['description'],
            'granted' => (int) $c['granted'], 'used' => (int) $c['used'], 'left' => max(0, (int) $c['granted'] - (int) $c['used']),
            'available_now' => $gw !== null && $active === null && (int) $c['granted'] > (int) $c['used'] && in_array($c['game_mode'], ['ANY', $mode], true) && ($c['requires_profile'] === 'BASIC' || $gw['scoring_profile'] === 'ADVANCED'),
            'active_now' => $active !== null && $active['chip_code'] === $c['code'],
        ], $this->db->fetchAll(
            'SELECT ch.*, COALESCE(cc.granted, 0) granted, COALESCE(cc.used, 0) used FROM fantasy_chips ch
             LEFT JOIN fantasy_club_chips cc ON cc.chip_code = ch.code AND cc.club_season_id = ? WHERE ch.is_active = 1 AND ch.game_mode IN (\'ANY\', ?) ORDER BY ch.sort_order', [(int) $clubSeason['id'], $mode]
        ));
    }

    /**
     * Aktivace karty pro otevřené kolo (max. jedna za kolo; před uzávěrkou jde zrušit).
     * FREE_PASS: target = hráč, kterému se obejde rotace. MONEY_BOOST: temporary = {kategorie: player_id}
     * dočasných hráčů jen pro toto kolo v rámci hotovosti + prodejní hodnoty nahrazených + £10M.
     *
     * @param array<string, mixed> $input
     */
    public function activateChip(array $clubSeason, array $input, int $userId): array
    {
        $csId = (int) $clubSeason['id'];
        $code = strtoupper((string) ($input['chip'] ?? ''));

        return $this->db->transaction(function () use ($clubSeason, $csId, $code, $input, $userId): array {
            $this->db->fetch('SELECT id FROM fantasy_club_seasons WHERE id = ? FOR UPDATE', [$csId]);
            $gw = $this->editableGameweek((int) $clubSeason['season_id']) ?? throw FantasyException::conflict('DEADLINE_PASSED', 'Žádné kolo není otevřené pro změny.');
            $rules = $this->rules($gw);
            $chip = $this->db->fetch('SELECT ch.*, COALESCE(cc.granted, 0) granted, COALESCE(cc.used, 0) used FROM fantasy_chips ch LEFT JOIN fantasy_club_chips cc ON cc.chip_code = ch.code AND cc.club_season_id = ? WHERE ch.code = ? AND ch.is_active = 1', [$csId, $code])
                ?? throw FantasyException::invalid('UNKNOWN_CHIP', 'Neznámá karta.');
            if (!in_array($chip['game_mode'], ['ANY', $this->mode($clubSeason, $rules)], true)) {
                throw FantasyException::conflict('CHIP_NOT_AVAILABLE', 'Karta ' . $chip['name'] . ' v tomto režimu hry neplatí.');
            }
            if ((int) $chip['granted'] <= (int) $chip['used']) {
                throw FantasyException::conflict('CHIP_EXHAUSTED', 'Kartu ' . $chip['name'] . ' už nemáš.');
            }
            if ($chip['requires_profile'] === 'ADVANCED' && $gw['scoring_profile'] !== 'ADVANCED') {
                throw FantasyException::conflict('CHIP_NOT_AVAILABLE', 'Karta ' . $chip['name'] . ' potřebuje detailní statistiky, které toto kolo nemá.');
            }
            $existing = $this->db->fetch('SELECT * FROM fantasy_chip_usage WHERE club_season_id = ? AND gameweek_id = ?', [$csId, (int) $gw['id']]);
            if ($existing !== null && $existing['status'] !== 'CANCELLED') {
                throw FantasyException::conflict('CHIP_ALREADY_ACTIVE', 'V tomto kole už máš aktivní kartu ' . $existing['chip_code'] . '. Nejdřív ji zruš.');
            }
            $target = null;
            $payload = null;
            if ($code === 'FREE_PASS') {
                $target = (int) ($input['target_player_id'] ?? 0);
                $gp = $this->gwPlayer((int) $gw['id'], $target) ?? throw FantasyException::invalid('INVALID_TARGET', 'Free Pass potřebuje hráče z trhu kola.');
                if (!$this->rotation->status((int) $clubSeason['season_id'], (int) $clubSeason['club_id'], $target, (int) $gw['sequence'], $rules['rotation'])['blocked']) {
                    throw FantasyException::invalid('NOT_ROTATION_LOCKED', $gp['display_name'] . ' není blokovaný rotací, Free Pass nepotřebuje.');
                }
            } elseif ($code === 'MONEY_BOOST') {
                $payload = Positions::active($rules) ? $this->tacticalMoneyBoost($clubSeason, $gw, $rules, (array) ($input['temporary'] ?? [])) : $this->moneyBoostLineup($clubSeason, $gw, $rules, (array) ($input['temporary'] ?? []));
            }
            $row = ['club_season_id' => $csId, 'gameweek_id' => (int) $gw['id'], 'chip_code' => $code, 'status' => 'PENDING', 'target_player_id' => $target, 'payload_json' => $payload === null ? null : Text::json($payload)];
            if ($existing !== null) {
                $this->db->update('fantasy_chip_usage', $row, 'id = :wid', ['wid' => (int) $existing['id']]);
            } else {
                $this->db->insert('fantasy_chip_usage', $row);
            }
            $this->audit->record('USER', $userId, 'chip.activate', 'club_season', $csId, null, $row);

            return $this->chips($clubSeason);
        });
    }

    public function deactivateChip(array $clubSeason, int $userId): array
    {
        $csId = (int) $clubSeason['id'];

        return $this->db->transaction(function () use ($clubSeason, $csId, $userId): array {
            $this->db->fetch('SELECT id FROM fantasy_club_seasons WHERE id = ? FOR UPDATE', [$csId]);
            $gw = $this->editableGameweek((int) $clubSeason['season_id']) ?? throw FantasyException::conflict('DEADLINE_PASSED', 'Po uzávěrce kartu zrušit nejde.');
            if ($this->db->fetch("SELECT 1 FROM fantasy_transfers WHERE club_season_id = ? AND gameweek_id = ? AND kind = 'WILDCARD' LIMIT 1", [$csId, (int) $gw['id']]) !== null) {
                throw FantasyException::conflict('WILDCARD_USED', 'Wildcard už jsi v tomto kole použil na přestupy, zrušit ho nejde.');
            }
            $n = $this->db->query("UPDATE fantasy_chip_usage SET status = 'CANCELLED' WHERE club_season_id = ? AND gameweek_id = ? AND status = 'PENDING'", [$csId, (int) $gw['id']])->rowCount();
            if ($n === 0) {
                throw FantasyException::conflict('NO_ACTIVE_CHIP', 'V tomto kole nemáš aktivní kartu.');
            }
            $this->audit->record('USER', $userId, 'chip.deactivate', 'club_season', $csId, null, ['gameweek_id' => (int) $gw['id']]);

            return $this->chips($clubSeason);
        });
    }

    /**
     * Money Boost: dočasná sestava jen na kolo. Nahrazený hráč zůstává ve vlastnictví (nic se neprodá),
     * dočasný hráč se nekoupí – nevzniká kapitál, zisk ani historie vlastnictví.
     *
     * @param array<string, mixed> $temporary kategorie => player_id
     * @return array<string, int>
     */
    private function moneyBoostLineup(array $clubSeason, array $gw, array $rules, array $temporary): array
    {
        if ($temporary === [] || count($temporary) > (int) $rules['squad_size']) {
            throw FantasyException::invalid('INVALID_TEMPORARY', 'Money Boost: vyber dočasné hráče {kategorie: hráč}.');
        }
        $squad = $this->squad((int) $clubSeason['id']);
        $bySlot = [];
        foreach ($this->squadPlayers((int) $squad['id']) as $sp) {
            $bySlot[(string) $sp['slot_code']] = $sp;
        }
        $budget = $this->ledger->balance((int) $clubSeason['id']) + 10_000_000;
        $cost = 0;
        $out = [];
        foreach ($temporary as $slot => $playerId) {
            $slot = strtoupper((string) $slot);
            $gp = $this->gwPlayer((int) $gw['id'], (int) $playerId);
            if ($gp === null || $gp['category_code'] !== $slot || !in_array($gp['entry_status'], self::BUYABLE_STATUSES, true)) {
                throw FantasyException::invalid('INVALID_TEMPORARY', 'Dočasný hráč musí hrát kolo a patřit do kategorie ' . $slot . '.');
            }
            if ($this->rotation->status((int) $clubSeason['season_id'], (int) $clubSeason['club_id'], (int) $playerId, (int) $gw['sequence'], $rules['rotation'])['blocked']) {
                throw FantasyException::invalid('ROTATION_LOCKED', $gp['display_name'] . ' vyčerpal limit rotace.');
            }
            if (isset($bySlot[$slot])) {
                $old = $bySlot[$slot];
                $oldGp = $this->gwPlayer((int) $gw['id'], (int) $old['player_id']);
                $budget += Money::sellingPrice((int) $old['purchase_price'], $oldGp === null ? (int) $old['purchase_price'] : (int) $oldGp['price']);
            }
            $cost += (int) $gp['price'];
            $out[$slot] = (int) $playerId;
        }
        if ($cost > $budget) {
            throw FantasyException::invalid('INSUFFICIENT_FUNDS', 'Dočasná sestava stojí ' . Money::format($cost) . ', s Money Boost máš ' . Money::format($budget) . '.');
        }

        return $out;
    }

    /**
     * Money Boost v Tactical Five: {pozice: dočasný hráč}. Ukládá se podle nahrazeného hráče, takže pozdější výměna
     * pozic nemůže vytvořit silnější sestavu, než jakou dočasný rozpočet dovolil.
     *
     * @param array<string, mixed> $temporary
     * @return array{replace: array<int, int>}
     */
    private function tacticalMoneyBoost(array $clubSeason, array $gw, array $rules, array $temporary): array
    {
        $owned = $this->squadPlayers((int) $this->squad((int) $clubSeason['id'])['id']);
        if (count($owned) !== (int) $rules['squad_size']) {
            throw FantasyException::invalid('INCOMPLETE_SQUAD', 'Money Boost potřebuje kompletní sestavu.');
        }
        if ($temporary === [] || count($temporary) > (int) $rules['squad_size']) {
            throw FantasyException::invalid('INVALID_TEMPORARY', 'Money Boost: vyber dočasné hráče {pozice: hráč}.');
        }
        $byPosition = array_column($owned, null, 'slot_code');
        $ids = array_map('intval', array_column($owned, 'player_id'));
        $budget = $this->ledger->balance((int) $clubSeason['id']) + 10_000_000;
        $cost = 0;
        $replace = [];
        foreach ($temporary as $position => $playerId) {
            $old = $byPosition[strtoupper((string) $position)] ?? throw FantasyException::invalid('INVALID_POSITION', 'Neznámá pozice ' . mb_substr((string) $position, 0, 16) . '.');
            $gp = $this->gwPlayer((int) $gw['id'], (int) $playerId);
            if ($gp === null || !in_array($gp['entry_status'], self::BUYABLE_STATUSES, true)) {
                throw FantasyException::invalid('INVALID_TEMPORARY', 'Dočasný hráč musí hrát v tomto kole.');
            }
            if (in_array((int) $playerId, $ids, true) || in_array((int) $playerId, $replace, true)) {
                throw FantasyException::invalid('DUPLICATE_PLAYER', $gp['display_name'] . ' už v sestavě je.');
            }
            if ($this->rotation->status((int) $clubSeason['season_id'], (int) $clubSeason['club_id'], (int) $playerId, (int) $gw['sequence'], $rules['rotation'])['blocked']) {
                throw FantasyException::invalid('ROTATION_LOCKED', $gp['display_name'] . ' vyčerpal limit rotace.');
            }
            $oldGp = $this->gwPlayer((int) $gw['id'], (int) $old['player_id']);
            $budget += Money::sellingPrice((int) $old['purchase_price'], $oldGp === null ? (int) $old['purchase_price'] : (int) $oldGp['price']);
            $cost += (int) $gp['price'];
            $replace[(int) $old['player_id']] = (int) $playerId;
        }
        if ($cost > $budget) {
            throw FantasyException::invalid('INSUFFICIENT_FUNDS', 'Dočasní hráči stojí ' . Money::format($cost) . ', s Money Boost máš ' . Money::format($budget) . '.');
        }

        return ['replace' => $replace];
    }

    // ───────────────────────── Uzávěrka ─────────────────────────

    /**
     * Neměnný snapshot sestavy pro kolo (volá GameweekEngine při uzávěrce, uvnitř transakce).
     * Neúplná sestava se neuzamkne (klub kolo vynechá). Hráč blokovaný rotací bez výjimky se nenasadí (0 bodů).
     *
     * @return array{locked: bool, lineup_id: int|null, reason: string|null}
     */
    public function lockLineup(array $clubSeason, array $gw, array $rules, string $rulesHash): array
    {
        $csId = (int) $clubSeason['id'];
        if ($this->db->fetch('SELECT id FROM fantasy_gameweek_lineups WHERE gameweek_id = ? AND club_season_id = ?', [(int) $gw['id'], $csId]) !== null) {
            return ['locked' => false, 'lineup_id' => null, 'reason' => 'already_locked'];
        }
        $squad = $this->db->fetch('SELECT * FROM fantasy_squads WHERE club_season_id = ? FOR UPDATE', [$csId]);
        $players = $this->squadPlayers((int) $squad['id']);
        if (count($players) !== (int) $rules['squad_size']) {
            return ['locked' => false, 'lineup_id' => null, 'reason' => 'incomplete_squad'];
        }
        $chip = $this->db->fetch("SELECT * FROM fantasy_chip_usage WHERE club_season_id = ? AND gameweek_id = ? AND status = 'PENDING' FOR UPDATE", [$csId, (int) $gw['id']]);
        $temporary = $chip !== null && $chip['chip_code'] === 'MONEY_BOOST' ? (array) json_decode((string) $chip['payload_json'], true) : [];
        $tactical = Positions::active($rules);
        if ($tactical) {
            foreach ($players as $sp) {
                if (isset($temporary['replace'][(int) $sp['player_id']])) {
                    $temporary[(string) $sp['slot_code']] = (int) $temporary['replace'][(int) $sp['player_id']];
                }
            }
            unset($temporary['replace']);
        }
        $allowance = $this->allowance($csId, $gw, $rules);
        $relief = $this->reliefCategories($clubSeason, $gw, $rules);
        $captain = $squad['captain_player_id'] === null ? null : (int) $squad['captain_player_id'];
        $vice = $squad['vice_captain_player_id'] === null ? null : (int) $squad['vice_captain_player_id'];
        $allowedRoles = $this->rolesFor((string) $gw['scoring_profile']);
        $rows = [];
        $valid = true;
        $invalid = null;
        $value = 0;
        foreach ($players as $sp) {
            $slot = (string) $sp['slot_code'];
            $p = (int) $sp['player_id'];
            $temp = false;
            $purchase = (int) $sp['purchase_price'];
            if (isset($temporary[$slot])) {
                $p = (int) $temporary[$slot];
                $temp = true;
            }
            $gp = $this->gwPlayer((int) $gw['id'], $p);
            $price = $gp === null ? $purchase : (int) $gp['price'];
            $category = $gp !== null ? (string) $gp['category_code'] : ($tactical ? $this->seasonCategory((int) $clubSeason['season_id'], $p) : $slot);
            if (!$tactical && $category !== $slot) {
                // Kategorie se změnila a manažer nevyužil bezplatnou opravu: sestava se nepočítá do odměn
                $valid = false;
                $invalid = 'Hráč ' . $p . ' už nepatří do kategorie ' . $slot . '.';
            }
            $value += $price;
            $rows[] = ['player_id' => $p, 'slot_code' => $slot, 'category_code' => $category, 'price_at_lock' => $price, 'purchase_price' => $temp ? $price : $purchase,
                'position_id' => $tactical ? (int) $sp['position_id'] : null, 'role_code' => !$tactical && !$temp && in_array((string) $sp['role_code'], $allowedRoles, true) ? $sp['role_code'] : null, 'is_temporary' => $temp ? 1 : 0, 'owned_player' => (int) $sp['player_id']];
        }
        $ids = array_column($rows, 'player_id');
        // Kapitán z dočasně nahrazeného slotu přechází na dočasného hráče; chybějící kapitán = nejdražší hráč
        foreach ($rows as $r) {
            if ($r['is_temporary'] && $r['owned_player'] === $captain) {
                $captain = $r['player_id'];
            }
            if ($r['is_temporary'] && $r['owned_player'] === $vice) {
                $vice = $r['player_id'];
            }
        }
        if ($tactical) {
            $captain = (int) array_column($rows, 'player_id', 'slot_code')['CAPTAIN'];
            $vice = null;
        } elseif ($captain === null || !in_array($captain, $ids, true)) {
            usort($rows, static fn (array $a, array $b): int => $b['price_at_lock'] <=> $a['price_at_lock']);
            $captain = $rows[0]['player_id'];
        }
        if ($vice !== null && (!in_array($vice, $ids, true) || $vice === $captain)) {
            $vice = null;
        }
        $lineupId = $this->db->insert('fantasy_gameweek_lineups', [
            'gameweek_id' => (int) $gw['id'], 'club_season_id' => $csId, 'is_valid' => $valid ? 1 : 0, 'invalid_reason' => $invalid,
            'chip_code' => $chip['chip_code'] ?? null, 'captain_player_id' => $captain, 'vice_captain_player_id' => $vice,
            'free_transfers_used' => $allowance['free_used'], 'paid_transfers' => $allowance['paid_used'],
            'transfer_penalty' => round($allowance['paid_used'] * (float) $rules['paid_transfer_penalty'], 2),
            'cash_at_lock' => $this->ledger->balance($csId), 'squad_value_at_lock' => $value, 'rules_hash' => $rulesHash, 'auto_locked' => 1, 'locked_at' => Clock::nowSql(),
        ]);
        $snapshots = $tactical ? $this->lockSnapshots((int) $clubSeason['season_id'], $ids) : [];
        foreach ($rows as $r) {
            $p = $r['player_id'];
            $exempt = null;
            $deploy = true;
            $rot = $this->rotation->status((int) $clubSeason['season_id'], (int) $clubSeason['club_id'], $p, (int) $gw['sequence'], $rules['rotation']);
            if ($rot['blocked']) {
                if ($chip !== null && $chip['chip_code'] === 'FREE_PASS' && (int) $chip['target_player_id'] === $p) {
                    $exempt = 'FREE_PASS';
                } elseif (in_array($r['category_code'], $relief, true)) {
                    $exempt = 'ROTATION_RELIEF';
                } else {
                    $deploy = false;
                }
            }
            $this->db->insert('fantasy_gameweek_lineup_players', [
                'lineup_id' => $lineupId, 'player_id' => $p, 'slot_code' => $r['slot_code'], 'category_code' => $r['category_code'], 'price_at_lock' => $r['price_at_lock'],
                'purchase_price' => $r['purchase_price'], 'role_code' => $r['role_code'], 'is_captain' => $p === $captain ? 1 : 0, 'is_vice_captain' => $p === $vice ? 1 : 0,
                'is_temporary' => $r['is_temporary'], 'played' => $deploy ? null : 0, 'breakdown_json' => $deploy ? null : Text::json(['benched' => 'ROTATION_LOCKED']),
            ] + ($tactical ? [
                'position_id' => $r['position_id'], 'position_scoring_version_id' => (int) $rules['position_scoring']['version_id'],
                'position_snapshot' => Text::json($snapshots['positions'][$r['slot_code']]),
                'skill_snapshot' => isset($snapshots['skills'][$p]) ? Text::json($snapshots['skills'][$p]) : null,
                'position_fit_snapshot' => $snapshots['fit'][$p][$r['position_id']] ?? null,
            ] : []));
            if ($deploy) {
                $this->rotation->reserve((int) $clubSeason['season_id'], (int) $clubSeason['club_id'], $p, (int) $gw['id'], (int) $gw['sequence'], $exempt, $exempt === 'FREE_PASS' ? 'FREE_PASS' : null);
            }
        }
        if ($chip !== null) {
            $this->db->query("UPDATE fantasy_chip_usage SET status = 'LOCKED' WHERE id = ?", [(int) $chip['id']]);
            $this->db->query('UPDATE fantasy_club_chips SET used = used + 1 WHERE club_season_id = ? AND chip_code = ?', [$csId, (string) $chip['chip_code']]);
        }

        return ['locked' => true, 'lineup_id' => $lineupId, 'reason' => null];
    }

    /** Vzhled pozic, dovednosti a vhodnost hráčů k okamžiku uzávěrky. @param list<int> $ids @return array<string, array<int|string, mixed>> */
    private function lockSnapshots(int $seasonId, array $ids): array
    {
        $in = implode(',', array_map('intval', $ids));
        $fit = [];
        foreach ($this->db->fetchAll("SELECT player_id, position_id, fit FROM fantasy_player_position_fit WHERE season_id = ? AND player_id IN ($in)", [$seasonId]) as $f) {
            $fit[(int) $f['player_id']][(int) $f['position_id']] = $f['fit'] === null ? null : (int) $f['fit'];
        }

        return [
            'positions' => array_column(array_map(static fn (array $p): array => ['code' => $p['code'], 'name' => $p['name'], 'short_code' => $p['short_code'], 'icon' => $p['icon'], 'color' => $p['color']], Positions::catalog($this->db)), null, 'code'),
            'skills' => array_column($this->db->fetchAll("SELECT player_id, leadership, power, finishing, accuracy, winning, ovr, data_status FROM fantasy_player_skills WHERE player_id IN ($in)"), null, 'player_id'),
            'fit' => $fit,
        ];
    }

    // ───────────────────────── Auto Pick ─────────────────────────

    /**
     * Návrh sestavy (nic nezapíše): z každé kategorie hráč s nejlepšími body za cenu z posledních 5 kol,
     * tak aby zbytek kategorií šel ještě zaplatit nejlevnějšími hráči. Rozhoduje vždy uživatel.
     *
     * @return array{players: list<array<string, mixed>>, cost: array{amount: int, display: string}, budget: array{amount: int, display: string}}
     */
    public function autopick(array $clubSeason): array
    {
        $gw = $this->editableGameweek((int) $clubSeason['season_id']) ?? throw FantasyException::conflict('NO_OPEN_GAMEWEEK', 'Žádné kolo není otevřené.');
        $rules = $this->rules($gw);
        $view = $this->view($clubSeason);
        $budget = (int) $view['finance']['total_available_value']['amount'];
        if (Positions::active($rules)) {
            return $this->tacticalAutopick($gw, $budget);
        }
        $relief = $this->reliefCategories($clubSeason, $gw, $rules);
        $byCat = [];
        // Forma = průměr bodů z posledních 5 kol hráče (okenní funkce; MariaDB nepovolí korelaci v odvozené tabulce)
        $form = [];
        foreach ($this->db->fetchAll(
            'SELECT player_id, AVG(normalized_points) form FROM (SELECT pg.player_id, pg.normalized_points, ROW_NUMBER() OVER (PARTITION BY pg.player_id ORDER BY pg.gameweek_id DESC) rn
             FROM fantasy_player_gameweek_points pg JOIN fantasy_gameweeks g ON g.id = pg.gameweek_id AND g.competition = \'MAIN\') x WHERE rn <= 5 GROUP BY player_id'
        ) as $r) {
            $form[(int) $r['player_id']] = (float) $r['form'];
        }
        foreach ($this->db->fetchAll(
            "SELECT gp.player_id, gp.category_code, gp.price, p.display_name, " . PlayerPhoto::columns('p') . "
             FROM fantasy_gameweek_players gp JOIN pro_players p ON p.id = gp.player_id
             WHERE gp.gameweek_id = ? AND gp.entry_status = 'CONFIRMED'", [(int) $gw['id']]
        ) as $r) {
            $r['form'] = $form[(int) $r['player_id']] ?? 0.0;
            $rot = $this->rotation->status((int) $clubSeason['season_id'], (int) $clubSeason['club_id'], (int) $r['player_id'], (int) $gw['sequence'], $rules['rotation']);
            if ($rot['blocked'] && !in_array($r['category_code'], $relief, true)) {
                continue;
            }
            $byCat[(string) $r['category_code']][] = $r;
        }
        $cats = array_column($this->db->fetchAll('SELECT code FROM fantasy_player_categories ORDER BY sort_order'), 'code');
        $minOf = static fn (string $c): int => $byCat[$c] === [] ? PHP_INT_MAX : min(array_map(static fn (array $r): int => (int) $r['price'], $byCat[$c]));
        $picked = [];
        $left = $budget;
        foreach ($cats as $i => $c) {
            if (!isset($byCat[$c])) {
                throw FantasyException::conflict('NO_VALID_TEAM', 'V kategorii ' . $c . ' teď nikdo nehraje.');
            }
            $reserve = 0;
            foreach (array_slice($cats, $i + 1) as $next) {
                $reserve += isset($byCat[$next]) ? $minOf($next) : 0;
            }
            $options = array_filter($byCat[$c], static fn (array $r): bool => (int) $r['price'] <= $left - $reserve);
            if ($options === []) {
                throw FantasyException::conflict('NO_VALID_TEAM', 'Z dostupného rozpočtu nejde sestavit platný tým.');
            }
            usort($options, static fn (array $a, array $b): int => [(float) $b['form'], (int) $b['price']] <=> [(float) $a['form'], (int) $a['price']]);
            $best = $options[0];
            $left -= (int) $best['price'];
            $picked[] = ['player_id' => (int) $best['player_id'], 'name' => (string) $best['display_name'], 'photo' => PlayerPhoto::payload($best), 'category' => $c, 'price' => Money::payload((int) $best['price']), 'recent_points' => round((float) $best['form'], 2)];
        }

        return ['players' => $picked, 'cost' => Money::payload($budget - $left), 'budget' => Money::payload($budget)];
    }

    /** Nejlepší pětice do rozpočtu podle očekávaných bodů na pozicích (bez dat podle ceny). Jen návrh. @return array<string, mixed> */
    private function tacticalAutopick(array $gw, int $budget): array
    {
        $market = [];
        foreach ($this->db->fetchAll("SELECT gp.player_id, gp.category_code, gp.price, p.display_name, p.country_code, " . PlayerPhoto::columns('p') . " FROM fantasy_gameweek_players gp JOIN pro_players p ON p.id = gp.player_id
             WHERE gp.gameweek_id = ? AND gp.entry_status = 'CONFIRMED'", [(int) $gw['id']]) as $r) {
            $market[(int) $r['player_id']] = $r;
        }
        $matrix = LineupOptimizer::matrix($this->db, (int) $gw['id'], array_keys($market));
        $team = LineupOptimizer::best($matrix, array_map(static fn (array $r): int => (int) $r['price'], $market), $budget)
            ?? throw FantasyException::conflict('NO_VALID_TEAM', 'Z dostupného rozpočtu nejde sestavit platný tým.');
        $cards = (new TacticalMarket($this->db))->cards((int) $gw['season_id'], (int) $gw['id'], array_values($team));
        $cost = 0;
        $players = [];
        foreach (Positions::codes() as $code) {
            $r = $market[$team[$code]];
            $cost += (int) $r['price'];
            $players[] = ['player_id' => (int) $r['player_id'], 'name' => (string) $r['display_name'], 'photo' => PlayerPhoto::payload($r), 'category' => (string) $r['category_code'], 'position' => $code,
                'price' => Money::payload((int) $r['price']), 'recent_points' => null, 'expected_points' => $matrix['source'] === 'EXPECTED' ? round($matrix['values'][$team[$code]][$code], 1) : null,
                'country' => $r['country_code'], 'tactical' => isset($cards[$team[$code]]) ? TacticalMarket::public($cards[$team[$code]]) : null];
        }

        return ['players' => $players, 'cost' => Money::payload($cost), 'budget' => Money::payload($budget), 'basis' => $matrix['source']];
    }
}
