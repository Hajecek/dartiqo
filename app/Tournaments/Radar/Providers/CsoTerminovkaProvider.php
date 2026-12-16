<?php

declare(strict_types=1);

namespace App\Tournaments\Radar\Providers;

use App\Tournaments\Radar\DiscoveryResult;
use App\Tournaments\Radar\ProviderUnavailable;
use App\Tournaments\Support\SafeHttp;
use App\Tournaments\Support\Text;

/**
 * Termínovka ČŠO (Česká šipková organizace): oficiální kalendář steel turnajů v ČR – Český pohár,
 * mistrovství, Regionaly a Openy. Čte se přehled řazený podle data od dneška, stránku po stránce,
 * s prodlevou podle Crawl-delay v robots.txt (10 s). Bez AI.
 */
final class CsoTerminovkaProvider implements ListingProvider
{
    public const SOURCE_URL = 'https://www.czechdarts.org/terminovka/aktualni';

    public function __construct(private readonly int $maxPages = 12, private readonly int $pauseMs = 10_000)
    {
    }

    public function key(): string
    {
        return 'cso_terminovka';
    }

    public function label(): string
    {
        return 'Termínovka ČŠO (steel)';
    }

    public function description(): string
    {
        return 'Oficiální kalendář steel turnajů ČŠO: Český pohár, mistrovství, Regionaly a Openy; bez AI.';
    }

    public function paid(): bool
    {
        return false;
    }

    public function unavailableReason(): ?string
    {
        return null;
    }

    public static function handles(?string $url): bool
    {
        return $url !== null && preg_match('#^https?://(www\.)?czechdarts\.org/terminovka(/|$|\?)#i', $url) === 1;
    }

    public static function sourceUrl(): string
    {
        return self::SOURCE_URL;
    }

    public static function listUrl(int $page = 0): string
    {
        return self::SOURCE_URL . '?' . http_build_query(['order' => 'field_termin', 'sort' => 'asc', 'page' => $page]);
    }

    public function probe(): int
    {
        return count(self::parse($this->page(self::listUrl())));
    }

    public function scan(array $source, ?int $jobId = null): DiscoveryResult
    {
        $trust = (int) $source['trust'] + 5;
        $result = new DiscoveryResult();
        $seen = [];
        $digest = '';
        $complete = false;
        for ($page = 0; $page < $this->maxPages; $page++) {
            if ($page > 0 && $this->pauseMs > 0) {
                usleep($this->pauseMs * 1000);
            }
            try {
                $body = $this->page(self::listUrl($page));
            } catch (ProviderUnavailable $e) {
                if ($page === 0) {
                    throw $e;
                }
                $result->note = 'Načteno ' . $page . ' stránek, další nedostupná: ' . $e->getMessage();
                break;
            }
            $new = 0;
            foreach (self::parse($body) as $row) {
                $key = self::externalId($row);
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $new++;
                $digest .= '|' . implode('~', $row);
                $facts = self::facts($row);
                if ($facts !== null) {
                    $result->add($facts, $facts['source_url'], 'calendar', $trust, $key);
                }
            }
            if ($new === 0 || preg_match('/[?&;]page=' . ($page + 1) . '\b/', $body) !== 1) {
                $complete = true;
                break;
            }
        }
        if ($complete) {
            $hash = hash('sha256', $digest);
            $result->note = 'hash:' . $hash . ' · ' . count($seen) . ' akcí';
            if (($source['content_hash'] ?? null) === $hash) {
                $result->candidates = [];
                $result->unchanged = true;
            }
        }

        return $result;
    }

    private function page(string $url): string
    {
        if (!SafeHttp::robotsAllows($url)) {
            throw new ProviderUnavailable('robots.txt zakazuje automatické čtení této stránky.', false);
        }
        try {
            $res = SafeHttp::get($url, ['timeout' => 20]);
        } catch (\InvalidArgumentException $e) {
            throw new ProviderUnavailable($e->getMessage(), false);
        } catch (\Throwable $e) {
            throw new ProviderUnavailable('Termínovka ČŠO nedostupná: ' . $e->getMessage());
        }
        if ($res['status'] !== 200) {
            throw new ProviderUnavailable('HTTP ' . $res['status'], $res['status'] >= 500 || $res['status'] === 429);
        }

        return $res['body'];
    }

    /**
     * Řádky tabulky: datum (ISO z atributu content), akce, místo, kategorie.
     *
     * @return list<array{date: string, title: string, place: string, level: string}>
     */
    public static function parse(string $html): array
    {
        $re = '#<td[^>]*field-termin[^>]*>.*?content="(\d{4}-\d{2}-\d{2})T.*?</td>\s*<td[^>]*field-akce[^>]*>(.*?)</td>\s*<td[^>]*field-misto[^>]*>(.*?)</td>\s*<td[^>]*field-kategorie[^>]*>(.*?)</td>#is';
        if (preg_match_all($re, $html, $m, PREG_SET_ORDER) < 1) {
            return [];
        }
        $clean = static fn (string $s): string => trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $rows = [];
        foreach ($m as $r) {
            $rows[] = ['date' => $r[1], 'title' => $clean($r[2]), 'place' => $clean($r[3]), 'level' => $clean($r[4])];
        }

        return $rows;
    }

    /** @param array{date: string, title: string, place: string, level: string} $row */
    public static function externalId(array $row): string
    {
        return 'cso:' . $row['date'] . ':' . mb_substr(str_replace(' ', '-', Text::key($row['title'] . ' ' . $row['place'])), 0, 150);
    }

    /** @param array{date: string, title: string, place: string, level: string} $row */
    public static function facts(array $row): ?array
    {
        [$y, $mo, $d] = array_map('intval', explode('-', $row['date']));
        if ($row['title'] === '' || !checkdate($mo, $d, $y)) {
            return null;
        }
        // Termínovka často uvádí jen „Open“ nebo „Regional“ a místo zvlášť: název = akce + místo z téhož řádku.
        $title = $row['title'];
        if ($row['place'] !== '' && (mb_strlen($title) < 12 || Text::titleKey($title) === '') && !str_contains(mb_strtolower($title), mb_strtolower($row['place']))) {
            $title .= ' ' . $row['place'];
        }
        $t = mb_strtolower($row['title']);
        $category = match (true) {
            (bool) preg_match('/mládež|mladez|junior/u', $t) => 'youth',
            (bool) preg_match('/mistrovstv/u', $t) => 'national_championship',
            (bool) preg_match('/regional/u', $t) => 'regional_championship',
            (bool) preg_match('/pohár|pohar|\bcup\b/u', $t) => 'cup',
            (bool) preg_match('/\bliga\b/u', $t) => 'league_event',
            (bool) preg_match('/\bopen\b/u', $t) => 'open',
            default => null,
        };
        // Vlastní adresa řádku (termínovka nemá detail): stejná stránka, rozlišená parametry.
        $url = self::SOURCE_URL . '?' . http_build_query(['datum' => $row['date'], 'akce' => mb_substr(str_replace(' ', '-', Text::key($row['title'] . ' ' . $row['place'])), 0, 120)]);

        return [
            'title' => $title,
            'description' => $row['level'] !== '' ? 'Kategorie ČŠO: ' . $row['level'] : null,
            'dart_type' => 'STEEL', // ČŠO je svaz steel šipek
            'category' => $category,
            'game_format' => null,
            'start_date' => $row['date'],
            'end_date' => null,
            'start_time' => null, // termínovka čas neuvádí → „Čas bude upřesněn“
            'country_code' => 'CZ',
            'region' => null,
            'city' => $row['place'] !== '' ? $row['place'] : null,
            'venue_name' => null,
            'organizer_name' => 'Česká šipková organizace',
            'availability' => 'unknown',
            'event_status' => 'scheduled',
            'source_url' => $url,
            'confidence' => null,
        ];
    }
}
