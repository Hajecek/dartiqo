<?php

declare(strict_types=1);

namespace App\Social\Messages\Cards;

/** `system_event`: krátká událost konverzace od serveru (milník, změna stavu). Klient ji poslat nemůže. */
final class SystemEventCard extends AbstractCard
{
    public function kind(): string
    {
        return 'system_event';
    }

    public function clientSendable(): bool
    {
        return false;
    }

    public function validate(int $from, int $to, array $input): array
    {
        throw new \InvalidArgumentException('Systémové události posílá server.');
    }

    public function fallback(?array $attachment): string
    {
        return self::text($attachment);
    }

    /** @param array<string, mixed>|null $attachment */
    public static function text(?array $attachment): string
    {
        return 'ℹ️ ' . (string) ($attachment['text'] ?? 'Událost');
    }

    public function prefetch(array $attachment, CardContext $context): void
    {
        $actor = self::int($attachment['actor'] ?? null);
        if ($actor !== null && $actor > 0) {
            $context->wantUser($actor);
        }
    }

    public function present(array $row, array $attachment, CardContext $context): ?array
    {
        $actor = self::int($attachment['actor'] ?? null);

        return ['event' => [
            'type' => (string) ($attachment['type'] ?? 'info'),
            'text' => (string) ($attachment['text'] ?? ''),
            'icon' => $attachment['icon'] ?? null,
            // Kdo událost způsobil (aplikace zvýrazní jméno a ukáže profilovku).
            'actor' => $actor !== null && $actor > 0 ? $context->user($actor) : null,
        ]];
    }
}
