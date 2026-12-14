<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\View;
use App\Safety\Admin\AccountActions;
use App\Safety\Admin\KeywordRepository;
use App\Safety\Admin\SettingsEditor;
use App\Safety\Admin\TrustCenter;
use App\Safety\Community\AppealService;
use App\Safety\Community\ModerationActions;
use App\Safety\Community\ReportService;
use App\Safety\Exceptions\ForbiddenException;
use App\Safety\Exceptions\SafetyException;
use App\Safety\ModerationState;
use App\Safety\SafetyShield;

/**
 * Trust & Safety Center (/app/admin/safety). Jen pro adminy (ostatním 404), CSRF u každého POST.
 * Čtení přes TrustCenter, každá změna přes služby Safety Shieldu (ty kontrolují admina znovu a auditují).
 */
final class SafetyAdminController
{
    public const TABS = [
        'overview' => 'Přehled',
        'queue' => 'Fronta',
        'reports' => 'Reporty',
        'users' => 'Hráči',
        'appeals' => 'Odvolání',
        'keywords' => 'Slovník',
        'settings' => 'Nastavení',
        'health' => 'Stav systému',
        'audit' => 'Audit',
    ];

    /** @param array<string, string> $params */
    public function index(Request $request, array $params = []): void
    {
        $this->render('overview');
    }

    /** @param array<string, string> $params */
    public function tab(Request $request, array $params = []): void
    {
        $tab = (string) ($params['tab'] ?? '');
        if (!isset(self::TABS[$tab])) {
            $this->requireAdmin();
            app()->abort(404);
        }
        $this->render($tab);
    }

    private function render(string $tab): void
    {
        $admin = $this->requireAdmin();
        $adminId = (int) $admin['id'];
        $data = [];
        $installed = TrustCenter::installedIn(social_db());
        if ($installed) {
            $shield = SafetyShield::instance();
            $center = new TrustCenter($shield);
            $g = static fn (string $key): string => is_string($_GET[$key] ?? null) ? trim((string) $_GET[$key]) : '';
            $page = max(1, (int) $g('page'));
            switch ($tab) {
                case 'overview':
                    $data['stats'] = $center->overview($g('period') ?: '7d');
                    break;
                case 'queue':
                    if ($g('job') !== '') {
                        $job = $center->jobDetail($g('job'), $adminId);
                        $data['queue'] = ['items' => $job === null ? [] : [$job], 'total' => $job === null ? 0 : 1, 'page' => 1, 'pages' => 1];
                        $data['single'] = true;
                    } else {
                        $states = array_values(array_filter((array) ($_GET['state'] ?? []), 'is_string'));
                        $data['queue'] = $center->queue(['states' => $states === [] ? TrustCenter::QUEUE_DEFAULT : $states, 'type' => $g('type'), 'severity' => $g('severity'), 'page' => $page], $adminId);
                        $data['single'] = false;
                    }
                    $data['filters'] = ['states' => array_values(array_filter((array) ($_GET['state'] ?? []), 'is_string')) ?: TrustCenter::QUEUE_DEFAULT, 'type' => $g('type'), 'severity' => $g('severity')];
                    $data['types'] = $shield->types();
                    break;
                case 'reports':
                    $data['status'] = in_array($g('status'), ['open', 'closed', 'all'], true) ? $g('status') : 'open';
                    $data['reports'] = $center->reports($data['status'], $page);
                    break;
                case 'users':
                    $data['q'] = $g('q');
                    $data['results'] = $center->searchUsers($data['q']);
                    $data['case'] = null;
                    if ($g('id') !== '') {
                        $row = $shield->main()->fetch('SELECT id FROM users WHERE public_id = ?', [$g('id')]);
                        $data['case'] = $row === null ? null : $center->userCase((int) $row['id']);
                    } elseif (count($data['results']) === 1) {
                        $data['case'] = $center->userCase((int) $data['results'][0]['id']);
                    }
                    break;
                case 'appeals':
                    $data['status'] = in_array($g('status'), ['pending', 'upheld', 'overturned'], true) ? $g('status') : 'pending';
                    $data['appeals'] = $center->appeals($data['status'], $adminId);
                    break;
                case 'keywords':
                    $data['filters'] = ['list' => $g('list'), 'language' => $g('language'), 'active' => $g('active'), 'q' => $g('q'), 'page' => $page];
                    $data['keywords'] = $center->keywords($data['filters']);
                    $data['edit'] = $g('edit') !== '' ? $shield->social()->fetch('SELECT * FROM moderation_keywords WHERE id = ?', [(int) $g('edit')]) : null;
                    break;
                case 'settings':
                    $data['rules'] = $center->rules();
                    $data['settings'] = $shield->settings()->all();
                    $data['rulesetVersion'] = $shield->settings()->rulesetVersion();
                    $data['aiConfigured'] = $shield->settings()->aiConfigured();
                    break;
                case 'health':
                    $data['health'] = $center->health();
                    break;
                case 'audit':
                    $data['filters'] = ['actor' => $g('actor'), 'action' => $g('action'), 'subject_type' => $g('subject_type'), 'subject_id' => $g('subject_id'), 'page' => $page];
                    $data['audit'] = $center->audit($data['filters']);
                    break;
            }
        }
        View::render('safety.page', [
            'title' => self::TABS[$tab] . ' | Trust & Safety Center | Dartiqo',
            'bodyClass' => 'app-body',
            'tab' => $tab,
            'tabs' => self::TABS,
            'installed' => $installed,
            'adminId' => $adminId,
            'flash' => $_SESSION['safety_admin_flash'] ?? null,
        ] + $data, 'layouts.app');
        unset($_SESSION['safety_admin_flash']);
    }

    /**
     * Soubor média obsahu jen pro admina (náhled ve frontě). Cesta jde z adaptéru, ne z URL.
     *
     * @param array<string, string> $params
     */
    public function media(Request $request, array $params = []): void
    {
        $admin = $this->requireAdmin();
        if (!TrustCenter::installedIn(social_db())) {
            app()->abort(404);
        }
        $result = (new TrustCenter(SafetyShield::instance()))->media((string) ($params['job'] ?? ''), (int) ($params['index'] ?? -1), (int) $admin['id']);
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; img-src 'self'; media-src 'self'; sandbox");
        header('X-Robots-Tag: noindex');
        if ($result['status'] === 'restricted') {
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Kritický obsah smí zobrazit jen určený recenzent (critical_reviewer_ids).';
            exit;
        }
        if ($result['status'] !== 'ok') {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Soubor nenalezen.';
            exit;
        }
        $path = (string) $result['path'];
        [$mime, $inline] = self::mediaType((string) (new \finfo(FILEINFO_MIME_TYPE))->file($path));
        // Inline jen bezpečné rastrové obrázky a videa; SVG, HTML a vše ostatní jen ke stažení (ochrana proti XSS).
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment'));
        $size = (int) filesize($path);
        $start = 0;
        $end = $size - 1;
        header('Accept-Ranges: bytes');
        header('Content-Type: ' . $mime);
        $range = (string) ($_SERVER['HTTP_RANGE'] ?? '');
        if ($size > 0 && preg_match('/^bytes=(\d*)-(\d*)$/', $range, $m) && ($m[1] !== '' || $m[2] !== '')) {
            if ($m[1] === '') {
                $start = max(0, $size - (int) $m[2]);
            } else {
                $start = (int) $m[1];
                $end = $m[2] === '' ? $end : min($end, (int) $m[2]);
            }
            if ($start > $end || $start >= $size) {
                http_response_code(416);
                header('Content-Range: bytes */' . $size);
                exit;
            }
            http_response_code(206);
            header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
        }
        header('Content-Length: ' . ($end - $start + 1));
        $fh = fopen($path, 'rb');
        if ($fh === false) {
            exit;
        }
        fseek($fh, $start);
        $left = $end - $start + 1;
        while ($left > 0 && !feof($fh)) {
            $chunk = (string) fread($fh, (int) min(65536, $left));
            echo $chunk;
            $left -= strlen($chunk);
        }
        fclose($fh);
        exit;
    }

    /** @param array<string, string> $params */
    public function jobAction(Request $request, array $params = []): void
    {
        $adminId = $this->guardPost();
        $this->attempt(function () use ($adminId, $params): string {
            $shield = SafetyShield::instance();
            $job = $shield->jobByPublicId((string) ($params['job'] ?? '')) ?? throw new \InvalidArgumentException('Job neexistuje.');
            $action = (string) ($_POST['action'] ?? '');
            if (!in_array($action, ModerationActions::ACTIONS, true)) {
                throw new \InvalidArgumentException('Neznámá akce.');
            }
            if ($action === 'retry' && !in_array($job['state'], [ModerationState::ERROR, ModerationState::PENDING], true)) {
                throw new \InvalidArgumentException('Znovu zkontrolovat jde jen obsah ve stavu ERROR nebo PENDING.');
            }
            if ($action === 'ban' && ($_POST['confirm'] ?? '') !== 'BAN') {
                throw new \InvalidArgumentException('Permanentní ban potvrď napsáním BAN.');
            }
            if (in_array($action, ['warn', 'strike', 'restrict', 'ban'], true) && (int) $job['author_id'] === $adminId) {
                throw new \InvalidArgumentException('Sám sobě sankci udělit nejde.');
            }
            (new ModerationActions($shield))->perform((int) $job['id'], $action, $adminId, [
                'note' => (string) ($_POST['note'] ?? ''),
                'reason' => (string) ($_POST['reason'] ?? ''),
                'severity' => (string) ($_POST['severity'] ?? ''),
                'hours' => (int) ($_POST['hours'] ?? 24),
                'type' => (string) ($_POST['type'] ?? ''),
                'strike' => !empty($_POST['strike']),
            ]);
            $fresh = (array) $shield->job((int) $job['id']);

            return self::ACTION_DONE[$action] . ' Stav: ' . ($fresh['state'] ?? $job['state']) . '.';
        });
    }

    private const ACTION_DONE = [
        'approve' => 'Schváleno.', 'reject' => 'Zamítnuto.', 'remove' => 'Odstraněno.', 'warn' => 'Varování uděleno.',
        'strike' => 'Strike přidán.', 'restrict' => 'Účet omezen.', 'ban' => 'Účet permanentně zablokován.',
        'escalate' => 'Eskalováno.', 'dismiss' => 'Uzavřeno bez zásahu.', 'retry' => 'Kontrola spuštěna znovu.',
    ];

    /** @param array<string, string> $params */
    public function resolveReports(Request $request, array $params = []): void
    {
        $adminId = $this->guardPost();
        $this->attempt(function () use ($adminId): string {
            $shield = SafetyShield::instance();
            $type = (string) ($_POST['content_type'] ?? '');
            $id = mb_substr((string) ($_POST['content_id'] ?? ''), 0, 64);
            $actioned = ($_POST['outcome'] ?? '') === 'actioned';
            if (!in_array($type, ReportService::TARGETS, true) || $id === '') {
                throw new \InvalidArgumentException('Neplatný obsah.');
            }
            $note = mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 500);
            $job = $shield->latest($type, $id);
            if ($job !== null && in_array($job['state'], ModerationState::HUMAN, true)) {
                // Obsah čeká na člověka: rozhodnutí o reportech je zároveň rozhodnutím o obsahu.
                (new ModerationActions($shield))->perform((int) $job['id'], $actioned ? 'remove' : 'dismiss', $adminId, ['note' => $note, 'strike' => $actioned && !empty($_POST['strike'])]);

                return $actioned ? 'Reporty uzavřeny jako opodstatněné, obsah odstraněn.' : 'Reporty zamítnuty, obsah zůstává.';
            }
            $shield->assertAdmin($adminId);
            $count = (new ReportService($shield))->resolve($type, $id, $actioned, $adminId);
            $shield->audit()->record($adminId, 'report.resolve', $type, $id, 'open', $actioned ? 'actioned' : 'dismissed', $note === '' ? null : $note, ['reports' => $count]);

            return 'Uzavřeno reportů: ' . $count . '.';
        });
    }

    /** @param array<string, string> $params */
    public function userAction(Request $request, array $params = []): void
    {
        $adminId = $this->guardPost();
        $this->attempt(function () use ($adminId, $params): string {
            $shield = SafetyShield::instance();
            $row = $shield->main()->fetch('SELECT id FROM users WHERE public_id = ?', [(string) ($params['id'] ?? '')]) ?? throw new \InvalidArgumentException('Hráč neexistuje.');

            return (new AccountActions($shield))->perform((int) $row['id'], (string) ($params['op'] ?? ''), $_POST, $adminId);
        });
    }

    /** @param array<string, string> $params */
    public function appeal(Request $request, array $params = []): void
    {
        $adminId = $this->guardPost();
        $this->attempt(function () use ($adminId, $params): string {
            $overturn = ($_POST['decision'] ?? '') === 'overturn';
            if (!in_array($_POST['decision'] ?? '', ['overturn', 'uphold'], true)) {
                throw new \InvalidArgumentException('Vyber rozhodnutí.');
            }
            $note = trim((string) ($_POST['note'] ?? ''));
            if (mb_strlen($note) < 3) {
                throw new \InvalidArgumentException('K rozhodnutí o odvolání napiš krátké odůvodnění.');
            }
            (new AppealService(SafetyShield::instance()))->resolve((int) ($params['id'] ?? 0), $overturn, $adminId, $note);

            return $overturn ? 'Odvolání uznáno, původní rozhodnutí zrušeno.' : 'Původní rozhodnutí potvrzeno.';
        });
    }

    /** @param array<string, string> $params */
    public function keywordSave(Request $request, array $params = []): void
    {
        $adminId = $this->guardPost();
        $this->attempt(function () use ($adminId): string {
            $repo = new KeywordRepository(SafetyShield::instance());
            $id = (int) ($_POST['id'] ?? 0);
            if ($id > 0) {
                $repo->update($id, $_POST, $adminId);

                return 'Výraz upraven.';
            }
            $repo->create($_POST, $adminId);

            return 'Výraz přidán.';
        });
    }

    /** @param array<string, string> $params */
    public function keywordOp(Request $request, array $params = []): void
    {
        $adminId = $this->guardPost();
        $this->attempt(function () use ($adminId, $params): string {
            $repo = new KeywordRepository(SafetyShield::instance());
            $id = (int) ($params['id'] ?? 0);
            switch ((string) ($params['op'] ?? '')) {
                case 'toggle':
                    $active = !empty($_POST['active']);
                    $repo->setActive($id, $active, $adminId);

                    return $active ? 'Výraz zapnut.' : 'Výraz vypnut.';
                case 'delete':
                    $repo->delete($id, $adminId);

                    return 'Výraz smazán.';
            }
            throw new \InvalidArgumentException('Neznámá akce.');
        });
    }

    /** @param array<string, string> $params */
    public function rule(Request $request, array $params = []): void
    {
        $adminId = $this->guardPost();
        $this->attempt(function () use ($adminId): string {
            $changed = (new SettingsEditor(SafetyShield::instance()))->updateRule((string) ($_POST['category'] ?? ''), $_POST, $adminId);

            return $changed ? 'Pravidlo uloženo.' : 'Beze změny.';
        });
    }

    /** @param array<string, string> $params */
    public function settings(Request $request, array $params = []): void
    {
        $adminId = $this->guardPost();
        $this->attempt(function () use ($adminId): string {
            $keys = array_values(array_filter(explode(',', (string) ($_POST['_keys'] ?? '')), static fn (string $k): bool => $k !== ''));
            if ($keys === []) {
                throw new \InvalidArgumentException('Formulář neobsahuje žádné nastavení.');
            }
            $changed = (new SettingsEditor(SafetyShield::instance()))->update($keys, $_POST, $adminId);

            return $changed === [] ? 'Beze změny.' : 'Uloženo: ' . implode(', ', $changed) . '.';
        });
    }

    /** /app/admin: vstup do administrace. */
    public function home(): never
    {
        $this->requireAdmin();
        app()->redirect('/app/admin/safety');
    }

    // ------------------------------------------------------------------ Pomocné

    /** @return array<string, mixed> */
    private function requireAdmin(): array
    {
        $user = auth()->user() ?? app()->redirect('/login');
        if (($user['role'] ?? '') !== 'admin' || ($user['status'] ?? 'active') !== 'active') {
            app()->abort(404);
        }

        return $user;
    }

    private function guardPost(): int
    {
        $user = $this->requireAdmin();
        if (!auth()->verifyCsrf((string) ($_POST['_csrf'] ?? ''))) {
            app()->abort(419, 'Platnost stránky vypršela. Obnov ji a zkus to znovu.');
        }
        if (!TrustCenter::installedIn(social_db())) {
            app()->abort(503, 'Safety Shield není v databázi nainstalovaný (php scripts/social-migrate.php).');
        }

        return (int) $user['id'];
    }

    /** Provede akci, uloží výsledek do flash zprávy a vrátí admina zpět na stránku, odkud přišel. */
    private function attempt(callable $action): never
    {
        try {
            $_SESSION['safety_admin_flash'] = ['status' => 'completed', 'message' => (string) $action()];
        } catch (ForbiddenException) {
            app()->abort(404);
        } catch (\InvalidArgumentException|\LogicException|SafetyException $e) {
            $_SESSION['safety_admin_flash'] = ['status' => 'failed', 'message' => $e->getMessage()];
        } catch (\Throwable $e) {
            error_log('Trust & Safety Center: ' . get_class($e) . ': ' . $e->getMessage());
            $_SESSION['safety_admin_flash'] = ['status' => 'failed', 'message' => 'Akce se nepovedla. Zkus to znovu, případně se podívej do logu serveru.'];
        }
        $back = is_string($_POST['_back'] ?? null) ? (string) $_POST['_back'] : '';
        app()->redirect(self::safeBack($back));
    }

    /** Typy médií, které se smí vydat inline (bez skriptovatelných formátů jako SVG). */
    public const INLINE_MEDIA = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'video/mp4', 'video/webm', 'video/quicktime'];

    /** @return array{0: string, 1: bool} Content-Type a zda jde vydat inline */
    public static function mediaType(string $mime): array
    {
        $mime = strtolower(trim($mime));

        return in_array($mime, self::INLINE_MEDIA, true) ? [$mime, true] : ['application/octet-stream', false];
    }

    /** Návrat jen na stránky Trust & Safety Center (žádné otevřené přesměrování). */
    public static function safeBack(string $back): string
    {
        return preg_match('~^/app/admin/safety(?:/[a-z]+)?(?:\?[\w=&%.,:+\[\]-]*)?(?:#[\w-]*)?$~', $back) ? $back : '/app/admin/safety';
    }
}
