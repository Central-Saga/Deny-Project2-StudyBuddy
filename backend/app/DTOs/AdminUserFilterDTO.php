<?php

namespace App\DTOs;

final readonly class AdminUserFilterDTO
{
    public function __construct(
        public ?string $status = null,
        public ?string $search = null,
    ) {}

    /**
     * @param  array<string, mixed>  $validated
     */
    public static function fromArray(array $validated): self
    {
        return new self(
            status: isset($validated['status']) ? (string) $validated['status'] : null,
            search: isset($validated['search']) && $validated['search'] !== '' ? (string) $validated['search'] : null,
        );
    }
}
