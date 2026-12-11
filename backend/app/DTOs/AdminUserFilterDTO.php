<?php

namespace App\DTOs;

final readonly class AdminUserFilterDTO
{
    public function __construct(
        public ?string $status = null,
        public ?string $search = null,
        public int $perPage = 50,
    ) {}

    /**
     * @param  array<string, mixed>  $validated
     */
    public static function fromArray(array $validated): self
    {
        $rawPerPage = isset($validated['per_page']) ? (int) $validated['per_page'] : 50;

        return new self(
            status: isset($validated['status']) ? (string) $validated['status'] : null,
            search: isset($validated['search']) && $validated['search'] !== '' ? (string) $validated['search'] : null,
            perPage: max(1, min($rawPerPage, 100)),
        );
    }
}
