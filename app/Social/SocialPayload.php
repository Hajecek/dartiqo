<?php

declare(strict_types=1);

namespace App\Social;

use App\Social\Types\SocialPostTypes;
use InvalidArgumentException;

/** Kontrola toho, co aplikace posílá do Dartiqo Social. */
final class SocialPayload
{
    /** Pro koho je příspěvek: všichni, jen kamarádi, jen autor. */
    public const AUDIENCES = ['everyone', 'friends', 'me'];
    /** Kdo smí komentovat. Autor může vždy. */
    public const COMMENT_POLICIES = ['everyone', 'friends', 'off'];
    /// Nejvíc legů v průběhu sdíleného zápasu.
    public const MATCH_LEGS = 60;
    /** Jak dlouho jde v anketě hlasovat (hodiny). */
    public const POLL_HOURS = [1, 6, 24, 72, 168];
    public const POLL_MIN_OPTIONS = 2;
    public const POLL_MAX_OPTIONS = 6;
    public const POLL_OPTION_LENGTH = 80;
    public const QUIZ_MIN_OPTIONS = 2;
    public const QUIZ_MAX_OPTIONS = 4;
    public const QUIZ_EXPLANATION_LENGTH = 280;
    /** Otázka kvízu (body) má nejvýš tolik znaků. */
    public const QUIZ_QUESTION_LENGTH = 300;
    /** Otázka This or That (body). */
    public const THIS_OR_THAT_QUESTION_LENGTH = 300;
    /** Název výzvy (body) má nejvýš tolik znaků. */
    public const CHALLENGE_TITLE_LENGTH = 100;
    public const CHALLENGE_DESCRIPTION_LENGTH = 500;
    /** Délky výzvy ve dnech. */
    public const CHALLENGE_DAYS = [1, 3, 7, 14, 30];
    /** Nejdál dopředu (dny), kdy výzva smí začít. */
    public const CHALLENGE_MAX_START_DAYS = 30;
    /** Disciplíny výzev: [výchozí formát, nejmenší cíl, největší cíl]. */
    public const CHALLENGE_DISCIPLINES = [
        'average' => ['leaderboard', 20, 120],
        'oneEighties' => ['goal', 1, 500],
        'checkout' => ['leaderboard', 2, 170],
        'legDarts' => ['leaderboard', 9, 50],
        'wins' => ['goal', 1, 200],
    ];
    /** Text „Hledám soupeře“ (body) má nejvýš tolik znaků. */
    public const OPPONENT_BODY_LENGTH = 500;
    /** Nejdál dopředu (dny), na kdy jde domluvit hru. */
    public const OPPONENT_MAX_DAYS = 60;
    /** Tolerance k termínu „teď“ (sekundy). */
    public const OPPONENT_PAST_TOLERANCE = 300;
    public const OPPONENT_MODES = ['x01', 'cricket', 'aroundClock', 'countUp'];
    public const OPPONENT_STARTING_SCORES = [301, 501, 701];
    public const OPPONENT_OUT_RULES = ['double', 'straight', 'master'];
    public const REPORT_REASONS = ['spam', 'abuse', 'inappropriate', 'other'];
    public const MAX_BODY = 2000;
    public const MAX_COMMENT = 1000;
    /** Nejvíc fotek, videí a Momentů v jednom příspěvku. */
    public const MAX_MEDIA = 10;
    /** Nejdelší video v příspěvku (ms). */
    public const MAX_VIDEO_MS = 60000;
    /** Nejvíc bajtů fotek, videí a náhledů v jednom příspěvku (dohromady). */
    public const MAX_TOTAL_MEDIA_BYTES = 35 * 1024 * 1024;
    /** Nejvíc bajtů médií, které hráč uloží za posledních 24 hodin. */
    public const DAILY_MEDIA_BYTES = 300 * 1024 * 1024;
    public const TOO_LARGE_MESSAGE = 'Příspěvek je moc velký. Fotky a videa můžou mít dohromady nejvýš 35 MB.';
    public const DAILY_LIMIT_MESSAGE = 'Dnes už jsi nahrál moc videí a fotek. Zkus to zítra.';

    /**
     * Tělo požadavku přesáhlo post_max_size: PHP pak vyprázdní $_POST i $_FILES a příspěvek
     * by skončil matoucí chybou o neznámém druhu. Pozná to podle Content-Length, nebo podle
     * multipartu, ze kterého nezbylo nic.
     */
    public static function bodyTooLarge(string $contentType, int $contentLength, bool $postEmpty, bool $filesEmpty, string $postMaxSize): bool
    {
        $limit = self::iniBytes($postMaxSize);
        if ($limit > 0 && $contentLength > $limit) {
            return true;
        }

        return str_starts_with(strtolower(trim($contentType)), 'multipart/form-data') && $postEmpty && $filesEmpty;
    }

    /** Hodnota z php.ini typu "40M" v bajtech (0 = bez limitu). */
    public static function iniBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || !preg_match('/^(\d+)\s*([kmg]?)$/i', $value, $m)) {
            return 0;
        }

        return (int) $m[1] * match (strtolower($m[2])) {
            'g' => 1024 ** 3,
            'm' => 1024 ** 2,
            'k' => 1024,
            default => 1,
        };
    }

    public static function isUuid(string $value): bool
    {
        return (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $value);
    }

    /**
     * Příspěvek bez fotky a bez údajů Momentu (ty doplní server).
     *
     * @param array<string, mixed> $input
     * audience a comments jsou null, když je aplikace neposlala (pak platí výchozí nastavení hráče).
     *
     * Data, která vrátí validate() druhu (moment_id, match, poll, media …), projdou celá.
     *
     * @return array{kind: string, body: string, moment_id: ?string, match: ?array<string, mixed>, poll: ?array<string, mixed>, media: list<array<string, mixed>>, audience: ?string, comments: ?string, location: ?array{name: string, lat: ?float, lng: ?float}}
     */
    public static function post(array $input): array
    {
        $kind = (string) ($input['kind'] ?? '');
        $type = SocialPostTypes::get($kind);
        $body = self::text($input['body'] ?? '', self::MAX_BODY, 'Text příspěvku');
        // Druh ověří svá data; společná pole zůstávají tady.
        $typed = $type->validate($input, $body) + ['moment_id' => null, 'match' => null, 'poll' => null, 'media' => []];

        return [
            'kind' => $kind, 'body' => $body,
            'audience' => isset($input['audience']) ? self::audience($input['audience']) : null,
            'comments' => isset($input['comments']) ? self::commentPolicy($input['comments']) : null,
            'location' => self::location($input['location'] ?? null),
        ] + $typed;
    }

    /** Nový text upravovaného příspěvku (stejná pravidla jako při vytvoření). */
    public static function body(mixed $value): string
    {
        return self::text($value, self::MAX_BODY, 'Text příspěvku');
    }

    /**
     * Popis médií standardního příspěvku (mediaMeta) ve stejném pořadí, v jakém je hráč seřadil.
     * Soubory fotek a videí jdou zvlášť (media[]) ve stejném pořadí; Moment soubor nemá.
     *
     * Video může mít poster: true; náhled pak přijde v posters[] v pořadí takových videí.
     *
     * @return list<array{type: string, moment_id: ?string, duration_ms: ?int, width: ?int, height: ?int, poster: bool}>
     */
    public static function media(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = $raw === '' ? [] : json_decode($raw, true);
        }
        if ($raw === null) {
            return [];
        }
        if (!is_array($raw) || !array_is_list($raw)) {
            throw new InvalidArgumentException('Neplatný seznam fotek a videí.');
        }
        if (count($raw) > self::MAX_MEDIA) {
            throw new InvalidArgumentException('Příspěvek může mít nejvýš 10 fotek a videí.');
        }
        $items = [];
        foreach ($raw as $item) {
            $type = is_array($item) ? ($item['type'] ?? null) : null;
            if (!in_array($type, ['photo', 'video', 'moment'], true)) {
                throw new InvalidArgumentException('Neznámý druh média.');
            }
            $momentId = null;
            $duration = null;
            if ($type === 'moment') {
                $momentId = strtolower((string) ($item['momentId'] ?? ''));
                if (!self::isUuid($momentId)) {
                    throw new InvalidArgumentException('Chybí Moment ke sdílení.');
                }
            }
            if ($type === 'video') {
                if (!is_numeric($item['durationMs'] ?? null) || (int) $item['durationMs'] <= 0) {
                    throw new InvalidArgumentException('U videa chybí délka.');
                }
                $duration = (int) $item['durationMs'];
                if ($duration > self::MAX_VIDEO_MS) {
                    throw new InvalidArgumentException('Video může mít nejvýš 60 sekund.');
                }
            }
            $items[] = [
                'type' => $type,
                'moment_id' => $momentId,
                'duration_ms' => $duration,
                // Rozměry videa zná jen aplikace; u fotky je přepíše uložený JPEG.
                'width' => $type === 'video' ? self::optionalInt($item['width'] ?? null, 1, 10000) : null,
                'height' => $type === 'video' ? self::optionalInt($item['height'] ?? null, 1, 10000) : null,
                'poster' => $type === 'video' && filter_var($item['poster'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ];
        }

        return $items;
    }

    public const MAX_BIO = 160;

    public static function bio(mixed $value): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', is_string($value) ? $value : '') ?? '');
        if (mb_strlen($text) > self::MAX_BIO) {
            throw new InvalidArgumentException('Bio může mít nejvýš ' . self::MAX_BIO . ' znaků.');
        }

        return $text;
    }

    public const MAX_LOCATION = 120;

    /**
     * Lokalita příspěvku: název a volitelně souřadnice (obě, nebo žádná). JSON objekt nebo řetězec.
     *
     * @return array{name: string, lat: ?float, lng: ?float}|null
     */
    public static function location(mixed $raw): ?array
    {
        if (is_string($raw)) {
            $raw = trim($raw) === '' ? null : json_decode($raw, true);
        }
        if ($raw === null) {
            return null;
        }
        if (!is_array($raw) || array_is_list($raw)) {
            throw new InvalidArgumentException('Neplatná lokalita.');
        }
        $name = is_string($raw['name'] ?? null) ? trim(preg_replace('/\s+/u', ' ', $raw['name']) ?? '') : '';
        if ($name === '' || !mb_check_encoding($name, 'UTF-8')) {
            throw new InvalidArgumentException('Lokalita musí mít název.');
        }
        if (mb_strlen($name) > self::MAX_LOCATION) {
            throw new InvalidArgumentException('Název lokality může mít nejvýše ' . self::MAX_LOCATION . ' znaků.');
        }
        $lat = $raw['lat'] ?? null;
        $lng = $raw['lng'] ?? null;
        if ($lat === null && $lng === null) {
            return ['name' => $name, 'lat' => null, 'lng' => null];
        }
        if (!is_numeric($lat) || !is_numeric($lng) || (float) $lat < -90 || (float) $lat > 90 || (float) $lng < -180 || (float) $lng > 180) {
            throw new InvalidArgumentException('Souřadnice lokality jsou mimo rozsah.');
        }

        return ['name' => $name, 'lat' => round((float) $lat, 6), 'lng' => round((float) $lng, 6)];
    }

    public static function audience(mixed $value): string
    {
        $value = is_string($value) ? $value : '';
        if (!in_array($value, self::AUDIENCES, true)) {
            throw new InvalidArgumentException('Vyber, kdo příspěvek uvidí.');
        }

        return $value;
    }

    public static function commentPolicy(mixed $value): string
    {
        $value = is_string($value) ? $value : '';
        if (!in_array($value, self::COMMENT_POLICIES, true)) {
            throw new InvalidArgumentException('Vyber, kdo může komentovat.');
        }

        return $value;
    }

    /**
     * Pravidla ankety: 2–6 různých odpovědí, délka hlasování z nabídky a přepínače.
     *
     * @param array<string, mixed> $raw
     * @return array{options: list<string>, hours: int, multiple: bool, anonymous: bool, changeable: bool}
     */
    public static function poll(array $raw): array
    {
        $options = array_values(self::optionLabels($raw['options'] ?? null));
        if (count($options) < self::POLL_MIN_OPTIONS) {
            throw new InvalidArgumentException('Anketa potřebuje aspoň 2 odpovědi.');
        }
        if (count($options) > self::POLL_MAX_OPTIONS) {
            throw new InvalidArgumentException('Anketa může mít nejvýše 6 odpovědí.');
        }
        $hours = (int) ($raw['hours'] ?? 24);
        if (!in_array($hours, self::POLL_HOURS, true)) {
            throw new InvalidArgumentException('Neplatná délka hlasování.');
        }

        return [
            'options' => $options,
            'hours' => $hours,
            'multiple' => filter_var($raw['multiple'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'anonymous' => filter_var($raw['anonymous'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'changeable' => filter_var($raw['changeable'] ?? true, FILTER_VALIDATE_BOOLEAN),
        ];
    }

    /**
     * Kvíz: 2–4 odpovědi, právě jedna správná (index do poslaného seznamu), volitelné vysvětlení
     * a délka (null = bez konce).
     *
     * @param array<string, mixed> $raw
     * @return array{options: list<string>, correct: int, explanation: ?string, hours: ?int}
     */
    public static function quiz(array $raw): array
    {
        $labels = self::optionLabels($raw['options'] ?? null);
        if (count($labels) < self::QUIZ_MIN_OPTIONS || count($labels) > self::QUIZ_MAX_OPTIONS) {
            throw new InvalidArgumentException('Kvíz potřebuje 2 až 4 odpovědi.');
        }
        $correct = $raw['correct'] ?? null;
        // Index ukazuje do poslaného seznamu; prázdné odpovědi se vynechají, proto přepočet.
        $position = is_int($correct) || (is_string($correct) && ctype_digit($correct))
            ? array_search((int) $correct, array_keys($labels), true)
            : false;
        if ($position === false) {
            throw new InvalidArgumentException('Označ správnou odpověď.');
        }
        $explanation = self::text($raw['explanation'] ?? '', PHP_INT_MAX, 'Vysvětlení');
        if (mb_strlen($explanation) > self::QUIZ_EXPLANATION_LENGTH) {
            throw new InvalidArgumentException('Vysvětlení je moc dlouhé.');
        }
        $hours = $raw['hours'] ?? null;
        if ($hours !== null) {
            $hours = filter_var($hours, FILTER_VALIDATE_INT);
            if (!in_array($hours, self::POLL_HOURS, true)) {
                throw new InvalidArgumentException('Taková délka hlasování není.');
            }
        }

        return [
            'options' => array_values($labels),
            'correct' => $position,
            'explanation' => $explanation === '' ? null : $explanation,
            'hours' => $hours,
        ];
    }

    /**
     * Výzva {discipline, format?, goal?, startsAt?, days, description?}. U žebříčku se cíl ignoruje.
     * Začátek je teď, nebo zvolený čas nejdál 30 dní dopředu (čas v minulosti se bere jako teď).
     *
     * @param array<string, mixed> $raw
     * @return array{discipline: string, format: string, goal: ?float, starts_at: string, ends_at: string, description: ?string}
     */
    public static function challenge(array $raw): array
    {
        $discipline = $raw['discipline'] ?? null;
        if (!is_string($discipline) || !isset(self::CHALLENGE_DISCIPLINES[$discipline])) {
            throw new InvalidArgumentException('Taková disciplína ve výzvě není.');
        }
        [$defaultFormat, $min, $max] = self::CHALLENGE_DISCIPLINES[$discipline];
        $format = $raw['format'] ?? $defaultFormat;
        if (!in_array($format, ['leaderboard', 'goal'], true)) {
            throw new InvalidArgumentException('Takový formát výzvy není.');
        }
        $goal = null;
        if ($format === 'goal') {
            $value = $raw['goal'] ?? null;
            if ($value === null || $value === '' || is_bool($value)) {
                throw new InvalidArgumentException('Zadej cíl výzvy.');
            }
            if (!is_numeric($value)) {
                throw new InvalidArgumentException('Cíl je mimo povolený rozsah.');
            }
            $goal = round((float) $value, $discipline === 'average' ? 1 : 0);
            if ($goal < $min || $goal > $max) {
                throw new InvalidArgumentException('Cíl je mimo povolený rozsah.');
            }
        }
        $now = time();
        $start = $now;
        $startsAt = $raw['startsAt'] ?? null;
        if ($startsAt !== null && $startsAt !== '') {
            $parsed = is_string($startsAt) ? strtotime($startsAt) : false;
            if ($parsed === false) {
                throw new InvalidArgumentException('Neplatný začátek výzvy.');
            }
            if ($parsed > $now + self::CHALLENGE_MAX_START_DAYS * 86400) {
                throw new InvalidArgumentException('Výzva může začít nejpozději za 30 dní.');
            }
            $start = max($now, $parsed);
        }
        $days = filter_var($raw['days'] ?? null, FILTER_VALIDATE_INT);
        if (!in_array($days, self::CHALLENGE_DAYS, true)) {
            throw new InvalidArgumentException('Taková délka výzvy není.');
        }
        $description = self::text($raw['description'] ?? '', PHP_INT_MAX, 'Popis');
        if (mb_strlen($description) > self::CHALLENGE_DESCRIPTION_LENGTH) {
            throw new InvalidArgumentException('Popis může mít nejvýše 500 znaků.');
        }

        return [
            'discipline' => $discipline,
            'format' => $format,
            'goal' => $goal,
            'starts_at' => gmdate('Y-m-d H:i:s', $start),
            'ends_at' => gmdate('Y-m-d H:i:s', $start + $days * 86400),
            'description' => $description === '' ? null : $description,
        ];
    }

    /**
     * Hledám soupeře {mode, startingScore?, outRule?, legsToWin, setsToWin, format, online, levelMin?, levelMax?, at}.
     * Stav (status, opponentId, lobbyCode, lobbyAt) určuje jen server: od klienta se nebere.
     * Čas `at` bez pásma se čte jako UTC; vrací se UTC 'Y-m-d\TH:i:s\Z'.
     *
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public static function opponent(array $raw): array
    {
        $mode = $raw['mode'] ?? null;
        if (!is_string($mode) || !in_array($mode, self::OPPONENT_MODES, true)) {
            throw new InvalidArgumentException('Takový herní režim není.');
        }
        $online = $raw['online'] ?? false;
        if (!is_bool($online)) {
            $online = filter_var($online, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false;
        }
        if ($online && $mode !== 'x01') {
            throw new InvalidArgumentException('Online jde hrát jen X01.');
        }
        $startingScore = null;
        $outRule = null;
        if ($mode === 'x01') {
            $startingScore = filter_var($raw['startingScore'] ?? 501, FILTER_VALIDATE_INT);
            $outRule = $raw['outRule'] ?? 'double';
            if (!in_array($startingScore, self::OPPONENT_STARTING_SCORES, true) || !in_array($outRule, self::OPPONENT_OUT_RULES, true)) {
                throw new InvalidArgumentException('Takové pravidlo zápasu není.');
            }
        }
        $legs = filter_var($raw['legsToWin'] ?? 1, FILTER_VALIDATE_INT);
        $sets = filter_var($raw['setsToWin'] ?? 1, FILTER_VALIDATE_INT);
        $format = $raw['format'] ?? 'firstTo';
        if ($legs === false || $legs < 1 || $legs > 15 || $sets === false || $sets < 1 || $sets > 11 || !in_array($format, ['firstTo', 'bestOf'], true)) {
            throw new InvalidArgumentException('Takové pravidlo zápasu není.');
        }
        $levels = [];
        foreach (['levelMin', 'levelMax'] as $key) {
            $value = $raw[$key] ?? null;
            if ($value === null || $value === '') {
                $levels[$key] = null;
                continue;
            }
            $int = is_bool($value) ? false : filter_var($value, FILTER_VALIDATE_INT);
            if ($int === false || $int < 0 || $int > 180) {
                throw new InvalidArgumentException('Úroveň je mimo rozsah.');
            }
            $levels[$key] = $int;
        }
        if ($levels['levelMin'] !== null && $levels['levelMax'] !== null && $levels['levelMin'] > $levels['levelMax']) {
            throw new InvalidArgumentException('Úroveň je mimo rozsah.');
        }
        $at = self::opponentTime($raw['at'] ?? null);

        return [
            'mode' => $mode,
            'startingScore' => $startingScore,
            'outRule' => $outRule,
            'legsToWin' => $legs,
            'setsToWin' => $sets,
            'format' => $format,
            'online' => $online,
            'levelMin' => $levels['levelMin'],
            'levelMax' => $levels['levelMax'],
            'at' => gmdate('Y-m-d\TH:i:s\Z', $at),
            'status' => 'open',
            'opponentId' => null,
            'lobbyCode' => null,
            'lobbyAt' => null,
        ];
    }

    /** Termín hry: ISO 8601, bez pásma UTC; od teď (s tolerancí) nejvýš 60 dní dopředu. */
    private static function opponentTime(mixed $value): int
    {
        $pattern = '/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})?$/i';
        if (!is_string($value) || preg_match($pattern, trim($value)) !== 1) {
            throw new InvalidArgumentException('Zadej, kdy chceš hrát.');
        }
        try {
            $time = (new \DateTimeImmutable(trim($value), new \DateTimeZone('UTC')))->getTimestamp();
        } catch (\Exception) {
            throw new InvalidArgumentException('Zadej, kdy chceš hrát.');
        }
        $now = time();
        if ($time < $now - self::OPPONENT_PAST_TOLERANCE) {
            throw new InvalidArgumentException('Zadej, kdy chceš hrát.');
        }
        if ($time > $now + self::OPPONENT_MAX_DAYS * 86400) {
            throw new InvalidArgumentException('Termín může být nejvýš za 60 dní.');
        }

        return $time;
    }

    /**
     * This or That: přesně dvě možnosti {label}, volitelná délka (null = bez konce) a fotky
     * z mediaMeta [{type: 'photo', option: 0|1}], nejvýš jedna na možnost. Soubory media[] jdou v pořadí mediaMeta.
     *
     * @param array<string, mixed> $raw
     * @return array{options: list<string>, hours: ?int, photos: list<int>} photos = index možnosti pro každý soubor
     */
    public static function thisOrThat(array $raw, mixed $mediaMeta): array
    {
        $options = $raw['options'] ?? null;
        $labels = is_array($options) && count($options) === 2
            ? self::optionLabels(array_map(static fn (mixed $o): mixed => is_array($o) ? ($o['label'] ?? '') : $o, $options), 'Dvě možnosti jsou stejné.')
            : [];
        if (count($labels) !== 2) {
            throw new InvalidArgumentException('This or That má přesně dvě možnosti.');
        }
        $hours = $raw['hours'] ?? null;
        if ($hours !== null) {
            $hours = filter_var($hours, FILTER_VALIDATE_INT);
            if (!in_array($hours, self::POLL_HOURS, true)) {
                throw new InvalidArgumentException('Taková délka hlasování není.');
            }
        }
        if (is_string($mediaMeta)) {
            $mediaMeta = $mediaMeta === '' ? [] : json_decode($mediaMeta, true);
        }
        if ($mediaMeta !== null && (!is_array($mediaMeta) || !array_is_list($mediaMeta))) {
            throw new InvalidArgumentException('Neplatný seznam fotek.');
        }
        $photos = [];
        foreach ($mediaMeta ?? [] as $item) {
            if (!is_array($item) || ($item['type'] ?? null) !== 'photo') {
                throw new InvalidArgumentException('Do This or That patří jen fotky.');
            }
            $option = $item['option'] ?? null;
            if (!in_array($option, [0, 1, '0', '1'], true)) {
                throw new InvalidArgumentException('Fotka nepatří k žádné možnosti.');
            }
            if (in_array((int) $option, $photos, true)) {
                throw new InvalidArgumentException('Každá možnost potřebuje fotku jen jednu.');
            }
            $photos[] = (int) $option;
        }

        return ['options' => array_values($labels), 'hours' => $hours, 'photos' => $photos];
    }

    /**
     * Neprázdné odpovědi na jeden řádek, bez duplicit (bez ohledu na velikost písmen).
     * Klíče jsou indexy v poslaném seznamu.
     *
     * @return array<int, string>
     */
    private static function optionLabels(mixed $raw, string $duplicate = 'Dvě odpovědi jsou stejné.'): array
    {
        $options = [];
        $seen = [];
        foreach (is_array($raw) ? array_values($raw) : [] as $index => $value) {
            $label = self::text($value, self::POLL_OPTION_LENGTH, 'Odpověď');
            if ($label === '') {
                continue;
            }
            $key = mb_strtolower($label);
            if (isset($seen[$key])) {
                throw new InvalidArgumentException($duplicate);
            }
            $seen[$key] = true;
            // Odpověď je vždy na jeden řádek.
            $options[$index] = (string) preg_replace('/\s+/u', ' ', $label);
        }

        return $options;
    }

    public static function comment(mixed $body): string
    {
        $text = self::text($body, self::MAX_COMMENT, 'Komentář');
        if ($text === '') {
            throw new InvalidArgumentException('Komentář je prázdný.');
        }

        return $text;
    }

    /** @return array{reason: string, note: string} */
    public static function report(array $input): array
    {
        $reason = (string) ($input['reason'] ?? '');
        if (!in_array($reason, self::REPORT_REASONS, true)) {
            throw new InvalidArgumentException('Vyber důvod nahlášení.');
        }

        return ['reason' => $reason, 'note' => self::text($input['note'] ?? '', 500, 'Poznámka')];
    }

    /**
     * Karta dohraného zápasu. Ukládá se jen to, co karta zobrazuje.
     *
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public static function match(array $raw): array
    {
        $title = self::text($raw['title'] ?? '', 160, 'Název zápasu');
        if ($title === '') {
            throw new InvalidArgumentException('Zápas nemá název.');
        }
        $players = $raw['players'] ?? null;
        if (!is_array($players) || count($players) < 1 || count($players) > 8) {
            throw new InvalidArgumentException('Zápas musí mít 1 až 8 hráčů.');
        }
        $clean = [];
        foreach (array_values($players) as $player) {
            if (!is_array($player)) {
                throw new InvalidArgumentException('Neplatný hráč zápasu.');
            }
            $name = self::text($player['name'] ?? '', 80, 'Jméno hráče');
            if ($name === '') {
                throw new InvalidArgumentException('Hráč zápasu nemá jméno.');
            }
            $clean[] = array_filter([
                'name' => $name,
                'score' => self::int($player['score'] ?? 0, 0, 999),
                'average' => self::number($player['average'] ?? null, 0, 180),
                'winner' => (bool) ($player['winner'] ?? false),
                // Statistiky hráče jsou volitelné (starší aplikace je neposílá).
                'first9' => self::number($player['first9'] ?? null, 0, 180),
                'checkoutHits' => self::optionalInt($player['checkoutHits'] ?? null, 0, 9999),
                'checkoutDarts' => self::optionalInt($player['checkoutDarts'] ?? null, 0, 9999),
                'best' => self::optionalInt($player['best'] ?? null, 0, 180),
                'highestCheckout' => self::optionalInt($player['highestCheckout'] ?? null, 0, 170),
                'oneEighties' => self::optionalInt($player['oneEighties'] ?? null, 0, 999),
                'ton40' => self::optionalInt($player['ton40'] ?? null, 0, 999),
                'ton' => self::optionalInt($player['ton'] ?? null, 0, 999),
                'darts' => self::optionalInt($player['darts'] ?? null, 0, 99999),
                'bestLeg' => self::optionalInt($player['bestLeg'] ?? null, 0, 9999),
            ], static fn ($value) => $value !== null);
        }
        $legs = null;
        if (is_array($raw['legs'] ?? null)) {
            $legs = [];
            foreach (array_slice(array_values($raw['legs']), 0, self::MATCH_LEGS) as $leg) {
                if (!is_array($leg)) {
                    continue;
                }
                $winner = self::optionalInt($leg['winner'] ?? null, 0, count($clean) - 1);
                $averages = [];
                foreach (array_slice(array_values(is_array($leg['averages'] ?? null) ? $leg['averages'] : []), 0, count($clean)) as $average) {
                    $averages[] = self::number($average, 0, 180);
                }
                $legs[] = [
                    'winner' => $winner,
                    'darts' => self::optionalInt($leg['darts'] ?? null, 0, 9999),
                    'averages' => $averages,
                ];
            }
        }
        $playedAt = (string) ($raw['playedAt'] ?? '');
        $time = strtotime($playedAt);

        return [
            'id' => self::isUuid(strtolower((string) ($raw['id'] ?? ''))) ? strtolower((string) $raw['id']) : null,
            'title' => $title,
            'mode' => self::text($raw['mode'] ?? '', 60, 'Režim'),
            'playedAt' => $time === false ? null : gmdate('Y-m-d\TH:i:s\Z', $time),
            'scoreLabel' => self::text($raw['scoreLabel'] ?? '', 40, 'Skóre'),
            'players' => $clean,
            'highestCheckout' => self::int($raw['highestCheckout'] ?? 0, 0, 170) ?: null,
            'oneEighties' => self::int($raw['oneEighties'] ?? 0, 0, 999),
            'detail' => self::text($raw['detail'] ?? '', 40, 'Pravidla') ?: null,
            'duration' => self::optionalInt($raw['duration'] ?? null, 0, 86400),
            'legs' => $legs,
        ];
    }

    private static function text(mixed $value, int $max, string $label): string
    {
        if (!is_scalar($value)) {
            throw new InvalidArgumentException("{$label} musí být text.");
        }
        $text = trim(preg_replace('/\R{3,}/u', "\n\n", str_replace("\r\n", "\n", (string) $value)) ?? '');
        if (!mb_check_encoding($text, 'UTF-8')) {
            throw new InvalidArgumentException("{$label} není platný text.");
        }
        if (mb_strlen($text) > $max) {
            throw new InvalidArgumentException("{$label} může mít nejvýše {$max} znaků.");
        }

        return $text;
    }

    private static function int(mixed $value, int $min, int $max): int
    {
        return is_numeric($value) ? max($min, min($max, (int) $value)) : $min;
    }

    private static function optionalInt(mixed $value, int $min, int $max): ?int
    {
        return is_numeric($value) ? max($min, min($max, (int) $value)) : null;
    }

    private static function number(mixed $value, float $min, float $max): ?float
    {
        return is_numeric($value) ? round(max($min, min($max, (float) $value)), 2) : null;
    }
}
