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
                'season' => $season === null ? null : SeasonService::payload($season), 'next_gameweek' => null];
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
