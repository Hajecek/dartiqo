<?php

declare(strict_types=1);

namespace App\Safety;

/**
 * Všechno, co se u jedné verze obsahu kontroluje: texty, obrázky a videa (absolutní cesty).
 * Otisk (hash) určuje verzi: stejný obsah = stejný job (idempotence), úprava = nový job.
 */
final class ContentSnapshot
{
    /**
     * @param list<array{field: string, text: string}> $texts
     * @param list<array{field: string, path: string}> $images
     * @param list<array{field: string, path: string}> $videos
     * @param array<string, mixed> $context druh příspěvku, publikum …
     */
    public function __construct(
        public readonly string $type,
        public readonly string $id,
        public readonly int $authorId,
        public readonly array $texts = [],
        public readonly array $images = [],
        public readonly array $videos = [],
        public readonly array $context = [],
    ) {
    }

    public function hash(): string
    {
        $parts = [$this->type, $this->id];
        foreach ($this->texts as $t) {
            $parts[] = 't:' . $t['field'] . ':' . $t['text'];
        }
        foreach ([...$this->images, ...$this->videos] as $m) {
            $parts[] = 'm:' . $m['field'] . ':' . (is_file($m['path']) ? (string) sha1_file($m['path']) : 'missing:' . $m['path']);
        }

        return hash('sha256', implode("\x1F", $parts));
    }

    /** Všechny texty v jednom (pro klasifikaci jedním požadavkem). */
    public function combinedText(): string
    {
        return trim(implode("\n", array_map(static fn (array $t): string => $t['text'], array_filter($this->texts, static fn (array $t): bool => trim($t['text']) !== ''))));
    }

    public function isEmpty(): bool
    {
        return $this->combinedText() === '' && $this->images === [] && $this->videos === [];
    }
}
