<?php

declare(strict_types=1);

namespace App\Social\Messages\Cards;

use App\Social\Messages\Leagues\LeagueService;
use App\Social\Messages\Leagues\LeagueTable;

/**
 * `league_result`: výsledek ligového zápasu (`match`) nebo vyhodnocení ligy (`final`) s tabulkou.
 * Posílá ho server po zápisu výsledku z logu zápasu.
 */
final class LeagueResultCard extends AbstractCard
{
    public function __construct(private readonly LeagueService $leagues)
    {
    }

    public function kind(): string
    {
        return 'league_result';
    }

    public function clientSendable(): bool
    {
        return false;
    }

    public function validate(int $from, int $to, array $input): array
    {
        throw new \InvalidArgumentException('Výsledky ligy posílá server.');
    }

    public function fallback(?array $attachment): string
    {
        return self::text($attachment);
    }

    /** @param array<string, mixed>|null $attachment */
    public static function text(?array $attachment): string
    {
        return '🏆 ' . (string) ($attachment['text'] ?? 'Výsledek ligy');
    }

    public function present(array $row, array $attachment, CardContext $context): ?array
    {
        $repo = $this->leagues->repo();
        $final = ($attachment['final'] ?? false) === true;
        $match = $final ? null : $repo->matchById((int) ($attachment['match'] ?? 0));
        $league = $repo->byId($final ? (int) ($attachment['league'] ?? 0) : (int) ($match['league_id'] ?? 0));
        if ($league === null || (!$final && $match === null)) {
            return null;
        }
        $matches = $repo->matches((int) $league['id']);
        $joined = $repo->joinedIds((int) $league['id']);
        $users = $context->users(array_values(array_unique([...$joined, ...($match === null ? [] : [(int) $match['home_id'], (int) $match['away_id']])])));
        $table = array_map(static function (array $r) use ($users): array {
            $r['player'] = $users[$r['userId']] ?? null;
            unset($r['userId']);

            return $r;
        }, LeagueTable::compute($league, $matches, $joined));

        return ['leagueResult' => [
            'final' => $final,
            'leagueId' => (string) $league['uuid'],
            'title' => (string) $league['title'],
            'season' => (int) $league['season'],
            'match' => $match === null ? null : $this->leagues->fixtureView($context->viewer, $league, $match, $users),
            'table' => $final ? $table : array_slice($table, 0, 4),
            'leaders' => $final ? LeagueTable::leaders($table) : [],
            'winner' => $final && $league['winner_id'] !== null ? ($users[(int) $league['winner_id']] ?? null) : null,
        ]];
    }
}
