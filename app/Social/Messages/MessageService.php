<?php

declare(strict_types=1);

namespace App\Social\Messages;

use App\Safety\Exceptions\ContentRejectedException;
use App\Safety\ModerationState;
use App\Safety\SafetyShield;
use App\Social\Messages\Cards\CheckoutCard;
use App\Social\Messages\Cards\MessageCard;
use App\Social\Messages\Cards\MessageCards;
use App\Social\SocialMediaStorage;
use App\Social\SocialNotFound;
use App\Social\SocialPeople;
use App\Social\SocialPhotoStorage;
use App\Social\SocialPush;
use InvalidArgumentException;

/** Zprávy 1:1: odeslání, konverzace s hráčem a pravidla „kdo komu smí psát“. */
final class MessageService
{
    public const MAX_BODY = 1000;
    private const MAX_CLIENT_ID = 64;
    private const PAGE = 30;
    private const MESSAGES_PAGE = 50;
    /** Fotek a videí na stránku v profilu chatu (mřížka po třech). */
    private const MEDIA_PAGE = 60;
    private const SEARCH_PAGE = 30;
    /** Hledání v chatu: kratší dotaz nic nehledá, delší se ořízne. */
    private const SEARCH_MIN = 2;
    private const SEARCH_MAX = 100;
    private const CLIENT_ID_REUSED = 'Neplatné id zprávy.';
    /** Upravit vlastní zprávu jde jen tolik sekund od odeslání (čas serveru). */
    public const EDIT_WINDOW = 900;
    /** Délka náhledu citované zprávy. */
    public const REPLY_PREVIEW = 140;
    /** Nejvýš tolik změněných zpráv v jedné odpovědi `changed_since`. */
    private const CHANGED_PAGE = 100;
    /** Překryv značky „změněno od“: změna potvrzená až po čtení (souběh, rozdíl hodin PHP a DB) se pošle v dalším kole. */
    private const CHANGED_OVERLAP_MS = 10000;

    private const REFUSALS = [
        'self' => 'Sám sobě psát nemůžeš.',
        'blocked' => 'Tomuto hráči nejde napsat.',
        'private' => 'Tomuto hráči smí psát jen jeho přátelé.',
        'unavailable' => 'Tento hráč není dostupný.',
        'pending' => 'Počkej, až hráč žádost přijme.',
        'declined' => 'Počkej, až hráč žádost přijme.',
    ];

    private readonly MessageRules $rules;

    public function __construct(
        private readonly MessageRepository $repo,
        private readonly SocialPeople $people,
        private readonly ?SafetyShield $shield = null,
        private ?MessageAttachments $attachments = null,
        private ?MessageCards $cards = null,
    ) {
        $this->rules = new MessageRules($repo, $people);
    }

    /** Registr Smart Message Cards; výzvy z něj posílají systémové zprávy přes postSystem(). */
    public function cards(): MessageCards
    {
        if ($this->cards === null) {
            $this->cards = MessageCards::make(social_db(), db(), $this->people);
        }
        $post = fn (int $conversationId, string $clientId, string $kind, array $attachment): int => $this->postSystem($conversationId, $clientId, $kind, $attachment);
        $this->cards->battles()->setPostSystem($post);
        $this->cards->duels()->setPostSystem($post);
        $this->cards->streaks()->setPostSystem($post);
        $this->cards->leagues()->setPostSystem($post);

        return $this->cards;
    }

    private ?Groups\GroupService $groups = null;

    /** Group League (systémové zprávy ligy jdou do skupiny). */
    public function leagues(): Leagues\LeagueService
    {
        return $this->cards()->leagues();
    }

    /** Skupinové konverzace (události skupiny se posílají jako systémové zprávy). */
    public function groups(): Groups\GroupService
    {
        if ($this->groups === null) {
            $this->groups = new Groups\GroupService($this->repo, $this->people, $this->shield);
            $this->groups->setPostSystem(fn (int $conversationId, string $clientId, string $kind, array $attachment): int => $this->postSystem($conversationId, $clientId, $kind, $attachment));
        }

        return $this->groups;
    }

    /**
     * Systémová zpráva (autor 0) – výsledek zápasu, událost. Idempotentní podle `$clientId`.
     *
     * @param array<string, mixed> $attachment
     */
    public function postSystem(int $conversationId, string $clientId, string $kind, array $attachment): int
    {
        return $this->repo->transaction(function () use ($conversationId, $clientId, $kind, $attachment): int {
            $this->repo->lockedConversation($conversationId) ?? throw new SocialNotFound('Konverzace neexistuje.');
            $existing = $this->repo->messageByClientId(self::SYSTEM_AUTHOR, $clientId);
            if ($existing !== null) {
                return (int) $existing['id'];
            }
            $now = gmdate('Y-m-d H:i:s');
            $id = $this->repo->insertMessage($conversationId, self::SYSTEM_AUTHOR, $clientId, '', $now, null, $kind, $attachment);
            $this->repo->updateConversation($conversationId, ['last_message_id' => $id, 'last_message_at' => $now]);
            $this->repo->unhideAll($conversationId);

            return $id;
        });
    }

    /** Autor systémových zpráv (users.id 0 neexistuje). */
    public const SYSTEM_AUTHOR = 0;

    private function attachments(): MessageAttachments
    {
        return $this->attachments ??= new MessageAttachments(new SocialMediaStorage(new SocialPhotoStorage()), new MessageInvites(db()));
    }

    /**
     * Pošle zprávu a podle potřeby založí konverzaci nebo žádost.
     * Stejné `client_id` podruhé vrátí už uloženou zprávu.
     *
     * @return array{conversation: array<string, mixed>, message: array<string, mixed>}
     */
    /**
     * @param string $kind text | photo | video | invite | achievement | match
     * @param array<string, mixed> $input pole požadavku s údaji přílohy
     * @param array<string, ?string> $files dočasné soubory `media` a `poster`
     */
    public function send(int $from, string $toPublicId, string $clientId, string $body, ?string $replyTo = null, string $kind = 'text', array $input = [], array $files = []): array
    {
        // Asistent: „@dartiqo checkout 121“ se pošle jako karta s cestou zavření (počítá server).
        if (($kind === 'text' || $kind === '') && ($score = CheckoutCard::command($body)) !== null) {
            $kind = 'checkout';
            $input = ['score' => $score];
            $body = '';
        }
        $card = $this->cards()->get($kind);
        if ($card !== null && !$card->clientSendable()) {
            throw new InvalidArgumentException('Tento typ zprávy posílá jen server.');
        }
        $kind = $card !== null ? $kind : MessageAttachments::kind($kind);
        $clientId = trim($clientId);
        if ($clientId === '' || mb_strlen($clientId) > self::MAX_CLIENT_ID) {
            throw new InvalidArgumentException('Neplatné id zprávy.');
        }
        $existing = $this->repo->messageByClientId($from, $clientId);
        if ($existing !== null) {
            $this->assertSamePair($existing, $from, $toPublicId);

            return $this->result($from, $existing);
        }
        // Efekt zprávy (180, bullseye…) volí odesílatel jen u textu, fotky a videa.
        $effect = $input['effect'] ?? null;
        if ($effect !== null && $effect !== '') {
            if (!is_string($effect) || !in_array($effect, MessageReactions::EFFECTS, true) || !in_array($kind, ['text', 'photo', 'video'], true)) {
                throw new InvalidArgumentException('Tento efekt zprávy neznáme.');
            }
        } else {
            $effect = null;
        }
        // U přílohy je text nepovinný popisek.
        $text = $kind === 'text' ? self::cleanBody($body) : self::cleanCaption($body);
        $recipientEarly = $card === null ? null : $this->people->userByPublicId($toPublicId);
        if ($card !== null && $recipientEarly === null) {
            throw new SocialNotFound('Hráč neexistuje.');
        }
        $prepared = match (true) {
            $kind === 'text' => null,
            $card !== null => $card->validate($from, (int) $recipientEarly['id'], $input),
            default => $this->attachments()->validate($kind, $input, $files),
        };
        $checked = trim($text . ' ' . ($prepared['text'] ?? ''));
        // Lexikon: čistý text bez vedlejších účinků, proto před založením konverzace. Automatický sken zpráv
        // není, zprávy se kontrolují jen na nahlášení (ReportService).
        if ($checked !== '' && $this->shield()->filter()->check($checked)['action'] === 'reject') {
            throw new ContentRejectedException([
                'state' => ModerationState::REJECTED,
                'jobId' => null,
                'reason' => 'community_guidelines',
                'canAppeal' => false,
                'canEdit' => true,
                'appeal' => null,
                'support' => false,
            ]);
        }
        $recipient = $this->people->userByPublicId($toPublicId);
        if ($recipient === null) {
            throw new SocialNotFound('Hráč neexistuje.');
        }
        $to = (int) $recipient['id'];
        $replyToId = $this->replyTarget($from, $to, $replyTo);

        $attachment = null;
        if ($card !== null && $prepared !== null) {
            return $this->sendCard($card, $prepared['data'], $from, $to, $clientId, $text, $replyToId);
        }
        if ($prepared !== null) {
            if ($kind === 'invite') {
                // Pozvánka se zakládá v hlavní DB mimo transakci: nejdřív ověřit, že hráči smím psát.
                $verdict = $this->rules->canMessage($from, $to, $this->repo->conversationByPair($from, $to));
                if (!$verdict['can']) {
                    throw new InvalidArgumentException(self::REFUSALS[$verdict['reason']] ?? 'Zprávu nejde odeslat.');
                }
            }
            $attachment = $this->attachments()->store($kind, $prepared['data'], $files, $from, $to, $clientId);
        }

        try {
            $messageId = $this->insert($from, $to, $clientId, $text, $replyToId, $kind, $attachment);
        } catch (\Throwable $e) {
            $this->attachments()->discard($attachment);
            throw $e;
        }

        if ($effect !== null) {
            social_db()->query('UPDATE social_messages SET effect = ? WHERE id = ? AND effect IS NULL', [$effect, $messageId]);
        }
        $row = $this->repo->messageById($messageId) ?? throw new SocialNotFound('Zpráva neexistuje.');
        if (isset($attachment['path']) && (MessageAttachments::decode($row)['path'] ?? null) !== $attachment['path']) {
            // Souběžné opakování se stejným client_id uložilo zprávu první: vlastní média nejsou potřeba.
            $this->attachments()->discard($attachment);
        }

        return $this->result($from, $row);
    }

    /** Druhy zpráv, které jdou poslat do skupiny (karty dvojice – výzva, duel, pozvánka – ne). */
    public const GROUP_KINDS = ['text', 'photo', 'video', 'voice', 'checkout', 'player_statistics', 'watch_match'];

    /**
     * Pošle zprávu do skupiny (podle uuid konverzace). Stejné `client_id` podruhé vrátí uloženou zprávu.
     * Push členům posílá controller (jen u nové zprávy).
     *
     * @param array<string, mixed> $input
     * @param array<string, ?string> $files
     * @return array{conversation: array<string, mixed>, message: array<string, mixed>}
     */
    public function sendToGroup(int $from, string $conversationUuid, string $clientId, string $body, ?string $replyTo = null, string $kind = 'text', array $input = [], array $files = []): array
    {
        if (($kind === 'text' || $kind === '') && ($score = CheckoutCard::command($body)) !== null) {
            $kind = 'checkout';
            $input = ['score' => $score];
            $body = '';
        }
        $kind = $kind === '' ? 'text' : $kind;
        $card = $this->cards()->get($kind);
        if (!in_array($kind, self::GROUP_KINDS, true) || ($card !== null && !$card->clientSendable())) {
            throw new InvalidArgumentException('Tenhle typ zprávy do skupiny poslat nejde.');
        }
        $kind = $card !== null ? $kind : MessageAttachments::kind($kind);
        $clientId = trim($clientId);
        if ($clientId === '' || mb_strlen($clientId) > self::MAX_CLIENT_ID) {
            throw new InvalidArgumentException('Neplatné id zprávy.');
        }
        [$group] = $this->participant($from, $conversationUuid);
        if (!self::isGroup($group)) {
            throw new SocialNotFound('Skupina neexistuje.');
        }
        $groupId = (int) $group['id'];
        $existing = $this->repo->messageByClientId($from, $clientId);
        if ($existing !== null) {
            if ((int) $existing['conversation_id'] !== $groupId) {
                throw new InvalidArgumentException(self::CLIENT_ID_REUSED);
            }

            return $this->result($from, $existing);
        }
        $effect = $input['effect'] ?? null;
        if ($effect !== null && $effect !== '') {
            if (!is_string($effect) || !in_array($effect, MessageReactions::EFFECTS, true) || !in_array($kind, ['text', 'photo', 'video'], true)) {
                throw new InvalidArgumentException('Tento efekt zprávy neznáme.');
            }
        } else {
            $effect = null;
        }
        $text = $kind === 'text' ? self::cleanBody($body) : self::cleanCaption($body);
        $prepared = match (true) {
            $kind === 'text' => null,
            $card !== null => $card->validate($from, 0, $input),
            default => $this->attachments()->validate($kind, $input, $files),
        };
        $checked = trim($text . ' ' . ($prepared['text'] ?? ''));
        if ($checked !== '' && $this->shield()->filter()->check($checked)['action'] === 'reject') {
            throw new ContentRejectedException([
                'state' => ModerationState::REJECTED,
                'jobId' => null,
                'reason' => 'community_guidelines',
                'canAppeal' => false,
                'canEdit' => true,
                'appeal' => null,
                'support' => false,
            ]);
        }
        $replyToId = null;
        if (trim((string) $replyTo) !== '') {
            $quoted = $this->repo->messageByUuid(trim((string) $replyTo));
            if ($quoted === null || (int) $quoted['conversation_id'] !== $groupId) {
                throw new InvalidArgumentException('Citovaná zpráva neexistuje.');
            }
            $replyToId = (int) $quoted['id'];
        }
        $attachment = null;
        if ($prepared !== null) {
            $attachment = $card !== null
                ? $card->store($prepared['data'], $from, 0, $groupId, $clientId)
                : $this->attachments()->store($kind, $prepared['data'], $files, $from, 0, $clientId);
        }
        try {
            $messageId = $this->repo->transaction(function () use ($from, $groupId, $clientId, $text, $replyToId, $kind, $attachment): int {
                $this->repo->lockedConversation($groupId) ?? throw new SocialNotFound('Skupina neexistuje.');
                $existing = $this->repo->messageByClientId($from, $clientId);
                if ($existing !== null) {
                    if ((int) $existing['conversation_id'] !== $groupId) {
                        throw new InvalidArgumentException(self::CLIENT_ID_REUSED);
                    }

                    return (int) $existing['id'];
                }
                // Členství znovu pod zámkem: odebraný člen mezitím nic nepošle.
                $member = $this->repo->member($groupId, $from);
                if ($member === null || $member['left_at'] !== null) {
                    throw new SocialNotFound('Skupina neexistuje.');
                }
                $this->shield()->assertCanPublish($from, 'message');
                $now = gmdate('Y-m-d H:i:s');
                $id = $this->repo->insertMessage($groupId, $from, $clientId, $text, $now, $replyToId, $kind, $attachment);
                $this->repo->updateConversation($groupId, ['last_message_id' => $id, 'last_message_at' => $now]);
                $this->repo->updateMember($groupId, $from, ['last_read_message_id' => $id]);
                $this->repo->unhideAll($groupId);

                return $id;
            });
        } catch (\Throwable $e) {
            if ($card !== null && $attachment !== null) {
                $card->discard($attachment);
            } else {
                $this->attachments()->discard($attachment);
            }
            throw $e;
        }
        if ($card !== null && $attachment !== null) {
            $card->attached($attachment, $messageId);
        }
        if ($effect !== null) {
            social_db()->query('UPDATE social_messages SET effect = ? WHERE id = ? AND effect IS NULL', [$effect, $messageId]);
        }
        $row = $this->repo->messageById($messageId) ?? throw new SocialNotFound('Zpráva neexistuje.');
        if ($card === null && isset($attachment['path']) && (MessageAttachments::decode($row)['path'] ?? null) !== $attachment['path']) {
            $this->attachments()->discard($attachment);
        }

        return $this->result($from, $row);
    }

    /**
     * Karta s vedlejšími účinky (např. výzva): pravidla psaní se ověří předem, karta se založí,
     * zpráva uloží a karta se dozví id zprávy. Při chybě se vedlejší účinky vrátí.
     *
     * @param array<string, mixed> $data z MessageCard::validate()
     * @return array{conversation: array<string, mixed>, message: array<string, mixed>}
     */
    private function sendCard(MessageCard $card, array $data, int $from, int $to, string $clientId, string $text, ?int $replyToId): array
    {
        $verdict = $this->rules->canMessage($from, $to, $this->repo->conversationByPair($from, $to));
        if (!$verdict['can']) {
            throw new InvalidArgumentException(self::REFUSALS[$verdict['reason']] ?? 'Zprávu nejde odeslat.');
        }
        $conversationId = $this->repo->ensureConversation($from, $to, $from);
        $attachment = $card->store($data, $from, $to, $conversationId, $clientId);
        try {
            $messageId = $this->insert($from, $to, $clientId, $text, $replyToId, $card->kind(), $attachment);
        } catch (\Throwable $e) {
            $card->discard($attachment);
            throw $e;
        }
        $card->attached($attachment, $messageId);
        $row = $this->repo->messageById($messageId) ?? throw new SocialNotFound('Zpráva neexistuje.');

        return $this->result($from, $row);
    }

    /**
     * Uloží zprávu v transakci (konverzace, žádost, počítadla) a vrátí její id.
     *
     * @param array<string, mixed>|null $attachment
     */
    private function insert(int $from, int $to, string $clientId, string $text, ?int $replyToId, string $kind, ?array $attachment): int
    {
        // Řádek konverzace se zakládá mimo transakci (je idempotentní), v transakci se pak zamyká existující.
        $conversationId = $this->repo->ensureConversation($from, $to, $from);

        return $this->repo->transaction(function () use ($from, $to, $clientId, $text, $conversationId, $replyToId, $kind, $attachment): int {
            // Zamykací čtení: odpověď druhé strany nepřeběhne tuhle zprávu a vidíme poslední potvrzený stav.
            $conversation = $this->repo->lockedConversation($conversationId) ?? throw new SocialNotFound('Konverzace neexistuje.');
            // Opakované odeslání, které čekalo na zámek, už najde zprávu uloženou prvním požadavkem.
            $existing = $this->repo->messageByClientId($from, $clientId);
            if ($existing !== null) {
                if ((int) $existing['conversation_id'] !== $conversationId) {
                    throw new InvalidArgumentException(self::CLIENT_ID_REUSED);
                }

                return (int) $existing['id'];
            }

            $verdict = $this->rules->canMessage($from, $to, $conversation);
            if (!$verdict['can']) {
                throw new InvalidArgumentException(self::REFUSALS[$verdict['reason']] ?? 'Zprávu nejde odeslat.');
            }

            // Sankce a limity až pro skutečně novou zprávu: opakování (idempotence) i odmítnutí pravidly se nepočítají.
            // Počítadla jsou ve stejné DB jako transakce, takže pád dalšího kroku jejich zvýšení vrátí zpět.
            $this->shield()->assertCanPublish($from, 'message');
            if ($verdict['box'] !== 'inbox') {
                // Povolená zpráva mimo inbox je vždy nová žádost (druhá zpráva před přijetím skončila v pravidlech).
                $this->shield()->rates()->hit($from, 'message_request', $this->shield()->settings()->int('rate_message_requests_per_day'), 86400);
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

            $id = $this->repo->insertMessage($conversationId, $from, $clientId, $text, $now, $replyToId, $kind, $attachment);
            $this->repo->updateConversation($conversationId, $changes + ['last_message_id' => $id, 'last_message_at' => $now]);
            $this->repo->updateMember($conversationId, $from, ['last_read_message_id' => $id, 'hidden' => 0]);
            $this->repo->updateMember($conversationId, $to, ['hidden' => 0]);

            return $id;
        });
    }

    /**
     * Citovaná zpráva (uuid) musí být ze stejné konverzace dvojice, jinak 422. Bez citace null.
     */
    private function replyTarget(int $from, int $to, ?string $replyTo): ?int
    {
        $replyTo = trim((string) $replyTo);
        if ($replyTo === '') {
            return null;
        }
        $quoted = $this->repo->messageByUuid($replyTo);
        $conversation = $from === $to ? null : $this->repo->conversationByPair($from, $to);
        if ($quoted === null || $conversation === null || (int) $quoted['conversation_id'] !== (int) $conversation['id']) {
            throw new InvalidArgumentException('Citovaná zpráva neexistuje.');
        }

        return (int) $quoted['id'];
    }

    /**
     * Opakované `client_id` musí patřit stejné dvojici; jinak by odpověď vrátila zprávu z cizí konverzace.
     *
     * @param array<string, mixed> $message
     */
    private function assertSamePair(array $message, int $from, string $toPublicId): void
    {
        $conversation = $this->repo->conversationById((int) $message['conversation_id']);
        $recipient = $this->people->userByPublicId($toPublicId);
        $to = $recipient === null ? null : (int) $recipient['id'];
        if ($conversation === null || $to === null
            || (int) $conversation['user_low'] !== min($from, $to) || (int) $conversation['user_high'] !== max($from, $to)) {
            throw new InvalidArgumentException(self::CLIENT_ID_REUSED);
        }
    }

    private function shield(): SafetyShield
    {
        return $this->shield ?? SafetyShield::instance();
    }

    /**
     * Seznam konverzací (`inbox`) nebo příchozích žádostí (`requests`), nejnovější první, po 30.
     *
     * @return array{conversations: list<array<string, mixed>>, nextCursor: ?int, unread: int, requests: int}
     */
    public function list(int $viewer, string $box, ?int $before, bool $groups = false): array
    {
        $this->promoteRequests($viewer);
        $rows = $this->repo->listFor($viewer, $box === 'requests' ? 'requests' : 'inbox', $before, $this->people->blockedIds($viewer), self::PAGE + 1, $groups);
        $more = count($rows) > self::PAGE;
        $rows = array_slice($rows, 0, self::PAGE);

        $activity = $this->lastActive($viewer, $rows);

        return [
            'conversations' => array_map(fn (array $row): array => $this->conversationPayload($viewer, $row, $activity), $rows),
            'nextCursor' => $more ? (int) $rows[self::PAGE - 1]['last_message_id'] : null,
        ] + $this->unread($viewer, false, $groups);
    }

    /**
     * Počty pro odznak: nepřečtené konverzace (bez žádostí) a čekající žádosti.
     *
     * @return array{unread: int, requests: int}
     */
    public function unread(int $viewer, bool $promote = true, bool $groups = false): array
    {
        if ($promote) {
            $this->promoteRequests($viewer);
        }

        return $this->repo->counts($viewer, $this->people->blockedIds($viewer), $groups);
    }

    /**
     * Zprávy konverzace: s `$after` vzestupně od kurzoru, jinak posledních 50 (starší než `$before`).
     * S `$changedSince` (značka z minulé odpovědi) navíc `changed`: starší zprávy upravené nebo smazané od té doby.
     * Každá odpověď nese novou značku `changedSince` pro další kolo.
     *
     * @return array{conversation: array<string, mixed>, messages: list<array<string, mixed>>, hasMore: bool, changed: list<array<string, mixed>>, changedSince: string}
     */
    public function messages(int $viewer, string $conversationUuid, ?int $after, ?int $before, ?string $changedSince = null, bool $peek = false): array
    {
        // Značka se bere před čtením: co se změní během něj, přijde v dalším kole.
        $token = self::changedToken();
        [$row, $member] = $this->participant($viewer, $conversationUuid);
        $cleared = (int) ($member['cleared_message_id'] ?? 0);
        $rows = $this->repo->messagesIn((int) $row['id'], $viewer, $cleared, $after, $before, self::MESSAGES_PAGE + 1);
        $more = count($rows) > self::MESSAGES_PAGE;
        $rows = array_slice($rows, 0, self::MESSAGES_PAGE);
        if ($after === null) {
            $rows = array_reverse($rows);
        }
        $since = self::parseChangedToken($changedSince);
        $found = $since === null ? ['rows' => [], 'more' => false] : $this->repo->changedIn((int) $row['id'], $viewer, $cleared, $since['at'], $since['id'], self::CHANGED_PAGE);
        $changed = $found['rows'];
        // Plná stránka změn: další kolo pokračuje přesně za posledním řádkem, nic za 100. řádkem se nepřeskočí.
        $token = self::nextChangedToken($changed, self::CHANGED_PAGE, $token, $found['more']);
        $conversation = $this->conversationPayload($viewer, $row);
        $name = self::displayName($conversation['other']);
        // Kdo se ptá na zprávy, má chat otevřený. Náhled předem (`peek`, seznam konverzací) ne.
        if (!$peek) {
            $this->repo->touchPresence((int) $row['id'], $viewer, self::nowMs());
        }

        return [
            'conversation' => $conversation,
            'presence' => $this->presenceOf($viewer, $row),
            'messages' => $this->messagePayloads($viewer, $rows, $name),
            'hasMore' => $more,
            'changed' => $this->messagePayloads($viewer, $changed, $name),
            'changedSince' => $token,
        ];
    }

    /**
     * Fotky a videa, která si hráči v konverzaci poslali, od nejnovějších (profil chatu).
     * `$type` photo | video zúží na jeden druh, jiná hodnota (i null) vrátí obojí.
     * První stránka (bez `$before`) přidá `counts` – kolik je fotek a videí celkem (počty ve filtru).
     *
     * @return array{messages: list<array<string, mixed>>, hasMore: bool, counts?: array{photo: int, video: int}}
     */
    public function media(int $viewer, string $conversationUuid, ?int $before, ?string $type = null): array
    {
        [$row, $member] = $this->participant($viewer, $conversationUuid);
        $kind = in_array($type, ['photo', 'video'], true) ? $type : null;
        $cleared = (int) ($member['cleared_message_id'] ?? 0);
        $rows = $this->repo->mediaIn((int) $row['id'], $viewer, $cleared, $before, self::MEDIA_PAGE + 1, $kind);
        $page = $this->page($viewer, $rows, self::MEDIA_PAGE);
        if ($before === null) {
            $page['counts'] = $this->repo->mediaCounts((int) $row['id'], $viewer, $cleared);
        }

        return $page;
    }

    /**
     * Hledání v textu a popiscích zpráv konverzace, od nejnovějších. Dotaz kratší než 2 znaky nic nenajde.
     *
     * @return array{messages: list<array<string, mixed>>, hasMore: bool}
     */
    public function search(int $viewer, string $conversationUuid, string $query, ?int $before): array
    {
        [$row, $member] = $this->participant($viewer, $conversationUuid);
        $query = mb_substr(trim(preg_replace('/\s+/u', ' ', $query) ?? ''), 0, self::SEARCH_MAX);
        if (mb_strlen($query) < self::SEARCH_MIN) {
            return ['messages' => [], 'hasMore' => false];
        }
        $rows = $this->repo->searchIn((int) $row['id'], $viewer, (int) ($member['cleared_message_id'] ?? 0), $query, $before, self::SEARCH_PAGE + 1);

        return $this->page($viewer, $rows, self::SEARCH_PAGE);
    }

    /**
     * Stránka zpráv od nejnovějších: o jeden řádek víc, než se vrací, říká, jestli je další.
     *
     * @param list<array<string, mixed>> $rows
     * @return array{messages: list<array<string, mixed>>, hasMore: bool}
     */
    private function page(int $viewer, array $rows, int $size): array
    {
        return [
            'messages' => $this->messagePayloads($viewer, array_slice($rows, 0, $size), null),
            'hasMore' => count($rows) > $size,
        ];
    }

    /**
     * Upraví vlastní zprávu (do 15 min od odeslání). Stejná pravidla textu i slov jako nová zpráva;
     * předchozí znění zůstane v historii pro moderátory. Bez pushe, pořadí konverzací i nepřečtené se nemění.
     *
     * @return array{message: array<string, mixed>}
     */
    public function edit(int $viewer, string $messageUuid, string $body): array
    {
        $message = $this->ownMessage($viewer, $messageUuid, 'Upravit jde jen vlastní zprávu.');
        self::assertEditable($message);
        $text = self::cleanBody($body);
        if ($this->shield()->filter()->check($text)['action'] === 'reject') {
            throw new ContentRejectedException([
                'state' => ModerationState::REJECTED,
                'jobId' => null,
                'reason' => 'community_guidelines',
                'canAppeal' => false,
                'canEdit' => true,
                'appeal' => null,
                'support' => false,
            ]);
        }
        $this->repo->transaction(function () use ($viewer, $message, $text): void {
            $locked = $this->repo->lockedMessage((int) $message['id']) ?? throw new SocialNotFound('Zpráva neexistuje.');
            self::assertEditable($locked);
            if ((string) $locked['body'] === $text) {
                return;
            }
            // Úprava se počítá do stejného minutového limitu jako zprávy (a respektuje zákaz publikování).
            $this->shield()->assertCanPublish($viewer, 'message');
            $this->repo->editMessage((int) $locked['id'], (string) $locked['body'], $text, gmdate('Y-m-d H:i:s'));
        });
        $fresh = $this->repo->messageById((int) $message['id']) ?? throw new SocialNotFound('Zpráva neexistuje.');
        $conversation = $this->repo->conversationById((int) $fresh['conversation_id']);
        $other = $conversation === null ? 0 : self::otherId($viewer, $conversation);
        $name = self::displayName($this->people->users([$other])[$other] ?? []);

        return ['message' => $this->messagePayloads($viewer, [$fresh], $name)[0]];
    }

    /**
     * Přijme pozvánku do online zápasu ze zprávy. Vrátí online zápas (lobby) a zprávu s novým stavem;
     * odesílatel změnu dostane přes `changed_since`.
     *
     * @return array{match: array<string, mixed>, message: array<string, mixed>}
     */
    public function acceptInvite(int $viewer, string $messageUuid): array
    {
        [$message, $inviteId] = $this->incomingInvite($viewer, $messageUuid);
        $match = $this->attachments()->accept($viewer, $inviteId);
        $this->repo->touchMessage((int) $message['id']);

        return ['match' => $match, 'message' => $this->freshPayload($viewer, (int) $message['id'])];
    }

    /** @return array{message: array<string, mixed>} */
    public function declineInvite(int $viewer, string $messageUuid): array
    {
        [$message, $inviteId] = $this->incomingInvite($viewer, $messageUuid);
        $this->attachments()->decline($viewer, $inviteId);
        $this->repo->touchMessage((int) $message['id']);

        return ['message' => $this->freshPayload($viewer, (int) $message['id'])];
    }

    /**
     * Příchozí pozvánka v mé konverzaci: [řádek zprávy, id pozvánky].
     *
     * @return array{0: array<string, mixed>, 1: int}
     */
    private function incomingInvite(int $viewer, string $messageUuid): array
    {
        $message = $this->visibleMessage($viewer, $messageUuid);
        $inviteId = (int) (MessageAttachments::decode($message)['invite'] ?? 0);
        if (($message['kind'] ?? 'text') !== 'invite' || $inviteId < 1 || (int) $message['author_id'] === $viewer) {
            throw new InvalidArgumentException('Tahle zpráva není pozvánka pro tebe.');
        }

        return [$message, $inviteId];
    }

    /**
     * Fotka nebo video zprávy (s $thumb náhled videa) pro účastníka konverzace: [cesta, MIME], nebo null.
     *
     * @return array{0: string, 1: string}|null
     */
    public function mediaFile(int $viewer, string $messageUuid, bool $thumb): ?array
    {
        return $this->attachments()->file($this->visibleMessage($viewer, $messageUuid), $thumb);
    }

    /**
     * Nesmazaná zpráva z konverzace, které se účastním (a kterou jsem si neskryl); jinak „nenalezeno“.
     *
     * @return array<string, mixed>
     */
    private function visibleMessage(int $viewer, string $messageUuid): array
    {
        $message = $this->repo->messageByUuid($messageUuid) ?? throw new SocialNotFound('Zpráva neexistuje.');
        $conversation = $this->repo->conversationById((int) $message['conversation_id']) ?? throw new SocialNotFound('Zpráva neexistuje.');
        $this->participant($viewer, (string) $conversation['uuid']);
        $mine = $this->repo->messageFor((int) $message['id'], $viewer);
        if ($mine === null || $mine['deleted_at'] !== null || ($mine['hidden_at'] ?? null) !== null
            || $mine['moderation_state'] !== 'APPROVED') {
            throw new SocialNotFound('Zpráva neexistuje.');
        }

        return $mine;
    }

    /** @return array<string, mixed> */
    private function freshPayload(int $viewer, int $messageId): array
    {
        $fresh = $this->repo->messageFor($messageId, $viewer) ?? throw new SocialNotFound('Zpráva neexistuje.');
        $conversation = $this->repo->conversationById((int) $fresh['conversation_id']);
        $other = $conversation === null ? 0 : self::otherId($viewer, $conversation);

        return $this->messagePayloads($viewer, [$fresh], self::displayName($this->people->users([$other])[$other] ?? []))[0];
    }

    /** Smaže zprávu jen mně (i cizí); druhý ji vidí dál a nic nepozná. */
    public function hideMessage(int $viewer, string $messageUuid): void
    {
        $message = $this->repo->messageByUuid($messageUuid) ?? throw new SocialNotFound('Zpráva neexistuje.');
        $conversation = $this->repo->conversationById((int) $message['conversation_id']) ?? throw new SocialNotFound('Konverzace neexistuje.');
        $this->participant($viewer, (string) $conversation['uuid']);
        $this->repo->hideMessageFor($viewer, (int) $message['id']);
    }

    /**
     * Vlastní zpráva v konverzaci, kde jsem účastník (jinak „nenalezeno“ / 422).
     *
     * @return array<string, mixed>
     */
    private function ownMessage(int $viewer, string $messageUuid, string $notMine): array
    {
        $message = $this->repo->messageByUuid($messageUuid) ?? throw new SocialNotFound('Zpráva neexistuje.');
        $conversation = $this->repo->conversationById((int) $message['conversation_id']) ?? throw new SocialNotFound('Konverzace neexistuje.');
        $this->participant($viewer, (string) $conversation['uuid']);
        if ((int) $message['author_id'] !== $viewer) {
            throw new InvalidArgumentException($notMine);
        }

        return $message;
    }

    /** @param array<string, mixed> $message */
    private static function assertEditable(array $message): void
    {
        if ($message['deleted_at'] !== null) {
            throw new InvalidArgumentException('Smazanou zprávu nejde upravit.');
        }
        if (($message['kind'] ?? 'text') !== 'text') {
            throw new InvalidArgumentException('Upravit jde jen textovou zprávu.');
        }
        if ((int) strtotime((string) $message['created_at'] . ' UTC') + self::EDIT_WINDOW < time()) {
            throw new InvalidArgumentException('Zprávu už nejde upravit.');
        }
    }

    /** Značka „změněno od“ pro klienta: čas serveru v ms minus překryv. Klient ji jen vrací. */
    private static function changedToken(): string
    {
        return 't' . ((int) floor(microtime(true) * 1000) - self::CHANGED_OVERLAP_MS);
    }

    /**
     * Značka pro další kolo: u plné stránky změn (nebo když jich zbývá víc, `$more`) pozice posledního řádku
     * (`t<ms>.<id>`, pokračuje se za ní), jinak `$fallback` (čas serveru minus překryv).
     *
     * @param list<array<string, mixed>> $changed řádky seřazené podle (changed_at, id)
     */
    public static function nextChangedToken(array $changed, int $page, string $fallback, bool $more = false): string
    {
        if ($changed === [] || (count($changed) < $page && !$more)) {
            return $fallback;
        }
        $last = $changed[count($changed) - 1];

        return 't' . self::millis((string) ($last['changed_at'] ?? $last['updated_at'])) . '.' . (int) $last['id'];
    }

    /**
     * Značka na pozici: `t<ms>` = `updated_at >= čas`, `t<ms>.<id>` = za (čas, id). Neplatná = null (žádné změny).
     *
     * @return array{at: string, id: ?int}|null
     */
    public static function parseChangedToken(?string $token): ?array
    {
        if ($token === null || preg_match('/^t(\d{1,15})(?:\.(\d{1,20}))?$/', $token, $m) !== 1) {
            return null;
        }
        $ms = (int) $m[1];

        return [
            'at' => gmdate('Y-m-d H:i:s', intdiv($ms, 1000)) . sprintf('.%03d', $ms % 1000),
            'id' => isset($m[2]) && $m[2] !== '' ? (int) $m[2] : null,
        ];
    }

    /** DATETIME(3) z DB (UTC) na unixové ms. */
    private static function millis(string $dateTime): int
    {
        $frac = str_contains($dateTime, '.') ? substr(explode('.', $dateTime, 2)[1] . '000', 0, 3) : '000';

        return (int) strtotime(substr($dateTime, 0, 19) . ' UTC') * 1000 + (int) $frac;
    }

    /** @param array<string, mixed> $row */
    private static function version(array $row): ?string
    {
        $times = array_filter([$row['updated_at'] ?? null, $row['hidden_at'] ?? null], static fn ($t): bool => $t !== null);
        if ($times === []) {
            return null;
        }

        return self::isoMillis((string) max(array_map(static fn ($t): string => substr((string) $t . '.000', 0, 23), $times)));
    }

    /** DATETIME(3) z DB (UTC) jako ISO 8601 s ms a Z (pevný formát, klient ho porovnává jako text). */
    private static function isoMillis(string $dateTime): string
    {
        $ms = self::millis($dateTime);

        return gmdate('Y-m-d\TH:i:s', intdiv($ms, 1000)) . sprintf('.%03dZ', $ms % 1000);
    }

    /** @param array<string, mixed> $user záznam z SocialPeople::users() */
    private static function displayName(array $user): ?string
    {
        $name = trim((string) ($user['first'] ?? '') . ' ' . (string) ($user['last'] ?? ''));
        if ($name === '') {
            $name = (string) ($user['username'] ?? '');
        }

        return $name === '' ? null : $name;
    }

    /** Konverzace pro klienta (po změně skupiny). @return array<string, mixed> */
    public function conversation(int $viewer, string $conversationUuid): array
    {
        [$row] = $this->participant($viewer, $conversationUuid);

        return $this->conversationPayload($viewer, $row);
    }

    /** Označí konverzaci jako přečtenou po poslední zprávu. */
    public function markRead(int $viewer, string $conversationUuid): void
    {
        [$row] = $this->participant($viewer, $conversationUuid);
        if ($row['last_message_id'] !== null) {
            $this->repo->markRead((int) $row['id'], $viewer, (int) $row['last_message_id']);
        }
    }

    /** Jak dlouho po posledním dotazu na zprávy je hráč „v chatu“ (aplikace se ptá zhruba každé 2 s). */
    public const PRESENCE_SECONDS = 8;
    /** Jak dlouho po posledním „píšu“ hráč píše (aplikace ho při psaní obnovuje každé 3 s). */
    public const TYPING_SECONDS = 6;

    /**
     * Hráč v chatu píše (`typing`), přestal psát, nebo chat zavřel (`leave`).
     * Jen značka pro druhého hráče; nic se neukládá do historie.
     */
    public function presence(int $viewer, string $conversationUuid, bool $typing, bool $leave): void
    {
        [$row] = $this->participant($viewer, $conversationUuid);
        if ($leave) {
            $this->repo->leavePresence((int) $row['id'], $viewer);

            return;
        }
        $this->repo->touchPresence((int) $row['id'], $viewer, self::nowMs(), $typing);
    }

    /**
     * Je druhý hráč teď v chatu a píše? Stejná pravidla jako „Aktivní před…“: jen přijatá konverzace
     * a jen když mají oba zapnuté ukazování aktivity (blokaci vyloučí už participant()).
     *
     * @param array<string, mixed> $row řádek social_conversations
     * @return array{inChat: bool, typing: bool}
     */
    private function presenceOf(int $viewer, array $row): array
    {
        $none = ['inChat' => false, 'typing' => false];
        if ($row['state'] !== 'active') {
            return $none;
        }
        if (self::isGroup($row)) {
            return $this->groupPresence($viewer, $row);
        }
        $other = self::otherId($viewer, $row);
        if ($this->repo->activityHidden([$viewer, $other]) !== []) {
            return $none;
        }
        $member = $this->repo->member((int) $row['id'], $other);
        $now = microtime(true);
        $seen = self::seconds($member['chat_seen_at'] ?? null);
        $inChat = $seen !== null && $now - $seen <= self::PRESENCE_SECONDS;
        $typed = self::seconds($member['typing_at'] ?? null);

        return [
            'inChat' => $inChat,
            'typing' => $inChat && $typed !== null && $now - $typed <= self::TYPING_SECONDS,
        ];
    }

    /**
     * Ve skupině: kdo z ostatních členů teď píše (jména, bez ukazování aktivity u toho, kdo ji má vypnutou).
     *
     * @param array<string, mixed> $row
     * @return array{inChat: bool, typing: bool, typingNames: list<string>}
     */
    private function groupPresence(int $viewer, array $row): array
    {
        $members = array_values(array_filter($this->repo->groupMembers((int) $row['id']), static fn (array $m): bool => (int) $m['user_id'] !== $viewer));
        $hidden = $this->repo->activityHidden([$viewer, ...array_map(static fn (array $m): int => (int) $m['user_id'], $members)]);
        $none = ['inChat' => false, 'typing' => false, 'typingNames' => []];
        if (isset($hidden[$viewer])) {
            return $none;
        }
        $now = microtime(true);
        $typing = [];
        $inChat = false;
        foreach ($members as $member) {
            $id = (int) $member['user_id'];
            if (isset($hidden[$id])) {
                continue;
            }
            $seen = self::seconds($member['chat_seen_at'] ?? null);
            if ($seen === null || $now - $seen > self::PRESENCE_SECONDS) {
                continue;
            }
            $inChat = true;
            $typed = self::seconds($member['typing_at'] ?? null);
            if ($typed !== null && $now - $typed <= self::TYPING_SECONDS) {
                $typing[] = $id;
            }
        }
        $users = $this->people->users($typing);
        $names = array_values(array_filter(array_map(static fn (int $id): string => (string) ($users[$id]['first'] ?? '') ?: (string) ($users[$id]['username'] ?? ''), $typing)));

        return ['inChat' => $inChat, 'typing' => $names !== [], 'typingNames' => $names];
    }

    /** Teď v UTC s milisekundami (pro DATETIME(3)). */
    private static function nowMs(): string
    {
        $now = microtime(true);

        return gmdate('Y-m-d H:i:s', (int) $now) . sprintf('.%03d', (int) (($now - floor($now)) * 1000));
    }

    /** DATETIME (UTC) z DB jako unixový čas se zlomky sekundy, nebo null. */
    private static function seconds(mixed $value): ?float
    {
        if (!is_string($value) || $value === '') {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s.v', $value, new \DateTimeZone('UTC'))
            ?: \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $value, new \DateTimeZone('UTC'));

        return $date === false ? null : (float) $date->format('U.u');
    }

    /**
     * Conversation Hub: šipkařské centrum konverzace – Head to Head, aktivní a naplánované výzvy, poslední Dart Battles.
     *
     * @return array<string, mixed>
     */
    public function hub(int $viewer, string $conversationUuid): array
    {
        [$row] = $this->participant($viewer, $conversationUuid);
        if (self::isGroup($row)) {
            return $this->groupHub($viewer, $row);
        }
        $other = self::otherId($viewer, $row);
        $cards = $this->cards();
        $battles = $cards->battles();
        $repo = new Battles\BattleRepository(social_db());
        $open = array_map(fn (array $b): array => $battles->refresh($b), $repo->inConversation((int) $row['id'], Battles\BattleRepository::OPEN, 20));
        $done = $repo->inConversation((int) $row['id'], ['completed'], 10);
        $context = $cards->context($viewer);
        $context->wantUser($viewer);
        $context->wantUser($other);
        $context->load();
        $present = static fn (array $b): array => Battles\BattleView::present($b, $viewer, $context->user(...));
        $active = [];
        $scheduled = [];
        foreach ($open as $battle) {
            $view = $present($battle);
            if ($view['status'] === 'expired') {
                continue;
            }
            if ($view['status'] === 'scheduled') {
                $scheduled[] = $view;
            } else {
                $active[] = $view;
            }
        }

        $duels = $cards->duels();
        $duelRows = array_map(fn (array $d): array => $duels->settle($d), $duels->repo()->inConversation((int) $row['id'], ['open', 'completed'], 12));
        $duelAttempts = $duels->repo()->attemptsFor(array_map(static fn (array $d): int => (int) $d['id'], $duelRows));
        $activeDuels = [];
        $recentDuels = [];
        foreach ($duelRows as $duel) {
            $view = Duels\DuelView::present($duel, $duelAttempts[(int) $duel['id']] ?? [], $viewer, $context->user(...));
            if ($view['status'] === 'open') {
                $activeDuels[] = $view;
            } elseif ($view['status'] === 'completed' && count($recentDuels) < 5) {
                $recentDuels[] = $view;
            }
        }

        return [
            'me' => $context->user($viewer),
            'other' => $context->user($other),
            'friends' => in_array($other, $this->people->friendIds($viewer), true),
            'activeDuels' => $activeDuels,
            'recentDuels' => $recentDuels,
            'streak' => $cards->streaks()->details((int) $row['id']),
            'streakNotifications' => (bool) (($this->repo->member((int) $row['id'], $viewer) ?? [])['streak_notifications'] ?? true),
            'headToHead' => (new HeadToHead(db()))->between($viewer, $other),
            'activeBattles' => $active,
            'scheduledBattles' => $scheduled,
            'recentBattles' => array_map($present, $done),
        ];
    }

    /**
     * League Hub skupiny: skupina a její členové, aktuální liga (tabulka, zápasy, statistiky) a minulé sezóny.
     *
     * @param array<string, mixed> $row řádek social_conversations (skupina)
     * @return array<string, mixed>
     */
    private function groupHub(int $viewer, array $row): array
    {
        $group = $this->groups()->present($viewer, $row);

        return [
            'type' => 'group',
            'group' => $group,
        ] + $this->leagues()->hub($viewer, $row, (string) ($group['role'] ?? 'member'));
    }

    /** Další stránka historie Head to Head. @return array<string, mixed> */
    public function headToHead(int $viewer, string $conversationUuid, int $offset): array
    {
        [$row] = $this->participant($viewer, $conversationUuid);
        if (self::isGroup($row)) {
            throw new InvalidArgumentException('Head to Head je jen v konverzaci dvou hráčů.');
        }

        return (new HeadToHead(db()))->between($viewer, self::otherId($viewer, $row), max(0, $offset));
    }

    /** Výzva pro klienta. @param array<string, mixed> $battle @return array<string, mixed> */
    public function battlePayload(int $viewer, array $battle): array
    {
        $context = $this->cards()->context($viewer);

        return Battles\BattleView::present($battle, $viewer, $context->user(...));
    }

    /** Aktuální podoba zprávy s kartou výzvy (pro odpověď na akci). @param array<string, mixed> $battle @return array<string, mixed>|null */
    public function battleMessage(int $viewer, array $battle): ?array
    {
        return $battle['message_id'] === null ? null : $this->freshPayload($viewer, (int) $battle['message_id']);
    }

    /** Duel pro klienta z pohledu hráče. @param array<string, mixed> $duel @return array<string, mixed> */
    public function duelPayload(int $viewer, array $duel): array
    {
        $context = $this->cards()->context($viewer);
        $attempts = $this->cards()->duels()->repo()->attemptsFor([(int) $duel['id']])[(int) $duel['id']] ?? [];

        return Duels\DuelView::present($duel, $attempts, $viewer, $context->user(...));
    }

    /**
     * Duel s mým pokusem pro obrazovku hry: zapsané náhozy a stav spočítaný serverem (další cíl, skóre).
     *
     * @param array<string, mixed> $duel
     * @return array<string, mixed>
     */
    public function duelPlay(int $viewer, array $duel): array
    {
        $attempt = $this->cards()->duels()->repo()->attempt((int) $duel['id'], $viewer);
        $visits = $attempt === null ? [] : (json_decode((string) $attempt['visits'], true) ?: []);
        $state = Duels\DuelChallenges::state((string) $duel['challenge'], (int) $duel['seed'], $visits);

        return [
            'duel' => $this->duelPayload($viewer, $duel),
            'attempt' => $attempt === null ? null : [
                'visits' => $visits,
                'state' => $state,
                'finished' => $attempt['status'] === 'finished',
            ],
        ];
    }

    /** Aktuální podoba zprávy s kartou duelu. @param array<string, mixed> $duel @return array<string, mixed>|null */
    public function duelMessage(int $viewer, array $duel): ?array
    {
        return $duel['message_id'] === null ? null : $this->freshPayload($viewer, (int) $duel['message_id']);
    }

    /**
     * Reakce na zprávu (null = odebrat). Reagovat jde v konverzaci, kde jsem účastník, na nesmazanou zprávu.
     *
     * @return array<string, mixed> aktuální podoba zprávy
     */
    public function react(int $viewer, string $messageUuid, ?string $reaction): array
    {
        $message = $this->repo->messageByUuid(trim($messageUuid)) ?? throw new SocialNotFound('Zpráva neexistuje.');
        $conversation = $this->repo->conversationById((int) $message['conversation_id']) ?? throw new SocialNotFound('Konverzace neexistuje.');
        $this->participant($viewer, (string) $conversation['uuid']);
        if ($conversation['state'] !== 'active') {
            throw new InvalidArgumentException('Reagovat jde až po přijetí žádosti.');
        }
        if ($message['deleted_at'] !== null) {
            throw new InvalidArgumentException('Na smazanou zprávu reagovat nejde.');
        }
        if ($reaction !== null && !MessageReactions::valid($reaction)) {
            throw new InvalidArgumentException('Tuhle reakci neznáme.');
        }
        $this->shield()->rates()->hit($viewer, 'message_reaction', 120, 60);
        $changed = (new MessageReactions(social_db()))->set((int) $message['id'], $viewer, $reaction);
        if ($changed) {
            $this->repo->touchMessage((int) $message['id']);
            $author = (int) $message['author_id'];
            if ($reaction !== null && $author !== $viewer && $author !== self::SYSTEM_AUTHOR) {
                SocialPush::make()->reaction($viewer, $author, (string) $conversation['uuid'], (string) $message['uuid'],
                    'reaguje ' . MessageReactions::label($reaction) . ' na tvou zprávu.');
            }
        }

        return $this->freshPayload($viewer, (int) $message['id']);
    }

    /** Upozornění na milníky společné série v konverzaci (zapnout / vypnout). */
    public function setStreakNotifications(int $viewer, string $conversationUuid, bool $on): void
    {
        [$row] = $this->participant($viewer, $conversationUuid);
        $this->repo->updateMember((int) $row['id'], $viewer, ['streak_notifications' => $on ? 1 : 0]);
    }

    /** Příjemce přijme žádost: konverzace se přesune do konverzací a oba si můžou psát. */
    public function accept(int $viewer, string $conversationUuid): void
    {
        [$row] = $this->participant($viewer, $conversationUuid);
        $this->repo->transaction(function () use ($viewer, $row): void {
            $locked = $this->repo->lockedConversation((int) $row['id']) ?? throw new SocialNotFound('Konverzace neexistuje.');
            if ($locked['state'] === 'active') {
                return;
            }
            if ((int) $locked['requested_by'] === $viewer) {
                throw new InvalidArgumentException('Vlastní žádost přijmout nejde.');
            }
            $this->repo->activate((int) $locked['id'], gmdate('Y-m-d H:i:s'));
            // Přijetí skryté (smazané) žádosti ji vrátí i s původní zprávou.
            $this->repo->updateMember((int) $locked['id'], $viewer, ['hidden' => 0, 'declined_at' => null, 'cleared_at' => null, 'cleared_message_id' => null]);
        });
    }

    /**
     * Příjemce žádost smaže: zmizí mu a pisatel to nepozná (po 30 dnech smí poslat novou).
     * Stará zpráva zůstane příjemci skrytá.
     */
    public function decline(int $viewer, string $conversationUuid): void
    {
        [$row] = $this->participant($viewer, $conversationUuid);
        $this->repo->transaction(function () use ($viewer, $row): void {
            $locked = $this->repo->lockedConversation((int) $row['id']) ?? throw new SocialNotFound('Konverzace neexistuje.');
            if ($locked['state'] !== 'request' || (int) $locked['requested_by'] === $viewer) {
                throw new InvalidArgumentException('Tohle není žádost k smazání.');
            }
            $this->clear($locked, $viewer, ['declined_at' => gmdate('Y-m-d H:i:s')]);
        });
    }

    /** Smaže konverzaci jen mně: nová zpráva ji vrátí, starší historie zůstane skrytá. */
    public function hide(int $viewer, string $conversationUuid): void
    {
        [$row] = $this->participant($viewer, $conversationUuid);
        $this->repo->transaction(function () use ($viewer, $row): void {
            $locked = $this->repo->lockedConversation((int) $row['id']) ?? throw new SocialNotFound('Konverzace neexistuje.');
            // Smazání příchozí žádosti je totéž co „Smazat“ u žádosti: pisatel pak po 30 dnech smí znovu.
            $incoming = $locked['state'] === 'request' && (int) $locked['requested_by'] !== $viewer;
            $this->clear($locked, $viewer, $incoming ? ['declined_at' => gmdate('Y-m-d H:i:s')] : []);
        });
    }

    public function setMuted(int $viewer, string $conversationUuid, bool $muted): void
    {
        [$row] = $this->participant($viewer, $conversationUuid);
        $this->repo->updateMember((int) $row['id'], $viewer, ['muted' => $muted ? 1 : 0]);
    }

    /** Smaže vlastní zprávu pro oba (zůstane „Zpráva byla smazána“), bez časového limitu. */
    public function deleteMessage(int $viewer, string $messageUuid): void
    {
        $message = $this->ownMessage($viewer, $messageUuid, 'Smazat jde jen vlastní zprávu.');
        // Vždy zápis, i když zprávu už skryla moderace: smazání autorem musí přežít pozdější schválení.
        if ($message['deleted_at'] === null || $message['moderation_state'] !== 'APPROVED') {
            $this->repo->softDeleteMessage((int) $message['id'], gmdate('Y-m-d H:i:s'));
        }
    }

    /**
     * Konverzace a můj řádek účastníka; neúčastník, neexistující konverzace i blokace (oběma směry) jsou „nenalezeno“.
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function participant(int $viewer, string $conversationUuid): array
    {
        $row = $this->repo->conversationByUuid($conversationUuid);
        $member = $row === null ? null : $this->repo->member((int) $row['id'], $viewer);
        if ($row === null || $member === null) {
            throw new SocialNotFound('Konverzace neexistuje.');
        }
        if (self::isGroup($row)) {
            // Ve skupině rozhoduje jen členství: kdo odešel nebo byl odebrán, už ji nevidí.
            if ($member['left_at'] !== null) {
                throw new SocialNotFound('Konverzace neexistuje.');
            }

            return [$row, $member];
        }
        $otherId = (int) $row['user_low'] === $viewer ? (int) $row['user_high'] : (int) $row['user_low'];
        if ($this->people->blockedEitherWay($viewer, $otherId)) {
            throw new SocialNotFound('Konverzace neexistuje.');
        }

        return [$row, $member];
    }

    /**
     * Skryje konverzaci hráči včetně dosavadní historie.
     *
     * @param array<string, mixed> $conversation řádek načtený pod zámkem
     * @param array<string, mixed> $extra další sloupce účastníka
     */
    private function clear(array $conversation, int $viewer, array $extra = []): void
    {
        $this->repo->updateMember((int) $conversation['id'], $viewer, $extra + [
            'hidden' => 1,
            'cleared_at' => gmdate('Y-m-d H:i:s'),
            'cleared_message_id' => $conversation['last_message_id'],
        ]);
    }

    /** Otevřená žádost se po vzniku přátelství nebo sledování příjemcem přesune do konverzací. */
    private function promoteRequests(int $viewer): void
    {
        foreach ($this->repo->openRequestsFor($viewer) as $row) {
            $from = (int) $row['requested_by'];
            $to = (int) $row['user_low'] === $from ? (int) $row['user_high'] : (int) $row['user_low'];
            if (in_array($to, $this->people->friendIds($from), true) || $this->repo->follows($to, $from)) {
                $this->repo->activate((int) $row['id'], gmdate('Y-m-d H:i:s'));
            }
        }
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

        $reason = $verdict['reason'];
        // Zablokovaný se nemá dozvědět, že ho druhý zablokoval: vidí jen „nedostupný“.
        if ($reason === 'blocked' && !$this->people->hasBlocked($viewer, $otherId)) {
            $reason = 'unavailable';
        }

        return [
            'conversation' => $row !== null && $row['last_message_id'] !== null ? $this->conversationPayload($viewer, $row) : null,
            'canMessage' => $verdict['can'],
            'reason' => $reason,
        ];
    }

    /**
     * @param array<string, mixed> $message řádek social_messages
     * @return array{conversation: array<string, mixed>, message: array<string, mixed>}
     */
    private function result(int $viewer, array $message): array
    {
        $conversation = $this->repo->conversationById((int) $message['conversation_id']) ?? throw new SocialNotFound('Konverzace neexistuje.');

        $payload = $this->conversationPayload($viewer, $conversation);

        return ['conversation' => $payload, 'message' => $this->messagePayloads($viewer, [$message], self::displayName($payload['other']))[0]];
    }

    /**
     * Kdy byl druhý hráč naposledy aktivní, pro každou konverzaci (jedním dotazem na stránku).
     * Jen přijaté konverzace, jen když to mají zapnuté oba a nejsou v blokaci.
     *
     * @param list<array<string, mixed>> $rows řádky social_conversations
     * @return array<int, array{at: string, now: bool}> id konverzace => kdy (ISO 8601 UTC) a zda je aktivní teď
     */
    private function lastActive(int $viewer, array $rows): array
    {
        $others = [];
        foreach ($rows as $row) {
            if ($row['state'] === 'active') {
                $others[(int) $row['id']] = self::otherId($viewer, $row);
            }
        }
        if ($others === []) {
            return [];
        }
        $hidden = $this->repo->activityHidden([$viewer, ...array_values($others)]);
        if (isset($hidden[$viewer])) {
            return [];
        }
        $blocked = array_flip($this->people->blockedIds($viewer));
        $others = array_filter($others, static fn (int $id): bool => !isset($hidden[$id]) && !isset($blocked[$id]));
        $reported = $this->repo->activity(array_values($others));
        // Hráči se starší aplikací (bez hlášení): poslední použití tokenu.
        $tokens = $this->people->lastActive(array_values(array_diff($others, array_keys($reported))));
        $now = time();
        $out = [];
        foreach ($others as $conversationId => $otherId) {
            if (isset($reported[$otherId])) {
                $at = (int) strtotime($reported[$otherId]['seen_at'] . ' UTC');
                // V popředí jen dokud chodí hlášení; zabitá aplikace se nerozloučí.
                $activeNow = $reported[$otherId]['foreground'] && $now - $at <= self::FOREGROUND_GRACE;
                $out[$conversationId] = ['at' => gmdate('Y-m-d\TH:i:s\Z', $activeNow ? $now : $at), 'now' => $activeNow];
            } elseif (isset($tokens[$otherId])) {
                $at = (int) strtotime($tokens[$otherId] . ' UTC');
                $out[$conversationId] = ['at' => gmdate('Y-m-d\TH:i:s\Z', $at), 'now' => $now - $at < self::TOKEN_NOW_WINDOW];
            }
        }

        return $out;
    }

    /** Jak dlouho po posledním hlášení „v popředí“ je hráč aktivní teď (aplikace hlásí každou minutu). */
    public const FOREGROUND_GRACE = 150;
    /** Bez hlášení (starší aplikace): „teď“ = token použitý v posledních 6 min (zapisuje se po 5 min). */
    public const TOKEN_NOW_WINDOW = 360;

    /** Aplikace je v popředí (při otevření a každou minutu), nebo odešla do pozadí. */
    public function reportActivity(int $viewer, bool $foreground): void
    {
        $this->repo->saveActivity($viewer, $foreground, gmdate('Y-m-d H:i:s'));
    }

    /** @param array<string, mixed> $row řádek social_conversations */
    private static function otherId(int $viewer, array $row): int
    {
        return (int) $row['user_low'] === $viewer ? (int) $row['user_high'] : (int) $row['user_low'];
    }

    /**
     * @param array<string, mixed> $row řádek social_conversations
     * @param array<int, array{at: string, now: bool}>|null $activity předpočítané lastActive() pro stránku; null = spočítat pro tento řádek
     * @return array<string, mixed>
     */
    private function conversationPayload(int $viewer, array $row, ?array $activity = null): array
    {
        if (self::isGroup($row)) {
            return $this->groupPayload($viewer, $row);
        }
        $activity ??= $this->lastActive($viewer, [$row]);
        $otherId = self::otherId($viewer, $row);
        $id = (int) $row['id'];
        $mine = $this->repo->member($id, $viewer) ?? [];
        $theirs = $this->repo->member($id, $otherId) ?? [];
        $lastId = $row['last_message_id'] === null ? null : (int) $row['last_message_id'];
        // Poslední zprávu smazanou jen pro mě ukáže seznam jako „Smazal jsi jen pro sebe“ (`hiddenForMe`).
        $last = $lastId === null ? null : $this->repo->messageFor($lastId, $viewer);
        $outgoing = $row['state'] === 'request' && (int) $row['requested_by'] === $viewer;
        $author = $this->people->users([$otherId])[$otherId] ?? ['publicId' => '', 'username' => '', 'first' => '', 'last' => '', 'photo' => null];

        return [
            'id' => (string) $row['uuid'],
            'other' => $author,
            'state' => (string) $row['state'],
            // Příchozí žádost je v Žádostech, vlastní čekající žádost zůstává v konverzacích.
            'box' => $row['state'] === 'request' && !$outgoing ? 'requests' : 'inbox',
            'outgoingRequest' => $outgoing,
            'last' => $last === null ? null : $this->messagePayloads($viewer, [$last], self::displayName($author))[0],
            'unread' => $last !== null && (int) $last['author_id'] !== $viewer && $last['deleted_at'] === null && (int) ($mine['last_read_message_id'] ?? 0) < (int) $last['id'],
            'muted' => (bool) ($mine['muted'] ?? false),
            // Dart Streak dvojice (hlavička chatu) a jestli o ní chci push.
            'streak' => $this->cards()->streaks()->summary($id),
            'streakNotifications' => (bool) ($mine['streak_notifications'] ?? true),
            // Dokud žádost nikdo nepřijal, pisatel neví, jestli ji druhý četl.
            'otherLastReadCursor' => $outgoing || ($theirs['last_read_message_id'] ?? null) === null ? null : (int) $theirs['last_read_message_id'],
            'updatedAt' => self::iso((string) ($row['last_message_at'] ?? $row['created_at'])),
            // Kdy byl druhý naposledy v aplikaci (ISO 8601 UTC), nebo null: žádost, vypnuté u kohokoli z nich, neznámé.
            'lastActiveAt' => $activity[$id]['at'] ?? null,
            // Aplikace je teď otevřená. Jinak `lastActiveAt` = kdy odešla do pozadí.
            'activeNow' => $activity[$id]['now'] ?? false,
        ];
    }

    /**
     * Skupinová konverzace pro klienta. `other` je kvůli tvaru odpovědi první další člen (klient u skupiny
     * čte `group`). Přečtení: `otherLastReadCursor` = nejnižší přečtení ostatních (zpráva viděná všemi).
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function groupPayload(int $viewer, array $row): array
    {
        $id = (int) $row['id'];
        $members = $this->repo->groupMembers($id);
        $mine = $this->repo->member($id, $viewer) ?? [];
        $others = array_values(array_filter($members, static fn (array $m): bool => (int) $m['user_id'] !== $viewer));
        $firstOther = $others === [] ? null : (int) $others[0]['user_id'];
        $users = $this->people->users($firstOther === null ? [] : [$firstOther]);
        $lastId = $row['last_message_id'] === null ? null : (int) $row['last_message_id'];
        $last = $lastId === null ? null : $this->repo->messageFor($lastId, $viewer);
        $reads = array_map(static fn (array $m): int => (int) ($m['last_read_message_id'] ?? 0), $others);

        return [
            'id' => (string) $row['uuid'],
            'type' => 'group',
            'other' => $users[$firstOther] ?? ['publicId' => '', 'username' => '', 'first' => (string) $row['title'], 'last' => '', 'photo' => null],
            'group' => $this->groups()->present($viewer, $row),
            'state' => 'active',
            'box' => 'inbox',
            'outgoingRequest' => false,
            'last' => $last === null ? null : $this->messagePayloads($viewer, [$last], null)[0],
            'unread' => $last !== null && (int) $last['author_id'] !== $viewer && $last['deleted_at'] === null && (int) ($mine['last_read_message_id'] ?? 0) < (int) $last['id'],
            'muted' => (bool) ($mine['muted'] ?? false),
            'streak' => null,
            'streakNotifications' => (bool) ($mine['streak_notifications'] ?? true),
            'otherLastReadCursor' => $reads === [] || min($reads) === 0 ? null : min($reads),
            'updatedAt' => self::iso((string) ($row['last_message_at'] ?? $row['created_at'])),
            'lastActiveAt' => null,
            'activeNow' => false,
        ];
    }

    /** @param array<string, mixed> $row řádek social_conversations */
    private static function isGroup(array $row): bool
    {
        return ($row['type'] ?? 'pair') === 'group';
    }

    /**
     * Zprávy pro klienta; citované zprávy se načtou jedním dotazem.
     *
     * @param list<array<string, mixed>> $rows řádky social_messages
     * @param ?string $otherName jméno druhého účastníka (autor citace, když není moje)
     * @return list<array<string, mixed>>
     */
    private function messagePayloads(int $viewer, array $rows, ?string $otherName): array
    {
        $replyIds = [];
        foreach ($rows as $row) {
            if (($row['reply_to_id'] ?? null) !== null && $row['deleted_at'] === null && ($row['hidden_at'] ?? null) === null) {
                $replyIds[] = (int) $row['reply_to_id'];
            }
        }
        $quoted = $this->repo->messagesByIds($replyIds);
        $invites = $this->attachments()->inviteStates(MessageAttachments::inviteIds($rows));
        $smart = $this->presentCards($viewer, $rows);
        $reactions = (new MessageReactions(social_db()))->forMessages(array_map(static fn (array $r): int => (int) $r['id'], $rows), $viewer);
        // Ve skupině nese každá cizí zpráva autora (jméno, fotka) a citace jméno autora citované zprávy.
        $types = $this->repo->conversationTypes(array_map(static fn (array $r): int => (int) $r['conversation_id'], $rows));
        $authorIds = [];
        foreach ($rows as $row) {
            if (($types[(int) $row['conversation_id']] ?? 'pair') === 'group') {
                $authorIds[] = (int) $row['author_id'];
                if (($row['reply_to_id'] ?? null) !== null && isset($quoted[(int) $row['reply_to_id']])) {
                    $authorIds[] = (int) $quoted[(int) $row['reply_to_id']]['author_id'];
                }
            }
        }
        $authors = $this->people->users(array_values(array_filter(array_unique($authorIds), static fn (int $id): bool => $id > 0 && $id !== $viewer)));

        return array_map(static function (array $row) use ($viewer, $quoted, $otherName, $invites, $smart, $reactions, $types, $authors): array {
            $q = ($row['reply_to_id'] ?? null) === null || $row['deleted_at'] !== null || ($row['hidden_at'] ?? null) !== null
                ? null : ($quoted[(int) $row['reply_to_id']] ?? null);
            $group = ($types[(int) $row['conversation_id']] ?? 'pair') === 'group';
            $name = $otherName;
            if ($group && $q !== null) {
                $name = self::displayName($authors[(int) $q['author_id']] ?? []);
            }
            $payload = self::messagePayload($viewer, $row, $q, $name, $invites, $smart, $reactions[(int) $row['id']] ?? []);
            if ($group) {
                $payload['author'] = (int) $row['author_id'] === $viewer || (int) $row['author_id'] === self::SYSTEM_AUTHOR
                    ? null : ($authors[(int) $row['author_id']] ?? null);
            }

            return $payload;
        }, $rows);
    }

    /**
     * Přílohy Smart Message Cards pro stránku zpráv (výzvy a hráči se načtou najednou).
     *
     * @param list<array<string, mixed>> $rows
     * @return array<int, array<string, mixed>|null> id zprávy => příloha
     */
    private function presentCards(int $viewer, array $rows): array
    {
        $cards = null;
        $pending = [];
        foreach ($rows as $row) {
            if ($row['deleted_at'] !== null || ($row['hidden_at'] ?? null) !== null) {
                continue;
            }
            $kind = (string) ($row['kind'] ?? 'text');
            if (!isset(MessageCards::TEXTS[$kind])) {
                continue;
            }
            $cards ??= $this->cards();
            $card = $cards->get($kind);
            $data = MessageAttachments::decode($row);
            if ($card === null || $data === null) {
                continue;
            }
            $pending[] = [$row, $card, $data];
        }
        if ($pending === []) {
            return [];
        }
        $context = $cards->context($viewer);
        foreach ($pending as [$row, $card, $data]) {
            $card->prefetch($data, $context);
        }
        $context->load();
        $out = [];
        foreach ($pending as [$row, $card, $data]) {
            $out[(int) $row['id']] = $card->present($row, $data, $context);
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $row řádek social_messages
     * @param array<string, mixed>|null $quoted citovaná zpráva
     * @return array<string, mixed>
     */
    /** @param array<int, array<string, mixed>> $invites stavy pozvánek (MessageInvites::states) */
    /** @param list<array{key: string, count: int, mine: bool}> $reactions */
    private static function messagePayload(int $viewer, array $row, ?array $quoted = null, ?string $otherName = null, array $invites = [], array $smart = [], array $reactions = []): array
    {
        // Smazaná jen pro mě: zástupná bublina bez textu, citace i štítku. `deleted` je true kvůli starším
        // aplikacím (ukážou „Zpráva byla smazána“ místo prázdné bubliny), nová aplikace čte `hiddenForMe`.
        $hidden = ($row['hidden_at'] ?? null) !== null;
        $deleted = $row['deleted_at'] !== null || $hidden;
        $reply = null;
        if ($quoted !== null) {
            $quotedDeleted = $quoted['deleted_at'] !== null;
            $quotedMine = (int) $quoted['author_id'] === $viewer;
            $reply = [
                'id' => (string) $quoted['uuid'],
                'mine' => $quotedMine,
                'authorName' => $quotedMine ? null : $otherName,
                'body' => $quotedDeleted ? null : mb_substr(MessageAttachments::displayBody($quoted), 0, self::REPLY_PREVIEW),
                'deleted' => $quotedDeleted,
                'kind' => $quotedDeleted ? 'text' : (string) ($quoted['kind'] ?? 'text'),
            ];
        }

        return [
            'id' => (string) $row['uuid'],
            'cursor' => (int) $row['id'],
            'clientId' => (string) $row['client_id'],
            'mine' => (int) $row['author_id'] === $viewer,
            // Starší aplikace přílohu neznají: v `body` dostanou zástupný text (a popisek), nová čte `kind`,
            // `attachment` a `caption`.
            'body' => $deleted ? null : MessageAttachments::displayBody($row),
            'deleted' => $deleted,
            'kind' => $deleted ? 'text' : (string) ($row['kind'] ?? 'text'),
            'caption' => $deleted || ($row['kind'] ?? 'text') === 'text' || (string) $row['body'] === '' ? null : (string) $row['body'],
            'attachment' => $deleted ? null : (array_key_exists((int) $row['id'], $smart) ? $smart[(int) $row['id']] : MessageAttachments::present($row, $invites)),
            // Zpráva od serveru (výsledek zápasu, událost), ne od druhého hráče.
            'system' => (int) $row['author_id'] === self::SYSTEM_AUTHOR,
            // Reakce [{key, count, mine}] a efekt zprávy {key, verified} (ověřený = spočítal ho server).
            'reactions' => $deleted ? [] : $reactions,
            'effect' => $deleted ? null : MessageReactions::effect($row, $smart[(int) $row['id']] ?? null),
            'createdAt' => self::iso((string) $row['created_at']),
            'edited' => !$deleted && ($row['edited_at'] ?? null) !== null,
            'replyTo' => $hidden ? null : $reply,
            'hiddenForMe' => $hidden,
            // Verze zprávy pro mě (pozdější z poslední změny a mého smazání jen pro mě), null u nikdy neměněné;
            // klient podle ní nepřepíše novější stav starším.
            'updatedAt' => self::version($row),
        ];
    }

    /** Čas z DB (UTC) jako ISO 8601 s Z. */
    private static function iso(string $dateTime): string
    {
        return gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($dateTime . ' UTC'));
    }

    /** Popisek přílohy: jako text zprávy, ale smí být prázdný. */
    private static function cleanCaption(string $body): string
    {
        return trim($body) === '' ? '' : self::cleanBody($body);
    }

    /** Text zprávy oříznutý o mezery, 1 až 1000 znaků. */
    private static function cleanBody(string $body): string
    {
        // Kódování se ověřuje první: regex s /u by na neplatném UTF-8 vrátil null a zpráva by vypadala prázdná.
        if (!mb_check_encoding($body, 'UTF-8')) {
            throw new InvalidArgumentException('Zpráva není platný text.');
        }
        $text = trim(preg_replace('/\R{3,}/u', "\n\n", str_replace("\r\n", "\n", $body)) ?? '');
        if ($text === '') {
            throw new InvalidArgumentException('Zpráva je prázdná.');
        }
        if (mb_strlen($text) > self::MAX_BODY) {
            throw new InvalidArgumentException('Zpráva může mít nejvýše ' . self::MAX_BODY . ' znaků.');
        }

        return $text;
    }
}
