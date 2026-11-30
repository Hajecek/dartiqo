<?php

declare(strict_types=1);

namespace App\Career\Http;

use App\Career\CareerEngine;
use App\Career\Support\CareerException;
use App\Core\Request;

/** Čtecí pohledy kariéry pro API (aplikace) i web. Jeden zdroj dat pro obě rozhraní. */
final class CareerViews
{
    /**
     * @param array<string, string> $params
     * @return array<string, mixed>
     */
    public static function data(int $userId, string $publicId, string $view, Request $request, array $params = []): array
    {
        $view = $view !== '' ? $view : (isset($params['playerId']) ? 'player' : (isset($params['tournamentId']) ? 'tournament' : ''));
        $engine = CareerEngine::make();
        $q = $engine->queries;
        $page = max(1, (int) $request->input('page', '1'));

        return match ($view) {
            'rankings' => $q->rankings($userId, $publicId, $request->input('system', 'pdc_order_of_merit'), $page),
            'players' => $q->players($userId, $publicId, $request->input('search'), $request->input('filter', 'all'), $page),
            'player' => $q->player($userId, $publicId, (int) ($params['playerId'] ?? 0)),
            'tournament' => $q->tournament($userId, $publicId, (int) ($params['tournamentId'] ?? 0)),
            'calendar' => ['calendar' => $engine->calendar($userId, $publicId)],
            'finance' => $q->finance($userId, $publicId, $page),
            'news' => ['news' => $q->news(self::career($engine, $userId, $publicId), 100)],
            'achievements' => ['achievements' => $q->achievements(self::career($engine, $userId, $publicId))],
            'history' => [
                'history' => $q->history($career = self::career($engine, $userId, $publicId)),
                'results' => $q->userResults($career),
                'rivals' => $q->rivals($career),
            ],
            default => throw new CareerException('Neznámý pohled.', 404, 'not_found'),
        };
    }

    /** @return array<string, mixed> */
    private static function career(CareerEngine $engine, int $userId, string $publicId): array
    {
        return $engine->careerRow($userId, $publicId);
    }
}
