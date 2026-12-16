<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\View;
use App\Tournaments\Admin\RadarAdmin;
use App\Tournaments\Community\Claims;
use App\Tournaments\Radar\JobRunner;
use App\Tournaments\TournamentHub;
use App\Tournaments\TournamentSettings;

/**
 * Tournament Radar Control Center (/app/admin/tournaments). Jen admin (ostatním 404), CSRF u každého POST,
 * každý zásah se zapisuje do auditu Tournament Hubu.
 */
final class TournamentAdminController
{
    public const TABS = [
        'overview' => 'Přehled',
        'tournaments' => 'Turnaje',
        'review' => 'Ke kontrole',
        'sources' => 'Zdroje',
        'providers' => 'Providery',
        'queries' => 'Dotazy',
        'claims' => 'Organizátoři',
        'logs' => 'Logy a náklady',
        'settings' => 'Nastavení',
    ];

    public function index(Request $request, array $params = []): void
    {
        $this->render('overview');
    }

    public function tab(Request $request, array $params = []): void
    {
        $tab = (string) ($params['tab'] ?? '');
        if (!isset(self::TABS[$tab])) {
            app()->abort(404);
        }
        $this->render($tab);
    }

    public function show(Request $request, array $params = []): void
    {
        $this->requireAdmin();
        $hub = $this->hub();
        try {
            $data = (new RadarAdmin($hub))->tournament((int) ($params['id'] ?? 0));
        } catch (\InvalidArgumentException) {
            app()->abort(404);
        }
        $this->view('tournament', $data + ['tab' => 'tournaments']);
    }

    public function create(Request $request, array $params = []): void
    {
        $this->requireAdmin();
        $this->view('create', ['tab' => 'tournaments']);
    }

    /** GET /app/admin/tournaments/export?format=csv|json&… */
    public function export(Request $request, array $params = []): never
    {
        $admin = $this->requireAdmin();
        $ra = new RadarAdmin($this->hub());
        $rows = $ra->export($_GET);
        $this->hub()->audit->record((int) $admin['id'], 'export', 'tournament', null, count($rows) . ' řádků');
        $name = 'dartiqo-turnaje-' . date('Y-m-d');
        if (($_GET['format'] ?? 'csv') === 'json') {
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $name . '.json"');
            echo json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            exit;
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $name . '.csv"');
        echo RadarAdmin::csv($rows);
        exit;
    }

    /** POST /app/admin/tournaments/action/{op} — všechny zásahy jedním vstupem. */
    public function action(Request $request, array $params = []): never
    {
        $adminId = $this->guardPost();
        $op = (string) ($params['op'] ?? '');
        $ra = new RadarAdmin($this->hub());
        $p = $_POST;
        $int = static fn (string $k): int => (int) ($p[$k] ?? 0);
        $str = static fn (string $k): string => is_string($p[$k] ?? null) ? trim((string) $p[$k]) : '';
        $this->attempt(function () use ($op, $ra, $adminId, $p, $int, $str): string {
            switch ($op) {
                case 'job':
                    $job = $str('job');
                    $out = $ra->launch($adminId, $job);
                    $label = JobRunner::JOBS[$job]['label'] ?? $job;

                    return $out['background'] ? $label . ': spuštěno na pozadí. Výsledek uvidíš v Logy a náklady.'
                        : $label . ': ' . $out['status'] . ' – ' . self::summary($out['result'] ?? []);
                case 'pause':
                    $ra->pause($adminId, true);

                    return 'Radar je pozastavený. CRON úlohy (kromě údržby) se nespouští.';
                case 'resume':
                    $ra->pause($adminId, false);

                    return 'Radar znovu běží.';
                case 'status':
                    $ra->setStatus($adminId, $int('id'), $str('status'), $str('reason') ?: null);

                    return 'Stav turnaje změněn.';
                case 'reverify':
                    $out = $ra->reverify($adminId, $int('id'));

                    return 'Ověření: ' . ($out['decision'] ?? '?') . ' (skóre ' . ($out['score'] ?? '?') . ').';
                case 'edit':
                    $in = is_array($p['t'] ?? null) ? $p['t'] : [];
                    $changed = $ra->edit($adminId, $int('id'), $in);

                    return $changed === [] ? 'Beze změny.' : 'Uloženo a zamčeno: ' . implode(', ', $changed) . '.';
                case 'unlock':
                    $ra->unlock($adminId, $int('id'), array_values(array_filter((array) ($p['fields'] ?? []), 'is_string')));

                    return 'Pole odemčena, import je smí aktualizovat.';
                case 'create':
                    $in = is_array($p['t'] ?? null) ? $p['t'] : [];
                    $out = $ra->create($adminId, $in);
                    if ($out['tournament_id'] !== null) {
                        $_SESSION['tr_admin_redirect'] = '/app/admin/tournaments/t/' . $out['tournament_id'];
                    }

                    return 'Import: ' . $out['outcome'] . ' – ' . $out['message'];
                case 'merge':
                    $ra->merge($adminId, $int('keep'), $int('drop'));

                    return 'Turnaje sloučeny (#' . $int('drop') . ' → #' . $int('keep') . ').';
                case 'duplicate':
                    $ra->duplicate($adminId, $int('candidate'), $str('decision'), $int('keep') ?: null);

                    return $str('decision') === 'distinct' ? 'Označeno jako různé turnaje.' : 'Turnaje sloučeny.';
                case 'conflict':
                    $ra->conflict($adminId, $int('change'), $str('decision') === 'accept');

                    return 'Konflikt vyřízen.';
                case 'report':
                    $ra->report($adminId, $int('report'), $str('decision') === 'resolve');

                    return 'Hlášení vyřízeno.';
                case 'claim':
                    (new Claims($this->hub()))->decide($adminId, $int('claim'), $str('decision') === 'approve', $str('note') ?: null);

                    return $str('decision') === 'approve' ? 'Organizátor ověřen – může turnaj spravovat.' : 'Žádost zamítnuta.';
                case 'source_add':
                    $ra->addSource($adminId, $str('name'), $str('url'), $str('kind'), $int('trust') ?: 50);

                    return 'Zdroj přidán (čeká na ověření – Refresh Sources nebo Ověřit).';
                case 'source_status':
                    $ra->sourceStatus($adminId, $int('source'), $str('status'));

                    return 'Stav zdroje změněn.';
                case 'source_trust':
                    $ra->sourceTrust($adminId, $int('source'), $int('trust'));

                    return 'Důvěryhodnost uložena.';
                case 'source_verify':
                    return 'Ověření zdroje: ' . self::summary($ra->verifySource($adminId, $int('source')));
                case 'source_scan':
                    return 'Skenování zdroje: ' . self::summary($ra->scanSource($adminId, $int('source')));
                case 'provider':
                    $ra->provider($adminId, $str('key'), $str('on') === '1');

                    return 'Provider ' . $str('key') . ($str('on') === '1' ? ' zapnut.' : ' vypnut.');
                case 'provider_config':
                    $ra->providerConfig($adminId, $str('key'), $str('config'));

                    return 'Konfigurace uložena.';
                case 'query_add':
                    $ra->addQuery($adminId, $str('query'), $str('channel'), $str('country') ?: null, $int('priority') ?: 80);

                    return 'Dotaz přidán, poběží přednostně.';
                case 'query_toggle':
                    $ra->queryActive($adminId, $int('query'), $str('on') === '1');

                    return 'Dotaz upraven.';
                case 'queue_retry':
                    return 'Vráceno do fronty: ' . $ra->retryFailed($adminId) . ' položek.';
                case 'settings':
                    $changed = $ra->saveSettings($adminId, $p);

                    return $changed === [] ? 'Beze změny.' : 'Uloženo: ' . implode(', ', $changed) . '.';
                default:
                    throw new \InvalidArgumentException('Neznámá akce.');
            }
        });
    }

    /** @param array<string, mixed> $r */
    private static function summary(array $r): string
    {
        $parts = [];
        foreach ($r as $k => $v) {
            if (is_scalar($v)) {
                $parts[] = $k . ': ' . (is_bool($v) ? ($v ? 'ano' : 'ne') : $v);
            } elseif (is_array($v) && $v !== [] && array_is_list($v) === false) {
                $parts[] = $k . ': ' . mb_substr(json_encode($v, JSON_UNESCAPED_UNICODE) ?: '', 0, 160);
            }
        }

        return $parts === [] ? 'hotovo' : implode(', ', array_slice($parts, 0, 10));
    }

    private function render(string $tab): void
    {
        $this->requireAdmin();
        $hub = $this->hub();
        $ra = new RadarAdmin($hub);
        $db = $hub->db;
        $g = static fn (string $k): string => is_string($_GET[$k] ?? null) ? trim((string) $_GET[$k]) : '';
        $data = ['tab' => $tab];
        switch ($tab) {
            case 'overview':
                $data['d'] = $ra->dashboard();
                break;
            case 'tournaments':
                $data['filters'] = ['status' => $g('status'), 'type' => $g('type'), 'country' => $g('country'), 'when' => $g('when'), 'q' => $g('q'), 'sort' => $g('sort'), 'conflict' => $g('conflict'), 'test' => $g('test'), 'page' => max(1, (int) $g('page'))];
                $data['list'] = $ra->tournaments($data['filters']);
                break;
            case 'review':
                $data['pending'] = $db->fetchAll("SELECT * FROM tournaments WHERE status = 'pending_review' AND is_test = 0 ORDER BY start_date IS NULL, start_date LIMIT 60");
                $data['duplicates'] = $db->fetchAll("SELECT d.*, a.title a_title, a.start_date a_date, a.start_time a_time, a.city a_city, a.venue_name a_venue, a.status a_status, a.primary_source_url a_url, b.title b_title, b.start_date b_date, b.start_time b_time, b.city b_city, b.venue_name b_venue, b.status b_status, b.primary_source_url b_url FROM tournament_duplicate_candidates d JOIN tournaments a ON a.id = d.tournament_id JOIN tournaments b ON b.id = d.other_id WHERE d.status = 'open' ORDER BY d.score DESC LIMIT 40");
                $data['conflicts'] = $db->fetchAll("SELECT c.*, t.title FROM tournament_change_history c JOIN tournaments t ON t.id = c.tournament_id WHERE c.state = 'conflict' ORDER BY c.id DESC LIMIT 60");
                $data['reports'] = $db->fetchAll("SELECT r.*, t.title, t.uuid FROM tournament_reports r JOIN tournaments t ON t.id = r.tournament_id WHERE r.status = 'open' ORDER BY r.id DESC LIMIT 60");
                break;
            case 'sources':
                $data['sources'] = $db->fetchAll('SELECT * FROM tournament_sources ORDER BY FIELD(status, "active", "pending", "failed", "paused", "blocked"), trust DESC, id LIMIT 300');
                break;
            case 'providers':
                $list = [];
                foreach ($hub->providers->all() as $key => $p) {
                    $list[] = ['key' => $key, 'label' => $p->label(), 'description' => $p->description(), 'paid' => $p->paid(), 'enabled' => $hub->providers->enabled($key),
                        'usable' => $hub->providers->usable($key), 'reason' => $p->unavailableReason(), 'config' => $hub->providers->config($key)];
                }
                $data['providers'] = $list;
                break;
            case 'queries':
                $data['queries'] = $db->fetchAll('SELECT * FROM tournament_search_queries ORDER BY origin = "custom" DESC, last_run_at IS NOT NULL, last_run_at DESC, priority DESC LIMIT 200');
                $data['queryStats'] = $db->fetchAll('SELECT channel, COUNT(*) n, SUM(active) active, SUM(runs > 0) ran FROM tournament_search_queries GROUP BY channel');
                break;
            case 'claims':
                $data['claims'] = $db->fetchAll("SELECT c.*, t.title, t.start_date, t.city FROM tournament_claim_requests c JOIN tournaments t ON t.id = c.tournament_id ORDER BY c.status = 'pending' DESC, c.id DESC LIMIT 100");
                $users = [];
                foreach ($data['claims'] as $c) {
                    $users[(int) $c['user_id']] = true;
                }
                $data['claimUsers'] = $users === [] ? [] : array_column(db()->fetchAll('SELECT id, username, email FROM users WHERE id IN (' . implode(',', array_map('intval', array_keys($users))) . ')'), null, 'id');
                break;
            case 'logs':
                $data['runs'] = $db->fetchAll("SELECT * FROM tournament_discovery_jobs WHERE kind = 'run' ORDER BY id DESC LIMIT 40");
                $data['failedItems'] = $db->fetchAll("SELECT * FROM tournament_discovery_jobs WHERE kind = 'item' AND status IN ('failed','queued') ORDER BY status = 'failed' DESC, id DESC LIMIT 40");
                $data['imports'] = $db->fetchAll('SELECT * FROM tournament_import_logs ORDER BY id DESC LIMIT 80');
                $data['usage'] = $db->fetchAll('SELECT DATE(created_at) d, provider, model, SUM(requests) req, SUM(input_tokens) i, SUM(cached_tokens) ca, SUM(output_tokens) o, SUM(web_search_calls) w, SUM(cost_usd) cost, SUM(ok = 0) errors FROM tournament_api_usage WHERE created_at >= ? GROUP BY d, provider, model ORDER BY d DESC, cost DESC LIMIT 120', [gmdate('Y-m-d', time() - 30 * 86400)]);
                $data['audit'] = $db->fetchAll('SELECT * FROM tournament_audit_logs ORDER BY id DESC LIMIT 60');
                $data['estimate'] = $ra->estimate();
                break;
            case 'settings':
                $data['settings'] = $hub->settings->all();
                $data['schema'] = TournamentSettings::SCHEMA;
                break;
        }
        $this->view($tab, $data);
    }

    /** @param array<string, mixed> $data */
    private function view(string $template, array $data): void
    {
        View::render('tournaments.admin.page', [
            'title' => (self::TABS[$data['tab'] ?? 'overview'] ?? 'Tournament Radar') . ' | Tournament Radar | Dartiqo',
            'bodyClass' => 'app-body',
            'tabs' => self::TABS,
            'radarView' => $template,
            'paused' => $this->hub()->settings->bool('radar_paused'),
            'flash' => $_SESSION['tr_admin_flash'] ?? null,
        ] + $data, 'layouts.app');
        unset($_SESSION['tr_admin_flash']);
    }

    private function hub(): TournamentHub
    {
        $hub = TournamentHub::instance();
        if (!TournamentHub::installedIn($hub->db)) {
            app()->abort(503, 'Tournament Hub není nainstalovaný (php scripts/tournaments-setup-db.php && php scripts/tournaments-migrate.php).');
        }

        return $hub;
    }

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

        return (int) $user['id'];
    }

    private function attempt(callable $action): never
    {
        try {
            $_SESSION['tr_admin_flash'] = ['status' => 'completed', 'message' => (string) $action()];
        } catch (\InvalidArgumentException|\LogicException|\App\Safety\Exceptions\SafetyException $e) {
            $_SESSION['tr_admin_flash'] = ['status' => 'failed', 'message' => $e->getMessage()];
        } catch (\App\Tournaments\Radar\BudgetExceeded|\App\Tournaments\Radar\ProviderUnavailable $e) {
            $_SESSION['tr_admin_flash'] = ['status' => 'failed', 'message' => $e->getMessage()];
        } catch (\Throwable $e) {
            error_log('Tournament Radar admin: ' . get_class($e) . ': ' . $e->getMessage());
            $_SESSION['tr_admin_flash'] = ['status' => 'failed', 'message' => 'Akce se nepovedla. Podívej se do logu serveru.'];
        }
        $redirect = $_SESSION['tr_admin_redirect'] ?? null;
        unset($_SESSION['tr_admin_redirect']);
        $back = is_string($redirect) ? $redirect : (is_string($_POST['_back'] ?? null) ? (string) $_POST['_back'] : '');
        app()->redirect(self::safeBack($back));
    }

    /** Návrat jen do Control Center (žádné otevřené přesměrování). */
    public static function safeBack(string $back): string
    {
        if (preg_match('#^/app/admin/tournaments(/[A-Za-z0-9_/\-]*)?(\?[A-Za-z0-9_=&%.\-+]*)?$#', $back) === 1) {
            return $back;
        }

        return '/app/admin/tournaments';
    }
}
