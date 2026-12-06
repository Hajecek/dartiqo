<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Career\CareerEngine;
use App\Career\Engine\NewsArticleWriter;
use App\Career\Http\CareerJson;
use App\Career\Http\CareerViews;
use App\Core\Request;

/**
 * Kariéra pro mobilní aplikaci. Uživatel výhradně z Bearer tokenu; id kariéry se vždy
 * ověřuje proti němu (CareerAccess). Mutace přijímají Idempotency-Key a expected_version.
 */
final class CareerController extends ApiController
{
    /** @param array<string, string> $params */
    public function index(Request $request, array $params = []): void
    {
        $userId = (int) $this->requireUser($request)['id'];
        CareerJson::run(static fn (): array => ['careers' => CareerEngine::make()->list($userId)]);
    }

    /** @param array<string, string> $params */
    public function abilityPreview(Request $request, array $params = []): void
    {
        $userId = (int) $this->requireUser($request)['id'];
        CareerJson::run(static fn (): array => CareerEngine::make()->abilityPreview($userId));
    }

    /** @param array<string, string> $params */
    public function store(Request $request, array $params = []): void
    {
        $userId = (int) $this->requireUser($request)['id'];
        CareerJson::run(static function () use ($request, $userId): array {
            $raw = $request->all();
            $raw['idempotency_key'] = CareerJson::idempotencyKey($request);

            return CareerEngine::make()->create($userId, $raw);
        });
    }

    /** @param array<string, string> $params */
    public function show(Request $request, array $params = []): void
    {
        $userId = (int) $this->requireUser($request)['id'];
        CareerJson::run(static fn (): array => ['state' => CareerEngine::make()->state($userId, (string) ($params['id'] ?? ''))]);
    }

    /** @param array<string, string> $params */
    public function advance(Request $request, array $params = []): void
    {
        $userId = (int) $this->requireUser($request)['id'];
        CareerJson::run(static fn (): array => CareerEngine::make()->advance($userId, (string) ($params['id'] ?? ''), $request->all(), CareerJson::idempotencyKey($request)));
    }

    /** @param array<string, string> $params */
    public function decide(Request $request, array $params = []): void
    {
        $userId = (int) $this->requireUser($request)['id'];
        CareerJson::run(static fn (): array => CareerEngine::make()->decide($userId, (string) ($params['id'] ?? ''), (int) ($params['eventId'] ?? 0), $request->all(), CareerJson::idempotencyKey($request)));
    }

    /** @param array<string, string> $params */
    public function rename(Request $request, array $params = []): void
    {
        $userId = (int) $this->requireUser($request)['id'];
        CareerJson::run(static fn (): array => CareerEngine::make()->rename($userId, (string) ($params['id'] ?? ''), $request->all(), CareerJson::idempotencyKey($request)));
    }

    /** @param array<string, string> $params */
    public function destroy(Request $request, array $params = []): void
    {
        $userId = (int) $this->requireUser($request)['id'];
        CareerJson::run(static fn (): array => CareerEngine::make()->delete($userId, (string) ($params['id'] ?? ''), CareerJson::idempotencyKey($request)));
    }

    // ───────────── fáze 2–4 ─────────────

    /** @param array<string, string> $params */
    public function match(Request $request, array $params = []): void
    {
        $userId = (int) $this->requireUser($request)['id'];
        CareerJson::run(static fn (): array => CareerEngine::make()->match($userId, (string) ($params['id'] ?? ''), (int) ($params['matchId'] ?? 0)));
    }

    /** @param array<string, string> $params */
    public function forecast(Request $request, array $params = []): void
    {
        $userId = (int) $this->requireUser($request)['id'];
        CareerJson::run(static fn (): array => CareerEngine::make()->forecast($userId, (string) ($params['id'] ?? ''), (int) ($params['matchId'] ?? 0)));
    }

    /** @param array<string, string> $params */
    public function dart(Request $request, array $params = []): void
    {
        $userId = (int) $this->requireUser($request)['id'];
        CareerJson::run(static fn (): array => CareerEngine::make()->dart($userId, (string) ($params['id'] ?? ''), (int) ($params['matchId'] ?? 0), $request->all()));
    }

    /** @param array<string, string> $params */
    public function autoplay(Request $request, array $params = []): void
    {
        $userId = (int) $this->requireUser($request)['id'];
        CareerJson::run(static fn (): array => CareerEngine::make()->autoplay($userId, (string) ($params['id'] ?? ''), (int) ($params['matchId'] ?? 0), $request->all()));
    }

    /** @param array<string, string> $params */
    public function undo(Request $request, array $params = []): void
    {
        $userId = (int) $this->requireUser($request)['id'];
        CareerJson::run(static fn (): array => CareerEngine::make()->undoDart($userId, (string) ($params['id'] ?? ''), (int) ($params['matchId'] ?? 0)));
    }

    /** @param array<string, string> $params */
    public function training(Request $request, array $params = []): void
    {
        $userId = (int) $this->requireUser($request)['id'];
        CareerJson::run(static fn (): array => CareerEngine::make()->train($userId, (string) ($params['id'] ?? ''), $request->all(), CareerJson::idempotencyKey($request)));
    }

    /** @param array<string, string> $params */
    public function equipment(Request $request, array $params = []): void
    {
        $userId = (int) $this->requireUser($request)['id'];
        CareerJson::run(static fn (): array => CareerEngine::make()->buyEquipment($userId, (string) ($params['id'] ?? ''), $request->all(), CareerJson::idempotencyKey($request)));
    }

    /** @param array<string, string> $params */
    public function sponsor(Request $request, array $params = []): void
    {
        $userId = (int) $this->requireUser($request)['id'];
        CareerJson::run(static fn (): array => CareerEngine::make()->sponsor($userId, (string) ($params['id'] ?? ''), (int) ($params['sponsorId'] ?? 0), $request->all(), CareerJson::idempotencyKey($request)));
    }

    /** Článek ke zprávě. Poprvé ho napíše AI (může trvat desítky sekund), pak se čte z DB. */
    public function newsArticle(Request $request, array $params = []): void
    {
        $userId = (int) $this->requireUser($request)['id'];
        CareerJson::run(static function () use ($userId, $params): array {
            $engine = CareerEngine::make();
            $career = $engine->careerRow($userId, (string) ($params['id'] ?? ''));

            return ['article' => (new NewsArticleWriter(career_db()))->article($career, (int) ($params['newsId'] ?? 0))];
        });
    }

    /** @param array<string, string> $params */
    public function view(Request $request, array $params = []): void
    {
        $userId = (int) $this->requireUser($request)['id'];
        CareerJson::run(static fn (): array => CareerViews::data($userId, (string) ($params['id'] ?? ''), (string) ($params['view'] ?? ''), $request, $params));
    }
}
