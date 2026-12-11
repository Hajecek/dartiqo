<?php

declare(strict_types=1);

namespace App\Social\Types;

/**
 * Společný základ druhů s hlasováním (anketa, This or That, kvíz): uložení do social_polls,
 * podoba v odpovědi API a pravidlo úprav. Konkrétní druh dodá validate() a případně háčky.
 */
abstract class VotingType extends AbstractType
{
    /** Druhy příspěvků, které mají řádek v social_polls. */
    public const KINDS = ['poll', 'this_or_that', 'quiz'];

    /** Média (fill() je připraví do $ctx->mediaRows) jdou do DB dřív než anketa, ať se media_position přeloží na id. */
    public function afterInsert(int $postId, array $data, CreateContext $ctx): void
    {
        if ($ctx->mediaRows !== []) {
            $ctx->repo->insertMedia($postId, $ctx->mediaRows);
        }
        $ctx->repo->insertPoll($postId, $data['poll']);
    }

    public function present(array $row, PresentContext $ctx): array
    {
        $data = $ctx->polls[(int) $row['id']] ?? null;

        return ['poll' => $data === null ? null : $this->presentPoll($data, $ctx, $row)];
    }

    /** Do prvního hlasu jde upravit všechno, potom jen lokalita, publikum a komentáře. */
    public function editable(array $row, PresentContext $ctx): array
    {
        $voters = (int) ($ctx->polls[(int) $row['id']]['poll']['voter_count'] ?? 0);

        return $voters > 0 ? ['location', 'audience', 'comments'] : parent::editable($row, $ctx);
    }

    /**
     * Kontrola před uložením hlasu nad rámec společných pravidel. Výchozí nedělá nic.
     *
     * @param array{poll: array<string, mixed>, options: list<array<string, mixed>>, mine: list<int>} $data
     * @param list<int> $chosen
     */
    public function beforeVote(array $data, int $viewerId, int $authorId, array $chosen): void
    {
    }

    /**
     * Smí divák vidět, kdo pro co hlasoval? Výchozí ano (anonymitu hlídá SocialService).
     *
     * @param array{poll: array<string, mixed>, options: list<array<string, mixed>>, mine: list<int>} $data
     */
    public function canSeeVoters(array $data, int $viewerId, int $authorId): bool
    {
        return true;
    }

    /**
     * Hlasování v podobě SocialPoll ve Swiftu.
     *
     * @param array{poll: array<string, mixed>, options: list<array<string, mixed>>, mine: list<int>} $data
     * @param array<string, mixed> $row řádek příspěvku (uuid kvůli adrese fotek)
     * @return array<string, mixed>
     */
    public function presentPoll(array $data, PresentContext $ctx, array $row): array
    {
        $media = [];
        foreach ($ctx->postMedia[(int) $row['id']] ?? [] as $m) {
            $media[(int) $m['id']] = $m;
        }
        $base = '/api/v1/social/posts/' . $row['uuid'] . '/media/';
        $closesAt = $data['poll']['closes_at'] ?? null;
        $closesTs = $closesAt === null ? null : (int) strtotime($closesAt . ' UTC');

        return [
            'mode' => (string) ($data['poll']['mode'] ?? 'poll'),
            'options' => array_map(static function (array $o) use ($media, $base): array {
                $m = ($o['media_id'] ?? null) === null ? null : ($media[(int) $o['media_id']] ?? null);

                return [
                    'id' => (int) $o['id'],
                    'label' => (string) $o['label'],
                    'votes' => (int) $o['vote_count'],
                    'photo' => $m === null ? null : [
                        'url' => $base . $m['position'],
                        'width' => $m['width'] === null ? null : (int) $m['width'],
                        'height' => $m['height'] === null ? null : (int) $m['height'],
                    ],
                ];
            }, $data['options']),
            'voters' => (int) $data['poll']['voter_count'],
            'myVotes' => $data['mine'],
            'multiple' => (bool) $data['poll']['multiple'],
            'anonymous' => (bool) $data['poll']['anonymous'],
            'changeable' => (bool) $data['poll']['changeable'],
            'closesAt' => $closesTs === null ? null : gmdate('Y-m-d\TH:i:s\Z', $closesTs),
            'closed' => $closesTs !== null && $closesTs <= time(),
        ];
    }
}
