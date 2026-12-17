<?php

declare(strict_types=1);

namespace App\Fantasy\Club;

/**
 * Kontrola obsahu vlastního loga klubu. V provozu Safety Shield Dartiqo (stejná cesta jako profilové fotky),
 * v testech podvržená.
 */
interface LogoModeration
{
    /** Smí uživatel teď měnit veřejný obsah (sankce, rate limit)? Jinak výjimka s hláškou. */
    public function assertCanPublish(int $userId): void;

    /**
     * Pošle čekající logo ke kontrole. Rozhodnutí promítne ClubLogos::apply (přes adaptér), i okamžitě.
     *
     * @return array{state: string, moderation: array<string, mixed>|null}
     */
    public function submit(int $clubId, int $userId, string $pendingPath): array;
}
