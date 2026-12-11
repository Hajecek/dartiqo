<?php

declare(strict_types=1);

namespace App\Social\Types;

use InvalidArgumentException;

/** Úspěch: tréninkový, kariérní nebo rekord. Starší aplikace ho vidí jako zástupný text. */
final class AchievementType extends AbstractType
{
    /**
     * Klíče rekordů a rozsah jejich hodnot podle pravidel hry.
     * Appka má stejnou tabulku u katalogu PlayerRecord (PlayerStats.swift).
     */
    private const RECORDS = [
        'match-average' => [0, 180],
        'best-visit' => [1, 180],
        'highest-checkout' => [2, 180],
        'leg-darts' => [1, 200],
    ];

    public function kind(): string
    {
        return 'achievement';
    }

    public function validate(array $input, string $body): array
    {
        $raw = $input['achievement'] ?? null;
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }
        if (!is_array($raw)) {
            throw new InvalidArgumentException('Chybí údaje úspěchu.');
        }
        $source = $raw['source'] ?? null;
        if (!in_array($source, ['training', 'career', 'record'], true)) {
            throw new InvalidArgumentException('Neznámý zdroj úspěchu.');
        }
        $key = $raw['key'] ?? null;
        $title = self::text($raw['title'] ?? null);
        $detail = self::text($raw['detail'] ?? null);
        $value = $raw['value'] ?? null;
        $date = $raw['date'] ?? null;
        if (!is_string($key) || preg_match('/^[a-z0-9_:-]{1,120}$/', $key) !== 1
            || $title === '' || mb_strlen($title) > 80 || mb_strlen($detail) > 160
            || ($value !== null && (!is_string($value) || mb_strlen($value) > 24))
            || ($date !== null && !self::validDate($date))) {
            throw new InvalidArgumentException('Neplatný úspěch.');
        }
        if ($source === 'record') {
            // Jen prosté desetinné číslo: žádné „1e2“, mezery ani znaménko.
            if (!isset(self::RECORDS[$key]) || !is_string($value)
                || preg_match('/^\d{1,3}(\.\d{1,2})?$/', $value) !== 1
                || (float) $value < self::RECORDS[$key][0] || (float) $value > self::RECORDS[$key][1]) {
                throw new InvalidArgumentException('Neplatný úspěch.');
            }
        }
        $achievement = [
            'source' => $source,
            'key' => $key,
            'title' => $title,
            'detail' => $detail === '' ? null : $detail,
            'value' => $value,
            'date' => $date,
        ];
        if ($source === 'career') {
            $careerId = $raw['careerId'] ?? null;
            if (!is_string($careerId) || preg_match('/^[0-9a-f]{24}$/', $careerId) !== 1) {
                throw new InvalidArgumentException('Neplatný úspěch.');
            }
            $achievement['careerId'] = $careerId;
        }

        return ['achievement' => $achievement];
    }

    public function fill(array &$row, array $data, CreateContext $ctx): void
    {
        $achievement = $data['achievement'];
        if ($achievement['source'] === 'career') {
            // Obsah kariérního úspěchu určuje kariéra, ne klient.
            $found = $ctx->career?->find($ctx->authorId, $achievement['careerId'], $achievement['key']);
            if ($found === null) {
                throw new InvalidArgumentException('Tenhle úspěch v tvé kariéře není.');
            }
            $achievement['title'] = $found['title'];
            $achievement['detail'] = $found['detail'];
            $achievement['date'] = $found['date'];
            // Kariéra žádnou hodnotu nemá; od klienta ji nebereme.
            $achievement['value'] = null;
        }
        $row['payload'] = json_encode(['achievement' => $achievement], JSON_UNESCAPED_UNICODE);
    }

    public function present(array $row, PresentContext $ctx): array
    {
        $payload = $row['payload'] === null ? null : json_decode((string) $row['payload'], true);

        return ['achievement' => is_array($payload) ? ($payload['achievement'] ?? null) : null];
    }

    public function legacy(array $row, array $media): ?string
    {
        return null;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }

    private static function validDate(mixed $date): bool
    {
        if (!is_string($date) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) !== 1) {
            return false;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }
}
