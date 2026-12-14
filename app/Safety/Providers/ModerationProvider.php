<?php

declare(strict_types=1);

namespace App\Safety\Providers;

/** Klasifikátor obsahu (OpenAI Moderation; v testech náhrada se stejným tvarem odpovědi). */
interface ModerationProvider
{
    public function configured(): bool;

    public function model(): string;

    /**
     * Jeden vstup = jeden výsledek. $input je text, nebo ['image' => 'data:image/jpeg;base64,…'].
     *
     * @param string|array{image: string} $input
     * @return array{scores: array<string, float>, flagged: bool, applied: array<string, list<string>>, cached: bool}
     * @throws ProviderUnavailable při výpadku, timeoutu nebo rate limitu (job se zopakuje)
     * @throws ProviderRejected když služba vstup odmítla (opakovat nemá smysl)
     */
    public function classify(string|array $input): array;
}
