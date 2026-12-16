<?php

declare(strict_types=1);

namespace App\Social\Messages\Groups;

use App\Safety\SafetyShield;
use App\Social\Messages\MessageRepository;
use App\Social\SocialNotFound;
use App\Social\SocialPhotoStorage;
use App\Social\SocialPeople;
use Closure;
use InvalidArgumentException;

/**
 * Skupinové konverzace: založení, členové a role, přejmenování, fotka skupiny, odchod.
 * Přidávat smí jen správce (owner, admin) a jen svoje přátele, se kterými není v blokaci.
 * Každá změna pošle do skupiny systémovou událost (`system_event`).
 */
final class GroupService
{
    /** Nejvýš tolik členů skupiny včetně zakladatele. */
    public const MAX_MEMBERS = 32;
    public const MAX_TITLE = 60;
    private const MAX_CLIENT_KEY = 64;

    /** @var (Closure(int, string, string, array<string, mixed>): int)|null */
    private ?Closure $postSystem = null;
    /** @var Closure(int, int, string, string): void push (od, komu, uuid konverzace, text) */
    private Closure $push;

    public function __construct(
        private readonly MessageRepository $repo,
        private readonly SocialPeople $people,
        private readonly ?SafetyShield $shield = null,
        ?Closure $push = null,
        private readonly SocialPhotoStorage $photos = new SocialPhotoStorage(),
    ) {
        $this->push = $push ?? static function (int $from, int $to, string $conversation, string $text): void {
            \App\Social\SocialPush::make()->group($from, $to, $conversation, $text);
        };
    }

    /** @param Closure(int, string, string, array<string, mixed>): int $postSystem */
    public function setPostSystem(Closure $postSystem): void
    {
        $this->postSystem = $postSystem;
    }

    /** @param Closure(int, int, string, string): void $push */
    public function setPush(Closure $push): void
    {
        $this->push = $push;
    }

    /**
     * Založí skupinu. Opakování se stejným `client_key` vrátí tutéž skupinu (bez další zprávy a pushů).
     *
     * @param list<string> $memberPublicIds
     * @return array<string, mixed> řádek social_conversations
     */
    public function create(int $viewer, string $title, array $memberPublicIds, string $clientKey): array
    {
        $clientKey = trim($clientKey);
        if ($clientKey === '' || mb_strlen($clientKey) > self::MAX_CLIENT_KEY) {
            throw new InvalidArgumentException('Neplatné id skupiny.');
        }
        $existing = social_db()->fetch('SELECT * FROM social_conversations WHERE created_by = ? AND client_key = ?', [$viewer, $clientKey]);
        if ($existing !== null) {
            return $existing;
        }
        $title = $this->cleanTitle($title);
        $members = $this->resolveNew($viewer, $memberPublicIds, []);
        if ($members === []) {
            throw new InvalidArgumentException('Vyber aspoň jednoho přítele.');
        }
        if (count($members) + 1 > self::MAX_MEMBERS) {
            throw new InvalidArgumentException('Skupina může mít nejvýš ' . self::MAX_MEMBERS . ' členů.');
        }
        $this->shield()->rates()->hit($viewer, 'group_create', 20, 86400);
        [$id, $created] = $this->repo->transaction(fn (): array => $this->repo->createGroup($viewer, $clientKey, $title, $members, gmdate('Y-m-d H:i:s')));
        $row = $this->repo->conversationById($id) ?? throw new SocialNotFound('Skupina neexistuje.');
        if ($created) {
            $this->event($id, 'group-created:' . $row['uuid'], 'group_created', $this->name($viewer) . ' založil skupinu „' . $title . '“.', 'person.3.fill', $viewer);
            foreach ($members as $member) {
                ($this->push)($viewer, $member, (string) $row['uuid'], 'tě přidal do skupiny „' . $title . '“.');
            }
        }

        return $row;
    }

    /**
     * Přidá přátele správce do skupiny (kdo odešel, vrátí se). Už přítomné tiše přeskočí.
     *
     * @param list<string> $publicIds
     * @return list<int> nově přidaní
     */
    public function addMembers(int $viewer, string $uuid, array $publicIds): array
    {
        [$group] = $this->admin($viewer, $uuid);
        $current = array_map(static fn (array $m): int => (int) $m['user_id'], $this->repo->groupMembers((int) $group['id']));
        $new = $this->resolveNew($viewer, $publicIds, $current);
        if ($new === []) {
            return [];
        }
        if (count($current) + count($new) > self::MAX_MEMBERS) {
            throw new InvalidArgumentException('Skupina může mít nejvýš ' . self::MAX_MEMBERS . ' členů.');
        }
        $this->shield()->rates()->hit($viewer, 'group_members', 60, 3600);
        $added = $this->repo->transaction(function () use ($group, $new): array {
            $locked = $this->repo->lockedConversation((int) $group['id']) ?? throw new SocialNotFound('Skupina neexistuje.');
            $now = gmdate('Y-m-d H:i:s');
            $out = [];
            foreach ($new as $userId) {
                if ($this->repo->addGroupMember((int) $locked['id'], $userId, $locked['last_message_id'] === null ? null : (int) $locked['last_message_id'], $now)) {
                    $out[] = $userId;
                }
            }

            return $out;
        });
        if ($added !== []) {
            $names = implode(', ', array_map(fn (int $id): string => $this->name($id), $added));
            $this->event((int) $group['id'], 'group-added:' . $group['uuid'] . ':' . implode('-', $added) . ':' . microtime(true), 'member_added', $this->name($viewer) . ' přidal: ' . $names . '.', 'person.badge.plus', $viewer);
            foreach ($added as $member) {
                ($this->push)($viewer, $member, (string) $group['uuid'], 'tě přidal do skupiny „' . $group['title'] . '“.');
            }
        }

        return $added;
    }

    /** Odebere člena. Zakladatele odebrat nejde, správce odebere jen zakladatel. */
    public function removeMember(int $viewer, string $uuid, string $publicId): void
    {
        [$group, $me] = $this->admin($viewer, $uuid);
        $user = $this->people->userByPublicId($publicId) ?? throw new SocialNotFound('Hráč neexistuje.');
        $target = (int) $user['id'];
        if ($target === $viewer) {
            throw new InvalidArgumentException('Ze skupiny odejdi přes „Opustit skupinu“.');
        }
        $member = $this->repo->member((int) $group['id'], $target);
        if ($member === null || $member['left_at'] !== null) {
            return;
        }
        if ($member['role'] === 'owner' || ($member['role'] === 'admin' && $me['role'] !== 'owner')) {
            throw new InvalidArgumentException('Tohoto člena odebrat nemůžeš.');
        }
        $this->repo->updateMember((int) $group['id'], $target, ['left_at' => gmdate('Y-m-d H:i:s'), 'role' => 'member', 'chat_seen_at' => null, 'typing_at' => null]);
        $this->event((int) $group['id'], 'group-removed:' . $group['uuid'] . ':' . $target . ':' . microtime(true), 'member_removed', $this->name($viewer) . ' odebral ' . $this->name($target) . '.', 'person.badge.minus', $viewer);
    }

    /** Odchod ze skupiny. Odchází-li zakladatel, vlastnictví převezme nejstarší správce, jinak nejstarší člen. */
    public function leave(int $viewer, string $uuid): void
    {
        [$group, $me] = $this->member($viewer, $uuid);
        $this->repo->transaction(function () use ($group, $me, $viewer): void {
            $this->repo->lockedConversation((int) $group['id']);
            $this->repo->updateMember((int) $group['id'], $viewer, ['left_at' => gmdate('Y-m-d H:i:s'), 'role' => 'member', 'chat_seen_at' => null, 'typing_at' => null]);
            if ($me['role'] === 'owner') {
                $rest = $this->repo->groupMembers((int) $group['id']);
                usort($rest, static fn (array $a, array $b): int => [$a['role'] === 'admin' ? 0 : 1, (string) $a['joined_at']] <=> [$b['role'] === 'admin' ? 0 : 1, (string) $b['joined_at']]);
                if ($rest !== []) {
                    $this->repo->updateMember((int) $group['id'], (int) $rest[0]['user_id'], ['role' => 'owner']);
                }
            }
        });
        $this->event((int) $group['id'], 'group-left:' . $group['uuid'] . ':' . $viewer . ':' . microtime(true), 'member_left', $this->name($viewer) . ' opustil skupinu.', 'figure.walk', $viewer);
    }

    public function rename(int $viewer, string $uuid, string $title): void
    {
        [$group] = $this->admin($viewer, $uuid);
        $title = $this->cleanTitle($title);
        if ($title === (string) $group['title']) {
            return;
        }
        $this->shield()->rates()->hit($viewer, 'group_rename', 20, 3600);
        $this->repo->updateConversation((int) $group['id'], ['title' => $title]);
        $this->event((int) $group['id'], 'group-renamed:' . $group['uuid'] . ':' . md5($title) . ':' . microtime(true), 'renamed', $this->name($viewer) . ' přejmenoval skupinu na „' . $title . '“.', 'pencil', $viewer);
    }

    /**
     * Správce nastaví fotku skupiny (`$tmpFile`), nebo ji odebere (`null`).
     * Fotka se znovu zakóduje na čtverec 512 px; stará se smaže až po uložení nové.
     */
    public function setAvatar(int $viewer, string $uuid, ?string $tmpFile): void
    {
        [$group] = $this->admin($viewer, $uuid);
        $old = is_string($group['avatar_path'] ?? null) && $group['avatar_path'] !== '' ? (string) $group['avatar_path'] : null;
        if ($tmpFile === null && $old === null) {
            return;
        }
        $this->shield()->rates()->hit($viewer, 'group_avatar', 20, 3600);
        $new = $tmpFile !== null ? $this->photos->storeGroupAvatar((int) $group['id'], $tmpFile) : null;
        try {
            $this->repo->updateConversation((int) $group['id'], ['avatar_path' => $new]);
        } catch (\Throwable $e) {
            $this->photos->delete($new);
            throw $e;
        }
        $this->photos->delete($old);
        $this->event((int) $group['id'], 'group-avatar:' . $group['uuid'] . ':' . microtime(true), 'avatar',
            $this->name($viewer) . ($new !== null ? ' změnil fotku skupiny.' : ' odebral fotku skupiny.'), 'photo', $viewer);
    }

    /** Soubor fotky skupiny pro člena (absolutní cesta), nebo null. */
    public function avatarFile(int $viewer, string $uuid): ?string
    {
        [$group] = $this->member($viewer, $uuid);
        $path = $group['avatar_path'] ?? null;

        return is_string($path) && $path !== '' ? $this->photos->absolute($path) : null;
    }

    /** Zakladatel jmenuje nebo sesadí správce (`admin` | `member`). */
    public function setRole(int $viewer, string $uuid, string $publicId, string $role): void
    {
        [$group, $me] = $this->member($viewer, $uuid);
        if ($me['role'] !== 'owner') {
            throw new InvalidArgumentException('Správce jmenuje jen zakladatel skupiny.');
        }
        if (!in_array($role, ['admin', 'member'], true)) {
            throw new InvalidArgumentException('Neznámá role.');
        }
        $user = $this->people->userByPublicId($publicId) ?? throw new SocialNotFound('Hráč neexistuje.');
        $member = $this->repo->member((int) $group['id'], (int) $user['id']);
        if ($member === null || $member['left_at'] !== null || $member['role'] === 'owner') {
            throw new InvalidArgumentException('Tomuto členovi roli změnit nejde.');
        }
        $this->repo->updateMember((int) $group['id'], (int) $user['id'], ['role' => $role]);
    }

    /**
     * Skupina pro klienta: název, členové s rolemi, moje role.
     *
     * @param array<string, mixed> $group řádek social_conversations
     * @return array<string, mixed>
     */
    public function present(int $viewer, array $group): array
    {
        $members = $this->repo->groupMembers((int) $group['id']);
        $users = $this->people->users(array_map(static fn (array $m): int => (int) $m['user_id'], $members));
        $role = null;
        $list = [];
        foreach ($members as $member) {
            $id = (int) $member['user_id'];
            if ($id === $viewer) {
                $role = (string) $member['role'];
            }
            if (!isset($users[$id])) {
                continue;
            }
            $list[] = ['player' => $users[$id], 'role' => (string) $member['role'], 'me' => $id === $viewer];
        }

        return [
            'title' => (string) $group['title'],
            // Adresa se mění s každou novou fotkou (verze z cesty), aby se nevzala stará z mezipaměti.
            'avatar' => is_string($group['avatar_path'] ?? null) && $group['avatar_path'] !== ''
                ? '/api/v1/social/groups/' . $group['uuid'] . '/avatar?v=' . substr(sha1((string) $group['avatar_path']), 0, 10)
                : null,
            'members' => $list,
            'memberCount' => count($list),
            'role' => $role,
            'maxMembers' => self::MAX_MEMBERS,
        ];
    }

    /**
     * Skupina a můj řádek člena; nečlen i ten, kdo odešel, dostane „nenalezeno“.
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    public function member(int $viewer, string $uuid): array
    {
        $group = $this->repo->conversationByUuid(trim($uuid));
        if ($group === null || ($group['type'] ?? 'pair') !== 'group') {
            throw new SocialNotFound('Skupina neexistuje.');
        }
        $member = $this->repo->member((int) $group['id'], $viewer);
        if ($member === null || $member['left_at'] !== null) {
            throw new SocialNotFound('Skupina neexistuje.');
        }

        return [$group, $member];
    }

    /** @return array{0: array<string, mixed>, 1: array<string, mixed>} */
    private function admin(int $viewer, string $uuid): array
    {
        [$group, $member] = $this->member($viewer, $uuid);
        if (!in_array($member['role'], ['owner', 'admin'], true)) {
            throw new InvalidArgumentException('Tohle může jen správce skupiny.');
        }

        return [$group, $member];
    }

    /**
     * Hráči podle publicId, kteří ve skupině ještě nejsou: musí to být přátelé `$viewer` a nesmí být v blokaci.
     *
     * @param list<string> $publicIds
     * @param list<int> $current
     * @return list<int>
     */
    private function resolveNew(int $viewer, array $publicIds, array $current): array
    {
        $friends = array_flip($this->people->friendIds($viewer));
        $out = [];
        foreach (array_slice(array_values(array_unique(array_filter($publicIds, 'is_string'))), 0, self::MAX_MEMBERS) as $publicId) {
            $user = $this->people->userByPublicId($publicId);
            if ($user === null) {
                throw new SocialNotFound('Hráč neexistuje.');
            }
            $id = (int) $user['id'];
            if ($id === $viewer || in_array($id, $current, true)) {
                continue;
            }
            if (!isset($friends[$id]) || $this->people->blockedEitherWay($viewer, $id)) {
                throw new InvalidArgumentException('Do skupiny můžeš přidat jen svoje přátele.');
            }
            $out[] = $id;
        }

        return array_values(array_unique($out));
    }

    private function cleanTitle(string $title): string
    {
        if (!mb_check_encoding($title, 'UTF-8')) {
            throw new InvalidArgumentException('Název není platný text.');
        }
        $title = trim((string) preg_replace('/\s+/u', ' ', $title));
        if ($title === '') {
            throw new InvalidArgumentException('Zadej název skupiny.');
        }
        if (mb_strlen($title) > self::MAX_TITLE) {
            throw new InvalidArgumentException('Název může mít nejvýš ' . self::MAX_TITLE . ' znaků.');
        }
        if ($this->shield()->filter()->check($title)['action'] === 'reject') {
            throw new InvalidArgumentException('Tento název nejde použít.');
        }

        return $title;
    }

    private function event(int $conversationId, string $clientId, string $type, string $text, string $icon, ?int $actor = null): void
    {
        if ($this->postSystem !== null) {
            // client_id má nejvýš 64 znaků: dlouhé klíče (uuid + id + čas) se zkrátí hashem.
            if (strlen($clientId) > 64) {
                $clientId = explode(':', $clientId, 2)[0] . ':' . sha1($clientId);
            }
            ($this->postSystem)($conversationId, $clientId, 'system_event', ['type' => $type, 'text' => $text, 'icon' => $icon, 'actor' => $actor]);
        }
    }

    private function name(int $userId): string
    {
        $user = $this->people->users([$userId])[$userId] ?? [];
        $name = trim((string) ($user['first'] ?? '') . ' ' . (string) ($user['last'] ?? ''));

        return $name !== '' ? $name : (string) ($user['username'] ?? 'Hráč');
    }

    private function shield(): SafetyShield
    {
        return $this->shield ?? SafetyShield::instance();
    }
}
