<?php

declare(strict_types=1);

namespace App\Tournaments\Community;

use App\Tournaments\Ingest\Facts;
use App\Tournaments\Support\Text;
use App\Tournaments\TournamentHub;
use InvalidArgumentException;

/**
 * Claim Tournament: žádost organizátora → schválení adminem → oprávnění upravovat. Pole, která organizátor
 * upraví, se zamknou (automatický import je už nepřepíše; rozpor jde adminovi jako konflikt).
 */
final class Claims
{
    /** Pole, která smí ověřený organizátor měnit. */
    public const EDITABLE = ['title', 'description', 'dart_type', 'category', 'game_format', 'rules', 'start_date', 'end_date', 'start_time',
        'registration_time', 'registration_deadline', 'city', 'region', 'venue_name', 'street', 'postal_code', 'website_url', 'contact_public',
        'registration_url', 'entry_fee', 'currency', 'max_players', 'prize_money', 'availability'];

    public function __construct(private readonly TournamentHub $hub)
    {
    }

    public function request(int $userId, int $tournamentId, array $in): int
    {
        $org = Text::clean($in['organization'] ?? null, 190);
        $contact = Text::clean($in['contact'] ?? null, 190);
        if ($org === null || $contact === null) {
            throw new InvalidArgumentException('Vyplň organizaci a kontakt, přes který tě ověříme.');
        }
        $db = $this->hub->db;
        if ($db->fetch("SELECT id FROM tournament_claim_requests WHERE tournament_id = ? AND user_id = ? AND status = 'pending'", [$tournamentId, $userId]) !== null) {
            throw new InvalidArgumentException('Žádost už čeká na ověření.');
        }
        $t = $this->hub->repo->find($tournamentId);
        if ($t !== null && (int) ($t['claimed_by_user_id'] ?? 0) > 0) {
            throw new InvalidArgumentException('Turnaj už spravuje ověřený organizátor.');
        }
        $this->hub->rates->hit('u' . $userId, 'claim', 5, 86400);
        $id = $db->insert('tournament_claim_requests', [
            'tournament_id' => $tournamentId, 'user_id' => $userId, 'organization' => $org, 'role_title' => Text::clean($in['role'] ?? null, 96),
            'contact' => $contact, 'evidence' => Text::clean($in['evidence'] ?? null, 1000),
        ]);
        $this->hub->audit->record($userId, 'claim_request', 'tournament', $tournamentId, $org);

        return $id;
    }

    public function decide(int $adminId, int $claimId, bool $approve, ?string $note): void
    {
        $db = $this->hub->db;
        $claim = $db->fetch("SELECT * FROM tournament_claim_requests WHERE id = ? AND status = 'pending'", [$claimId]) ?? throw new InvalidArgumentException('Žádost nenalezena nebo už vyřízená.');
        $db->transaction(function () use ($db, $claim, $approve, $note, $adminId): void {
            $db->update('tournament_claim_requests', ['status' => $approve ? 'approved' : 'rejected', 'admin_note' => Text::clean($note, 500), 'decided_by' => $adminId, 'decided_at' => gmdate('Y-m-d H:i:s')], 'id = :where_id', ['where_id' => (int) $claim['id']]);
            if ($approve) {
                $t = $this->hub->repo->find((int) $claim['tournament_id']);
                $this->hub->repo->update((int) $claim['tournament_id'], ['claimed_by_user_id' => (int) $claim['user_id'], 'verification_status' => 'organizer_verified']);
                if ($t !== null && $t['organizer_id'] !== null) {
                    $db->query('UPDATE tournament_organizers SET verified_user_id = ? WHERE id = ?', [(int) $claim['user_id'], (int) $t['organizer_id']]);
                }
                $db->query("UPDATE tournament_claim_requests SET status = 'rejected', admin_note = 'Turnaj převzal jiný organizátor.' WHERE tournament_id = ? AND status = 'pending'", [(int) $claim['tournament_id']]);
            }
        });
        $this->hub->audit->record($adminId, $approve ? 'claim_approve' : 'claim_reject', 'claim', $claimId, $note);
    }

    public function canEdit(int $userId, array $t): bool
    {
        return (int) ($t['claimed_by_user_id'] ?? 0) === $userId && $userId > 0;
    }

    /**
     * Úprava ověřeným organizátorem. Změněná pole se zamknou a zapíšou do historie; změna času/místa upozorní hráče.
     *
     * @param array<string, mixed> $in
     * @return list<string> změněná pole
     */
    public function edit(int $userId, array $t, array $in): array
    {
        if (!$this->canEdit($userId, $t)) {
            throw new \App\Safety\Exceptions\ForbiddenException('Turnaj můžeš upravovat až po ověření jako organizátor.');
        }
        $merged = [];
        foreach (Facts::FIELDS as $f) {
            $merged[$f] = array_key_exists($f, $in) ? $in[$f] : \App\Tournaments\TournamentRepository::value($t, $f);
        }
        $merged['title'] = $in['title'] ?? $t['title'];
        $merged['country_code'] = $t['country_code'];
        $facts = Facts::normalize($merged, $t['primary_source_url']);
        $changes = [];
        $update = [];
        foreach (self::EDITABLE as $f) {
            if (!array_key_exists($f, $in)) {
                continue;
            }
            $old = \App\Tournaments\TournamentRepository::value($t, $f);
            $new = $facts[$f];
            if ((string) $old === (string) $new) {
                continue;
            }
            $update[$f] = $new;
            $changes[] = $f;
            $this->hub->repo->recordChange((int) $t['id'], $f, $old, $new, 'organizer', null, $userId);
        }
        if ($changes === []) {
            return [];
        }
        $update['locked_fields'] = array_merge(\App\Tournaments\TournamentRepository::locked($t), $changes);
        $update['last_changed_at'] = gmdate('Y-m-d H:i:s');
        if (array_intersect($changes, ['street', 'venue_name', 'city']) !== []) {
            $update['lat'] = null;
            $update['lng'] = null;
            $update['geo_precision'] = 'none';
        }
        $this->hub->repo->update((int) $t['id'], $update);
        if (in_array($t['status'], ['published', 'postponed'], true) && array_intersect($changes, Facts::NOTIFY_FIELDS) !== []) {
            $this->hub->repo->setStatus((int) $t['id'], 'updated', 'Upraveno organizátorem');
        }
        if (array_intersect($changes, Facts::NOTIFY_FIELDS) !== []) {
            $this->hub->notifier->changed((int) $t['id'], array_values(array_intersect($changes, Facts::NOTIFY_FIELDS)));
        }
        $this->hub->audit->record($userId, 'organizer_edit', 'tournament', (int) $t['id'], implode(',', $changes));

        return $changes;
    }

    /** Organizátor oznámí zrušení (nebo odklad). */
    public function setStatus(int $userId, array $t, string $status, ?string $reason): void
    {
        if (!$this->canEdit($userId, $t)) {
            throw new \App\Safety\Exceptions\ForbiddenException('Jen ověřený organizátor může měnit stav turnaje.');
        }
        if (!in_array($status, ['cancelled', 'postponed', 'published'], true)) {
            throw new InvalidArgumentException('Neplatný stav.');
        }
        $this->hub->repo->recordChange((int) $t['id'], 'status', $t['status'], $status, 'organizer', null, $userId);
        $this->hub->repo->setStatus((int) $t['id'], $status, Text::clean($reason, 255) ?? ($status === 'cancelled' ? 'Zrušeno organizátorem' : null));
        $this->hub->repo->update((int) $t['id'], ['locked_fields' => array_merge(\App\Tournaments\TournamentRepository::locked($t), ['status'])]);
        if ($status !== 'published') {
            $this->hub->notifier->changed((int) $t['id'], [$status]);
        }
        $this->hub->audit->record($userId, 'organizer_status', 'tournament', (int) $t['id'], $status);
    }

    public function postUpdate(int $userId, array $t, string $body): void
    {
        if (!$this->canEdit($userId, $t)) {
            throw new \App\Safety\Exceptions\ForbiddenException('Aktuality zveřejňuje jen ověřený organizátor.');
        }
        $text = Text::clean($body, 2000);
        if ($text === null) {
            throw new InvalidArgumentException('Napiš text aktuality.');
        }
        $this->hub->rates->hit('u' . $userId, 'org_update', 20, 86400);
        $this->hub->db->insert('tournament_updates', ['tournament_id' => (int) $t['id'], 'author_id' => $userId, 'body' => $text]);
    }
}
