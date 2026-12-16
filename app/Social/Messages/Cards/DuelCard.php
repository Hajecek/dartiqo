<?php

declare(strict_types=1);

namespace App\Social\Messages\Cards;

use App\Social\Messages\Duels\DuelChallenges;
use App\Social\Messages\Duels\DuelService;
use App\Social\Messages\Duels\DuelView;

/** `daily_duel`: interaktivní karta Daily Duelu. Stav a výsledky se čtou živě ze social_duels. */
final class DuelCard extends AbstractCard
{
    public function __construct(private readonly DuelService $duels)
    {
    }

    public function kind(): string
    {
        return 'daily_duel';
    }

    public function validate(int $from, int $to, array $input): array
    {
        return ['data' => $this->duels->prepare($from, $to, $input), 'text' => ''];
    }

    public function store(array $data, int $from, int $to, int $conversationId, string $clientId): array
    {
        /** @var array{challenge: string, rematchOf: ?int} $data */
        return ['duel' => $this->duels->create($data, $from, $to, $conversationId, $clientId), 'challenge' => $data['challenge']];
    }

    public function discard(array $attachment): void
    {
        $this->duels->discard((int) ($attachment['duel'] ?? 0));
    }

    public function attached(array $attachment, int $messageId): void
    {
        $this->duels->attach((int) ($attachment['duel'] ?? 0), $messageId);
    }

    public function fallback(?array $attachment): string
    {
        return self::text($attachment);
    }

    /** @param array<string, mixed>|null $attachment */
    public static function text(?array $attachment): string
    {
        $key = (string) ($attachment['challenge'] ?? '');

        return '🎯 Daily Duel: ' . (DuelChallenges::exists($key) ? DuelChallenges::info($key)['title'] : 'denní výzva');
    }

    public function prefetch(array $attachment, CardContext $context): void
    {
        $context->wantDuel((int) ($attachment['duel'] ?? 0));
    }

    public function present(array $row, array $attachment, CardContext $context): ?array
    {
        $id = (int) ($attachment['duel'] ?? 0);
        $duel = $context->duel($id);

        return $duel === null ? null : ['duel' => DuelView::present($duel, $context->attempts($id), $context->viewer, $context->user(...))];
    }
}
