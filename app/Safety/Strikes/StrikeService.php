<?php

declare(strict_types=1);

namespace App\Safety\Strikes;

use App\Core\Database;
use App\Safety\AuditLog;
use App\Safety\Exceptions\RestrictedException;
use App\Safety\SafetySettings;
use App\Safety\Severity;

/**
 * Strike systém a sankce. Pořadí porušení → sankce podle strike_ladder (výchozí: upozornění,
 * oficiální varování, 24 h bez publikování, 7 dní bez publikování, přezkoumání účtu).
 * Platnost strike roste s opakováním (strike_expiry_steps, výchozí 1, 7, 30, 90 dní, pak trvale).
 *
 * Pravidla: jeden job = nejvýš jeden strike (unikátní klíč), jeden strike = nejvýš jedna sankce,
 * permanentní ban nikdy automaticky (jen admin), kritické porušení = okamžitá blokace publikování
 * a urgentní přezkoumání účtu. Pozastavení a ban mění users.status v hlavní DB.
 */
final class StrikeService
{
    public const RESTRICTION_TYPES = ['notice', 'warning', 'publish_ban', 'account_review', 'suspension', 'permanent_ban'];
    /** Sankce, které brání publikování. */
    private const BLOCKING = ['publish_ban', 'account_review', 'suspension', 'permanent_ban'];

    public function __construct(
        private readonly Database $social,
        private readonly Database $main,
        private readonly SafetySettings $settings,
        private readonly AuditLog $audit,
    ) {
    }

    /**
     * Strike za potvrzené porušení z jobu. Opakované volání pro stejný job nic nepřidá.
     *
     * @return array{strike_id: int, created: bool, restriction: ?array<string, mixed>}
     */
    public function addForJob(int $jobId, int $userId, string $category, string $severity, string $source, ?int $actorId, string $reason = ''): array
    {
        $severity = $severity === Severity::SAFE ? Severity::LOW : $severity;
        $expires = $this->expiresAt($userId);
        $inserted = $this->social->query(
            'INSERT IGNORE INTO user_strikes (user_id, job_id, category, severity, reason, source, expires_at, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$userId, $jobId, $category, $severity, mb_substr($reason, 0, 500), $source, $expires, $actorId]
        )->rowCount() > 0;
        $strike = $this->social->fetch('SELECT * FROM user_strikes WHERE job_id = ?', [$jobId]);
        if ($strike === null) {
            throw new \RuntimeException('Strike se nepodařilo uložit.');
        }
        if (!$inserted) {
            return ['strike_id' => (int) $strike['id'], 'created' => false, 'restriction' => null];
        }
        $this->audit->record($actorId, 'strike.add', 'user', (string) $userId, null, $category . ':' . $severity, $reason, ['job_id' => $jobId, 'source' => $source]);

        return ['strike_id' => (int) $strike['id'], 'created' => true, 'restriction' => $this->escalate($userId, (int) $strike['id'], $severity, $actorId)];
    }

    /** Ruční strike od admina (bez jobu). */
    public function addManual(int $userId, string $category, string $severity, string $reason, int $actorId): array
    {
        if (!Severity::valid($severity) || $severity === Severity::SAFE) {
            throw new \InvalidArgumentException('Vyber závažnost.');
        }
        $id = $this->social->insert('user_strikes', [
            'user_id' => $userId, 'job_id' => null, 'category' => mb_substr($category, 0, 40), 'severity' => $severity,
            'reason' => mb_substr($reason, 0, 500), 'source' => 'admin', 'created_by' => $actorId,
            'expires_at' => $this->expiresAt($userId),
        ]);
        $this->audit->record($actorId, 'strike.add_manual', 'user', (string) $userId, null, $category . ':' . $severity, $reason);

        return ['strike_id' => $id, 'created' => true, 'restriction' => $this->escalate($userId, $id, $severity, $actorId)];
    }

    /** Zruší strike (uznané odvolání, admin override) a sankci, kterou vyvolal. */
    public function revoke(int $strikeId, int $actorId, string $reason): void
    {
        $strike = $this->social->fetch('SELECT * FROM user_strikes WHERE id = ?', [$strikeId]);
        if ($strike === null || $strike['status'] === 'revoked') {
            return;
        }
        $this->social->query('UPDATE user_strikes SET status = \'revoked\', revoked_at = UTC_TIMESTAMP(), revoked_by = ? WHERE id = ?', [$actorId, $strikeId]);
        $this->audit->record($actorId, 'strike.revoke', 'user', (string) $strike['user_id'], (string) $strike['status'], 'revoked', $reason, ['strike_id' => $strikeId]);
        foreach ($this->social->fetchAll('SELECT id FROM user_restrictions WHERE strike_id = ? AND status = \'active\'', [$strikeId]) as $r) {
            $this->lift((int) $r['id'], $actorId, 'Strike zrušen: ' . $reason);
        }
    }

    /** Sankce bez strike (ruční varování, omezení účtu, ban) — jen admin. */
    public function restrict(int $userId, string $type, ?int $hours, string $reason, ?int $actorId, ?int $strikeId = null): array
    {
        if (!in_array($type, self::RESTRICTION_TYPES, true)) {
            throw new \InvalidArgumentException('Neznámý typ omezení.');
        }
        if ($type === 'permanent_ban' && $actorId === null) {
            // Permanentní ban nikdy jen na základě automatického výsledku.
            throw new \LogicException('Permanentní ban smí udělit jen administrátor.');
        }
        $ends = $hours !== null && $hours > 0 ? gmdate('Y-m-d H:i:s', time() + 3600 * $hours) : null;
        $locks = in_array($type, ['suspension', 'permanent_ban'], true);
        $publicId = self::uuid();
        $this->social->query(
            'INSERT IGNORE INTO user_restrictions (public_id, user_id, type, reason, strike_id, ends_at, account_locked, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$publicId, $userId, $type, mb_substr($reason, 0, 500), $strikeId, $ends, $locks ? 1 : 0, $actorId]
        );
        $row = $this->social->fetch('SELECT * FROM user_restrictions WHERE public_id = ?', [$publicId])
            ?? ($strikeId !== null ? $this->social->fetch('SELECT * FROM user_restrictions WHERE strike_id = ?', [$strikeId]) : null);
        if ($row === null) {
            throw new \RuntimeException('Omezení se nepodařilo uložit.');
        }
        if ($locks && (string) $row['public_id'] === $publicId) {
            $this->main->query('UPDATE users SET status = \'blocked\', remember_token_hash = NULL WHERE id = ?', [$userId]);
            $this->main->query('DELETE FROM api_tokens WHERE user_id = ?', [$userId]);
        }
        if ((string) $row['public_id'] === $publicId) {
            $this->audit->record($actorId, 'restriction.add', 'user', (string) $userId, null, $type . ($ends !== null ? ' until ' . $ends : ''), $reason, ['restriction_id' => (int) $row['id'], 'strike_id' => $strikeId]);
        }

        return $row;
    }

    public function lift(int $restrictionId, ?int $actorId, string $reason): void
    {
        $row = $this->social->fetch('SELECT * FROM user_restrictions WHERE id = ?', [$restrictionId]);
        if ($row === null || $row['status'] !== 'active') {
            return;
        }
        $this->social->query('UPDATE user_restrictions SET status = \'lifted\', lifted_at = UTC_TIMESTAMP(), lifted_by = ? WHERE id = ?', [$actorId, $restrictionId]);
        $this->unlockIfClear((int) $row['user_id'], (bool) $row['account_locked']);
        $this->audit->record($actorId, 'restriction.lift', 'user', (string) $row['user_id'], (string) $row['type'], 'lifted', $reason, ['restriction_id' => $restrictionId]);
    }

    /** Údržba: vypršelé strikes a sankce. Vrátí počty. @return array{strikes: int, restrictions: int} */
    public function expire(): array
    {
        $strikes = $this->social->query('UPDATE user_strikes SET status = \'expired\' WHERE status = \'active\' AND expires_at IS NOT NULL AND expires_at <= UTC_TIMESTAMP()')->rowCount();
        $rows = $this->social->fetchAll('SELECT id, user_id, type, account_locked FROM user_restrictions WHERE status = \'active\' AND ends_at IS NOT NULL AND ends_at <= UTC_TIMESTAMP() LIMIT 500');
        foreach ($rows as $row) {
            $this->social->query('UPDATE user_restrictions SET status = \'expired\' WHERE id = ? AND status = \'active\'', [(int) $row['id']]);
            $this->unlockIfClear((int) $row['user_id'], (bool) $row['account_locked']);
            $this->audit->record(null, 'restriction.expire', 'user', (string) $row['user_id'], (string) $row['type'], 'expired', 'Automatické vypršení', ['restriction_id' => (int) $row['id']]);
        }

        return ['strikes' => $strikes, 'restrictions' => count($rows)];
    }

    /**
     * Brání omezení publikování? Vyhodí RestrictedException s typem a koncem omezení.
     */
    public function assertCanPublish(int $userId): void
    {
        $marks = implode(',', array_fill(0, count(self::BLOCKING), '?'));
        $row = $this->social->fetch(
            "SELECT type, ends_at FROM user_restrictions WHERE user_id = ? AND status = 'active' AND type IN ({$marks})
               AND (ends_at IS NULL OR ends_at > UTC_TIMESTAMP())
             ORDER BY ends_at IS NULL DESC, ends_at DESC LIMIT 1",
            [$userId, ...self::BLOCKING]
        );
        if ($row === null) {
            return;
        }
        $ends = $row['ends_at'] === null ? null : gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($row['ends_at'] . ' UTC'));
        $message = match ((string) $row['type']) {
            'account_review' => 'Tvůj účet teď kontroluje moderátorský tým. Do té doby nemůžeš nic zveřejňovat.',
            'permanent_ban', 'suspension' => 'Tvůj účet je pozastavený.',
            default => 'Kvůli porušení pravidel komunity teď nemůžeš zveřejňovat obsah.',
        };
        throw new RestrictedException((string) $row['type'], $ends, $message);
    }

    /** @return array{active_strikes: int, restrictions: list<array<string, mixed>>} */
    public function standing(int $userId): array
    {
        $active = (int) ($this->social->fetch(
            'SELECT COUNT(*) AS n FROM user_strikes WHERE user_id = ? AND status = \'active\' AND (expires_at IS NULL OR expires_at > UTC_TIMESTAMP())',
            [$userId]
        )['n'] ?? 0);

        return [
            'active_strikes' => $active,
            'restrictions' => $this->social->fetchAll(
                'SELECT public_id, type, reason, starts_at, ends_at FROM user_restrictions WHERE user_id = ? AND status = \'active\' AND (ends_at IS NULL OR ends_at > UTC_TIMESTAMP()) ORDER BY id DESC',
                [$userId]
            ),
        ];
    }

    /**
     * Co by přinesl další (nekritický) strike: krok žebříčku pro počet aktivních strikes + 1.
     *
     * @return array{type: string, hours: ?int}|null
     */
    public function nextSanction(int $userId): ?array
    {
        $ladder = array_values((array) $this->settings->get('strike_ladder'));
        if ($ladder === [] || !$this->settings->bool('auto_strikes_enabled')) {
            return null;
        }
        $count = (int) ($this->social->fetch(
            'SELECT COUNT(*) AS n FROM user_strikes WHERE user_id = ? AND status = \'active\' AND (expires_at IS NULL OR expires_at > UTC_TIMESTAMP())',
            [$userId]
        )['n'] ?? 0);
        $step = $ladder[min($count + 1, count($ladder)) - 1];
        $type = (string) ($step['type'] ?? 'notice');
        if ($type === 'permanent_ban') {
            $type = 'account_review';
        }
        $hours = (int) ($step['hours'] ?? 0);

        return ['type' => $type, 'hours' => $hours > 0 ? $hours : null];
    }

    /**
     * Kolik dní by platil další strike: krok strike_expiry_steps podle počtu nezrušených strikes
     * za posledních strike_history_days dní (aktivních i vypršelých). Null = trvale.
     */
    public function nextExpiryDays(int $userId): ?int
    {
        $steps = array_values(array_map('intval', (array) $this->settings->get('strike_expiry_steps')));
        if ($steps === []) {
            $steps = [90];
        }
        $window = max(1, $this->settings->int('strike_history_days'));
        $previous = (int) ($this->social->fetch(
            'SELECT COUNT(*) AS n FROM user_strikes WHERE user_id = ? AND status <> \'revoked\' AND created_at > DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? DAY)',
            [$userId, $window]
        )['n'] ?? 0);
        $days = $steps[min($previous, count($steps) - 1)];

        return $days > 0 ? $days : null;
    }

    /**
     * Přepočítá konec aktivních strikes podle strike_expiry_steps (po změně nastavení).
     * N-tý strike hráče v okně opakování dostane N-tý krok. Vrátí počet změněných.
     */
    public function recomputeExpiry(?int $actorId = null): int
    {
        $steps = array_values(array_map('intval', (array) $this->settings->get('strike_expiry_steps')));
        if ($steps === []) {
            return 0;
        }
        $window = max(1, $this->settings->int('strike_history_days'));
        $changed = 0;
        foreach ($this->social->fetchAll('SELECT DISTINCT user_id FROM user_strikes WHERE status = \'active\'') as $u) {
            $rows = $this->social->fetchAll(
                'SELECT id, status, created_at, expires_at FROM user_strikes WHERE user_id = ? AND status <> \'revoked\' ORDER BY created_at, id',
                [(int) $u['user_id']]
            );
            foreach ($rows as $i => $row) {
                if ($row['status'] !== 'active') {
                    continue;
                }
                $created = (int) strtotime($row['created_at'] . ' UTC');
                $previous = 0;
                for ($j = 0; $j < $i; $j++) {
                    if ((int) strtotime($rows[$j]['created_at'] . ' UTC') > $created - 86400 * $window) {
                        $previous++;
                    }
                }
                $days = $steps[min($previous, count($steps) - 1)];
                $expires = $days > 0 ? gmdate('Y-m-d H:i:s', $created + 86400 * $days) : null;
                if ($expires === $row['expires_at']) {
                    continue;
                }
                $this->social->query('UPDATE user_strikes SET expires_at = ? WHERE id = ?', [$expires, (int) $row['id']]);
                $this->audit->record($actorId, 'strike.expiry', 'user', (string) $u['user_id'], (string) $row['expires_at'], $expires ?? 'never', 'Přepočet platnosti podle nastavení', ['strike_id' => (int) $row['id']]);
                $changed++;
            }
        }

        return $changed;
    }

    private function expiresAt(int $userId): ?string
    {
        $days = $this->nextExpiryDays($userId);

        return $days === null ? null : gmdate('Y-m-d H:i:s', time() + 86400 * $days);
    }

    /** Sankce za nový strike podle počtu aktivních strikes (kritické porušení má vlastní postup). */
    private function escalate(int $userId, int $strikeId, string $severity, ?int $actorId): ?array
    {
        if ($severity === Severity::CRITICAL) {
            return $this->restrict($userId, 'account_review', null, 'Kritické porušení: okamžitá blokace a urgentní kontrola.', $actorId, $strikeId);
        }
        $count = (int) ($this->social->fetch(
            'SELECT COUNT(*) AS n FROM user_strikes WHERE user_id = ? AND status = \'active\' AND (expires_at IS NULL OR expires_at > UTC_TIMESTAMP())',
            [$userId]
        )['n'] ?? 0);
        $ladder = array_values((array) $this->settings->get('strike_ladder'));
        if ($ladder === [] || $count < 1) {
            return null;
        }
        $step = $ladder[min($count, count($ladder)) - 1];
        $type = (string) ($step['type'] ?? 'notice');
        if ($type === 'permanent_ban') {
            // Ani nastavení nesmí vést k automatickému banu: místo toho přezkoumání účtu.
            $type = 'account_review';
        }
        $hours = (int) ($step['hours'] ?? 0);

        return $this->restrict($userId, $type, $hours > 0 ? $hours : null, 'Porušení pravidel komunity (' . $count . '. strike).', $actorId, $strikeId);
    }

    private function unlockIfClear(int $userId, bool $wasLocked): void
    {
        if (!$wasLocked) {
            return;
        }
        $still = $this->social->fetch(
            'SELECT 1 FROM user_restrictions WHERE user_id = ? AND status = \'active\' AND account_locked = 1 AND (ends_at IS NULL OR ends_at > UTC_TIMESTAMP()) LIMIT 1',
            [$userId]
        );
        if ($still === null) {
            $this->main->query('UPDATE users SET status = \'active\' WHERE id = ? AND status = \'blocked\'', [$userId]);
        }
    }

    public static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr(ord($b[6]) & 0x0f | 0x40);
        $b[8] = chr(ord($b[8]) & 0x3f | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
