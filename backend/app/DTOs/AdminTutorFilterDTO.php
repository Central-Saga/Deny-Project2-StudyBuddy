<?php

namespace App\DTOs;

final readonly class AdminTutorFilterDTO
{
    public function __construct(
        public ?string $search = null,
        public ?string $verification = null,
        public ?string $status = null,
    ) {}

    /**
     * @param  array<string, mixed>  $validated
     */
    public static function fromArray(array $validated): self
    {
        return new self(
            search: isset($validated['search']) ? (string) $validated['search'] : null,
            verification: isset($validated['verification']) ? (string) $validated['verification'] : null,
            status: isset($validated['status']) ? (string) $validated['status'] : null,
        );
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return array_filter([
            'search' => $this->search,
            'verification' => $this->verification,
            'status' => $this->status,
        ], static fn (?string $value): bool => $value !== null);
    }
}
