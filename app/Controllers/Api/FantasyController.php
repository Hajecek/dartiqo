<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Fantasy\Club\EmblemCatalog;
use App\Fantasy\Fantasy;
use App\Fantasy\Season\SeasonService;
use App\Fantasy\Support\FantasyException;
use App\Fantasy\Support\Money;

/**
 * DARTIQO FANTASY API (/api/v1/fantasy/*). Jen přihlášení hráči (existující Bearer token Dartiqo).
 * Veškerá obchodní logika je na serveru; klient nikdy nerozhoduje o rozpočtu, ceně ani dostupnosti.
 * Chyby: {"ok": false, "error": {"code", "message", "details"?}} se stavem 4xx.
 * Dokud není hra otevřená (nastavení game_open), API pouští jen administrátory (interní test).
 */
final class FantasyController extends ApiController
{
    private ?Fantasy $fantasy = null;
    private int $status = 200;

    /** GET /fantasy/dashboard — stav onboardingu, klub, sezóna a finance jedním voláním. */
    public function dashboard(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->respond(function () use ($user): array {
            $f = $this->fantasy();
            $season = $f->seasons->current();
            $club = $f->clubs->findByUser((int) $user['id']);
            if ($club === null) {
                return ['ok' => true, 'onboarding' => true, 'season' => $season === null ? null : SeasonService::payload($season),
                    'starting_budget' => Money::payload($season === null ? $f->settings->int('starting_budget') : (int) $season['starting_budget']),
                    'emblems' => EmblemCatalog::list()];
            }
            $cs = $season === null ? null : $f->clubs->clubSeason((int) $club['id'], (int) $season['id']);
            if ($season !== null && $cs === null && in_array($season['status'], ['UPCOMING', 'ACTIVE'], true)) {
                // Klub z dřívější sezóny vstupuje do nové automaticky (bez zpětných bodů)
                $cs = $f->clubs->joinSeason((int) $club['id'], $season);
            }

            return ['ok' => true, 'onboarding' => false, 'club' => $f->clubs->payload($club, $cs, $season),
                'season' => $season === null ? null : SeasonService::payload($season), 'next_gameweek' => $season === null ? null : $f->catalog()->next((int) $season['id'])];
        });
    }

    /** GET /fantasy/seasons */
    public function seasons(Request $request, array $params = []): void
    {
        $this->gate($request);
        $this->respond(fn (): array => ['ok' => true, 'seasons' => array_map([SeasonService::class, 'payload'], $this->fantasy()->seasons->listPublic())]);
    }

    /** GET /fantasy/emblems */
    public function emblems(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->respond(function () use ($user): array {
            $club = $this->fantasy()->clubs->findByUser((int) $user['id']);

            return ['ok' => true, 'emblems' => EmblemCatalog::list((int) ($club['manager_level'] ?? 1))];
        });
    }

    /** GET /fantasy/club */
    public function club(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->respond(function () use ($user): array {
            $f = $this->fantasy();
            $club = $f->clubs->findByUser((int) $user['id']) ?? throw FantasyException::notFound('Fantasy klub zatím nemáš.');
            $season = $f->seasons->current();
            $cs = $season === null ? null : $f->clubs->clubSeason((int) $club['id'], (int) $season['id']);

            return ['ok' => true, 'club' => $f->clubs->payload($club, $cs, $season)];
        });
    }

    /** POST /fantasy/club {name, emblem, primary_color?, secondary_color?, country?} + hlavička Idempotency-Key */
    public function createClub(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->mutation($user);
        $input = array_intersect_key($request->all(), array_flip(['name', 'emblem', 'primary_color', 'secondary_color', 'country']));
        $this->respond(function () use ($user, $input, $request): array {
            $f = $this->fantasy();
            $key = $request->header('Idempotency-Key');
            if ($key === '') {
                throw FantasyException::invalid('IDEMPOTENCY_KEY_REQUIRED', 'Chybí hlavička Idempotency-Key.');
            }
            [$status, $body] = $f->idempotency->run((int) $user['id'], 'club.create', $key, $input, function () use ($f, $user, $input): array {
                $club = $f->clubs->create((int) $user['id'], $input);
                $season = $f->seasons->current();
                $cs = $season === null ? null : $f->clubs->clubSeason((int) $club['id'], (int) $season['id']);

                return [201, ['ok' => true, 'club' => $f->clubs->payload($club, $cs, $season)]];
            });
            $this->status = $status;

            return $body;
        });
    }

    /** POST /fantasy/club/update {name?, emblem?, primary_color?, secondary_color?} */
    public function updateClub(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->mutation($user);
        $input = array_intersect_key($request->all(), array_flip(['name', 'emblem', 'primary_color', 'secondary_color']));
        $this->respond(function () use ($user, $input): array {
            $f = $this->fantasy();
            $club = $f->clubs->update((int) $user['id'], $input);
            $season = $f->seasons->current();

            return ['ok' => true, 'club' => $f->clubs->payload($club, $season === null ? null : $f->clubs->clubSeason((int) $club['id'], (int) $season['id']), $season)];
        });
    }

    /** POST /fantasy/club/delete {confirm: "DELETE"} — kapitál, karty ani historie se novým založením neobnoví. */
    public function deleteClub(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->mutation($user);
        $this->respond(function () use ($user, $request): array {
            if (($request->all()['confirm'] ?? '') !== 'DELETE') {
                throw FantasyException::invalid('CONFIRMATION_REQUIRED', 'Potvrď smazání hodnotou confirm = DELETE.');
            }
            $this->fantasy()->clubs->delete((int) $user['id']);

            return ['ok' => true];
        });
    }

    /** GET /fantasy/club/wallet?before_id= — účetní historie klubu v aktuální sezóně. */
    public function wallet(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->respond(function () use ($user, $request): array {
            [$club, $cs] = $this->clubSeason($user);
            $before = $request->all()['before_id'] ?? null;
            $rows = $this->fantasy()->ledger->history((int) $cs['id'], 50, is_numeric($before) ? (int) $before : null);

            return ['ok' => true, 'finance' => $this->fantasy()->clubs->valuation($cs), 'transactions' => array_map(static fn (array $r): array => [
                'id' => (int) $r['id'], 'kind' => (string) $r['kind'], 'amount' => Money::payload((int) $r['amount']),
                'balance_after' => Money::payload((int) $r['balance_after']), 'note' => $r['note'], 'at' => (string) $r['created_at'],
            ], $rows)];
        });
    }

    /** GET /fantasy/market/players?category&q&min_price&max_price&sort&page&per_page */
    public function marketPlayers(Request $request, array $params = []): void
    {
        $this->gate($request);
        $this->respond(function () use ($request): array {
            $season = $this->fantasy()->seasons->current() ?? throw FantasyException::notFound('Žádná sezóna není otevřená.');

            return ['ok' => true, 'season_id' => (int) $season['id']] + $this->fantasy()->market->search((int) $season['id'], $request->all());
        });
    }

    /** GET /fantasy/market/players/{id} */
    public function marketPlayer(Request $request, array $params = []): void
    {
        $this->gate($request);
        $this->respond(function () use ($params): array {
            $season = $this->fantasy()->seasons->current() ?? throw FantasyException::notFound('Žádná sezóna není otevřená.');

            return ['ok' => true, 'player' => $this->fantasy()->market->detail((int) $season['id'], (int) ($params['id'] ?? 0))];
        });
    }

    /** GET /fantasy/market/players/{id}/prices */
    public function marketPlayerPrices(Request $request, array $params = []): void
    {
        $this->gate($request);
        $this->respond(function () use ($params): array {
            $season = $this->fantasy()->seasons->current() ?? throw FantasyException::notFound('Žádná sezóna není otevřená.');

            return ['ok' => true, 'prices' => $this->fantasy()->market->priceHistory((int) $season['id'], (int) ($params['id'] ?? 0))];
        });
    }

    // ───────────────────────── Herní kola ─────────────────────────

    /** GET /fantasy/gameweeks */
    public function gameweeks(Request $request, array $params = []): void
    {
        $this->gate($request);
        $this->respond(fn (): array => ['ok' => true, 'gameweeks' => $this->fantasy()->catalog()->list($this->seasonId())]);
    }

    /** GET /fantasy/gameweeks/{id} */
    public function gameweek(Request $request, array $params = []): void
    {
        $this->gate($request);
        $this->respond(fn (): array => ['ok' => true, 'gameweek' => $this->fantasy()->catalog()->find($this->seasonId(), (int) ($params['id'] ?? 0))]);
    }

    /** GET /fantasy/gameweeks/{id}/players?category&status&q&sort&page&per_page — zafixované ceny kola, účast, rotace */
    public function gameweekPlayers(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->respond(fn (): array => ['ok' => true] + $this->fantasy()->catalog()->players($this->seasonId(), (int) ($params['id'] ?? 0), $request->all(), $this->optionalClubSeason($user)));
    }

    /** GET /fantasy/gameweeks/{id}/results — body hráčů a vlastní sestava s rozpadem bodů */
    public function gameweekResults(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->respond(fn (): array => ['ok' => true] + $this->fantasy()->catalog()->results($this->seasonId(), (int) ($params['id'] ?? 0), $this->optionalClubSeason($user)));
    }

    // ───────────────────────── Tým a přestupy ─────────────────────────

    /** GET /fantasy/team — sestava, finance, přestupy, rotace a karta pro otevřené kolo */
    public function team(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->respond(function () use ($user): array {
            [, $cs] = $this->clubSeason($user);

            return ['ok' => true, 'team' => $this->fantasy()->teams->view($cs)];
        });
    }

    /**
     * POST /fantasy/team/preview a /fantasy/transfers/preview {transfers: [{out?, in?}], captain?, vice_captain?, roles?: {player_id: ROLE}}
     * Jen výpočet (ceny, penalizace, hotovost, chyby); nic neukládá.
     */
    public function teamPreview(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $input = $this->teamInput($request);
        $this->respond(function () use ($user, $input): array {
            [, $cs] = $this->clubSeason($user);

            return ['ok' => true, 'preview' => $this->fantasy()->teams->preview($cs, $input)];
        });
    }

    /**
     * POST /fantasy/team/confirm a /fantasy/transfers/confirm (Idempotency-Key, volitelně expected_version).
     * Server znovu ověří uzávěrku, ceny, rozpočet, rotaci a verzi sestavy.
     */
    public function teamConfirm(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->mutation($user);
        $input = $this->teamInput($request);
        $this->respond(function () use ($user, $input, $request): array {
            [, $cs] = $this->clubSeason($user);

            return ['ok' => true, 'team' => $this->fantasy()->teams->confirm($cs, $input, $this->idempotencyKey($request), (int) $user['id'])];
        });
    }

    /** POST /fantasy/team/captain {captain, vice_captain?} */
    public function teamCaptain(Request $request, array $params = []): void
    {
        $this->teamConfirm($request, $params);
    }

    /** POST /fantasy/team/roles {roles: {player_id: ROLE|null}} */
    public function teamRoles(Request $request, array $params = []): void
    {
        $this->teamConfirm($request, $params);
    }

    /** POST /fantasy/team/autopick — jen návrh sestavy (nic nekupuje) */
    public function teamAutopick(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->respond(function () use ($user): array {
            [, $cs] = $this->clubSeason($user);

            return ['ok' => true, 'suggestion' => $this->fantasy()->teams->autopick($cs)];
        });
    }

    /** GET /fantasy/transfers/history */
    public function transferHistory(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->respond(function () use ($user): array {
            [, $cs] = $this->clubSeason($user);

            return ['ok' => true, 'transfers' => $this->fantasy()->teams->transferHistory((int) $cs['id'])];
        });
    }

    // ───────────────────────── Karty ─────────────────────────

    /** GET /fantasy/chips */
    public function chips(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->respond(function () use ($user): array {
            [, $cs] = $this->clubSeason($user);

            return ['ok' => true, 'chips' => $this->fantasy()->teams->chips($cs)];
        });
    }

    /** POST /fantasy/chips/activate {chip, target_player_id?, temporary?: {CATEGORY: player_id}} */
    public function chipActivate(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->mutation($user);
        $input = array_intersect_key($request->all(), array_flip(['chip', 'target_player_id', 'temporary']));
        $this->respond(function () use ($user, $input): array {
            [, $cs] = $this->clubSeason($user);

            return ['ok' => true, 'chips' => $this->fantasy()->teams->activateChip($cs, $input, (int) $user['id'])];
        });
    }

    /** POST /fantasy/chips/deactivate — jen před uzávěrkou */
    public function chipDeactivate(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->mutation($user);
        $this->respond(function () use ($user): array {
            [, $cs] = $this->clubSeason($user);

            return ['ok' => true, 'chips' => $this->fantasy()->teams->deactivateChip($cs, (int) $user['id'])];
        });
    }

    // ───────────────────────── Žebříčky a historie ─────────────────────────

    /** GET /fantasy/leaderboards?scope=SEASON|GAMEWEEK|MONTH|COUNTRY|LEAGUE&key&page&per_page */
    public function leaderboards(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $q = $request->all();
        $this->respond(function () use ($user, $q): array {
            $scope = strtoupper((string) ($q['scope'] ?? 'SEASON'));
            if (!in_array($scope, ['SEASON', 'GAMEWEEK', 'MONTH', 'COUNTRY', 'LEAGUE'], true)) {
                throw FantasyException::invalid('INVALID_SCOPE', 'Neznámý žebříček.');
            }
            $cs = $this->optionalClubSeason($user);

            return ['ok' => true, 'scope' => $scope] + $this->fantasy()->leaderboards->page($this->seasonId(), $scope, (string) ($q['key'] ?? ''),
                max(1, (int) ($q['page'] ?? 1)), max(1, min(100, (int) ($q['per_page'] ?? 50))), $cs === null ? null : (int) $cs['id']);
        });
    }

    /** GET /fantasy/club/history — body, pořadí a odměny po kolech */
    public function clubHistory(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->respond(function () use ($user): array {
            [, $cs] = $this->clubSeason($user);

            return ['ok' => true, 'history' => $this->fantasy()->catalog()->clubHistory((int) $cs['id'])];
        });
    }

    /** @return array<string, mixed> */
    private function teamInput(Request $request): array
    {
        $in = array_intersect_key($request->all(), array_flip(['transfers', 'captain', 'vice_captain', 'roles', 'expected_version']));
        if (isset($in['transfers']) && !is_array($in['transfers'])) {
            throw new \InvalidArgumentException('transfers musí být pole.');
        }

        return $in;
    }

    private function idempotencyKey(Request $request): string
    {
        $key = $request->header('Idempotency-Key');
        if ($key === '' || strlen($key) > 80) {
            throw FantasyException::invalid('IDEMPOTENCY_KEY_REQUIRED', 'Chybí hlavička Idempotency-Key.');
        }

        return $key;
    }

    private function seasonId(): int
    {
        return (int) ($this->fantasy()->seasons->current() ?? throw FantasyException::notFound('Žádná sezóna není otevřená.'))['id'];
    }

    /** @param array<string, mixed> $user @return array<string, mixed>|null */
    private function optionalClubSeason(array $user): ?array
    {
        try {
            return $this->clubSeason($user)[1];
        } catch (FantasyException) {
            return null;
        }
    }

    /** @return array<string, mixed> */
    private function gate(Request $request): array
    {
        $user = $this->requireUser($request);
        if (!$this->fantasy()->settings->bool('game_open') && ($user['role'] ?? 'user') !== 'admin') {
            $this->json((new FantasyException('FANTASY_NOT_OPEN', 'DARTIQO FANTASY se připravuje.', 403))->body(), 403);
        }

        return $user;
    }

    /** @param array<string, mixed> $user */
    private function mutation(array $user): void
    {
        try {
            $this->fantasy()->rateLimit->hit((int) $user['id'], 'mutation', $this->fantasy()->settings->int('rate_limit_mutations_per_minute'), 60);
        } catch (FantasyException $e) {
            header('Retry-After: ' . (int) ($e->details['retry_after'] ?? 60));
            $this->json($e->body(), $e->status);
        }
    }

    /** @param array<string, mixed> $user @return array{0: array<string, mixed>, 1: array<string, mixed>} */
    private function clubSeason(array $user): array
    {
        $f = $this->fantasy();
        $club = $f->clubs->findByUser((int) $user['id']) ?? throw FantasyException::notFound('Fantasy klub zatím nemáš.');
        $season = $f->seasons->current() ?? throw FantasyException::notFound('Žádná sezóna není otevřená.');
        $cs = $f->clubs->clubSeason((int) $club['id'], (int) $season['id']) ?? throw FantasyException::notFound('Klub v této sezóně ještě nehraje.');

        return [$club, $cs];
    }

    /** @param callable(): array<string, mixed> $action */
    private function respond(callable $action): never
    {
        try {
            $body = $action();
            $this->json($body, $this->status);
        } catch (FantasyException $e) {
            $this->json($e->body(), $e->status);
        } catch (\InvalidArgumentException $e) {
            $this->json((new FantasyException('INVALID_INPUT', $e->getMessage()))->body(), 422);
        }
    }

    private function fantasy(): Fantasy
    {
        return $this->fantasy ??= new Fantasy(fantasy_db());
    }
}
