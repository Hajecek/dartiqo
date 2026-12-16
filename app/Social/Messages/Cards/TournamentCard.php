<?php

declare(strict_types=1);

namespace App\Social\Messages\Cards;

use App\Tournaments\Community\TournamentShare;

/**
 * `tournament`: Tournament Message Card (sdílení turnaje do zprávy nebo skupiny).
 * Klient posílá jen `tournament` (uuid); název, typ šipek, termín a místo doplní server.
 */
final class TournamentCard extends AbstractCard
{
    public function kind(): string
    {
        return 'tournament';
    }

    public function validate(int $from, int $to, array $input): array
    {
        $snapshot = TournamentShare::snapshot($input['tournament'] ?? null);

        return ['data' => ['tournament' => $snapshot], 'text' => (string) $snapshot['title']];
    }

    public function fallback(?array $attachment): string
    {
        return self::text($attachment);
    }

    /** @param array<string, mixed>|null $attachment */
    public static function text(?array $attachment): string
    {
        return TournamentShare::text(is_array($attachment['tournament'] ?? null) ? $attachment['tournament'] : null);
    }

    public function present(array $row, array $attachment, CardContext $context): ?array
    {
        return ['tournament' => TournamentShare::live(is_array($attachment['tournament'] ?? null) ? $attachment['tournament'] : null)];
    }
}
