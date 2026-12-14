<?php

declare(strict_types=1);

namespace App\Social\Messages;

use App\Safety\SafetyShield;
use App\Social\SocialNotFound;
use App\Social\SocialPeople;
use InvalidArgumentException;

/** Zprávy 1:1: odeslání, konverzace s hráčem a pravidla „kdo komu smí psát“. */
final class MessageService
{
    public const MAX_BODY = 1000;
    private const MAX_CLIENT_ID = 64;

    private const REFUSALS = [
        'self' => 'Sám sobě psát nemůžeš.',
        'blocked' => 'Tomuto hráči nejde napsat.',
        'private' => 'Tomuto hráči smí psát jen jeho přátelé.',
        'unavailable' => 'Tento hráč není dostupný.',
        'pending' => 'Počkej, až hráč žádost přijme.',
        'declined' => 'Počkej, až hráč žádost přijme.',
    ];

    private readonly MessageRules $rules;

    // $shield zatím nepoužité: Safety Shield (lexikon, limity) se napojí v dalším kroku.
    public function __construct(
        private readonly MessageRepository $repo,
        private readonly SocialPeople $people,
        private readonly ?SafetyShield $shield = null,
    ) {
        $this->rules = new MessageRules($repo, $people);
    }

    /**
     * Pošle zprávu a podle potřeby založí konverzaci nebo žádost.
     * Stejné `client_id` podruhé vrátí už uloženou zprávu.
     *
     * @return array{conversation: array<string, mixed>, message: array<string, mixed>}
     */
    public function send(int $from, string $toPublicId, string $clientId, string $body): array
    {
        $clientId = trim($clientId);
        if ($clientId === '' || mb_strlen($clientId) > self::MAX_CLIENT_ID) {
            throw new InvalidArgumentException('Neplatné id zprávy.');
        }
        $existing = $this->repo->messageByClientId($from, $clientId);
        if ($existing !== null) {
            return $this->result($from, $existing);
        }
        $text = self::cleanBody($body);
        $recipient = $this->people->userByPublicId($toPublicId);
        if ($recipient === null) {
            throw new SocialNotFound('Hráč neexistuje.');
        }
        $to = (int) $recipient['id'];

        $messageId = $this->repo->transaction(function () use ($from, $to, $clientId, $text): int {
            // Řádek konverzace + zámek: odpověď druhé strany nepřeběhne tuhle zprávu.
            $this->repo->ensureConversation($from, $to, $from);
            $conversation = $this->repo->conversationByPair($from, $to) ?? throw new SocialNotFound('Konverzace neexistuje.');
            $conversationId = (int) $conversation['id'];
            $this->repo->lockConversation($conversationId);
            $conversation = $this->repo->conversationById($conversationId) ?? $conversation;

            $verdict = $this->rules->canMessage($from, $to);
            if (!$verdict['can']) {
                throw new InvalidArgumentException(self::REFUSALS[$verdict['reason']] ?? 'Zprávu nejde odeslat.');
            }

            $now = gmdate('Y-m-d H:i:s');
            $changes = [];
            if ($conversation['last_message_id'] === null) {
                // První zpráva páru: rovnou konverzace, nebo žádost.
                $active = $verdict['box'] === 'inbox';
                $changes = ['state' => $active ? 'active' : 'request', 'requested_by' => $from, 'requested_at' => $now, 'accepted_at' => $active ? $now : null];
            } elseif ($conversation['state'] === 'request' && $verdict['box'] === 'inbox') {
                // Odpověď příjemce (nebo nové přátelství / sledování) žádost přijímá.
                $changes = ['state' => 'active', 'accepted_at' => $now];
            } elseif ($conversation['state'] === 'request') {
                // Nová žádost po uplynutí lhůty od smazání předchozí.
                $changes = ['requested_by' => $from, 'requested_at' => $now];
                $this->repo->updateMember($conversationId, $to, ['declined_at' => null]);
            }

            $id = $this->repo->insertMessage($conversationId, $from, $clientId, $text, $now);
            $this->repo->updateConversation($conversationId, $changes + ['last_message_id' => $id, 'last_message_at' => $now]);
            $this->repo->updateMember($conversationId, $from, ['last_read_message_id' => $id, 'hidden' => 0]);
            $this->repo->updateMember($conversationId, $to, ['hidden' => 0]);

            return $id;
        });

        return $this->result($from, $this->repo->messageById($messageId) ?? throw new SocialNotFound('Zpráva neexistuje.'));
    }

    /**
     * Konverzace s hráčem (nebo null) a jestli mu smím psát.
     *
     * @return array{conversation: ?array<string, mixed>, canMessage: bool, reason: ?string}
     */
    public function with(int $viewer, string $publicId): array
    {
        $other = $this->people->userByPublicId($publicId);
        if ($other === null) {
            throw new SocialNotFound('Hráč neexistuje.');
        }
        $otherId = (int) $other['id'];
        $verdict = $this->rules->canMessage($viewer, $otherId);
        $row = $viewer === $otherId || $this->people->blockedEitherWay($viewer, $otherId)
            ? null
            : $this->repo->conversationByPair($viewer, $otherId);

        return [
            'conversation' => $row !== null && $row['last_message_id'] !== null ? $this->conversationPayload($viewer, $row) : null,
            'canMessage' => $verdict['can'],
            'reason' => $verdict['reason'],
        ];
    }

    /**
     * @param array<string, mixed> $message řádek social_messages
     * @return array{conversation: array<string, mixed>, message: array<string, mixed>}
     */
    private function result(int $viewer, array $message): array
    {
        $conversation = $this->repo->conversationById((int) $message['conversation_id']) ?? throw new SocialNotFound('Konverzace neexistuje.');

        return ['conversation' => $this->conversationPayload($viewer, $conversation), 'message' => self::messagePayload($viewer, $message)];
    }

    /**
     * @param array<string, mixed> $row řádek social_conversations
     * @return array<string, mixed>
     */
    private function conversationPayload(int $viewer, array $row): array
    {
        $otherId = (int) $row['user_low'] === $viewer ? (int) $row['user_high'] : (int) $row['user_low'];
        $id = (int) $row['id'];
        $mine = $this->repo->member($id, $viewer) ?? [];
        $theirs = $this->repo->member($id, $otherId) ?? [];
        $lastId = $row['last_message_id'] === null ? null : (int) $row['last_message_id'];
        $last = $lastId === null ? null : $this->repo->messageById($lastId);
        $outgoing = $row['state'] === 'request' && (int) $row['requested_by'] === $viewer;
        $author = $this->people->users([$otherId])[$otherId] ?? ['publicId' => '', 'username' => '', 'first' => '', 'last' => '', 'photo' => null];

        return [
            'id' => (string) $row['uuid'],
            'other' => $author,
            'state' => (string) $row['state'],
            // Příchozí žádost je v Žádostech, vlastní čekající žádost zůstává v konverzacích.
            'box' => $row['state'] === 'request' && !$outgoing ? 'requests' : 'inbox',
            'outgoingRequest' => $outgoing,
            'last' => $last === null ? null : self::messagePayload($viewer, $last),
            'unread' => $last !== null && (int) $last['author_id'] !== $viewer && (int) ($mine['last_read_message_id'] ?? 0) < (int) $last['id'],
            'muted' => (bool) ($mine['muted'] ?? false),
            // Dokud žádost nikdo nepřijal, pisatel neví, jestli ji druhý četl.
            'otherLastReadCursor' => $outgoing || ($theirs['last_read_message_id'] ?? null) === null ? null : (int) $theirs['last_read_message_id'],
            'updatedAt' => self::iso((string) ($row['last_message_at'] ?? $row['created_at'])),
        ];
    }

    /**
     * @param array<string, mixed> $row řádek social_messages
     * @return array<string, mixed>
     */
    private static function messagePayload(int $viewer, array $row): array
    {
        $deleted = $row['deleted_at'] !== null;

        return [
            'id' => (string) $row['uuid'],
            'cursor' => (int) $row['id'],
            'clientId' => (string) $row['client_id'],
            'mine' => (int) $row['author_id'] === $viewer,
            'body' => $deleted ? null : (string) $row['body'],
            'deleted' => $deleted,
            'createdAt' => self::iso((string) $row['created_at']),
        ];
    }

    /** Čas z DB (UTC) jako ISO 8601 s Z. */
    private static function iso(string $dateTime): string
    {
        return gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($dateTime . ' UTC'));
    }

    /** Text zprávy oříznutý o mezery, 1 až 1000 znaků. */
    private static function cleanBody(string $body): string
    {
        $text = trim(preg_replace('/\R{3,}/u', "\n\n", str_replace("\r\n", "\n", $body)) ?? '');
        if (!mb_check_encoding($text, 'UTF-8')) {
            throw new InvalidArgumentException('Zpráva není platný text.');
        }
        if ($text === '') {
            throw new InvalidArgumentException('Zpráva je prázdná.');
        }
        if (mb_strlen($text) > self::MAX_BODY) {
            throw new InvalidArgumentException('Zpráva může mít nejvýše ' . self::MAX_BODY . ' znaků.');
        }

        return $text;
    }
}
