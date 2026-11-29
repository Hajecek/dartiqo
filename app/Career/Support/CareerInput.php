<?php

declare(strict_types=1);

namespace App\Career\Support;

/** Validace vstupů kariéry. Vše od klienta prochází tudy; neznámé klíče se ignorují. */
final class CareerInput
{
    public const DIFFICULTIES = ['easy', 'normal', 'hard', 'legend'];
    public const CAREER_TYPES = ['realistic', 'sandbox'];
    public const START_LEVELS = ['amateur', 'regional', 'qschool', 'tour_card'];
    public const ABILITY_MODES = ['dartiqo_stats', 'beginner', 'advanced', 'professional', 'custom'];
    public const AVATARS = ['dart', 'target', 'flame', 'crown', 'bolt', 'star', 'account'];
    public const MIN_SEASON = 2026;
    public const MAX_SEASON = 2035;
    public const ADVANCE_MODES = ['day', 'next_event', 'next_tournament', 'until'];
    /** Nejdelší jednorázový posun – delší období se simuluje po částech. */
    public const MAX_ADVANCE_DAYS = 400;

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public static function creation(array $raw): array
    {
        $errors = [];
        $text = static function (string $key, int $max, bool $required) use ($raw, &$errors): ?string {
            $value = $raw[$key] ?? null;
            $value = is_scalar($value) ? trim(preg_replace('/\s+/u', ' ', (string) $value) ?? '') : '';
            if ($value === '') {
                if ($required) {
                    $errors[$key] = 'Vyplň tento údaj.';
                }

                return null;
            }
            if (mb_strlen($value) > $max) {
                $errors[$key] = "Nejvýše {$max} znaků.";
            }
            if (preg_match('/[\x00-\x1F\x7F<>]/u', $value)) {
                $errors[$key] = 'Obsahuje nepovolené znaky.';
            }

            return $value;
        };
        $choice = static function (string $key, array $allowed, ?string $default = null) use ($raw, &$errors): string {
            $value = $raw[$key] ?? $default;
            if (!is_string($value) || !in_array($value, $allowed, true)) {
                $errors[$key] = 'Vyber jednu z možností.';

                return (string) ($default ?? $allowed[0]);
            }

            return $value;
        };

        $out = [
            'first_name' => $text('first_name', 80, true),
            'last_name' => $text('last_name', 80, true),
            'nickname' => $text('nickname', 80, false),
            'name' => $text('name', 80, false),
            'hand' => $choice('hand', ['right', 'left'], 'right'),
            'avatar' => $choice('avatar', self::AVATARS, 'dart'),
            'difficulty' => $choice('difficulty', self::DIFFICULTIES, 'normal'),
            'career_type' => $choice('career_type', self::CAREER_TYPES, 'realistic'),
            'start_level' => $choice('start_level', self::START_LEVELS, 'amateur'),
            'ability_mode' => $choice('ability_mode', self::ABILITY_MODES, 'beginner'),
        ];

        $country = strtoupper(trim((string) ($raw['country'] ?? '')));
        if (!preg_match('/^[A-Z]{3}$/', $country)) {
            $errors['country'] = 'Zadej třípísmenný kód země (např. CZE).';
        }
        $out['country'] = $country;

        $season = filter_var($raw['start_season'] ?? self::MIN_SEASON, FILTER_VALIDATE_INT);
        if ($season === false || $season < self::MIN_SEASON || $season > self::MAX_SEASON) {
            $errors['start_season'] = 'Sezóna musí být mezi ' . self::MIN_SEASON . ' a ' . self::MAX_SEASON . '.';
            $season = self::MIN_SEASON;
        }
        $out['start_season'] = $season;

        // Datum narození, nebo věk vůči začátku herní sezóny (nikdy vůči reálnému dnešku).
        $birth = trim((string) ($raw['birth_date'] ?? ''));
        $age = $raw['age'] ?? null;
        $seasonStart = sprintf('%04d-01-01', $season);
        if ($birth !== '') {
            if (GameDate::parse($birth) === null) {
                $errors['birth_date'] = 'Neplatné datum narození.';
            } else {
                $years = GameDate::ageOn($birth, $seasonStart);
                if ($years === null || $years < 14 || $years > 80) {
                    $errors['birth_date'] = 'Na začátku sezóny musí být hráči 14 až 80 let.';
                }
            }
            $out['birth_date'] = $birth;
        } elseif ($age !== null && $age !== '') {
            $years = filter_var($age, FILTER_VALIDATE_INT);
            if ($years === false || $years < 14 || $years > 80) {
                $errors['age'] = 'Věk 14 až 80 let.';
                $years = 20;
            }
            $out['birth_date'] = sprintf('%04d-07-01', $season - $years - 1);
        } else {
            $errors['age'] = 'Zadej věk nebo datum narození.';
            $out['birth_date'] = null;
        }

        $out['custom'] = null;
        if ($out['ability_mode'] === 'custom') {
            $custom = is_array($raw['custom'] ?? null) ? $raw['custom'] : [];
            $ranges = [
                'three_dart_average' => [20, 115],
                'first9_average' => [20, 125],
                'checkout_pct' => [5, 60],
            ];
            foreach ($ranges as $key => [$min, $max]) {
                $value = filter_var($custom[$key] ?? null, FILTER_VALIDATE_FLOAT);
                if ($value === false || $value < $min || $value > $max) {
                    $errors['custom.' . $key] = "Hodnota {$min}–{$max}.";
                    $value = $min;
                }
                $out['custom'][$key] = round((float) $value, 2);
            }
        }

        $key = $raw['idempotency_key'] ?? null;
        $out['creation_key'] = is_string($key) && preg_match('/^[A-Za-z0-9_-]{8,80}$/', $key) ? $key : null;

        if ($errors !== []) {
            throw CareerException::validation($errors);
        }
        $out['name'] ??= trim($out['first_name'] . ' ' . $out['last_name']);

        return $out;
    }

    /**
     * @param array<string, mixed> $raw
     * @return array{mode:string,until:?string}
     */
    public static function advance(array $raw): array
    {
        $mode = $raw['mode'] ?? 'next_event';
        if (!is_string($mode) || !in_array($mode, self::ADVANCE_MODES, true)) {
            throw CareerException::validation(['mode' => 'Neznámý způsob posunu času.']);
        }
        $until = null;
        if ($mode === 'until') {
            $until = is_string($raw['until'] ?? null) ? $raw['until'] : '';
            if (GameDate::parse($until) === null) {
                throw CareerException::validation(['until' => 'Zadej platné datum.']);
            }
        }

        return ['mode' => $mode, 'until' => $until];
    }

    public static function name(mixed $raw): string
    {
        $value = is_scalar($raw) ? trim(preg_replace('/\s+/u', ' ', (string) $raw) ?? '') : '';
        if ($value === '' || mb_strlen($value) > 80 || preg_match('/[\x00-\x1F\x7F<>]/u', $value)) {
            throw CareerException::validation(['name' => 'Název 1–80 znaků bez speciálních znaků.']);
        }

        return $value;
    }

    public static function choice(mixed $raw): string
    {
        if (!is_string($raw) || !preg_match('/^[a-z_]{2,30}$/', $raw)) {
            throw CareerException::validation(['choice' => 'Neplatná volba.']);
        }

        return $raw;
    }

    public static function expectedVersion(mixed $raw): ?int
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        $value = filter_var($raw, FILTER_VALIDATE_INT);
        if ($value === false || $value < 1) {
            throw CareerException::validation(['expected_version' => 'Neplatná verze stavu.']);
        }

        return $value;
    }

    public static function idempotencyKey(mixed $raw): ?string
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        if (!is_string($raw) || !preg_match('/^[A-Za-z0-9_-]{8,80}$/', $raw)) {
            throw CareerException::validation(['idempotency_key' => 'Neplatný klíč požadavku.']);
        }

        return $raw;
    }
}
