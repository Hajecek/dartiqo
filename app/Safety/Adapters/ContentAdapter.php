<?php

declare(strict_types=1);

namespace App\Safety\Adapters;

use App\Safety\ContentSnapshot;

/**
 * Napojení jednoho druhu obsahu na Safety Shield. Nová funkce Dartiqo = nový adaptér
 * zaregistrovaný v SafetyShield::adapters(); engine, fronta, strikes i admin zůstanou stejné.
 */
interface ContentAdapter
{
    /** Klíč druhu obsahu (post, comment, story, bio, profile_name, avatar …). */
    public function type(): string;

    /**
     * Aktuální obsah ke kontrole. U obsahu, který se uloží až po schválení (bio, jméno, fotka),
     * se bere z $pendingPayload jobu. Null = obsah už neexistuje.
     *
     * @param array<string, mixed>|null $pendingPayload
     */
    public function snapshot(string $id, ?array $pendingPayload): ?ContentSnapshot;

    /**
     * Promítne rozhodnutí do obsahu (zveřejnit, skrýt, odstranit). Musí být idempotentní.
     *
     * @param array<string, mixed>|null $pendingPayload
     */
    public function apply(string $id, string $state, ?array $pendingPayload): void;

    /**
     * Podoba pro Trust & Safety Center: náhled textu a odkazy na média pro admina.
     *
     * @return array{title: string, text: string, media: list<array{kind: string, path: string}>, link: ?string} (path = absolutní cesta, vydává ji jen admin routa)
     */
    public function describe(string $id, ?array $pendingPayload): array;

    /** Autor obsahu (u reportu). */
    public function authorOf(string $id): ?int;

    /** Přesune soubory obsahu do karantény (kritické případy) — veřejně ani autorovi už nejdou. */
    public function quarantine(string $id, ?array $pendingPayload): void;
}
