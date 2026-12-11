<?php

namespace App\DTOs;

final readonly class TutorFilterDTO
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function __construct(
        private array $filters,
    ) {}

    /**
     * @param  array<string, mixed>  $validated
     */
    public static function fromArray(array $validated): self
    {
        return new self($validated);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->filters;
    }
}
