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
    public function show(Request $request, array $params = []): void
    {
        $user = $this->pageUser();
        try {
            $engine = CareerEngine::make();
            $state = $engine->state((int) $user['id'], (string) ($params['id'] ?? ''));
            $calendar = $engine->calendar((int) $user['id'], (string) ($params['id'] ?? ''));
            $row = $engine->careerRow((int) $user['id'], (string) ($params['id'] ?? ''));
            $system = self::ladderSystem($state);
            $extra = [
                'ladder' => $engine->queries->around($row, $system, 2),
                'ladderSystem' => $system,
                'ladderFull' => $engine->queries->rankings((int) $user['id'], (string) $params['id'], $system, 1),
                'results' => $engine->queries->userResults($row),
                'news' => $engine->queries->news($row, 6),
                'pointsLog' => $engine->world->db->fetchAll(
                    'SELECT t.earned_on, t.amount, ct.name FROM career_ranking_transactions t
                     JOIN career_players p ON p.id = t.career_player_id AND p.is_user = 1
                     LEFT JOIN career_tournaments ct ON ct.id = t.career_tournament_id
                     WHERE t.career_id = ? AND t.ranking_system = ? AND t.earned_on >= ? ORDER BY t.earned_on, t.id',
                    [(int) $row['id'], $system, sprintf('%04d-01-01', (int) $row['current_season'])]
                ),
            ];
        } catch (CareerException $e) {
            app()->abort($e->status === 404 ? 404 : 500, $e->getMessage());
        }
        View::render('career.dashboard', [
            'title' => $state['career']['name'] . ' | Kariéra | Dartiqo',
            'bodyClass' => 'app-body',
            'state' => $state,
            'calendar' => $calendar,
            'section' => 'overview',
        ] + $extra + [
            'accountPhoto' => $user['avatar_path'] ?? null,
        ], 'layouts.app');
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

    /** Žebříček pro dashboard: PDC Order of Merit, dokud v něm hráč není, tak okruh, kde hraje. */
    private static function ladderSystem(array $state): string
    {
        $ranks = $state['rankings'] ?? [];
        foreach (['pdc_order_of_merit', 'protour_order_of_merit', 'challenge_tour_order_of_merit', 'development_tour_order_of_merit', 'regional_order_of_merit'] as $system) {
            if (isset($ranks[$system])) {
                return $system;
            }
        }

        return $state['player']['tour_card']['holder'] ?? false ? 'pdc_order_of_merit' : 'regional_order_of_merit';
    }

    /**
     * Podstránky kariéry (žebříčky, hráči, profil hráče, turnaj, finance, trénink, kariéra).
     *
     * @param array<string, string> $params
     */
    public function section(Request $request, array $params = []): void
    {
        $user = $this->pageUser();
        $section = (string) ($params['section'] ?? (isset($params['playerId']) ? 'player' : (isset($params['tournamentId']) ? 'tournament' : '')));
        $views = ['rankings' => 'rankings', 'players' => 'players', 'player' => 'player', 'tournament' => 'tournament', 'finance' => 'finance', 'training' => 'finance', 'career' => 'history'];
        if (!isset($views[$section])) {
            app()->abort(404);
        }
        $engine = CareerEngine::make();
        try {
            $state = $engine->state((int) $user['id'], (string) ($params['id'] ?? ''));
            $data = \App\Career\Http\CareerViews::data((int) $user['id'], (string) $params['id'], $views[$section], $request, $params);
            if ($section === 'career') {
                $row = $engine->careerRow((int) $user['id'], (string) $params['id']);
                $data['news'] = $engine->queries->news($row, 60);
                $data['achievements'] = $engine->queries->achievements($row);
            }
        } catch (CareerException $e) {
            app()->abort($e->status === 404 ? 404 : 422, $e->getMessage());
        }
        View::render('career.' . $section, [
            'title' => $state['career']['name'] . ' | Kariéra | Dartiqo',
            'bodyClass' => 'app-body',
            'state' => $state,
            'info' => $data,
            'section' => $section,
            'accountPhoto' => $user['avatar_path'] ?? null,
        ], 'layouts.app');
    }

    /** @param array<string, string> $params */
    public function training(Request $request, array $params = []): void
    {
        $userId = $this->jsonUser($request);
        CareerJson::run(static fn (): array => CareerEngine::make()->train($userId, (string) ($params['id'] ?? ''), $request->all(), CareerJson::idempotencyKey($request)));
    }

    /** @param array<string, string> $params */
    public function equipment(Request $request, array $params = []): void
    {
        $userId = $this->jsonUser($request);
        CareerJson::run(static fn (): array => CareerEngine::make()->buyEquipment($userId, (string) ($params['id'] ?? ''), $request->all(), CareerJson::idempotencyKey($request)));
    }

    /** @param array<string, string> $params */
    public function sponsor(Request $request, array $params = []): void
    {
        $userId = $this->jsonUser($request);
        CareerJson::run(static fn (): array => CareerEngine::make()->sponsor($userId, (string) ($params['id'] ?? ''), (int) ($params['sponsorId'] ?? 0), $request->all(), CareerJson::idempotencyKey($request)));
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
            'rules' => career_db()->fetchAll('SELECT * FROM pdc_rules ORDER BY rule_key, season'),
            'rankingRules' => career_db()->fetchAll('SELECT * FROM pdc_ranking_rules ORDER BY ranking_system'),
            'editions' => career_db()->fetchAll(
                'SELECT e.id, e.season, e.name, e.start_date, e.end_date, e.date_status, e.prize_fund, e.field_size, e.verification_status, t.category
                 FROM pdc_tournament_editions e JOIN pdc_tournaments t ON t.id = e.tournament_id
                 WHERE e.season = ? ORDER BY e.start_date IS NULL, e.start_date, e.name',
                [max(2026, (int) ($_GET['season'] ?? 2026))]
            ),
            'editionSeason' => max(2026, (int) ($_GET['season'] ?? 2026)),
            'players' => career_db()->fetchAll(
                'SELECT p.id, p.slug, p.first_name, p.last_name, p.country_code, p.birth_date, p.hand, p.verification_status
                 FROM pdc_players p WHERE CONCAT(p.first_name, \' \', p.last_name) LIKE ? ORDER BY p.last_name LIMIT 40',
                ['%' . addcslashes(mb_substr((string) ($_GET['player'] ?? ''), 0, 60), '%_\\') . '%']
            ),
            'playerSearch' => (string) ($_GET['player'] ?? ''),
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

    /**
     * Úprava referenčních dat adminem: pravidlo, edice turnaje, hráč. Nové kariéry je převezmou,
     * rozehrané mají vlastní kopii (ADR-6).
     *
     * @param array<string, string> $params
     */
    public function adminUpdate(Request $request, array $params = []): void
    {
        $this->requireAdmin();
        if (!auth()->verifyCsrf((string) ($_POST['_csrf'] ?? ''))) {
            app()->abort(419, 'Platnost stránky vypršela. Obnov ji a zkus to znovu.');
        }
        $id = (int) ($params['id'] ?? 0);
        $kind = (string) ($params['kind'] ?? (isset($params['code']) ? 'ranking' : ''));
        $status = 'completed';
        $message = 'Uloženo.';
        $statuses = ['verified', 'unverified', 'incomplete', 'simulated'];
        $date = static fn (string $v): ?string => \App\Career\Support\GameDate::parse($v) !== null ? $v : null;
        try {
            switch ($kind) {
                case 'rule':
                    $value = json_decode((string) ($_POST['value'] ?? ''), true);
                    if ($value === null && trim((string) ($_POST['value'] ?? '')) !== 'null') {
                        throw new CareerException('Hodnota musí být platný JSON.');
                    }
                    $verification = in_array($_POST['verification_status'] ?? '', $statuses, true) ? $_POST['verification_status'] : 'unverified';
                    career_db()->update('pdc_rules', ['value' => json_encode($value), 'verification_status' => $verification, 'notes' => mb_substr((string) ($_POST['notes'] ?? ''), 0, 500)], 'id = :rid', ['rid' => $id]);
                    break;
                case 'ranking':
                    $tiers = json_decode((string) ($_POST['tiers'] ?? ''), true);
                    if (!is_array($tiers)) {
                        throw new CareerException('Úrovně musí být JSON pole, např. ["protour","european"].');
                    }
                    $window = in_array($_POST['window_type'] ?? '', ['rolling_years', 'season'], true) ? $_POST['window_type'] : 'season';
                    career_db()->query(
                        'UPDATE pdc_ranking_rules SET window_type = ?, window_years = ?, tiers = ?, ranking_only = ? WHERE ranking_system = ?',
                        [$window, $window === 'rolling_years' ? max(1, min(5, (int) ($_POST['window_years'] ?? 1))) : null, json_encode(array_values($tiers)), !empty($_POST['ranking_only']) ? 1 : 0, (string) ($params['code'] ?? '')]
                    );
                    break;
                case 'edition':
                    $start = $date((string) ($_POST['start_date'] ?? ''));
                    $end = $date((string) ($_POST['end_date'] ?? ''));
                    if (($start === null) !== ($end === null) || ($start !== null && $end < $start)) {
                        throw new CareerException('Zadej obě data, konec nesmí být před začátkem.');
                    }
                    career_db()->update('pdc_tournament_editions', [
                        'start_date' => $start,
                        'end_date' => $end,
                        'date_status' => $start !== null ? 'admin_set' : 'not_verified',
                        'prize_fund' => is_numeric($_POST['prize_fund'] ?? null) ? (float) $_POST['prize_fund'] : null,
                        'field_size' => is_numeric($_POST['field_size'] ?? null) ? max(2, min(2048, (int) $_POST['field_size'])) : null,
                        'verification_status' => in_array($_POST['verification_status'] ?? '', ['verified', 'unverified', 'incomplete'], true) ? $_POST['verification_status'] : 'unverified',
                        'verified_at' => ($_POST['verification_status'] ?? '') === 'verified' ? gmdate('Y-m-d') : null,
                    ], 'id = :eid', ['eid' => $id]);
                    break;
                case 'player':
                    $country = strtoupper(trim((string) ($_POST['country_code'] ?? '')));
                    if ($country !== '' && career_db()->fetch('SELECT 1 FROM pdc_countries WHERE code = ?', [$country]) === null) {
                        throw new CareerException('Neznámý kód země.');
                    }
                    career_db()->update('pdc_players', [
                        'first_name' => mb_substr(trim((string) ($_POST['first_name'] ?? '')), 0, 80) ?: throw new CareerException('Jméno je povinné.'),
                        'last_name' => mb_substr(trim((string) ($_POST['last_name'] ?? '')), 0, 80) ?: throw new CareerException('Příjmení je povinné.'),
                        'country_code' => $country !== '' ? $country : null,
                        'birth_date' => $date((string) ($_POST['birth_date'] ?? '')),
                        'hand' => in_array($_POST['hand'] ?? '', ['right', 'left'], true) ? $_POST['hand'] : null,
                    ], 'id = :pid', ['pid' => $id]);
                    break;
                default:
                    app()->abort(404);
            }
        } catch (CareerException $e) {
            $status = 'failed';
            $message = $e->getMessage();
        }
        $_SESSION['career_admin_flash'] = ['status' => $status, 'message' => $message];
        app()->redirect('/app/admin/career' . (isset($_POST['_back']) && is_string($_POST['_back']) && preg_match('/^[?#][\w=&%.#-]*$/', $_POST['_back']) ? $_POST['_back'] : ''));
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
