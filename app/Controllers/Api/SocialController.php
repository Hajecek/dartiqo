<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Services\FileResponse;
use App\Social\SocialCareerAchievements;
use App\Social\SocialMediaStorage;
use App\Social\SocialMatchReader;
use App\Social\SocialNotFound;
use App\Social\SocialNotifications;
use App\Social\SocialPayload;
use App\Social\SocialPeople;
use App\Social\SocialPhotoStorage;
use App\Social\SocialQuotaExceeded;
use App\Social\SocialRepository;
use App\Social\SocialService;
use App\Social\Stories\StoryCleaner;
use App\Social\Stories\StoryRepository;
use App\Social\Stories\StoryService;
use InvalidArgumentException;

/** Dartiqo Social: příspěvky v DB dartiqo_social, hráči a Moments z hlavní DB. */
final class SocialController extends ApiController
{
    /** GET /social/feed?scope=all|friends&before=<cursor> */
    public function feed(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $scope = $request->input('scope') === 'friends' ? 'friends' : 'all';
        $this->run(fn () => ['ok' => true] + $this->service()->feed((int) $user['id'], $scope, $this->cursor($request)));
    }

    /**
     * GET /social/live?scope=all|friends|author|bookmarks&author=<publicId>&after=<cursor>&ids=<uuid,uuid>
     * Aplikace se ptá každých pár sekund, dokud je feed na obrazovce.
     */
    public function live(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $scope = $request->input('scope');
        $scope = in_array($scope, ['all', 'friends', 'author', 'reposts', 'bookmarks'], true) ? $scope : 'all';
        $after = $request->input('after');
        $ids = array_filter(explode(',', $request->input('ids')));
        $this->run(fn () => ['ok' => true] + $this->service()->live(
            (int) $user['id'],
            $scope,
            $request->input('author') ?: null,
            ctype_digit($after) ? (int) $after : null,
            $ids
        ));
    }

    /** GET /social/users/{publicId}/posts */
    public function userPosts(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $tab = $request->input('tab') === 'reposts' ? 'reposts' : 'posts';
        $this->run(fn () => ['ok' => true] + $this->service()->authorFeed((int) $user['id'], (string) ($params['publicId'] ?? ''), $this->cursor($request), $tab));
    }

    /** GET /social/users/search?q= : hledání hráčů pro zmínky (sledovaní první). */
    public function searchUsers(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true, 'users' => $this->service()->searchUsers((int) $user['id'], (string) $request->input('q'))]);
    }

    /** GET /social/tags/{tag}/posts?before= */
    public function tagPosts(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true] + $this->service()->tagFeed((int) $user['id'], rawurldecode((string) ($params['tag'] ?? '')), $this->cursor($request)));
    }

    /** GET /social/users/{publicId}/profile: hlavička profilu (počty, sledování, bio). */
    public function profile(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true, 'profile' => $this->service()->profile((int) $user['id'], (string) ($params['publicId'] ?? ''))]);
    }

    /** POST /social/users/{publicId}/follow */
    public function follow(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true] + $this->service()->follow((int) $user['id'], (string) ($params['publicId'] ?? ''), true));
    }

    /** POST /social/users/{publicId}/unfollow */
    public function unfollow(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true] + $this->service()->follow((int) $user['id'], (string) ($params['publicId'] ?? ''), false));
    }

    /** GET /social/users/{publicId}/followers */
    public function followers(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true] + $this->service()->followList((int) $user['id'], (string) ($params['publicId'] ?? ''), true));
    }

    /** GET /social/users/{publicId}/following */
    public function following(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true] + $this->service()->followList((int) $user['id'], (string) ($params['publicId'] ?? ''), false));
    }

    /** GET /social/users/{publicId}/replies?before= : komentáře hráče s příspěvky. */
    public function replies(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true] + $this->service()->replies((int) $user['id'], (string) ($params['publicId'] ?? ''), $this->cursor($request)));
    }

    /** POST /social/profile  {"bio": "…"} */
    public function saveProfile(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true] + $this->service()->saveBio((int) $user['id'], $request->all()['bio'] ?? ''));
    }

    /** GET /social/posts/{id} */
    public function show(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true, 'post' => $this->service()->show((int) $user['id'], $this->uuid($params))]);
    }

    /**
     * POST /social/posts/{id}: JSON, nebo multipart s polem photo u fotky.
     * Standardní příspěvek (kind post) posílá soubory v media[] a jejich popis v mediaMeta (JSON);
     * soubory jdou v pořadí mediaMeta, Moment soubor nemá. Náhledy videí s poster: true jdou v posters[].
     */
    public function store(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $uuid = $this->uuid($params);
        if (SocialPayload::bodyTooLarge(
            (string) ($_SERVER['CONTENT_TYPE'] ?? ''),
            (int) ($_SERVER['CONTENT_LENGTH'] ?? 0),
            $_POST === [],
            $_FILES === [],
            (string) ini_get('post_max_size')
        )) {
            $this->json(['ok' => false, 'message' => SocialPayload::TOO_LARGE_MESSAGE], 413);
        }
        $photo = $_FILES['photo'] ?? null;
        $tmp = is_array($photo) && ($photo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK ? (string) $photo['tmp_name'] : null;
        if (is_array($photo) && in_array($photo['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            $this->json(['ok' => false, 'message' => 'Fotka je moc velká.'], 422);
        }
        $media = $this->uploadedFiles('media');
        $posters = $this->uploadedFiles('posters');
        $this->run(fn () => ['ok' => true, 'post' => $this->service()->create((int) $user['id'], $uuid, $request->all(), $tmp, $media, $posters)]);
    }

    /**
     * Soubory z pole field[] (PHP je dává jako pole name/tmp_name/error/size).
     *
     * @return list<string>
     */
    private function uploadedFiles(string $field): array
    {
        $media = $_FILES[$field] ?? null;
        if (!is_array($media) || !is_array($media['tmp_name'] ?? null)) {
            return [];
        }
        $files = [];
        foreach ($media['tmp_name'] as $index => $tmpName) {
            $error = (int) ($media['error'][$index] ?? UPLOAD_ERR_NO_FILE);
            if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                $this->json(['ok' => false, 'message' => 'Fotka nebo video je moc velké.'], 422);
            }
            if ($error !== UPLOAD_ERR_OK) {
                $this->json(['ok' => false, 'message' => 'Fotku nebo video se nepodařilo nahrát.'], 422);
            }
            $files[] = (string) $tmpName;
        }

        return $files;
    }

    public function destroy(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($user, $params): array {
            $this->service()->delete((int) $user['id'], $this->uuid($params));

            return ['ok' => true];
        });
    }

    /** POST /social/posts/{id}/privacy  {"audience": "everyone|friends|me", "comments": "everyone|friends|off"} */
    public function privacy(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true, 'post' => $this->service()->privacy((int) $user['id'], $this->uuid($params), $request->all())]);
    }

    /** POST /social/posts/{id}/edit  {"body"?, "location"? (null smaže), "audience"?, "comments"?} */
    public function edit(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true, 'post' => $this->service()->edit((int) $user['id'], $this->uuid($params), $request->all())]);
    }

    /** GET /social/settings: výchozí publikum, komentáře a sdílení mých příspěvků. */
    public function settings(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true, 'settings' => $this->service()->settings((int) $user['id'])]);
    }

    /** POST /social/settings  {"audience"?, "comments"?, "reposts"?} */
    public function saveSettings(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true, 'settings' => $this->service()->saveSettings((int) $user['id'], $request->all())]);
    }

    /** POST /social/posts/{id}/like: klasický lajk, nebo multipart s polem photo (selfie reakce). */
    public function like(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $photo = $_FILES['photo'] ?? null;
        $tmp = is_array($photo) && ($photo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK ? (string) $photo['tmp_name'] : null;
        $emoji = trim($request->input('emoji'));
        $this->run(fn () => ['ok' => true] + $this->service()->like((int) $user['id'], $this->uuid($params), true, $tmp, $emoji === '' ? null : $emoji));
    }

    public function repost(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true] + $this->service()->repost((int) $user['id'], $this->uuid($params), true));
    }

    public function unrepost(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true] + $this->service()->repost((int) $user['id'], $this->uuid($params), false));
    }

    public function bookmark(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true] + $this->service()->bookmark((int) $user['id'], $this->uuid($params), true));
    }

    public function unbookmark(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true] + $this->service()->bookmark((int) $user['id'], $this->uuid($params), false));
    }

    /** POST /social/posts/{id}/vote: {options: [id, …]}, prázdný seznam hlas stáhne. */
    public function vote(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $options = $request->all()['options'] ?? null;
        $this->run(fn () => ['ok' => true] + $this->service()->vote((int) $user['id'], $this->uuid($params), $options));
    }

    /** POST /social/posts/{id}/challenge/join: zapojení do výzvy. */
    public function joinChallenge(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true] + $this->service()->joinChallenge((int) $user['id'], $this->uuid($params)));
    }

    /** POST /social/posts/{id}/challenge/leave: odchod z výzvy. */
    public function leaveChallenge(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true] + $this->service()->leaveChallenge((int) $user['id'], $this->uuid($params)));
    }

    /** POST /social/posts/{id}/opponent/offer: hráč se nabídne jako soupeř. */
    public function offerOpponent(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true] + $this->service()->offerOpponent((int) $user['id'], $this->uuid($params)));
    }

    /** POST /social/posts/{id}/opponent/withdraw: hráč nabídku stáhne. */
    public function withdrawOpponent(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true] + $this->service()->withdrawOpponent((int) $user['id'], $this->uuid($params)));
    }

    /** POST /social/posts/{id}/opponent/accept/{publicId}: autor přijme hráče. */
    public function acceptOpponent(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true] + $this->service()->acceptOpponent((int) $user['id'], $this->uuid($params), (string) ($params['publicId'] ?? '')));
    }

    /** POST /social/posts/{id}/opponent/close: autor hledání zavře. */
    public function closeOpponent(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true] + $this->service()->closeOpponent((int) $user['id'], $this->uuid($params)));
    }

    /** POST /social/posts/{id}/opponent/lobby {code}: autor uloží kód online lobby. */
    public function lobbyOpponent(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $code = $request->all()['code'] ?? null;
        $this->run(fn () => ['ok' => true] + $this->service()->lobbyOpponent((int) $user['id'], $this->uuid($params), $code));
    }

    /** GET /social/posts/{id}/challenge/leaderboard: žebříček výzvy a můj řádek. */
    public function challengeLeaderboard(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true] + $this->service()->challengeLeaderboard((int) $user['id'], $this->uuid($params)));
    }

    /** GET /social/posts/{id}/poll/voters: kdo hlasoval (jen u neanonymní ankety). */
    public function pollVoters(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true, 'options' => $this->service()->pollVoters((int) $user['id'], $this->uuid($params))]);
    }

    /** GET /social/notifications: lajky, komentáře, odpovědi, sdílení, sledování a zmínky; počet nepřečtených. */
    public function notifications(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true] + $this->notificationsService()->list((int) $user['id']));
    }

    /** POST /social/notifications/seen: všechno do teď je přečtené. */
    public function notificationsSeen(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($user): array {
            $this->notificationsService()->markSeen((int) $user['id']);
            // Ostatní zařízení hráče: číslo na ikoně taky na nulu.
            $userId = (int) $user['id'];
            register_shutdown_function(static function () use ($userId): void {
                if (function_exists('fastcgi_finish_request')) {
                    fastcgi_finish_request();
                }
                (new \App\Services\PushService(db()))->setBadge($userId, 0);
            });

            return ['ok' => true];
        });
    }

    /** GET /social/bookmarks?before= : moje uložené příspěvky. */
    public function bookmarks(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true] + $this->service()->bookmarks((int) $user['id'], $this->cursor($request)));
    }

    /** GET /social/posts/{id}/reactions: kdo dal lajk, foto-reakce první. */
    public function reactions(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true, 'reactions' => $this->service()->reactions((int) $user['id'], $this->uuid($params))]);
    }

    /** GET /social/posts/{id}/reactions/{publicId}/photo */
    public function reactionPhoto(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        try {
            $file = $this->service()->reactionPhoto((int) $user['id'], $this->uuid($params), (string) ($params['publicId'] ?? ''));
        } catch (SocialNotFound $e) {
            $this->json(['ok' => false, 'message' => $e->getMessage()], 404);
        }
        if ($file === null || !is_file($file)) {
            $this->json(['ok' => false, 'message' => 'Reakce tu není.'], 404);
        }
        FileResponse::send($request, $file, 'image/jpeg');
    }

    public function unlike(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true] + $this->service()->like((int) $user['id'], $this->uuid($params), false));
    }

    public function comments(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true, 'comments' => $this->service()->comments((int) $user['id'], $this->uuid($params))]);
    }

    /** POST /social/posts/{id}/comments  {"id": "<uuid komentáře>", "body": "…", "parentId": "<volitelně, odpověď>"} */
    public function addComment(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $input = $request->all();
        $commentId = strtolower((string) ($input['id'] ?? ''));
        $parentId = isset($input['parentId']) && $input['parentId'] !== '' ? strtolower((string) $input['parentId']) : null;
        if (!SocialPayload::isUuid($commentId) || ($parentId !== null && !SocialPayload::isUuid($parentId))) {
            $this->json(['ok' => false, 'message' => 'Neplatné id komentáře.'], 422);
        }
        $this->run(fn () => ['ok' => true, 'comment' => $this->service()->comment((int) $user['id'], $this->uuid($params), $commentId, $input['body'] ?? '', $parentId)]);
    }

    /** POST /social/comments/{id}/like */
    public function likeComment(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true] + $this->service()->likeComment((int) $user['id'], $this->uuid($params), true));
    }

    /** POST /social/comments/{id}/unlike */
    public function unlikeComment(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true] + $this->service()->likeComment((int) $user['id'], $this->uuid($params), false));
    }

    /** POST /social/comments/{id}/edit  {"body": "…"}: autor opraví svůj komentář, jde znovu ke kontrole. */
    public function editComment(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true, 'comment' => $this->service()->editComment((int) $user['id'], $this->uuid($params), $request->all()['body'] ?? '')]);
    }

    public function deleteComment(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($user, $params): array {
            $this->service()->deleteComment((int) $user['id'], $this->uuid($params));

            return ['ok' => true];
        });
    }

    /** POST /social/posts/{id}/report  {"reason": "spam", "note": "…", "commentId": "<volitelně>"} */
    public function report(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $input = $request->all();
        $commentId = isset($input['commentId']) && $input['commentId'] !== '' ? strtolower((string) $input['commentId']) : null;
        if ($commentId !== null && !SocialPayload::isUuid($commentId)) {
            $this->json(['ok' => false, 'message' => 'Neplatné id komentáře.'], 422);
        }
        $this->run(function () use ($user, $params, $commentId, $input): array {
            $this->service()->report((int) $user['id'], $this->uuid($params), $commentId, $input);

            return ['ok' => true];
        });
    }

    public function photo(Request $request, array $params = []): void
    {
        $this->serve($request, $params, 'photo');
    }

    public function video(Request $request, array $params = []): void
    {
        $this->serve($request, $params, 'video');
    }

    public function thumbnail(Request $request, array $params = []): void
    {
        $this->serve($request, $params, 'thumbnail');
    }

    /** GET /social/posts/{id}/media/{position}[?thumb=1]: fotka nebo video standardního příspěvku. */
    public function media(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $position = (string) ($params['position'] ?? '');
        if (!ctype_digit($position) || (int) $position >= SocialPayload::MAX_MEDIA) {
            $this->json(['ok' => false, 'message' => 'Neplatná pozice.'], 422);
        }
        try {
            $file = $this->service()->mediaFile((int) $user['id'], $this->uuid($params), (int) $position, $request->input('thumb') === '1');
        } catch (SocialNotFound $e) {
            $this->json(['ok' => false, 'message' => $e->getMessage()], 404);
        }
        if ($file === null || !is_file($file[0])) {
            $this->json(['ok' => false, 'message' => 'Soubor příspěvku tu není.'], 404);
        }
        FileResponse::send($request, $file[0], $file[1]);
    }

    /** GET /social/stories: řada příběhů (autoři s nezhlédnutými napřed). */
    public function stories(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true] + $this->storyService()->tray((int) $user['id']));
    }

    /** POST /social/stories/{id}: multipart (pole příběhu, soubory media a poster). */
    public function storeStory(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $uuid = $this->uuid($params);
        if (SocialPayload::bodyTooLarge(
            (string) ($_SERVER['CONTENT_TYPE'] ?? ''),
            (int) ($_SERVER['CONTENT_LENGTH'] ?? 0),
            $_POST === [],
            $_FILES === [],
            (string) ini_get('post_max_size')
        )) {
            $this->json(['ok' => false, 'message' => SocialPayload::TOO_LARGE_MESSAGE], 413);
        }
        $tmps = [];
        foreach (['media', 'poster'] as $field) {
            $file = $_FILES[$field] ?? null;
            if (is_array($file) && in_array($file['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                $this->json(['ok' => false, 'message' => 'Fotka nebo video je moc velké.'], 422);
            }
            $tmps[$field] = is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK ? (string) $file['tmp_name'] : null;
        }
        $this->run(fn () => ['ok' => true, 'story' => $this->storyService()->create((int) $user['id'], $uuid, $request->all(), $tmps['media'], $tmps['poster'])]);
    }

    /** POST /social/stories/{id}/view */
    public function viewStory(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($user, $params): array {
            $this->storyService()->view((int) $user['id'], $this->uuid($params));

            return ['ok' => true];
        });
    }

    /** POST /social/stories/{id}/react  {"emoji"} */
    public function reactStory(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($user, $params, $request): array {
            $this->storyService()->react((int) $user['id'], $this->uuid($params), $request->input('emoji'));

            return ['ok' => true];
        });
    }

    /** GET /social/stories/{id}/viewers: jen autor příběhu. */
    public function storyViewers(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn () => ['ok' => true, 'viewers' => $this->storyService()->viewers((int) $user['id'], $this->uuid($params))]);
    }

    /** POST /social/stories/{id}/delete */
    public function destroyStory(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($user, $params): array {
            $this->storyService()->delete((int) $user['id'], $this->uuid($params));

            return ['ok' => true];
        });
    }

    /** GET /social/stories/{id}/media[?poster=1]: foto nebo video příběhu (gradient souboru nemá). */
    public function storyMedia(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        try {
            $file = $this->storyService()->mediaFile((int) $user['id'], $this->uuid($params), $request->input('poster') === '1');
        } catch (SocialNotFound $e) {
            $this->json(['ok' => false, 'message' => $e->getMessage()], 404);
        }
        if ($file === null || !is_file($file[0])) {
            $this->json(['ok' => false, 'message' => 'Soubor příběhu tu není.'], 404);
        }
        FileResponse::send($request, $file[0], $file[1]);
    }

    /** @param 'photo'|'video'|'thumbnail' $what */
    private function serve(Request $request, array $params, string $what): never
    {
        $user = $this->requireUser($request);
        try {
            $file = $this->service()->media((int) $user['id'], $this->uuid($params), $what);
        } catch (SocialNotFound $e) {
            $this->json(['ok' => false, 'message' => $e->getMessage()], 404);
        }
        if ($file === null || !is_file($file[0])) {
            $this->json(['ok' => false, 'message' => 'Soubor příspěvku tu není.'], 404);
        }
        FileResponse::send($request, $file[0], $file[1]);
    }

    /** @param callable(): array<string, mixed> $action */
    private function run(callable $action): never
    {
        try {
            $this->json($action());
        } catch (SocialNotFound $e) {
            $this->json(['ok' => false, 'message' => $e->getMessage()], 404);
        } catch (SocialQuotaExceeded $e) {
            $this->json(['ok' => false, 'message' => $e->getMessage()], 429);
        } catch (InvalidArgumentException $e) {
            $this->json(['ok' => false, 'message' => $e->getMessage()], 422);
        } catch (\App\Safety\Exceptions\SafetyException $e) {
            $this->safetyError($e);
        }
    }

    private function service(): SocialService
    {
        $service = new SocialService(new SocialRepository(social_db()), new SocialPeople(db()), new SocialPhotoStorage(), null, new SocialCareerAchievements(career_db()), new SocialMatchReader(db()));
        $kinds = array_filter(array_map('trim', explode(',', strtolower((new Request())->header('X-Social-Kinds')))), static fn (string $k): bool => $k !== '');
        $service->setClientKinds($kinds === [] ? null : array_values($kinds));

        return $service;
    }

    private function notificationsService(): SocialNotifications
    {
        return new SocialNotifications(social_db(), new SocialPeople(db()));
    }

    private function storyService(): StoryService
    {
        $photos = new SocialPhotoStorage();
        $stories = new StoryRepository(social_db());

        return new StoryService(
            $stories,
            new SocialRepository(social_db()),
            new SocialPeople(db()),
            $photos,
            null,
            new SocialCareerAchievements(career_db()),
            new StoryCleaner($stories, new SocialMediaStorage($photos))
        );
    }

    private function cursor(Request $request): ?int
    {
        $before = $request->input('before');

        return ctype_digit($before) ? (int) $before : null;
    }

    /** @param array<string, string> $params */
    private function uuid(array $params): string
    {
        $id = strtolower((string) ($params['id'] ?? ''));
        if (!SocialPayload::isUuid($id)) {
            $this->json(['ok' => false, 'message' => 'Neplatné id.'], 422);
        }

        return $id;
    }
}
