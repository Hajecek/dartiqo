<?php

declare(strict_types=1);

namespace App\Fantasy\Support;

/**
 * Virtuální měna Fantasy: celé libry v int (BIGINT v DB), nikdy float.
 * Měna je nevyplatitelná a nemá skutečnou finanční hodnotu.
 */
final class Money
{
    public const MILLION = 1_000_000;
    public const PRICE_STEP = 250_000;
    public const PRICE_MIN = 3_000_000;
    public const PRICE_MAX = 40_000_000;

    public static function millions(float|int|string $value): int
    {
        // Přes řetězec a bcmath-free celočíselnou aritmetiku, aby 24.75 nebylo 24.749999…
        [$int, $frac] = array_pad(explode('.', (string) $value, 2), 2, '');
        $frac = substr(str_pad($frac, 6, '0'), 0, 6);
        $sign = str_starts_with($int, '-') ? -1 : 1;

        return $sign * (abs((int) $int) * self::MILLION + (int) $frac);
    }

    /** Zaokrouhlí dolů na cenový krok £0,25M (pro záporné hodnoty směrem k nule). */
    public static function floorToStep(int $amount, int $step = self::PRICE_STEP): int
    {
        return intdiv($amount, $step) * $step;
    }

    public static function clampPrice(int $price): int
    {
        return max(self::PRICE_MIN, min(self::PRICE_MAX, self::floorToStep($price)));
    }

    /**
     * Prodejní cena: při růstu manažer získá 50 % zhodnocení (zaokrouhleno dolů na krok),
     * při poklesu nese celou ztrátu. Prodej a nový nákup tak nikdy nevytvoří umělý zisk.
     */
    public static function sellingPrice(int $purchasePrice, int $marketPrice, int $step = self::PRICE_STEP): int
    {
        if ($marketPrice <= $purchasePrice) {
            return $marketPrice;
        }

        return $purchasePrice + self::floorToStep(intdiv($marketPrice - $purchasePrice, 2), $step);
    }

    /** Zobrazení: £24.75M, £3M, −£1.5M. */
    public static function format(int $amount): string
    {
        $sign = $amount < 0 ? '−' : '';
        $abs = abs($amount);
        $m = intdiv($abs, self::MILLION);
        $rest = $abs % self::MILLION;
        $frac = rtrim(str_pad((string) $rest, 6, '0', STR_PAD_LEFT), '0');
        if (strlen($frac) > 2) {
            $frac = substr($frac, 0, 2);
        }

        return $sign . '£' . $m . ($frac !== '' ? '.' . $frac : '') . 'M';
    }

    /** @return array{amount: int, display: string} */
    public static function payload(int $amount): array
    {
        return ['amount' => $amount, 'display' => self::format($amount)];
    }
}
