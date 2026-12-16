<?php

declare(strict_types=1);

namespace App\Social\Messages\Cards;

use App\Social\Messages\Watch\WatchService;

/**
 * `watch_match`: Watch Together – sdílený zápas (živé skóre od poskytovatele) s tipováním vítěze.
 * Klient pošle jen zdroj a id zápasu; stav zápasu dodá server.
 */
final class WatchMatchCard extends AbstractCard
{
    public function __construct(private readonly WatchService $watch)
    {
    }

    public function kind(): string
    {
        return 'watch_match';
    }

    public function validate(int $from, int $to, array $input): array
    {
        return ['data' => $this->watch->prepare($from, $input), 'text' => ''];
    }

    public function store(array $data, int $from, int $to, int $conversationId, string $clientId): array
    {
        /** @var array{source: string, ref: string, match: array<string, mixed>} $data */
        return $this->watch->create($data, $from, $conversationId);
    }

    public function discard(array $attachment): void
    {
        $this->watch->discard((int) ($attachment['watch'] ?? 0));
    }

    public function attached(array $attachment, int $messageId): void
    {
        $this->watch->attach((int) ($attachment['watch'] ?? 0), $messageId);
    }

    public function fallback(?array $attachment): string
    {
        return self::text($attachment);
    }

    /** @param array<string, mixed>|null $attachment */
    public static function text(?array $attachment): string
    {
        $home = (string) ($attachment['home'] ?? '');
        $away = (string) ($attachment['away'] ?? '');

        return '📺 Sledujme spolu: ' . ($home !== '' && $away !== '' ? $home . ' vs ' . $away : 'zápas');
    }

    public function present(array $row, array $attachment, CardContext $context): ?array
    {
        $share = $this->watch->byId((int) ($attachment['watch'] ?? 0));

        return $share === null ? null : ['watch' => $this->watch->view($context->viewer, $share)];
    }
}
