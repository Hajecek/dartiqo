<?php

declare(strict_types=1);

namespace App\Tournaments\Radar\Providers;

use App\Tournaments\Radar\DiscoveryResult;
use App\Tournaments\Radar\HtmlText;
use App\Tournaments\Radar\ProviderUnavailable;
use App\Tournaments\Support\SafeHttp;

/**
 * Turnaje.org – veřejný přehled „Turnaje ŽIVĚ“ UŠO (Unie šipkových organizací): turnaje soft šipek v ČR a SR.
 *
 * Čte se jen přehled, stránku po stránce, s obdobím od dneška na N dní dopředu (dateF/dateT se nastaví
 * při každém běhu). Detaily turnajů robots.txt zakazuje, proto se nestahují; odkaz na detail se jen uloží
 * jako zdroj pro uživatele. Bez AI. Jméno rozhodčího a počty přihlášených hráčů se neukládají.
 */
final class TurnajeOrgProvider implements ListingProvider
{
    public const BASE = 'https://turnaje.org/turnaje-zive';
    /** Hlavní zdroj v katalogu; ostatní adresy turnaje.org se jako samostatné zdroje nepřidávají. */
    public const SOURCE_URL = 'https://turnaje.org/';

    /** Kraje z turnaje.org → názvy krajů v Dartiqo (Regions). Neznámé nebo nejednoznačné → null. */
    private const REGIONS = [
        'Hlavní město Praha' => 'Hlavní město Praha', 'Středočeský kraj' => 'Středočeský kraj', 'Jihočeský kraj' => 'Jihočeský kraj',
        'Plzeňský kraj' => 'Plzeňský kraj', 'Karlovarský kraj' => 'Karlovarský kraj', 'Ústecký kraj' => 'Ústecký kraj',
        'Liberecký kraj' => 'Liberecký kraj', 'Královéhradecký kraj' => 'Královéhradecký kraj', 'Královéhradecký kraj jih' => 'Královéhradecký kraj',
        'Pardubický kraj' => 'Pardubický kraj', 'Vysočina' => 'Kraj Vysočina', 'Kraj Vysočina' => 'Kraj Vysočina',
        'Jihomoravský kraj' => 'Jihomoravský kraj', 'Olomoucký kraj' => 'Olomoucký kraj', 'Zlínský kraj' => 'Zlínský kraj',
        'Moravskoslezský kraj' => 'Moravskoslezský kraj',
    ];

    /** Zkratky systému turnaje v přehledu. */
    private const FORMATS = [
        'DKO' => 'Double K.O.', 'SKO' => 'Single K.O.', 'SVYPO' => 'Švýcarský systém + play-off', 'SVY' => 'Švýcarský systém',
        'TABPO' => 'Skupiny + play-off', 'TAB' => 'Skupiny',
    ];

    public function __construct(private readonly int $daysAhead = 60, private readonly int $maxPages = 80, private readonly int $pauseMs = 700)
    {
    }

    public function key(): string
    {
        return 'turnaje_org';
    }

    public function label(): string
    {
        return 'Turnaje.org (UŠO)';
    }

    public function description(): string
    {
        return 'Všechny turnaje UŠO v ČR a SR z přehledu Turnaje ŽIVĚ; období od dneška na N dní dopředu, bez AI.';
    }

    public function paid(): bool
    {
        return false;
    }

    public function unavailableReason(): ?string
    {
        return null;
    }

    public static function sourceUrl(): string
    {
        return self::SOURCE_URL;
    }

    public static function handles(?string $url): bool
    {
        return $url !== null && preg_match('#^https?://(www\.)?turnaje\.org(/|$|\?)#i', $url) === 1;
    }

    /** Přehled s obdobím a stránkou (stránky se číslují od nuly). */
    public static function listUrl(string $from, string $to, int $page = 0): string
    {
        return self::BASE . '?' . http_build_query(['page' => $page, 'dateF' => $from, 'dateT' => $to, 'tname' => '', 'stateF' => 0, 'regionF' => -1, 'name' => '']);
    }

    /** @return array{0: string, 1: string} období od dneška (Praha) na N dní */
    public function window(?\DateTimeImmutable $now = null): array
    {
        $today = ($now ?? new \DateTimeImmutable('now'))->setTimezone(new \DateTimeZone('Europe/Prague'));

        return [$today->format('Y-m-d'), $today->modify('+' . max(1, $this->daysAhead) . ' days')->format('Y-m-d')];
    }

    public function scan(array $source, ?int $jobId = null): DiscoveryResult
    {
        [$from, $to] = $this->window();
        if (!SafeHttp::robotsAllows(self::listUrl($from, $to))) {
            throw new ProviderUnavailable('robots.txt zakazuje automatické čtení této stránky.', false);
        }
        $trust = (int) $source['trust'] + 5;
        $result = new DiscoveryResult();
        $seen = [];
        $digest = $from . '|' . $to;
        $complete = false;
        for ($page = 0; $page < $this->maxPages; $page++) {
            if ($page > 0 && $this->pauseMs > 0) {
                usleep($this->pauseMs * 1000);
            }
            try {
                $body = $this->page(self::listUrl($from, $to, $page));
            } catch (ProviderUnavailable $e) {
                if ($page === 0) {
                    throw $e;
                }
                // Výpadek uprostřed: co se načetlo, platí; zbytek příště.
                $result->note = 'Načteno ' . $page . ' stránek, další nedostupná: ' . $e->getMessage();
                break;
            }
            $new = 0;
            foreach (self::parse($body) as $row) {
                if (isset($seen[$row['id']])) {
                    continue;
                }
                $seen[$row['id']] = true;
                $new++;
                $digest .= '|' . implode('~', $row);
                self::add($result, $row, $trust);
            }
            if ($new === 0 || !self::hasPage($body, $page + 1)) {
                $complete = true;
                break;
            }
        }
        if ($complete) {
            $hash = hash('sha256', $digest);
            $result->note = 'hash:' . $hash . ' · ' . count($seen) . ' turnajů ' . $from . ' – ' . $to;
            if (($source['content_hash'] ?? null) === $hash) {
                $result->candidates = [];
                $result->unchanged = true;
            }
        }

        return $result;
    }

    /** Ověření zdroje: první stránka přehledu jde načíst a obsahuje turnaje. Vrací počet řádků. */
    public function probe(): int
    {
        [$from, $to] = $this->window();
        if (!SafeHttp::robotsAllows(self::listUrl($from, $to))) {
            throw new ProviderUnavailable('robots.txt zakazuje automatické čtení této stránky.', false);
        }

        return count(self::parse($this->page(self::listUrl($from, $to))));
    }

    private function page(string $url): string
    {
        try {
            $res = SafeHttp::get($url, ['timeout' => 20]);
        } catch (\InvalidArgumentException $e) {
            throw new ProviderUnavailable($e->getMessage(), false);
        } catch (\Throwable $e) {
            throw new ProviderUnavailable('Turnaje.org nedostupné: ' . $e->getMessage());
        }
        if ($res['status'] !== 200) {
            throw new ProviderUnavailable('HTTP ' . $res['status'], $res['status'] >= 500 || $res['status'] === 429);
        }

        return $res['body'];
    }

    private static function hasPage(string $html, int $page): bool
    {
        return preg_match('/[?&;]page=' . $page . '(&|&amp;|")/', $html) === 1;
    }

    /**
     * Řádky tabulky přehledu.
     *
     * @return list<array{id: string, head: string, state: string, place: string}>
     */
    public static function parse(string $html): array
    {
        $re = '#<tr[^>]*>\s*<td[^>]*>\s*<a[^>]*href="(?:https?://(?:www\.)?turnaje\.org)?/turnaje-zive/(\d+)"[^>]*>(.*?)</a>\s*</td>\s*<td[^>]*>(.*?)</td>\s*<td[^>]*>(.*?)</td>#is';
        if (preg_match_all($re, $html, $m, PREG_SET_ORDER) < 1) {
            return [];
        }
        $clean = static fn (string $s): string => trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $rows = [];
        foreach ($m as $r) {
            $rows[] = ['id' => $r[1], 'head' => $clean($r[2]), 'state' => $clean($r[3]), 'place' => $clean($r[4])];
        }

        return $rows;
    }

    /** @param array{id: string, head: string, state: string, place: string} $row */
    public static function facts(array $row): ?array
    {
        if (preg_match('/^(\d{1,2})\.\s?(\d{1,2})\.\s?(\d{4})\s*(?:\(([^)]*)\))?\s*-?\s*(.*)$/u', $row['head'], $h) !== 1) {
            return null;
        }
        $title = trim($h[5], " -\t");
        if ($title === '' || !checkdate((int) $h[2], (int) $h[1], (int) $h[3])) {
            return null;
        }
        $state = mb_strtolower($row['state']);
        if (str_contains($state, 'odehr')) {
            return null;
        }
        $parts = array_values(array_filter(array_map('trim', explode(' - ', $row['place'])), static fn (string $s): bool => $s !== ''));
        $regionRaw = $parts[0] ?? '';
        if (str_starts_with($regionRaw, 'Pracovní prostředí')) {
            return null; // testovací turnaje systému
        }
        $sk = $regionRaw === 'Slovensko';
        $city = count($parts) >= 2 ? $parts[count($parts) - 1] : null;
        $venue = count($parts) >= 3 ? implode(' - ', array_slice($parts, 1, -1)) : null;
        $code = strtoupper(trim($h[4] ?? ''));
        $url = self::BASE . '/' . $row['id'];

        return [
            'title' => $title,
            'description' => null,
            // UŠO je svaz soft (elektronických) šipek; výslovná zmínka v názvu má přednost.
            'dart_type' => ($t = HtmlText::dartType($title)) === 'UNKNOWN' ? 'SOFT' : $t,
            'category' => self::category($title),
            'game_format' => $code !== '' ? self::format($code) : null,
            'start_date' => sprintf('%04d-%02d-%02d', (int) $h[3], (int) $h[2], (int) $h[1]),
            'end_date' => null,
            'start_time' => null, // přehled plánovaný začátek neuvádí → „Čas bude upřesněn“
            'country_code' => $sk ? 'SK' : 'CZ',
            'region' => self::REGIONS[$regionRaw] ?? null,
            'city' => $city,
            'venue_name' => $venue,
            'availability' => 'unknown',
            'event_status' => 'scheduled',
            'source_url' => $url,
            'confidence' => null,
        ];
    }

    /** @param array{id: string, head: string, state: string, place: string} $row */
    private static function add(DiscoveryResult $result, array $row, int $trust): void
    {
        $facts = self::facts($row);
        if ($facts !== null) {
            $result->add($facts, $facts['source_url'], 'calendar', $trust, 'turnaje_org:' . $row['id']);
        }
    }

    private static function category(string $title): ?string
    {
        $t = mb_strtolower($title);

        return match (true) {
            (bool) preg_match('/dvojic|páry|pary|\bpáry\b|dvojice/u', $t) => 'doubles',
            (bool) preg_match('/žen|zen[ay]\b|ladies/u', $t) => 'women',
            (bool) preg_match('/junior|mládež|mladez|žáci|zaci/u', $t) => 'youth',
            (bool) preg_match('/\bliga\b|\bligy\b|\blize\b/u', $t) => 'league_event',
            (bool) preg_match('/pohár|pohar|\bcup\b/u', $t) => 'cup',
            (bool) preg_match('/\bopen\b/u', $t) => 'open',
            default => null,
        };
    }

    private static function format(string $code): string
    {
        foreach (self::FORMATS as $prefix => $name) {
            if (str_starts_with($code, $prefix)) {
                return $name . ' (' . $code . ')';
            }
        }

        return $code;
    }
}
