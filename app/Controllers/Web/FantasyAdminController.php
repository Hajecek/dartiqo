<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\View;
use App\Fantasy\Admin\DataAdmin;
use App\Fantasy\Admin\GameAdmin;
use App\Fantasy\Admin\TacticalAdmin;
use App\Fantasy\Fantasy;
use App\Fantasy\Support\FantasyException;

/**
 * Admin Fantasy Control Center (/app/admin/fantasy): herní část (GameAdmin) a datové zdroje (DataAdmin). Jen admin (ostatním 404), CSRF u každého POST,
 * každý zásah v auditu fantasy modulu. Tajné klíče se do stránky nikdy nevypisují.
 */
final class FantasyAdminController
{
    /** Herní část: sezóny, kola, hráči, bodování, výsledky, kluby, ligy, pravidla, audit. */
    public const GAME_TABS = [
        'game' => 'Dashboard',
        'seasons' => 'Sezóny',
        'gameweeks' => 'Herní kola',
        'players' => 'Hráči a ceny',
        'positions' => 'Taktické pozice',
        'matrix' => 'Body pozic',
        'skills' => 'Dovednosti',
        'intelligence' => 'Doporučení',
        'balance' => 'Vyvážení',
        'scoring' => 'Bodování (klasické)',
        'results' => 'Výsledky',
        'clubs' => 'Kluby a přestupy',
        'leagues' => 'Ligy',
        'rules' => 'Karty, role, rotace',
        'audit' => 'Audit',
    ];

    /** Datová část: zdroje, CRON, kontrola, importy, API. */
    public const TABS = [
        'overview' => 'Přehled dat',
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
        $this->render('game');
    }

    public function tab(Request $request, array $params = []): void
    {
        $tab = (string) ($params['tab'] ?? '');
        if (!isset(self::TABS[$tab]) && !isset(self::GAME_TABS[$tab])) {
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
        $game = new GameAdmin($this->f());
        $this->attempt(function () use ($op, $a, $game, $adminId, $p, $int, $str): string {
            $r = $this->gameAction($game, $op, $adminId, $p, $int, $str);
            if ($r !== null) {
                return $r;
            }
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

    /**
     * Herní zásahy. Každý jde přes GameAdmin (audit, důvod u nouzových zásahů, uzamčená pravidla se nemění).
     *
     * @param array<string, mixed> $p
     */
    private function gameAction(GameAdmin $g, string $op, int $adminId, array $p, \Closure $int, \Closure $str): ?string
    {
        switch ($op) {
            case 'season_create':
                $s = $g->createSeason($adminId, $str('code'), $str('name'), $int('pro_season'), $str('starts_on'), $str('ends_on'));

                return 'Sezóna ' . $s['code'] . ' založena jako DRAFT s pravidly podle aktuálního nastavení.';
            case 'season_status':
                $g->seasonStatus($adminId, $int('season'), $str('status'), $str('reason'));

                return 'Stav sezóny změněn na ' . $str('status') . '.';
            case 'gw_create':
                $ids = array_map('intval', is_array($p['tournaments'] ?? null) ? $p['tournaments'] : []);

                return 'Kolo #' . $g->createGameweek($adminId, $int('season'), $str('name'), $ids, $str('profile'), $str('special')) . ' založeno (DRAFT).';
            case 'gw_update':
                $g->updateGameweek($adminId, $int('gameweek'), $str('name'), $str('profile'));

                return 'Kolo uloženo.';
            case 'gw_remove_tournament':
                $g->removeTournament($adminId, $int('gameweek'), $int('tournament'));

                return 'Turnaj z kola odebrán.';
            case 'gw_action':
                return $g->gameweekAction($adminId, $int('gameweek'), $str('do'), $str('reason'));
            case 'gw_rescore':
                $r = $g->rescore($adminId, $int('gameweek'), $str('reason'));

                return 'Body přepočteny (' . (($r['final'] ?? false) ? 'FINÁLNÍ' : 'průběžné') . '). Žebříčky se přestaví ve frontě.';
            case 'entry_approve':
                return 'Startovní listina schválena: ověřeno ' . $g->approveEntryList($adminId, $int('tournament'), $str('note')) . ' záznamů.';
            case 'price_set':
                $v = $g->setPrice($adminId, $int('player'), (float) str_replace(',', '.', $str('price')), $str('reason'));

                return 'Cena nastavena na £' . number_format($v / 1_000_000, 2) . 'M. Platí od dalšího otevřeného kola.';
            case 'recategorize':
                $r = $g->recategorize($adminId, $str('as_of'), $str('reason'));

                return 'Kategorie přepočteny: ' . $r['categorized'] . ' hráčů, změněno ' . $r['changed'] . '.';
            case 'position_update':
                $this->tactical()->updatePosition($adminId, $str('code'), array_filter($p, 'is_string'), $str('reason'));

                return 'Pozice uložena.';
            case 'matrix_create':
                $id = $this->tactical()->createVersion($adminId, $int('from'), $str('name'), is_array($p['m'] ?? null) ? $p['m'] : [], $int('effective') ?: null, $str('notes'));

                return 'Koncept matice uložen (#' . $id . '). Platné body se nezměnily.';
            case 'matrix_activate':
                $this->tactical()->activateVersion($adminId, $int('version'), $str('reason'));

                return 'Matice aktivována pro kola otevřená od teď. Otevřená a odehraná kola se nemění.';
            case 'matrix_delete':
                $this->tactical()->deleteDraft($adminId, $int('version'));

                return 'Koncept smazán.';
            case 'skills_recalculate':
                $r = $this->tactical()->recalculate($adminId, $str('reason'));

                return 'Přepočteno ' . $r['players'] . ' hráčů, z toho ' . $r['rated'] . ' s hodnocením OVR.';
            case 'rule_create':
                return 'Koncept bodování uložen (#' . $g->createRuleVersion($adminId, $str('profile'), (string) ($p['rules_json'] ?? ''), $str('notes')) . '). Platná pravidla se nezměnila.';
            case 'rule_activate':
                $g->activateRule($adminId, $int('rule'), $str('reason'));

                return 'Verze aktivována. Platí pro kola otevřená od teď; otevřená a uzamčená kola si drží svůj snímek pravidel.';
            case 'rule_delete':
                $g->deleteRuleDraft($adminId, $int('rule'));

                return 'Koncept smazán.';
            case 'match_correct':
                $g->correctMatch($adminId, $int('match'), $p, $str('note'));

                return 'Výsledek opraven (nová revize, ověřeno ručně). Přepočet bodů zařazen do fronty.';
            case 'league_archive':
                $g->archiveLeague($adminId, $int('league'), $str('reason'));

                return 'Liga archivována.';
            case 'chip_toggle':
                $g->toggleChip($adminId, $str('code'), $str('active') === '1', $str('reason'));

                return 'Karta ' . $str('code') . ($str('active') === '1' ? ' zapnuta.' : ' vypnuta pro nové aktivace.');
            case 'leaderboards':
                $g->rebuildLeaderboards($adminId);

                return 'Žebříčky přestavěny.';
            default:
                return null;
        }
    }

    private function render(string $tab): void
    {
        $this->requireAdmin();
        $a = new DataAdmin($this->f());
        $game = new GameAdmin($this->f());
        $g = static fn (string $k): string => is_string($_GET[$k] ?? null) ? trim((string) $_GET[$k]) : '';
        $id = (int) $g('id');
        try {
            $data = $this->tabData($tab, $a, $game, $g, $id);
        } catch (FantasyException $e) {
            app()->abort($e->status === 404 ? 404 : 422, $e->getMessage());
        }
        View::render('fantasy.admin.page', [
            'title' => (self::GAME_TABS[$tab] ?? self::TABS[$tab]) . ' | Fantasy Control Center | Dartiqo',
            'bodyClass' => 'app-body',
            'tabs' => self::TABS,
            'gameTabs' => self::GAME_TABS,
            'faView' => $tab,
            'paused' => $this->f()->settings->bool('automation_paused'),
            'flash' => $_SESSION['fa_admin_flash'] ?? null,
        ] + $data, 'layouts.app');
        unset($_SESSION['fa_admin_flash']);
    }

    /**
     * @param \Closure(string): string $g
     * @return array<string, mixed>
     */
    private function tabData(string $tab, DataAdmin $a, GameAdmin $game, \Closure $g, int $id): array
    {
        return ['tab' => $tab] + match ($tab) {
            'game' => ['d' => $game->dashboard()],
            'seasons' => ['seasons' => $game->seasons()],
            'gameweeks' => $id > 0 ? ['detail' => $game->gameweek($id)] : $game->gameweeks((int) $g('season') ?: null),
            'players' => $id > 0 ? ['detail' => $game->player($id)] : $game->players($g('q'), $g('cat'), (int) $g('page') ?: 1),
            'positions' => $this->tactical()->positions(),
            'matrix' => $this->tactical()->scoring((int) $g('simulate')),
            'skills' => $this->tactical()->skills($g('q'), $id),
            'intelligence' => $this->tactical()->intelligence(),
            'balance' => $this->tactical()->balance(),
            'scoring' => $game->scoringRules(),
            'results' => $game->matches((int) $g('t'), $g('filter')),
            'clubs' => $id > 0 ? ['detail' => $game->club($id)] : $game->clubs($g('q')),
            'leagues' => ['leagues' => $game->leagues($g('q')), 'query' => $g('q')],
            'rules' => $game->gameRules(),
            'audit' => $game->audit(['actor' => $g('actor'), 'action' => $g('action'), 'entity' => $g('entity'), 'entity_id' => $g('entity_id'), 'page' => $g('page')]),
            'overview' => ['d' => $a->overview()],
            'sources' => $a->sources(),
            'schedule' => $a->schedule(['status' => $g('status')]) + ['statusFilter' => $g('status')],
            'review' => $a->review(),
            'data' => $a->data((int) ($g('season') ?: (int) date('Y')), (int) $g('t')),
            'logs' => $a->logs(),
            'settings' => $a->settings(),
            default => [],
        } + ['detail' => null];
    }

    private function tactical(): TacticalAdmin
    {
        return new TacticalAdmin($this->f());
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
