<?php

declare(strict_types=1);

namespace App\Social\Messages;

use App\Social\SocialMediaStorage;
use App\Social\SocialPayload;
use App\Social\Types\AchievementType;
use InvalidArgumentException;

/**
 * Přílohy zpráv: fotka, video, hlasová zpráva, pozvánka do online zápasu, úspěch a výsledek zápasu.
 * Ověří vstup, uloží média a připraví údaje pro klienta. Starší aplikace vidí místo přílohy
 * zástupný text v `body` (fallback()).
 */
final class MessageAttachments
{
    public const KINDS = ['text', 'photo', 'video', 'voice', 'invite', 'achievement', 'match'];
    /** Nejdelší video ve zprávě (ms); kontroluje se údaj od klienta. */
    private const MAX_VIDEO_MS = 180_000;
    /** Hlasová zpráva: nejkratší a nejdelší (ms). */
    private const MIN_VOICE_MS = 500;
    private const MAX_VOICE_MS = 300_000;
    /** Průběh hlasitosti: nejvýš tolik sloupců, každý 0–100. */
    private const WAVEFORM_BARS = 64;

    public function __construct(
        private readonly SocialMediaStorage $media,
        private readonly MessageInvites $invites,
    ) {
    }

    public static function kind(mixed $raw): string
    {
        $kind = is_string($raw) && $raw !== '' ? $raw : 'text';
        if (!in_array($kind, self::KINDS, true)) {
            throw new InvalidArgumentException('Neznámý typ zprávy.');
        }

        return $kind;
    }

    /**
     * Ověří přílohu bez vedlejších účinků (média, pozvánka se zakládají až ve store()).
     * Vrátí text přílohy pro lexikon (název úspěchu, jména hráčů).
     *
     * @param array<string, mixed> $input pole požadavku
     * @param array<string, ?string> $files dočasné soubory `media` a `poster`
     * @return array{data: array<string, mixed>, text: string}
     */
    public function validate(string $kind, array $input, array $files): array
    {
        switch ($kind) {
            case 'photo':
                if (($files['media'] ?? null) === null) {
                    throw new InvalidArgumentException('Chybí fotka.');
                }

                return ['data' => [], 'text' => ''];
            case 'video':
                if (($files['media'] ?? null) === null || ($files['poster'] ?? null) === null) {
                    throw new InvalidArgumentException('Chybí video nebo jeho náhled.');
                }
                $duration = self::int($input['duration_ms'] ?? null);
                if ($duration !== null && ($duration < 0 || $duration > self::MAX_VIDEO_MS)) {
                    throw new InvalidArgumentException('Video ve zprávě může mít nejvýše 3 minuty.');
                }

                return ['data' => ['durationMs' => $duration, 'width' => self::int($input['width'] ?? null), 'height' => self::int($input['height'] ?? null)], 'text' => ''];
            case 'voice':
                if (($files['media'] ?? null) === null) {
                    throw new InvalidArgumentException('Chybí nahrávka.');
                }
                $duration = self::int($input['duration_ms'] ?? null);
                if ($duration === null || $duration < self::MIN_VOICE_MS) {
                    throw new InvalidArgumentException('Hlasová zpráva je moc krátká.');
                }
                if ($duration > self::MAX_VOICE_MS) {
                    throw new InvalidArgumentException('Hlasová zpráva může mít nejvýše 5 minut.');
                }

                return ['data' => ['durationMs' => $duration, 'waveform' => self::waveform($input['waveform'] ?? null)], 'text' => ''];
            case 'invite':
                $match = $input['match'] ?? null;
                if (!is_string($match) || preg_match('/^[0-9a-f]{24}$/', strtolower(trim($match))) !== 1) {
                    throw new InvalidArgumentException('Neplatný zápas.');
                }

                return ['data' => ['match' => strtolower(trim($match))], 'text' => ''];
            case 'achievement':
                $achievement = (new AchievementType())->validate(['achievement' => $input['achievement'] ?? null], '')['achievement'];

                return ['data' => ['achievement' => $achievement], 'text' => trim($achievement['title'] . ' ' . ($achievement['detail'] ?? ''))];
            case 'match':
                $raw = $input['match'] ?? null;
                if (is_string($raw)) {
                    $raw = json_decode($raw, true);
                }
                if (!is_array($raw)) {
                    throw new InvalidArgumentException('Chybí údaje zápasu.');
                }
                $match = SocialPayload::match($raw);
                $names = array_map(static fn (array $p): string => (string) $p['name'], $match['players']);

                return ['data' => ['match' => $match], 'text' => trim($match['title'] . ' ' . implode(' ', $names))];
        }

        return ['data' => [], 'text' => ''];
    }

    /**
     * Uloží média nebo založí pozvánku; vrátí údaje do sloupce `attachment`.
     * Při chybě dalšího kroku je třeba zavolat discard().
     *
     * @param array<string, mixed> $data z validate()
     * @param array<string, ?string> $files
     * @return array<string, mixed>
     */
    public function store(string $kind, array $data, array $files, int $from, int $to, string $clientId): array
    {
        // Jméno souboru: hash autora a client_id (bez znaků, které do cesty nepatří) + náhodná část v SocialMediaStorage.
        $name = 'msg-' . substr(hash('sha256', $from . ':' . $clientId), 0, 20);
        switch ($kind) {
            case 'photo':
                $photo = $this->media->photo($from, $name, 0, (string) $files['media']);

                return ['path' => $photo['path'], 'width' => $photo['width'], 'height' => $photo['height']];
            case 'video':
                $path = $this->media->video($from, $name, 0, (string) $files['media']);
                try {
                    $poster = $this->media->poster($from, $name, 0, (string) $files['poster']);
                } catch (\Throwable $e) {
                    $this->media->delete($path);
                    throw $e;
                }

                return ['path' => $path, 'poster' => $poster] + $data;
            case 'voice':
                return ['path' => $this->media->audio($from, $name, (string) $files['media'])] + $data;
            case 'invite':
                return ['match' => $data['match'], 'invite' => $this->invites->invite($from, (string) $data['match'], $to)];
        }

        return $data;
    }

    /**
     * Uklidí uložená média, když se zprávu nepodařilo uložit.
     *
     * @param array<string, mixed>|null $attachment
     */
    public function discard(?array $attachment): void
    {
        if ($attachment === null) {
            return;
        }
        foreach (['path', 'poster'] as $key) {
            if (is_string($attachment[$key] ?? null)) {
                $this->media->delete($attachment[$key]);
            }
        }
    }

    /**
     * Zástupný text pro starší aplikace, push a náhled citace.
     *
     * @param array<string, mixed>|null $attachment
     */
    public static function fallback(string $kind, ?array $attachment): string
    {
        return match ($kind) {
            'photo' => '📷 Fotka',
            'video' => '🎬 Video',
            'voice' => '🎤 Hlasová zpráva',
            'invite' => '🎯 Pozvánka do online zápasu',
            'achievement' => '🏆 ' . (string) ($attachment['achievement']['title'] ?? 'Úspěch'),
            'match' => '🎯 ' . (string) ($attachment['match']['title'] ?? 'Zápas'),
            default => \App\Social\Messages\Cards\MessageCards::fallbackText($kind, $attachment) ?? '',
        };
    }

    /**
     * Text zprávy pro klienty: u přílohy zástupný text, s popiskem na dalším řádku.
     *
     * @param array<string, mixed> $row řádek social_messages
     */
    public static function displayBody(array $row): string
    {
        $kind = (string) ($row['kind'] ?? 'text');
        $body = (string) $row['body'];
        if ($kind === 'text') {
            return $body;
        }
        $fallback = self::fallback($kind, self::decode($row));

        return $body === '' ? $fallback : $fallback . "\n" . $body;
    }

    /** @param array<string, mixed> $row @return array<string, mixed>|null */
    public static function decode(array $row): ?array
    {
        $raw = $row['attachment'] ?? null;
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $data = json_decode($raw, true);

        return is_array($data) ? $data : null;
    }

    /**
     * Id pozvánek v řádcích (pro jeden dotaz na stav).
     *
     * @param list<array<string, mixed>> $rows
     * @return list<int>
     */
    public static function inviteIds(array $rows): array
    {
        $ids = [];
        foreach ($rows as $row) {
            if (($row['kind'] ?? 'text') === 'invite' && $row['deleted_at'] === null) {
                $id = (int) (self::decode($row)['invite'] ?? 0);
                if ($id > 0) {
                    $ids[] = $id;
                }
            }
        }

        return $ids;
    }

    /** @param list<int> $ids @return array<int, array<string, mixed>> */
    public function inviteStates(array $ids): array
    {
        return $ids === [] ? [] : $this->invites->states($ids);
    }

    /** @return array<string, mixed> online zápas, do kterého hráč pozvánkou vstoupil */
    public function accept(int $userId, int $inviteId): array
    {
        return $this->invites->accept($userId, $inviteId);
    }

    public function decline(int $userId, int $inviteId): void
    {
        $this->invites->decline($userId, $inviteId);
    }

    /**
     * Příloha pro klienta. Média mají adresy chráněné přihlášením (vidí je jen účastníci konverzace).
     *
     * @param array<string, mixed> $row řádek social_messages
     * @param array<int, array<string, mixed>> $invites stavy pozvánek
     * @return array<string, mixed>|null
     */
    public static function present(array $row, array $invites): ?array
    {
        $kind = (string) ($row['kind'] ?? 'text');
        $data = self::decode($row);
        if ($kind === 'text' || $data === null) {
            return null;
        }
        $base = '/api/v1/social/messages/item/' . $row['uuid'] . '/media';

        return match ($kind) {
            'photo' => ['type' => 'photo', 'width' => (int) ($data['width'] ?? 0), 'height' => (int) ($data['height'] ?? 0),
                'durationMs' => null, 'url' => $base, 'thumbUrl' => null],
            'video' => ['type' => 'video', 'width' => (int) ($data['width'] ?? 0), 'height' => (int) ($data['height'] ?? 0),
                'durationMs' => isset($data['durationMs']) ? (int) $data['durationMs'] : null, 'url' => $base, 'thumbUrl' => $base . '?thumb=1'],
            'voice' => ['type' => 'voice', 'width' => 0, 'height' => 0,
                'durationMs' => (int) ($data['durationMs'] ?? 0), 'url' => $base, 'thumbUrl' => null,
                'waveform' => array_values(array_map('intval', is_array($data['waveform'] ?? null) ? $data['waveform'] : []))],
            // Zápas, který mezitím zmizel z hlavní DB, je „vypršelá“ pozvánka bez pravidel.
            'invite' => $invites[(int) ($data['invite'] ?? 0)] ?? ['inviteId' => (int) ($data['invite'] ?? 0), 'matchId' => (string) ($data['match'] ?? ''),
                'status' => 'expired', 'kind' => 'classic', 'startingScore' => 501, 'outRule' => 'double', 'legsToWin' => 1, 'setsToWin' => 1, 'format' => 'firstTo'],
            'achievement' => ['achievement' => $data['achievement'] ?? null],
            'match' => ['match' => $data['match'] ?? null],
            default => null,
        };
    }

    /**
     * Soubor média zprávy (s $thumb náhled videa): [absolutní cesta, MIME], nebo null.
     *
     * @param array<string, mixed> $row
     * @return array{0: string, 1: string}|null
     */
    public function file(array $row, bool $thumb): ?array
    {
        $kind = (string) ($row['kind'] ?? 'text');
        $data = self::decode($row);
        if ($data === null || !in_array($kind, ['photo', 'video', 'voice'], true)) {
            return null;
        }
        if ($kind === 'voice') {
            return $thumb ? null : [$this->media->absolute((string) $data['path']), 'audio/mp4'];
        }
        if ($kind === 'video' && !$thumb) {
            $file = $this->media->absolute((string) $data['path']);

            return [$file, $this->media->videoMime($file)];
        }
        $path = $kind === 'video' ? ($data['poster'] ?? null) : ($data['path'] ?? null);

        return is_string($path) ? [$this->media->absolute($path), 'image/jpeg'] : null;
    }

    /**
     * Průběh hlasitosti od klienta: čísla 0–100 oddělená čárkou (nebo pole). Delší se zhustí
     * na WAVEFORM_BARS sloupců (maximum z úseku), nesmysl se zahodí.
     *
     * @return list<int>
     */
    private static function waveform(mixed $raw): array
    {
        $values = is_array($raw) ? $raw : (is_string($raw) && $raw !== '' ? explode(',', $raw) : []);
        $bars = [];
        foreach ($values as $value) {
            if (!is_numeric($value)) {
                return [];
            }
            $bars[] = max(0, min(100, (int) round((float) $value)));
        }
        $count = count($bars);
        if ($count <= self::WAVEFORM_BARS) {
            return $bars;
        }
        $out = [];
        for ($i = 0; $i < self::WAVEFORM_BARS; $i++) {
            $from = intdiv($i * $count, self::WAVEFORM_BARS);
            $to = max($from + 1, intdiv(($i + 1) * $count, self::WAVEFORM_BARS));
            $out[] = max(array_slice($bars, $from, $to - $from));
        }

        return $out;
    }

    private static function int(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        return is_string($value) && ctype_digit($value) ? (int) $value : null;
    }
}
