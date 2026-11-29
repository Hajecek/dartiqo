<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Career\CareerEngine;
use App\Career\Http\CareerJson;
use App\Career\Import\PdcDataImporter;
use App\Career\Support\CareerDiagnostics;
use App\Career\Support\CareerException;
use App\Career\Support\CareerInput;
use App\Core\Request;
use App\Core\View;

/** Career Hub, dashboard a Career Administration na webu. Přihlášení přes stávající session Dartiqo. */
final class CareerController
{
    /** @param array<string, string> $params */
    public function hub(Request $request, array $params = []): void
    {
        $user = $this->pageUser();
        View::render('career.hub', [
            'title' => 'Kariéra | Dartiqo',
            'bodyClass' => 'app-body',
            'careers' => CareerEngine::make()->list((int) $user['id']),
            'isAdmin' => ($user['role'] ?? '') === 'admin',
        ], 'layouts.app');
    }

    /** @param array<string, string> $params */
    public function create(Request $request, array $params = []): void
    {
        $this->pageUser();
        View::render('career.new', [
            'title' => 'Nová kariéra | Dartiqo',
            'bodyClass' => 'app-body',
            'seasons' => range(CareerInput::MIN_SEASON, CareerInput::MIN_SEASON + 4),
            'referenceSeasons' => array_map('intval', array_column(career_db()->fetchAll('SELECT DISTINCT season FROM pdc_tournament_editions ORDER BY season'), 'season')),
        ], 'layouts.app');
    }

    /** @param array<string, string> $params */
    public function show(Request $request, array $params = []): void
    {
        $user = $this->pageUser();
        try {
            $engine = CareerEngine::make();
            $state = $engine->state((int) $user['id'], (string) ($params['id'] ?? ''));
            $calendar = $engine->calendar((int) $user['id'], (string) ($params['id'] ?? ''));
        } catch (CareerException $e) {
            app()->abort($e->status === 404 ? 404 : 500, $e->getMessage());
        }
        View::render('career.dashboard', [
            'title' => $state['career']['name'] . ' | Kariéra | Dartiqo',
            'bodyClass' => 'app-body',
            'state' => $state,
            'calendar' => $calendar,
            'accountPhoto' => $user['avatar_path'] ?? null,
        ], 'layouts.app');
    }

    /** @param array<string, string> $params */
    public function store(Request $request, array $params = []): void
    {
        $userId = $this->jsonUser($request);
        CareerJson::run(static function () use ($request, $userId): array {
            $raw = $request->all();
            $raw['idempotency_key'] = CareerJson::idempotencyKey($request);
            $created = CareerEngine::make()->create($userId, $raw);

            return $created + ['redirect' => url('/app/career/' . $created['id'])];
        });
    }

    /** @param array<string, string> $params */
    public function state(Request $request, array $params = []): void
    {
        $userId = $this->jsonUser($request, false);
        CareerJson::run(static fn (): array => ['state' => CareerEngine::make()->state($userId, (string) ($params['id'] ?? ''))]);
    }

    /** @param array<string, string> $params */
    public function advance(Request $request, array $params = []): void
    {
        $userId = $this->jsonUser($request);
        CareerJson::run(static fn (): array => CareerEngine::make()->advance($userId, (string) ($params['id'] ?? ''), $request->all(), CareerJson::idempotencyKey($request)));
    }

    /** @param array<string, string> $params */
    public function decide(Request $request, array $params = []): void
    {
        $userId = $this->jsonUser($request);
        CareerJson::run(static fn (): array => CareerEngine::make()->decide($userId, (string) ($params['id'] ?? ''), (int) ($params['eventId'] ?? 0), $request->all(), CareerJson::idempotencyKey($request)));
    }

    /** @param array<string, string> $params */
    public function rename(Request $request, array $params = []): void
    {
        $userId = $this->jsonUser($request);
        CareerJson::run(static fn (): array => CareerEngine::make()->rename($userId, (string) ($params['id'] ?? ''), $request->all(), CareerJson::idempotencyKey($request)));
    }

    /** @param array<string, string> $params */
    public function destroy(Request $request, array $params = []): void
    {
        $userId = $this->jsonUser($request);
        CareerJson::run(static fn (): array => CareerEngine::make()->delete($userId, (string) ($params['id'] ?? ''), CareerJson::idempotencyKey($request)) + ['redirect' => url('/app/career')]);
    }

    // ───────────── Career Administration ─────────────

    /** @param array<string, string> $params */
    public function admin(Request $request, array $params = []): void
    {
        $this->requireAdmin();
        $importer = new PdcDataImporter(career_db());
        View::render('career.admin', [
            'title' => 'Career Administration | Dartiqo',
            'bodyClass' => 'app-body',
            'batches' => career_db()->fetchAll(
                'SELECT b.*, s.code AS source_code FROM pdc_import_batches b LEFT JOIN pdc_data_sources s ON s.id = b.source_id ORDER BY b.id DESC LIMIT 25'
            ),
            'errors' => career_db()->fetchAll(
                'SELECT e.* FROM pdc_import_errors e WHERE e.batch_id = (SELECT MAX(id) FROM pdc_import_batches WHERE error_count > 0 OR warning_count > 0) ORDER BY e.severity, e.id LIMIT 100'
            ),
            'completeness' => $importer->completeness(),
            'reference' => career_db()->fetch(
                'SELECT (SELECT COUNT(*) FROM pdc_players) AS players,
                        (SELECT COUNT(*) FROM pdc_players p WHERE NOT EXISTS (SELECT 1 FROM pdc_player_statistics s WHERE s.player_id = p.id)) AS players_without_stats,
                        (SELECT COUNT(*) FROM pdc_tournaments) AS tournaments,
                        (SELECT COUNT(*) FROM pdc_tour_card_holders) AS tour_cards,
                        (SELECT COUNT(*) FROM pdc_data_sources) AS sources'
            ),
            'diagnostics' => (new CareerDiagnostics(career_db(), db()))->overview(),
            'migrations' => career_db()->fetchAll('SELECT name, applied_at FROM career_schema_migrations ORDER BY name'),
            'flash' => $_SESSION['career_admin_flash'] ?? null,
        ], 'layouts.app');
        unset($_SESSION['career_admin_flash']);
    }

    /** @param array<string, string> $params */
    public function import(Request $request, array $params = []): void
    {
        $user = $this->requireAdmin();
        if (!auth()->verifyCsrf((string) ($_POST['_csrf'] ?? ''))) {
            app()->abort(419, 'Platnost stránky vypršela. Obnov ji a zkus to znovu.');
        }
        $file = $_FILES['dataset'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
            $_SESSION['career_admin_flash'] = ['status' => 'failed', 'message' => 'Vyber JSON soubor.'];
            app()->redirect('/app/admin/career');
        }
        $name = preg_replace('/[^A-Za-z0-9._-]/', '_', basename((string) $file['name'])) ?: 'upload.json';
        $result = (new PdcDataImporter(career_db()))->importFile((string) $file['tmp_name'], !empty($_POST['dry_run']), (int) $user['id'], $name);
        $_SESSION['career_admin_flash'] = [
            'status' => $result['status'],
            'message' => $name . ': ' . $result['status'] . ' (' . count($result['errors']) . ' chyb, ' . count($result['warnings']) . ' varování)',
        ];
        app()->redirect('/app/admin/career');
    }

    // ───────────── pomocné ─────────────

    /** @return array<string, mixed> */
    private function pageUser(): array
    {
        return auth()->user() ?? app()->redirect('/login');
    }

    /** @return array<string, mixed> */
    private function requireAdmin(): array
    {
        $user = $this->pageUser();
        if (($user['role'] ?? '') !== 'admin') {
            app()->abort(404);
        }

        return $user;
    }

    private function jsonUser(Request $request, bool $mutation = true): int
    {
        $user = auth()->user();
        if ($user === null) {
            CareerJson::send(['ok' => false, 'error' => 'unauthenticated', 'message' => 'Přihlášení vypršelo. Přihlas se znovu.'], 401);
        }
        if ($mutation && !auth()->verifyCsrf($request->header('X-CSRF-Token'))) {
            CareerJson::send(['ok' => false, 'error' => 'csrf', 'message' => 'Platnost stránky vypršela. Obnov ji a zkus to znovu.'], 419);
        }

        return (int) $user['id'];
    }
}
