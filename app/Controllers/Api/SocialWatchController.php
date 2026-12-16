<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Social\Messages\CheckoutCoach;
use App\Social\Messages\MessageRepository;
use App\Social\Messages\MessageService;
use App\Social\SocialPeople;

/** Dartiqo Social: Watch Together a vysvětlení checkoutu. */
final class SocialWatchController extends ApiController
{
    /** GET /social/watch/sources — zdroje zápasů a zápasy, které teď můžu sdílet. */
    public function sources(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn (): array => ['ok' => true, 'sources' => $this->service()->cards()->watch()->sources((int) $user['id'])]);
    }

    /** GET /social/watch/{uuid} — živý stav sdíleného zápasu (klient obnovuje podle refreshSeconds). */
    public function show(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(fn (): array => ['ok' => true, 'watch' => $this->service()->cards()->watch()->show((int) $user['id'], (string) ($params['uuid'] ?? ''))]);
    }

    /** POST /social/watch/{uuid}/vote (pick=home|away) — tip na vítěze. */
    public function vote(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->run(function () use ($request, $user, $params): array {
            \App\Safety\SafetyShield::instance()->rates()->hit((int) $user['id'], 'watch_vote', 30, 60);

            return ['ok' => true, 'watch' => $this->service()->cards()->watch()->vote((int) $user['id'], (string) ($params['uuid'] ?? ''), $request->input('pick'))];
        });
    }

    /** POST /social/checkout/explain (score, route=0|1) — vysvětlení cesty (AI jen když ho server zapnul). */
    public function explainCheckout(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $score = $request->input('score');
        $route = $request->input('route', '0');
        $this->run(function () use ($user, $score, $route): array {
            if (!ctype_digit($score) || (int) $score < 2 || (int) $score > 170) {
                throw new \InvalidArgumentException('Zadej skóre 2–170.');
            }

            return ['ok' => true, 'explanation' => (new CheckoutCoach(social_db()))->explain((int) $user['id'], (int) $score, ctype_digit($route) ? (int) $route : 0)];
        });
    }

    private function service(): MessageService
    {
        return new MessageService(new MessageRepository(social_db()), new SocialPeople(db()));
    }
}
