<?php

declare(strict_types=1);

namespace App\Safety\Admin;

use App\Safety\SafetyShield;
use App\Safety\Strikes\StrikeService;
use InvalidArgumentException;

/**
 * Úpravy pravidel kategorií (moderation_rules) a nastavení Safety Shieldu z Trust & Safety Center.
 * Server ověří typ a rozsah každé hodnoty; uloží se jen změněné hodnoty, každá s auditem
 * (stará → nová) a novou verzí pravidel (SafetySettings::set / bumpVersion).
 */
final class SettingsEditor
{
    public const LANGUAGES = ['cs', 'sk', 'en', 'de', 'nl', 'pl'];

    /**
     * Schéma upravitelných nastavení: typ a rozsah.
     *
     * @var array<string, array<string, mixed>>
     */
    public const SCHEMA = [
        'check_profanity' => ['type' => 'bool'],
        'check_openai_text' => ['type' => 'bool'],
        'check_openai_image' => ['type' => 'bool'],
        'check_ocr' => ['type' => 'bool'],
        'check_video' => ['type' => 'bool'],
        'check_audio' => ['type' => 'bool'],
        'check_spam' => ['type' => 'bool'],
        'check_links' => ['type' => 'bool'],
        'inline_processing' => ['type' => 'bool'],
        'auto_strikes_enabled' => ['type' => 'bool'],
        'profanity_languages' => ['type' => 'languages'],
        'ai_missing_policy' => ['type' => 'enum', 'values' => ['local_only', 'hold']],
        'unverified_media_policy' => ['type' => 'enum', 'values' => ['review', 'approve']],
        'auto_strike_min_severity' => ['type' => 'enum', 'values' => ['LOW', 'MEDIUM', 'HIGH', 'CRITICAL']],
        'darts_context_boost' => ['type' => 'float', 'min' => 0.0, 'max' => 0.5],
        'openai_model' => ['type' => 'model'],
        'openai_timeout_seconds' => ['type' => 'int', 'min' => 1, 'max' => 60],
        'cache_ttl_days' => ['type' => 'int', 'min' => 0, 'max' => 365],
        'video_frame_count' => ['type' => 'int', 'min' => 1, 'max' => 30],
        'max_attempts' => ['type' => 'int', 'min' => 1, 'max' => 20],
        'backoff_base_seconds' => ['type' => 'int', 'min' => 5, 'max' => 3600],
        'backoff_max_seconds' => ['type' => 'int', 'min' => 5, 'max' => 86400],
        'strike_ladder' => ['type' => 'ladder'],
        'strike_expiry_steps' => ['type' => 'days'],
        'strike_history_days' => ['type' => 'int', 'min' => 30, 'max' => 3650],
        'report_review_weight' => ['type' => 'float', 'min' => 0.25, 'max' => 100.0],
        'report_hide_weight' => ['type' => 'float', 'min' => 0.25, 'max' => 100.0],
        'report_min_account_age_hours' => ['type' => 'int', 'min' => 0, 'max' => 720],
        'reports_per_day' => ['type' => 'int', 'min' => 1, 'max' => 1000],
        'rate_posts_per_hour' => ['type' => 'int', 'min' => 1, 'max' => 10000],
        'rate_comments_per_minute' => ['type' => 'int', 'min' => 1, 'max' => 1000],
        'rate_comments_per_hour' => ['type' => 'int', 'min' => 1, 'max' => 10000],
        'rate_stories_per_hour' => ['type' => 'int', 'min' => 1, 'max' => 1000],
        'rate_profile_changes_per_hour' => ['type' => 'int', 'min' => 1, 'max' => 1000],
        'duplicate_window_hours' => ['type' => 'int', 'min' => 1, 'max' => 720],
        'duplicate_max' => ['type' => 'int', 'min' => 1, 'max' => 100],
        'max_links_per_text' => ['type' => 'int', 'min' => 0, 'max' => 50],
        'new_account_link_hours' => ['type' => 'int', 'min' => 0, 'max' => 720],
        'blocked_domains' => ['type' => 'domains'],
        'allowed_domains' => ['type' => 'domains'],
        'retention_rejected_days' => ['type' => 'int', 'min' => 1, 'max' => 3650],
        'retention_results_days' => ['type' => 'int', 'min' => 7, 'max' => 3650],
        'retention_audit_days' => ['type' => 'int', 'min' => 90, 'max' => 3650],
        'retention_api_calls_days' => ['type' => 'int', 'min' => 1, 'max' => 365],
        'critical_reviewer_ids' => ['type' => 'admins'],
        'contact_email' => ['type' => 'email'],
    ];

    public function __construct(private readonly SafetyShield $shield)
    {
    }

    /**
     * Uloží odeslané klíče (sekce formuláře). Nejdřív se ověří všechny, pak se zapíšou změněné.
     * Checkbox, který ve formuláři chybí, znamená false — proto se posílá seznam klíčů sekce v $keys.
     *
     * @param list<string> $keys klíče, které formulář obsahoval
     * @param array<string, mixed> $input
     * @return list<string> změněné klíče
     */
    public function update(array $keys, array $input, int $actorId): array
    {
        $this->shield->assertAdmin($actorId);
        $settings = $this->shield->settings();
        $current = $settings->all();
        $values = [];
        foreach ($keys as $key) {
            if (!isset(self::SCHEMA[$key])) {
                throw new InvalidArgumentException('Neznámé nastavení: ' . $key);
            }
            $values[$key] = $this->parse($key, $input[$key] ?? null);
        }
        $merged = array_merge($current, $values);
        if ((float) $merged['report_hide_weight'] < (float) $merged['report_review_weight']) {
            throw new InvalidArgumentException('Váha pro skrytí obsahu nesmí být menší než váha pro ruční kontrolu.');
        }
        if ((int) $merged['backoff_max_seconds'] < (int) $merged['backoff_base_seconds']) {
            throw new InvalidArgumentException('Maximální odstup opakování nesmí být kratší než základní.');
        }
        if ((int) $merged['rate_comments_per_hour'] < (int) $merged['rate_comments_per_minute']) {
            throw new InvalidArgumentException('Limit komentářů za hodinu nesmí být nižší než za minutu.');
        }
        $changed = [];
        foreach ($values as $key => $value) {
            if (self::same($current[$key] ?? null, $value)) {
                continue;
            }
            $settings->set($key, $value, $actorId);
            $this->shield->audit()->record($actorId, 'settings.update', 'setting', $key, self::show($current[$key] ?? null), self::show($value));
            $changed[] = $key;
        }
        if ($changed !== []) {
            $this->shield->forgetCaches();
        }
        if (array_intersect($changed, ['strike_expiry_steps', 'strike_history_days']) !== []) {
            // Nová platnost platí i pro prohřešky, které už hráči mají.
            $this->shield->strikes()->recomputeExpiry($actorId);
            $this->shield->strikes()->expire();
        }

        return $changed;
    }

    /**
     * Pravidlo jedné kategorie.
     *
     * @param array<string, mixed> $input
     */
    public function updateRule(string $category, array $input, int $actorId): bool
    {
        $this->shield->assertAdmin($actorId);
        $db = $this->shield->social();
        $old = $db->fetch('SELECT * FROM moderation_rules WHERE category = ?', [$category]);
        if ($old === null) {
            throw new InvalidArgumentException('Kategorie neexistuje.');
        }
        $threshold = static function (mixed $value, string $label): ?float {
            $value = trim(str_replace(',', '.', (string) $value));
            if ($value === '') {
                return null;
            }
            if (!is_numeric($value) || (float) $value < 0 || (float) $value > 1) {
                throw new InvalidArgumentException($label . ' musí být číslo 0–1 (nebo prázdné).');
            }

            return round((float) $value, 4);
        };
        $review = $threshold($input['review_threshold'] ?? '', 'Práh ruční kontroly');
        $reject = $threshold($input['reject_threshold'] ?? '', 'Práh zamítnutí');
        if ($review !== null && $reject !== null && $review > $reject) {
            throw new InvalidArgumentException('Práh ruční kontroly nesmí být vyšší než práh zamítnutí.');
        }
        $severity = (string) ($input['severity'] ?? '');
        if (!in_array($severity, ['LOW', 'MEDIUM', 'HIGH', 'CRITICAL'], true)) {
            throw new InvalidArgumentException('Neplatná závažnost.');
        }
        $action = (string) ($input['action'] ?? '');
        if (!in_array($action, ['reject', 'review', 'allow'], true)) {
            throw new InvalidArgumentException('Neplatná akce.');
        }
        if ($category === 'sexual/minors' && ($action !== 'reject' || empty($input['enabled']))) {
            // Ochrana dětí se vypnout ani zmírnit nedá (kritický postup, karanténa).
            throw new InvalidArgumentException('Kategorie sexual/minors musí zůstat zapnutá s akcí „zamítnout“.');
        }
        $row = [
            'enabled' => !empty($input['enabled']) ? 1 : 0,
            'review_threshold' => $review,
            'reject_threshold' => $reject,
            'severity' => $severity,
            'action' => $action,
            'strike' => !empty($input['strike']) ? 1 : 0,
            'darts_context' => !empty($input['darts_context']) ? 1 : 0,
        ];
        $oldComparable = [
            'enabled' => (int) $old['enabled'],
            'review_threshold' => $old['review_threshold'] === null ? null : round((float) $old['review_threshold'], 4),
            'reject_threshold' => $old['reject_threshold'] === null ? null : round((float) $old['reject_threshold'], 4),
            'severity' => (string) $old['severity'],
            'action' => (string) $old['action'],
            'strike' => (int) $old['strike'],
            'darts_context' => (int) $old['darts_context'],
        ];
        if ($oldComparable === $row) {
            return false;
        }
        $db->update('moderation_rules', $row + ['updated_by' => $actorId], 'category = :cat', ['cat' => $category]);
        $this->shield->audit()->record($actorId, 'rule.update', 'rule', $category, self::show($oldComparable), self::show($row));
        $this->shield->settings()->bumpVersion($actorId);
        $this->shield->forgetCaches();

        return true;
    }

    private function parse(string $key, mixed $raw): mixed
    {
        $def = self::SCHEMA[$key];
        $label = '„' . $key . '“';

        switch ($def['type']) {
            case 'bool':
                return !empty($raw) && $raw !== '0';
            case 'enum':
                if (!in_array((string) $raw, $def['values'], true)) {
                    throw new InvalidArgumentException('Neplatná hodnota ' . $label . '.');
                }

                return (string) $raw;
            case 'int':
                $value = trim((string) $raw);
                if (!preg_match('/^-?\d+$/', $value) || (int) $value < $def['min'] || (int) $value > $def['max']) {
                    throw new InvalidArgumentException($label . ' musí být celé číslo ' . $def['min'] . '–' . $def['max'] . '.');
                }

                return (int) $value;
            case 'float':
                $value = trim(str_replace(',', '.', (string) $raw));
                if (!is_numeric($value) || (float) $value < $def['min'] || (float) $value > $def['max']) {
                    throw new InvalidArgumentException($label . ' musí být číslo ' . $def['min'] . '–' . $def['max'] . '.');
                }

                return round((float) $value, 4);
            case 'model':
                $value = trim((string) $raw);
                if (!preg_match('/^[a-z0-9][a-z0-9._-]{0,63}$/', $value)) {
                    throw new InvalidArgumentException('Neplatný název modelu.');
                }

                return $value;
            case 'email':
                $value = trim((string) $raw);
                if (mb_strlen($value) > 191 || filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                    throw new InvalidArgumentException('Neplatný kontaktní e-mail.');
                }

                return $value;
            case 'languages':
                $list = array_values(array_unique(array_map('strval', is_array($raw) ? $raw : [])));
                if (array_diff($list, self::LANGUAGES) !== []) {
                    throw new InvalidArgumentException('Neplatný jazyk filtru.');
                }
                if ($list === []) {
                    throw new InvalidArgumentException('Vyber aspoň jeden jazyk filtru.');
                }

                return array_values(array_intersect(self::LANGUAGES, $list));
            case 'domains':
                $out = [];
                foreach (preg_split('/[\s,]+/', strtolower((string) $raw)) ?: [] as $domain) {
                    $domain = (string) preg_replace(['~^[a-z][a-z0-9+.-]*://~', '~[/?#].*$~', '~:\d+$~', '~^www\.~'], '', trim($domain));
                    if ($domain === '') {
                        continue;
                    }
                    if (!preg_match('/^(?=.{3,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $domain)) {
                        throw new InvalidArgumentException('Neplatná doména: ' . mb_substr($domain, 0, 60));
                    }
                    $out[$domain] = true;
                }
                if (count($out) > 500) {
                    throw new InvalidArgumentException('Nejvýš 500 domén.');
                }

                return array_keys($out);
            case 'admins':
                $ids = [];
                foreach (preg_split('/[\s,;]+/', (string) $raw) ?: [] as $part) {
                    if ($part === '') {
                        continue;
                    }
                    if (!ctype_digit($part)) {
                        throw new InvalidArgumentException('ID kritických recenzentů musí být čísla oddělená čárkou.');
                    }
                    $ids[(int) $part] = true;
                }
                $ids = array_keys($ids);
                foreach ($ids as $id) {
                    $user = $this->shield->main()->fetch('SELECT role, status FROM users WHERE id = ?', [$id]);
                    if ($user === null || $user['role'] !== 'admin' || $user['status'] !== 'active') {
                        throw new InvalidArgumentException('Uživatel #' . $id . ' není aktivní administrátor.');
                    }
                }
                sort($ids);

                return $ids;
            case 'days':
                $days = [];
                foreach (preg_split('/[\s,;]+/', trim((string) $raw)) ?: [] as $part) {
                    if ($part === '') {
                        continue;
                    }
                    if (!ctype_digit($part) || (int) $part > 3650) {
                        throw new InvalidArgumentException('Platnost prohřešků: dny 0–3650 oddělené čárkou (0 = trvale).');
                    }
                    $days[] = (int) $part;
                }
                if ($days === [] || count($days) > 10) {
                    throw new InvalidArgumentException('Platnost prohřešků musí mít 1–10 kroků.');
                }

                return $days;
            case 'ladder':
                $steps = [];
                $allowed = array_values(array_diff(StrikeService::RESTRICTION_TYPES, ['permanent_ban']));
                foreach (is_array($raw) ? $raw : [] as $step) {
                    $type = (string) ($step['type'] ?? '');
                    if ($type === '') {
                        continue;
                    }
                    if (!in_array($type, $allowed, true)) {
                        // Permanentní ban nikdy automaticky (ani přes žebříček).
                        throw new InvalidArgumentException('Neplatná sankce v žebříčku strikes.');
                    }
                    $hours = trim((string) ($step['hours'] ?? '0'));
                    if (!ctype_digit($hours === '' ? '0' : $hours) || (int) $hours > 8760) {
                        throw new InvalidArgumentException('Délka sankce v žebříčku: 0–8760 hodin.');
                    }
                    if (in_array($type, ['publish_ban', 'suspension'], true) && (int) $hours < 1) {
                        throw new InvalidArgumentException('Zákaz publikování a pozastavení v žebříčku musí mít délku aspoň 1 hodinu.');
                    }
                    $steps[] = ['type' => $type, 'hours' => in_array($type, ['publish_ban', 'suspension'], true) ? (int) $hours : 0];
                }
                if ($steps === [] || count($steps) > 10) {
                    throw new InvalidArgumentException('Žebříček strikes musí mít 1–10 kroků.');
                }

                return $steps;
        }

        throw new InvalidArgumentException('Neznámý typ nastavení.');
    }

    private static function same(mixed $a, mixed $b): bool
    {
        if (is_float($a) || is_float($b) || (is_int($a) && is_float($b))) {
            return is_numeric($a) && is_numeric($b) && abs((float) $a - (float) $b) < 1e-9;
        }

        return json_encode($a) === json_encode($b);
    }

    private static function show(mixed $value): string
    {
        return mb_substr((string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 255);
    }
}
