<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Repositories\RankedRepository;
use App\Services\OnlineMatchException;
use App\Services\RankedLeagues;

/** Ranked: liga a body hráče, žebříček ligy a hledání soupeře. */
final class RankedController extends ApiController
{
    /** @param array<string, string> $params */
    public function overview(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->json(['ok' => true] + (new RankedRepository(db()))->overview((int) $user['id']));
    }

    /** @param array<string, string> $params */
    public function leaderboard(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $raw = $request->input('tier');
        $repository = new RankedRepository(db());
        $tier = is_numeric($raw) ? RankedLeagues::clampTier((int) $raw) : $repository->standing(db(), (int) $user['id'])['tier'];
        $this->json([
            'ok' => true,
            'tier' => $tier,
            'league' => RankedLeagues::key($tier),
            'leagueName' => RankedLeagues::name($tier),
            'players' => $repository->leaderboard($tier, (int) $user['id']),
        ]);
    }

    /**
     * Celkový žebříček přes všechny ligy, po stránkách: ?offset=0&limit=50.
     *
     * @param array<string, string> $params
     */
    public function overall(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $offset = $request->input('offset');
        $limit = $request->input('limit');
        $this->json(['ok' => true] + (new RankedRepository(db()))->overall(
            (int) $user['id'],
            is_numeric($offset) ? (int) $offset : 0,
            is_numeric($limit) ? (int) $limit : 50
        ));
    }

    /** @param array<string, string> $params */
    public function queue(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        try {
            $found = (new RankedRepository(db()))->queue($user);
        } catch (OnlineMatchException $e) {
            $payload = ['ok' => false, 'message' => $e->getMessage()];
            if ($e->error !== null) {
                $payload['code'] = $e->error;
            }
            if ($e->match !== null) {
                $payload['match'] = $e->match;
            }
            $this->json($payload, $e->status);
        }
        $this->json(['ok' => true, 'match' => $found['match'], 'searching' => $found['searching']]);
    }

    /** @param array<string, string> $params */
    public function versus(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $id = strtolower((string) ($params['id'] ?? ''));
        if (preg_match('/^[0-9a-f]{24}$/', $id) !== 1) {
            $this->json(['ok' => false, 'message' => 'Neplatné id zápasu.'], 422);
        }
        try {
            $versus = (new RankedRepository(db()))->versus((int) $user['id'], $id);
        } catch (OnlineMatchException $e) {
            $this->json(['ok' => false, 'message' => $e->getMessage()], $e->status);
        }
        $this->json(['ok' => true] + $versus);
    }
}