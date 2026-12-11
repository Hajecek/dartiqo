<?php

declare(strict_types=1);

namespace App\Social\Types;

use App\Social\SocialPayload;
use InvalidArgumentException;

/**
 * Výzva: hráči se zapojí a server jim počítá výsledky ze zápasů. Název výzvy je text příspěvku.
 * Starší aplikace ji vidí jako zástupný text.
 */
final class ChallengeType extends AbstractType
{
    public function kind(): string
    {
        return 'challenge';
    }

    public function validate(array $input, string $body): array
    {
        $this->validateBody($body);
        $raw = $input['challenge'] ?? null;
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }

        return ['challenge' => SocialPayload::challenge(is_array($raw) ? $raw : [])];
    }

    public function validateBody(string $body): void
    {
        if (trim($body) === '') {
            throw new InvalidArgumentException('Napiš název výzvy.');
        }
        if (mb_strlen($body) > SocialPayload::CHALLENGE_TITLE_LENGTH) {
            throw new InvalidArgumentException('Název výzvy může mít nejvýše 100 znaků.');
        }
    }

    public function afterInsert(int $postId, array $data, CreateContext $ctx): void
    {
        $ctx->repo->challenges()->insert($postId, $data['challenge']);
    }

    /** Do prvního účastníka jde upravit všechno, potom jen lokalita, publikum a komentáře. */
    public function editable(array $row, PresentContext $ctx): array
    {
        $participants = (int) ($ctx->challenges[(int) $row['id']]['challenge']['participant_count'] ?? 0);

        return $participants > 0 ? ['location', 'audience', 'comments'] : parent::editable($row, $ctx);
    }

    public function present(array $row, PresentContext $ctx): array
    {
        $data = $ctx->challenges[(int) $row['id']] ?? null;
        if ($data === null) {
            return ['challenge' => null];
        }
        $c = $data['challenge'];
        $discipline = (string) $c['discipline'];
        $goal = $c['goal_value'] === null ? null : ($discipline === 'average' ? (float) $c['goal_value'] : (int) round((float) $c['goal_value']));
        $me = $data['me'];
        $top = [];
        foreach ($data['top'] as $line) {
            if (isset($ctx->users[$line['user_id']])) {
                $top[] = ['rank' => $line['rank'], 'author' => $ctx->users[$line['user_id']], 'value' => $line['value']];
            }
        }

        return ['challenge' => [
            'discipline' => $discipline,
            'format' => (string) $c['format'],
            'goal' => $goal,
            'description' => $c['description'],
            'startsAt' => self::iso((string) $c['starts_at']),
            'endsAt' => self::iso((string) $c['ends_at']),
            'ended' => strtotime($c['ends_at'] . ' UTC') <= time(),
            'participants' => (int) $c['participant_count'],
            'completed' => (int) $c['completed_count'],
            'joined' => $me !== null,
            'me' => $me === null ? null : [
                'value' => $me['value'] === null ? null : (float) $me['value'],
                'rank' => $data['rank'],
                'completedAt' => $me['completed_at'] === null ? null : self::iso((string) $me['completed_at']),
            ],
            'top' => $top,
        ]];
    }

    public function legacy(array $row, array $media): ?string
    {
        return null;
    }

    private static function iso(string $utc): string
    {
        return gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($utc . ' UTC'));
    }
}
