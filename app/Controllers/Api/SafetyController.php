<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Safety\Community\AppealService;
use App\Safety\Community\BlockService;
use App\Safety\Community\ReportService;
use App\Safety\Exceptions\SafetyException;
use App\Safety\SafetyShield;
use App\Social\SocialPeople;
use InvalidArgumentException;

/**
 * Safety Shield pro aplikaci: stav kontroly vlastního obsahu, odvolání, nahlášení,
 * blokování a skrytí obsahu, přehled vlastních strikes a sankcí.
 * Odpovědi nikdy neobsahují skóre AI, prahy ani nalezené výrazy.
 */
final class SafetyController extends ApiController
{
    /** Typy, jejichž stav smí autor sledovat; profilové typy mají id = vlastní účet. */
    private const OWN_TYPES = ['post', 'comment', 'story', 'bio', 'profile_name', 'avatar'];
    private const PROFILE_TYPES = ['bio', 'profile_name', 'avatar'];

    /**
     * Stav kontroly vlastního obsahu. Aplikace se ptá, dokud stav není konečný;
     * čekající kontrola se při dotazu rovnou zpracuje (funguje i bez workeru).
     *
     * @param array<string, string> $params
     */
    public function content(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $userId = (int) $user['id'];
        $type = (string) ($params['type'] ?? '');
        if (!in_array($type, self::OWN_TYPES, true)) {
            $this->json(['ok' => false, 'message' => 'Neznámý typ obsahu.'], 422);
        }
        $id = in_array($type, self::PROFILE_TYPES, true) ? (string) $userId : mb_substr((string) ($params['id'] ?? ''), 0, 64);
        $shield = SafetyShield::instance();
        // Cizí obsah: stejná odpověď jako neexistující, ať se nedá zjišťovat stav cizích příspěvků.
        if ($shield->adapter($type)->authorOf($id) !== $userId) {
            $this->json(['ok' => false, 'message' => 'Obsah neexistuje.'], 404);
        }
        $shield->status($type, $id);

        $this->json(['ok' => true, 'moderation' => $shield->presentFor($type, $id)]);
    }

    /** Odvolání proti rozhodnutí o obsahu (jobId) nebo proti sankci (restrictionId). @param array<string, string> $params */
    public function appeal(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $body = $request->all();
        $statement = is_string($body['statement'] ?? null) ? $body['statement'] : '';
        $this->guard(function () use ($user, $body, $statement): array {
            $service = new AppealService(SafetyShield::instance());
            if (is_string($body['jobId'] ?? null) && $body['jobId'] !== '') {
                return ['ok' => true, 'appeal' => $service->appealJob((int) $user['id'], $body['jobId'], $statement)];
            }
            if (is_string($body['restrictionId'] ?? null) && $body['restrictionId'] !== '') {
                return ['ok' => true, 'appeal' => $service->appealRestriction((int) $user['id'], $body['restrictionId'], $statement)];
            }
            throw new InvalidArgumentException('Chybí rozhodnutí, proti kterému se odvoláváš.');
        });
    }

    /** Můj stav: aktivní strikes, sankce, historie a odvolání. @param array<string, string> $params */
    public function me(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $userId = (int) $user['id'];
        $shield = SafetyShield::instance();
        $db = $shield->social();
        $standing = $shield->strikes()->standing($userId);
        $appealed = [];
        foreach ($db->fetchAll('SELECT restriction_id, status FROM moderation_appeals WHERE user_id = ? AND restriction_id IS NOT NULL', [$userId]) as $row) {
            $appealed[(int) $row['restriction_id']] = (string) $row['status'];
        }
        $ids = [];
        foreach ($db->fetchAll('SELECT id, public_id FROM user_restrictions WHERE user_id = ?', [$userId]) as $row) {
            $ids[(string) $row['public_id']] = (int) $row['id'];
        }

        $this->json([
            'ok' => true,
            'activeStrikes' => $standing['active_strikes'],
            'restrictions' => array_map(static fn (array $r): array => [
                'id' => (string) $r['public_id'],
                'type' => (string) $r['type'],
                'reason' => (string) $r['reason'],
                'startsAt' => self::iso($r['starts_at']),
                'endsAt' => self::iso($r['ends_at']),
                'appeal' => $appealed[$ids[(string) $r['public_id']] ?? 0] ?? null,
                'canAppeal' => !isset($appealed[$ids[(string) $r['public_id']] ?? 0]) && in_array((string) $r['type'], ['publish_ban', 'account_review', 'suspension'], true),
            ], $standing['restrictions']),
            'strikes' => array_map(static fn (array $s): array => [
                'category' => (string) $s['category'],
                'status' => (string) $s['status'],
                'createdAt' => self::iso($s['created_at']),
                'expiresAt' => self::iso($s['expires_at']),
            ], $db->fetchAll('SELECT category, status, created_at, expires_at FROM user_strikes WHERE user_id = ? ORDER BY id DESC LIMIT 50', [$userId])),
            // Co by přinesl další prohřešek a za jak dlouho prohřešky vyprší.
            'nextSanction' => $shield->strikes()->nextSanction($userId),
            'strikeExpiryDays' => max(1, (int) $shield->settings()->int('strike_expiry_days')),
            'appeals' => array_map(static fn (array $a): array => [
                'id' => (string) $a['public_id'],
                'status' => (string) $a['status'],
                'createdAt' => self::iso($a['created_at']),
                'resolvedAt' => self::iso($a['resolved_at']),
            ], $db->fetchAll('SELECT public_id, status, created_at, resolved_at FROM moderation_appeals WHERE user_id = ? ORDER BY id DESC LIMIT 50', [$userId])),
        ]);
    }

    /** Nahlášení příspěvku, komentáře, Story nebo profilu. @param array<string, string> $params */
    public function report(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $body = $request->all();
        $this->guard(static function () use ($user, $body): array {
            $type = is_string($body['targetType'] ?? null) ? $body['targetType'] : '';
            $target = is_string($body['targetId'] ?? null) ? mb_substr($body['targetId'], 0, 64) : '';
            if ($type === 'profile') {
                // Profil se hlásí podle veřejného id; interní id se ven neposílá.
                $row = db()->fetch('SELECT id FROM users WHERE public_id = ?', [$target]);
                if ($row === null) {
                    throw new InvalidArgumentException('Hráč neexistuje.');
                }
                $target = (string) $row['id'];
            }
            $result = (new ReportService(SafetyShield::instance()))->report(
                (int) $user['id'],
                $type,
                $target,
                is_string($body['reason'] ?? null) ? $body['reason'] : '',
                is_string($body['note'] ?? null) ? $body['note'] : ''
            );

            return ['ok' => true, 'report' => $result];
        });
    }

    /** Moje nahlášení a jejich stav. @param array<string, string> $params */
    public function reports(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->json(['ok' => true, 'reports' => (new ReportService(SafetyShield::instance()))->mine((int) $user['id'])]);
    }

    /** @param array<string, string> $params */
    public function block(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->guard(function () use ($user, $params): array {
            $this->blockService()->block((int) $user['id'], (string) ($params['publicId'] ?? ''));

            return ['ok' => true, 'blocked' => true];
        });
    }

    /** @param array<string, string> $params */
    public function unblock(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->guard(function () use ($user, $params): array {
            $this->blockService()->unblock((int) $user['id'], (string) ($params['publicId'] ?? ''));

            return ['ok' => true, 'blocked' => false];
        });
    }

    /** Seznam hráčů, které jsem zablokoval. @param array<string, string> $params */
    public function blocks(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $ids = $this->blockService()->blockedBy((int) $user['id']);
        $people = (new SocialPeople(db()))->users($ids);

        $this->json(['ok' => true, 'users' => array_values(array_filter(array_map(static fn (int $id) => $people[$id] ?? null, $ids)))]);
    }

    /** Skrytí jednoho obsahu jen pro mě. @param array<string, string> $params */
    public function hide(Request $request, array $params = []): void
    {
        $this->toggleHidden($request, true);
    }

    /** @param array<string, string> $params */
    public function unhide(Request $request, array $params = []): void
    {
        $this->toggleHidden($request, false);
    }

    /** Pravidla komunity a kontakty (aplikace je zobrazí i offline z mezipaměti). @param array<string, string> $params */
    public function guidelines(Request $request, array $params = []): void
    {
        $settings = SafetyShield::instance()->settings();

        $this->json([
            'ok' => true,
            'contactEmail' => (string) $settings->get('contact_email'),
            'urls' => [
                'guidelines' => self::absoluteUrl('/community-guidelines'),
                'terms' => self::absoluteUrl('/terms'),
                'privacy' => self::absoluteUrl('/privacy'),
            ],
            'automatedModeration' => [
                'enabled' => true,
                'externalProvider' => $settings->aiConfigured() ? 'OpenAI Moderation API' : null,
            ],
            'reportReasons' => ReportService::REASONS,
        ]);
    }

    private function toggleHidden(Request $request, bool $hide): void
    {
        $user = $this->requireUser($request);
        $body = $request->all();
        $this->guard(function () use ($user, $body, $hide): array {
            $type = is_string($body['targetType'] ?? null) ? $body['targetType'] : '';
            $id = is_string($body['targetId'] ?? null) ? $body['targetId'] : '';
            if ($id === '') {
                throw new InvalidArgumentException('Chybí obsah.');
            }
            $hide ? $this->blockService()->hide((int) $user['id'], $type, $id) : $this->blockService()->unhide((int) $user['id'], $type, $id);

            return ['ok' => true, 'hidden' => $hide];
        });
    }

    private function blockService(): BlockService
    {
        return new BlockService(social_db(), db());
    }

    private function guard(callable $action): never
    {
        try {
            $this->json($action());
        } catch (SafetyException $e) {
            $this->safetyError($e);
        } catch (InvalidArgumentException $e) {
            $this->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /**
     * Absolutní adresa pro aplikaci (otevře ji v Safari). APP_URL má přednost (produkce);
     * jinak schéma a host požadavku, host jen z povolených znaků.
     */
    private static function absoluteUrl(string $path): string
    {
        $base = rtrim((string) (getenv('APP_URL') ?: ''), '/');
        if ($base === '') {
            $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
            if (preg_match('/^[A-Za-z0-9.-]+(:[0-9]{1,5})?$/', $host) !== 1) {
                $host = 'localhost';
            }
            $https = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
            $base = ($https ? 'https' : 'http') . '://' . $host;

            return $base . url($path);
        }

        return $base . $path;
    }

    private static function iso(mixed $utc): ?string
    {
        return $utc === null ? null : gmdate('Y-m-d\TH:i:s\Z', (int) strtotime((string) $utc . ' UTC'));
    }
}
