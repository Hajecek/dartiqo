<?php

declare(strict_types=1);

namespace App\Safety\Adapters;

use App\Core\Database;
use App\Safety\ContentSnapshot;
use App\Safety\ModerationState;

/**
 * Zprávy 1:1. Skenují se jen na nahlášení (žádný automatický sken); admin vidí zprávu
 * i s pěti předchozími zprávami konverzace jako kontext.
 */
final class MessageAdapter implements ContentAdapter
{
    private const CONTEXT_MESSAGES = 5;

    public function __construct(private readonly Database $social)
    {
    }

    public function type(): string
    {
        return 'message';
    }

    public function snapshot(string $id, ?array $pendingPayload): ?ContentSnapshot
    {
        $row = $this->social->fetch('SELECT author_id, body FROM social_messages WHERE uuid = ?', [$id]);
        if ($row === null) {
            return null;
        }

        return new ContentSnapshot('message', $id, (int) $row['author_id'], [['field' => 'body', 'text' => (string) $row['body']]]);
    }

    public function apply(string $id, string $state, ?array $pendingPayload): void
    {
        if (ModerationState::isPublic($state)) {
            return;
        }
        // Neveřejná zpráva zmizí z konverzace (zůstane „Zpráva byla smazána“); čas smazání se nepřepisuje.
        $this->social->query(
            'UPDATE social_messages SET deleted_at = COALESCE(deleted_at, UTC_TIMESTAMP()), moderation_state = ? WHERE uuid = ?',
            [$state, $id]
        );
    }

    public function describe(string $id, ?array $pendingPayload): array
    {
        $row = $this->social->fetch('SELECT id, conversation_id, body FROM social_messages WHERE uuid = ?', [$id]);
        $text = (string) ($row['body'] ?? '');
        if ($row !== null) {
            // Předchozí zprávy od nejstarší; LIMIT je konstanta, ne vstup.
            $context = $this->social->fetchAll(
                'SELECT author_id, body FROM social_messages WHERE conversation_id = ? AND id < ? ORDER BY id DESC LIMIT ' . self::CONTEXT_MESSAGES,
                [(int) $row['conversation_id'], (int) $row['id']]
            );
            if ($context !== []) {
                $lines = array_map(static fn (array $m): string => '#' . $m['author_id'] . ': ' . $m['body'], array_reverse($context));
                $text = "Předchozí zprávy:\n" . implode("\n", $lines) . "\n\nNahlášená zpráva:\n" . $text;
            }
        }

        return [
            'title' => 'Message',
            'text' => mb_substr($text, 0, 4000),
            'media' => [],
            'link' => null,
        ];
    }

    public function authorOf(string $id): ?int
    {
        $row = $this->social->fetch('SELECT author_id FROM social_messages WHERE uuid = ?', [$id]);

        return $row === null ? null : (int) $row['author_id'];
    }

    public function quarantine(string $id, ?array $pendingPayload): void
    {
    }
}
