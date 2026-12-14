<?php

declare(strict_types=1);

namespace Tests\Safety;

use App\Safety\Providers\ModerationProvider;
use App\Safety\Providers\ProviderUnavailable;

/**
 * Náhrada OpenAI Moderation API pro testy: stejný tvar odpovědi, žádná síť.
 * Skóre se určí podle syntetických značek v textu ([[sexual:0.9]]) nebo podle
 * nastaveného výsledku pro obrázky. Výpadek a rate limit se dají zapnout.
 */
final class FakeModeration implements ModerationProvider
{
    public const CATEGORIES = [
        'sexual', 'sexual/minors', 'harassment', 'harassment/threatening', 'hate', 'hate/threatening',
        'illicit', 'illicit/violent', 'self-harm', 'self-harm/intent', 'self-harm/instructions', 'violence', 'violence/graphic',
    ];

    public int $calls = 0;
    public bool $down = false;
    public bool $rateLimited = false;
    /** @var array<string, float> skóre pro každý obrázek */
    public array $imageScores = [];

    public function __construct(private readonly bool $configured = true)
    {
    }

    public function configured(): bool
    {
        return $this->configured;
    }

    public function model(): string
    {
        return 'fake-moderation';
    }

    public function classify(string|array $input): array
    {
        $this->calls++;
        if ($this->rateLimited) {
            throw new ProviderUnavailable('fake rate limit', true, 30);
        }
        if ($this->down) {
            throw new ProviderUnavailable('fake outage');
        }
        $scores = array_fill_keys(self::CATEGORIES, 0.0001);
        if (is_array($input)) {
            $scores = array_merge($scores, $this->imageScores);
            $applied = array_fill_keys(self::CATEGORIES, []);
            foreach (['sexual', 'violence', 'violence/graphic', 'self-harm', 'self-harm/intent', 'self-harm/instructions'] as $cat) {
                $applied[$cat] = ['image'];
            }
        } else {
            preg_match_all('/\[\[([a-z\/-]+):([0-9.]+)\]\]/', $input, $m, PREG_SET_ORDER);
            foreach ($m as $hit) {
                $scores[$hit[1]] = (float) $hit[2];
            }
            $applied = array_fill_keys(self::CATEGORIES, ['text']);
        }

        return ['scores' => $scores, 'flagged' => max($scores) > 0.5, 'applied' => $applied, 'cached' => false];
    }
}
