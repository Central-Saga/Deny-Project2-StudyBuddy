<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Exception khusus pelanggaran invariant bisnis pada lapisan domain.
 * Dipetakan ke HTTP 422 Unprocessable Entity dengan struktur field errors.
 */
class DomainInvariantException extends RuntimeException
{
    /**
     * @param  array<string, list<string>>  $errors
     */
    public function __construct(
        private readonly array $errors,
        string $message = 'Data melanggar aturan bisnis domain.',
        private readonly int $status = 422
    ) {
        parent::__construct($message);
    }

    /**
     * @param  array<string, string|list<string>>  $messages
     */
    public static function withMessages(
        array $messages,
        string $summary = 'Data melanggar aturan bisnis domain.'
    ): self {
        $normalized = [];

        foreach ($messages as $field => $value) {
            $normalized[$field] = is_array($value)
                ? array_values($value)
                : [$value];
        }

        return new self($normalized, $summary, 422);
    }

    /**
     * @return array<string, list<string>>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    public function status(): int
    {
        return $this->status;
    }
}
