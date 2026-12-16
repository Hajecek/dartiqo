<?php

declare(strict_types=1);

namespace App\Social\Messages\Cards;

use App\Social\Messages\Leagues\LeagueService;
use App\Social\Messages\MessageRepository;

/** `league`: karta ligy ve skupině (přihlášky, stav, vedoucí hráč, akce). Posílá ji server při založení ligy. */
final class LeagueCard extends AbstractCard
{
    public function __construct(private readonly LeagueService $leagues, private readonly MessageRepository $messages)
    {
    }

    public function kind(): string
    {
        return 'league';
    }

    public function clientSendable(): bool
    {
        return false;
    }

    public function validate(int $from, int $to, array $input): array
    {
        throw new \InvalidArgumentException('Ligu zakládá League Hub skupiny.');
    }

    public function fallback(?array $attachment): string
    {
        return self::text($attachment);
    }

    /** @param array<string, mixed>|null $attachment */
    public static function text(?array $attachment): string
    {
        return '🏆 Liga: ' . (string) ($attachment['title'] ?? 'Group League');
    }

    public function present(array $row, array $attachment, CardContext $context): ?array
    {
        $league = $this->leagues->repo()->byId((int) ($attachment['league'] ?? 0));
        if ($league === null) {
            return null;
        }
        $role = (string) ($this->messages->member((int) $league['conversation_id'], $context->viewer)['role'] ?? 'member');

        return ['league' => $this->leagues->summary($context->viewer, $league, $role)];
    }
}
