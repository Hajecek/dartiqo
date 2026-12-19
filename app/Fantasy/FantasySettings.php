<?php

declare(strict_types=1);

namespace App\Fantasy;

use App\Core\Database;
use InvalidArgumentException;

/**
 * Konfigurace DARTIQO FANTASY ve fantasy_settings. Každý klíč má typ, výchozí hodnotu a meze,
 * takže administrace nemůže uložit nesmysl a kód vždy dostane platnou hodnotu.
 * Pravidla, která ovlivňují soutěž (rotace, přestupy, odměny…), se při otevření kola kopírují
 * do fantasy_gameweek_rules – pozdější změna tady tedy nikdy nezmění už zamčené kolo.
 */
final class FantasySettings
{
    /** @var array<string, array{type: string, default: mixed, min?: float, max?: float, options?: list<string>, label: string, group: string}> */
    public const SCHEMA = [
        // Provoz
        'automation_paused' => ['type' => 'bool', 'default' => false, 'label' => 'Automatizace pozastavená (žádné CRON úlohy)', 'group' => 'Provoz'],
        'game_open' => ['type' => 'bool', 'default' => false, 'label' => 'Fantasy je pro hráče otevřená', 'group' => 'Provoz'],

        // OpenAI Data Engine
        'openai_model' => ['type' => 'string', 'default' => 'gpt-5.4-mini', 'label' => 'Model pro sběr dat s web search (lze přepsat FANTASY_OPENAI_MODEL)', 'group' => 'OpenAI'],
        'openai_reasoning_effort' => ['type' => 'enum', 'default' => 'low', 'options' => ['none', 'minimal', 'low', 'medium'], 'label' => 'Reasoning effort', 'group' => 'OpenAI'],
        'openai_search_context' => ['type' => 'enum', 'default' => 'low', 'options' => ['low', 'medium', 'high'], 'label' => 'Web search context size', 'group' => 'OpenAI'],
        'openai_max_output_tokens' => ['type' => 'int', 'default' => 16000, 'min' => 1000, 'max' => 64000, 'label' => 'Max. výstupních tokenů na volání', 'group' => 'OpenAI'],
        'openai_timeout_seconds' => ['type' => 'int', 'default' => 180, 'min' => 10, 'max' => 600, 'label' => 'Timeout volání (s)', 'group' => 'OpenAI'],
        // Domény pro web search, feed skupiny a nezávislost zdrojů jsou v registru zdrojů (Administrace › Fantasy › Datové zdroje).
        // Přesné hosty, žádné subdomény: web search vrací i hosty jako omg.pdc.tv nebo store.pdc.tv, které nejsou oficiální stránkou PDC.
        'official_hosts' => ['type' => 'list', 'default' => 'www.pdc.tv,pdc.tv,www.pdpa.co.uk,pdpa.co.uk,tv.dartconnect.com,www.pdc-europe.tv,pdc-europe.tv', 'label' => 'Oficiální hosty, přesná shoda bez subdomén (jen ty umožní VERIFIED)', 'group' => 'OpenAI'],

        // Rozpočet API
        'monthly_budget_usd' => ['type' => 'float', 'default' => 25.0, 'min' => 0, 'max' => 10000, 'label' => 'Měsíční rozpočet OpenAI (USD)', 'group' => 'Rozpočet API'],
        'daily_budget_usd' => ['type' => 'float', 'default' => 2.5, 'min' => 0, 'max' => 1000, 'label' => 'Denní rozpočet OpenAI (USD)', 'group' => 'Rozpočet API'],
        'daily_web_search_limit' => ['type' => 'int', 'default' => 60, 'min' => 0, 'max' => 5000, 'label' => 'Denní limit web search volání', 'group' => 'Rozpočet API'],
        'budget_throttle_pct' => ['type' => 'int', 'default' => 80, 'min' => 10, 'max' => 100, 'label' => 'Od kolika % měsíčního rozpočtu běží jen prioritní úlohy', 'group' => 'Rozpočet API'],
        'model_prices' => ['type' => 'string', 'default' => 'gpt-5.4-mini=0.75/0.075/4.50; gpt-5.4-nano=0.20/0.02/1.25; gpt-5.4=2.50/0.25/15.00', 'label' => 'Ceny modelů USD / 1M tokenů: model=vstup/cache/výstup; … (ověřit podle aktuálního ceníku)', 'group' => 'Rozpočet API'],
        'price_input_per_mtok' => ['type' => 'float', 'default' => 0.75, 'min' => 0, 'max' => 100, 'label' => 'Ostatní modely: vstup / 1M (USD)', 'group' => 'Rozpočet API'],
        'price_cached_per_mtok' => ['type' => 'float', 'default' => 0.075, 'min' => 0, 'max' => 100, 'label' => 'Ostatní modely: cache / 1M (USD)', 'group' => 'Rozpočet API'],
        'price_output_per_mtok' => ['type' => 'float', 'default' => 4.5, 'min' => 0, 'max' => 200, 'label' => 'Ostatní modely: výstup / 1M (USD)', 'group' => 'Rozpočet API'],
        'price_web_search_per_k' => ['type' => 'float', 'default' => 10.0, 'min' => 0, 'max' => 100, 'label' => 'Cena web search / 1000 volání (USD)', 'group' => 'Rozpočet API'],
        'schedule_timezone' => ['type' => 'string', 'default' => 'Europe/London', 'label' => 'Časové pásmo rozpočtu a harmonogramu', 'group' => 'Rozpočet API'],

        // Herní kola a sestava
        'cron_timezone' => ['type' => 'string', 'default' => 'Europe/Prague', 'label' => 'Časové pásmo denních a týdenních úloh', 'group' => 'Provoz'],
        'deadline_minutes_before' => ['type' => 'int', 'default' => 30, 'min' => 5, 'max' => 1440, 'label' => 'Uzávěrka sestav (min před prvním zápasem kola)', 'group' => 'Herní kola'],
        'squad_size' => ['type' => 'int', 'default' => 5, 'min' => 3, 'max' => 8, 'label' => 'Počet hráčů v klubu', 'group' => 'Herní kola'],

        'game_mode' => ['type' => 'enum', 'default' => 'TACTICAL_FIVE', 'options' => ['TACTICAL_FIVE', 'CLASSIC'], 'label' => 'Režim nových sezón: Tactical Five (pozice) nebo Classic (povinné kategorie)', 'group' => 'Herní kola'],

        // Přestupy
        'free_transfers_per_gameweek' => ['type' => 'int', 'default' => 2, 'min' => 0, 'max' => 10, 'label' => 'Bezplatné dobrovolné přestupy na kolo', 'group' => 'Přestupy'],
        'paid_transfer_penalty' => ['type' => 'float', 'default' => 4.0, 'min' => 0, 'max' => 50, 'label' => 'Penalizace za další přestup (body)', 'group' => 'Přestupy'],
        'profit_share_pct' => ['type' => 'int', 'default' => 50, 'min' => 0, 'max' => 100, 'label' => 'Podíl zhodnocení při prodeji (%)', 'group' => 'Přestupy'],

        // Rotace
        'rotation_enabled' => ['type' => 'bool', 'default' => false, 'label' => 'Povinná rotace hráčů v nových sezónách', 'group' => 'Rotace'],
        'rotation_max_uses' => ['type' => 'int', 'default' => 3, 'min' => 1, 'max' => 50, 'label' => 'Max. nasazení hráče v okně', 'group' => 'Rotace'],
        'rotation_window' => ['type' => 'int', 'default' => 10, 'min' => 2, 'max' => 60, 'label' => 'Délka klouzavého okna (kola)', 'group' => 'Rotace'],

        // Ekonomika
        'starting_budget' => ['type' => 'int', 'default' => 100_000_000, 'min' => 10_000_000, 'max' => 1_000_000_000, 'label' => 'Počáteční kapitál (£)', 'group' => 'Ekonomika'],
        'max_season_rewards' => ['type' => 'int', 'default' => 15_000_000, 'min' => 0, 'max' => 1_000_000_000, 'label' => 'Strop sezónních rozpočtových odměn (£)', 'group' => 'Ekonomika'],
        'newcomer_budget_min' => ['type' => 'int', 'default' => 100_000_000, 'min' => 10_000_000, 'max' => 1_000_000_000, 'label' => 'Kapitál nováčka – minimum (£)', 'group' => 'Ekonomika'],
        'newcomer_budget_max' => ['type' => 'int', 'default' => 115_000_000, 'min' => 10_000_000, 'max' => 1_000_000_000, 'label' => 'Kapitál nováčka – maximum (£)', 'group' => 'Ekonomika'],
        'reward_bands' => ['type' => 'string', 'default' => '1=1500000; 5=1000000; 10=750000; 25=500000; 50=250000', 'label' => 'Odměny: TOP %=částka; … (nekumulativní)', 'group' => 'Ekonomika'],
        'min_managers_for_rewards' => ['type' => 'int', 'default' => 20, 'min' => 1, 'max' => 100000, 'label' => 'Min. počet platných sestav pro rozpočtové odměny', 'group' => 'Ekonomika'],
        'min_managers_for_demand' => ['type' => 'int', 'default' => 50, 'min' => 1, 'max' => 100000, 'label' => 'Min. počet manažerů pro poptávkovou složku ceny', 'group' => 'Ekonomika'],

        // Data
        'auto_verify_min_sources' => ['type' => 'int', 'default' => 2, 'min' => 1, 'max' => 5, 'label' => 'Shodných nezávislých sběrů pro VERIFIED', 'group' => 'Data'],
        // Web PDC je JS aplikace a web search ho nenajde; VERIFIED proto stačí i shoda různých nezávislých feed skupin.
        // Weby se stejným feedem (Flashscore, Livesport, Darts24) jsou jedna skupina.
        'source_cooldown_hours' => ['type' => 'int', 'default' => 12, 'min' => 0, 'max' => 168, 'label' => 'Kolik hodin vynechat zdroj, který opakovaně nevrací data (0 = nikdy)', 'group' => 'Data'],
        'corroborating_min_domains' => ['type' => 'int', 'default' => 2, 'min' => 2, 'max' => 4, 'label' => 'Kolik různých nezávislých feed skupin musí uvést stejný výsledek', 'group' => 'Data'],
        'average_min' => ['type' => 'float', 'default' => 40.0, 'min' => 0, 'max' => 100, 'label' => 'Validátor: nejnižší věrohodný průměr', 'group' => 'Data'],
        'average_max' => ['type' => 'float', 'default' => 125.0, 'min' => 100, 'max' => 167, 'label' => 'Validátor: nejvyšší věrohodný průměr', 'group' => 'Data'],

        // API
        'rate_limit_mutations_per_minute' => ['type' => 'int', 'default' => 30, 'min' => 1, 'max' => 1000, 'label' => 'Limit zápisových požadavků / min / uživatel', 'group' => 'API'],
        // Komunita
        'league_max_members' => ['type' => 'int', 'default' => 50, 'min' => 2, 'max' => 500, 'label' => 'Max. členů soukromé ligy', 'group' => 'Komunita'],
        'league_max_owned' => ['type' => 'int', 'default' => 5, 'min' => 1, 'max' => 50, 'label' => 'Kolik lig smí jeden manažer založit (za sezónu)', 'group' => 'Komunita'],
        'league_max_joined' => ['type' => 'int', 'default' => 30, 'min' => 1, 'max' => 200, 'label' => 'V kolika ligách smí být manažer najednou', 'group' => 'Komunita'],
        'league_join_attempts_per_10min' => ['type' => 'int', 'default' => 15, 'min' => 1, 'max' => 500, 'label' => 'Pokusy o vstup kódem / 10 min (ochrana proti hádání)', 'group' => 'Komunita'],
        'league_invite_days' => ['type' => 'int', 'default' => 14, 'min' => 1, 'max' => 120, 'label' => 'Platnost pozvánky (dny)', 'group' => 'Komunita'],
        'notification_daily_push_cap' => ['type' => 'int', 'default' => 6, 'min' => 0, 'max' => 50, 'label' => 'Max. fantasy push notifikací na uživatele za den (zbytek jen v aplikaci)', 'group' => 'Komunita'],
        'notification_push_max_age_hours' => ['type' => 'int', 'default' => 6, 'min' => 1, 'max' => 72, 'label' => 'Starší notifikace už push neposílá (h)', 'group' => 'Komunita'],
    ];

    /** @var array<string, string>|null */
    private ?array $stored = null;

    public function __construct(private readonly Database $db)
    {
    }

    public function get(string $key): mixed
    {
        $def = self::SCHEMA[$key] ?? throw new InvalidArgumentException('Neznámé nastavení ' . $key);
        if ($key === 'openai_model' && (string) (getenv('FANTASY_OPENAI_MODEL') ?: '') !== '') {
            return (string) getenv('FANTASY_OPENAI_MODEL');
        }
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

    /** @return list<array{top_pct: int, amount: int}> seřazeno od nejužšího pásma */
    public function rewardBands(): array
    {
        $bands = [];
        foreach (explode(';', $this->string('reward_bands')) as $entry) {
            if (preg_match('/^\s*(\d+)\s*=\s*(\d+)\s*$/', $entry, $m) === 1) {
                $bands[] = ['top_pct' => (int) $m[1], 'amount' => (int) $m[2]];
            }
        }
        usort($bands, static fn (array $a, array $b): int => $a['top_pct'] <=> $b['top_pct']);

        return $bands;
    }

    /** @return array{0: float, 1: float, 2: float} [vstup, cache, výstup] USD / 1M tokenů */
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

    public function set(string $key, string $value, ?int $userId): void
    {
        $cast = self::cast($key, $value);
        $stored = is_bool($cast) ? ($cast ? '1' : '0') : (string) $cast;
        $this->db->query(
            'INSERT INTO fantasy_settings (setting_key, setting_value, updated_by_user_id) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by_user_id = VALUES(updated_by_user_id)',
            [$key, $stored, $userId]
        );
        $this->stored = null;
    }

    public static function cast(string $key, string $raw): mixed
    {
        $def = self::SCHEMA[$key] ?? throw new InvalidArgumentException('Neznámé nastavení ' . $key);
        $raw = trim($raw);
        $value = match ($def['type']) {
            'bool' => in_array(strtolower($raw), ['1', 'true', 'on', 'yes'], true),
            'int' => filter_var($raw, FILTER_VALIDATE_INT) === false ? throw new InvalidArgumentException($def['label'] . ': celé číslo') : (int) $raw,
            'float' => is_numeric($raw) ? (float) $raw : throw new InvalidArgumentException($def['label'] . ': číslo'),
            'enum' => in_array($raw, $def['options'] ?? [], true) ? $raw : throw new InvalidArgumentException($def['label'] . ': neplatná volba'),
            default => mb_substr($raw, 0, 2000),
        };
        if (is_int($value) || is_float($value)) {
            if (isset($def['min']) && $value < $def['min'] || isset($def['max']) && $value > $def['max']) {
                throw new InvalidArgumentException($def['label'] . ': mimo povolený rozsah');
            }
        }

        return $value;
    }

    /** @return array<string, string> */
    private function load(): array
    {
        $out = [];
        foreach ($this->db->fetchAll('SELECT setting_key, setting_value FROM fantasy_settings') as $row) {
            $out[(string) $row['setting_key']] = (string) $row['setting_value'];
        }

        return $out;
    }
}
