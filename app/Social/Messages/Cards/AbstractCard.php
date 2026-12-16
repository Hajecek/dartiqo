<?php

declare(strict_types=1);

namespace App\Social\Messages\Cards;

/** Výchozí chování karty bez vedlejších účinků. */
abstract class AbstractCard implements MessageCard
{
    public function clientSendable(): bool
    {
        return true;
    }

    public function store(array $data, int $from, int $to, int $conversationId, string $clientId): array
    {
        return $data;
    }

    public function discard(array $attachment): void
    {
    }

    public function attached(array $attachment, int $messageId): void
    {
    }

    public function prefetch(array $attachment, CardContext $context): void
    {
    }

    protected static function int(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        return is_string($value) && preg_match('/^-?\d{1,9}$/', trim($value)) === 1 ? (int) trim($value) : null;
    }
}
