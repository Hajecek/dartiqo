<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\View;
use App\Tournaments\TournamentHub;
use App\Tournaments\TournamentPayload;

/** Veřejná stránka sdíleného turnaje (/tournaments/{uuid}): jen viditelné turnaje, bez osobních údajů hráčů. */
final class TournamentPublicController
{
    public function show(Request $request, array $params = []): void
    {
        $uuid = (string) ($params['uuid'] ?? '');
        if (preg_match('/^[0-9a-f\-]{36}$/', $uuid) !== 1) {
            app()->abort(404);
        }
        $hub = TournamentHub::instance();
        $t = TournamentHub::installedIn($hub->db) ? $hub->repo->visible($uuid) : null;
        if ($t === null) {
            app()->abort(404);
        }
        $links = array_slice($hub->repo->links((int) $t['id']), 0, 5);
        header('X-Robots-Tag: noindex');
        View::render('public.tournament', [
            'title' => $t['title'] . ' | Turnaj | Dartiqo',
            'bodyClass' => '',
            'tournament' => TournamentPayload::detail($t, null, ['sources' => array_map(static fn (array $l): array => ['url' => (string) $l['url'], 'host' => preg_replace('/^www\./', '', (string) parse_url((string) $l['url'], PHP_URL_HOST))], $links)]),
        ], 'layouts.public');
    }
}
