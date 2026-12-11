<?php

namespace App\DTOs;

final readonly class SubmitQuizAttemptDTO
{
    /**
     * @param  array<int, array<string, mixed>>  $answers
     */
    public function __construct(
        public array $answers,
    ) {}

    /**
     * @param  array<string, mixed>  $validated
     */
    public static function fromArray(array $validated): self
    {
        return new self(
            answers: is_array($validated['answers'] ?? null) ? $validated['answers'] : [],
        );
    }
}
