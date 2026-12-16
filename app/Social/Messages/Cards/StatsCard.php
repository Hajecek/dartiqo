<?php

declare(strict_types=1);

namespace App\Social\Messages\Cards;

use App\Social\Messages\PlayerStats;

/**
 * `player_statistics`: sdílení vlastních statistik. Čísla počítá server z dohraných zápasů autora
 * (klient posílá jen období), takže je nejde zfalšovat.
 */
final class StatsCard extends AbstractCard
{
    public function __construct(private readonly PlayerStats $stats)
    {
    }

    public function kind(): string
    {
        return 'player_statistics';
    }

    public function validate(int $from, int $to, array $input): array
    {
        $period = is_string($input['period'] ?? null) ? $input['period'] : '30d';
        if (!in_array($period, PlayerStats::PERIODS, true)) {
            throw new \InvalidArgumentException('Neznámé období statistik.');
        }

        return ['data' => ['period' => $period, 'stats' => $this->stats->summary($from, $period), 'generatedAt' => gmdate('Y-m-d\TH:i:s\Z')], 'text' => ''];
    }

    public function fallback(?array $attachment): string
    {
        return self::text($attachment);
    }

    /** @param array<string, mixed>|null $attachment */
    public static function text(?array $attachment): string
    {
        $avg = $attachment['stats']['average'] ?? null;

        return '📊 Statistiky' . ($avg === null ? '' : ': průměr ' . number_format((float) $avg, 2, ',', ''));
    }

    public function prefetch(array $attachment, CardContext $context): void
    {
    }

    public function present(array $row, array $attachment, CardContext $context): ?array
    {
        return ['statistics' => [
            'player' => $context->user((int) $row['author_id']),
            'period' => (string) ($attachment['period'] ?? '30d'),
            'stats' => is_array($attachment['stats'] ?? null) ? $attachment['stats'] : [],
            'generatedAt' => $attachment['generatedAt'] ?? null,
        ]];
    }
}
