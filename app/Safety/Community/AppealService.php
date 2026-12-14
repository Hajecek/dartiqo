<?php

declare(strict_types=1);

namespace App\Safety\Community;

use App\Safety\ModerationState;
use App\Safety\SafetyShield;
use App\Safety\Strikes\StrikeService;
use InvalidArgumentException;

/**
 * Odvolání proti zamítnutí, odstranění nebo sankci. Jedno odvolání na rozhodnutí,
 * do 30 dní. Uznané odvolání obsah zveřejní a zruší související strike i sankci.
 */
final class AppealService
{
    public function __construct(private readonly SafetyShield $shield)
    {
    }

    /** @return array{appealId: string, status: string} */
    public function appealJob(int $userId, string $jobPublicId, string $statement): array
    {
        $statement = trim($statement);
        if (mb_strlen($statement) < 5 || mb_strlen($statement) > 1000) {
            throw new InvalidArgumentException('Napiš, proč nesouhlasíš (5–1000 znaků).');
        }
        $db = $this->shield->social();

        return $db->transaction(function () use ($db, $userId, $jobPublicId, $statement): array {
            $job = $db->fetch('SELECT * FROM moderation_jobs WHERE public_id = ? FOR UPDATE', [$jobPublicId]);
            if ($job === null || (int) $job['author_id'] !== $userId) {
                throw new InvalidArgumentException('Rozhodnutí neexistuje.');
            }
            $presented = $this->shield->present($job);
            $existing = $db->fetch('SELECT public_id, status FROM moderation_appeals WHERE job_id = ?', [(int) $job['id']]);
            if ($existing !== null) {
                return ['appealId' => (string) $existing['public_id'], 'status' => (string) $existing['status']];
            }
            if (!($presented['canAppeal'] ?? false)) {
                throw new InvalidArgumentException('Proti tomuhle rozhodnutí se odvolat nejde.');
            }
            $publicId = StrikeService::uuid();
            $db->insert('moderation_appeals', [
                'public_id' => $publicId, 'job_id' => (int) $job['id'], 'user_id' => $userId,
                'statement' => $statement, 'previous_state' => (string) $job['state'],
            ]);
            $db->query('UPDATE moderation_jobs SET state = ?, priority = LEAST(priority, 3) WHERE id = ?', [ModerationState::APPEALED, (int) $job['id']]);
            $db->insert('moderation_decisions', ['job_id' => (int) $job['id'], 'actor_id' => $userId, 'from_state' => (string) $job['state'], 'to_state' => ModerationState::APPEALED, 'reason_code' => 'appeal', 'note' => null]);
            $this->shield->audit()->record($userId, 'appeal.create', (string) $job['content_type'], (string) $job['content_id'], (string) $job['state'], ModerationState::APPEALED, null, ['job_id' => (int) $job['id']]);

            return ['appealId' => $publicId, 'status' => 'pending'];
        });
    }

    /** Odvolání proti sankci (omezení publikování, přezkoumání účtu). @return array{appealId: string, status: string} */
    public function appealRestriction(int $userId, string $restrictionPublicId, string $statement): array
    {
        $statement = trim($statement);
        if (mb_strlen($statement) < 5 || mb_strlen($statement) > 1000) {
            throw new InvalidArgumentException('Napiš, proč nesouhlasíš (5–1000 znaků).');
        }
        $db = $this->shield->social();
        $restriction = $db->fetch('SELECT * FROM user_restrictions WHERE public_id = ? AND user_id = ?', [$restrictionPublicId, $userId]);
        if ($restriction === null || $restriction['status'] !== 'active') {
            throw new InvalidArgumentException('Omezení neexistuje.');
        }
        $existing = $db->fetch('SELECT public_id, status FROM moderation_appeals WHERE restriction_id = ?', [(int) $restriction['id']]);
        if ($existing !== null) {
            return ['appealId' => (string) $existing['public_id'], 'status' => (string) $existing['status']];
        }
        $publicId = StrikeService::uuid();
        $db->query(
            'INSERT IGNORE INTO moderation_appeals (public_id, restriction_id, user_id, statement, previous_state) VALUES (?, ?, ?, ?, ?)',
            [$publicId, (int) $restriction['id'], $userId, $statement, (string) $restriction['type']]
        );
        $this->shield->audit()->record($userId, 'appeal.create', 'restriction', (string) $restriction['id'], (string) $restriction['type'], 'appealed');

        return ['appealId' => $publicId, 'status' => 'pending'];
    }

    /**
     * Rozhodnutí moderátora o odvolání. overturn = původní rozhodnutí se ruší.
     */
    public function resolve(int $appealId, bool $overturn, int $actorId, string $note): void
    {
        $this->shield->assertAdmin($actorId);
        $db = $this->shield->social();
        $appeal = $db->fetch('SELECT * FROM moderation_appeals WHERE id = ?', [$appealId]);
        if ($appeal === null || $appeal['status'] !== 'pending') {
            throw new InvalidArgumentException('Odvolání už je vyřízené.');
        }
        $db->query(
            'UPDATE moderation_appeals SET status = ?, resolution_note = ?, reviewer_id = ?, resolved_at = UTC_TIMESTAMP() WHERE id = ? AND status = \'pending\'',
            [$overturn ? 'overturned' : 'upheld', mb_substr($note, 0, 500), $actorId, $appealId]
        );
        if ($appeal['job_id'] !== null) {
            $job = (array) $this->shield->job((int) $appeal['job_id']);
            $to = $overturn ? ModerationState::APPROVED : (string) ($appeal['previous_state'] ?? ModerationState::REJECTED);
            (new ModerationActions($this->shield))->setState($job, $to, $actorId, $overturn ? 'appeal_overturned' : 'appeal_upheld', $note);
            if ($overturn) {
                $strike = $db->fetch('SELECT id FROM user_strikes WHERE job_id = ?', [(int) $job['id']]);
                if ($strike !== null) {
                    $this->shield->strikes()->revoke((int) $strike['id'], $actorId, 'Uznané odvolání');
                }
            }
        }
        if ($appeal['restriction_id'] !== null && $overturn) {
            $restriction = $db->fetch('SELECT * FROM user_restrictions WHERE id = ?', [(int) $appeal['restriction_id']]);
            if ($restriction !== null) {
                $this->shield->strikes()->lift((int) $restriction['id'], $actorId, 'Uznané odvolání');
                if ($restriction['strike_id'] !== null) {
                    $this->shield->strikes()->revoke((int) $restriction['strike_id'], $actorId, 'Uznané odvolání');
                }
            }
        }
        $this->shield->audit()->record($actorId, 'appeal.resolve', 'appeal', (string) $appealId, 'pending', $overturn ? 'overturned' : 'upheld', $note);
    }
}
