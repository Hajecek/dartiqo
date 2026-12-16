<?php

declare(strict_types=1);

namespace App\Social\Types;

use App\Tournaments\Community\TournamentShare;

/** Sdílený turnaj z Tournament Hub ve feedu. Údaje doplní server podle id turnaje. */
final class TournamentType extends AbstractType
{
    public function kind(): string
    {
        return 'tournament';
    }

    public function validate(array $input, string $body): array
    {
        $raw = $input['tournament'] ?? null;
        if (is_array($raw)) {
            $raw = $raw['id'] ?? null;
        }

        return ['tournament' => TournamentShare::snapshot($raw)];
    }

    public function fill(array &$row, array $data, CreateContext $ctx): void
    {
        $row['payload'] = json_encode(['tournament' => $data['tournament']], JSON_UNESCAPED_UNICODE);
    }

    public function present(array $row, PresentContext $ctx): array
    {
        $payload = $row['payload'] === null ? null : json_decode((string) $row['payload'], true);

        return ['tournament' => TournamentShare::live(is_array($payload['tournament'] ?? null) ? $payload['tournament'] : null)];
    }

    public function legacy(array $row, array $media): ?string
    {
        return null;
    }
}
