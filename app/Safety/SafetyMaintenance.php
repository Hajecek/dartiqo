<?php

declare(strict_types=1);

namespace App\Safety;

use App\Safety\Media\VideoInspector;
use App\Services\AvatarStorage;

/**
 * Údržba Safety Shieldu (scripts/safety-worker.php): vypršení strikes a sankcí, retence dat
 * a úklid dočasných souborů. Zamítnutý obsah se po retenční době smaže úplně (minimalizace dat);
 * kritické případy a obsah s otevřeným odvoláním se nemažou (možné právní povinnosti).
 */
final class SafetyMaintenance
{
    public function __construct(private readonly SafetyShield $shield)
    {
    }

    /** @return array<string, int> */
    public function run(): array
    {
        $db = $this->shield->social();
        $settings = $this->shield->settings();
        $out = $this->shield->strikes()->expire();
        $out['rate_counters'] = $this->shield->rates()->prune();

        $rejectedDays = max(1, $settings->int('retention_rejected_days'));
        // Zamítnuté/odstraněné příspěvky, komentáře a Stories po retenci pryč (soubory i řádky).
        $stale = $db->fetchAll(
            "SELECT j.id, j.content_type, j.content_id FROM moderation_jobs j
             WHERE j.state IN ('REJECTED', 'REMOVED') AND j.critical = 0 AND j.superseded = 0
               AND j.decided_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? DAY)
               AND j.content_type IN ('post', 'comment', 'story')
               AND NOT EXISTS (SELECT 1 FROM moderation_appeals a WHERE a.job_id = j.id AND a.status = 'pending')
             LIMIT 200",
            [$rejectedDays]
        );
        $deleted = 0;
        foreach ($stale as $row) {
            $deleted += $this->deleteContent((string) $row['content_type'], (string) $row['content_id']);
            $db->query('UPDATE moderation_jobs SET pending_payload = NULL WHERE id = ?', [(int) $row['id']]);
        }
        $out['deleted_content'] = $deleted;
        // Čekající hodnoty (bio, jména, cesty fotek) u uzavřených zamítnutí.
        foreach ($db->fetchAll(
            "SELECT id, content_type, pending_payload FROM moderation_jobs WHERE pending_payload IS NOT NULL AND critical = 0
               AND state IN ('REJECTED', 'REMOVED') AND decided_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? DAY) LIMIT 500",
            [$rejectedDays]
        ) as $row) {
            $payload = json_decode((string) $row['pending_payload'], true);
            if ($row['content_type'] === 'avatar' && is_string($payload['path'] ?? null)) {
                (new AvatarStorage())->delete($payload['path']);
            }
            $db->query('UPDATE moderation_jobs SET pending_payload = NULL WHERE id = ?', [(int) $row['id']]);
        }
        $out['results'] = $db->query('DELETE FROM moderation_results WHERE created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? DAY) AND job_id NOT IN (SELECT id FROM moderation_jobs WHERE critical = 1)', [max(7, $settings->int('retention_results_days'))])->rowCount();
        $out['api_calls'] = $db->query('DELETE FROM moderation_api_calls WHERE created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? DAY)', [max(1, $settings->int('retention_api_calls_days'))])->rowCount();
        $out['audit'] = $db->query('DELETE FROM moderation_audit_logs WHERE created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? DAY)', [max(90, $settings->int('retention_audit_days'))])->rowCount();
        $out['cache'] = $db->query('DELETE FROM moderation_cache WHERE expires_at < UTC_TIMESTAMP()')->rowCount();
        $out['fingerprints'] = $db->query('DELETE FROM moderation_fingerprints WHERE created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 7 DAY)')->rowCount();
        $out['temp_files'] = self::cleanTemp();

        return $out;
    }

    private function deleteContent(string $type, string $id): int
    {
        $db = $this->shield->social();
        $root = dirname(__DIR__, 2) . '/';
        $unlink = static function (?string $relative) use ($root): void {
            if ($relative !== null && str_starts_with($relative, 'storage/social/') && !str_contains($relative, '..')) {
                @unlink($root . $relative);
            }
        };
        if ($type === 'post') {
            $post = $db->fetch('SELECT id, photo_path FROM social_posts WHERE uuid = ? AND status = \'hidden\'', [$id]);
            if ($post === null) {
                return 0;
            }
            foreach ($db->fetchAll('SELECT path, thumb_path FROM social_post_media WHERE post_id = ?', [(int) $post['id']]) as $m) {
                $unlink($m['path']);
                $unlink($m['thumb_path']);
            }
            $unlink($post['photo_path']);

            return $db->query('DELETE FROM social_posts WHERE id = ?', [(int) $post['id']])->rowCount();
        }
        if ($type === 'comment') {
            $comment = $db->fetch('SELECT id, post_id FROM social_comments WHERE uuid = ? AND status = \'hidden\'', [$id]);
            if ($comment === null) {
                return 0;
            }
            (new \App\Social\SocialRepository($db))->deleteComment((int) $comment['id'], (int) $comment['post_id']);

            return 1;
        }
        $story = $db->fetch('SELECT id, media_path, poster_path FROM social_stories WHERE uuid = ?', [$id]);
        if ($story === null) {
            return 0;
        }
        $unlink($story['media_path']);
        $unlink($story['poster_path']);

        return $db->query('DELETE FROM social_stories WHERE id = ?', [(int) $story['id']])->rowCount();
    }

    private static function cleanTemp(): int
    {
        $count = 0;
        foreach (glob(VideoInspector::tempDir() . '/*') ?: [] as $file) {
            if (is_file($file) && filemtime($file) < time() - 3600) {
                @unlink($file);
                $count++;
            }
        }
        // Neschválené profilové fotky starší 30 dní bez jobu (např. přerušené nahrání).
        foreach (glob(dirname(__DIR__, 2) . '/' . AvatarStorage::PENDING_DIR . '/*.jpg') ?: [] as $file) {
            if (filemtime($file) < time() - 30 * 86400) {
                @unlink($file);
                $count++;
            }
        }

        return $count;
    }
}
