<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Services\FileResponse;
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
        $this->run(fn () => ['ok' => true] + $this->service()->list((int) $user['id'], $box, $this->int($request->input('cursor'))));
    }

    /** GET /social/messages/unread */
    public function unread(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true] + $this->service()->unread((int) $user['id']));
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
