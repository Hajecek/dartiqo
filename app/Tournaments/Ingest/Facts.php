<?php

declare(strict_types=1);

namespace App\Tournaments\Ingest;

use App\Tournaments\Support\Text;
use InvalidArgumentException;

/**
 * Fakta o turnaji: JSON schéma pro strukturovaný výstup modelu a serverová validace.
 * Co nejde ověřit nebo je mimo formát, se uloží jako null; nic se nedomýšlí.
 */
final class Facts
{
    public const DART_TYPES = ['STEEL', 'SOFT', 'BOTH', 'UNKNOWN'];
    public const CATEGORIES = ['open' => 'Open Tournament', 'amateur' => 'Amateur Tournament', 'local' => 'Local Tournament',
        'regional_championship' => 'Regional Championship', 'national_championship' => 'National Championship', 'international' => 'International Tournament',
        'league_event' => 'League Event', 'ranking' => 'Ranking Tournament', 'qualifier' => 'Qualifier', 'masters' => 'Masters', 'cup' => 'Cup',
        'charity' => 'Charity Tournament', 'youth' => 'Youth Tournament', 'women' => "Women's Tournament", 'doubles' => 'Doubles Tournament', 'team' => 'Team Tournament'];
    public const AVAILABILITY = ['open', 'qualified', 'invite', 'unknown'];
    public const EVENT_STATUS = ['scheduled', 'cancelled', 'postponed', 'unknown'];

    /** Pole turnaje, která fakta plní (a která umí sloučení, změny a zámky). */
    public const FIELDS = ['title', 'description', 'dart_type', 'category', 'game_format', 'rules', 'start_date', 'end_date', 'start_time',
        'registration_time', 'registration_deadline', 'timezone', 'country_code', 'region', 'district', 'city', 'venue_name', 'street',
        'postal_code', 'lat', 'lng', 'organizer_name', 'website_url', 'contact_public', 'registration_url', 'entry_fee', 'currency',
        'max_players', 'prize_money', 'availability'];

    /** Pole, jejichž změna se hráčům hlásí (čas, místo, zrušení). */
    public const NOTIFY_FIELDS = ['start_date', 'start_time', 'venue_name', 'street', 'city'];

    /** @return array<string, mixed> JSON schéma jednoho turnaje (strict: všechna pole povinná, null když chybí) */
    public static function schema(): array
    {
        $s = ['type' => ['string', 'null']];
        $n = ['type' => ['number', 'null']];
        $i = ['type' => ['integer', 'null']];
        $props = [
            'title' => ['type' => 'string', 'description' => 'Název turnaje přesně podle zdroje.'],
            'description' => $s + ['description' => 'Vlastní věcné shrnutí do 300 znaků, ne kopie textu zdroje.'],
            'dart_type' => ['type' => 'string', 'enum' => self::DART_TYPES, 'description' => 'STEEL (klasické/ocelové), SOFT (elektronické), BOTH, nebo UNKNOWN když zdroj typ neuvádí.'],
            'category' => ['type' => ['string', 'null'], 'enum' => [...array_keys(self::CATEGORIES), null]],
            'game_format' => $s + ['description' => 'Např. 501 DO, skupiny + pavouk.'],
            'rules' => $s,
            'start_date' => $s + ['description' => 'YYYY-MM-DD, jen když ho zdroj výslovně uvádí.'],
            'end_date' => $s + ['description' => 'YYYY-MM-DD u vícedenních turnajů, jinak null.'],
            'start_time' => $s + ['description' => 'HH:MM začátku hry. Pokud zdroj uvádí jen čas registrace/prezence, dej null.'],
            'registration_time' => $s + ['description' => 'HH:MM začátku registrace/prezence.'],
            'registration_deadline' => $s + ['description' => 'YYYY-MM-DD nebo YYYY-MM-DDTHH:MM uzávěrky přihlášek.'],
            'country_code' => $s + ['description' => 'ISO 3166-1 alpha-2, např. CZ, SK.'],
            'region' => $s + ['description' => 'Kraj.'],
            'district' => $s + ['description' => 'Okres.'],
            'city' => $s,
            'venue_name' => $s + ['description' => 'Název místa konání (hospoda, klub, hala).'],
            'street' => $s + ['description' => 'Ulice a číslo popisné.'],
            'postal_code' => $s,
            'organizer_name' => $s,
            'website_url' => $s,
            'contact_public' => $s + ['description' => 'Jen kontakt zveřejněný pořadatelem k propagaci turnaje (web, e-mail nebo telefon klubu).'],
            'registration_url' => $s,
            'entry_fee' => $n + ['description' => 'Startovné jako číslo, jen když je uvedené.'],
            'currency' => $s + ['description' => 'ISO 4217, např. CZK, EUR.'],
            'max_players' => $i,
            'prize_money' => $s + ['description' => 'Krátce, např. „10 000 Kč pro první 4“.'],
            'availability' => ['type' => 'string', 'enum' => self::AVAILABILITY, 'description' => 'open = může přijít kdokoli; qualified = jen kvalifikovaní/profesionálové; invite = na pozvání.'],
            'event_status' => ['type' => 'string', 'enum' => self::EVENT_STATUS, 'description' => 'cancelled/postponed jen když zdroj zrušení či odklad výslovně uvádí.'],
            'source_url' => ['type' => 'string', 'description' => 'Přímá URL stránky, ze které údaje pocházejí.'],
            'confidence' => ['type' => 'number', 'description' => '0–1: jak jistě údaje ze zdroje odpovídají jedné konkrétní akci.'],
        ];

        return ['type' => 'object', 'additionalProperties' => false, 'properties' => $props, 'required' => array_keys($props)];
    }

    /** @return array<string, mixed> schéma odpovědi: seznam turnajů + nové zdroje */
    public static function listSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => [
                'tournaments' => ['type' => 'array', 'items' => self::schema()],
                'sources' => ['type' => 'array', 'description' => 'Weby nebo FB stránky, které pravidelně zveřejňují šipkové turnaje.', 'items' => [
                    'type' => 'object', 'additionalProperties' => false,
                    'properties' => ['name' => ['type' => 'string'], 'url' => ['type' => 'string'], 'kind' => ['type' => 'string', 'enum' => ['website', 'calendar', 'rss', 'facebook_page', 'organization', 'other']]],
                    'required' => ['name', 'url', 'kind'],
                ]],
            ],
            'required' => ['tournaments', 'sources'],
        ];
    }

    /**
     * Ověří a znormalizuje fakta. Vyhodí InvalidArgumentException, když chybí název.
     *
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public static function normalize(array $raw, ?string $fallbackUrl = null, string $tz = 'Europe/Prague'): array
    {
        $title = Text::clean($raw['title'] ?? null, 190);
        if ($title === null || mb_strlen($title) < 4) {
            throw new InvalidArgumentException('Chybí název turnaje.');
        }
        $f = array_fill_keys(self::FIELDS, null);
        $f['title'] = $title;
        $f['description'] = Text::clean($raw['description'] ?? null, 600);
        $type = strtoupper((string) ($raw['dart_type'] ?? 'UNKNOWN'));
        $f['dart_type'] = in_array($type, self::DART_TYPES, true) ? $type : 'UNKNOWN';
        $cat = is_string($raw['category'] ?? null) ? strtolower($raw['category']) : null;
        $f['category'] = isset(self::CATEGORIES[$cat ?? '']) ? $cat : null;
        $f['game_format'] = Text::clean($raw['game_format'] ?? null, 190);
        $f['rules'] = Text::clean($raw['rules'] ?? null, 2000);
        $f['start_date'] = self::date($raw['start_date'] ?? null);
        $f['end_date'] = self::date($raw['end_date'] ?? null);
        if ($f['end_date'] !== null && ($f['start_date'] === null || $f['end_date'] < $f['start_date'] || (strtotime($f['end_date']) - strtotime($f['start_date'])) > 31 * 86400)) {
            $f['end_date'] = null;
        }
        if ($f['end_date'] === $f['start_date']) {
            $f['end_date'] = null;
        }
        $f['start_time'] = self::time($raw['start_time'] ?? null);
        $f['registration_time'] = self::time($raw['registration_time'] ?? null);
        $f['registration_deadline'] = self::deadline($raw['registration_deadline'] ?? null);
        $f['timezone'] = in_array($raw['timezone'] ?? null, \DateTimeZone::listIdentifiers(), true) ? $raw['timezone'] : $tz;
        $cc = strtoupper((string) ($raw['country_code'] ?? ''));
        $f['country_code'] = preg_match('/^[A-Z]{2}$/', $cc) === 1 ? $cc : null;
        foreach (['region' => 96, 'district' => 96, 'city' => 96, 'venue_name' => 190, 'street' => 190, 'organizer_name' => 190, 'prize_money' => 190] as $k => $max) {
            $f[$k] = Text::clean($raw[$k] ?? null, $max);
        }
        $pc = Text::clean($raw['postal_code'] ?? null, 16);
        $f['postal_code'] = $pc !== null && preg_match('/^[A-Z0-9 \-]{3,10}$/i', $pc) === 1 ? $pc : null;
        $lat = $raw['lat'] ?? null;
        $lng = $raw['lng'] ?? null;
        if (is_numeric($lat) && is_numeric($lng) && abs((float) $lat) <= 90 && abs((float) $lng) <= 180 && !((float) $lat === 0.0 && (float) $lng === 0.0)) {
            $f['lat'] = round((float) $lat, 6);
            $f['lng'] = round((float) $lng, 6);
        }
        $f['website_url'] = self::url($raw['website_url'] ?? null);
        $f['registration_url'] = self::url($raw['registration_url'] ?? null);
        $f['contact_public'] = self::contact($raw['contact_public'] ?? null);
        $fee = $raw['entry_fee'] ?? null;
        $f['entry_fee'] = is_numeric($fee) && (float) $fee >= 0 && (float) $fee < 100000 ? round((float) $fee, 2) : null;
        $cur = strtoupper((string) ($raw['currency'] ?? ''));
        $f['currency'] = preg_match('/^[A-Z]{3}$/', $cur) === 1 ? $cur : ($f['entry_fee'] !== null ? self::defaultCurrency($f['country_code']) : null);
        $max = $raw['max_players'] ?? null;
        $f['max_players'] = is_numeric($max) && (int) $max > 1 && (int) $max <= 5000 ? (int) $max : null;
        $avail = (string) ($raw['availability'] ?? 'unknown');
        $f['availability'] = in_array($avail, self::AVAILABILITY, true) ? $avail : 'unknown';
        $status = (string) ($raw['event_status'] ?? 'unknown');
        $f['event_status'] = in_array($status, self::EVENT_STATUS, true) ? $status : 'unknown';
        $f['source_url'] = self::url($raw['source_url'] ?? null) ?? self::url($fallbackUrl);
        $conf = $raw['confidence'] ?? null;
        $f['confidence'] = is_numeric($conf) ? max(0.0, min(1.0, round((float) $conf, 3))) : null;

        return $f;
    }

    public static function date(mixed $value): ?string
    {
        if (!is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', trim($value), $m) !== 1) {
            return null;
        }
        if (!checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || (int) $m[1] < 2020 || (int) $m[1] > 2100) {
            return null;
        }

        return trim($value);
    }

    public static function time(mixed $value): ?string
    {
        if (!is_string($value) || preg_match('/^([01]?\d|2[0-3])[:.]([0-5]\d)$/', trim($value), $m) !== 1) {
            return null;
        }

        return sprintf('%02d:%02d', (int) $m[1], (int) $m[2]);
    }

    private static function deadline(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $v = trim($value);
        if (self::date($v) !== null) {
            return $v . ' 23:59:00';
        }
        if (preg_match('/^(\d{4}-\d{2}-\d{2})[T ](\d{1,2}:\d{2})/', $v, $m) === 1 && self::date($m[1]) !== null && self::time($m[2]) !== null) {
            return $m[1] . ' ' . self::time($m[2]) . ':00';
        }

        return null;
    }

    public static function url(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $v = trim($value);
        if (mb_strlen($v) > 500 || preg_match('#^https?://[^\s<>"]+$#i', $v) !== 1 || filter_var($v, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        return $v;
    }

    /** Veřejný kontakt organizátora: web, e-mail nebo telefon; nic jiného (jména, adresy osob) se neukládá. */
    private static function contact(mixed $value): ?string
    {
        $v = Text::clean($value, 190);
        if ($v === null) {
            return null;
        }
        if (filter_var($v, FILTER_VALIDATE_EMAIL) || self::url($v) !== null || preg_match('/^\+?[0-9 ()\-]{9,20}$/', $v) === 1) {
            return $v;
        }

        return null;
    }

    public static function defaultCurrency(?string $country): ?string
    {
        return match ($country) {
            'CZ' => 'CZK', 'SK', 'AT', 'DE' => 'EUR', 'PL' => 'PLN', 'HU' => 'HUF', default => null,
        };
    }
}
