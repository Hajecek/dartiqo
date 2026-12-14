<?php

declare(strict_types=1);

namespace App\Safety\Community;

use App\Core\Database;
use App\Safety\ModerationState;
use App\Safety\SafetyShield;
use App\Safety\Strikes\StrikeService;
use InvalidArgumentException;

/**
 * Nahlášení obsahu a profilů.
 *
 *  - Jeden hráč nahlásí stejný obsah jen jednou (unikátní klíč), denní limit reportů.
 *  - Identita nahlašujícího se nahlášenému nikdy neukáže; admin vidí jen pseudonym a spolehlivost.
 *  - Počet reportů sám o sobě porušení neznamená: každý report má váhu (nové účty a hráči,
 *    jejichž reporty se opakovaně ukázaly jako neopodstatněné, váží méně). Součet vah pošle obsah
 *    k opakované automatické kontrole a k ruční kontrole; vysoký součet obsah dočasně skryje
 *    do rozhodnutí moderátora — bez strike.
 */
final class ReportService
{
    public const REASONS = ['spam', 'offensive_language', 'harassment', 'hate_speech', 'nudity', 'violence', 'impersonation', 'scam', 'other'];
    public const TARGETS = ['post', 'comment', 'story', 'profile', 'message'];
    /** Starší aplikace posílá původní důvody. */
    private const LEGACY = ['abuse' => 'harassment', 'inappropriate' => 'nudity', 'spam' => 'spam', 'other' => 'other'];

    public function __construct(private readonly SafetyShield $shield)
    {
    }

    /**
     * @return array{reportId: string, status: string}
     */
    public function report(int $reporterId, string $targetType, string $targetId, string $reason, string $note): array
    {
        $db = $this->shield->social();
        $reason = self::LEGACY[$reason] ?? $reason;
        if (!in_array($targetType, self::TARGETS, true)) {
            throw new InvalidArgumentException('Tohle nahlásit nejde.');
        }
        if (!in_array($reason, self::REASONS, true)) {
            throw new InvalidArgumentException('Vyber důvod nahlášení.');
        }
        $note = mb_substr(trim($note), 0, 500);
        $authorId = $this->shield->adapter($targetType)->authorOf($targetId);
        if ($authorId === null) {
            throw new InvalidArgumentException('Obsah neexistuje.');
        }
        $adapter = $this->shield->adapter($targetType);
        if ($adapter instanceof \App\Safety\Adapters\ReporterScoped && !$adapter->canReport($reporterId, $targetId)) {
            // Stejná odpověď jako u neexistujícího obsahu, ať se neprozradí existence cizí zprávy.
            throw new InvalidArgumentException('Obsah neexistuje.');
        }
        if ($authorId === $reporterId) {
            throw new InvalidArgumentException('Vlastní obsah nahlásit nejde.');
        }
        $existing = $db->fetch('SELECT public_id, status FROM moderation_reports WHERE content_type = ? AND content_id = ? AND reporter_id = ?', [$targetType, $targetId, $reporterId]);
        if ($existing !== null) {
            // Opakované nahlášení nic nepřidá, ale hráč dostane stejné potvrzení.
            return ['reportId' => (string) $existing['public_id'], 'status' => (string) $existing['status']];
        }
        $this->shield->rates()->hit($reporterId, 'report', $this->shield->settings()->int('reports_per_day'), 86400);

        $publicId = StrikeService::uuid();
        $weight = $this->weight($reporterId);
        $db->query(
            'INSERT IGNORE INTO moderation_reports (public_id, content_type, content_id, target_user_id, reporter_id, reason, note, weight) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$publicId, $targetType, $targetId, $authorId, $reporterId, $reason, $note, $weight]
        );
        $total = (float) ($db->fetch(
            "SELECT COALESCE(SUM(weight), 0) AS w FROM moderation_reports WHERE content_type = ? AND content_id = ? AND status IN ('open', 'reviewing')",
            [$targetType, $targetId]
        )['w'] ?? 0);

        $this->escalate($targetType, $targetId, $authorId, $total, $reason);
        $row = $db->fetch('SELECT public_id, status FROM moderation_reports WHERE content_type = ? AND content_id = ? AND reporter_id = ?', [$targetType, $targetId, $reporterId]);

        return ['reportId' => (string) ($row['public_id'] ?? $publicId), 'status' => (string) ($row['status'] ?? 'open')];
    }

    /** Moje reporty a jejich stav (bez rozhodnutí o druhém hráči). @return list<array<string, mixed>> */
    public function mine(int $reporterId): array
    {
        return array_map(static fn (array $r): array => [
            'id' => (string) $r['public_id'],
            'targetType' => (string) $r['content_type'],
            'reason' => (string) $r['reason'],
            'status' => match ((string) $r['status']) {
                'actioned' => 'action_taken',
                'dismissed' => 'no_violation',
                default => 'in_review',
            },
            'createdAt' => gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($r['created_at'] . ' UTC')),
        ], $this->shield->social()->fetchAll('SELECT public_id, content_type, reason, status, created_at FROM moderation_reports WHERE reporter_id = ? ORDER BY id DESC LIMIT 100', [$reporterId]));
    }

    /** Uzavře reporty obsahu (moderátor rozhodl). */
    public function resolve(string $targetType, string $targetId, bool $actioned, int $actorId): int
    {
        return $this->shield->social()->query(
            "UPDATE moderation_reports SET status = ?, resolved_by = ?, resolved_at = UTC_TIMESTAMP() WHERE content_type = ? AND content_id = ? AND status IN ('open', 'reviewing')",
            [$actioned ? 'actioned' : 'dismissed', $actorId, $targetType, $targetId]
        )->rowCount();
    }

    /**
     * Váha reportu podle spolehlivosti nahlašujícího: nový účet 0,25; hráč s alespoň 5 uzavřenými
     * reporty, z nichž víc než 80 % bylo neopodstatněných, 0,25; jinak 1.
     */
    public function weight(int $reporterId): float
    {
        $user = $this->shield->main()->fetch('SELECT created_at FROM users WHERE id = ?', [$reporterId]);
        $ageHours = $user === null ? 0 : (time() - (int) strtotime($user['created_at'] . ' UTC')) / 3600;
        if ($ageHours < $this->shield->settings()->int('report_min_account_age_hours')) {
            return 0.25;
        }
        $history = $this->shield->social()->fetch(
            "SELECT SUM(status = 'dismissed') AS dismissed, SUM(status IN ('dismissed', 'actioned')) AS closed FROM moderation_reports WHERE reporter_id = ?",
            [$reporterId]
        );
        $closed = (int) ($history['closed'] ?? 0);
        if ($closed >= 5 && (int) ($history['dismissed'] ?? 0) / $closed > 0.8) {
            return 0.25;
        }

        return 1.0;
    }

    private function escalate(string $type, string $id, int $authorId, float $total, string $reason): void
    {
        $settings = $this->shield->settings();
        $db = $this->shield->social();
        // Každý nový obsah s reportem projde ještě jednou automatickou kontrolou (z cache levně).
        $job = $this->shield->latest($type, $id);
        $alreadyHuman = $job !== null && in_array($job['state'], ModerationState::HUMAN, true);
        // Další reporty stejného obsahu se připojí k už založené kontrole z reportu (nevzniká job na každý report).
        $recentReportJob = $job !== null && $job['trigger_source'] === 'report' && strtotime($job['created_at'] . ' UTC') > time() - 86400;
        if (!$alreadyHuman && !$recentReportJob) {
            try {
                $job = $this->shield->submit($type, $id, $authorId, 'report');
            } catch (InvalidArgumentException) {
                return;
            }
        }
        if ($job === null) {
            return;
        }
        $jobId = (int) $job['id'];
        $db->query("UPDATE moderation_jobs SET report_count = (SELECT COUNT(*) FROM moderation_reports WHERE content_type = ? AND content_id = ? AND status IN ('open', 'reviewing')) WHERE id = ?", [$type, $id, $jobId]);
        $db->query("UPDATE moderation_reports SET job_id = ? WHERE content_type = ? AND content_id = ? AND status IN ('open', 'reviewing')", [$jobId, $type, $id]);
        $fresh = (array) $this->shield->job($jobId);
        if ($total >= $settings->float('report_review_weight') && in_array($fresh['state'], [ModerationState::APPROVED, ModerationState::PENDING, ModerationState::ERROR], true)) {
            $db->query("UPDATE moderation_jobs SET state = 'UNDER_REVIEW', reason_code = COALESCE(reason_code, ?), priority = LEAST(priority, 3) WHERE id = ? AND state IN ('APPROVED', 'PENDING', 'ERROR')", ['reported_' . $reason, $jobId]);
            $db->query("UPDATE moderation_reports SET status = 'reviewing' WHERE job_id = ? AND status = 'open'", [$jobId]);
            $this->shield->audit()->record(null, 'report.escalate', $type, $id, (string) $fresh['state'], ModerationState::UNDER_REVIEW, 'Součet vah reportů ' . round($total, 2), ['job_id' => $jobId]);
            $fresh['state'] = ModerationState::UNDER_REVIEW;
        }
        if ($total >= $settings->float('report_hide_weight') && $fresh['state'] === ModerationState::UNDER_REVIEW && in_array($type, ['post', 'comment', 'story'], true)) {
            // Dočasné skrytí do rozhodnutí moderátora. Není to strike ani zamítnutí.
            $this->shield->adapter($type)->apply($id, ModerationState::UNDER_REVIEW, null);
            $db->query('UPDATE moderation_jobs SET content_hidden = 1 WHERE id = ?', [$jobId]);
            $this->shield->audit()->record(null, 'report.hide', $type, $id, null, 'hidden_pending_review', 'Vysoký součet vah reportů', ['job_id' => $jobId]);
        }
    }
}
