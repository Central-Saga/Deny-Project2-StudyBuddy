<?php

namespace App\DTOs;

final readonly class CreateGroupDTO
{
    public function __construct(
        public int $subjectId,
        public string $name,
        public mixed $maxMembers,
        public ?string $description = null,
        public bool $isPrivate = false,
    ) {}

    /**
     * @param  array<string, mixed>  $validated
     */
    public static function fromArray(array $validated): self
    {
        return new self(
            subjectId: (int) $validated['subject_id'],
            name: (string) $validated['name'],
            maxMembers: $validated['max_members'] ?? null,
            description: array_key_exists('description', $validated) ? ($validated['description'] !== null ? (string) $validated['description'] : null) : null,
            isPrivate: (bool) ($validated['is_private'] ?? false),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'subject_id' => $this->subjectId,
            'name' => $this->name,
            'description' => $this->description,
            'max_members' => $this->maxMembers,
            'is_private' => $this->isPrivate,
        ];
    }
}
