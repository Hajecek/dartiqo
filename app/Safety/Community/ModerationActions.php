<?php

declare(strict_types=1);

namespace App\Safety\Community;

use App\Safety\ModerationState;
use App\Safety\SafetyShield;
use App\Safety\Severity;
use InvalidArgumentException;

/**
 * Akce moderátora nad jobem ve frontě: Approve, Reject, Remove, Issue warning, Add strike,
 * Restrict account, Escalate, Dismiss, Retry. Každá akce jde do auditu (starý a nový stav, kdo, proč).
 */
final class ModerationActions
{
    public const ACTIONS = ['approve', 'reject', 'remove', 'warn', 'strike', 'restrict', 'ban', 'escalate', 'dismiss', 'retry'];

    public function __construct(private readonly SafetyShield $shield)
    {
    }

    /**
     * @param array<string, mixed> $input reason, note, severity, hours, strike (bool)
     */
    public function perform(int $jobId, string $action, int $actorId, array $input): void
    {
        $this->shield->assertAdmin($actorId);
        $job = $this->shield->job($jobId);
        if ($job === null) {
            throw new InvalidArgumentException('Job neexistuje.');
        }
        $note = mb_substr(trim((string) ($input['note'] ?? '')), 0, 500);
        $reason = mb_substr(trim((string) ($input['reason'] ?? '')), 0, 32) ?: null;
        $userId = (int) $job['author_id'];
        $reports = new ReportService($this->shield);
        $withStrike = !empty($input['strike']);
        $severity = Severity::valid($input['severity'] ?? null) && $input['severity'] !== Severity::SAFE ? (string) $input['severity'] : (string) ($job['severity'] && $job['severity'] !== 'SAFE' ? $job['severity'] : Severity::MEDIUM);
        $category = $this->category($job);

        switch ($action) {
            case 'approve':
                $this->setState($job, ModerationState::APPROVED, $actorId, $reason ?? 'admin_approved', $note);
                $reports->resolve((string) $job['content_type'], (string) $job['content_id'], false, $actorId);
                break;
            case 'reject':
            case 'remove':
                $to = $action === 'reject' ? ModerationState::REJECTED : ModerationState::REMOVED;
                $this->setState($job, $to, $actorId, $reason ?? ($job['reason_code'] ?: 'community_guidelines'), $note);
                $reports->resolve((string) $job['content_type'], (string) $job['content_id'], true, $actorId);
                if ($withStrike) {
                    $this->shield->strikes()->addForJob($jobId, $userId, $category, $severity, 'admin', $actorId, $note ?: 'Rozhodnutí moderátora');
                }
                break;
            case 'warn':
                $this->shield->strikes()->restrict($userId, 'warning', null, $note ?: 'Oficiální varování moderátora', $actorId);
                break;
            case 'strike':
                $this->shield->strikes()->addForJob($jobId, $userId, $category, $severity, 'admin', $actorId, $note ?: 'Strike od moderátora');
                break;
            case 'restrict':
                $hours = max(1, min(24 * 365, (int) ($input['hours'] ?? 24)));
                $type = in_array($input['type'] ?? '', ['publish_ban', 'suspension', 'account_review'], true) ? (string) $input['type'] : 'publish_ban';
                $this->shield->strikes()->restrict($userId, $type, $type === 'account_review' ? null : $hours, $note ?: 'Omezení účtu moderátorem', $actorId);
                break;
            case 'ban':
                if ($note === '') {
                    throw new InvalidArgumentException('U permanentního banu je důvod povinný.');
                }
                $this->shield->strikes()->restrict($userId, 'permanent_ban', null, $note, $actorId);
                break;
            case 'escalate':
                $this->shield->social()->query('UPDATE moderation_jobs SET priority = 0, critical = critical WHERE id = ?', [$jobId]);
                if (!in_array($job['state'], ModerationState::HUMAN, true)) {
                    $this->setState($job, ModerationState::UNDER_REVIEW, $actorId, 'escalated', $note);
                }
                $this->shield->audit()->record($actorId, 'job.escalate', (string) $job['content_type'], (string) $job['content_id'], (string) $job['state'], 'escalated', $note, ['job_id' => $jobId]);
                break;
            case 'dismiss':
                // Ve frontě není co řešit: obsah zůstává (nebo se vrátí) zveřejněný, reporty se uzavřou jako neopodstatněné.
                $this->setState($job, ModerationState::APPROVED, $actorId, 'dismissed', $note);
                $reports->resolve((string) $job['content_type'], (string) $job['content_id'], false, $actorId);
                break;
            case 'retry':
                $this->shield->social()->query("UPDATE moderation_jobs SET state = 'PENDING', attempts = 0, next_attempt_at = UTC_TIMESTAMP(), last_error = NULL WHERE id = ? AND state IN ('ERROR', 'PENDING')", [$jobId]);
                $this->shield->audit()->record($actorId, 'job.retry', (string) $job['content_type'], (string) $job['content_id'], (string) $job['state'], ModerationState::PENDING, $note, ['job_id' => $jobId]);
                $this->shield->process($jobId);
                break;
            default:
                throw new InvalidArgumentException('Neznámá akce.');
        }
    }

    /**
     * Ruční změna stavu jobu i obsahu (admin, odvolání). Pro starší verzi obsahu, která už
     * neplatí, se obsah nemění.
     *
     * @param array<string, mixed> $job
     */
    public function setState(array $job, string $to, int $actorId, ?string $reason, string $note): void
    {
        $this->shield->assertAdmin($actorId);
        if (!in_array($to, ModerationState::ALL, true)) {
            throw new InvalidArgumentException('Neplatný stav.');
        }
        $db = $this->shield->social();
        $jobId = (int) $job['id'];
        $from = (string) $job['state'];
        $db->query(
            'UPDATE moderation_jobs SET state = ?, reason_code = ?, decided_by = ?, decided_at = UTC_TIMESTAMP(), lock_token = NULL, locked_until = NULL, content_hidden = 0 WHERE id = ?',
            [$to, $to === ModerationState::APPROVED ? null : ($reason ?? $job['reason_code']), $actorId, $jobId]
        );
        $db->insert('moderation_decisions', ['job_id' => $jobId, 'actor_id' => $actorId, 'from_state' => $from, 'to_state' => $to, 'reason_code' => $reason, 'note' => $note === '' ? null : $note]);
        if ((int) $job['superseded'] === 0) {
            $payload = $job['pending_payload'] === null ? null : json_decode((string) $job['pending_payload'], true);
            $this->shield->adapter((string) $job['content_type'])->apply((string) $job['content_id'], $to, is_array($payload) ? $payload : null);
            if ($to === ModerationState::APPROVED) {
                $db->query('UPDATE moderation_jobs SET pending_payload = NULL WHERE id = ?', [$jobId]);
            }
        }
        $this->shield->audit()->record($actorId, 'job.state', (string) $job['content_type'], (string) $job['content_id'], $from, $to, $note === '' ? $reason : $note, ['job_id' => $jobId]);
    }

    /** @param array<string, mixed> $job */
    private function category(array $job): string
    {
        $categories = json_decode((string) ($job['categories'] ?? '[]'), true);
        if (is_array($categories) && $categories !== []) {
            uasort($categories, static fn (mixed $a, mixed $b): int => Severity::rank((string) $b) <=> Severity::rank((string) $a));

            return (string) array_key_first($categories);
        }

        return (string) ($job['reason_code'] ?: 'community_guidelines');
    }
}
