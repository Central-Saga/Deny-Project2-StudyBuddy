<?php

namespace App\DTOs;

final readonly class CreateTutoringReviewDTO
{
    public function __construct(
        public mixed $rating,
        public ?string $comment = null,
    ) {}

    /**
     * @param  array<string, mixed>  $validated
     */
    public static function fromArray(array $validated): self
    {
        return new self(
            rating: $validated['rating'] ?? null,
            comment: array_key_exists('comment', $validated) && $validated['comment'] !== null
                ? (string) $validated['comment']
                : null,
        );
    }
}
