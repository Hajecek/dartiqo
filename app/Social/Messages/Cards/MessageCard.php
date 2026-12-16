<?php

declare(strict_types=1);

namespace App\Social\Messages\Cards;

/**
 * Smart Message Card: strukturovaný typ zprávy s vlastními daty, validací a zobrazením.
 * Nový typ = nová třída + řádek v MessageCards::all(). Starší aplikace typ neznají a ukážou `fallback()`
 * (posílá se v `body`), takže přidání typu nerozbije žádného klienta.
 */
interface MessageCard
{
    /** Hodnota `social_messages.kind` (nejvýš 32 znaků). */
    public function kind(): string;

    /** Smí ho poslat klient? Systémové karty (výsledek zápasu, události) zakládá jen server. */
    public function clientSendable(): bool;

    /**
     * Ověří vstup od klienta bez vedlejších účinků.
     *
     * @param array<string, mixed> $input pole požadavku
     * @return array{data: array<string, mixed>, text: string} data pro store(), text pro lexikon
     */
    public function validate(int $from, int $to, array $input): array;

    /**
     * Vedlejší účinky před vložením zprávy (např. založení výzvy). Vrací obsah sloupce `attachment`.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function store(array $data, int $from, int $to, int $conversationId, string $clientId): array;

    /** Zprávu se nepodařilo uložit: vrátit vedlejší účinky store(). @param array<string, mixed> $attachment */
    public function discard(array $attachment): void;

    /** Zpráva je uložená (id známe). @param array<string, mixed> $attachment */
    public function attached(array $attachment, int $messageId): void;

    /** Zástupný text pro starší aplikace, push a citace. @param array<string, mixed>|null $attachment */
    public function fallback(?array $attachment): string;

    /** Řekne kontextu, co bude present() potřebovat (hráče, výzvy), ať se načtou najednou. @param array<string, mixed> $attachment */
    public function prefetch(array $attachment, CardContext $context): void;

    /**
     * Příloha pro klienta z pohledu `$context->viewer`.
     *
     * @param array<string, mixed> $row řádek social_messages
     * @param array<string, mixed> $attachment
     * @return array<string, mixed>|null
     */
    public function present(array $row, array $attachment, CardContext $context): ?array;
}
