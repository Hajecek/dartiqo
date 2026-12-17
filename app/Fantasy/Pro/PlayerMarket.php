<?php

declare(strict_types=1);

namespace App\Fantasy\Pro;

use App\Core\Database;
use App\Fantasy\Support\FantasyException;
use App\Fantasy\Support\Money;

/**
 * Čtení hráčů pro trh a Scout (jen data ze serveru; klient o ceně ani kategorii nerozhoduje).
 * Fáze 1: aktuální kategorie, cena, žebříček. Forma, body, ownership a dostupnost přibydou s Gameweek Engine.
 */
final class PlayerMarket
{
    public const SORTS = ['price_desc' => 'pp.price DESC, p.last_name', 'price_asc' => 'pp.price ASC, p.last_name', 'rank' => 'rank_position IS NULL, rank_position, p.last_name', 'name' => 'p.last_name, p.first_name'];

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @param array<string, mixed> $f category, q, min_price, max_price, sort, page, per_page
     * @return array{items: list<array<string, mixed>>, page: int, per_page: int, total: int}
     */
    public function search(int $seasonId, array $f): array
    {
        $where = ['pp.season_id = ?', "p.status = 'ACTIVE'"];
        $params = [$seasonId];
        if (($f['category'] ?? '') !== '') {
            $where[] = 'pp.category_code = ?';
            $params[] = strtoupper((string) $f['category']);
        }
        if (($f['q'] ?? '') !== '') {
            $where[] = '(p.display_name LIKE ? OR p.slug LIKE ?)';
            $like = '%' . addcslashes(mb_substr((string) $f['q'], 0, 60), '%_\\') . '%';
            $params[] = $like;
            $params[] = $like;
        }
        foreach (['min_price' => '>=', 'max_price' => '<='] as $k => $op) {
            if (isset($f[$k]) && $f[$k] !== '' && is_numeric($f[$k])) {
                $where[] = 'pp.price ' . $op . ' ?';
                $params[] = (int) $f[$k];
            }
        }
        $sort = self::SORTS[(string) ($f['sort'] ?? 'price_desc')] ?? self::SORTS['price_desc'];
        $perPage = max(1, min(100, (int) ($f['per_page'] ?? 25)));
        $page = max(1, (int) ($f['page'] ?? 1));
        $from = 'FROM fantasy_player_prices pp JOIN pro_players p ON p.id = pp.player_id
            LEFT JOIN fantasy_player_category_history ch ON ch.season_id = pp.season_id AND ch.player_id = pp.player_id AND ch.effective_to IS NULL
            WHERE ' . implode(' AND ', $where);
        $total = (int) ($this->db->fetch('SELECT COUNT(*) c ' . $from, $params)['c'] ?? 0);
        $rows = $this->db->fetchAll(
            'SELECT p.id, p.slug, p.display_name, p.first_name, p.last_name, p.country_code, p.photo_url, p.photo_credit,
                    pp.price, pp.category_code, ch.ranking_position rank_position, ch.ranking_as_of
             ' . $from . ' ORDER BY ' . $sort . ' LIMIT ? OFFSET ?',
            array_merge($params, [$perPage, ($page - 1) * $perPage])
        );

        return ['items' => array_map([$this, 'card'], $rows), 'page' => $page, 'per_page' => $perPage, 'total' => $total];
    }

    /** @return array<string, mixed> */
    public function detail(int $seasonId, int $playerId): array
    {
        $row = $this->db->fetch(
            'SELECT p.id, p.slug, p.display_name, p.first_name, p.last_name, p.country_code, p.photo_url, p.photo_credit,
                    pp.price, pp.category_code, ch.ranking_position rank_position, ch.ranking_as_of
             FROM fantasy_player_prices pp JOIN pro_players p ON p.id = pp.player_id
             LEFT JOIN fantasy_player_category_history ch ON ch.season_id = pp.season_id AND ch.player_id = pp.player_id AND ch.effective_to IS NULL
             WHERE pp.season_id = ? AND p.id = ?',
            [$seasonId, $playerId]
        ) ?? throw FantasyException::notFound('Hráč není v této sezóně na trhu.');
        $card = $this->card($row);
        $card['rankings'] = $this->db->fetchAll(
            "SELECT as_of, position FROM pro_player_rankings WHERE player_id = ? AND ranking_system = 'pdc_order_of_merit' ORDER BY as_of DESC LIMIT 12",
            [$playerId]
        );
        $card['price_history'] = $this->priceHistory($seasonId, $playerId);

        return $card;
    }

    /** @return list<array<string, mixed>> */
    public function priceHistory(int $seasonId, int $playerId): array
    {
        return array_map(static fn (array $r): array => [
            'price' => Money::payload((int) $r['new_price']), 'change' => Money::payload((int) $r['change_amount']),
            'kind' => (string) $r['kind'], 'reason' => $r['reason'], 'gameweek_id' => $r['gameweek_id'] === null ? null : (int) $r['gameweek_id'], 'at' => (string) $r['created_at'],
        ], $this->db->fetchAll('SELECT new_price, change_amount, kind, reason, gameweek_id, created_at FROM fantasy_player_price_history WHERE season_id = ? AND player_id = ? ORDER BY id', [$seasonId, $playerId]));
    }

    /** @param array<string, mixed> $r @return array<string, mixed> */
    private function card(array $r): array
    {
        return [
            'id' => (int) $r['id'], 'slug' => (string) $r['slug'], 'name' => (string) $r['display_name'],
            'country' => $r['country_code'], 'photo' => $r['photo_url'] === null ? null : ['url' => $r['photo_url'], 'credit' => $r['photo_credit']],
            'category' => (string) $r['category_code'], 'price' => Money::payload((int) $r['price']),
            'world_rank' => $r['rank_position'] === null ? null : (int) $r['rank_position'], 'ranking_as_of' => $r['ranking_as_of'],
        ];
    }
}
