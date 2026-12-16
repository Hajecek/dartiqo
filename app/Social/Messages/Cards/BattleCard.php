<?php

declare(strict_types=1);

namespace App\Social\Messages\Cards;

use App\Social\Messages\Battles\BattleService;
use App\Social\Messages\Battles\BattleView;

/** `dart_challenge`: interaktivní karta výzvy. Stav se čte živě z social_battles. */
final class BattleCard extends AbstractCard
{
    public function __construct(private readonly BattleService $battles)
    {
    }

    public function kind(): string
    {
        return 'dart_challenge';
    }

    public function validate(int $from, int $to, array $input): array
    {
        $data = $this->battles->prepare($from, $to, $input);

        return ['data' => $data, 'text' => ''];
    }

    public function store(array $data, int $from, int $to, int $conversationId, string $clientId): array
    {
        /** @var array{rules: array<string, mixed>, scheduledAt: ?int, rematchOf: ?int} $data */
        return ['battle' => $this->battles->create($data, $from, $to, $conversationId, $clientId), 'title' => BattleView::title($data['rules'])];
    }

    public function discard(array $attachment): void
    {
        $this->battles->discard((int) ($attachment['battle'] ?? 0));
    }

    public function attached(array $attachment, int $messageId): void
    {
        $this->battles->attach((int) ($attachment['battle'] ?? 0), $messageId);
    }

    public function fallback(?array $attachment): string
    {
        return self::text($attachment);
    }

    /** @param array<string, mixed>|null $attachment */
    public static function text(?array $attachment): string
    {
        return '⚔️ Dart Battle: ' . (string) ($attachment['title'] ?? 'výzva na zápas');
    }

    public function prefetch(array $attachment, CardContext $context): void
    {
        $context->wantBattle((int) ($attachment['battle'] ?? 0));
    }

    public function present(array $row, array $attachment, CardContext $context): ?array
    {
        $battle = $context->battle((int) ($attachment['battle'] ?? 0));

        return $battle === null ? null : ['battle' => BattleView::present($battle, $context->viewer, $context->user(...))];
    }
}
