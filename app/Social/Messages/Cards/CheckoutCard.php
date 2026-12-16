<?php

declare(strict_types=1);

namespace App\Social\Messages\Cards;

use App\Social\Messages\CheckoutSolver;

/**
 * `checkout`: asistent zavření (`@dartiqo checkout 121`). Cestu počítá server deterministicky,
 * klient posílá jen skóre.
 */
final class CheckoutCard extends AbstractCard
{
    /** Příkaz v textu zprávy: „@dartiqo checkout 121“ (velikost písmen nehraje roli). */
    public const COMMAND = '/^@dartiqo\s+checkout\s+(\d{1,3})\s*$/iu';

    public function kind(): string
    {
        return 'checkout';
    }

    public function validate(int $from, int $to, array $input): array
    {
        $score = self::int($input['score'] ?? null);
        if ($score === null) {
            throw new \InvalidArgumentException('Zadej skóre 2–170.');
        }

        return ['data' => CheckoutSolver::solve($score), 'text' => ''];
    }

    public function fallback(?array $attachment): string
    {
        return self::text($attachment);
    }

    /** @param array<string, mixed>|null $attachment */
    public static function text(?array $attachment): string
    {
        $score = (int) ($attachment['score'] ?? 0);
        $route = $attachment['routes'][0]['darts'] ?? null;

        return '🎯 Checkout ' . $score . ': ' . (is_array($route) ? implode(' · ', array_column($route, 'label')) : 'nejde zavřít');
    }

    public function present(array $row, array $attachment, CardContext $context): ?array
    {
        return ['checkout' => [
            'score' => (int) ($attachment['score'] ?? 0),
            'routes' => is_array($attachment['routes'] ?? null) ? $attachment['routes'] : [],
            'setup' => $attachment['setup'] ?? null,
        ]];
    }

    /** Skóre z příkazu v textu, nebo null. */
    public static function command(string $body): ?int
    {
        return preg_match(self::COMMAND, trim($body), $m) === 1 ? (int) $m[1] : null;
    }
}
