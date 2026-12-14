<?php

declare(strict_types=1);

namespace App\Safety\Decision;

use App\Safety\ModerationState;
use App\Safety\SafetySettings;
use App\Safety\Severity;

/**
 * Moderation Decision Engine: z výsledků jednotlivých kroků (filtr, OpenAI, OCR, spam, video)
 * určí stav, závažnost a srozumitelný důvod.
 *
 *  - reject v kterémkoli kroku → REJECTED (CRITICAL navíc spustí kritický postup),
 *  - review nebo krok, který nešel dokončit → UNDER_REVIEW (ruční kontrola),
 *  - jinak APPROVED.
 *
 * Skóre OpenAI se berou jako signál, ne jako pravděpodobnost porušení: každá kategorie má vlastní
 * práh pro ruční kontrolu a pro zamítnutí, které admin ladí v Trust & Safety Center.
 */
final class DecisionEngine
{
    /** Kategorie → důvod, který uvidí uživatel (bez skóre a prahů). */
    public const REASONS = [
        'profanity' => 'offensive_language',
        'harassment' => 'harassment',
        'harassment/threatening' => 'harassment',
        'hate' => 'hate_speech',
        'hate/threatening' => 'hate_speech',
        'sexual' => 'sexual_content',
        'sexual/minors' => 'sexual_content',
        'violence' => 'violence',
        'violence/graphic' => 'violence',
        'self-harm' => 'self_harm',
        'self-harm/intent' => 'self_harm',
        'self-harm/instructions' => 'self_harm',
        'illicit' => 'illicit',
        'illicit/violent' => 'illicit',
        'spam' => 'spam',
        'scam' => 'scam',
        'links' => 'suspicious_link',
        'unverified' => 'manual_check',
    ];

    /** Kategorie, které šipkový kontext smí zmírnit (nikdy výhrůžky, sex, nenávist). */
    private const DARTS_SOFTENABLE = ['violence', 'harassment'];

    public function __construct(private readonly SafetySettings $settings)
    {
    }

    /**
     * Skóre OpenAI → výsledek kroku podle pravidel kategorií.
     *
     * @param array{scores: array<string, float>, applied?: array<string, list<string>>} $result
     * @param 'text'|'image' $inputType
     * @param list<string> $dartsTerms nalezené šipkové výrazy (jen u textu)
     * @return array{stage: string, outcome: string, severity: string, category: ?string, detail: array<string, mixed>}
     */
    public function scoreStage(string $stage, array $result, string $inputType, array $dartsTerms = []): array
    {
        $outcome = 'pass';
        $severity = Severity::SAFE;
        $category = null;
        $hits = [];
        $boost = $dartsTerms !== [] ? $this->settings->float('darts_context_boost') : 0.0;
        foreach ($result['scores'] as $key => $score) {
            $rule = $this->settings->rule($key);
            if ($rule === null || !(bool) $rule['enabled']) {
                continue;
            }
            $applied = $result['applied'][$key] ?? null;
            if (is_array($applied) && $applied !== [] && !in_array($inputType, $applied, true)) {
                continue;
            }
            $review = $rule['review_threshold'] === null ? null : (float) $rule['review_threshold'];
            $reject = $rule['reject_threshold'] === null ? null : (float) $rule['reject_threshold'];
            if ($boost > 0 && (bool) $rule['darts_context'] && in_array($key, self::DARTS_SOFTENABLE, true)) {
                $review = $review === null ? null : min(0.99, $review + $boost);
                $reject = $reject === null ? null : min(0.995, $reject + $boost);
            }
            $action = (string) $rule['action'];
            $ruleSeverity = (string) $rule['severity'];
            $level = null;
            if ($reject !== null && $score >= $reject && $action === 'reject') {
                $level = 'reject';
            } elseif ($review !== null && $score >= $review && $action !== 'allow') {
                $level = 'review';
            }
            // U obrázků se podezření na sexuální obsah s nezletilými vždy řeší kriticky.
            if ($key === 'sexual/minors' && $review !== null && $score >= $review) {
                $level = 'reject';
            }
            if ($level === null) {
                continue;
            }
            $hits[$key] = ['level' => $level, 'severity' => $level === 'reject' ? $ruleSeverity : Severity::max(Severity::LOW, $ruleSeverity === Severity::CRITICAL ? Severity::HIGH : $ruleSeverity)];
            if (self::stronger($level, $outcome) || ($level === $outcome && Severity::rank($hits[$key]['severity']) > Severity::rank($severity))) {
                $category = $key;
            }
            $outcome = self::stronger($level, $outcome) ? $level : $outcome;
            $severity = Severity::max($severity, $hits[$key]['severity']);
        }

        return [
            'stage' => $stage,
            'outcome' => $outcome,
            'severity' => $severity,
            'category' => $category,
            // Do detailu jen kategorie nad prahem a zaokrouhlená skóre (pro admina, ne pro uživatele).
            'detail' => [
                'hits' => array_map(static fn (array $h): string => $h['level'], $hits),
                'scores' => array_map(static fn (float $s): float => round($s, 4), array_filter($result['scores'], static fn (float $s): bool => $s >= 0.01)),
                'darts_context' => $dartsTerms,
                'input' => $inputType,
            ],
        ];
    }

    /**
     * Výsledek Smart Profanity Filteru → výsledek kroku.
     *
     * @param array{matches: list<array<string, mixed>>, severity: string, action: string, evasion: list<string>, darts_context: list<string>} $filter
     * @return array{stage: string, outcome: string, severity: string, category: ?string, detail: array<string, mixed>}
     */
    public function profanityStage(string $stage, array $filter): array
    {
        if ($filter['matches'] === []) {
            return ['stage' => $stage, 'outcome' => 'pass', 'severity' => Severity::SAFE, 'category' => null, 'detail' => ['darts_context' => $filter['darts_context']]];
        }
        $outcome = match ($filter['action']) {
            'reject' => 'reject',
            'review' => 'review',
            default => 'flag',
        };
        $category = 'profanity';
        $rank = -1;
        foreach ($filter['matches'] as $m) {
            if (Severity::rank((string) $m['severity']) > $rank) {
                $rank = Severity::rank((string) $m['severity']);
                $category = (string) $m['category'];
            }
        }
        $rule = $this->settings->rule($category) ?? $this->settings->rule('profanity');
        if ($rule !== null) {
            if (!(bool) $rule['enabled']) {
                $outcome = 'flag';
            } elseif ($rule['action'] === 'review' && $outcome === 'reject') {
                $outcome = 'review';
            } elseif ($rule['action'] === 'allow') {
                $outcome = 'flag';
            }
        }

        return [
            'stage' => $stage,
            'outcome' => $outcome,
            'severity' => $filter['severity'],
            'category' => $category,
            'detail' => [
                // Výrazy vidí jen admin; uživatel dostane jen obecný důvod.
                'terms' => array_map(static fn (array $m): string => (string) $m['term'], $filter['matches']),
                'evasion' => $filter['evasion'],
                'darts_context' => $filter['darts_context'],
            ],
        ];
    }

    /**
     * @param list<array{stage: string, outcome: string, severity: string, category: ?string, detail?: array<string, mixed>}> $stages
     * @return array{state: string, severity: string, reason: ?string, category: ?string, critical: bool, strike: bool, categories: array<string, string>}
     */
    public function decide(array $stages): array
    {
        $outcome = 'pass';
        $severity = Severity::SAFE;
        $category = null;
        $categories = [];
        foreach ($stages as $s) {
            $level = $s['outcome'] === 'error' ? 'review' : $s['outcome'];
            if (!in_array($level, ['reject', 'review', 'flag'], true)) {
                continue;
            }
            if ($s['category'] !== null) {
                $categories[(string) $s['category']] = Severity::max($categories[(string) $s['category']] ?? Severity::SAFE, $s['severity']);
            }
            if (self::stronger($level, $outcome) || ($level === $outcome && Severity::rank($s['severity']) > Severity::rank($severity))) {
                $category = $s['category'] ?? $category;
            }
            if (self::stronger($level, $outcome)) {
                $outcome = $level;
            }
            $severity = Severity::max($severity, $s['severity']);
        }
        $critical = isset($categories['sexual/minors']) || Severity::rank($severity) >= Severity::rank(Severity::CRITICAL);
        if ($critical) {
            $outcome = 'reject';
            $severity = Severity::CRITICAL;
            $category = isset($categories['sexual/minors']) ? 'sexual/minors' : $category;
        }
        $state = match ($outcome) {
            'reject' => ModerationState::REJECTED,
            'review' => ModerationState::UNDER_REVIEW,
            default => ModerationState::APPROVED,
        };
        $rule = $category === null ? null : $this->settings->rule($category);
        $strike = $state === ModerationState::REJECTED
            && $this->settings->bool('auto_strikes_enabled')
            && ($rule === null || (bool) $rule['strike'])
            && Severity::rank($severity) >= Severity::rank((string) $this->settings->get('auto_strike_min_severity'));

        return [
            'state' => $state,
            'severity' => $state === ModerationState::APPROVED && $outcome !== 'flag' ? Severity::SAFE : $severity,
            'reason' => $state === ModerationState::APPROVED ? null : self::reasonFor($category, $stages),
            'category' => $category,
            'critical' => $critical,
            'strike' => $strike,
            'categories' => $categories,
        ];
    }

    /** @param list<array<string, mixed>> $stages */
    private static function reasonFor(?string $category, array $stages): string
    {
        if ($category === null) {
            return 'manual_check';
        }
        $reason = self::REASONS[$category] ?? 'community_guidelines';
        foreach ($stages as $s) {
            if (($s['category'] ?? null) === $category && in_array($s['outcome'], ['reject', 'review'], true)) {
                if ($s['stage'] === 'ocr') {
                    return 'text_in_image';
                }
                if (in_array($s['stage'], ['openai_image', 'video'], true)) {
                    return 'inappropriate_image';
                }
            }
        }

        return $reason;
    }

    private static function stronger(string $a, string $b): bool
    {
        $order = ['pass' => 0, 'skipped' => 0, 'flag' => 1, 'review' => 2, 'reject' => 3];

        return ($order[$a] ?? 0) > ($order[$b] ?? 0);
    }
}
