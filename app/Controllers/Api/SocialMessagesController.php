<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Services\FileResponse;
use App\Social\Messages\Battles\BattleView as Battles;
use App\Social\Messages\MessageRepository;
use App\Social\Messages\MessageService;
use App\Social\SocialNotFound;
use App\Social\SocialPayload;
use App\Social\SocialPeople;
use App\Social\SocialPush;

/** Dartiqo Social: zprávy 1:1 (konverzace, žádosti, chat). */
final class SocialMessagesController extends ApiController
{
    /** GET /social/messages/conversations?box=inbox|requests&cursor= */
    public function conversations(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $box = $request->input('box') === 'requests' ? 'requests' : 'inbox';
        // Skupiny jen pro aplikace, které je umí (`groups=1`); starší je v seznamu nedostanou.
        $this->run(fn () => ['ok' => true] + $this->service()->list((int) $user['id'], $box, $this->int($request->input('cursor')), $request->input('groups') === '1'));
    }

    /** GET /social/messages/unread */
    public function unread(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true] + $this->service()->unread((int) $user['id'], true, $request->input('groups') === '1'));
    }

    /** GET /social/messages/with/{publicId} */
    public function with(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true] + $this->service()->with((int) $user['id'], (string) ($params['publicId'] ?? '')));
    }

    /** GET /social/messages/{uuid}?after=&before=&changed_since=&peek=1 (peek: náhled předem, nevstupuje do chatu) */
    public function show(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true] + $this->service()->messages(
            (int) $user['id'],
            (string) ($params['uuid'] ?? ''),
            $this->int($request->input('after')),
            $this->int($request->input('before')),
            is_string($changed = $request->input('changed_since')) && $changed !== '' ? $changed : null,
            $request->input('peek') === '1'
        ));
    }

    /** GET /social/messages/{uuid}/media?before=&type=photo|video — fotky a videa konverzace (profil chatu). */
    public function conversationMedia(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true] + $this->service()->media(
            (int) $user['id'],
            (string) ($params['uuid'] ?? ''),
            $this->int($request->input('before')),
            is_string($type = $request->input('type')) ? $type : null
        ));
    }

    /** GET /social/messages/{uuid}/search?q=&before= — hledání ve zprávách konverzace. */
    public function search(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true] + $this->service()->search(
            (int) $user['id'],
            (string) ($params['uuid'] ?? ''),
            is_string($q = $request->input('q')) ? $q : '',
            $this->int($request->input('before'))
        ));
    }

    /**
     * POST /social/messages/to/{publicId} (body, client_id, reply_to?, kind?, …příloha)
     * JSON, nebo multipart se soubory `media` (+ `poster` u videa).
     */
    public function send(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        if (SocialPayload::bodyTooLarge(
            (string) ($_SERVER['CONTENT_TYPE'] ?? ''),
            (int) ($_SERVER['CONTENT_LENGTH'] ?? 0),
            $_POST === [],
            $_FILES === [],
            (string) ini_get('post_max_size')
        )) {
            $this->json(['ok' => false, 'message' => 'Zpráva je moc velká. Video může mít nejvýš 30 MB.'], 413);
        }
        $files = [];
        foreach (['media', 'poster'] as $field) {
            $file = $_FILES[$field] ?? null;
            if (is_array($file) && in_array($file['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                $this->json(['ok' => false, 'message' => 'Fotka, video nebo nahrávka je moc velká.'], 422);
            }
            $files[$field] = is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK ? (string) $file['tmp_name'] : null;
        }
        $this->run(function () use ($request, $params, $user, $files): array {
            $from = (int) $user['id'];
            $clientId = (string) $request->input('client_id');
            $body = (string) $request->input('body');
            $service = $this->service();
            // Opakované odeslání se stejným client_id vrací uloženou zprávu a push se neposílá znovu.
            $replay = trim($clientId) !== '' && (new MessageRepository(social_db()))->messageByClientId($from, trim($clientId)) !== null;
            $replyTo = $request->input('reply_to');
            $kind = $request->input('kind');
            $result = $service->send($from, (string) ($params['publicId'] ?? ''), $clientId, $body, is_string($replyTo) ? $replyTo : null,
                is_string($kind) ? $kind : 'text', $request->all(), $files);
            if (!$replay) {
                $recipient = (new SocialPeople(db()))->userByPublicId((string) ($params['publicId'] ?? ''));
                if ($recipient !== null) {
                    SocialPush::make()->message($from, (int) $recipient['id'], $result['conversation'], $result['message']['body'], (bool) $result['conversation']['outgoingRequest']);
                }
            }

            return ['ok' => true] + $result;
        });
    }

    /** POST /social/messages/{uuid}/read */
    public function read(Request $request, array $params = []): void
    {
        $this->act($request, $params, fn (int $user, string $uuid) => $this->service()->markRead($user, $uuid));
    }

    /** POST /social/activity (state=foreground|background): aplikace je otevřená / odešla do pozadí. */
    public function activity(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $state = $request->input('state');
        if (!in_array($state, ['foreground', 'background'], true)) {
            $this->json(['ok' => false, 'message' => 'Neplatný stav (foreground nebo background).'], 422);
        }
        $this->run(function () use ($user, $state): array {
            $this->service()->reportActivity((int) $user['id'], $state === 'foreground');

            return ['ok' => true];
        });
    }

    /** POST /social/messages/{uuid}/presence (typing=1|0, leave=1): jsem v chatu, píšu / nepíšu, odcházím. */
    public function presence(Request $request, array $params = []): void
    {
        $flag = static fn (mixed $v): bool => in_array(strtolower((string) $v), ['1', 'true'], true);
        $typing = $flag($request->input('typing'));
        $leave = $flag($request->input('leave'));
        $this->act($request, $params, fn (int $user, string $uuid) => $this->service()->presence($user, $uuid, $typing, $leave));
    }

    /** POST /social/messages/{uuid}/accept */
    public function accept(Request $request, array $params = []): void
    {
        $this->act($request, $params, fn (int $user, string $uuid) => $this->service()->accept($user, $uuid));
    }

    /** POST /social/messages/{uuid}/decline */
    public function decline(Request $request, array $params = []): void
    {
        $this->act($request, $params, fn (int $user, string $uuid) => $this->service()->decline($user, $uuid));
    }

    /** POST /social/messages/{uuid}/hide */
    public function hide(Request $request, array $params = []): void
    {
        $this->act($request, $params, fn (int $user, string $uuid) => $this->service()->hide($user, $uuid));
    }

    /** POST /social/messages/{uuid}/mute (on=1|0) */
    public function mute(Request $request, array $params = []): void
    {
        $raw = strtolower($request->input('on'));
        $on = in_array($raw, ['1', 'true'], true) ? true : (in_array($raw, ['0', 'false'], true) ? false : null);
        if ($on === null) {
            $this->requireUser($request);
            $this->json(['ok' => false, 'message' => 'Chybí platná hodnota „on“ (1 nebo 0).'], 422);
        }
        $this->act($request, $params, fn (int $user, string $uuid) => $this->service()->setMuted($user, $uuid, $on));
    }

    /** POST /social/messages/item/{uuid}/delete */
    public function deleteMessage(Request $request, array $params = []): void
    {
        $this->act($request, $params, fn (int $user, string $uuid) => $this->service()->deleteMessage($user, $uuid));
    }

    /** POST /social/messages/item/{uuid}/edit (body): úprava vlastní zprávy do 15 min, bez pushe. */
    public function editMessage(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true] + $this->service()->edit((int) $user['id'], (string) ($params['uuid'] ?? ''), (string) $request->input('body')));
    }

    /** POST /social/messages/item/{uuid}/hide: smazání zprávy jen pro mě. */
    public function hideMessage(Request $request, array $params = []): void
    {
        $this->act($request, $params, fn (int $user, string $uuid) => $this->service()->hideMessage($user, $uuid));
    }

    /** POST /social/messages/item/{uuid}/invite/accept: přijme pozvánku do online zápasu, vrátí lobby. */
    public function acceptInvite(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true] + $this->service()->acceptInvite((int) $user['id'], (string) ($params['uuid'] ?? '')));
    }

    /** POST /social/messages/item/{uuid}/invite/decline */
    public function declineInvite(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true] + $this->service()->declineInvite((int) $user['id'], (string) ($params['uuid'] ?? '')));
    }

    /** GET /social/messages/{uuid}/hub: Conversation Hub (Head to Head, výzvy, poslední zápasy). */
    public function hub(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true] + $this->service()->hub((int) $user['id'], (string) ($params['uuid'] ?? '')));
    }

    /** GET /social/messages/{uuid}/h2h?offset=: Head to Head s další stránkou historie. */
    public function headToHead(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $offset = $this->int($request->input('offset')) ?? 0;
        $this->run(fn () => ['ok' => true, 'headToHead' => $this->service()->headToHead((int) $user['id'], (string) ($params['uuid'] ?? ''), $offset)]);
    }

    /** GET /social/battles/{uuid} */
    public function battle(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($user, $params): array {
            $service = $this->service();
            $viewer = (int) $user['id'];
            $battle = $service->cards()->battles()->member($viewer, (string) ($params['uuid'] ?? ''));
            $battle = $service->cards()->battles()->refresh($battle);

            return ['ok' => true, 'battle' => $service->battlePayload($viewer, $battle)];
        });
    }

    /** POST /social/battles/{uuid}/{action}: accept | decline | cancel | start | join */
    public function battleAction(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($user, $params): array {
            $viewer = (int) $user['id'];
            $action = (string) ($params['action'] ?? '');
            if (!in_array($action, ['accept', 'decline', 'cancel', 'start', 'join'], true)) {
                throw new SocialNotFound('Neznámá akce.');
            }
            // Ochrana proti zahlcení (opakované starty, ťukání): 60 akcí za minutu stačí každému.
            \App\Safety\SafetyShield::instance()->rates()->hit($viewer, 'battle_action', 60, 60);
            $service = $this->service();
            $battles = $service->cards()->battles();
            $uuid = (string) ($params['uuid'] ?? '');
            $out = match ($action) {
                'accept' => ['battle' => $battles->accept($viewer, $uuid)],
                'decline' => ['battle' => $battles->decline($viewer, $uuid)],
                'cancel' => ['battle' => $battles->cancel($viewer, $uuid)],
                'start' => $battles->start($viewer, $uuid),
                'join' => $battles->join($viewer, $uuid),
            };

            return ['ok' => true, 'battle' => $service->battlePayload($viewer, $out['battle']), 'message' => $service->battleMessage($viewer, $out['battle'])]
                + (isset($out['match']) ? ['match' => $out['match']] : []);
        });
    }

    /** POST /social/battles/{uuid}/rematch {client_id}: nová výzva se stejnými pravidly jako zpráva do konverzace. */
    public function rematch(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($request, $user, $params): array {
            $viewer = (int) $user['id'];
            $service = $this->service();
            $battle = $service->cards()->battles()->member($viewer, (string) ($params['uuid'] ?? ''));
            $other = (int) $battle['challenger_id'] === $viewer ? (int) $battle['opponent_id'] : (int) $battle['challenger_id'];
            $people = new SocialPeople(db());
            $otherPublic = (string) (($people->users([$other])[$other] ?? [])['publicId'] ?? '');
            $clientId = trim((string) $request->input('client_id'));
            $clientId = $clientId !== '' ? $clientId : 'rematch-' . $battle['uuid'];
            $replay = (new MessageRepository(social_db()))->messageByClientId($viewer, $clientId) !== null;
            $result = $service->send($viewer, $otherPublic, $clientId, '', null, 'dart_challenge', [
                'rules' => Battles::rules($battle),
                'rematch_of' => (string) $battle['uuid'],
            ]);
            if (!$replay) {
                SocialPush::make()->message($viewer, $other, $result['conversation'], $result['message']['body'], (bool) $result['conversation']['outgoingRequest']);
            }

            return ['ok' => true] + $result;
        });
    }

    /** GET /social/duels/{uuid}: duel s mým pokusem (zapsané náhozy, stav spočítaný serverem). */
    public function duel(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($user, $params): array {
            $service = $this->service();
            $viewer = (int) $user['id'];
            $duels = $service->cards()->duels();
            $duel = $duels->settle($duels->member($viewer, (string) ($params['uuid'] ?? '')));

            return ['ok' => true] + $service->duelPlay($viewer, $duel);
        });
    }

    /**
     * POST /social/duels/{uuid}/{action}: play | visit {index, visit: [{s, m}, …]} | decline | cancel.
     * Náhozy jdou po jednom; skóre a konec počítá server.
     */
    public function duelAction(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($request, $user, $params): array {
            $viewer = (int) $user['id'];
            $action = (string) ($params['action'] ?? '');
            if (!in_array($action, ['play', 'visit', 'decline', 'cancel'], true)) {
                throw new SocialNotFound('Neznámá akce.');
            }
            \App\Safety\SafetyShield::instance()->rates()->hit($viewer, 'duel_action', 120, 60);
            $service = $this->service();
            $duels = $service->cards()->duels();
            $uuid = (string) ($params['uuid'] ?? '');
            $input = $request->all();
            $duel = match ($action) {
                'play' => $duels->play($viewer, $uuid),
                'visit' => $duels->addVisit($viewer, $uuid, is_numeric($input['index'] ?? null) ? (int) $input['index'] : -1, $input['visit'] ?? null),
                'decline' => $duels->decline($viewer, $uuid),
                'cancel' => $duels->cancel($viewer, $uuid),
            };

            return ['ok' => true] + $service->duelPlay($viewer, $duel) + ['message' => $service->duelMessage($viewer, $duel)];
        });
    }

    /** POST /social/duels/{uuid}/rematch {client_id}: nový duel se stejnou výzvou jako zpráva do konverzace. */
    public function duelRematch(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($request, $user, $params): array {
            $viewer = (int) $user['id'];
            $service = $this->service();
            $duels = $service->cards()->duels();
            $duel = $duels->member($viewer, (string) ($params['uuid'] ?? ''));
            $other = $duels->other($duel, $viewer);
            $otherPublic = (string) (((new SocialPeople(db()))->users([$other])[$other] ?? [])['publicId'] ?? '');
            $clientId = trim((string) $request->input('client_id'));
            $clientId = $clientId !== '' ? $clientId : 'duel-rematch-' . $duel['uuid'];
            $replay = (new MessageRepository(social_db()))->messageByClientId($viewer, $clientId) !== null;
            $result = $service->send($viewer, $otherPublic, $clientId, '', null, 'daily_duel', [
                'challenge' => (string) $duel['challenge'],
                'rematch_of' => (string) $duel['uuid'],
            ]);
            if (!$replay) {
                SocialPush::make()->message($viewer, $other, $result['conversation'], $result['message']['body'], (bool) $result['conversation']['outgoingRequest']);
            }

            return ['ok' => true] + $result;
        });
    }

    /** POST /social/messages/item/{uuid}/reaction {reaction}: reakce na zprávu; prázdná reakce ji odebere. */
    public function react(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($request, $user, $params): array {
            $reaction = trim($request->input('reaction'));

            return ['ok' => true, 'message' => $this->service()->react((int) $user['id'], (string) ($params['uuid'] ?? ''), $reaction === '' ? null : $reaction)];
        });
    }

    /** POST /social/messages/{uuid}/streak-notifications {on}: upozornění na milníky společné série. */
    public function streakNotifications(Request $request, array $params = []): void
    {
        $raw = strtolower($request->input('on'));
        $on = in_array($raw, ['1', 'true'], true) ? true : (in_array($raw, ['0', 'false'], true) ? false : null);
        if ($on === null) {
            $this->requireUser($request);
            $this->json(['ok' => false, 'message' => 'Chybí platná hodnota „on“ (1 nebo 0).'], 422);
        }
        $this->act($request, $params, fn (int $user, string $uuid) => $this->service()->setStreakNotifications($user, $uuid, $on));
    }

    /** GET /social/messages/item/{uuid}/media?thumb=1: fotka / video zprávy jen pro účastníky konverzace. */
    public function media(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        try {
            $file = $this->service()->mediaFile((int) $user['id'], (string) ($params['uuid'] ?? ''), $request->input('thumb') === '1');
        } catch (SocialNotFound $e) {
            $this->json(['ok' => false, 'message' => $e->getMessage()], 404);
        }
        if ($file === null || !is_file($file[0])) {
            $this->json(['ok' => false, 'message' => 'Soubor zprávy tu není.'], 404);
        }
        FileResponse::send($request, $file[0], $file[1]);
    }

    /** @param callable(int, string): mixed $action */
    private function act(Request $request, array $params, callable $action): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($action, $user, $params): array {
            $action((int) $user['id'], (string) ($params['uuid'] ?? ''));

            return ['ok' => true];
        });
    }

    private function int(mixed $value): ?int
    {
        return is_string($value) && ctype_digit($value) ? (int) $value : null;
    }

    private function service(): MessageService
    {
        return new MessageService(new MessageRepository(social_db()), new SocialPeople(db()));
    }
}
