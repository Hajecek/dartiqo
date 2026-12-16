<?php

declare(strict_types=1);

namespace App\Social\Messages\Cards;

use App\Social\Messages\Battles\BattleRepository;
use App\Social\Messages\Duels\DuelRepository;
use App\Social\SocialPeople;

/**
 * Data pro vykreslení stránky karet: hráče a výzvy načte najednou (žádné N+1 dotazy).
 * Karty si v prefetch() řeknou, co chtějí, a present() pak čte z mezipaměti.
 */
final class CardContext
{
    /** @var array<int, true> */
    private array $wantUsers = [];
    /** @var array<int, true> */
    private array $wantBattles = [];
    /** @var array<int, array<string, mixed>> */
    private array $users = [];
    /** @var array<int, array<string, mixed>> */
    private array $battles = [];
    /** @var array<int, true> */
    private array $wantDuels = [];
    /** @var array<int, array<string, mixed>> */
    private array $duels = [];
    /** @var array<int, array<int, array<string, mixed>>> pokusy duelů: [duel_id => [user_id => pokus]] */
    private array $attempts = [];

    public function __construct(
        public readonly int $viewer,
        private readonly SocialPeople $people,
        private readonly BattleRepository $battleRepo,
        private readonly ?DuelRepository $duelRepo = null,
    ) {
    }

    public function wantUser(int $id): void
    {
        if ($id > 0 && !isset($this->users[$id])) {
            $this->wantUsers[$id] = true;
        }
    }

    public function wantBattle(int $id): void
    {
        if ($id > 0 && !isset($this->battles[$id])) {
            $this->wantBattles[$id] = true;
        }
    }

    public function wantDuel(int $id): void
    {
        if ($id > 0 && !isset($this->duels[$id])) {
            $this->wantDuels[$id] = true;
        }
    }

    public function load(): void
    {
        if ($this->wantDuels !== [] && $this->duelRepo !== null) {
            $ids = array_keys($this->wantDuels);
            foreach ($this->duelRepo->byIds($ids) as $id => $duel) {
                $this->duels[$id] = $duel;
                $this->wantUser((int) $duel['challenger_id']);
                $this->wantUser((int) $duel['opponent_id']);
            }
            $this->attempts += $this->duelRepo->attemptsFor($ids) + array_fill_keys($ids, []);
            $this->wantDuels = [];
        }
        if ($this->wantBattles !== []) {
            foreach ($this->battleRepo->byIds(array_keys($this->wantBattles)) as $id => $battle) {
                $this->battles[$id] = $battle;
                $this->wantUser((int) $battle['challenger_id']);
                $this->wantUser((int) $battle['opponent_id']);
            }
            $this->wantBattles = [];
        }
        if ($this->wantUsers !== []) {
            $this->users += $this->people->users(array_keys($this->wantUsers));
            $this->wantUsers = [];
        }
    }

    /**
     * Víc hráčů najednou (jeden dotaz na chybějící), klíčované id.
     *
     * @param list<int> $ids
     * @return array<int, array<string, mixed>>
     */
    public function users(array $ids): array
    {
        $missing = array_values(array_filter($ids, fn (int $id): bool => !isset($this->users[$id])));
        if ($missing !== []) {
            foreach ($missing as $id) {
                $this->wantUser($id);
            }
            $this->load();
        }
        $out = [];
        foreach ($ids as $id) {
            if (isset($this->users[$id])) {
                $out[$id] = $this->users[$id];
            }
        }

        return $out;
    }

    /** Hráč pro klienta (publicId, jméno, fotka); neznámý = prázdný záznam. @return array<string, mixed> */
    public function user(int $id): array
    {
        if (!isset($this->users[$id])) {
            $this->wantUser($id);
            $this->load();
        }

        return $this->users[$id] ?? ['publicId' => '', 'username' => '', 'first' => '', 'last' => '', 'photo' => null];
    }

    /** @return array<string, mixed>|null */
    public function battle(int $id): ?array
    {
        if (!isset($this->battles[$id])) {
            $this->wantBattle($id);
            $this->load();
        }

        return $this->battles[$id] ?? null;
    }

    /** @return array<string, mixed>|null */
    public function duel(int $id): ?array
    {
        if (!isset($this->duels[$id])) {
            $this->wantDuel($id);
            $this->load();
        }

        return $this->duels[$id] ?? null;
    }

    /** @return array<int, array<string, mixed>> pokusy duelu podle hráče */
    public function attempts(int $duelId): array
    {
        return $this->attempts[$duelId] ?? [];
    }
}
