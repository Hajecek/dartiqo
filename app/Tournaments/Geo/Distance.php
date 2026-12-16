<?php

declare(strict_types=1);

namespace App\Tournaments\Geo;

final class Distance
{
    public static function km(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return $r * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /** Ohraničující obdélník kolem bodu (pro index lat/lng). @return array{0: float, 1: float, 2: float, 3: float} */
    public static function box(float $lat, float $lng, float $km): array
    {
        $dLat = $km / 111.0;
        $dLng = $km / (111.0 * max(0.1, cos(deg2rad($lat))));

        return [$lat - $dLat, $lat + $dLat, $lng - $dLng, $lng + $dLng];
    }
}
