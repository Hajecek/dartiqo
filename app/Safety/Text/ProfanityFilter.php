<?php

declare(strict_types=1);

namespace App\Safety\Text;

use App\Safety\Severity;

/**
 * Smart Profanity Filter: porovnává normalizované tokeny se slovníkem po celých slovech
 * (word), po kmenech (prefix) nebo po frázích (phrase). Žádné hledání podřetězců uvnitř slov.
 *
 * Výjimky (whitelist s kategorií exception) ruší nález na stejném tokenu, šipkové výrazy
 * (darts_context) slouží jen k rozpoznání sportovního kontextu a vulgaritu nikdy nepřebijí.
 * Nález získaný obcházením (leet, rozdělená písmena, cizí abecedy, neviditelné znaky)
 * posune akci flag → review a závažnost o stupeň výš.
 */
final class ProfanityFilter
{
    /** @var list<array{term: string, tokens: list<string>, mode: string, severity: string, action: string, category: string, language: string}> */
    private array $blacklist = [];
    /** @var list<array{tokens: list<string>, mode: string}> */
    private array $exceptions = [];
    /** @var list<array{tokens: list<string>, mode: string, term: string}> */
    private array $darts = [];

    /**
     * @param list<array<string, mixed>> $keywords řádky moderation_keywords (jen aktivní)
     * @param list<string>|null $languages povolené jazyky blacklistu (null = všechny)
     */
    public function __construct(array $keywords, ?array $languages = null)
    {
        foreach ($keywords as $row) {
            $tokens = array_map(TextNormalizer::collapse(...), explode(' ', TextNormalizer::term((string) $row['term'])));
            $tokens = array_values(array_filter($tokens, static fn (string $t): bool => $t !== ''));
            if ($tokens === []) {
                continue;
            }
            $language = (string) ($row['language'] ?? 'any');
            $mode = count($tokens) > 1 ? 'phrase' : (string) ($row['match_mode'] ?? 'word');
            if (($row['list'] ?? '') === 'blacklist') {
                if ($languages !== null && $language !== 'any' && !in_array($language, $languages, true)) {
                    continue;
                }
                $this->blacklist[] = [
                    'term' => (string) $row['term'],
                    'tokens' => $tokens,
                    'mode' => $mode,
                    'severity' => (string) ($row['severity'] ?? 'MEDIUM'),
                    'action' => (string) ($row['action'] ?? 'reject'),
                    'category' => (string) ($row['category'] ?? 'profanity'),
                    'language' => $language,
                ];
            } elseif (($row['category'] ?? '') === 'darts_context') {
                $this->darts[] = ['tokens' => $tokens, 'mode' => $mode, 'term' => (string) $row['term']];
            } else {
                $this->exceptions[] = ['tokens' => $tokens, 'mode' => $mode];
            }
        }
    }

    /**
     * @return array{
     *   matches: list<array{term: string, category: string, severity: string, action: string, language: string, evasion: bool}>,
     *   severity: string,
     *   action: string,
     *   evasion: array<string, bool>,
     *   darts_context: list<string>
     * }
     */
    public function check(string $text): array
    {
        $analysis = TextNormalizer::analyze($text);
        $evasionUsed = in_array(true, $analysis['evasion'], true);
        $matches = [];
        foreach ($analysis['variants'] as $index => $variant) {
            $tokens = array_map(TextNormalizer::collapse(...), $variant);
            // Varianta 0 je text bez úprav; ostatní vznikly obcházením (leet, spojení písmen).
            $viaEvasion = $index > 0 || $analysis['evasion']['confusables'] || $analysis['evasion']['invisible'] || $analysis['evasion']['mixed_scripts'];
            foreach ($this->blacklist as $entry) {
                if (isset($matches[$entry['term']]) && !$matches[$entry['term']]['evasion']) {
                    continue;
                }
                if ($this->matchesEntry($tokens, $entry)) {
                    $matches[$entry['term']] = [
                        'term' => $entry['term'],
                        'category' => $entry['category'],
                        'severity' => $viaEvasion ? Severity::raise($entry['severity']) : $entry['severity'],
                        'action' => $viaEvasion && $entry['action'] === 'flag' ? 'review' : $entry['action'],
                        'language' => $entry['language'],
                        'evasion' => $viaEvasion,
                    ];
                }
            }
        }

        $severity = Severity::SAFE;
        $action = 'pass';
        $rank = ['pass' => 0, 'flag' => 1, 'review' => 2, 'reject' => 3];
        foreach ($matches as $m) {
            $severity = Severity::max($severity, $m['severity']);
            if ($rank[$m['action']] > $rank[$action]) {
                $action = $m['action'];
            }
        }

        return [
            'matches' => array_values($matches),
            'severity' => $severity,
            'action' => $action,
            'evasion' => $evasionUsed ? array_keys(array_filter($analysis['evasion'])) : [],
            'darts_context' => $this->dartsTerms(array_map(TextNormalizer::collapse(...), $analysis['tokens'])),
        ];
    }

    /**
     * Šipkové výrazy v textu (pro zmírnění kategorií violence a harassment u OpenAI).
     *
     * @param list<string> $tokens
     * @return list<string>
     */
    private function dartsTerms(array $tokens): array
    {
        $found = [];
        foreach ($this->darts as $entry) {
            foreach ($tokens as $i => $token) {
                if ($this->entryAt($tokens, $i, $entry)) {
                    $found[] = $entry['term'];
                    break;
                }
            }
        }

        return $found;
    }

    /**
     * @param list<string> $tokens
     * @param array{tokens: list<string>, mode: string} $entry
     */
    private function matchesEntry(array $tokens, array $entry): bool
    {
        foreach ($tokens as $i => $token) {
            if ($this->entryAt($tokens, $i, $entry) && !$this->excepted($tokens, $i, count($entry['tokens']))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<string> $tokens
     * @param array{tokens: list<string>, mode: string} $entry
     */
    private function entryAt(array $tokens, int $i, array $entry): bool
    {
        $terms = $entry['tokens'];
        if ($entry['mode'] === 'phrase') {
            foreach ($terms as $offset => $term) {
                if (($tokens[$i + $offset] ?? null) !== $term) {
                    return false;
                }
            }

            return true;
        }
        $token = $tokens[$i];

        return $entry['mode'] === 'prefix' ? str_starts_with($token, $terms[0]) : $token === $terms[0];
    }

    /** Token (nebo začátek fráze) patří mezi výjimky. @param list<string> $tokens */
    private function excepted(array $tokens, int $i, int $length): bool
    {
        if ($length > 1) {
            return false;
        }
        foreach ($this->exceptions as $exception) {
            if (count($exception['tokens']) === 1 && $this->entryAt($tokens, $i, $exception)) {
                return true;
            }
        }

        return false;
    }
}
