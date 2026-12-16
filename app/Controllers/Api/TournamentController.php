<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Social\Messages\MessageRepository;
use App\Social\Messages\MessageService;
use App\Social\SocialPeople;
use App\Tournaments\Community\Claims;
use App\Tournaments\Community\Comments;
use App\Tournaments\Community\Engagement;
use App\Tournaments\Community\Finder;
use App\Tournaments\Community\Preferences;
use App\Tournaments\Community\Reports;
use App\Tournaments\Community\Submissions;
use App\Tournaments\Ingest\Facts;
use App\Tournaments\Radar\Regions;
use App\Tournaments\TournamentHub;
use App\Tournaments\TournamentPayload;
use App\Tournaments\TournamentQuery;

/**
 * Tournament Hub API (/api/v1/tournaments). Jen přihlášení hráči (token). Vše se validuje na serveru;
 * hráči vidí jen publikované, aktualizované, odložené a zrušené turnaje.
 */
final class TournamentController extends ApiController
{
    private ?TournamentHub $hub = null;
    private ?SocialPeople $people = null;

    /** GET /tournaments/meta — číselníky pro filtry a formuláře. */
    public function meta(Request $request, array $params = []): void
    {
        $this->requireUser($request);
        $countries = [];
        foreach (Regions::COUNTRIES as $code => $c) {
            $countries[] = ['code' => $code, 'name' => $c['name'], 'regions' => array_keys($c['regions'])];
        }
        $this->json(['ok' => true, 'categories' => array_map(static fn (string $k, string $v): array => ['key' => $k, 'label' => $v], array_keys(Facts::CATEGORIES), Facts::CATEGORIES),
            'radii' => TournamentQuery::RADII, 'countries' => $countries,
            'reportReasons' => array_map(static fn (string $k, string $v): array => ['key' => $k, 'label' => $v], array_keys(Reports::REASONS), Reports::REASONS)]);
    }

    /** GET /tournaments/home?lat&lng&type — sekce hlavní obrazovky jedním voláním. */
    public function home(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($request, $user): array {
            $uid = (int) $user['id'];
            $in = $request->all();
            $base = ['type' => $in['type'] ?? 'ALL', 'lat' => $in['lat'] ?? null, 'lng' => $in['lng'] ?? null, 'cancelled' => '0', 'limit' => 12];
            $query = new TournamentQuery($this->hub()->db);
            $sections = [];
            $prefs = (new Preferences($this->hub()->db))->get($uid);
            $rec = $base + ['sort' => 'date'];
            if ($prefs['enabled']) {
                $rec['type'] = $prefs['dartType'] !== 'ALL' && ($in['type'] ?? 'ALL') === 'ALL' ? $prefs['dartType'] : $rec['type'];
                $rec['maxFee'] = $prefs['maxEntryFee'];
                if ($prefs['homeLat'] !== null && $prefs['maxDistanceKm'] !== null) {
                    $rec['lat'] = $prefs['homeLat'];
                    $rec['lng'] = $prefs['homeLng'];
                    $rec['radius'] = Finder::snapRadius($prefs['maxDistanceKm']);
                }
            } elseif (($in['lat'] ?? null) !== null) {
                $rec['radius'] = 100;
            }
            $sections['recommended'] = $query->search(TournamentQuery::filters($rec))['items'];
            $sections['nearby'] = ($in['lat'] ?? null) !== null ? $query->search(TournamentQuery::filters($base + ['radius' => (string) ($in['radius'] ?? 50), 'sort' => 'distance']))['items'] : [];
            $sections['weekend'] = $query->search(TournamentQuery::filters($base + ['when' => 'weekend']))['items'];
            $sections['upcoming'] = $query->search(TournamentQuery::filters($base))['items'];
            $sections['new'] = $query->search(TournamentQuery::filters($base + ['when' => 'new', 'sort' => 'new']))['items'];
            $ids = [];
            foreach ($sections as $rows) {
                foreach ($rows as $r) {
                    $ids[] = (int) $r['id'];
                }
            }
            $states = $this->engagement()->states($uid, array_values(array_unique($ids)));
            $out = [];
            foreach ($sections as $k => $rows) {
                $out[$k] = array_map(static fn (array $r): array => TournamentPayload::card($r, $states[(int) $r['id']] ?? null), $rows);
            }

            return ['ok' => true, 'sections' => $out, 'radarEnabled' => $prefs['enabled']];
        });
    }

    /** GET /tournaments — vyhledávání a filtry (q, type, country, region, city, from, to, when, lat, lng, radius, bbox, maxFee, category, sort, limit, offset). */
    public function index(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn (): array => $this->list((int) $user['id'], TournamentQuery::filters($request->all())));
    }

    /** GET /tournaments/map — markery pro výřez mapy (bbox) nebo okruh. */
    public function map(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($request, $user): array {
            $f = TournamentQuery::filters(['limit' => 200] + $request->all());
            $f['limit'] = 200;
            $res = (new TournamentQuery($this->hub()->db))->search($f);
            $items = array_values(array_filter($res['items'], static fn (array $r): bool => $r['lat'] !== null));
            $states = $this->engagement()->states((int) $user['id'], array_map(static fn (array $r): int => (int) $r['id'], $items));

            return ['ok' => true, 'items' => array_map(static fn (array $r): array => TournamentPayload::card($r, $states[(int) $r['id']] ?? null), $items), 'total' => $res['total'], 'withoutLocation' => $res['total'] - count($items)];
        });
    }

    /** GET /tournaments/saved */
    public function saved(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn (): array => $this->list((int) $user['id'], TournamentQuery::filters(['limit' => 200] + $request->all()), $this->engagement()->savedIds((int) $user['id'])));
    }

    /** GET /tournaments/mine — kam jdu / co mě zajímá, mé návrhy a turnaje, které spravuji. */
    public function mine(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($user, $request): array {
            $uid = (int) $user['id'];
            $past = $request->input('past') === '1';
            $f = TournamentQuery::filters(['limit' => 200, 'from' => $past ? '2020-01-01' : null]);
            $attending = $this->list($uid, $f, $this->engagement()->attendingIds($uid), $past)['items'];
            $db = $this->hub()->db;
            $submitted = array_map(static fn (array $r): array => ['id' => (string) $r['uuid'], 'title' => (string) $r['title'], 'startDate' => $r['start_date'], 'city' => $r['city'], 'status' => (string) $r['status'], 'statusReason' => $r['status_reason']],
                $db->fetchAll('SELECT * FROM tournaments WHERE created_by_user_id = ? ORDER BY created_at DESC LIMIT 50', [$uid]));
            $managed = array_map(static fn (array $r): array => TournamentPayload::card($r), $db->fetchAll("SELECT * FROM tournaments WHERE claimed_by_user_id = ? AND status <> 'rejected' ORDER BY start_date LIMIT 100", [$uid]));

            return ['ok' => true, 'attending' => $attending, 'submitted' => $submitted, 'managed' => $managed];
        });
    }

    /** GET /tournaments/calendar?from&to — turnaje v rozsahu dat (kalendář). */
    public function calendar(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($request, $user): array {
            $in = $request->all();
            $from = Facts::date($in['from'] ?? null) ?? date('Y-m-01');
            $to = Facts::date($in['to'] ?? null) ?? date('Y-m-t', strtotime($from));
            if ((strtotime($to) - strtotime($from)) > 62 * 86400 || $to < $from) {
                throw new \InvalidArgumentException('Rozsah kalendáře může mít nejvýš 2 měsíce.');
            }
            $f = TournamentQuery::filters(['from' => max($from, date('Y-m-d', time() - 62 * 86400)), 'to' => $to, 'limit' => 200] + $in);
            $f['from'] = $from;

            return $this->list((int) $user['id'], $f, null, true);
        });
    }

    /** GET /tournaments/{id} */
    public function show(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($user, $params, $request): array {
            $uid = (int) $user['id'];
            $t = $this->visible($params, $uid);
            $id = (int) $t['id'];
            $db = $this->hub()->db;
            if (($request->all()['lat'] ?? null) !== null && $t['lat'] !== null && is_numeric($request->all()['lat']) && is_numeric($request->all()['lng'] ?? null)) {
                $t['distance_km'] = \App\Tournaments\Geo\Distance::km((float) $request->all()['lat'], (float) $request->all()['lng'], (float) $t['lat'], (float) $t['lng']);
            }
            $sources = array_map(static fn (array $l): array => ['host' => preg_replace('/^www\./', '', (string) parse_url((string) $l['url'], PHP_URL_HOST)), 'url' => (string) $l['url'], 'type' => (string) $l['source_type'],
                'lastSeenAt' => gmdate('Y-m-d\TH:i:s\Z', strtotime((string) $l['last_seen_at'] . ' UTC'))], $this->hub()->repo->links($id));
            $changes = array_map(static fn (array $c): array => ['field' => (string) $c['field'], 'old' => $c['old_value'], 'new' => $c['new_value'], 'origin' => (string) $c['origin'], 'at' => gmdate('Y-m-d\TH:i:s\Z', strtotime((string) $c['created_at'] . ' UTC'))],
                $db->fetchAll("SELECT * FROM tournament_change_history WHERE tournament_id = ? AND state = 'applied' AND field IN ('start_date','start_time','venue_name','street','city','status') AND old_value IS NOT NULL ORDER BY id DESC LIMIT 10", [$id]));
            $updates = array_map(static fn (array $u): array => ['body' => (string) $u['body'], 'at' => gmdate('Y-m-d\TH:i:s\Z', strtotime((string) $u['created_at'] . ' UTC'))],
                $db->fetchAll('SELECT * FROM tournament_updates WHERE tournament_id = ? ORDER BY id DESC LIMIT 20', [$id]));
            $org = null;
            if ($t['organizer_name'] !== null || $t['organizer_id'] !== null) {
                $o = $t['organizer_id'] !== null ? $db->fetch('SELECT * FROM tournament_organizers WHERE id = ?', [(int) $t['organizer_id']]) : null;
                $org = ['name' => (string) ($t['organizer_name'] ?? $o['name'] ?? ''), 'website' => $o['website_url'] ?? null, 'verified' => (int) ($t['claimed_by_user_id'] ?? 0) > 0];
            }
            $claim = $db->fetch('SELECT status FROM tournament_claim_requests WHERE tournament_id = ? AND user_id = ? ORDER BY id DESC LIMIT 1', [$id, $uid]);
            $state = $this->engagement()->states($uid, [$id])[$id];

            return ['ok' => true, 'tournament' => TournamentPayload::detail($t, $state, [
                'sources' => $sources, 'changes' => $changes, 'updates' => $updates, 'organizer' => $org,
                'friends' => $this->engagement()->friends($uid, $id),
                'canEdit' => (new Claims($this->hub()))->canEdit($uid, $t),
                'claim' => $claim['status'] ?? ((int) ($t['claimed_by_user_id'] ?? 0) > 0 ? 'taken' : null),
                'commentCount' => (int) ($db->fetch("SELECT COUNT(*) c FROM tournament_comments WHERE tournament_id = ? AND channel = 'comment' AND deleted_at IS NULL", [$id])['c'] ?? 0),
            ])];
        });
    }

    /** POST /tournaments/{id}/save (on=1|0) */
    public function save(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($user, $params, $request): array {
            $t = $this->visible($params, (int) $user['id']);
            $this->engagement()->save((int) $user['id'], (int) $t['id'], $request->input('on', '1') !== '0');

            return ['ok' => true, 'saved' => $request->input('on', '1') !== '0'];
        });
    }

    /** POST /tournaments/{id}/attend (status=going|interested|none, visibility=friends|private) */
    public function attend(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($user, $params, $request): array {
            $t = $this->visible($params, (int) $user['id']);
            $this->hub()->rates->hit('u' . $user['id'], 'attend', 60, 3600);
            $this->engagement()->attend((int) $user['id'], (int) $t['id'], $request->input('status'), $request->input('visibility', 'friends'));
            $this->hub()->notifier->flush(20);
            $state = $this->engagement()->states((int) $user['id'], [(int) $t['id']])[(int) $t['id']];

            return ['ok' => true, 'myStatus' => $state['my'], 'goingCount' => $state['going'], 'interestedCount' => $state['interested'],
                'notice' => 'Účast v Dartiqo není registrace. Přihlas se u pořadatele.'];
        });
    }

    /** POST /tournaments/{id}/report (reason, note) */
    public function report(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($user, $params, $request): array {
            $t = $this->visible($params, (int) $user['id']);
            $this->hub()->rates->hit('u' . $user['id'], 'report', 20, 86400);
            (new Reports($this->hub()->db))->report((int) $user['id'], (int) $t['id'], $request->input('reason'), $request->input('note'));

            return ['ok' => true, 'message' => 'Díky, informaci prověříme.'];
        });
    }

    /** GET /tournaments/{id}/calendar.ics */
    public function ics(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        try {
            $t = $this->visible($params, (int) $user['id']);
        } catch (\App\Social\SocialNotFound $e) {
            $this->json(['ok' => false, 'message' => $e->getMessage()], 404);
        }
        if ($t['start_date'] === null) {
            $this->json(['ok' => false, 'message' => 'Turnaj zatím nemá termín.'], 422);
        }
        header('Content-Type: text/calendar; charset=utf-8');
        header('Content-Disposition: attachment; filename="turnaj.ics"');
        echo TournamentPayload::ics($t, 'https://dartiqo.cz');
        exit;
    }

    /** GET /tournaments/{id}/poster — jen plakáty nahrané hráčem nebo organizátorem k zobrazenému turnaji. */
    public function poster(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        try {
            $t = $this->visible($params, (int) $user['id']);
        } catch (\App\Social\SocialNotFound $e) {
            $this->json(['ok' => false, 'message' => $e->getMessage()], 404);
        }
        try {
            $path = $t['poster_path'] !== null ? $this->submissions()->path((string) $t['poster_path']) : null;
        } catch (\InvalidArgumentException) {
            $path = null;
        }
        if ($path === null || !is_file($path) || !str_ends_with($path, '.jpg')) {
            $this->json(['ok' => false, 'message' => 'Turnaj nemá plakát.'], 404);
        }
        \App\Services\FileResponse::send($request, $path, 'image/jpeg');
    }

    /** GET|POST /tournaments/{id}/comments (channel=comment|chat) */
    public function comments(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($user, $params, $request): array {
            $t = $this->visible($params, (int) $user['id']);
            $c = new Comments($this->hub()->db, $this->people(), $this->hub()->rates);
            $channel = $request->input('channel', 'comment');
            if ($request->method() === 'POST') {
                $c->add((int) $user['id'], (int) $t['id'], $channel, $request->input('body'));
            }
            $before = (int) $request->input('before', '0');

            return ['ok' => true, 'comments' => $c->list((int) $user['id'], (int) $t['id'], $channel, $before > 0 ? $before : null)];
        });
    }

    /** POST /tournaments/comments/{uuid}/delete */
    public function deleteComment(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($user, $params): array {
            (new Comments($this->hub()->db, $this->people(), $this->hub()->rates))->delete((int) $user['id'], (string) ($params['uuid'] ?? ''), ($user['role'] ?? '') === 'admin');

            return ['ok' => true];
        });
    }

    /** POST /tournaments/{id}/invite (friends[] = publicId) — pozvánka kamarádům jako Tournament Message Card. */
    public function invite(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($user, $params, $request): array {
            $t = $this->visible($params, (int) $user['id']);
            $friends = $request->all()['friends'] ?? [];
            $friends = is_array($friends) ? array_slice(array_values(array_filter($friends, 'is_string')), 0, 20) : [];
            if ($friends === []) {
                throw new \InvalidArgumentException('Vyber kamarády.');
            }
            $service = new MessageService(new MessageRepository(social_db()), $this->people());
            $sent = 0;
            foreach ($friends as $publicId) {
                try {
                    $service->send((int) $user['id'], $publicId, 'tinv-' . $t['uuid'] . '-' . substr(hash('sha256', $publicId), 0, 8), 'Pojď se mnou na turnaj?', null, 'tournament', ['tournament' => (string) $t['uuid']]);
                    $sent++;
                } catch (\InvalidArgumentException | \App\Social\SocialNotFound) {
                }
            }

            return ['ok' => true, 'sent' => $sent];
        });
    }

    /** POST /tournaments/{id}/claim (organization, role, contact, evidence) */
    public function claim(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($user, $params, $request): array {
            $t = $this->visible($params, (int) $user['id']);
            (new Claims($this->hub()))->request((int) $user['id'], (int) $t['id'], $request->all());

            return ['ok' => true, 'message' => 'Žádost jsme přijali. Po ověření tě budeme kontaktovat.'];
        });
    }

    /** POST /tournaments/{id}/edit — úprava ověřeným organizátorem. */
    public function edit(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($user, $params, $request): array {
            $t = $this->hub()->repo->findByUuid((string) ($params['id'] ?? '')) ?? throw new \App\Social\SocialNotFound('Turnaj nenalezen.');
            $in = Submissions::snake(array_intersect_key($request->all(), array_flip(array_map(static fn (string $f): string => lcfirst(str_replace('_', '', ucwords($f, '_'))), Claims::EDITABLE))));
            unset($in['confidence']);
            $changed = (new Claims($this->hub()))->edit((int) $user['id'], $t, $in);

            return ['ok' => true, 'changed' => $changed];
        });
    }

    /** POST /tournaments/{id}/status (status=cancelled|postponed|published, reason) — organizátor. */
    public function status(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($user, $params, $request): array {
            $t = $this->hub()->repo->findByUuid((string) ($params['id'] ?? '')) ?? throw new \App\Social\SocialNotFound('Turnaj nenalezen.');
            (new Claims($this->hub()))->setStatus((int) $user['id'], $t, $request->input('status'), $request->input('reason'));

            return ['ok' => true];
        });
    }

    /** POST /tournaments/{id}/updates (body) — aktualita organizátora. */
    public function postUpdate(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($user, $params, $request): array {
            $t = $this->hub()->repo->findByUuid((string) ($params['id'] ?? '')) ?? throw new \App\Social\SocialNotFound('Turnaj nenalezen.');
            (new Claims($this->hub()))->postUpdate((int) $user['id'], $t, $request->input('body'));

            return ['ok' => true];
        });
    }

    /** GET|POST /tournaments/radar — preference Tournament Radaru. */
    public function radar(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($user, $request): array {
            $prefs = new Preferences($this->hub()->db);

            return ['ok' => true, 'radar' => $request->method() === 'POST' ? $prefs->save((int) $user['id'], $request->all()) : $prefs->get((int) $user['id'])];
        });
    }

    /** POST /tournaments/finder (q, lat?, lng?, web=1?) — AI Tournament Finder. */
    public function finder(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($user, $request): array {
            $in = $request->all();
            $here = ['lat' => is_numeric($in['lat'] ?? null) ? (float) $in['lat'] : null, 'lng' => is_numeric($in['lng'] ?? null) ? (float) $in['lng'] : null];
            $r = $this->ai(fn (): array => (new Finder($this->hub()))->find((int) $user['id'], $request->input('q'), $here, $request->input('web') === '1'));
            $states = $this->engagement()->states((int) $user['id'], array_map(static fn (array $x): int => (int) $x['id'], $r['result']['items']));

            return ['ok' => true, 'interpretation' => $r['interpretation'], 'parsed' => $r['parsed'],
                'items' => array_map(static fn (array $x): array => TournamentPayload::card($x, $states[(int) $x['id']] ?? null), $r['result']['items']),
                'total' => $r['result']['total'], 'web' => $r['web']];
        });
    }

    /** POST /tournaments/scan (multipart `file`: fotka, screenshot nebo PDF) — AI Poster Scan → předvyplněný formulář. */
    public function scan(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $file = $_FILES['file'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $this->json(['ok' => false, 'message' => in_array($file['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'Soubor je moc velký.' : 'Chybí soubor.'], 422);
        }
        $this->run(fn (): array => $this->ai(fn (): array => ['ok' => true] + $this->submissions()->scanPoster((int) $user['id'], (string) $file['tmp_name'])));
    }

    /** POST /tournaments/import-url (url) — předvyplnění z odkazu. */
    public function importUrl(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn (): array => $this->ai(fn (): array => ['ok' => true] + $this->submissions()->fromUrl((int) $user['id'], $request->input('url'))));
    }

    /** POST /tournaments/submit (fakta formuláře, posterToken?) — návrh turnaje hráčem (jde ke schválení). */
    public function submit(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($user, $request): array {
            $in = $request->all();
            $facts = is_array($in['tournament'] ?? null) ? $in['tournament'] : $in;
            unset($facts['posterToken']);

            return ['ok' => true] + $this->submissions()->submit((int) $user['id'], $facts, is_string($in['posterToken'] ?? null) ? $in['posterToken'] : null);
        });
    }

    /**
     * @param array<string, mixed> $f
     * @param list<int>|null $only
     * @return array<string, mixed>
     */
    private function list(int $uid, array $f, ?array $only = null, bool $includePast = false): array
    {
        $res = (new TournamentQuery($this->hub()->db))->search($f, $only, $includePast);
        $states = $this->engagement()->states($uid, array_map(static fn (array $r): int => (int) $r['id'], $res['items']));

        return ['ok' => true, 'items' => array_map(static fn (array $r): array => TournamentPayload::card($r, $states[(int) $r['id']] ?? null), $res['items']),
            'total' => $res['total'], 'nextOffset' => $f['offset'] + count($res['items']) < $res['total'] ? $f['offset'] + count($res['items']) : null];
    }

    /** @return array<string, mixed> */
    private function visible(array $params, int $uid): array
    {
        return Engagement::assertVisible($this->hub()->repo->findByUuid((string) ($params['id'] ?? '')));
    }

    /**
     * Výpadek AI nebo vyčerpaný rozpočet → 503 s lidskou zprávou (bez detailů o poskytovateli).
     *
     * @param callable(): array<string, mixed> $action
     * @return array<string, mixed>
     */
    private function ai(callable $action): array
    {
        try {
            return $action();
        } catch (\App\Tournaments\Radar\BudgetExceeded) {
            $this->json(['ok' => false, 'message' => 'AI funkce je dnes vytížená. Zkus to prosím později nebo vyplň údaje ručně.'], 503);
        } catch (\App\Tournaments\Radar\ProviderUnavailable) {
            $this->json(['ok' => false, 'message' => 'AI teď není dostupná. Zkus to za chvíli nebo vyplň údaje ručně.'], 503);
        }
    }

    private function hub(): TournamentHub
    {
        if ($this->hub === null) {
            $this->hub = TournamentHub::instance();
            if (!TournamentHub::installedIn($this->hub->db)) {
                $this->json(['ok' => false, 'message' => 'Tournament Hub zatím není na serveru zapnutý.'], 503);
            }
        }

        return $this->hub;
    }

    private function people(): SocialPeople
    {
        return $this->people ??= new SocialPeople(db());
    }

    private function engagement(): Engagement
    {
        return new Engagement($this->hub()->db, $this->people(), $this->hub()->notifier);
    }

    private function submissions(): Submissions
    {
        return new Submissions($this->hub(), dirname(__DIR__, 3) . '/storage/tournaments/posters');
    }
}
