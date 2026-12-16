<?php

declare(strict_types=1);

namespace App\Tournaments\Ingest;

use App\Tournaments\TournamentRepository;
use App\Tournaments\TournamentSettings;

/**
 * Kontrola turnaje před publikací. AI confidence je jen jeden z ukazatelů: bez data, lokality
 * nebo ověřitelného zdroje se automaticky nepublikuje nikdy. Výsledek se zapisuje do tournament_verification_logs.
 */
final class VerificationEngine
{
    public function __construct(private readonly TournamentRepository $repo, private readonly TournamentSettings $settings)
    {
    }

    /**
     * @return array{decision: string, score: float, checks: array<string, array{ok: bool, note: string}>}
     */
    public function evaluate(array $t): array
    {
        $db = $this->repo->db();
        $id = (int) $t['id'];
        $today = gmdate('Y-m-d');
        $checks = [];
        $manual = in_array($t['import_method'], ['manual_admin', 'organizer'], true);
        $links = (int) ($db->fetch('SELECT COUNT(*) c FROM tournament_source_links WHERE tournament_id = ?', [$id])['c'] ?? 0);
        $checks['source'] = ['ok' => $manual || ($t['primary_source_url'] !== null && $links > 0), 'note' => $links . ' zdrojových odkazů'];
        $start = $t['start_date'];
        $end = $t['end_date'] ?? $start;
        $horizon = gmdate('Y-m-d', time() + $this->settings->int('horizon_major_days') * 86400);
        $checks['date'] = ['ok' => $start !== null && $end >= $today && $start <= $horizon, 'note' => $start === null ? 'chybí datum' : ($end < $today ? 'turnaj už proběhl' : ($start > $horizon ? 'mimo horizont' : 'termín ' . $start))];
        $checks['location'] = ['ok' => $t['country_code'] !== null && $t['city'] !== null, 'note' => trim(($t['city'] ?? '?') . ', ' . ($t['country_code'] ?? '?'))];
        $checks['identity'] = ['ok' => mb_strlen((string) $t['title']) >= 6 && ($t['ai_confidence'] === null || (float) $t['ai_confidence'] >= 0.5), 'note' => 'confidence ' . ($t['ai_confidence'] ?? '–')];
        $checks['dart_type'] = ['ok' => $t['dart_type'] !== 'UNKNOWN', 'note' => (string) $t['dart_type']];
        $dups = (int) ($db->fetch("SELECT COUNT(*) c FROM tournament_duplicate_candidates WHERE status = 'open' AND (tournament_id = ? OR other_id = ?)", [$id, $id])['c'] ?? 0);
        $checks['duplicate'] = ['ok' => $dups === 0, 'note' => $dups === 0 ? 'bez otevřené duplicity' : $dups . ' možných duplicit'];
        $conflicts = (int) ($db->fetch("SELECT COUNT(*) c FROM tournament_change_history WHERE tournament_id = ? AND state = 'conflict'", [$id])['c'] ?? 0);
        $checks['conflicts'] = ['ok' => $conflicts === 0, 'note' => $conflicts === 0 ? 'zdroje se shodují' : $conflicts . ' konfliktů mezi zdroji'];
        $checks['freshness'] = ['ok' => $t['last_checked_at'] !== null && strtotime((string) $t['last_checked_at']) > time() - 14 * 86400, 'note' => 'kontrola ' . ($t['last_checked_at'] ?? 'nikdy')];
        $checks['cancelled'] = ['ok' => $t['status'] !== 'cancelled', 'note' => $t['status'] === 'cancelled' ? 'zdroj hlásí zrušení' : 'bez zprávy o zrušení'];
        $checks['trust'] = ['ok' => $manual || (int) $t['source_trust'] >= $this->settings->int('min_source_trust_publish'), 'note' => 'důvěryhodnost ' . (int) $t['source_trust']];

        $weights = ['source' => 0.2, 'date' => 0.2, 'location' => 0.15, 'identity' => 0.1, 'dart_type' => 0.05, 'duplicate' => 0.1, 'conflicts' => 0.08, 'freshness' => 0.04, 'trust' => 0.08];
        $score = 0.0;
        foreach ($weights as $k => $w) {
            $score += $checks[$k]['ok'] ? $w : 0;
        }
        $confidence = $t['ai_confidence'] === null ? null : (float) $t['ai_confidence'];
        // Strukturovaný import (JSON-LD, iCal) nemá AI confidence: rozhoduje důvěryhodnost zdroje.
        $confOk = $confidence === null ? (int) $t['source_trust'] >= 60 : $confidence >= $this->settings->float('min_confidence_publish');

        if ($start !== null && $end < $today) {
            $decision = 'archive';
        } elseif (!$checks['source']['ok'] || !$checks['date']['ok'] || !$checks['location']['ok']) {
            $decision = 'review';
        } elseif (in_array($t['import_method'], ['user_submission', 'poster_scan'], true) && $t['verification_status'] === 'unverified') {
            $decision = 'review';
        } elseif ($manual || ($this->settings->bool('auto_publish') && $confOk && $checks['identity']['ok'] && $checks['duplicate']['ok'] && $checks['conflicts']['ok'] && $checks['trust']['ok'])) {
            $decision = 'publish';
        } else {
            $decision = 'review';
        }

        return ['decision' => $decision, 'score' => round($score, 3), 'checks' => $checks];
    }

    /**
     * Vyhodnotí turnaj a nastaví stav. Zrušené, odložené, zamítnuté a archivované stavy zachová.
     *
     * @return array{decision: string, score: float, status: string}
     */
    public function verify(int $id, string $kind = 'auto', ?int $actorId = null): array
    {
        $t = $this->repo->find($id) ?? throw new \RuntimeException('Turnaj nenalezen.');
        $r = $this->evaluate($t);
        $status = (string) $t['status'];
        $visible = in_array($status, ['published', 'updated'], true);
        if ($r['decision'] === 'archive' && !in_array($status, ['rejected', 'archived'], true)) {
            $status = 'archived';
        } elseif (in_array($status, ['cancelled', 'postponed', 'rejected', 'archived'], true)) {
            // stav nastavený zdrojem nebo adminem se tu nemění
        } elseif ($r['decision'] === 'publish') {
            $status = $visible ? $status : 'published';
            if ($t['verification_status'] === 'unverified') {
                $this->repo->update($id, ['verification_status' => 'auto_verified']);
            }
        } elseif (!$visible) {
            $status = 'pending_review';
        }
        // Publikovaný turnaj, kterému se objevil konflikt nebo duplicita, zůstává viditelný; admin ho uvidí ve frontě.
        if ($status !== $t['status']) {
            $this->repo->setStatus($id, $status, $r['decision'] === 'review' ? self::reason($r['checks']) : null);
        }
        $this->repo->db()->insert('tournament_verification_logs', [
            'tournament_id' => $id, 'kind' => $kind, 'decision' => $r['decision'], 'score' => $r['score'],
            'checks' => json_encode($r['checks'], JSON_UNESCAPED_UNICODE), 'actor_id' => $actorId,
        ]);

        return ['decision' => $r['decision'], 'score' => $r['score'], 'status' => $status];
    }

    /** @param array<string, array{ok: bool, note: string}> $checks */
    private static function reason(array $checks): string
    {
        $failed = [];
        foreach ($checks as $k => $c) {
            if (!$c['ok']) {
                $failed[] = $k . ': ' . $c['note'];
            }
        }

        return $failed === [] ? 'čeká na ruční schválení' : implode('; ', $failed);
    }
}
