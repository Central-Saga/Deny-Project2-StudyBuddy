<?php

namespace App\DTOs;

final readonly class UpdateMaterialDTO
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function __construct(
        private array $attributes,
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
    public function toUpdatableArray(): array
    {
        $result = [];

        foreach (['title', 'description', 'subject'] as $field) {
            if (array_key_exists($field, $this->attributes)) {
                $result[$field] = $this->attributes[$field];
            }
        }

        return $result;
    }
}
