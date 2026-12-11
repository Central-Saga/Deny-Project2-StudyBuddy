<?php

namespace App\Contracts;

use App\DTOs\StoreIdempotencyRecordDTO;
use App\Models\IdempotencyKey;

interface IdempotencyStoreInterface
{
    public function findActive(?int $userId, string $method, string $path, string $key): ?IdempotencyKey;

    public function save(StoreIdempotencyRecordDTO $dto): IdempotencyKey;
}
