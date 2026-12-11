<?php

declare(strict_types=1);

namespace App\Social\Types;

use App\Social\SocialPayload;
use InvalidArgumentException;

final class PollType extends AbstractType
{
    public function kind(): string
    {
        return 'poll';
    }

    public function validate(array $input, string $body): array
    {
        if ($body === '') {
            throw new InvalidArgumentException('Napiš otázku ankety.');
        }
        $raw = $input['poll'] ?? null;
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }
        if (!is_array($raw)) {
            throw new InvalidArgumentException('Chybí odpovědi ankety.');
        }

        return ['poll' => SocialPayload::poll($raw)];
    }

    public function afterInsert(int $postId, array $data, CreateContext $ctx): void
    {
        $ctx->repo->insertPoll($postId, $data['poll']);
    }

    public function present(array $row, PresentContext $ctx): array
    {
        $data = $ctx->polls[(int) $row['id']] ?? null;

        return ['poll' => $data === null ? null : self::presentData($data)];
    }

    /** Do prvního hlasu jde upravit všechno, potom jen lokalita, publikum a komentáře. */
    public function editable(array $row, PresentContext $ctx): array
    {
        $voters = (int) ($ctx->polls[(int) $row['id']]['poll']['voter_count'] ?? 0);

        return $voters > 0 ? ['location', 'audience', 'comments'] : parent::editable($row, $ctx);
    }

    /**
     * Anketa v podobě SocialPoll ve Swiftu.
     *
     * @param array{poll: array<string, mixed>, options: list<array<string, mixed>>, mine: list<int>} $data
     * @return array<string, mixed>
     */
    public static function presentData(array $data): array
    {
        $closesAt = (string) $data['poll']['closes_at'];

        return [
            'options' => array_map(static fn (array $o): array => ['id' => (int) $o['id'], 'label' => (string) $o['label'], 'votes' => (int) $o['vote_count']], $data['options']),
            'voters' => (int) $data['poll']['voter_count'],
            'myVotes' => $data['mine'],
            'multiple' => (bool) $data['poll']['multiple'],
            'anonymous' => (bool) $data['poll']['anonymous'],
            'changeable' => (bool) $data['poll']['changeable'],
            'closesAt' => gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($closesAt . ' UTC')),
            'closed' => strtotime($closesAt . ' UTC') <= time(),
        ];
    }
}
