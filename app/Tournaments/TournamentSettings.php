<?php

declare(strict_types=1);

namespace App\Tournaments;

use App\Core\Database;
use InvalidArgumentException;

/**
 * Nastavení Tournament Radaru v tournament_settings. Každý klíč má typ, výchozí hodnotu a meze,
 * takže admin nemůže uložit nesmysl a kód vždy dostane platnou hodnotu.
 */
final class TournamentSettings
{
    /** @var array<string, array{type: string, default: mixed, min?: float, max?: float, options?: list<string>, label: string, group: string}> */
    public const SCHEMA = [
        'radar_paused' => ['type' => 'bool', 'default' => false, 'label' => 'Radar pozastavený (žádné automatické úlohy)', 'group' => 'Provoz'],
        'auto_publish' => ['type' => 'bool', 'default' => true, 'label' => 'Automaticky publikovat doložené turnaje', 'group' => 'Publikace'],
        'min_confidence_publish' => ['type' => 'float', 'default' => 0.75, 'min' => 0.3, 'max' => 1.0, 'label' => 'Min. AI confidence pro auto-publikaci', 'group' => 'Publikace'],
        'min_source_trust_publish' => ['type' => 'int', 'default' => 40, 'min' => 0, 'max' => 100, 'label' => 'Min. důvěryhodnost zdroje pro auto-publikaci', 'group' => 'Publikace'],
        'duplicate_auto_merge' => ['type' => 'float', 'default' => 0.85, 'min' => 0.6, 'max' => 1.0, 'label' => 'Skóre duplicity pro automatické sloučení', 'group' => 'Publikace'],
        'duplicate_review' => ['type' => 'float', 'default' => 0.6, 'min' => 0.3, 'max' => 0.95, 'label' => 'Skóre duplicity pro ruční kontrolu', 'group' => 'Publikace'],
        'openai_model' => ['type' => 'string', 'default' => 'gpt-5.4-mini', 'label' => 'Model pro web search (discovery)', 'group' => 'OpenAI'],
        'openai_extract_model' => ['type' => 'string', 'default' => 'gpt-5.4-nano', 'label' => 'Model pro extrakci z textu (levnější, např. gpt-5.4-nano)', 'group' => 'OpenAI'],
        'openai_vision_model' => ['type' => 'string', 'default' => 'gpt-5.4-mini', 'label' => 'Model pro plakáty a screenshoty', 'group' => 'OpenAI'],
        'openai_reasoning_effort' => ['type' => 'enum', 'default' => 'low', 'options' => ['none', 'minimal', 'low', 'medium'], 'label' => 'Reasoning effort (jen modely, které ho podporují)', 'group' => 'OpenAI'],
        'openai_max_output_tokens' => ['type' => 'int', 'default' => 12000, 'min' => 500, 'max' => 32000, 'label' => 'Max. výstupních tokenů na volání', 'group' => 'OpenAI'],
        'openai_timeout_seconds' => ['type' => 'int', 'default' => 120, 'min' => 10, 'max' => 300, 'label' => 'Timeout volání (s)', 'group' => 'OpenAI'],
        'openai_search_context' => ['type' => 'enum', 'default' => 'low', 'options' => ['low', 'medium', 'high'], 'label' => 'Web search context size', 'group' => 'OpenAI'],
        'daily_web_search_limit' => ['type' => 'int', 'default' => 30, 'min' => 0, 'max' => 5000, 'label' => 'Denní limit web search volání', 'group' => 'Rozpočet'],
        'daily_budget_usd' => ['type' => 'float', 'default' => 0.5, 'min' => 0, 'max' => 500, 'label' => 'Denní rozpočet (USD)', 'group' => 'Rozpočet'],
        'monthly_budget_usd' => ['type' => 'float', 'default' => 10.0, 'min' => 0, 'max' => 10000, 'label' => 'Měsíční rozpočet (USD)', 'group' => 'Rozpočet'],
        'model_prices' => ['type' => 'prices', 'default' => 'gpt-5.4-mini=0.75/0.075/4.50; gpt-5.4-nano=0.20/0.02/1.25; gpt-5.4=2.50/0.25/15.00; gpt-4.1-mini=0.40/0.10/1.60', 'label' => 'Ceny modelů USD / 1M tokenů: model=vstup/cache/výstup; …', 'group' => 'Rozpočet'],
        'price_input_per_mtok' => ['type' => 'float', 'default' => 0.75, 'min' => 0, 'max' => 100, 'label' => 'Ostatní modely: vstupní tokeny / 1M (USD)', 'group' => 'Rozpočet'],
        'price_cached_per_mtok' => ['type' => 'float', 'default' => 0.075, 'min' => 0, 'max' => 100, 'label' => 'Ostatní modely: cachované tokeny / 1M (USD)', 'group' => 'Rozpočet'],
        'price_output_per_mtok' => ['type' => 'float', 'default' => 4.5, 'min' => 0, 'max' => 200, 'label' => 'Ostatní modely: výstupní tokeny / 1M (USD)', 'group' => 'Rozpočet'],
        'price_web_search_per_k' => ['type' => 'float', 'default' => 10.0, 'min' => 0, 'max' => 100, 'label' => 'Cena web search / 1000 volání (USD)', 'group' => 'Rozpočet'],
        'price_serpapi_per_search' => ['type' => 'float', 'default' => 0.015, 'min' => 0, 'max' => 1, 'label' => 'Cena SerpAPI / hledání (USD)', 'group' => 'Rozpočet'],
        'price_apify_per_run' => ['type' => 'float', 'default' => 0.05, 'min' => 0, 'max' => 10, 'label' => 'Odhad ceny Apify / běh (USD)', 'group' => 'Rozpočet'],
        'schedule_timezone' => ['type' => 'string', 'default' => 'Europe/Prague', 'label' => 'Časové pásmo harmonogramu', 'group' => 'Harmonogram'],
        'schedule_known_sources' => ['type' => 'time', 'default' => '03:00', 'label' => 'Known Sources Scan', 'group' => 'Harmonogram'],
        'schedule_ai_discovery' => ['type' => 'time', 'default' => '06:00', 'label' => 'AI Tournament Discovery', 'group' => 'Harmonogram'],
        'schedule_verification' => ['type' => 'time', 'default' => '12:00', 'label' => 'Tournament Verification', 'group' => 'Harmonogram'],
        'schedule_facebook' => ['type' => 'time', 'default' => '18:00', 'label' => 'Facebook & Local Discovery', 'group' => 'Harmonogram'],
        'schedule_maintenance' => ['type' => 'time', 'default' => '23:00', 'label' => 'Maintenance', 'group' => 'Harmonogram'],
        'countries' => ['type' => 'list', 'default' => 'CZ,SK', 'label' => 'Vyhledávané země (ISO kódy, čárkou)', 'group' => 'Vyhledávání'],
        'regions_filter' => ['type' => 'list', 'default' => '', 'label' => 'Jen tyto kraje (prázdné = všechny)', 'group' => 'Vyhledávání'],
        'horizon_days' => ['type' => 'int', 'default' => 90, 'min' => 7, 'max' => 365, 'label' => 'Horizont vyhledávání (dny)', 'group' => 'Vyhledávání'],
        'horizon_major_days' => ['type' => 'int', 'default' => 365, 'min' => 30, 'max' => 730, 'label' => 'Horizont významných turnajů (dny)', 'group' => 'Vyhledávání'],
        'queries_per_run' => ['type' => 'int', 'default' => 0, 'min' => 0, 'max' => 200, 'label' => 'Web dotazů na běh AI Discovery', 'group' => 'Vyhledávání'],
        'facebook_queries_per_run' => ['type' => 'int', 'default' => 0, 'min' => 0, 'max' => 200, 'label' => 'Facebook dotazů na běh', 'group' => 'Vyhledávání'],
        'verify_with_ai' => ['type' => 'bool', 'default' => false, 'label' => 'Ověřovat AI hledáním turnaje, jejichž zdroj nejde přečíst (placené)', 'group' => 'Vyhledávání'],
        'verify_per_run' => ['type' => 'int', 'default' => 25, 'min' => 0, 'max' => 500, 'label' => 'Turnajů ke kontrole na běh', 'group' => 'Vyhledávání'],
        'batch_size' => ['type' => 'int', 'default' => 10, 'min' => 1, 'max' => 200, 'label' => 'Položek fronty na jedno spuštění', 'group' => 'Provoz'],
        'job_time_budget_seconds' => ['type' => 'int', 'default' => 240, 'min' => 20, 'max' => 3000, 'label' => 'Max. doba jednoho spuštění (s)', 'group' => 'Provoz'],
        'turnaje_org_days_ahead' => ['type' => 'int', 'default' => 60, 'min' => 7, 'max' => 365, 'label' => 'Turnaje.org: období dopředu (dny)', 'group' => 'Vyhledávání'],
        'turnaje_org_max_pages' => ['type' => 'int', 'default' => 80, 'min' => 1, 'max' => 300, 'label' => 'Turnaje.org: max. stránek na běh (50 turnajů/str.)', 'group' => 'Vyhledávání'],
        'cso_max_pages' => ['type' => 'int', 'default' => 12, 'min' => 1, 'max' => 60, 'label' => 'Termínovka ČŠO: max. stránek na běh (10 s mezi stránkami)', 'group' => 'Vyhledávání'],
        'focus_dart_type' => ['type' => 'enum', 'default' => 'STEEL', 'options' => ['none', 'STEEL', 'SOFT'], 'label' => 'AI hledání: přednost dotazům na typ šipek', 'group' => 'Vyhledávání'],
        'source_scan_interval_hours' => ['type' => 'int', 'default' => 20, 'min' => 1, 'max' => 720, 'label' => 'Kontrola známého zdroje nejdřív po (h)', 'group' => 'Provoz'],
        'cache_ttl_hours' => ['type' => 'int', 'default' => 20, 'min' => 1, 'max' => 720, 'label' => 'Platnost cache stránek a extrakcí (h)', 'group' => 'Provoz'],
        'query_cache_hours' => ['type' => 'int', 'default' => 72, 'min' => 1, 'max' => 720, 'label' => 'Platnost cache vyhledávacích dotazů (h)', 'group' => 'Provoz'],
        'geocoding_enabled' => ['type' => 'bool', 'default' => true, 'label' => 'Geocoding adres (OpenStreetMap Nominatim)', 'group' => 'Provoz'],
        'archive_after_days' => ['type' => 'int', 'default' => 2, 'min' => 0, 'max' => 60, 'label' => 'Archivovat skončené turnaje po (dny)', 'group' => 'Retence'],
        'retention_import_logs_days' => ['type' => 'int', 'default' => 90, 'min' => 7, 'max' => 730, 'label' => 'Import logy (dny)', 'group' => 'Retence'],
        'retention_rejected_days' => ['type' => 'int', 'default' => 60, 'min' => 7, 'max' => 730, 'label' => 'Zamítnuté turnaje (dny)', 'group' => 'Retence'],
        'retention_usage_days' => ['type' => 'int', 'default' => 400, 'min' => 31, 'max' => 2000, 'label' => 'Záznamy spotřeby API (dny)', 'group' => 'Retence'],
        'user_submissions_per_day' => ['type' => 'int', 'default' => 5, 'min' => 0, 'max' => 100, 'label' => 'Přidání turnaje hráčem za den', 'group' => 'Limity hráčů'],
        'poster_scans_per_day' => ['type' => 'int', 'default' => 10, 'min' => 0, 'max' => 100, 'label' => 'AI Poster Scan za den', 'group' => 'Limity hráčů'],
        'finder_ai_enabled' => ['type' => 'bool', 'default' => false, 'label' => 'AI ve Finderu (placené GPT; vypnuto = jen pravidla bez AI)', 'group' => 'Limity hráčů'],
        'finder_queries_per_day' => ['type' => 'int', 'default' => 30, 'min' => 0, 'max' => 500, 'label' => 'AI Tournament Finder za den', 'group' => 'Limity hráčů'],
        'finder_web_per_day' => ['type' => 'int', 'default' => 2, 'min' => 0, 'max' => 50, 'label' => 'Internetové hledání z Finderu za den', 'group' => 'Limity hráčů'],
    ];

    /** @var array<string, string>|null */
    private ?array $stored = null;

    public function __construct(private readonly Database $db)
    {
    }

    public function get(string $key): mixed
    {
        $def = self::SCHEMA[$key] ?? throw new InvalidArgumentException('Neznámé nastavení ' . $key);
        $this->stored ??= $this->load();
        $raw = $this->stored[$key] ?? null;
        if ($raw === null) {
            return $def['default'];
        }
        try {
            return self::cast($key, $raw);
        } catch (InvalidArgumentException) {
            return $def['default'];
        }
    }

    public function bool(string $key): bool
    {
        return (bool) $this->get($key);
    }

    public function int(string $key): int
    {
        return (int) $this->get($key);
    }

    public function float(string $key): float
    {
        return (float) $this->get($key);
    }

    public function string(string $key): string
    {
        return (string) $this->get($key);
    }

    /** @return list<string> */
    public function list(string $key): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $this->get($key))), static fn (string $s): bool => $s !== ''));
    }

    /** Ceny modelu (USD / 1M tokenů): [vstup, cache, výstup]; neznámý model = obecné ceny. @return array{0: float, 1: float, 2: float} */
    public function modelPrice(?string $model): array
    {
        foreach (explode(';', $this->string('model_prices')) as $entry) {
            if (preg_match('/^\s*([^=]+)=([\d.]+)\/([\d.]+)\/([\d.]+)/', $entry, $m) === 1 && $model !== null && (trim($m[1]) === $model || str_starts_with($model, trim($m[1]) . '-20'))) {
                return [(float) $m[2], (float) $m[3], (float) $m[4]];
            }
        }

        return [$this->float('price_input_per_mtok'), $this->float('price_cached_per_mtok'), $this->float('price_output_per_mtok')];
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        $out = [];
        foreach (array_keys(self::SCHEMA) as $key) {
            $out[$key] = $this->get($key);
        }

        return $out;
    }

    public function set(string $key, mixed $value, ?int $actorId): void
    {
        $value = self::cast($key, $value);
        $stored = is_bool($value) ? ($value ? '1' : '0') : (string) $value;
        $this->db->query(
            'INSERT INTO tournament_settings (name, value, updated_by) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value), updated_by = VALUES(updated_by)',
            [$key, $stored, $actorId]
        );
        $this->stored = null;
    }

    public static function cast(string $key, mixed $value): mixed
    {
        $def = self::SCHEMA[$key] ?? throw new InvalidArgumentException('Neznámé nastavení ' . $key);
        $label = $def['label'];
        switch ($def['type']) {
            case 'bool':
                return in_array($value, [true, 1, '1', 'on', 'true', 'yes'], true);
            case 'int':
            case 'float':
                $str = is_string($value) ? str_replace(',', '.', trim($value)) : $value;
                if (!is_numeric($str)) {
                    throw new InvalidArgumentException($label . ': zadej číslo.');
                }
                $num = $def['type'] === 'int' ? (int) $str : (float) $str;
                if ($num < ($def['min'] ?? PHP_INT_MIN) || $num > ($def['max'] ?? PHP_INT_MAX)) {
                    throw new InvalidArgumentException($label . ': povolený rozsah je ' . $def['min'] . '–' . $def['max'] . '.');
                }

                return $num;
            case 'enum':
                if (!in_array($value, $def['options'], true)) {
                    throw new InvalidArgumentException($label . ': neplatná volba.');
                }

                return $value;
            case 'time':
                if (!is_string($value) || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', trim($value)) !== 1) {
                    throw new InvalidArgumentException($label . ': čas ve tvaru HH:MM.');
                }

                return trim($value);
            case 'prices':
                $out = [];
                foreach (array_filter(array_map('trim', preg_split('/[;\n]/', is_string($value) ? $value : '') ?: [])) as $entry) {
                    if (preg_match('/^([A-Za-z0-9._:\-]{2,64})\s*=\s*(\d+(?:\.\d+)?)\/(\d+(?:\.\d+)?)\/(\d+(?:\.\d+)?)$/', $entry, $m) !== 1) {
                        throw new InvalidArgumentException($label . ': položka „' . $entry . '“ musí mít tvar model=vstup/cache/výstup.');
                    }
                    $out[] = $m[1] . '=' . $m[2] . '/' . $m[3] . '/' . $m[4];
                }

                return implode('; ', $out);
            case 'list':
                $items = array_filter(array_map('trim', explode(',', is_string($value) ? $value : '')), static fn (string $s): bool => $s !== '');
                foreach ($items as $item) {
                    if (preg_match('/^[\p{L}0-9 .\-]{1,64}$/u', $item) !== 1) {
                        throw new InvalidArgumentException($label . ': neplatná položka „' . $item . '“.');
                    }
                }

                return implode(',', $items);
            default:
                $s = is_string($value) ? trim($value) : '';
                if ($key === 'schedule_timezone') {
                    if (!in_array($s, \DateTimeZone::listIdentifiers(), true)) {
                        throw new InvalidArgumentException($label . ': neznámé časové pásmo.');
                    }
                } elseif (preg_match('/^[A-Za-z0-9._:\-]{2,64}$/', $s) !== 1) {
                    throw new InvalidArgumentException($label . ': neplatná hodnota.');
                }

                return $s;
        }
    }

    /** @return array<string, string> */
    private function load(): array
    {
        $out = [];
        foreach ($this->db->fetchAll('SELECT name, value FROM tournament_settings') as $row) {
            $out[(string) $row['name']] = (string) $row['value'];
        }

        return $out;
    }
}
