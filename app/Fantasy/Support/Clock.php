<?php

declare(strict_types=1);

namespace App\Fantasy\Support;

use DateTimeImmutable;
use DateTimeZone;

/** Serverový čas v UTC. Testy ho mohou posunout; klientskému času se nikdy nevěří. */
final class Clock
{
    private static ?DateTimeImmutable $frozen = null;

    public static function now(): DateTimeImmutable
    {
        return self::$frozen ?? new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    public static function nowSql(): string
    {
        return self::now()->format('Y-m-d H:i:s');
    }

    public static function isFrozen(): bool
    {
        return self::$frozen !== null;
    }

    public static function freeze(?string $utc): void
    {
        self::$frozen = $utc === null ? null : new DateTimeImmutable($utc, new DateTimeZone('UTC'));
    }
}
