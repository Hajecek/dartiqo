<?php

declare(strict_types=1);

namespace App\Tournaments\Ingest;

use App\Tournaments\Community\Notifier;
use App\Tournaments\Geo\Geocoder;
use App\Tournaments\Support\Text;
use App\Tournaments\TournamentRepository;
use App\Tournaments\TournamentSettings;

/**
 * Kandidát → validace → idempotence (URL, externí ID, hash faktů) → deduplikace → sloučení nebo nový
 * turnaj → ověření → publikace a upozornění. Každý výsledek se zapíše do tournament_import_logs.
 */
final class ImportPipeline
{
    public function __construct(
        private readonly TournamentRepository $repo,
        private readonly TournamentSettings $settings,
        private readonly VerificationEngine $verifier,
        private readonly ?Geocoder $geocoder = null,
        private readonly ?Notifier $notifier = null,
    ) {
    }

    /**
     * @param array<string, mixed> $raw fakta od provideru (nenormalizovaná)
     * @return array{outcome: string, tournament_id: int|null, message: string}
     */
    public function ingest(array $raw, ImportContext $ctx, ?string $url = null): array
    {
        try {
            $facts = Facts::normalize($raw, $url);
        } catch (\InvalidArgumentException $e) {
            return $this->log($ctx, $url, 'rejected', null, $e->getMessage(), $raw);
        }
        $url = $facts['source_url'] ?? $url;
        $externalId = $ctx->externalId ?? ($url !== null ? Text::facebookEventId($url) : null);
        $today = gmdate('Y-m-d');
        $userMade = in_array($ctx->importMethod, ['manual_admin', 'user_submission', 'poster_scan', 'organizer'], true);

        if ($url === null && !$userMade) {
            return $this->log($ctx, null, 'skipped', null, 'Bez ověřitelného zdrojového odkazu.', $facts);
        }
        if ($facts['start_date'] === null && !$userMade) {
            return $this->log($ctx, $url, 'skipped', null, 'Zdroj neuvádí datum turnaje.', $facts);
        }
        if ($facts['start_date'] !== null && ($facts['end_date'] ?? $facts['start_date']) < $today) {
            return $this->log($ctx, $url, 'skipped', null, 'Turnaj už proběhl.', $facts);
        }
        if ($facts['start_date'] !== null && $facts['start_date'] > gmdate('Y-m-d', time() + $this->settings->int('horizon_major_days') * 86400)) {
            return $this->log($ctx, $url, 'skipped', null, 'Termín je mimo horizont vyhledávání.', $facts);
        }

        return $this->repo->db()->transaction(function () use ($facts, $ctx, $url, $externalId, $userMade): array {
            // 1) Idempotence: stejná URL nebo externí ID → stejný turnaj.
            $link = $url !== null ? $this->repo->linkFor($url, $ctx->provider, $externalId) : null;
            if ($link !== null && ($existing = $this->repo->find((int) $link['tournament_id'])) !== null && $existing['status'] !== 'rejected') {
                return $this->mergeInto($existing, $facts, $ctx, $url, $externalId, 'same_source');
            }
            // 2) Deduplikace napříč zdroji.
            $candidates = $this->repo->dedupeCandidates($facts);
            if ($externalId !== null && $candidates !== [] && in_array($ctx->provider, ['turnaje_org', 'cso_terminovka', 'calendar_import'], true)) {
                // Strukturovaný zdroj vede pod jiným ID jiný turnaj (např. muži a ženy ve stejný den a místě): nejde o duplicitu.
                $other = $this->repo->withOtherExternalId(array_map(static fn (array $r): int => (int) $r['id'], $candidates), $ctx->provider, $externalId);
                $candidates = array_values(array_filter($candidates, static fn (array $r): bool => !isset($other[(int) $r['id']])));
            }
            $best = Deduplicator::best($facts, $candidates);
            if ($best['row'] !== null && $best['score'] >= $this->settings->float('duplicate_auto_merge')) {
                return $this->mergeInto($best['row'], $facts, $ctx, $url, $externalId, 'duplicate', $best);
            }
            // 3) Nový turnaj.
            $id = $this->repo->create($facts, [
                'status' => 'processing',
                'import_method' => $ctx->importMethod,
                'source_trust' => $ctx->trust,
                'primary_source_url' => $url,
                'primary_source_type' => $url !== null ? $ctx->sourceType : null,
                'created_by_user_id' => in_array($ctx->importMethod, ['user_submission', 'poster_scan'], true) ? $ctx->actorId : null,
                'is_test' => $ctx->isTest ? 1 : 0,
                'verification_status' => $ctx->importMethod === 'manual_admin' ? 'admin_verified' : 'unverified',
                'poster_path' => $ctx->posterPath,
            ]);
            if ($url !== null) {
                $this->repo->link($id, $url, $ctx->sourceType, $ctx->provider, $ctx->sourceId, $externalId, $facts, true);
            }
            if ($facts['event_status'] === 'cancelled' || $facts['event_status'] === 'postponed') {
                $this->repo->setStatus($id, $facts['event_status'], 'Zdroj hlásí ' . ($facts['event_status'] === 'cancelled' ? 'zrušení' : 'odklad'));
            }
            if ($best['row'] !== null && $best['score'] >= $this->settings->float('duplicate_review')) {
                $this->repo->db()->query(
                    'INSERT IGNORE INTO tournament_duplicate_candidates (tournament_id, other_id, score, reasons) VALUES (?, ?, ?, ?)',
                    [$id, (int) $best['row']['id'], $best['score'], json_encode($best['reasons'], JSON_UNESCAPED_UNICODE)]
                );
            }
            $this->geocode($id);
            $v = $this->verifier->verify($id, 'auto', $ctx->actorId);
            if ($ctx->sourceId !== null) {
                $this->repo->db()->query('UPDATE tournament_sources SET tournaments_found = tournaments_found + 1 WHERE id = ?', [$ctx->sourceId]);
            }
            if (in_array($v['status'], ['published'], true)) {
                $this->notifier?->published($id);
            }
            $outcome = $v['status'] === 'pending_review' ? 'review' : 'created';

            return $this->log($ctx, $url, $outcome, $id, 'Nový turnaj (' . $v['status'] . ', skóre ' . $v['score'] . ')' . ($best['row'] !== null && $best['score'] >= $this->settings->float('duplicate_review') ? '; možná duplicita #' . $best['row']['id'] : ''), $facts);
        });
    }

    /**
     * Sloučí fakta do existujícího turnaje: doplní chybějící, změny z důvěryhodného nebo stejného zdroje
     * zapíše do historie, zamčená pole (organizátor/admin) a rozpory předá adminovi jako konflikt.
     *
     * @param array<string, mixed> $row
     * @param array<string, mixed> $facts
     * @param array{score: float, reasons: list<string>}|null $match
     * @return array{outcome: string, tournament_id: int|null, message: string}
     */
    private function mergeInto(array $row, array $facts, ImportContext $ctx, ?string $url, ?string $externalId, string $why, ?array $match = null): array
    {
        $id = (int) $row['id'];
        $changed = $url !== null ? $this->repo->link($id, $url, $ctx->sourceType, $ctx->provider, $ctx->sourceId, $externalId, $facts) : true;
        $now = gmdate('Y-m-d H:i:s');
        if (!$changed) {
            $this->repo->update($id, ['last_checked_at' => $now]);

            return $this->log($ctx, $url, 'unchanged', $id, 'Beze změny od poslední kontroly.', null);
        }
        $locked = TournamentRepository::locked($row);
        $sameSource = $why === 'same_source';
        $authoritative = $sameSource || $ctx->trust >= (int) $row['source_trust'];
        $updates = [];
        $applied = [];
        $conflicts = [];
        foreach (Facts::FIELDS as $field) {
            $new = $facts[$field];
            if ($new === null || ($field === 'dart_type' && $new === 'UNKNOWN') || ($field === 'availability' && $new === 'unknown') || $field === 'timezone') {
                continue;
            }
            $old = TournamentRepository::value($row, $field);
            $cmp = is_float($new) ? round($new, 6) : (is_int($new) && $field !== 'max_players' ? (string) $new : $new);
            if ($old !== null && (string) $old === (string) $cmp) {
                continue;
            }
            if ($old === null && !in_array($field, $locked, true)) {
                $updates[$field] = $new;
                $applied[] = $field;
                $this->repo->recordChange($id, $field, null, $new, 'import', $url, null);
                continue;
            }
            // Titulek a popis jiného zdroje nejsou rozpor, jen jiná formulace.
            if (in_array($field, ['title', 'description', 'rules', 'game_format', 'prize_money', 'organizer_name', 'contact_public', 'website_url'], true) && !$sameSource) {
                continue;
            }
            if (in_array($field, $locked, true) || !$authoritative) {
                $this->repo->recordChange($id, $field, $old, $new, 'import', $url, null, 'conflict');
                $conflicts[] = $field;
                continue;
            }
            $updates[$field] = $new;
            $applied[] = $field;
            $this->repo->recordChange($id, $field, $old, $new, 'import', $url, null);
        }
        if ($updates !== []) {
            $updates['last_changed_at'] = $now;
            if (isset($updates['organizer_name'])) {
                $updates['organizer_id'] = $this->repo->organizer((string) $updates['organizer_name'], $facts['country_code'] ?? $row['country_code'], $facts['website_url']);
            }
            if ((isset($updates['lat']) || isset($updates['lng'])) && $facts['lat'] !== null) {
                $updates['geo_precision'] = 'venue';
            }
        }
        $updates['last_checked_at'] = $now;
        if ($ctx->trust > (int) $row['source_trust'] && !in_array('source_trust', $locked, true)) {
            $updates['source_trust'] = $ctx->trust;
        }
        $this->repo->update($id, $updates);

        $status = (string) $row['status'];
        $notify = array_values(array_intersect($applied, Facts::NOTIFY_FIELDS));
        if (in_array($facts['event_status'], ['cancelled', 'postponed'], true) && $authoritative && !in_array('status', $locked, true) && $status !== $facts['event_status'] && !in_array($status, ['rejected', 'archived'], true)) {
            $this->repo->recordChange($id, 'status', $status, $facts['event_status'], 'import', $url, null);
            $this->repo->setStatus($id, $facts['event_status'], 'Zdroj hlásí ' . ($facts['event_status'] === 'cancelled' ? 'zrušení' : 'odklad'));
            $this->notifier?->changed($id, [$facts['event_status']]);
            $notify = [];
        } elseif (in_array($facts['event_status'], ['cancelled', 'postponed'], true) && !$authoritative) {
            $this->repo->recordChange($id, 'status', $status, $facts['event_status'], 'import', $url, null, 'conflict');
            $conflicts[] = 'status';
        } elseif ($applied !== [] && $status === 'published') {
            $this->repo->setStatus($id, 'updated');
        } elseif ($status === 'postponed' && isset($updates['start_date']) && $authoritative) {
            $this->repo->setStatus($id, 'updated', 'Nový termín');
        }
        if (in_array($status, ['pending_review', 'processing', 'discovered'], true)) {
            $this->geocode($id);
            $v = $this->verifier->verify($id, 'auto');
            if ($v['status'] === 'published') {
                $this->notifier?->published($id);
            }
        } elseif (isset($updates['street']) || isset($updates['venue_name']) || isset($updates['city'])) {
            $this->geocode($id, true);
        }
        if ($notify !== [] && in_array($status, ['published', 'updated', 'postponed'], true)) {
            $this->notifier?->changed($id, $notify);
        }
        $msg = ($why === 'duplicate' ? 'Sloučeno s #' . $id . ' (skóre ' . ($match['score'] ?? '?') . ')' : 'Stejný zdroj')
            . ($applied !== [] ? '; změněno: ' . implode(', ', $applied) : '')
            . ($conflicts !== [] ? '; konflikty: ' . implode(', ', $conflicts) : '');

        return $this->log($ctx, $url, $why === 'duplicate' ? 'merged' : ($applied !== [] || $conflicts !== [] ? 'updated' : 'unchanged'), $id, $msg, null);
    }

    public function geocode(int $id, bool $force = false): void
    {
        if ($this->geocoder === null || !$this->settings->bool('geocoding_enabled')) {
            return;
        }
        $t = $this->repo->find($id);
        if ($t === null || ($t['lat'] !== null && !$force) || $t['geo_precision'] === 'venue' && !$force) {
            return;
        }
        try {
            $geo = $this->geocoder->locate($t);
        } catch (\Throwable $e) {
            error_log('tournament geocode: ' . $e->getMessage());

            return;
        }
        if ($geo !== null) {
            $this->repo->update($id, ['lat' => $geo['lat'], 'lng' => $geo['lng'], 'geo_precision' => $geo['precision']]);
        }
    }

    /**
     * @param array<string, mixed>|null $facts
     * @return array{outcome: string, tournament_id: int|null, message: string}
     */
    private function log(ImportContext $ctx, ?string $url, string $outcome, ?int $id, string $message, ?array $facts): array
    {
        $this->repo->db()->insert('tournament_import_logs', [
            'job_id' => $ctx->jobId, 'provider' => $ctx->provider, 'url' => $url === null ? null : mb_substr($url, 0, 500),
            'outcome' => $outcome, 'tournament_id' => $id, 'message' => mb_substr($message, 0, 1000),
            'facts' => $facts === null ? null : json_encode($facts, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR),
        ]);

        return ['outcome' => $outcome, 'tournament_id' => $id, 'message' => $message];
    }
}
