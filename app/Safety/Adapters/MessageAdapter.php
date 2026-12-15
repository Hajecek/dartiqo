<?php

declare(strict_types=1);

namespace App\Safety\Adapters;

use App\Core\Database;
use App\Safety\ContentSnapshot;
use App\Safety\ModerationState;
use App\Social\Messages\MessageRepository;

/**
 * Zprávy 1:1. Skenují se jen na nahlášení (žádný automatický sken); admin vidí zprávu
 * i s pěti předchozími zprávami konverzace jako kontext.
 */
final class MessageAdapter implements ContentAdapter, ReporterScoped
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

    /** Zprávu smí nahlásit jen účastník její konverzace (uuid cizí konverzace nesmí vyzradit obsah moderátorům). */
    public function canReport(int $reporterId, string $id): bool
    {
        return $this->social->fetch(
            'SELECT 1 FROM social_messages m JOIN social_conversation_members c ON c.conversation_id = m.conversation_id AND c.user_id = ? WHERE m.uuid = ?',
            [$reporterId, $id]
        ) !== null;
    }

    public function apply(string $id, string $state, ?array $pendingPayload): void
    {
        if (ModerationState::isPublic($state)) {
            // Vrací jen to, co skryla moderace (stav jiný než APPROVED); zprávu smazanou autorem nechává smazanou.
            $changed = $this->social->query(
                "UPDATE social_messages SET deleted_at = NULL, moderation_state = 'APPROVED' WHERE uuid = ? AND moderation_state <> 'APPROVED'",
                [$id]
            )->rowCount();
        } else {
            // Už smazaná zpráva (autorem) zůstane beze změny, aby ji pozdější schválení nevrátilo.
            $changed = $this->social->query(
                'UPDATE social_messages SET deleted_at = UTC_TIMESTAMP(), moderation_state = ? WHERE uuid = ? AND deleted_at IS NULL',
                [$state, $id]
            )->rowCount();
        }
        // Skrytí / obnovení se propíše do otevřených chatů (zpráva i citace v odpovědích na ni).
        $row = $changed > 0 ? $this->social->fetch('SELECT id FROM social_messages WHERE uuid = ?', [$id]) : null;
        if ($row !== null) {
            (new MessageRepository($this->social))->touchMessage((int) $row['id']);
        }
    }

    public function describe(string $id, ?array $pendingPayload): array
    {
        $row = $this->social->fetch('SELECT id, conversation_id, body FROM social_messages WHERE uuid = ?', [$id]);
        $text = (string) ($row['body'] ?? '');
        if ($row !== null) {
            // Upravená zpráva: moderátor vidí i předchozí znění (uživatelé historii nevidí).
            $edits = $this->social->fetchAll('SELECT body, edited_at FROM social_message_edits WHERE message_id = ? ORDER BY id ASC', [(int) $row['id']]);
            if ($edits !== []) {
                $lines = array_map(static fn (array $e): string => '[platilo do ' . $e['edited_at'] . ' UTC] ' . $e['body'], $edits);
                $text = "Předchozí znění (od nejstaršího):\n" . implode("\n", $lines) . "\n\nAktuální znění:\n" . $text;
            }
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
