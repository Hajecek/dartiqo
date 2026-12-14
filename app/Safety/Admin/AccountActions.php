<?php

declare(strict_types=1);

namespace App\Safety\Admin;

use App\Safety\SafetyShield;
use App\Safety\Severity;
use InvalidArgumentException;

/**
 * Ruční zásahy admina u hráče (User Violations): poznámka, varování, strike, omezení, ban,
 * zrušení strike a sankce. Vše přes StrikeService (audit, odemčení účtu), vždy s kontrolou admina.
 */
final class AccountActions
{
    public const OPS = ['note', 'warn', 'strike', 'restrict', 'ban', 'revoke', 'lift'];

    public function __construct(private readonly SafetyShield $shield)
    {
    }

    /** @param array<string, mixed> $input */
    public function perform(int $userId, string $op, array $input, int $actorId): string
    {
        $this->shield->assertAdmin($actorId);
        $user = $this->shield->main()->fetch('SELECT id, role FROM users WHERE id = ?', [$userId]);
        if ($user === null) {
            throw new InvalidArgumentException('Hráč neexistuje.');
        }
        $reason = trim(mb_substr((string) ($input['reason'] ?? ''), 0, 500));
        $strikes = $this->shield->strikes();
        if (in_array($op, ['warn', 'strike', 'restrict', 'ban'], true) && $userId === $actorId) {
            throw new InvalidArgumentException('Sám sobě sankci udělit nejde.');
        }

        switch ($op) {
            case 'note':
                $note = trim(mb_substr((string) ($input['note'] ?? ''), 0, 1000));
                if (mb_strlen($note) < 2) {
                    throw new InvalidArgumentException('Poznámka je prázdná.');
                }
                $id = $this->shield->social()->insert('moderation_admin_notes', ['user_id' => $userId, 'author_id' => $actorId, 'note' => $note]);
                $this->shield->audit()->record($actorId, 'note.add', 'user', (string) $userId, null, 'note #' . $id, mb_substr($note, 0, 500));

                return 'Poznámka uložena.';
            case 'warn':
                $strikes->restrict($userId, 'warning', null, $reason !== '' ? $reason : 'Oficiální varování moderátora', $actorId);

                return 'Varování uděleno.';
            case 'strike':
                $severity = (string) ($input['severity'] ?? '');
                if (!Severity::valid($severity) || $severity === Severity::SAFE) {
                    throw new InvalidArgumentException('Vyber závažnost strike.');
                }
                if ($reason === '') {
                    throw new InvalidArgumentException('U ručního strike napiš důvod.');
                }
                $category = strtolower(trim((string) ($input['category'] ?? 'community_guidelines')));
                if (!preg_match('~^[a-z0-9_/-]{2,40}$~', $category)) {
                    $category = 'community_guidelines';
                }
                $result = $strikes->addManual($userId, $category, $severity, $reason, $actorId);

                return 'Strike přidán' . ($result['restriction'] !== null ? ' (sankce: ' . $result['restriction']['type'] . ').' : '.');
            case 'restrict':
                $type = (string) ($input['type'] ?? '');
                if (!in_array($type, ['publish_ban', 'account_review', 'suspension'], true)) {
                    throw new InvalidArgumentException('Vyber typ omezení.');
                }
                $hours = (int) ($input['hours'] ?? 0);
                if ($type !== 'account_review' && ($hours < 1 || $hours > 24 * 365)) {
                    throw new InvalidArgumentException('Délka omezení: 1–8760 hodin.');
                }
                $strikes->restrict($userId, $type, $type === 'account_review' ? null : $hours, $reason !== '' ? $reason : 'Omezení účtu moderátorem', $actorId);

                return 'Omezení uloženo.';
            case 'ban':
                if (mb_strlen($reason) < 5) {
                    throw new InvalidArgumentException('U permanentního banu je důvod povinný (aspoň 5 znaků).');
                }
                if (($input['confirm'] ?? '') !== 'BAN') {
                    throw new InvalidArgumentException('Permanentní ban potvrď napsáním BAN.');
                }
                if (($user['role'] ?? '') === 'admin') {
                    throw new InvalidArgumentException('Administrátora zabanovat nejde (nejdřív mu odeber roli).');
                }
                $strikes->restrict($userId, 'permanent_ban', null, $reason, $actorId);

                return 'Účet je permanentně zablokovaný.';
            case 'revoke':
                $strike = $this->shield->social()->fetch('SELECT id, status FROM user_strikes WHERE id = ? AND user_id = ?', [(int) ($input['strike_id'] ?? 0), $userId]);
                if ($strike === null || $strike['status'] === 'revoked') {
                    throw new InvalidArgumentException('Strike neexistuje nebo je už zrušený.');
                }
                $strikes->revoke((int) $strike['id'], $actorId, $reason !== '' ? $reason : 'Zrušeno moderátorem');

                return 'Strike zrušen.';
            case 'lift':
                $restriction = $this->shield->social()->fetch('SELECT id, status FROM user_restrictions WHERE id = ? AND user_id = ?', [(int) ($input['restriction_id'] ?? 0), $userId]);
                if ($restriction === null || $restriction['status'] !== 'active') {
                    throw new InvalidArgumentException('Omezení neexistuje nebo už neplatí.');
                }
                $strikes->lift((int) $restriction['id'], $actorId, $reason !== '' ? $reason : 'Zrušeno moderátorem');

                return 'Omezení zrušeno.';
        }

        throw new InvalidArgumentException('Neznámá akce.');
    }
}
