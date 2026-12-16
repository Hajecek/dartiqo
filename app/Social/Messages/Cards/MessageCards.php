<?php

declare(strict_types=1);

namespace App\Social\Messages\Cards;

use App\Core\Database;
use App\Social\Messages\Battles\BattleRepository;
use App\Social\Messages\Battles\BattleService;
use App\Social\Messages\Duels\DuelRepository;
use App\Social\Messages\Duels\DuelService;
use App\Social\Messages\Leagues\LeagueRepository;
use App\Social\Messages\Leagues\LeagueService;
use App\Social\Messages\Watch\WatchProviders;
use App\Social\Messages\Watch\WatchService;
use App\Social\Messages\MessageRepository;
use App\Social\Messages\PlayerStats;
use App\Social\Messages\Streaks\PairStreaks;
use App\Social\SocialPeople;

/**
 * Registr Smart Message Cards. Nový typ zprávy: třída implementující MessageCard a řádek v cards().
 * Typy z dalších fází (training_challenge, tournament_invite, poll, dart_clip, league_invite,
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
        private readonly ?DuelService $duels = null,
        private readonly ?PairStreaks $streaks = null,
        private readonly ?LeagueService $leagues = null,
        private readonly ?MessageRepository $messages = null,
        private readonly ?WatchService $watch = null,
    ) {
    }

    public static function make(Database $social, Database $main, SocialPeople $people): self
    {
        $repo = new BattleRepository($social);
        $messages = new MessageRepository($social);
        $streaks = new PairStreaks($social);
        $duels = new DuelService(new DuelRepository($social), $messages, $people, $main, $streaks);

        $leagues = new LeagueService(new LeagueRepository($social), $messages, $people, $main);

        return new self(new BattleService($repo, $messages, $people, $main), new PlayerStats($main), $people, $repo, $duels, $streaks, $leagues, $messages,
            new WatchService($social, $messages, WatchProviders::make($main, $people), $people));
    }

    public function battles(): BattleService
    {
        return $this->battles;
    }

    public function duels(): DuelService
    {
        return $this->duels ?? throw new \LogicException('Daily Duel není zapojený.');
    }

    public function streaks(): PairStreaks
    {
        return $this->streaks ?? throw new \LogicException('Dart Streak není zapojený.');
    }

    public function watch(): WatchService
    {
        return $this->watch ?? throw new \LogicException('Watch Together není zapojený.');
    }

    public function leagues(): LeagueService
    {
        return $this->leagues ?? throw new \LogicException('Group League není zapojená.');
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
                ...($this->duels === null ? [] : [new DuelCard($this->duels), new DuelResultCard()]),
                ...($this->leagues === null || $this->messages === null ? [] : [new LeagueCard($this->leagues, $this->messages), new LeagueResultCard($this->leagues)]),
                ...($this->watch === null ? [] : [new WatchMatchCard($this->watch)]),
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
        'daily_duel' => DuelCard::class,
        'duel_result' => DuelResultCard::class,
        'league' => LeagueCard::class,
        'league_result' => LeagueResultCard::class,
        'watch_match' => WatchMatchCard::class,
    ];

    /** Zástupný text karty pro starší aplikace, push a citace; neznámý typ null. @param array<string, mixed>|null $attachment */
    public static function fallbackText(string $kind, ?array $attachment): ?string
    {
        $class = self::TEXTS[$kind] ?? null;

        return $class === null ? null : $class::text($attachment);
    }

    public function context(int $viewer): CardContext
    {
        return new CardContext($viewer, $this->people, $this->battleRepo, $this->duels?->repo());
    }

    /** @return list<string> */
    public function kinds(): array
    {
        return array_keys($this->cards());
    }
}
