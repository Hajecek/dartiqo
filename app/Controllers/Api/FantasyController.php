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

    /**
     * POST /fantasy/club/logo (multipart `photo`) — vlastní logo klubu. Ostatní ho uvidí po kontrole obsahu.
     */
    public function clubLogo(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->mutation($user);
        $file = $_FILES['photo'] ?? null;
        if (is_array($file) && in_array($file['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            $this->json((new FantasyException('INVALID_LOGO', 'Obrázek je moc velký.'))->body(), 422);
        }
        $tmp = is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && is_uploaded_file((string) $file['tmp_name']) ? (string) $file['tmp_name'] : null;
        $this->respond(function () use ($user, $tmp): array {
            if ($tmp === null) {
                throw FantasyException::invalid('INVALID_LOGO', 'Chybí obrázek.');
            }

            return ['ok' => true] + $this->fantasy()->logos()->upload((int) $user['id'], $tmp);
        });
    }

    /** POST /fantasy/club/logo/remove — zpět na emblém. */
    public function clubLogoRemove(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->mutation($user);
        $this->respond(function () use ($user): array {
            $this->fantasy()->logos()->remove((int) $user['id']);

            return ['ok' => true];
        });
    }

    /** GET /fantasy/clubs/{id}/logo — schválené logo; soukromí „Nikdo“ ho ukáže jen majiteli. */
    public function clubLogoFile(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $file = $this->fantasy()->logos()->fileFor((int) ($params['id'] ?? 0), (int) $user['id']);
        if ($file === null) {
            $this->json((FantasyException::notFound('Klub nemá logo.'))->body(), 404);
        }
        header('Cache-Control: private, max-age=86400');
        \App\Services\FileResponse::send($request, $file, 'image/jpeg');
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
            if (!in_array($scope, ['SEASON', 'GAMEWEEK', 'MONTH', 'COUNTRY', 'LEAGUE', 'POSITION'], true)) {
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

    // ───────────────────────── Komunita: ligy, přátelé, profily, notifikace, sdílení ─────────────────────────

    /** GET /fantasy/leagues — moje ligy a čekající pozvánky */
    public function leagues(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->respond(function () use ($user): array {
            $f = $this->fantasy();
            $club = $f->clubs->findByUser((int) $user['id']);
            $cs = $this->optionalClubSeason($user);

            return ['ok' => true] + $f->leagues()->mine((int) $user['id'], $club, $cs === null ? null : (int) $cs['id'], $this->seasonId());
        });
    }

    /** GET /fantasy/leagues/public?q=&page= */
    public function leaguesPublic(Request $request, array $params = []): void
    {
        $this->gate($request);
        $q = $request->all();
        $this->respond(fn (): array => ['ok' => true, 'leagues' => $this->fantasy()->leagues()->publicList($this->seasonId(), (string) ($q['q'] ?? ''), (int) ($q['page'] ?? 1))]);
    }

    /** POST /fantasy/leagues {name, description?, logo?, visibility?, start_gameweek_sequence?} */
    public function leagueCreate(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->mutation($user);
        $in = $request->all();
        $this->respond(function () use ($user, $in): array {
            [$club] = $this->clubSeason($user);
            $this->status = 201;

            return ['ok' => true, 'league' => $this->fantasy()->leagues()->create($club, $this->seasonId(), $in)];
        });
    }

    /** GET /fantasy/leagues/{id} */
    public function league(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->respond(fn (): array => ['ok' => true, 'league' => $this->fantasy()->leagues()->detail((int) ($params['id'] ?? 0), $this->fantasy()->clubs->findByUser((int) $user['id']), (int) $user['id'])]);
    }

    /** POST /fantasy/leagues/{id}/update */
    public function leagueUpdate(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->mutation($user);
        $in = $request->all();
        $this->respond(function () use ($user, $in, $params): array {
            [$club] = $this->clubSeason($user);

            return ['ok' => true, 'league' => $this->fantasy()->leagues()->update((int) ($params['id'] ?? 0), $club, array_intersect_key($in, array_flip(['name', 'description', 'logo', 'visibility'])))];
        });
    }

    /** POST /fantasy/leagues/join {code} | {league_id} (veřejná) | {token} (odkaz) */
    public function leagueJoin(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->mutation($user);
        $in = $request->all();
        $this->respond(function () use ($user, $in): array {
            [$club] = $this->clubSeason($user);
            $l = $this->fantasy()->leagues();
            $league = match (true) {
                isset($in['token']) => $l->joinByToken($club, (string) $in['token']),
                isset($in['league_id']) => $l->joinPublic($club, (int) $in['league_id']),
                default => $l->joinByCode($club, $this->seasonId(), (string) ($in['code'] ?? '')),
            };

            return ['ok' => true, 'league' => $league];
        });
    }

    /** POST /fantasy/leagues/{id}/invite {user: publicId} | {link: true} */
    public function leagueInvite(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->mutation($user);
        $in = $request->all();
        $this->respond(function () use ($user, $in, $params): array {
            [$club] = $this->clubSeason($user);
            $id = (int) ($params['id'] ?? 0);
            if (filter_var($in['link'] ?? false, FILTER_VALIDATE_BOOL)) {
                $link = $this->fantasy()->leagues()->inviteLink($id, $club);

                return ['ok' => true, 'token' => $link['token'], 'expires_at' => $link['expires_at'], 'url' => rtrim((string) (getenv('APP_URL') ?: ''), '/') . '/fantasy/join/' . $link['token']];
            }

            $invitee = $this->fantasy()->community()->userIdByPublicId((string) ($in['user'] ?? '')) ?? throw FantasyException::invalid('NOT_A_FRIEND', 'Pozvat můžeš jen své přátele v Dartiqo.');

            return ['ok' => true] + $this->fantasy()->leagues()->inviteUser($id, $club, $invitee);
        });
    }

    /** POST /fantasy/leagues/invites/{id}/respond {accept: bool} */
    public function leagueInviteRespond(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->mutation($user);
        $accept = filter_var($request->all()['accept'] ?? false, FILTER_VALIDATE_BOOL);
        $this->respond(fn (): array => $this->fantasy()->leagues()->respond((int) ($params['id'] ?? 0), (int) $user['id'], $this->fantasy()->clubs->findByUser((int) $user['id']), $accept));
    }

    /** POST /fantasy/leagues/{id}/leave */
    public function leagueLeave(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->mutation($user);
        $this->respond(function () use ($user, $params): array {
            [$club] = $this->clubSeason($user);
            $this->fantasy()->leagues()->leave((int) ($params['id'] ?? 0), $club);

            return ['ok' => true];
        });
    }

    /** POST /fantasy/leagues/{id}/members/{clubId}/remove */
    public function leagueRemoveMember(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->mutation($user);
        $this->respond(function () use ($user, $params): array {
            [$club] = $this->clubSeason($user);
            $this->fantasy()->leagues()->removeMember((int) ($params['id'] ?? 0), $club, (int) ($params['clubId'] ?? 0));

            return ['ok' => true];
        });
    }

    /** GET /fantasy/leagues/{id}/members/{clubId}/lineup?gameweek= — jen po uzávěrce kola */
    public function leagueMemberLineup(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $gw = (int) ($request->all()['gameweek'] ?? 0);
        $this->respond(function () use ($user, $params, $gw): array {
            [$club] = $this->clubSeason($user);

            return ['ok' => true] + $this->fantasy()->leagues()->memberLineup((int) ($params['id'] ?? 0), $club, (int) ($params['clubId'] ?? 0), $gw);
        });
    }

    /** GET /fantasy/friends — porovnání s přáteli z Dartiqo */
    public function friends(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->respond(fn (): array => ['ok' => true] + $this->fantasy()->profiles()->friends((int) $user['id'], $this->currentSeasonId()));
    }

    /** GET /fantasy/clubs/{id} — veřejný profil klubu podle soukromí */
    public function clubProfile(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->respond(fn (): array => ['ok' => true, 'club' => $this->fantasy()->profiles()->byClub((int) $user['id'], (int) ($params['id'] ?? 0), $this->currentSeasonId())]);
    }

    /** GET /fantasy/users/{publicId}/club — fantasy klub na profilu uživatele Dartiqo (null = nemá / skrytý) */
    public function userClub(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->respond(function () use ($user, $params): array {
            $owner = $this->fantasy()->community()->userIdByPublicId((string) ($params['id'] ?? ''));

            return ['ok' => true, 'club' => $owner === null ? null : $this->fantasy()->profiles()->byUser((int) $user['id'], $owner, $this->currentSeasonId())];
        });
    }

    /** POST /fantasy/club/privacy {visibility: EVERYONE|FRIENDS|NOBODY} */
    public function clubPrivacy(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->mutation($user);
        $v = (string) ($request->all()['visibility'] ?? '');
        $this->respond(fn (): array => ['ok' => true, 'visibility' => $this->fantasy()->profiles()->setVisibility((int) $user['id'], $v)]);
    }

    /** GET /fantasy/notifications?page= */
    public function notifications(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $page = (int) ($request->all()['page'] ?? 1);
        $this->respond(fn (): array => ['ok' => true] + $this->fantasy()->notifications()->list((int) $user['id'], $page));
    }

    /** POST /fantasy/notifications/read {ids?: int[]} — bez ids = vše */
    public function notificationsRead(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $ids = $request->all()['ids'] ?? null;
        $this->respond(function () use ($user, $ids): array {
            $n = $this->fantasy()->notifications();
            $n->markRead((int) $user['id'], is_array($ids) ? $ids : null);

            return ['ok' => true, 'unread' => $n->unread((int) $user['id'])];
        });
    }

    /** GET /fantasy/notifications/preferences */
    public function notificationPreferences(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->respond(fn (): array => ['ok' => true, 'preferences' => $this->fantasy()->notifications()->preferences((int) $user['id'])]);
    }

    /** POST /fantasy/notifications/preferences {preferences: {TYPE: bool}} */
    public function notificationPreferencesUpdate(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->mutation($user);
        $prefs = $request->all()['preferences'] ?? [];
        $this->respond(fn (): array => ['ok' => true, 'preferences' => $this->fantasy()->notifications()->setPreferences((int) $user['id'], is_array($prefs) ? $prefs : [])]);
    }

    /**
     * POST /fantasy/share/preview {kind, gameweek_id?, league_id?, trophy_id?, include_code?}
     * Náhled karty před sdílením. Samotné sdílení = příspěvek Dartiqo Social s kind „fantasy“ (vždy z rozhodnutí uživatele).
     */
    public function sharePreview(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $in = $request->all();
        $this->respond(fn (): array => ['ok' => true, 'card' => $this->fantasy()->shares()->snapshot((int) $user['id'], $in)]);
    }

    /** @return array<string, mixed> */
    private function teamInput(Request $request): array
    {
        $in = array_intersect_key($request->all(), array_flip(['transfers', 'captain', 'vice_captain', 'roles', 'positions', 'expected_version']));
        if (isset($in['transfers']) && !is_array($in['transfers'])) {
            throw new \InvalidArgumentException('transfers musí být pole.');
        }

        if (isset($in['positions']) && !is_array($in['positions'])) {
            throw new \InvalidArgumentException('positions musí být objekt {player_id: pozice}.');
        }

        return $in;
    }

    // ───────────────────────── Tactical Five ─────────────────────────

    /** GET /fantasy/positions — pět pozic (názvy, barvy, ikony, popisy) */
    public function positions(Request $request, array $params = []): void
    {
        $this->gate($request);
        $this->respond(fn (): array => ['ok' => true, 'positions' => \App\Fantasy\Tactical\Positions::catalog(fantasy_db())]);
    }

    /** GET /fantasy/positions/scoring?gameweek= — matice bodů (kola, jinak aktuální verze) */
    public function positionScoring(Request $request, array $params = []): void
    {
        $this->gate($request);
        $gw = (int) ($request->all()['gameweek'] ?? 0);
        $this->respond(fn (): array => ['ok' => true, 'scoring' => $gw > 0 ? $this->fantasy()->catalog()->positionPoints($this->seasonId(), $gw)['scoring'] : \App\Fantasy\Tactical\PositionScoring::current(fantasy_db())->payload()]);
    }

    /** POST /fantasy/team/switch-positions {positions: {player_id: POZICE}, expected_version?} — jen výměna, žádný přestup */
    public function teamSwitchPositions(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->mutation($user);
        $input = array_intersect_key($this->teamInput($request), ['positions' => 1, 'expected_version' => 1]);
        $this->respond(function () use ($user, $input, $request): array {
            [, $cs] = $this->clubSeason($user);
            if (($input['positions'] ?? []) === []) {
                throw FantasyException::invalid('POSITIONS_REQUIRED', 'Vyber pozice, které chceš vyměnit.');
            }

            return ['ok' => true, 'team' => $this->fantasy()->teams->confirm($cs, $input, $this->idempotencyKey($request), (int) $user['id'])];
        });
    }

    /** POST /fantasy/team/optimize-positions — návrh rozmístění (nic nemění) */
    public function teamOptimizePositions(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->respond(function () use ($user): array {
            [, $cs] = $this->clubSeason($user);

            return ['ok' => true, 'optimizer' => (new \App\Fantasy\Tactical\TacticalAdvisor(fantasy_db()))->optimize($this->fantasy()->teams->view($cs))];
        });
    }

    /** GET /fantasy/team/analysis — síla pozic, upozornění, optimizer a Smart Transfer */
    /** Statistiky manažera podle pozic, nejlepší volba a přestup, změny pozic a speciální žebříčky. */
    public function clubTacticalStats(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->respond(function () use ($user): array {
            [, $cs] = $this->clubSeason($user);

            return ['ok' => true, 'stats' => (new \App\Fantasy\Tactical\TacticalStats(fantasy_db()))->manager((int) $cs['id'])];
        });
    }

    public function teamAnalysis(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->respond(function () use ($user): array {
            [, $cs] = $this->clubSeason($user);

            return ['ok' => true, 'analysis' => (new \App\Fantasy\Tactical\TacticalAdvisor(fantasy_db()))->analysis($this->fantasy()->teams->view($cs), $cs)];
        });
    }

    /** GET /fantasy/market?position=&sort=&… — trh seřazený pro pozici */
    public function market(Request $request, array $params = []): void
    {
        $this->gate($request);
        $this->respond(fn (): array => ['ok' => true] + $this->tactical()->search($this->seasonId(), $request->all()));
    }

    /** GET /fantasy/players/{id}/skills */
    public function playerSkills(Request $request, array $params = []): void
    {
        $this->gate($request);
        $this->respond(fn (): array => ['ok' => true] + $this->tactical()->skills($this->seasonId(), (int) ($params['id'] ?? 0)));
    }

    /** GET /fantasy/players/{id}/position-fit */
    public function playerPositionFit(Request $request, array $params = []): void
    {
        $this->gate($request);
        $this->respond(fn (): array => ['ok' => true] + $this->tactical()->fit($this->seasonId(), (int) ($params['id'] ?? 0)));
    }

    /** GET /fantasy/players/{id}/position-performance */
    public function playerPositionPerformance(Request $request, array $params = []): void
    {
        $this->gate($request);
        $this->respond(fn (): array => ['ok' => true] + $this->tactical()->performance($this->seasonId(), (int) ($params['id'] ?? 0)));
    }

    /** GET /fantasy/players/{id}/tactical — vše pro detail hráče jedním dotazem */
    public function playerTactical(Request $request, array $params = []): void
    {
        $this->gate($request);
        $id = (int) ($params['id'] ?? 0);
        $this->respond(function () use ($id): array {
            $t = $this->tactical();
            $season = $this->seasonId();

            return ['ok' => true, 'skills' => $t->skills($season, $id), 'fit' => $t->fit($season, $id), 'performance' => $t->performance($season, $id)] + $t->schedule($id);
        });
    }

    /** GET /fantasy/gameweeks/{id}/matches — všechny zápasy turnajů kola od prvního kola se statistikami obou hráčů */
    public function gameweekMatches(Request $request, array $params = []): void
    {
        $this->gate($request);
        $this->respond(fn (): array => ['ok' => true] + $this->fantasy()->catalog()->matches($this->seasonId(), (int) ($params['id'] ?? 0)));
    }

    /** GET /fantasy/gameweeks/{id}/position-points */
    public function gameweekPositionPoints(Request $request, array $params = []): void
    {
        $this->gate($request);
        $this->respond(fn (): array => ['ok' => true] + $this->fantasy()->catalog()->positionPoints($this->seasonId(), (int) ($params['id'] ?? 0)));
    }

    private function tactical(): \App\Fantasy\Tactical\TacticalMarket
    {
        return new \App\Fantasy\Tactical\TacticalMarket(fantasy_db());
    }

    // ───────────────────────── Fáze 9: Scout, mise, XP, trofeje, divize, Premier League Fantasy ─────────────────────────

    /** GET /fantasy/scout?indicator=&category=&q=&sort=&page= */
    public function scout(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $q = $request->all();
        $this->respond(fn (): array => ['ok' => true] + $this->fantasy()->scout()->list($this->seasonId(), $q, $this->optionalClubSeason($user)));
    }

    /** GET /fantasy/scout/players/{id} */
    public function scoutPlayer(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->respond(fn (): array => ['ok' => true, 'player' => $this->fantasy()->scout()->detail($this->seasonId(), (int) ($params['id'] ?? 0), $this->optionalClubSeason($user), $this->fantasy()->market)]);
    }

    /** GET /fantasy/missions — mise aktuálního (otevřeného nebo běžícího) kola a můj postup */
    public function missions(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->respond(function () use ($user): array {
            $sid = $this->seasonId();
            $gw = $this->fantasy()->db->fetch(
                "SELECT id, sequence, name, status FROM fantasy_gameweeks WHERE season_id = ? AND competition = 'MAIN' AND status IN ('OPEN', 'LOCKED', 'IN_PROGRESS', 'VERIFYING', 'COMPLETED')
                 ORDER BY FIELD(status, 'OPEN', 'LOCKED', 'IN_PROGRESS', 'VERIFYING', 'COMPLETED'), sequence DESC LIMIT 1", [$sid]
            );
            $cs = $this->optionalClubSeason($user);

            return ['ok' => true, 'gameweek' => $gw === null ? null : ['id' => (int) $gw['id'], 'sequence' => (int) $gw['sequence'], 'name' => (string) $gw['name'], 'status' => (string) $gw['status']],
                'missions' => $gw === null ? [] : $this->fantasy()->missions()->forGameweek((int) $gw['id'], $cs === null ? null : (int) $cs['id'])];
        });
    }

    /** GET /fantasy/progress — Manager XP, úroveň, kosmetika, vitrína trofejí a poslední XP */
    public function progress(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->respond(function () use ($user): array {
            $f = $this->fantasy();
            $club = $f->clubs->findByUser((int) $user['id']) ?? throw FantasyException::notFound('Fantasy klub zatím nemáš.');
            $level = \App\Fantasy\Club\ManagerLevel::forXp((int) $club['manager_xp']);

            return ['ok' => true, 'manager' => $level, 'levels' => \App\Fantasy\Club\ManagerLevel::LEVELS,
                'cosmetics' => ['selected' => \App\Fantasy\Club\ManagerXp::selection($club), 'available' => \App\Fantasy\Club\ManagerXp::cosmetics((int) $level['level'])],
                'cabinet' => $f->trophies()->cabinet((int) $club['id']),
                'recent_xp' => array_map(static fn (array $r): array => ['amount' => (int) $r['amount'], 'reason' => (string) $r['reason_code'], 'at' => (string) $r['created_at']],
                    $f->db->fetchAll('SELECT amount, reason_code, created_at FROM fantasy_xp_transactions WHERE club_id = ? ORDER BY id DESC LIMIT 20', [(int) $club['id']]))];
        });
    }

    /** POST /fantasy/club/cosmetics {title?, frame?} */
    public function clubCosmetics(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->mutation($user);
        $input = array_intersect_key($request->all(), array_flip(['title', 'frame']));
        $this->respond(function () use ($user, $input): array {
            $club = $this->fantasy()->clubs->findByUser((int) $user['id']) ?? throw FantasyException::notFound('Fantasy klub zatím nemáš.');

            return ['ok' => true, 'selected' => $this->fantasy()->xp()->select((int) $club['id'], $input)];
        });
    }

    /** GET /fantasy/clubs/{id}/trophies — vitrína cizího klubu (respektuje soukromí profilu) */
    public function clubTrophies(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->respond(function () use ($user, $params): array {
            $f = $this->fantasy();
            $club = $f->db->fetch("SELECT * FROM fantasy_clubs WHERE id = ? AND status = 'ACTIVE'", [(int) ($params['id'] ?? 0)]) ?? throw FantasyException::notFound('Klub neexistuje.');
            if (!$f->profiles()->canView((int) $user['id'], $club)) {
                throw new FantasyException('PRIVATE_PROFILE', 'Manažer má fantasy profil skrytý.', 403);
            }

            return ['ok' => true, 'cabinet' => $f->trophies()->cabinet((int) $club['id'])];
        });
    }

    /** GET /fantasy/hall-of-fame */
    public function hallOfFame(Request $request, array $params = []): void
    {
        $this->gate($request);
        $this->respond(fn (): array => ['ok' => true] + $this->fantasy()->trophies()->hallOfFame());
    }

    /** GET /fantasy/divisions — moje divize a tabulka; ?id= jiná skupina */
    public function divisions(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $id = (int) ($request->all()['id'] ?? 0);
        $this->respond(function () use ($user, $id): array {
            $f = $this->fantasy();
            $cs = $this->optionalClubSeason($user);
            $myClub = $cs === null ? 0 : (int) $cs['club_id'];
            $sid = $this->seasonId();
            $division = $id > 0 ? $f->divisions()->table($id, $myClub) : ($cs === null ? null : $f->divisions()->forClub($sid, $myClub));
            $groups = array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'tier' => (int) $r['tier'], 'members' => (int) $r['members']],
                $f->db->fetchAll('SELECT d.id, d.name, d.tier, (SELECT COUNT(*) FROM fantasy_division_members m WHERE m.division_id = d.id) members FROM fantasy_divisions d WHERE d.season_id = ? ORDER BY d.tier, d.group_no', [$sid]));

            return ['ok' => true, 'division' => $division, 'divisions' => $groups];
        });
    }

    /** GET /fantasy/special/premier-league */
    public function premierLeague(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->respond(function () use ($user): array {
            $club = $this->fantasy()->clubs->findByUser((int) $user['id']);

            return ['ok' => true] + $this->fantasy()->premierLeague()->overview($this->seasonId(), $club === null ? null : (int) $club['id']);
        });
    }

    /** POST /fantasy/special/premier-league/{id}/entry {picks: [id×3], captain} + hlavička Idempotency-Key */
    public function premierLeagueEntry(Request $request, array $params = []): void
    {
        $user = $this->gate($request);
        $this->mutation($user);
        $input = $request->all();
        $key = $this->idempotencyKey($request);
        $this->respond(function () use ($user, $input, $params, $key): array {
            $f = $this->fantasy();
            $club = $f->clubs->findByUser((int) $user['id']) ?? throw FantasyException::notFound('Fantasy klub zatím nemáš.');

            $input = ['gameweek' => (int) ($params['id'] ?? 0)] + array_intersect_key($input, array_flip(['picks', 'captain']));

            return $f->idempotency->run((int) $user['id'], 'special.entry', $key, $input, fn (): array => [200, ['ok' => true,
                'gameweek' => $f->premierLeague()->enter($club, $input['gameweek'], $input)]])[1];
        });
    }

    private function idempotencyKey(Request $request): string
    {
        $key = $request->header('Idempotency-Key');
        if ($key === '' || strlen($key) > 80) {
            throw FantasyException::invalid('IDEMPOTENCY_KEY_REQUIRED', 'Chybí hlavička Idempotency-Key.');
        }

        return $key;
    }

    private function currentSeasonId(): ?int
    {
        $s = $this->fantasy()->seasons->current();

        return $s === null ? null : (int) $s['id'];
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
