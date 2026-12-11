<?php

namespace App\DTOs;

final readonly class LoginUserDTO
{
    public function __construct(
        public string $email,
        public string $password,
    ) {}

    /**
     * @param  array<string, mixed>  $validated
     */
    public static function fromArray(array $validated): self
    {
        return new self(
            email: (string) $validated['email'],
            password: (string) $validated['password'],
        );
    }
}
