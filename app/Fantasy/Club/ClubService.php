<?php

declare(strict_types=1);

namespace App\Fantasy\Club;

use App\Core\Database;
use App\Fantasy\Economy\Ledger;
use App\Fantasy\Season\SeasonService;
use App\Fantasy\Support\Audit;
use App\Fantasy\Support\Clock;
use App\Fantasy\Support\FantasyException;
use App\Fantasy\Support\Money;
use App\Fantasy\Support\Text;
use PDOException;

/**
 * Fantasy klub uživatele: založení, vstup do sezóny, úpravy a smazání.
 *
 * Pojistky ekonomiky:
 *  - jeden klub na uživatele (UNIQUE user_id); smazání je jen stav, nové založení klub znovu aktivuje,
 *  - počáteční kapitál jen jednou za sezónu (UNIQUE season_id+user_id a idempotentní zápis v ledgeru),
 *  - karty, kapitál ani historie nasazení se smazáním a novým založením neobnoví.
 */
final class ClubService
{
    public const NAME_MIN = 3;
    public const NAME_MAX = 30;

    public function __construct(
        private readonly Database $db,
        private readonly SeasonService $seasons,
        private readonly Ledger $ledger,
        private readonly Audit $audit,
    ) {
    }

    /**
     * @param array{name?: mixed, emblem?: mixed, primary_color?: mixed, secondary_color?: mixed, country?: mixed} $input
     * @return array<string, mixed> řádek klubu
     */
    public function create(int $userId, array $input, ?string $userCountry = null): array
    {
        [$name, $emblem, $primary, $secondary] = $this->validated($input);
        $country = $this->country($input['country'] ?? $userCountry);

        try {
            $clubId = $this->db->transaction(function () use ($userId, $name, $emblem, $primary, $secondary, $country): int {
                $existing = $this->db->fetch('SELECT * FROM fantasy_clubs WHERE user_id = ? FOR UPDATE', [$userId]);
                if ($existing !== null && $existing['status'] === 'ACTIVE') {
                    throw FantasyException::conflict('CLUB_EXISTS', 'Fantasy klub už máš.');
                }
                $fields = [
                    'name' => $name, 'name_normalized' => mb_substr(Text::normalizeName($name), 0, 40), 'emblem_code' => $emblem,
                    'primary_color' => $primary, 'secondary_color' => $secondary, 'country_code' => $country,
                ];
                if ($existing !== null) {
                    $id = (int) $existing['id'];
                    $this->db->update('fantasy_clubs', $fields + ['status' => 'ACTIVE', 'deleted_at' => null], 'id = :wid', ['wid' => $id]);
                    $this->db->query("UPDATE fantasy_club_seasons SET status = 'ACTIVE' WHERE club_id = ?", [$id]);
                    $this->audit->record('USER', $userId, 'club.reactivate', 'club', $id, ['name' => $existing['name']], $fields, 'Opětovné založení: kapitál, karty ani historie se neobnovují.');
                } else {
                    $id = $this->db->insert('fantasy_clubs', $fields + ['user_id' => $userId, 'founded_at' => Clock::nowSql()]);
                    $this->audit->record('USER', $userId, 'club.create', 'club', $id, null, $fields);
                    $this->grantXp($id, 50, 'CLUB_FOUNDED', 'achievement:CLUB_FOUNDED');
                    $this->db->query('INSERT IGNORE INTO fantasy_club_achievements (club_id, achievement_code, season_id) VALUES (?, ?, 0)', [$id, 'CLUB_FOUNDED']);
                }

                return $id;
            });
        } catch (PDOException $e) {
            // Souběžné založení dvěma požadavky: druhý narazí na UNIQUE(user_id)
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                throw FantasyException::conflict('CLUB_EXISTS', 'Fantasy klub už máš.');
            }
            throw $e;
        }

        $season = $this->seasons->current();
        if ($season !== null) {
            $this->joinSeason($clubId, $season);
        }

        return $this->findByUser($userId) ?? throw FantasyException::notFound();
    }

    /**
     * Vstup klubu do sezóny (i pozdní). Idempotentní: druhé volání vrátí existující záznam a nic nepřidělí.
     *
     * @param array<string, mixed> $season
     * @return array<string, mixed> řádek fantasy_club_seasons
     */
    public function joinSeason(int $clubId, array $season): array
    {
        return $this->db->transaction(function () use ($clubId, $season): array {
            $club = $this->db->fetch('SELECT id, user_id, status FROM fantasy_clubs WHERE id = ? FOR UPDATE', [$clubId]);
            if ($club === null || $club['status'] !== 'ACTIVE') {
                throw FantasyException::notFound('Klub neexistuje.');
            }
            $seasonId = (int) $season['id'];
            $existing = $this->db->fetch('SELECT * FROM fantasy_club_seasons WHERE season_id = ? AND user_id = ? FOR UPDATE', [$seasonId, (int) $club['user_id']]);
            if ($existing !== null) {
                return $existing;
            }
            if (!in_array($season['status'], ['UPCOMING', 'ACTIVE'], true)) {
                throw FantasyException::conflict('SEASON_CLOSED', 'Do této sezóny už nelze vstoupit.');
            }
            $capital = $season['status'] === 'ACTIVE' ? $this->seasons->newcomerCapital($season) : (int) $season['starting_budget'];
            $next = $this->nextJoinableGameweek($seasonId);
            $csId = $this->db->insert('fantasy_club_seasons', [
                'club_id' => $clubId, 'season_id' => $seasonId, 'user_id' => (int) $club['user_id'],
                'joined_at' => Clock::nowSql(), 'joined_gameweek_id' => $next['id'] ?? null,
                'starting_capital' => $capital, 'cash' => 0,
            ]);
            $this->ledger->append($csId, 'STARTING_CAPITAL', $capital, 'starting_capital:season:' . $seasonId, 'season', $seasonId, 'Počáteční kapitál ' . Money::format($capital));
            $this->db->insert('fantasy_squads', ['club_season_id' => $csId]);
            $this->grantChips($csId, $seasonId, $next === null ? null : (int) $next['sequence']);
            $this->audit->record('SYSTEM', null, 'club.join_season', 'club_season', $csId, null, ['club_id' => $clubId, 'season_id' => $seasonId, 'capital' => $capital, 'joined_gameweek_id' => $next['id'] ?? null]);

            return $this->db->fetch('SELECT * FROM fantasy_club_seasons WHERE id = ?', [$csId]) ?? [];
        });
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    public function update(int $userId, array $input): array
    {
        $club = $this->findByUser($userId) ?? throw FantasyException::notFound('Fantasy klub nemáš.');
        [$name, $emblem, $primary, $secondary] = $this->validated($input + [
            'name' => $club['name'], 'emblem' => $club['emblem_code'], 'primary_color' => $club['primary_color'], 'secondary_color' => $club['secondary_color'],
        ], (int) $club['manager_level'], $this->achievementCodes((int) $club['id']));
        $fields = ['name' => $name, 'name_normalized' => mb_substr(Text::normalizeName($name), 0, 40), 'emblem_code' => $emblem, 'primary_color' => $primary, 'secondary_color' => $secondary];
        $this->db->update('fantasy_clubs', $fields, 'id = :wid', ['wid' => (int) $club['id']]);
        $this->audit->record('USER', $userId, 'club.update', 'club', (int) $club['id'], array_intersect_key($club, $fields), $fields);

        return $this->findByUser($userId) ?? [];
    }

    /** Smazání = stav DELETED. Vlastnictví, ledger, karty a historie nasazení zůstávají. */
    public function delete(int $userId): void
    {
        $club = $this->findByUser($userId) ?? throw FantasyException::notFound('Fantasy klub nemáš.');
        $this->db->transaction(function () use ($club, $userId): void {
            $this->db->update('fantasy_clubs', ['status' => 'DELETED', 'deleted_at' => Clock::nowSql()], 'id = :wid', ['wid' => (int) $club['id']]);
            $this->db->query("UPDATE fantasy_club_seasons SET status = 'INACTIVE' WHERE club_id = ?", [(int) $club['id']]);
            $this->audit->record('USER', $userId, 'club.delete', 'club', (int) $club['id'], ['status' => 'ACTIVE'], ['status' => 'DELETED']);
        });
    }

    /** @return array<string, mixed>|null jen aktivní klub */
    public function findByUser(int $userId): ?array
    {
        return $this->db->fetch("SELECT * FROM fantasy_clubs WHERE user_id = ? AND status = 'ACTIVE'", [$userId]);
    }

    /** @return array<string, mixed>|null */
    public function clubSeason(int $clubId, int $seasonId): ?array
    {
        return $this->db->fetch('SELECT * FROM fantasy_club_seasons WHERE club_id = ? AND season_id = ?', [$clubId, $seasonId]);
    }

    /**
     * Rozpad hodnoty klubu. Rozlišuje počáteční kapitál, odměny, hotovost, nákupní / tržní / prodejní hodnotu
     * sestavy, realizovaný zisk a celkovou disponibilní hodnotu (hotovost + prodejní hodnota).
     *
     * @return array<string, array{amount: int, display: string}>
     */
    public function valuation(array $clubSeason): array
    {
        $csId = (int) $clubSeason['id'];
        $purchase = $market = $selling = 0;
        foreach ($this->db->fetchAll(
            'SELECT sp.purchase_price, COALESCE(pp.price, sp.purchase_price) market FROM fantasy_squads s
             JOIN fantasy_squad_players sp ON sp.squad_id = s.id
             LEFT JOIN fantasy_player_prices pp ON pp.season_id = ? AND pp.player_id = sp.player_id
             WHERE s.club_season_id = ?',
            [(int) $clubSeason['season_id'], $csId]
        ) as $r) {
            $purchase += (int) $r['purchase_price'];
            $market += (int) $r['market'];
            $selling += Money::sellingPrice((int) $r['purchase_price'], (int) $r['market']);
        }
        $realized = (int) ($this->db->fetch("SELECT COALESCE(SUM(realized_profit), 0) p FROM fantasy_transfers WHERE club_season_id = ? AND status = 'CONFIRMED'", [$csId])['p'] ?? 0);
        $cash = $this->ledger->balance($csId);

        return [
            'starting_capital' => Money::payload((int) $clubSeason['starting_capital']),
            'rewards_total' => Money::payload((int) $clubSeason['rewards_total']),
            'cash' => Money::payload($cash),
            'squad_purchase_value' => Money::payload($purchase),
            'squad_market_value' => Money::payload($market),
            'squad_selling_value' => Money::payload($selling),
            'realized_profit' => Money::payload($realized),
            'total_available_value' => Money::payload($cash + $selling),
        ];
    }

    /** @return array<string, mixed> */
    public function payload(array $club, ?array $clubSeason, ?array $season): array
    {
        $out = [
            'id' => (int) $club['id'],
            'name' => (string) $club['name'],
            'emblem' => ['code' => (string) $club['emblem_code'], 'primary_color' => (string) $club['primary_color'], 'secondary_color' => (string) $club['secondary_color']],
            // Vlastní logo (jen schválené) a jestli majitel čeká na kontrolu nového
            'logo' => ClubLogos::url($club, true),
            'logo_pending' => ClubLogos::pending($club),
            'country' => $club['country_code'],
            'founded_at' => (string) $club['founded_at'],
            'visibility' => (string) ($club['profile_visibility'] ?? 'FRIENDS'),
            'manager' => ManagerLevel::forXp((int) $club['manager_xp']),
            'trophies' => (int) ($this->db->fetch('SELECT COUNT(*) c FROM fantasy_trophies WHERE club_id = ?', [(int) $club['id']])['c'] ?? 0),
            'cosmetics' => ManagerXp::selection($club),
            'season' => null,
        ];
        if ($clubSeason !== null && $season !== null) {
            $out['season'] = [
                'id' => (int) $season['id'], 'code' => (string) $season['code'], 'name' => (string) $season['name'], 'status' => (string) $season['status'],
                'joined_at' => (string) $clubSeason['joined_at'], 'joined_gameweek_id' => $clubSeason['joined_gameweek_id'] === null ? null : (int) $clubSeason['joined_gameweek_id'],
                'total_points' => (float) $clubSeason['total_points'], 'gameweeks_played' => (int) $clubSeason['gameweeks_played'],
                'global_rank' => $clubSeason['global_rank'] === null ? null : (int) $clubSeason['global_rank'],
                'finance' => $this->valuation($clubSeason),
            ];
        }

        return $out;
    }

    /** @return array{0: string, 1: string, 2: string, 3: string} */
    private function validated(array $input, int $level = 1, array $achievements = []): array
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', (string) ($input['name'] ?? '')));
        $len = mb_strlen($name);
        if ($len < self::NAME_MIN || $len > self::NAME_MAX) {
            throw FantasyException::invalid('INVALID_NAME', 'Název klubu musí mít ' . self::NAME_MIN . '–' . self::NAME_MAX . ' znaků.');
        }
        if (!preg_match("/^[\\p{L}\\p{N} .'&\\-]+$/u", $name)) {
            throw FantasyException::invalid('INVALID_NAME', 'Název klubu smí obsahovat písmena, číslice, mezery a znaky . \' & -');
        }
        $emblem = (string) ($input['emblem'] ?? '');
        if (!EmblemCatalog::isSelectable($emblem, $level, $achievements)) {
            throw FantasyException::invalid('INVALID_EMBLEM', 'Tento emblém není k dispozici.');
        }
        $colors = [];
        foreach (['primary_color' => '#FAFF00', 'secondary_color' => '#0B0B0F'] as $k => $default) {
            $c = strtoupper((string) ($input[$k] ?? $default));
            if (!preg_match('/^#[0-9A-F]{6}$/', $c)) {
                throw FantasyException::invalid('INVALID_COLOR', 'Barva ve formátu #RRGGBB.');
            }
            $colors[] = $c;
        }

        return [$name, $emblem, $colors[0], $colors[1]];
    }

    private function country(mixed $value): ?string
    {
        $c = strtoupper(trim((string) ($value ?? '')));

        return preg_match('/^[A-Z]{2,3}$/', $c) === 1 ? $c : null;
    }

    /** @return array<string, mixed>|null první kolo, jehož uzávěrka ještě neproběhla */
    private function nextJoinableGameweek(int $seasonId): ?array
    {
        return $this->db->fetch(
            "SELECT id, sequence FROM fantasy_gameweeks WHERE season_id = ? AND competition = 'MAIN'
             AND status IN ('DRAFT', 'UPCOMING', 'OPEN') AND (deadline_at IS NULL OR deadline_at > ?)
             ORDER BY sequence LIMIT 1",
            [$seasonId, Clock::nowSql()]
        );
    }

    /**
     * Karty: plný počet pro vstup před sezónou, nováčkům poměrně podle zbývajících kol hlavní soutěže
     * (zaokrouhleno nahoru, ať každá karta s počtem ≥ 1 zůstane aspoň jednou).
     */
    /** Nově zapnutá karta: kluby běžících sezón ji dostanou ve stejném poměru jako při vstupu. @return int počet klubů */
    public function grantMissingChips(): int
    {
        $rows = $this->db->fetchAll("SELECT cs.id, cs.season_id FROM fantasy_club_seasons cs JOIN fantasy_seasons s ON s.id = cs.season_id AND s.status IN ('UPCOMING', 'ACTIVE') WHERE cs.status = 'ACTIVE'");
        $next = [];
        foreach ($rows as $r) {
            $sid = (int) $r['season_id'];
            $next[$sid] ??= $this->nextJoinableGameweek($sid) ?? [];
            $this->grantChips((int) $r['id'], $sid, isset($next[$sid]['sequence']) ? (int) $next[$sid]['sequence'] : null);
        }

        return count($rows);
    }

    private function grantChips(int $clubSeasonId, int $seasonId, ?int $fromSequence): void
    {
        $total = (int) ($this->db->fetch("SELECT COUNT(*) c FROM fantasy_gameweeks WHERE season_id = ? AND competition = 'MAIN' AND status <> 'CANCELLED'", [$seasonId])['c'] ?? 0);
        $remaining = $fromSequence === null ? 0 : (int) ($this->db->fetch(
            "SELECT COUNT(*) c FROM fantasy_gameweeks WHERE season_id = ? AND competition = 'MAIN' AND status <> 'CANCELLED' AND sequence >= ?",
            [$seasonId, $fromSequence]
        )['c'] ?? 0);
        // Jen karty herního režimu sezóny
        $rules = (array) json_decode((string) ($this->db->fetch('SELECT rules_json FROM fantasy_seasons WHERE id = ?', [$seasonId])['rules_json'] ?? '{}'), true);
        foreach ($this->db->fetchAll("SELECT code, per_season FROM fantasy_chips WHERE is_active = 1 AND game_mode IN ('ANY', ?)", [$rules['game_mode'] ?? 'CLASSIC']) as $chip) {
            $per = (int) $chip['per_season'];
            $granted = $total === 0 ? $per : (int) ceil($per * $remaining / $total);
            $this->db->query('INSERT IGNORE INTO fantasy_club_chips (club_season_id, chip_code, granted) VALUES (?, ?, ?)', [$clubSeasonId, (string) $chip['code'], min($per, $granted)]);
        }
    }

    private function grantXp(int $clubId, int $amount, string $reason, string $idemKey): void
    {
        (new ManagerXp($this->db))->grant($clubId, $amount, $reason, $idemKey);
    }

    /** @return list<string> */
    private function achievementCodes(int $clubId): array
    {
        return array_map(static fn (array $r): string => (string) $r['achievement_code'], $this->db->fetchAll('SELECT achievement_code FROM fantasy_club_achievements WHERE club_id = ?', [$clubId]));
    }
}
