<?php

declare(strict_types=1);

namespace App\Social\Messages;

use App\Social\SocialPeople;

/** Kdo komu smí psát a kam zpráva padne (konverzace, nebo žádost). */
final class MessageRules
{
    /** Po tolika dnech od smazání žádosti smí pisatel poslat novou. */
    public const REDELIVERY_DAYS = 30;

    public function __construct(
        private readonly MessageRepository $repo,
        private readonly SocialPeople $people,
    ) {
    }

    /**
     * @param array<string, mixed>|null $conversation řádek konverzace načtený pod zámkem (jinak se načte)
     * @return array{can: bool, reason: ?string, box: 'inbox'|'request'}
     *   reason: self, blocked, private, unavailable, pending, declined
     */
    public function canMessage(int $from, int $to, ?array $conversation = null): array
    {
        if ($from === $to) {
            return self::no('self');
        }
        if ($this->people->blockedEitherWay($from, $to)) {
            return self::no('blocked');
        }
        $recipient = $this->people->userById($to);
        if ($recipient === null || $recipient['status'] !== 'active') {
            return self::no('unavailable');
        }
        $conversation ??= $this->repo->conversationByPair($from, $to);
        // Kdo hráče nesmí vidět (soukromý profil bez přátelství), ten mu nesmí ani psát.
        // Výjimka: soukromý hráč napsal první (nebo už v konverzaci psal), takže mu druhý smí odpovědět.
        if (!$this->people->canSee($from, $to) && !$this->wroteFirst($to, $conversation)) {
            return self::no('private');
        }

        // Přátelé a lidé, které příjemce sleduje, jdou rovnou do konverzací.
        $direct = in_array($to, $this->people->friendIds($from), true) || $this->repo->follows($to, $from);
        // Řádek bez zprávy (právě založený v transakci) se bere jako žádná konverzace.
        if ($conversation === null || $conversation['last_message_id'] === null) {
            return ['can' => true, 'reason' => null, 'box' => $direct ? 'inbox' : 'request'];
        }
        if ($conversation['state'] === 'active') {
            return ['can' => true, 'reason' => null, 'box' => 'inbox'];
        }
        // Otevřená žádost: odpověď příjemce ji přijímá, vznik přátelství / sledování také.
        if ((int) $conversation['requested_by'] !== $from || $direct) {
            return ['can' => true, 'reason' => null, 'box' => 'inbox'];
        }
        $declinedAt = $this->repo->member((int) $conversation['id'], $to)['declined_at'] ?? null;
        if ($declinedAt === null) {
            return self::no('pending');
        }
        // Smazanou žádost pisatel nepozná; po 30 dnech smí poslat novou.
        if (strtotime((string) $declinedAt . ' UTC') > time() - self::REDELIVERY_DAYS * 86400) {
            return self::no('declined');
        }

        return ['can' => true, 'reason' => null, 'box' => 'request'];
    }

    /**
     * Psal `$who` v konverzaci (založil žádost, nebo poslal zprávu)? Řádek bez zprávy se nepočítá.
     *
     * @param array<string, mixed>|null $conversation
     */
    private function wroteFirst(int $who, ?array $conversation): bool
    {
        if ($conversation === null || $conversation['last_message_id'] === null) {
            return false;
        }

        return (int) $conversation['requested_by'] === $who || $this->repo->hasMessageFrom((int) $conversation['id'], $who);
    }

    /** @return array{can: bool, reason: string, box: 'request'} */
    private static function no(string $reason): array
    {
        return ['can' => false, 'reason' => $reason, 'box' => 'request'];
    }
}
