<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Social\Messages\MessageRepository;
use App\Social\Messages\MessageService;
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

    /** GET /social/messages/{uuid}?after=&before=&changed_since= */
    public function show(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true] + $this->service()->messages(
            (int) $user['id'],
            (string) ($params['uuid'] ?? ''),
            $this->int($request->input('after')),
            $this->int($request->input('before')),
            is_string($changed = $request->input('changed_since')) && $changed !== '' ? $changed : null
        ));
    }

    /** POST /social/messages/to/{publicId} (body, client_id, reply_to?) */
    public function send(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($request, $params, $user): array {
            $from = (int) $user['id'];
            $clientId = (string) $request->input('client_id');
            $body = (string) $request->input('body');
            $service = $this->service();
            // Opakované odeslání se stejným client_id vrací uloženou zprávu a push se neposílá znovu.
            $replay = trim($clientId) !== '' && (new MessageRepository(social_db()))->messageByClientId($from, trim($clientId)) !== null;
            $replyTo = $request->input('reply_to');
            $result = $service->send($from, (string) ($params['publicId'] ?? ''), $clientId, $body, is_string($replyTo) ? $replyTo : null);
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
