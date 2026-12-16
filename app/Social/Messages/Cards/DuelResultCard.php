<?php

declare(strict_types=1);

namespace App\Social\Messages\Cards;

use App\Social\Messages\Duels\DuelView;

/** `duel_result`: výsledek Daily Duelu, posílá ho server po dohrání. Klient ho poslat nemůže. */
final class DuelResultCard extends AbstractCard
{
    public function kind(): string
    {
        return 'duel_result';
    }

    public function clientSendable(): bool
    {
        return false;
    }

    public function validate(int $from, int $to, array $input): array
    {
        throw new \InvalidArgumentException('Výsledek duelu posílá server.');
    }

    public function fallback(?array $attachment): string
    {
        return self::text($attachment);
    }

    /** @param array<string, mixed>|null $attachment */
    public static function text(?array $attachment): string
    {
        return '🏆 Daily Duel – ' . (string) ($attachment['text'] ?? 'výsledek');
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
