<?php

declare(strict_types=1);

namespace App\Social\Messages\Cards;

use App\Social\Messages\Battles\BattleRepository;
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

    public function __construct(
        public readonly int $viewer,
        private readonly SocialPeople $people,
        private readonly BattleRepository $battleRepo,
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

    public function load(): void
    {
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
}
