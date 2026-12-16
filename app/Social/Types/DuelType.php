<?php

declare(strict_types=1);

namespace App\Social\Types;

use App\Social\Messages\Duels\DuelChallenges;
use App\Social\Messages\Duels\DuelRepository;
use InvalidArgumentException;

/**
 * Výsledek Daily Duelu sdílený do feedu. Obsah (výzva, výsledky obou, vítěz) sestaví server
 * z dohraného duelu; od klienta přijde jen id duelu. Sdílet smí jen účastník.
 * Starší aplikace druh nezná a uvidí zástupný text.
 */
final class DuelType extends AbstractType
{
    public function kind(): string
    {
        return 'duel';
    }

    public function validate(array $input, string $body): array
    {
        $id = $input['duel'] ?? null;
        if (!is_string($id) || preg_match('/^[0-9a-f-]{36}$/', $id) !== 1) {
            throw new InvalidArgumentException('Chybí duel.');
        }

        return ['duel' => $id];
    }

    public function fill(array &$row, array $data, CreateContext $ctx): void
    {
        $repo = new DuelRepository(social_db());
        $duel = $repo->byUuid((string) $data['duel']);
        if ($duel === null || ((int) $duel['challenger_id'] !== $ctx->authorId && (int) $duel['opponent_id'] !== $ctx->authorId)) {
            throw new InvalidArgumentException('Tenhle duel sdílet nemůžeš.');
        }
        if ($duel['status'] !== 'completed') {
            throw new InvalidArgumentException('Sdílet jde jen dohraný duel.');
        }
        $row['payload'] = json_encode(['duel' => self::snapshot($duel, $ctx)], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    public function present(array $row, PresentContext $ctx): array
    {
        $payload = $row['payload'] === null ? null : json_decode((string) $row['payload'], true);

        return ['duel' => is_array($payload) ? ($payload['duel'] ?? null) : null];
    }

    public function legacy(array $row, array $media): ?string
    {
        return null;
    }

    /**
     * Neměnný snímek výsledku: sdílený příspěvek ukazuje stav v okamžiku sdílení.
     *
     * @param array<string, mixed> $duel
     * @return array<string, mixed>
     */
    private static function snapshot(array $duel, CreateContext $ctx): array
    {
        $result = json_decode((string) ($duel['result'] ?? 'null'), true);
        $result = is_array($result) ? $result : [];
        $author = $ctx->authorId;
        $other = (int) $duel['challenger_id'] === $author ? (int) $duel['opponent_id'] : (int) $duel['challenger_id'];
        $users = $ctx->people->users([$author, $other]);
        $line = static function (int $id) use ($users, $result): array {
            $state = $result['players'][(string) $id] ?? null;

            return [
                'player' => $users[$id] ?? ['publicId' => '', 'username' => '', 'first' => '', 'last' => '', 'photo' => null],
                'display' => is_array($state) ? (string) $state['display'] : null,
                'value' => is_array($state) ? (int) $state['value'] : null,
            ];
        };
        $winnerId = $result['winnerId'] ?? null;

        return [
            'duelId' => (string) $duel['uuid'],
            'challenge' => DuelChallenges::info((string) $duel['challenge']),
            'author' => $line($author),
            'opponent' => $line($other),
            'winner' => ($result['draw'] ?? false) ? 'draw' : ($winnerId === null ? null : ((int) $winnerId === $author ? 'author' : 'opponent')),
            'walkover' => (bool) ($result['walkover'] ?? false),
            'date' => gmdate('Y-m-d', (int) strtotime((string) $duel['updated_at'] . ' UTC')),
        ];
    }
}
