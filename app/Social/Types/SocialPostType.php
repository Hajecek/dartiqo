<?php

declare(strict_types=1);

namespace App\Social\Types;

/** Jeden druh příspěvku v Dartiqo Social: kontrola vstupu, uložení a podoba v odpovědi API. */
interface SocialPostType
{
    public function kind(): string;

    /**
     * Zkontroluje vstup druhu a vrátí jeho normalizovaná data.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function validate(array $input, string $body): array;

    /**
     * Doplní řádek příspěvku (payload, snapshoty) před uložením.
     *
     * @param array<string, mixed> $row
     * @param array<string, mixed> $data
     */
    public function fill(array &$row, array $data, CreateContext $ctx): void;

    /**
     * Uloží pomocné tabulky po vložení příspěvku (anketa).
     *
     * @param array<string, mixed> $data
     */
    public function afterInsert(int $postId, array $data, CreateContext $ctx): void;

    /**
     * Část odpovědi API pro tento druh.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public function present(array $row, PresentContext $ctx): array;

    /**
     * Pole upravitelná teď: body|location|audience|comments.
     *
     * @param array<string, mixed> $row
     * @return list<string>
     */
    public function editable(array $row, PresentContext $ctx): array;

    /**
     * Druh pro starší aplikaci (null = zástupný text).
     *
     * @param array<string, mixed> $row
     * @param list<array<string, mixed>> $media
     */
    public function legacy(array $row, array $media): ?string;

    /** Pravidla textu příspěvku nad rámec obecných (při vytvoření i úpravě). Neplatný text vyhodí InvalidArgumentException. */
    public function validateBody(string $body): void;
}
