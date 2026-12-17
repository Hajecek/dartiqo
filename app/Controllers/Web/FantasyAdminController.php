<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\View;
use App\Fantasy\Admin\DataAdmin;
use App\Fantasy\Fantasy;
use App\Fantasy\Support\FantasyException;

/**
 * Administrace › Fantasy › Datové zdroje (/app/admin/fantasy). Jen admin (ostatním 404), CSRF u každého POST,
 * každý zásah v auditu fantasy modulu. Tajné klíče se do stránky nikdy nevypisují.
 */
final class FantasyAdminController
{
    public const TABS = [
        'overview' => 'Přehled',
        'sources' => 'Datové zdroje',
        'schedule' => 'Plán a fronta',
        'review' => 'Ke kontrole',
        'data' => 'Turnaje a data',
        'logs' => 'Importy a náklady',
        'settings' => 'Nastavení a klíče',
    ];

    private ?Fantasy $fantasy = null;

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

    /** GET /app/admin/fantasy/match/{id}.json – jednotný datový kontrakt zápasu (kontrola dat). */
    public function matchJson(Request $request, array $params = []): never
    {
        $this->requireAdmin();
        $c = $this->f()->matchContract()->match((int) ($params['id'] ?? 0)) ?? app()->abort(404);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($c, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /** POST /app/admin/fantasy/action/{op} */
    public function action(Request $request, array $params = []): never
    {
        $adminId = $this->guardPost();
        $op = (string) ($params['op'] ?? '');
        $a = new DataAdmin($this->f());
        $p = $_POST;
        $int = static fn (string $k): int => (int) ($p[$k] ?? 0);
        $str = static fn (string $k): string => is_string($p[$k] ?? null) ? trim((string) $p[$k]) : '';
        $this->attempt(function () use ($op, $a, $adminId, $p, $int, $str): string {
            switch ($op) {
                case 'pause':
                    $a->pause($adminId, true);

                    return 'Automatizace pozastavena. CRON nic nezařadí ani nespustí; ruční spuštění funguje.';
                case 'resume':
                    $a->pause($adminId, false);

                    return 'Automatizace znovu běží.';
                case 'source_update':
                    $a->updateSource($adminId, $str('code'), is_array($p['s'] ?? null) ? $p['s'] : []);

                    return 'Zdroj ' . $str('code') . ' uložen.';
                case 'source_add':
                    $a->addSource($adminId, $str('code'), $str('name'), $str('domains'), $str('feed_group'));

                    return 'Zdroj přidán jako sekundární a vypnutý pro web search. Před zapnutím ověř podmínky užití.';
                case 'priority':
                    $a->setPriority($adminId, $str('data_type'), $str('code'), $int('rank'));

                    return 'Priorita uložena.';
                case 'schedule':
                    $a->updateSchedule($adminId, $str('job_type'), $int('interval_minutes'), isset($p['enabled']), $int('priority'));

                    return 'Plán úlohy uložen.';
                case 'enqueue':
                    $payload = array_filter(['season' => $int('season') ?: null, 'tournament_id' => $int('tournament_id') ?: null, 'system' => $str('system') ?: null], static fn ($v): bool => $v !== null);
                    $r = $a->enqueue($adminId, $str('job_type'), $payload);
                    if (isset($p['run_now'])) {
                        $l = $a->launch($adminId, $r['id']);

                        return 'Úloha #' . $r['id'] . ($l['background'] ? ' spuštěna na pozadí. Výsledek uvidíš ve frontě.' : ': ' . $l['status']);
                    }

                    return $r['created'] ? 'Úloha #' . $r['id'] . ' zařazena do fronty.' : 'Stejná úloha už čeká ve frontě (#' . $r['id'] . ').';
                case 'run':
                    $l = $a->launch($adminId, $int('job'));

                    return 'Úloha #' . $int('job') . ($l['background'] ? ' spuštěna na pozadí.' : ': ' . $l['status']);
                case 'tick':
                    $t = $this->f()->scheduler()->tick();

                    return $t['paused'] ? 'Automatizace je pozastavená.' : 'Plánovač zařadil ' . $t['enqueued'] . ' úloh' . ($t['jobs'] !== [] ? ': ' . implode(', ', array_slice($t['jobs'], 0, 8)) : '') . '.';
                case 'review':
                    $a->resolveReview($adminId, $int('id'), $str('decision'), $str('note'));

                    return 'Položka vyřízena.';
                case 'verify_match':
                    $a->verifyMatch($adminId, $int('match'), $str('note'));

                    return 'Zápas ručně ověřen; přepočet bodů zařazen.';
                case 'create_player':
                    return 'Hráč založen (#' . $a->createPlayer($adminId, $int('id')) . '). Další sběr ho přiřadí podle jména.';
                case 'apply_proposal':
                    $r = $a->applyProposal($adminId, $int('fantasy_season'), $int('season'));

                    return 'Založeno ' . $r['created'] . ' herních kol (DRAFT), přeskočeno ' . $r['skipped'] . '.';
                case 'ack':
                    $a->ackAlert($adminId, $int('id'));

                    return 'Upozornění potvrzeno.';
                case 'settings':
                    return 'Uloženo, změněno ' . $a->saveSettings($adminId, $p) . ' nastavení.';
                case 'secret_set':
                    $a->setSecret($adminId, $str('name'), (string) ($p['value'] ?? ''));

                    return 'Klíč uložen (šifrovaně, zobrazuje se jen konec).';
                case 'secret_delete':
                    $a->deleteSecret($adminId, $str('name'));

                    return 'Klíč z administrace smazán; platí případný klíč z prostředí serveru.';
                case 'reverify':
                    $r = $a->reverify($adminId);

                    return 'Přepočet: ' . $r['downgraded'] . '× zpět na PROVISIONAL, ' . $r['verified'] . '× nově VERIFIED, přepočteno otisků ' . $r['rehashed'] . '.';
                case 'cache_clear':
                    return 'Cache vymazána (' . $a->clearCache($adminId) . ' záznamů).';
                default:
                    throw new \InvalidArgumentException('Neznámá akce.');
            }
        });
    }

    private function render(string $tab): void
    {
        $this->requireAdmin();
        $a = new DataAdmin($this->f());
        $g = static fn (string $k): string => is_string($_GET[$k] ?? null) ? trim((string) $_GET[$k]) : '';
        $data = ['tab' => $tab] + match ($tab) {
            'overview' => ['d' => $a->overview()],
            'sources' => $a->sources(),
            'schedule' => $a->schedule(['status' => $g('status')]) + ['statusFilter' => $g('status')],
            'review' => $a->review(),
            'data' => $a->data((int) ($g('season') ?: (int) date('Y')), (int) $g('t')),
            'logs' => $a->logs(),
            'settings' => $a->settings(),
            default => [],
        };
        View::render('fantasy.admin.page', [
            'title' => self::TABS[$tab] . ' | Fantasy data | Dartiqo',
            'bodyClass' => 'app-body',
            'tabs' => self::TABS,
            'faView' => $tab,
            'paused' => $this->f()->settings->bool('automation_paused'),
            'flash' => $_SESSION['fa_admin_flash'] ?? null,
        ] + $data, 'layouts.app');
        unset($_SESSION['fa_admin_flash']);
    }

    private function f(): Fantasy
    {
        if ($this->fantasy === null) {
            try {
                $this->fantasy = new Fantasy(fantasy_db());
                $this->fantasy->db->fetch('SELECT 1 FROM fantasy_sync_schedule LIMIT 1');
            } catch (\Throwable) {
                app()->abort(503, 'DB DARTIQO FANTASY není nainstalovaná nebo zmigrovaná (php scripts/fantasy-setup-db.php && php scripts/fantasy-migrate.php).');
            }
        }

        return $this->fantasy;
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
            $_SESSION['fa_admin_flash'] = ['status' => 'completed', 'message' => (string) $action()];
        } catch (FantasyException|\InvalidArgumentException|\LogicException $e) {
            $_SESSION['fa_admin_flash'] = ['status' => 'failed', 'message' => $e->getMessage()];
        } catch (\App\Fantasy\Data\BudgetExceeded|\App\Fantasy\Data\ProviderUnavailable $e) {
            $_SESSION['fa_admin_flash'] = ['status' => 'failed', 'message' => $e->getMessage()];
        } catch (\Throwable $e) {
            error_log('Fantasy data admin: ' . get_class($e) . ': ' . $e->getMessage());
            $_SESSION['fa_admin_flash'] = ['status' => 'failed', 'message' => 'Akce se nepovedla. Podívej se do logu serveru.'];
        }
        app()->redirect(self::safeBack(is_string($_POST['_back'] ?? null) ? (string) $_POST['_back'] : ''));
    }

    /** Návrat jen do této sekce (žádné otevřené přesměrování). */
    public static function safeBack(string $back): string
    {
        if (preg_match('#^/app/admin/fantasy(/[A-Za-z0-9_/\-]*)?(\?[A-Za-z0-9_=&%.\-+]*)?$#', $back) === 1) {
            return $back;
        }

        return '/app/admin/fantasy';
    }
}
