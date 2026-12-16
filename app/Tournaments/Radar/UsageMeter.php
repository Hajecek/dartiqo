<?php

declare(strict_types=1);

namespace App\Tournaments\Radar;

use App\Core\Database;
use App\Tournaments\TournamentSettings;

/**
 * Skutečná spotřeba API (tokeny, web search volání, požadavky) a odhad ceny podle cen v nastavení.
 * Před každým placeným voláním hlídá denní a měsíční rozpočet a denní limit web search.
 */
final class UsageMeter
{
    public function __construct(private readonly Database $db, private readonly TournamentSettings $settings)
    {
    }

    /** @param array{input_tokens?: int, cached_tokens?: int, output_tokens?: int} $tokens */
    public function record(string $provider, string $operation, ?string $model, array $tokens, int $webCalls, bool $ok, ?string $error = null, ?int $jobId = null, ?float $flatCost = null, int $requests = 1): float
    {
        $in = (int) ($tokens['input_tokens'] ?? 0);
        $cached = (int) ($tokens['cached_tokens'] ?? 0);
        $out = (int) ($tokens['output_tokens'] ?? 0);
        [$pIn, $pCached, $pOut] = $this->settings->modelPrice($model);
        $cost = $flatCost ?? (
            max(0, $in - $cached) / 1e6 * $pIn
            + $cached / 1e6 * $pCached
            + $out / 1e6 * $pOut
            + $webCalls / 1000 * $this->settings->float('price_web_search_per_k')
        );
        $this->db->insert('tournament_api_usage', [
            'provider' => $provider, 'operation' => mb_substr($operation, 0, 48), 'model' => $model, 'job_id' => $jobId,
            'input_tokens' => $in, 'cached_tokens' => $cached, 'output_tokens' => $out, 'web_search_calls' => $webCalls,
            'requests' => $requests, 'cost_usd' => round($cost, 5), 'ok' => $ok ? 1 : 0, 'error' => $error === null ? null : mb_substr($error, 0, 500),
        ]);

        return $cost;
    }

    /** @return array{cost: float, input: int, output: int, web: int, requests: int} */
    public function since(string $from): array
    {
        $r = $this->db->fetch('SELECT COALESCE(SUM(cost_usd),0) c, COALESCE(SUM(input_tokens),0) i, COALESCE(SUM(output_tokens),0) o, COALESCE(SUM(web_search_calls),0) w, COALESCE(SUM(requests),0) r FROM tournament_api_usage WHERE created_at >= ?', [$from]) ?? [];

        return ['cost' => round((float) ($r['c'] ?? 0), 4), 'input' => (int) ($r['i'] ?? 0), 'output' => (int) ($r['o'] ?? 0), 'web' => (int) ($r['w'] ?? 0), 'requests' => (int) ($r['r'] ?? 0)];
    }

    /** @return array{cost: float, input: int, output: int, web: int, requests: int} */
    public function today(): array
    {
        return $this->since($this->localMidnightUtc());
    }

    /** @return array{cost: float, input: int, output: int, web: int, requests: int} */
    public function month(): array
    {
        $tz = new \DateTimeZone($this->settings->string('schedule_timezone'));
        $start = (new \DateTimeImmutable('first day of this month 00:00', $tz))->setTimezone(new \DateTimeZone('UTC'));

        return $this->since($start->format('Y-m-d H:i:s'));
    }

    /** Vyhodí BudgetExceeded, když další placené volání překročí limit. */
    public function assertCanSpend(bool $webSearch = false, float $estimate = 0.0): void
    {
        $today = $this->today();
        if ($today['cost'] + $estimate >= $this->settings->float('daily_budget_usd')) {
            throw new BudgetExceeded('Denní rozpočet API (' . $this->settings->float('daily_budget_usd') . ' USD) je vyčerpaný.');
        }
        if ($this->month()['cost'] + $estimate >= $this->settings->float('monthly_budget_usd')) {
            throw new BudgetExceeded('Měsíční rozpočet API (' . $this->settings->float('monthly_budget_usd') . ' USD) je vyčerpaný.');
        }
        if ($webSearch && $today['web'] >= $this->settings->int('daily_web_search_limit')) {
            throw new BudgetExceeded('Denní limit web search volání (' . $this->settings->int('daily_web_search_limit') . ') je vyčerpaný.');
        }
    }

    private function localMidnightUtc(): string
    {
        $tz = new \DateTimeZone($this->settings->string('schedule_timezone'));

        return (new \DateTimeImmutable('today 00:00', $tz))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
