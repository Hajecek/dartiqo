<?php

declare(strict_types=1);

namespace App\Social\Types;

use App\Social\SocialOpponents;
use App\Social\SocialPayload;
use InvalidArgumentException;

/**
 * Hledám soupeře: pravidla hry a termín, hráči se nabízejí a autor jednoho přijme.
 * Stav domluvy je v payloadu příspěvku a mění ho jen server. Starší aplikace ho vidí jako zástupný text.
 */
final class FindOpponentType extends AbstractType
{
    public function kind(): string
    {
        return 'find_opponent';
    }

    public function validate(array $input, string $body): array
    {
        $this->validateBody($body);
        $raw = $input['opponent'] ?? null;
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }

        return ['opponent' => SocialPayload::opponent(is_array($raw) ? $raw : [])];
    }

    public function validateBody(string $body): void
    {
        if (mb_strlen($body) > SocialPayload::OPPONENT_BODY_LENGTH) {
            throw new InvalidArgumentException('Text může mít nejvýše 500 znaků.');
        }
    }

    public function fill(array &$row, array $data, CreateContext $ctx): void
    {
        $row['payload'] = json_encode(['opponent' => $data['opponent']], JSON_UNESCAPED_UNICODE);
    }

    /** Do první nabídky jde upravit všechno, potom jen text, lokalita a komentáře (publikum ne). */
    public function editable(array $row, PresentContext $ctx): array
    {
        $responded = (int) ($ctx->opponents[(int) $row['id']]['responded'] ?? 0);

        return $responded > 0 ? ['body', 'location', 'comments'] : parent::editable($row, $ctx);
    }

    public function present(array $row, PresentContext $ctx): array
    {
        $payload = $row['payload'] === null ? null : json_decode((string) $row['payload'], true);
        $o = is_array($payload) ? ($payload['opponent'] ?? null) : null;
        if (!is_array($o)) {
            return ['opponent' => null];
        }
        $data = $ctx->opponents[(int) $row['id']] ?? ['offers' => 0, 'responded' => 0, 'mine' => null, 'applicants' => []];
        $isAuthor = (int) $row['author_id'] === $ctx->viewerId;
        $status = (string) ($o['status'] ?? 'open');
        $opponentId = isset($o['opponentId']) ? (int) $o['opponentId'] : null;
        $isOpponent = $opponentId !== null && $opponentId === $ctx->viewerId;
        $applicants = [];
        if ($isAuthor && $status === 'open') {
            foreach ($data['applicants'] as $a) {
                if (isset($ctx->users[$a['user_id']])) {
                    $applicants[] = ['author' => $ctx->users[$a['user_id']], 'status' => $a['status']];
                }
            }
        }
        $lobbyAt = isset($o['lobbyAt']) ? strtotime((string) $o['lobbyAt']) : false;
        $lobbyCode = ($isAuthor || $isOpponent) && is_string($o['lobbyCode'] ?? null) && $lobbyAt !== false
            && $lobbyAt + SocialOpponents::LOBBY_SECONDS > time() ? $o['lobbyCode'] : null;

        return ['opponent' => [
            'mode' => (string) $o['mode'],
            'startingScore' => $o['startingScore'] === null ? null : (int) $o['startingScore'],
            'outRule' => $o['outRule'],
            'legsToWin' => (int) $o['legsToWin'],
            'setsToWin' => (int) $o['setsToWin'],
            'format' => (string) $o['format'],
            'online' => (bool) $o['online'],
            'levelMin' => $o['levelMin'] === null ? null : (int) $o['levelMin'],
            'levelMax' => $o['levelMax'] === null ? null : (int) $o['levelMax'],
            'at' => (string) $o['at'],
            'status' => $status,
            'offers' => $data['offers'],
            'myStatus' => $data['mine'],
            'applicants' => $applicants,
            'opponent' => ($isAuthor || $isOpponent) && $opponentId !== null ? ($ctx->users[$opponentId] ?? null) : null,
            'lobbyCode' => $lobbyCode,
        ]];
    }

    public function legacy(array $row, array $media): ?string
    {
        return null;
    }
}
