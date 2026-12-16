<?php

declare(strict_types=1);

namespace App\Social\Messages\Cards;

use App\Core\Database;
use App\Social\Messages\Battles\BattleRepository;
use App\Social\Messages\Battles\BattleService;
use App\Social\Messages\MessageRepository;
use App\Social\Messages\PlayerStats;
use App\Social\SocialPeople;

/**
 * Registr Smart Message Cards. Nový typ zprávy: třída implementující MessageCard a řádek v cards().
 * Typy z dalších fází (training_challenge, tournament_invite, poll, dart_clip, daily_duel, league_invite,
 * live_match, personal_record) se přidají stejně; dokud nejsou tady, server je odmítne jako neznámé.
 */
final class MessageCards
{
    /** @var array<string, MessageCard>|null */
    private ?array $cards = null;

    public function __construct(
        private readonly BattleService $battles,
        private readonly PlayerStats $stats,
        private readonly SocialPeople $people,
        private readonly BattleRepository $battleRepo,
    ) {
    }

    public static function make(Database $social, Database $main, SocialPeople $people): self
    {
        $repo = new BattleRepository($social);

        return new self(new BattleService($repo, new MessageRepository($social), $people, $main), new PlayerStats($main), $people, $repo);
    }

    public function battles(): BattleService
    {
        return $this->battles;
    }

    /** @return array<string, MessageCard> */
    public function cards(): array
    {
        if ($this->cards === null) {
            $this->cards = [];
            foreach ([
                new BattleCard($this->battles),
                new MatchResultCard(),
                new CheckoutCard(),
                new StatsCard($this->stats),
                new SystemEventCard(),
            ] as $card) {
                $this->cards[$card->kind()] = $card;
            }
        }

        return $this->cards;
    }

    public function get(string $kind): ?MessageCard
    {
        return $this->cards()[$kind] ?? null;
    }

    /** Třídy karet podle typu: zástupný text jde spočítat bez instancí (statické volání). */
    public const TEXTS = [
        'dart_challenge' => BattleCard::class,
        'match_result' => MatchResultCard::class,
        'checkout' => CheckoutCard::class,
        'player_statistics' => StatsCard::class,
        'system_event' => SystemEventCard::class,
    ];

    /** Zástupný text karty pro starší aplikace, push a citace; neznámý typ null. @param array<string, mixed>|null $attachment */
    public static function fallbackText(string $kind, ?array $attachment): ?string
    {
        $class = self::TEXTS[$kind] ?? null;

        return $class === null ? null : $class::text($attachment);
    }

    public function context(int $viewer): CardContext
    {
        return new CardContext($viewer, $this->people, $this->battleRepo);
    }

    /** @return list<string> */
    public function kinds(): array
    {
        return array_keys($this->cards());
    }
}
