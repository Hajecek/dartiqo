<?php

declare(strict_types=1);

namespace App\Social\Messages\Cards;

use App\Social\Messages\Battles\BattleView;

/** `match_result`: systémová zpráva s výsledkem Dart Battle (posílá jen server po dohrání). */
final class MatchResultCard extends AbstractCard
{
    public function kind(): string
    {
        return 'match_result';
    }

    public function clientSendable(): bool
    {
        return false;
    }

    public function validate(int $from, int $to, array $input): array
    {
        throw new \InvalidArgumentException('Výsledek zápasu posílá server.');
    }

    public function fallback(?array $attachment): string
    {
        return self::text($attachment);
    }

    /** @param array<string, mixed>|null $attachment */
    public static function text(?array $attachment): string
    {
        return '🏁 Výsledek Dart Battle';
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
