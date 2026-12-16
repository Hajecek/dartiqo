<?php

declare(strict_types=1);

namespace App\Social\Stories;

use App\Social\SocialPayload;
use App\Social\SocialPeople;
use App\Social\SocialText;
use App\Social\Types\CreateContext;
use App\Social\Types\SocialPostTypes;
use DateTimeImmutable;
use InvalidArgumentException;
use JsonException;
use Throwable;
use TypeError;
use ValueError;

/** Vrstvy Story (text a nálepky na plátně 1080 × 1920): ověření od klienta a podoba pro čtenáře. */
final class StoryLayers
{
    public const FONTS = ['classic', 'bold', 'mono', 'serif', 'rounded'];
    public const GRADIENTS = ['dusk', 'ember', 'ocean', 'forest', 'violet', 'steel', 'sunrise', 'night'];
    public const DESIGN_STYLES = ['liquid', 'rings', 'edges', 'corners', 'ribbon', 'arcs', 'glow', 'signal', 'sweep', 'tide'];
    public const DESIGN_PALETTES = ['coral-prism', 'neon-contour', 'lime-ripple', 'coral-night', 'lavender-haze', 'olive-glow', 'ice-spectrum', 'rose-heat', 'iridescent-swirl', 'signal-arcs', 'album-crate', 'party-glow', 'signal-green', 'coral-sweep', 'ember-tide', 'mint-silk', 'neon-poster'];
    public const DESIGN_MOTIONS = ['still', 'flow'];
    public const DARTIQO = ['match', 'achievement', 'record', 'playWithMe', 'tournament'];
    public const MAX_LAYERS = 30;
    public const MAX_DARTIQO = 10;
    public const MAX_TEXT = 500;

    private const VARIANTS = ['light', 'dark', 'translucent'];
    private const TYPES = ['text', 'mention', 'hashtag', 'location', 'time', 'emoji', 'match', 'achievement', 'record', 'playWithMe', 'tournament'];

    /** Starý klíč přechodu, návrh styl.paleta.pohyb, nebo v2 styl.pohyb.36hex.21číslic. */
    public static function isBackground(string $key): bool
    {
        if (in_array($key, self::GRADIENTS, true)) {
            return true;
        }
        if (strlen($key) > 72) {
            return false;
        }
        $parts = explode('.', $key);
        if (count($parts) === 4) {
            if (!in_array($parts[0], self::DESIGN_STYLES, true) || !in_array($parts[1], self::DESIGN_MOTIONS, true)
                || preg_match('/^[0-9a-f]{36}\z/', $parts[2]) !== 1 || preg_match('/^[0-9]{21}\z/', $parts[3]) !== 1) {
                return false;
            }
            foreach (str_split($parts[3], 3) as $triplet) {
                if ((int) $triplet > 100) {
                    return false;
                }
            }
            return true;
        }
        return count($parts) === 3
            && in_array($parts[0], self::DESIGN_STYLES, true)
            && in_array($parts[1], self::DESIGN_PALETTES, true)
            && in_array($parts[2], self::DESIGN_MOTIONS, true);
    }

    /**
     * @return list<array<string, mixed>> normalizované vrstvy
     * @throws InvalidArgumentException
     */
    public static function validate(mixed $raw, int $authorId, SocialPeople $people, CreateContext $ctx): array
    {
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }
        if (!is_array($raw) || !array_is_list($raw)) {
            throw self::invalid();
        }
        if (count($raw) > self::MAX_LAYERS) {
            throw new InvalidArgumentException('Story může mít nejvýš ' . self::MAX_LAYERS . ' prvků.');
        }
        $out = [];
        $ids = [];
        $dartiqo = 0;
        foreach ($raw as $layer) {
            if (!is_array($layer)) {
                throw self::invalid();
            }
            $type = $layer['type'] ?? null;
            $id = $layer['id'] ?? null;
            if (!is_string($type) || !in_array($type, self::TYPES, true)
                || !is_string($id) || !SocialPayload::isUuid($id) || isset($ids[$id])
                || ($layer['v'] ?? null) !== 1
                || !is_array($layer['data'] ?? null) || !is_array($layer['style'] ?? null)) {
                throw self::invalid();
            }
            $ids[$id] = true;
            if (in_array($type, self::DARTIQO, true) && ++$dartiqo > self::MAX_DARTIQO) {
                throw new InvalidArgumentException('Story může mít nejvýš ' . self::MAX_DARTIQO . ' nálepek Dartiqo.');
            }
            try {
                [$data, $style] = self::content($type, $layer['data'], $layer['style'], $authorId, $people, $ctx);
            } catch (InvalidArgumentException $e) {
                throw $e;
            } catch (TypeError | ValueError | JsonException) {
                // Jen to, co může způsobit špatná data od klienta; chyby DB a infrastruktury projdou dál.
                throw self::invalid();
            }
            $out[] = [
                'id' => $id,
                'type' => $type,
                'v' => 1,
                'x' => self::number($layer['x'] ?? null, 0, 1),
                'y' => self::number($layer['y'] ?? null, 0, 1),
                'scale' => self::number($layer['scale'] ?? null, 0.3, 4),
                'rotation' => self::number($layer['rotation'] ?? null, -2 * M_PI, 2 * M_PI),
                'z' => self::int($layer['z'] ?? null, 0, 99),
                'data' => $data,
                'style' => $style,
            ];
        }

        return $out;
    }

    /**
     * Vrstvy pro čtenáře: zmínka dostane aktuální username a publicId, nedostupného hráče vynecháme; userId se nevrací.
     *
     * @param list<array<string, mixed>> $layers
     * @param array<int, array<string, mixed>> $authorsById
     * @return list<array<string, mixed>>
     */
    public static function present(array $layers, array $authorsById): array
    {
        $out = [];
        foreach ($layers as $layer) {
            if (($layer['type'] ?? null) === 'mention') {
                $author = $authorsById[(int) ($layer['data']['userId'] ?? 0)] ?? null;
                if (!is_array($author) || !isset($author['username'])) {
                    continue;
                }
                $layer['data'] = ['username' => $author['username'], 'publicId' => $author['publicId'] ?? null];
            }
            // Prázdné pole by se v JSON vypsalo jako [], klient čeká objekt {}.
            foreach (['data', 'style'] as $key) {
                if (($layer[$key] ?? []) === []) {
                    $layer[$key] = new \stdClass();
                }
            }
            $out[] = $layer;
        }

        return $out;
    }

    /** @return array{0: array<string, mixed>, 1: array<string, mixed>} */
    private static function content(string $type, array $data, array $style, int $authorId, SocialPeople $people, CreateContext $ctx): array
    {
        switch ($type) {
            case 'text':
                $text = is_string($data['text'] ?? null) ? trim($data['text']) : '';
                $color = $style['color'] ?? null;
                if ($text === '' || mb_strlen($text) > self::MAX_TEXT || !mb_check_encoding($text, 'UTF-8')
                    || !is_string($color) || preg_match('/^#[0-9A-Fa-f]{6}$/', $color) !== 1) {
                    throw self::invalid();
                }

                return [['text' => $text], [
                    'font' => self::enum($style['font'] ?? null, self::FONTS),
                    'color' => strtoupper($color),
                    'background' => self::enum($style['background'] ?? null, ['none', 'solid', 'translucent']),
                    'align' => self::enum($style['align'] ?? null, ['left', 'center', 'right']),
                    'size' => self::number($style['size'] ?? null, 16, 200),
                    'width' => self::number($style['width'] ?? null, 200, 1000),
                ]];
            case 'mention':
                $publicId = $data['publicId'] ?? null;
                $user = is_string($publicId) ? $people->userByPublicId($publicId) : null;
                if ($user === null || ($user['status'] ?? null) !== 'active' || (int) $user['id'] === $authorId) {
                    throw self::invalid();
                }

                return [['userId' => (int) $user['id']], self::variant($style)];
            case 'hashtag':
                $tag = $data['tag'] ?? null;
                if (!is_string($tag) || SocialText::tags('#' . $tag) !== [mb_strtolower($tag)]) {
                    throw self::invalid();
                }

                return [['tag' => mb_strtolower($tag)], self::variant($style)];
            case 'location':
                $location = SocialPayload::location($data);
                if ($location === null) {
                    throw self::invalid();
                }

                return [$location, self::variant($style)];
            case 'time':
                $at = $data['at'] ?? null;
                if (!is_string($at) || strlen($at) > 40 || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})?$/', $at) !== 1) {
                    throw self::invalid();
                }
                try {
                    new DateTimeImmutable($at);
                } catch (Throwable) {
                    throw self::invalid();
                }

                return [['at' => $at], self::variant($style)];
            case 'emoji':
                $emoji = $data['emoji'] ?? null;
                if (!is_string($emoji) || strlen($emoji) > 64 || !self::singleGrapheme($emoji)) {
                    throw self::invalid();
                }

                return [['emoji' => $emoji], []];
            case 'match':
                return [SocialPayload::match($data), self::variant($style)];
            case 'tournament':
                // Turnaj z Tournament Hub: údaje doplní server podle id.
                try {
                    return [\App\Tournaments\Community\TournamentShare::snapshot($data['id'] ?? null), self::variant($style)];
                } catch (\InvalidArgumentException) {
                    throw self::invalid();
                }
            case 'achievement':
            case 'record':
                // Stejná pravidla jako u příspěvku; kariérní úspěch doplní server.
                if ($type === 'record') {
                    $data['source'] = 'record';
                } elseif (!in_array($data['source'] ?? null, ['training', 'career'], true)) {
                    throw self::invalid();
                }
                $achievement = SocialPostTypes::get('achievement');
                $validated = $achievement->validate(['achievement' => $data], '');
                $row = [];
                $achievement->fill($row, $validated, $ctx);
                $payload = json_decode((string) ($row['payload'] ?? ''), true);
                if (!is_array($payload) || !is_array($payload['achievement'] ?? null)) {
                    throw self::invalid();
                }

                return [$payload['achievement'], self::variant($style)];
            default: // playWithMe
                return [[], self::variant($style)];
        }
    }

    /**
     * Právě jeden grafém. PCRE \X ve starších verzích spojí i dva emoji za sebou (🎯🎯),
     * proto skládáme sami: základ + modifikátory, ZWJ sekvence, vlajka = dva regionální indikátory.
     */
    private static function singleGrapheme(string $text): bool
    {
        if (!mb_check_encoding($text, 'UTF-8') || preg_match('/^\X+$/u', $text) !== 1) {
            return false;
        }
        $points = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
        if ($points === false || $points === []) {
            return false;
        }
        $codes = array_map('mb_ord', $points);
        $isRegional = static fn (int $c): bool => $c >= 0x1F1E6 && $c <= 0x1F1FF;
        $i = 1;
        if ($isRegional($codes[0]) && isset($codes[1]) && $isRegional($codes[1])) {
            $i = 2;
        }
        for ($n = count($codes); $i < $n; $i++) {
            $c = $codes[$i];
            if ($c === 0x200D) { // ZWJ spojí s dalším znakem
                if (++$i >= $n) {
                    return false;
                }
                continue;
            }
            $extend = $c === 0xFE0F || $c === 0xFE0E || $c === 0x20E3
                || ($c >= 0x1F3FB && $c <= 0x1F3FF) || ($c >= 0xE0020 && $c <= 0xE007F)
                || preg_match('/^\p{M}$/u', $points[$i]) === 1;
            if (!$extend) {
                return false;
            }
        }

        return true;
    }

    /** @return array{variant: string} */
    private static function variant(array $style): array
    {
        return ['variant' => self::enum($style['variant'] ?? null, self::VARIANTS)];
    }

    /** @param list<string> $allowed */
    private static function enum(mixed $value, array $allowed): string
    {
        if (!is_string($value) || !in_array($value, $allowed, true)) {
            throw self::invalid();
        }

        return $value;
    }

    private static function number(mixed $value, float|int $min, float|int $max): float|int
    {
        if ((!is_int($value) && !is_float($value)) || !is_finite((float) $value) || $value < $min || $value > $max) {
            throw self::invalid();
        }

        return $value;
    }

    private static function int(mixed $value, int $min, int $max): int
    {
        if (is_float($value) && $value === floor($value)) {
            $value = (int) $value;
        }
        if (!is_int($value) || $value < $min || $value > $max) {
            throw self::invalid();
        }

        return $value;
    }

    private static function invalid(): InvalidArgumentException
    {
        return new InvalidArgumentException('Neplatná Story.');
    }
}
