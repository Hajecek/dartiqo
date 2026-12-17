<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

use App\Core\Database;
use App\Fantasy\Support\Audit;
use App\Fantasy\Support\Clock;
use App\Fantasy\Support\FantasyException;

/**
 * FantasySourceRegistry: jediné místo, které ví, jaké zdroje existují, v jakém pořadí se používají,
 * které domény smí OpenAI web search prohledávat a které weby sdílejí stejný datový feed.
 *
 * - Doména se zdroji přiřazuje podle hostu bez „www.“ (subdoména patří ke své doméně).
 * - Do ověření shodou se počítají jen aktivní zdroje s corroborates = 1, a to po feed skupinách:
 *   Flashscore + Livesport + Darts24 jsou jedna skupina, tedy jeden zdroj.
 * - Nic se nezapíná samo: licence a podmínky užití schvaluje administrátor.
 */
final class SourceRegistry
{
    public const DATA_TYPES = [
        'calendar' => 'Roční kalendář', 'venues' => 'Místa a formáty', 'schedule_changes' => 'Změny termínů', 'rankings' => 'Žebříčky',
        'tour_cards' => 'Tour Card', 'entry_lists' => 'Startovní listiny', 'withdrawals' => 'Odhlášení', 'draws' => 'Losování',
        'results' => 'Výsledky zápasů', 'major_results' => 'Výsledky Major', 'statistics' => 'Statistiky', 'nine_darters' => 'Nine-darters',
        'prize_money' => 'Prize money', 'history' => 'Historie', 'form' => 'Forma',
    ];

    /** Pole, která smí administrátor měnit. */
    private const EDITABLE = [
        'is_active' => 'bool', 'search_enabled' => 'bool', 'automation_allowed' => 'bool', 'corroborates' => 'bool',
        'priority' => 'int', 'trust_score' => 'int', 'domains' => 'domains', 'feed_group' => 'slug', 'tier' => 'tier',
        'license_status' => 'license', 'license_notes' => 'text', 'api_base_url' => 'url', 'name' => 'text',
    ];

    /** @var list<array<string, mixed>>|null */
    private ?array $rows = null;

    public function __construct(private readonly Database $db, private readonly ?Audit $audit = null)
    {
    }

    /** @return list<array<string, mixed>> zdroje podle úrovně a priority */
    public function all(): array
    {
        return $this->rows ??= $this->db->fetchAll("SELECT * FROM pro_data_sources ORDER BY FIELD(tier, 'PRIMARY', 'SECONDARY', 'INTERNAL'), priority, id");
    }

    public function reload(): void
    {
        $this->rows = null;
    }

    /** @return array<string, mixed>|null */
    public function byCode(string $code): ?array
    {
        foreach ($this->all() as $r) {
            if ($r['code'] === $code) {
                return $r;
            }
        }

        return null;
    }

    /**
     * Zdroj, ke kterému URL patří (nejdelší shoda domény).
     * Doména zapsaná s „www.“ (www.pdc.tv) platí jen pro www.pdc.tv a pdc.tv – žádné další subdomény:
     * web search vrací i neexistující hosty jako tv.pdc.tv nebo omg.pdc.tv. Doména bez „www.“ zahrnuje subdomény.
     *
     * @return array<string, mixed>|null
     */
    public function forUrl(string $url): ?array
    {
        $host = strtolower((string) parse_url(trim($url), PHP_URL_HOST));
        if ($host === '') {
            return null;
        }
        $bare = (string) preg_replace('/^www\./', '', $host);
        $best = null;
        $bestLen = 0;
        foreach ($this->all() as $r) {
            foreach (self::domainList((string) ($r['domains'] ?? ''), false) as $d) {
                $exact = str_starts_with($d, 'www.');
                $root = $exact ? substr($d, 4) : $d;
                $hit = $exact ? ($host === $d || $host === $root) : ($bare === $root || str_ends_with($host, '.' . $root));
                if ($hit && strlen($root) > $bestLen) {
                    $best = $r;
                    $bestLen = strlen($d);
                }
            }
        }

        return $best;
    }

    /** URL smí být citace: patří aktivnímu zdroji povolenému pro web search. */
    public function isSearchAllowedUrl(string $url): bool
    {
        $r = $this->forUrl($url);

        return $r !== null && (int) $r['is_active'] === 1 && (int) $r['search_enabled'] === 1;
    }

    /** Feed skupina URL pro ověření shodou, nebo null, když se zdroj do shody nepočítá. */
    public function feedGroupForUrl(string $url): ?string
    {
        $r = $this->forUrl($url);
        if ($r === null || (int) $r['is_active'] !== 1 || (int) $r['corroborates'] !== 1) {
            return null;
        }

        return (string) ($r['feed_group'] ?: $r['code']);
    }

    /**
     * Domény pro filtr OpenAI web search.
     *
     * @param list<string>|null $codes jen tyto zdroje (v pořadí priority), null = všechny povolené
     * @param string|null $tier PRIMARY / SECONDARY
     * @return list<string>
     */
    public function searchDomains(?array $codes = null, ?string $tier = null): array
    {
        $out = [];
        foreach ($this->all() as $r) {
            if ((int) $r['is_active'] !== 1 || (int) $r['search_enabled'] !== 1 || $r['tier'] === 'INTERNAL') {
                continue;
            }
            if ($codes !== null && !in_array($r['code'], $codes, true)) {
                continue;
            }
            if ($tier !== null && $r['tier'] !== $tier) {
                continue;
            }
            foreach (self::domainList((string) $r['domains'], false) as $d) {
                $out[$d] = true;
            }
        }

        return array_slice(array_keys($out), 0, 100);
    }

    /**
     * Zdroje pro typ údaje v pořadí priority, rozdělené na primární a sekundární vrstvu
     * (vrstvy vycházejí z matice; jen aktivní a povolené pro web search).
     *
     * @return array{primary: list<string>, secondary: list<string>}
     */
    public function plan(string $dataType): array
    {
        $rows = $this->db->fetchAll('SELECT source_code, rank_order FROM fantasy_source_priorities WHERE data_type = ? ORDER BY rank_order, source_code', [$dataType]);
        $primary = [];
        $secondary = [];
        foreach ($rows as $p) {
            $s = $this->byCode((string) $p['source_code']);
            if ($s === null || (int) $s['is_active'] !== 1 || (int) $s['search_enabled'] !== 1) {
                continue;
            }
            if ($s['tier'] === 'PRIMARY') {
                $primary[] = (string) $s['code'];
            } else {
                $secondary[] = (string) $s['code'];
            }
        }
        // Sekundární vrstva smí doplnit i povolené zdroje mimo matici (např. nově přidaný web), ale až za maticí
        foreach ($this->all() as $s) {
            if ($s['tier'] === 'SECONDARY' && (int) $s['is_active'] === 1 && (int) $s['search_enabled'] === 1
                && !in_array($s['code'], $secondary, true) && str_contains(',' . (string) $s['provides'] . ',', ',' . $dataType . ',')) {
                $secondary[] = (string) $s['code'];
            }
        }

        return ['primary' => $primary, 'secondary' => $secondary];
    }

    /** Citace uložené u importu (JSON) – pro vyhodnocení, které zdroje z rozsahu odpověď skutečně použila. */
    public function importCitations(int $importId): ?string
    {
        $row = $this->db->fetch('SELECT citations_json FROM pro_data_imports WHERE id = ?', [$importId]);

        return $row === null ? null : $row['citations_json'];
    }

    /** Zapíše úspěch / chybu zdroje (stav dostupnosti a úspěšnost v administraci). */
    public function recordResult(string $code, bool $ok, ?string $error = null): void
    {
        $now = Clock::now()->format('Y-m-d H:i:s');
        if ($ok) {
            $this->db->query("UPDATE pro_data_sources SET last_success_at = ?, success_count = success_count + 1, availability = 'OK' WHERE code = ?", [$now, $code]);
        } else {
            $this->db->query(
                "UPDATE pro_data_sources SET last_failure_at = ?, failure_count = failure_count + 1, last_error = ?,
                    availability = IF(last_success_at IS NOT NULL AND last_success_at > DATE_SUB(?, INTERVAL 1 DAY), 'DEGRADED', 'DOWN') WHERE code = ?",
                [$now, $error === null ? null : mb_substr($error, 0, 500), $now, $code]
            );
        }
        $this->rows = null;
    }

    /**
     * Zdroje, které nejsou „v klidu“: DOWN (bez úspěchu poslední den) a poslední neúspěch je mladší než $hours.
     * Ušetří placená hledání na webech, které vyhledávač neindexuje (např. JS aplikace PDC).
     *
     * @param list<string> $codes
     * @return list<string>
     */
    public function awake(array $codes, int $hours): array
    {
        if ($hours <= 0) {
            return $codes;
        }
        $limit = Clock::now()->modify('-' . $hours . ' hours')->format('Y-m-d H:i:s');

        return array_values(array_filter($codes, function (string $c) use ($limit): bool {
            $s = $this->byCode($c);

            return $s === null || $s['availability'] !== 'DOWN' || $s['last_failure_at'] === null || (string) $s['last_failure_at'] < $limit;
        }));
    }

    /** @param array<string, string> $fields */
    public function update(string $code, array $fields, ?int $userId): void
    {
        $before = $this->byCode($code) ?? throw FantasyException::notFound('Zdroj ' . $code . ' neexistuje.');
        $set = [];
        foreach ($fields as $k => $v) {
            if (!isset(self::EDITABLE[$k])) {
                throw FantasyException::invalid('FIELD_NOT_EDITABLE', 'Pole ' . $k . ' nejde upravit.');
            }
            $set[$k] = self::clean(self::EDITABLE[$k], $k, (string) $v);
        }
        if ($set === []) {
            return;
        }
        if ($before['tier'] === 'INTERNAL' && (isset($set['search_enabled']) || isset($set['domains']))) {
            throw FantasyException::invalid('INTERNAL_SOURCE', 'Interní zdroj nemá domény pro web search.');
        }
        $this->db->update('pro_data_sources', $set, 'code = :wcode', ['wcode' => $code]);
        $this->audit?->record('ADMIN', $userId, 'source.update', 'source', (int) $before['id'], array_intersect_key($before, $set), $set);
        $this->rows = null;
    }

    /** Nový sekundární zdroj. Začíná vypnutý pro web search, dokud ho admin po kontrole podmínek nezapne. */
    public function add(string $code, string $name, string $domains, ?string $feedGroup, ?int $userId): int
    {
        if (preg_match('/^[a-z0-9_]{2,48}$/', $code) !== 1) {
            throw FantasyException::invalid('INVALID_CODE', 'Kód zdroje: 2–48 znaků a-z, 0-9, _.');
        }
        if ($this->byCode($code) !== null) {
            throw FantasyException::conflict('SOURCE_EXISTS', 'Zdroj ' . $code . ' už existuje.');
        }
        $domains = self::clean('domains', 'domains', $domains);
        $id = $this->db->insert('pro_data_sources', [
            'code' => $code, 'name' => self::clean('text', 'name', $name), 'base_url' => 'https://' . explode(',', $domains)[0],
            'domains' => $domains, 'feed_group' => $feedGroup !== null && $feedGroup !== '' ? self::clean('slug', 'feed_group', $feedGroup) : $code,
            'kind' => 'STATS', 'tier' => 'SECONDARY', 'priority' => 100, 'trust_score' => 50, 'license_status' => 'UNKNOWN',
            'automation_allowed' => 0, 'search_enabled' => 0, 'corroborates' => 0,
        ]);
        $this->audit?->record('ADMIN', $userId, 'source.add', 'source', $id, null, ['code' => $code, 'domains' => $domains]);
        $this->rows = null;

        return $id;
    }

    /** Pořadí zdroje pro typ údaje v matici priorit (rank 0 = odebrat). */
    public function setPriority(string $dataType, string $code, int $rank, ?int $userId): void
    {
        if (!isset(self::DATA_TYPES[$dataType])) {
            throw FantasyException::invalid('INVALID_DATA_TYPE', 'Neznámý typ údaje.');
        }
        if ($this->byCode($code) === null) {
            throw FantasyException::notFound('Zdroj ' . $code . ' neexistuje.');
        }
        if ($rank <= 0) {
            $this->db->query('DELETE FROM fantasy_source_priorities WHERE data_type = ? AND source_code = ?', [$dataType, $code]);
        } else {
            $this->db->query(
                'INSERT INTO fantasy_source_priorities (data_type, source_code, rank_order) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE rank_order = VALUES(rank_order)',
                [$dataType, $code, min(50, $rank)]
            );
        }
        $this->audit?->record('ADMIN', $userId, 'source.priority', 'source', null, null, ['data_type' => $dataType, 'code' => $code, 'rank' => $rank]);
    }

    /** @return array<string, list<array{code: string, rank: int}>> */
    public function matrix(): array
    {
        $out = [];
        foreach ($this->db->fetchAll('SELECT data_type, source_code, rank_order FROM fantasy_source_priorities ORDER BY data_type, rank_order, source_code') as $r) {
            $out[(string) $r['data_type']][] = ['code' => (string) $r['source_code'], 'rank' => (int) $r['rank_order']];
        }

        return $out;
    }

    public static function host(string $url): string
    {
        $host = strtolower((string) parse_url(trim($url), PHP_URL_HOST));

        return (string) preg_replace('/^www\./', '', $host);
    }

    /** @return list<string> */
    private static function domainList(string $csv, bool $stripWww = true): array
    {
        $out = [];
        foreach (explode(',', strtolower($csv)) as $d) {
            $d = trim($d);
            if ($d === '') {
                continue;
            }
            $out[] = $stripWww ? (string) preg_replace('/^www\./', '', $d) : $d;
        }

        return $out;
    }

    private static function clean(string $type, string $field, string $v): string|int
    {
        $v = trim($v);

        return match ($type) {
            'bool' => in_array($v, ['1', 'true', 'on'], true) ? 1 : 0,
            'int' => max(0, min(255, (int) $v)),
            'tier' => in_array($v, ['PRIMARY', 'SECONDARY'], true) ? $v : throw FantasyException::invalid('INVALID_TIER', 'Úroveň: PRIMARY nebo SECONDARY.'),
            'license' => in_array($v, ['UNKNOWN', 'ALLOWED', 'RESTRICTED', 'FORBIDDEN'], true) ? $v : throw FantasyException::invalid('INVALID_LICENSE', 'Neplatný stav licence.'),
            'slug' => preg_match('/^[a-z0-9_]{2,48}$/', $v) === 1 ? $v : throw FantasyException::invalid('INVALID_FEED_GROUP', 'Feed skupina: 2–48 znaků a-z, 0-9, _.'),
            'url' => $v === '' ? '' : (preg_match('#^https://[a-z0-9.-]+(/[^\s]*)?$#i', $v) === 1 ? mb_substr($v, 0, 255) : throw FantasyException::invalid('INVALID_URL', 'API adresa musí začínat https://.')),
            'domains' => self::cleanDomains($v),
            default => mb_substr(strip_tags($v), 0, $field === 'license_notes' ? 500 : 160),
        };
    }

    private static function cleanDomains(string $v): string
    {
        $out = [];
        foreach (explode(',', strtolower($v)) as $d) {
            $d = trim((string) preg_replace('#^https?://#', '', trim($d)), '/ ');
            if ($d === '') {
                continue;
            }
            // Jen hostname: žádné schéma, cesta ani zástupné znaky (OpenAI filtr bere domény, subdomény zahrne sám)
            if (preg_match('/^(?=.{3,190}$)([a-z0-9-]+\.)+[a-z]{2,}$/', $d) !== 1) {
                throw FantasyException::invalid('INVALID_DOMAIN', 'Neplatná doména: ' . $d);
            }
            $out[$d] = true;
        }
        if ($out === []) {
            throw FantasyException::invalid('INVALID_DOMAIN', 'Zadej aspoň jednu doménu.');
        }

        return mb_substr(implode(',', array_keys($out)), 0, 500);
    }
}
