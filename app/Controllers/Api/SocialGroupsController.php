<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Social\Messages\MessageRepository;
use App\Social\Messages\MessageService;
use App\Social\SocialPayload;
use App\Social\SocialPeople;
use App\Social\SocialPush;

/** Dartiqo Social: skupinové konverzace. */
final class SocialGroupsController extends ApiController
{
    /** POST /social/groups (title, members[] publicId, client_key) — založí skupinu. */
    public function create(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($request, $user): array {
            $viewer = (int) $user['id'];
            $service = $this->service();
            $members = $request->all()['members'] ?? [];
            $row = $service->groups()->create($viewer, $request->input('title'), is_array($members) ? array_values($members) : [], $request->input('client_key'));

            return ['ok' => true, 'conversation' => $service->conversation($viewer, (string) $row['uuid'])];
        });
    }

    /** POST /social/groups/{uuid}/members (members[]) — správce přidá přátele. */
    public function addMembers(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($request, $user, $params): array {
            $members = $request->all()['members'] ?? [];
            $service = $this->service();
            $service->groups()->addMembers((int) $user['id'], (string) ($params['uuid'] ?? ''), is_array($members) ? array_values($members) : []);

            return ['ok' => true, 'conversation' => $service->conversation((int) $user['id'], (string) ($params['uuid'] ?? ''))];
        });
    }

    /** POST /social/groups/{uuid}/members/{publicId}/remove */
    public function removeMember(Request $request, array $params = []): void
    {
        $this->groupAction($request, $params, fn (MessageService $s, int $viewer, string $uuid) => $s->groups()->removeMember($viewer, $uuid, (string) ($params['publicId'] ?? '')));
    }

    /** POST /social/groups/{uuid}/members/{publicId}/role (role=admin|member) */
    public function role(Request $request, array $params = []): void
    {
        $this->groupAction($request, $params, fn (MessageService $s, int $viewer, string $uuid) => $s->groups()->setRole($viewer, $uuid, (string) ($params['publicId'] ?? ''), $request->input('role')));
    }

    /** POST /social/groups/{uuid}/rename (title) */
    public function rename(Request $request, array $params = []): void
    {
        $this->groupAction($request, $params, fn (MessageService $s, int $viewer, string $uuid) => $s->groups()->rename($viewer, $uuid, $request->input('title')));
    }

    /** POST /social/groups/{uuid}/avatar (multipart `photo`) — správce nastaví fotku skupiny. */
    public function avatar(Request $request, array $params = []): void
    {
        $file = $_FILES['photo'] ?? null;
        if (is_array($file) && in_array($file['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            $this->requireUser($request);
            $this->json(['ok' => false, 'message' => 'Fotka je moc velká.'], 422);
        }
        $tmp = is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK ? (string) $file['tmp_name'] : null;
        $this->groupAction($request, $params, function (MessageService $s, int $viewer, string $uuid) use ($tmp): void {
            if ($tmp === null) {
                throw new \InvalidArgumentException('Chybí fotka.');
            }
            $s->groups()->setAvatar($viewer, $uuid, $tmp);
        });
    }

    /** POST /social/groups/{uuid}/avatar/remove — správce odebere fotku skupiny. */
    public function removeAvatar(Request $request, array $params = []): void
    {
        $this->groupAction($request, $params, fn (MessageService $s, int $viewer, string $uuid) => $s->groups()->setAvatar($viewer, $uuid, null));
    }

    /** GET /social/groups/{uuid}/avatar — fotka skupiny, jen pro členy. */
    public function avatarFile(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        try {
            $file = $this->service()->groups()->avatarFile((int) $user['id'], (string) ($params['uuid'] ?? ''));
        } catch (\App\Social\SocialNotFound $e) {
            $this->json(['ok' => false, 'message' => $e->getMessage()], 404);
        }
        if ($file === null || !is_file($file)) {
            $this->json(['ok' => false, 'message' => 'Skupina nemá fotku.'], 404);
        }
        \App\Services\FileResponse::send($request, $file, 'image/jpeg');
    }

    /** POST /social/groups/{uuid}/leave */
    public function leave(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($user, $params): array {
            $this->service()->groups()->leave((int) $user['id'], (string) ($params['uuid'] ?? ''));

            return ['ok' => true];
        });
    }

    /**
     * POST /social/groups/{uuid}/messages (body, client_id, reply_to?, kind?, …příloha) — zpráva do skupiny.
     * JSON, nebo multipart se soubory `media` (+ `poster` u videa).
     */
    public function send(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        if (SocialPayload::bodyTooLarge((string) ($_SERVER['CONTENT_TYPE'] ?? ''), (int) ($_SERVER['CONTENT_LENGTH'] ?? 0), $_POST === [], $_FILES === [], (string) ini_get('post_max_size'))) {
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
            $repo = new MessageRepository(social_db());
            $replay = trim($clientId) !== '' && $repo->messageByClientId($from, trim($clientId)) !== null;
            $replyTo = $request->input('reply_to');
            $kind = $request->input('kind', 'text');
            $result = $this->service()->sendToGroup($from, (string) ($params['uuid'] ?? ''), $clientId, $request->input('body'),
                $replyTo !== '' ? $replyTo : null, $kind, $request->all(), $files);
            if (!$replay) {
                $row = $repo->conversationByUuid((string) ($params['uuid'] ?? ''));
                if ($row !== null) {
                    SocialPush::make()->groupMessage($from, $row, $result['message']['body']);
                }
            }

            return ['ok' => true] + $result;
        });
    }

    /** @param callable(MessageService, int, string): mixed $action */
    private function groupAction(Request $request, array $params, callable $action): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($action, $user, $params): array {
            $service = $this->service();
            $uuid = (string) ($params['uuid'] ?? '');
            $action($service, (int) $user['id'], $uuid);

            return ['ok' => true, 'conversation' => $service->conversation((int) $user['id'], $uuid)];
        });
    }

    private function service(): MessageService
    {
        return new MessageService(new MessageRepository(social_db()), new SocialPeople(db()));
    }
}
