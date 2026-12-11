<?php

declare(strict_types=1);

namespace App\Social\Types;

use App\Social\SocialPayload;
use InvalidArgumentException;

/**
 * Kvíz: jedna správná odpověď, hlas nejde změnit ani stáhnout.
 * Správnou odpověď, vysvětlení a rozložení hlasů server pošle jen autorovi, hráči, který už odpověděl,
 * a po konci hlasování. Jediné místo, kde se skrývá, je presentPoll().
 */
final class QuizType extends VotingType
{
    public function kind(): string
    {
        return 'quiz';
    }

    public function validate(array $input, string $body): array
    {
        if ($body === '') {
            throw new InvalidArgumentException('Napiš otázku kvízu.');
        }
        $this->validateBody($body);
        $raw = $input['quiz'] ?? null;
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }
        if (!is_array($raw)) {
            throw new InvalidArgumentException('Kvíz potřebuje 2 až 4 odpovědi.');
        }
        $quiz = SocialPayload::quiz($raw);

        return ['poll' => [
            'mode' => 'quiz',
            'options' => array_map(static fn (string $label): array => ['label' => $label, 'media_position' => null], $quiz['options']),
            'hours' => $quiz['hours'],
            'multiple' => false,
            'anonymous' => false,
            'changeable' => false,
            'correct' => $quiz['correct'],
            'explanation' => $quiz['explanation'],
        ]];
    }

    public function validateBody(string $body): void
    {
        if (mb_strlen($body) > SocialPayload::QUIZ_QUESTION_LENGTH) {
            throw new InvalidArgumentException('Otázka kvízu může mít nejvýše ' . SocialPayload::QUIZ_QUESTION_LENGTH . ' znaků.');
        }
    }

    public function beforeVote(array $data, int $viewerId, int $authorId, array $chosen): void
    {
        if ($viewerId === $authorId) {
            throw new InvalidArgumentException('Ve vlastním kvízu nehlasuješ.');
        }
        if (count($chosen) > 1) {
            throw new InvalidArgumentException('Vyber jednu odpověď.');
        }
    }

    public function canSeeVoters(array $data, int $viewerId, int $authorId): bool
    {
        return self::revealed($data, $viewerId, $authorId);
    }

    public function presentPoll(array $data, PresentContext $ctx, array $row): array
    {
        $poll = parent::presentPoll($data, $ctx, $row);
        if (self::revealed($data, $ctx->viewerId, (int) $row['author_id'])) {
            $correct = $data['poll']['correct_option_id'] ?? null;

            return $poll + [
                'correctOptionId' => $correct === null ? null : (int) $correct,
                'explanation' => $data['poll']['explanation'] ?? null,
                'resultsHidden' => false,
            ];
        }
        $poll['options'] = array_map(static fn (array $o): array => array_merge($o, ['votes' => 0]), $poll['options']);

        return $poll + ['correctOptionId' => null, 'explanation' => null, 'resultsHidden' => true];
    }

    /** Starší aplikace kvíz neumí ukázat bez prozrazení odpovědi: dostane zástupný text. */
    public function legacy(array $row, array $media): ?string
    {
        return null;
    }

    /** Autor, hráč, který už odpověděl, nebo po konci hlasování. */
    private static function revealed(array $data, int $viewerId, int $authorId): bool
    {
        $closesAt = $data['poll']['closes_at'] ?? null;

        return $viewerId === $authorId || $data['mine'] !== []
            || ($closesAt !== null && strtotime($closesAt . ' UTC') <= time());
    }
}
