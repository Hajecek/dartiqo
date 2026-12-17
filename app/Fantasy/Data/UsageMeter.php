<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

use App\Core\Database;
use App\Fantasy\FantasySettings;

/**
 * Skutečná spotřeba OpenAI ve fantasy_api_usage a odhad ceny podle ceníku v nastavení.
 * Před každým placeným voláním hlídá denní a měsíční rozpočet a denní limit web search.
 * Nad prahem budget_throttle_pct běží jen prioritní úlohy (výsledky probíhajícího kola).
 */
final class UsageMeter
{
    public function __construct(private readonly Database $db, private readonly FantasySettings $settings)
    {
    }

    /** @param array{input_tokens?: int, cached_tokens?: int, output_tokens?: int} $tokens */
    public function record(string $operation, ?string $model, array $tokens, int $webCalls, bool $ok, ?string $error = null, ?int $jobId = null): float
    {
        $in = (int) ($tokens['input_tokens'] ?? 0);
        $cached = (int) ($tokens['cached_tokens'] ?? 0);
        $out = (int) ($tokens['output_tokens'] ?? 0);
        [$pIn, $pCached, $pOut] = $this->settings->modelPrice($model);
        $cost = max(0, $in - $cached) / 1e6 * $pIn + $cached / 1e6 * $pCached + $out / 1e6 * $pOut
            + $webCalls / 1000 * $this->settings->float('price_web_search_per_k');
        $this->db->insert('fantasy_api_usage', [
            'provider' => 'openai', 'operation' => mb_substr($operation, 0, 48), 'model' => $model, 'job_id' => $jobId,
            'input_tokens' => $in, 'cached_tokens' => $cached, 'output_tokens' => $out, 'web_search_calls' => $webCalls,
            'cost_usd' => round($cost, 5), 'ok' => $ok ? 1 : 0, 'error' => $error === null ? null : mb_substr($error, 0, 500),
        ]);

        return $cost;
    }

    /** @return array{cost: float, input: int, output: int, web: int, requests: int} */
    public function since(string $fromUtc): array
    {
        $r = $this->db->fetch('SELECT COALESCE(SUM(cost_usd),0) c, COALESCE(SUM(input_tokens),0) i, COALESCE(SUM(output_tokens),0) o, COALESCE(SUM(web_search_calls),0) w, COALESCE(SUM(requests),0) r FROM fantasy_api_usage WHERE created_at >= ?', [$fromUtc]) ?? [];

        return ['cost' => round((float) ($r['c'] ?? 0), 4), 'input' => (int) ($r['i'] ?? 0), 'output' => (int) ($r['o'] ?? 0), 'web' => (int) ($r['w'] ?? 0), 'requests' => (int) ($r['r'] ?? 0)];
    }

    /** @return array{cost: float, input: int, output: int, web: int, requests: int} */
    public function today(): array
    {
        return $this->since($this->localStartUtc('today 00:00'));
    }

    /** @return array{cost: float, input: int, output: int, web: int, requests: int} */
    public function month(): array
    {
        return $this->since($this->localStartUtc('first day of this month 00:00'));
    }

    /** Podíl vyčerpaného měsíčního rozpočtu 0–100+. */
    public function monthPct(): float
    {
        $budget = $this->settings->float('monthly_budget_usd');

        return $budget <= 0 ? 100.0 : round($this->month()['cost'] / $budget * 100, 1);
    }

    /** Vyhodí BudgetExceeded, když by další placené volání překročilo limit. */
    public function assertCanSpend(bool $webSearch, bool $priority = false): void
    {
        $today = $this->today();
        if ($today['cost'] >= $this->settings->float('daily_budget_usd')) {
            throw new BudgetExceeded('Denní rozpočet OpenAI (' . $this->settings->float('daily_budget_usd') . ' USD) je vyčerpaný.');
        }
        $pct = $this->monthPct();
        if ($pct >= 100) {
            throw new BudgetExceeded('Měsíční rozpočet OpenAI (' . $this->settings->float('monthly_budget_usd') . ' USD) je vyčerpaný.');
        }
        if (!$priority && $pct >= $this->settings->int('budget_throttle_pct')) {
            throw new BudgetExceeded('Spotřeba ' . $pct . ' % měsíčního rozpočtu: běží jen prioritní úlohy.');
        }
        if ($webSearch && $today['web'] >= $this->settings->int('daily_web_search_limit')) {
            throw new BudgetExceeded('Denní limit web search volání (' . $this->settings->int('daily_web_search_limit') . ') je vyčerpaný.');
        }
    }

    private function localStartUtc(string $expr): string
    {
        $tz = new \DateTimeZone($this->settings->string('schedule_timezone'));
        $now = \App\Fantasy\Support\Clock::now()->setTimezone($tz);

        return $now->modify($expr)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
