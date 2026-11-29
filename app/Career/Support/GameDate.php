<?php

declare(strict_types=1);

namespace App\Career\Support;

use DateTimeImmutable;
use DateTimeZone;

/** Virtuální herní datum (jen den, bez času a bez vazby na reálné hodiny). */
final class GameDate
{
    public static function parse(string $value): ?DateTimeImmutable
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d') !== $value) {
            return null;
        }

        return $date;
    }

    public static function of(string $value): DateTimeImmutable
    {
        return self::parse($value) ?? throw new CareerException('Neplatné herní datum.');
    }

    public static function addDays(string $date, int $days): string
    {
        return self::of($date)->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d');
    }

    public static function diffDays(string $from, string $to): int
    {
        return (int) self::of($from)->diff(self::of($to))->format('%r%a');
    }

    public static function ageOn(?string $birthDate, string $onDate): ?int
    {
        if ($birthDate === null || self::parse($birthDate) === null) {
            return null;
        }

        return self::of($birthDate)->diff(self::of($onDate))->y;
    }
}
