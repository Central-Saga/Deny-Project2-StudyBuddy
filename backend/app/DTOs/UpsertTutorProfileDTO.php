<?php

namespace App\DTOs;

final readonly class UpsertTutorProfileDTO
{
    /**
     * @param  array<int, int>  $subjectIds
     * @param  array<int, array<string, mixed>>  $availability
     * @param  array<string, mixed>  $attributes
     */
    public function __construct(
        public ?string $bio,
        public mixed $hourlyRate,
        public array $subjectIds,
        public bool $formatOnline,
        public bool $formatOffline,
        public array $availability,
        private array $attributes,
    ) {}

    /**
     * @param  array<string, mixed>  $validated
     */
    public static function fromArray(array $validated): self
    {
        return new self(
            bio: array_key_exists('bio', $validated) && $validated['bio'] !== null ? (string) $validated['bio'] : null,
            hourlyRate: $validated['hourly_rate'] ?? 0,
            subjectIds: array_map('intval', $validated['subject_ids'] ?? []),
            formatOnline: (bool) ($validated['format_online'] ?? false),
            formatOffline: (bool) ($validated['format_offline'] ?? false),
            availability: $validated['availability'] ?? [],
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
