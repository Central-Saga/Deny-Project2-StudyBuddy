<?php

namespace App\DTOs;

use Carbon\CarbonInterface;

final readonly class StoreIdempotencyRecordDTO
{
    /**
     * @param  array<string, mixed>  $responseBody
     */
    public function __construct(
        public ?int $userId,
        public string $method,
        public string $path,
        public string $idempotencyKey,
        public string $requestHash,
        public int $statusCode,
        public array $responseBody,
        public CarbonInterface $expiresAt,
    ) {}
}
