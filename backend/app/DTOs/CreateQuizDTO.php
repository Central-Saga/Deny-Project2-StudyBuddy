<?php

namespace App\DTOs;

final readonly class CreateQuizDTO
{
    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<int, array<string, mixed>>  $questions
     */
    public function __construct(
        public ?int $subjectId,
        public string $title,
        public ?string $description,
        public mixed $durationMinutes,
        public mixed $maxAttempts,
        public mixed $passScore,
        public bool $isPublished,
        public array $questions,
        private array $attributes,
    ) {}

    /**
     * @param  array<string, mixed>  $validated
     */
    public static function fromArray(array $validated): self
    {
        return new self(
            subjectId: array_key_exists('subject_id', $validated) && $validated['subject_id'] !== null
                ? (int) $validated['subject_id']
                : null,
            title: (string) $validated['title'],
            description: array_key_exists('description', $validated) && $validated['description'] !== null
                ? (string) $validated['description']
                : null,
            durationMinutes: $validated['duration_minutes'] ?? null,
            maxAttempts: $validated['max_attempts'] ?? null,
            passScore: $validated['pass_score'] ?? 70,
            isPublished: (bool) ($validated['is_published'] ?? true),
            questions: $validated['questions'] ?? [],
            attributes: $validated,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->attributes;
    }
}
