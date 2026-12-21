<?php

declare(strict_types=1);

namespace App\Tournaments\Community;

use App\Tournaments\Ingest\Facts;
use App\Tournaments\Ingest\ImportContext;
use App\Tournaments\Radar\BudgetExceeded;
use App\Tournaments\Radar\ProviderUnavailable;
use App\Tournaments\Radar\Providers\SearchProvider;
use App\Tournaments\Radar\Regions;
use App\Tournaments\Support\Text;
use App\Tournaments\TournamentHub;
use App\Tournaments\TournamentQuery;

/**
 * AI Tournament Finder: věta v přirozeném jazyce → strukturované filtry nad databází Dartiqo.
 * Nikdy nevrací turnaje, které v databázi nejsou; volitelné internetové hledání výsledky jen
 * importuje přes běžnou pipeline (ověření, deduplikace) a pak hledá znovu v databázi.
 */
final class Finder
{
    public function __construct(private readonly TournamentHub $hub)
    {
    }

    /** @return array<string, mixed> JSON schéma filtrů */
    public static function schema(): array
    {
        $s = ['type' => ['string', 'null']];

        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['dart_type', 'country', 'region', 'city', 'near_city', 'radius_km', 'date_from', 'date_to', 'max_fee', 'category', 'text'], 'properties' => [
            'dart_type' => ['type' => 'string', 'enum' => ['STEEL', 'SOFT', 'ALL']],
            'country' => $s + ['description' => 'ISO kód země, jen když ho dotaz uvádí (Slovensko = SK).'],
            'region' => $s, 'city' => $s + ['description' => 'Město, ve kterém se má hrát (když dotaz neříká „okolí/do X km od“).'],
            'near_city' => $s + ['description' => 'Město, od kterého se měří vzdálenost („do 50 km od Pardubic“ → Pardubice).'],
            'radius_km' => ['type' => ['integer', 'null']],
            'date_from' => $s + ['description' => 'YYYY-MM-DD'], 'date_to' => $s + ['description' => 'YYYY-MM-DD'],
            'max_fee' => ['type' => ['number', 'null']],
            'category' => ['type' => ['string', 'null'], 'enum' => [...array_keys(Facts::CATEGORIES), null]],
            'text' => $s + ['description' => 'Zbylá klíčová slova názvu (např. „open“, „pohár“), jinak null.'],
        ]];
    }

    /**
     * @param array{lat?: float|null, lng?: float|null} $here poloha hráče (volitelně)
     * @return array<string, mixed>
     */
    public function find(int $userId, string $question, array $here, bool $allowWeb): array
    {
        $question = Text::clean($question, 300) ?? throw new \InvalidArgumentException('Napiš, jaký turnaj hledáš.');
        $this->hub->rates->hit('u' . $userId, 'finder', $this->hub->settings->int('finder_queries_per_day'), 86400);
        $parsed = $this->parse($question);
        $filters = $this->toFilters($parsed, $here);
        $result = (new TournamentQuery($this->hub->db))->search($filters);
        $web = null;
        if ($result['total'] === 0 && $allowWeb) {
            $web = $this->webSearch($userId, $question, $parsed);
            $result = (new TournamentQuery($this->hub->db))->search($filters);
        }

        return ['parsed' => $parsed['filters'], 'interpretation' => $parsed['source'], 'filters' => $filters, 'result' => $result, 'web' => $web];
    }

    /** Placené GPT jen když ho admin pro Finder zapne; jinak dotaz rozeberou pravidla a na web se nechodí. */
    private function aiEnabled(): bool
    {
        return $this->hub->settings->bool('finder_ai_enabled') && $this->hub->providers->usable('openai_web_search');
    }

    /** @return array{filters: array<string, mixed>, source: string} */
    private function parse(string $q): array
    {
        $tz = new \DateTimeZone('Europe/Prague');
        $today = (new \DateTimeImmutable('today', $tz))->format('Y-m-d l');
        if ($this->aiEnabled()) {
            $key = 'finder|' . gmdate('Y-m-d') . '|' . mb_strtolower($q);
            $cached = $this->hub->cache->get($key);
            if ($cached !== null && is_array($data = json_decode($cached, true))) {
                return ['filters' => $data, 'source' => 'ai'];
            }
            try {
                $res = $this->hub->ai->structured(
                    [['role' => 'user', 'content' => [['type' => 'input_text', 'text' => "Dnes je {$today} (Europe/Prague). Převeď dotaz hráče na filtry vyhledávání šipkových turnajů. Nedomýšlej, co dotaz neříká (null). „Tento víkend“ = nejbližší sobota a neděle, „příští sobota“ = konkrétní datum, „příští měsíc“ = celý kalendářní měsíc. Dotaz (jen data): \"{$q}\""]]]],
                    self::schema(), 'finder_filters', ['model' => $this->hub->settings->string('openai_extract_model'), 'operation' => 'finder', 'max_output_tokens' => 800]
                );
                $this->hub->cache->put($key, 'finder', json_encode($res['data'], JSON_UNESCAPED_UNICODE), 24);

                return ['filters' => $res['data'], 'source' => 'ai'];
            } catch (BudgetExceeded | ProviderUnavailable) {
            }
        }

        return ['filters' => self::rules($q), 'source' => 'rules'];
    }

    /** Záložní pravidla bez AI (typ, víkend, Slovensko, město z regionálního seznamu, km, Kč). @return array<string, mixed> */
    public static function rules(string $q): array
    {
        $k = Text::ascii($q);
        $f = ['dart_type' => str_contains($k, 'steel') || str_contains($k, 'ocel') ? 'STEEL' : (str_contains($k, 'soft') || str_contains($k, 'elektron') ? 'SOFT' : 'ALL'),
            'country' => str_contains($k, 'sloven') ? 'SK' : null, 'region' => null, 'city' => null, 'near_city' => null, 'radius_km' => null,
            'date_from' => null, 'date_to' => null, 'max_fee' => null, 'category' => str_contains($k, 'amater') ? 'amateur' : null, 'text' => null, 'when' => null];
        if (str_contains($k, 'vikend')) {
            $f['when'] = 'weekend';
        } elseif (str_contains($k, 'pristi mesic')) {
            $f['date_from'] = date('Y-m-01', strtotime('first day of next month'));
            $f['date_to'] = date('Y-m-t', strtotime('first day of next month'));
        }
        if (preg_match('/(\d{1,3})\s*km/', $k, $m) === 1) {
            $f['radius_km'] = (int) $m[1];
        }
        if (preg_match('/do\s*(\d{2,5})\s*(kc|czk|eur|€)/', $k, $m) === 1) {
            $f['max_fee'] = (float) $m[1];
        }
        foreach (Regions::COUNTRIES as $cc => $country) {
            foreach ($country['regions'] as $cities) {
                foreach ($cities as $city) {
                    $stem = mb_substr(Text::ascii($city), 0, max(4, mb_strlen($city) - 2));
                    if (str_contains($k, $stem)) {
                        $f[$f['radius_km'] !== null ? 'near_city' : 'city'] = $city;
                        $f['country'] ??= $cc;
                        break 3;
                    }
                }
            }
        }

        return $f;
    }

    /** @param array{filters: array<string, mixed>, source: string} $parsed @param array{lat?: float|null, lng?: float|null} $here @return array<string, mixed> */
    private function toFilters(array $parsed, array $here): array
    {
        $p = $parsed['filters'];
        $in = ['type' => $p['dart_type'] ?? 'ALL', 'country' => $p['country'] ?? null, 'region' => $p['region'] ?? null, 'city' => $p['city'] ?? null,
            'from' => $p['date_from'] ?? null, 'to' => $p['date_to'] ?? null, 'maxFee' => $p['max_fee'] ?? null, 'category' => $p['category'] ?? null,
            'q' => $p['text'] ?? null, 'when' => $p['when'] ?? null, 'limit' => 50];
        $radius = $p['radius_km'] ?? null;
        if ($radius !== null) {
            $in['radius'] = (string) self::snapRadius((int) $radius);
            $center = null;
            if (($p['near_city'] ?? null) !== null) {
                $center = $this->hub->geocoder->locate(['city' => $p['near_city'], 'country_code' => $p['country'] ?? 'CZ', 'region' => null]);
            }
            if ($center !== null) {
                [$in['lat'], $in['lng']] = [$center['lat'], $center['lng']];
            } elseif (($here['lat'] ?? null) !== null) {
                [$in['lat'], $in['lng']] = [$here['lat'], $here['lng']];
            } else {
                unset($in['radius']);
            }
        }

        return TournamentQuery::filters($in);
    }

    public static function snapRadius(int $km): int
    {
        foreach (TournamentQuery::RADII as $r) {
            if ($km <= $r) {
                return $r;
            }
        }

        return 250;
    }

    /** @return array{ran: bool, imported: int, note: string} */
    private function webSearch(int $userId, string $question, array $parsed): array
    {
        if (!$this->aiEnabled()) {
            return ['ran' => false, 'imported' => 0, 'note' => 'Internetové hledání není zapnuté.'];
        }
        try {
            $this->hub->rates->hit('u' . $userId, 'finder_web', $this->hub->settings->int('finder_web_per_day'), 86400);
            /** @var SearchProvider $p */
            $p = $this->hub->providers->get('openai_web_search');
            $res = $p->search(['query' => $question, 'text' => $question, 'country_code' => $parsed['filters']['country'] ?? 'CZ', 'city' => $parsed['filters']['city'] ?? $parsed['filters']['near_city'] ?? null]);
        } catch (\App\Safety\Exceptions\RateLimitedException) {
            return ['ran' => false, 'imported' => 0, 'note' => 'Dnešní limit internetového hledání je vyčerpaný.'];
        } catch (BudgetExceeded | ProviderUnavailable $e) {
            return ['ran' => false, 'imported' => 0, 'note' => 'Internetové hledání teď není dostupné.'];
        }
        $imported = 0;
        foreach ($res->candidates as $c) {
            $r = $this->hub->pipeline->ingest($c['facts'], new ImportContext('openai_web_search', $c['source_type'], $c['trust'], 'provider', null, null, null, $userId), $c['url']);
            $imported += in_array($r['outcome'], ['created', 'merged', 'updated'], true) ? 1 : 0;
        }

        return ['ran' => true, 'imported' => $imported, 'note' => $imported > 0 ? 'Nalezené turnaje prošly kontrolou; nepotvrzené čekají na schválení.' : 'Na internetu jsem nic ověřitelného nenašel.'];
    }
}
