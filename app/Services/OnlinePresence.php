<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Kdo je u živého online zápasu. Telefon se na zápas ptá zhruba každou sekundu,
 * takže každý dotaz znamená „jsem tu". Kdo se neozve déle než GRACE_SECONDS, prohrál.
 */
final class OnlinePresence
{
    /** Jak dlouho má hráč po výpadku spojení na návrat. */
    public const GRACE_SECONDS = 120;
    /** Po téhle době bez dotazu soupeř uvidí, že hráč ztratil spojení. */
    public const GAP_SECONDS = 8;
    /** Kdo se ozval nejdéle před tolika sekundami, byl u zápasu celou dobu. */
    private const VIEWER_FRESH_SECONDS = 20;

    /**
     * Co udělat se soupeřem, když se ptá hráč.
     *
     *  - `ok`: soupeř je tu, nebo má ještě čas se vrátit.
     *  - `forfeit`: soupeř je pryč déle než limit a hráč tu celou dobu byl. Soupeř prohrál.
     *  - `refresh`: pryč byli oba (třeba výpadek serveru). Soupeř dostane nový limit od teď.
     */
    public static function verdict(int $now, int $viewerSeenBefore, int $otherSeen): string
    {
        if ($now - $otherSeen <= self::GRACE_SECONDS) {
            return 'ok';
        }

        return $now - $viewerSeenBefore <= self::VIEWER_FRESH_SECONDS ? 'forfeit' : 'refresh';
    }

    /** @return array{connected: bool, graceLeft: int} */
    public static function status(int $now, int $seen): array
    {
        $away = max(0, $now - $seen);

        return [
            'connected' => $away <= self::GAP_SECONDS,
            'graceLeft' => max(0, self::GRACE_SECONDS - $away),
        ];
    }
}
