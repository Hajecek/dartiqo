<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Career\CareerEngine;
use App\Career\Http\CareerJson;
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
}
