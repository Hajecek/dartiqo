<?php

declare(strict_types=1);

namespace App\Fantasy\Pro;

/** Fotka hráče pro aplikaci: adresa a povinný popisek s autorem a licencí. */
final class PlayerPhoto
{
    /** Sloupce do SELECTu nad pro_players s daným aliasem. */
    public static function columns(string $alias): string
    {
        return "$alias.photo_url, $alias.photo_credit, $alias.photo_license";
    }

    /**
     * @param array<string, mixed>|null $row
     * @return array{url: string, credit: string}|null
     */
    public static function payload(?array $row): ?array
    {
        if (($row['photo_url'] ?? null) === null) {
            return null;
        }

        return ['url' => (string) $row['photo_url'], 'credit' => implode(', ', array_filter([$row['photo_credit'] ?? null, $row['photo_license'] ?? null]))];
    }
}
