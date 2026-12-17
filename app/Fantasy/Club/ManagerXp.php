<?php

declare(strict_types=1);

namespace App\Fantasy\Club;

use App\Core\Database;

/**
 * Manager XP (fáze 9): idempotentní zápisy do fantasy_xp_transactions a přepočet úrovně.
 * XP nikdy nezvyšuje rozpočet ani nedává soutěžní výhodu – odemyká jen kosmetiku (tituly, rámečky, emblémy).
 */
final class ManagerXp
{
    /** Tituly a rámečky profilu odemčené úrovní (kosmetika). @var array<string, array{name: string, kind: string, level: int}> */
    public const COSMETICS = [
        'rookie' => ['name' => 'Rookie', 'kind' => 'title', 'level' => 1],
        'contender' => ['name' => 'Contender', 'kind' => 'title', 'level' => 2],
        'professional' => ['name' => 'Professional', 'kind' => 'title', 'level' => 3],
        'elite_manager' => ['name' => 'Elite Manager', 'kind' => 'title', 'level' => 4],
        'master' => ['name' => 'Master', 'kind' => 'title', 'level' => 5],
        'legend' => ['name' => 'Legend', 'kind' => 'title', 'level' => 6],
        'frame_bronze' => ['name' => 'Bronzový rámeček', 'kind' => 'frame', 'level' => 2],
        'frame_silver' => ['name' => 'Stříbrný rámeček', 'kind' => 'frame', 'level' => 3],
        'frame_gold' => ['name' => 'Zlatý rámeček', 'kind' => 'frame', 'level' => 4],
        'frame_diamond' => ['name' => 'Diamantový rámeček', 'kind' => 'frame', 'level' => 5],
        'frame_legend' => ['name' => 'Legendární rámeček', 'kind' => 'frame', 'level' => 6],
    ];

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Připíše XP (stejný klíč = jen jednou) a přepočítá úroveň. Záporná částka = storno (oprava výsledku).
     *
     * @return bool true, pokud se zápis nově provedl
     */
    public function grant(int $clubId, int $amount, string $reason, string $idemKey, ?string $refType = null, ?int $refId = null): bool
    {
        if ($amount === 0) {
            return false;
        }
        $n = $this->db->query(
            'INSERT IGNORE INTO fantasy_xp_transactions (club_id, amount, reason_code, reference_type, reference_id, idempotency_key) VALUES (?, ?, ?, ?, ?, ?)',
            [$clubId, $amount, mb_substr($reason, 0, 40), $refType, $refId, mb_substr($idemKey, 0, 96)]
        )->rowCount();
        if ($n > 0) {
            $this->recompute($clubId);
        }

        return $n > 0;
    }

    public function recompute(int $clubId): void
    {
        $xp = max(0, (int) ($this->db->fetch('SELECT COALESCE(SUM(amount), 0) x FROM fantasy_xp_transactions WHERE club_id = ?', [$clubId])['x'] ?? 0));
        $this->db->update('fantasy_clubs', ['manager_xp' => $xp, 'manager_level' => ManagerLevel::forXp($xp)['level']], 'id = :wid', ['wid' => $clubId]);
    }

    /** @return list<array{code: string, name: string, kind: string, level: int, unlocked: bool}> */
    public static function cosmetics(int $level): array
    {
        $out = [];
        foreach (self::COSMETICS as $code => $c) {
            $out[] = ['code' => $code] + $c + ['unlocked' => $level >= $c['level']];
        }

        return $out;
    }

    /**
     * Výběr titulu a rámečku profilu (null = žádný). Jen odemčené úrovní – server rozhoduje, klient jen nabízí.
     *
     * @param array{title?: mixed, frame?: mixed} $input
     */
    public function select(int $clubId, array $input): array
    {
        $club = $this->db->fetch('SELECT id, manager_level, title_code, frame_code FROM fantasy_clubs WHERE id = ?', [$clubId])
            ?? throw \App\Fantasy\Support\FantasyException::notFound('Klub neexistuje.');
        $set = [];
        foreach (['title' => 'title_code', 'frame' => 'frame_code'] as $kind => $col) {
            if (!array_key_exists($kind, $input)) {
                continue;
            }
            $code = $input[$kind] === null || $input[$kind] === '' ? null : (string) $input[$kind];
            if ($code !== null && !self::isUnlocked($code, $kind, (int) $club['manager_level'])) {
                throw \App\Fantasy\Support\FantasyException::invalid('COSMETIC_LOCKED', 'Tenhle ' . ($kind === 'title' ? 'titul' : 'rámeček') . ' ještě nemáš odemčený.');
            }
            $set[$col] = $code;
        }
        if ($set !== []) {
            $this->db->update('fantasy_clubs', $set, 'id = :wid', ['wid' => $clubId]);
        }

        return self::selection(array_merge($club, $set));
    }

    /** @return array{title: array<string, mixed>|null, frame: array<string, mixed>|null} */
    public static function selection(array $club): array
    {
        $pick = static fn (?string $c): ?array => $c === null || !isset(self::COSMETICS[$c]) ? null : ['code' => $c, 'name' => self::COSMETICS[$c]['name']];

        return ['title' => $pick($club['title_code'] ?? null), 'frame' => $pick($club['frame_code'] ?? null)];
    }

    public static function isUnlocked(string $code, string $kind, int $level): bool
    {
        $c = self::COSMETICS[$code] ?? null;

        return $c !== null && $c['kind'] === $kind && $level >= $c['level'];
    }
}
