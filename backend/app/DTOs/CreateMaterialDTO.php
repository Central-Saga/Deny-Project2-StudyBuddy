<?php

namespace App\DTOs;

final readonly class CreateMaterialDTO
{
    public function __construct(
        public string $title,
        public string $subject,
        public ?string $description = null,
    ) {}

    /**
     * @param  array<string, mixed>  $validated
     */
    public static function fromArray(array $validated): self
    {
        return new self(
            title: (string) $validated['title'],
            subject: (string) $validated['subject'],
            description: array_key_exists('description', $validated) ? ($validated['description'] !== null ? (string) $validated['description'] : null) : null,
        );
    }
}
