<?php

declare(strict_types=1);

namespace App\Social;

use InvalidArgumentException;

/** Kontrola toho, co aplikace posílá do Dartiqo Social. */
final class SocialPayload
{
    public const KINDS = ['text', 'moment', 'photo', 'match'];
    public const REPORT_REASONS = ['spam', 'abuse', 'inappropriate', 'other'];
    public const MAX_BODY = 2000;
    public const MAX_COMMENT = 1000;

    public static function isUuid(string $value): bool
    {
        return (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $value);
    }

    /**
     * Příspěvek bez fotky a bez údajů Momentu (ty doplní server).
     *
     * @param array<string, mixed> $input
     * @return array{kind: string, body: string, moment_id: ?string, match: ?array<string, mixed>}
     */
    public static function post(array $input): array
    {
        $kind = (string) ($input['kind'] ?? '');
        if (!in_array($kind, self::KINDS, true)) {
            throw new InvalidArgumentException('Neznámý druh příspěvku.');
        }
        $body = self::text($input['body'] ?? '', self::MAX_BODY, 'Text příspěvku');
        if ($kind === 'text' && $body === '') {
            throw new InvalidArgumentException('Napiš text příspěvku.');
        }

        $momentId = null;
        if ($kind === 'moment') {
            $momentId = strtolower((string) ($input['momentId'] ?? ''));
            if (!self::isUuid($momentId)) {
                throw new InvalidArgumentException('Chybí Moment ke sdílení.');
            }
        }

        $match = null;
        if ($kind === 'match') {
            $raw = $input['match'] ?? null;
            if (is_string($raw)) {
                $raw = json_decode($raw, true);
            }
            if (!is_array($raw)) {
                throw new InvalidArgumentException('Chybí údaje zápasu.');
            }
            $match = self::match($raw);
        }

        return ['kind' => $kind, 'body' => $body, 'moment_id' => $momentId, 'match' => $match];
    }

    public static function comment(mixed $body): string
    {
        $text = self::text($body, self::MAX_COMMENT, 'Komentář');
        if ($text === '') {
            throw new InvalidArgumentException('Komentář je prázdný.');
        }

        return $text;
    }

    /** @return array{reason: string, note: string} */
    public static function report(array $input): array
    {
        $reason = (string) ($input['reason'] ?? '');
        if (!in_array($reason, self::REPORT_REASONS, true)) {
            throw new InvalidArgumentException('Vyber důvod nahlášení.');
        }

        return ['reason' => $reason, 'note' => self::text($input['note'] ?? '', 500, 'Poznámka')];
    }

    /**
     * Karta dohraného zápasu. Ukládá se jen to, co karta zobrazuje.
     *
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public static function match(array $raw): array
    {
        $title = self::text($raw['title'] ?? '', 160, 'Název zápasu');
        if ($title === '') {
            throw new InvalidArgumentException('Zápas nemá název.');
        }
        $players = $raw['players'] ?? null;
        if (!is_array($players) || count($players) < 1 || count($players) > 8) {
            throw new InvalidArgumentException('Zápas musí mít 1 až 8 hráčů.');
        }
        $clean = [];
        foreach (array_values($players) as $player) {
            if (!is_array($player)) {
                throw new InvalidArgumentException('Neplatný hráč zápasu.');
            }
            $name = self::text($player['name'] ?? '', 80, 'Jméno hráče');
            if ($name === '') {
                throw new InvalidArgumentException('Hráč zápasu nemá jméno.');
            }
            $clean[] = [
                'name' => $name,
                'score' => self::int($player['score'] ?? 0, 0, 999),
                'average' => self::number($player['average'] ?? null, 0, 180),
                'winner' => (bool) ($player['winner'] ?? false),
            ];
        }
        $playedAt = (string) ($raw['playedAt'] ?? '');
        $time = strtotime($playedAt);

        return [
            'id' => self::isUuid(strtolower((string) ($raw['id'] ?? ''))) ? strtolower((string) $raw['id']) : null,
            'title' => $title,
            'mode' => self::text($raw['mode'] ?? '', 60, 'Režim'),
            'playedAt' => $time === false ? null : gmdate('Y-m-d\TH:i:s\Z', $time),
            'scoreLabel' => self::text($raw['scoreLabel'] ?? '', 40, 'Skóre'),
            'players' => $clean,
            'highestCheckout' => self::int($raw['highestCheckout'] ?? 0, 0, 170) ?: null,
            'oneEighties' => self::int($raw['oneEighties'] ?? 0, 0, 999),
        ];
    }

    private static function text(mixed $value, int $max, string $label): string
    {
        if (!is_scalar($value)) {
            throw new InvalidArgumentException("{$label} musí být text.");
        }
        $text = trim(preg_replace('/\R{3,}/u', "\n\n", str_replace("\r\n", "\n", (string) $value)) ?? '');
        if (!mb_check_encoding($text, 'UTF-8')) {
            throw new InvalidArgumentException("{$label} není platný text.");
        }
        if (mb_strlen($text) > $max) {
            throw new InvalidArgumentException("{$label} může mít nejvýše {$max} znaků.");
        }

        return $text;
    }

    private static function int(mixed $value, int $min, int $max): int
    {
        return is_numeric($value) ? max($min, min($max, (int) $value)) : $min;
    }

    private static function number(mixed $value, float $min, float $max): ?float
    {
        return is_numeric($value) ? round(max($min, min($max, (float) $value)), 2) : null;
    }
}
