<?php

declare(strict_types=1);

namespace App\Safety;

/** Stavy moderace obsahu. Veřejně viditelný je jen APPROVED. */
final class ModerationState
{
    public const PENDING = 'PENDING';
    public const SCANNING = 'SCANNING';
    public const APPROVED = 'APPROVED';
    public const REJECTED = 'REJECTED';
    public const UNDER_REVIEW = 'UNDER_REVIEW';
    public const APPEALED = 'APPEALED';
    public const REMOVED = 'REMOVED';
    public const ERROR = 'ERROR';

    public const ALL = [self::PENDING, self::SCANNING, self::APPROVED, self::REJECTED, self::UNDER_REVIEW, self::APPEALED, self::REMOVED, self::ERROR];

    /** Stavy, ve kterých job ještě čeká na automatické zpracování. */
    public const OPEN = [self::PENDING, self::SCANNING, self::ERROR];

    /** Stavy, které čekají na člověka. */
    public const HUMAN = [self::UNDER_REVIEW, self::APPEALED];

    public static function isPublic(string $state): bool
    {
        return $state === self::APPROVED;
    }

    /**
     * Stav pro uživatele: jen to, co potřebuje vědět (bez skóre a prahů).
     * ERROR se navenek tváří jako probíhající kontrola, protože se sám opakuje.
     */
    public static function forUser(string $state): string
    {
        return match ($state) {
            self::SCANNING, self::ERROR => self::PENDING,
            default => $state,
        };
    }
}
