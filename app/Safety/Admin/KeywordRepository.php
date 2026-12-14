<?php

declare(strict_types=1);

namespace App\Safety\Admin;

use App\Safety\SafetyShield;
use InvalidArgumentException;

/**
 * Správa slovníku Smart Profanity Filteru (moderation_keywords) z Trust & Safety Center.
 * Každá změna: kontrola admina, validace, audit (stará a nová hodnota), nová verze pravidel
 * a vyprázdnění mezipaměti filtru, aby další kontrola už použila nový slovník.
 */
final class KeywordRepository
{
    public const LISTS = ['blacklist', 'whitelist'];
    public const LANGUAGES = ['any', 'cs', 'sk', 'en', 'de', 'nl', 'pl'];
    public const MODES = ['word', 'prefix', 'phrase'];
    public const SEVERITIES = ['LOW', 'MEDIUM', 'HIGH', 'CRITICAL'];
    public const ACTIONS = ['reject', 'review', 'flag'];

    public function __construct(private readonly SafetyShield $shield)
    {
    }

    /** @param array<string, mixed> $input @return int id nového výrazu */
    public function create(array $input, int $actorId): int
    {
        $this->shield->assertAdmin($actorId);
        $row = $this->validate($input);
        $this->assertUnique($row, null);
        $id = $this->shield->social()->insert('moderation_keywords', $row + ['created_by' => $actorId]);
        $this->shield->audit()->record($actorId, 'keyword.create', 'keyword', (string) $id, null, self::summary($row), $row['note']);
        $this->changed($actorId);

        return $id;
    }

    /** @param array<string, mixed> $input */
    public function update(int $id, array $input, int $actorId): void
    {
        $this->shield->assertAdmin($actorId);
        $old = $this->find($id);
        $row = $this->validate($input);
        $this->assertUnique($row, $id);
        $this->shield->social()->update('moderation_keywords', $row, 'id = :kid', ['kid' => $id]);
        $this->shield->audit()->record($actorId, 'keyword.update', 'keyword', (string) $id, self::summary($old), self::summary($row), $row['note']);
        $this->changed($actorId);
    }

    public function setActive(int $id, bool $active, int $actorId): void
    {
        $this->shield->assertAdmin($actorId);
        $old = $this->find($id);
        if ((bool) $old['active'] === $active) {
            return;
        }
        $this->shield->social()->query('UPDATE moderation_keywords SET active = ? WHERE id = ?', [$active ? 1 : 0, $id]);
        $this->shield->audit()->record($actorId, $active ? 'keyword.activate' : 'keyword.deactivate', 'keyword', (string) $id, self::summary($old), $active ? 'active' : 'inactive');
        $this->changed($actorId);
    }

    public function delete(int $id, int $actorId): void
    {
        $this->shield->assertAdmin($actorId);
        $old = $this->find($id);
        $this->shield->social()->query('DELETE FROM moderation_keywords WHERE id = ?', [$id]);
        $this->shield->audit()->record($actorId, 'keyword.delete', 'keyword', (string) $id, self::summary($old), null, null, ['term' => (string) $old['term'], 'list' => (string) $old['list'], 'language' => (string) $old['language']]);
        $this->changed($actorId);
    }

    /** @return array<string, mixed> */
    public function find(int $id): array
    {
        return $this->shield->social()->fetch('SELECT * FROM moderation_keywords WHERE id = ?', [$id])
            ?? throw new InvalidArgumentException('Výraz neexistuje.');
    }

    /**
     * @param array<string, mixed> $input
     * @return array{list: string, term: string, language: string, match_mode: string, severity: string, action: string, category: string, active: int, note: ?string}
     */
    public function validate(array $input): array
    {
        $term = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) ($input['term'] ?? ''))));
        if (mb_strlen($term) < 2 || mb_strlen($term) > 120) {
            throw new InvalidArgumentException('Výraz musí mít 2–120 znaků.');
        }
        if (preg_match('/[\p{C}<>]/u', $term)) {
            throw new InvalidArgumentException('Výraz obsahuje nepovolené znaky.');
        }
        $pick = static function (string $key, array $allowed, string $label) use ($input): string {
            $value = (string) ($input[$key] ?? '');
            if (!in_array($value, $allowed, true)) {
                throw new InvalidArgumentException('Neplatná hodnota: ' . $label . '.');
            }

            return $value;
        };
        $mode = $pick('match_mode', self::MODES, 'způsob shody');
        if ($mode !== 'phrase' && str_contains($term, ' ')) {
            throw new InvalidArgumentException('Víceslovný výraz musí mít způsob shody „fráze“.');
        }
        if ($mode === 'phrase' && !str_contains($term, ' ')) {
            throw new InvalidArgumentException('Fráze musí mít aspoň dvě slova.');
        }
        if ($mode === 'prefix' && mb_strlen($term) < 3) {
            throw new InvalidArgumentException('Předpona musí mít aspoň 3 znaky (jinak zachytí běžná slova).');
        }
        $category = strtolower(trim((string) ($input['category'] ?? 'profanity')));
        if (!preg_match('~^[a-z0-9_/-]{2,40}$~', $category)) {
            throw new InvalidArgumentException('Kategorie: 2–40 znaků, jen malá písmena, číslice, _ - /.');
        }
        $note = trim(mb_substr((string) ($input['note'] ?? ''), 0, 255));

        return [
            'list' => $pick('list', self::LISTS, 'seznam'),
            'term' => $term,
            'language' => $pick('language', self::LANGUAGES, 'jazyk'),
            'match_mode' => $mode,
            'severity' => $pick('severity', self::SEVERITIES, 'závažnost'),
            'action' => $pick('action', self::ACTIONS, 'akce'),
            'category' => $category,
            'active' => !empty($input['active']) ? 1 : 0,
            'note' => $note === '' ? null : $note,
        ];
    }

    /** @param array<string, mixed> $row */
    private function assertUnique(array $row, ?int $exceptId): void
    {
        // Kolace DB nerozlišuje velikost písmen ani diakritiku, stejně jako unikátní klíč.
        $dup = $this->shield->social()->fetch(
            'SELECT id FROM moderation_keywords WHERE list = ? AND language = ? AND term = ?' . ($exceptId === null ? '' : ' AND id <> ' . $exceptId),
            [$row['list'], $row['language'], $row['term']]
        );
        if ($dup !== null) {
            throw new InvalidArgumentException('Tento výraz už v seznamu pro daný jazyk je (#' . (int) $dup['id'] . ').');
        }
    }

    private function changed(int $actorId): void
    {
        $this->shield->settings()->bumpVersion($actorId);
        $this->shield->forgetCaches();
    }

    /** @param array<string, mixed> $row */
    private static function summary(array $row): string
    {
        return sprintf('%s/%s "%s" %s %s %s %s%s', $row['list'], $row['language'], $row['term'], $row['match_mode'], $row['severity'], $row['action'], $row['category'], (int) $row['active'] === 1 ? '' : ' (inactive)');
    }
}
