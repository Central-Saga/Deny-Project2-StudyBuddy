<?php

namespace App\Services\Idempotency;

use App\Contracts\IdempotencyStoreInterface;
use App\DTOs\StoreIdempotencyRecordDTO;
use App\Models\IdempotencyKey;
use Illuminate\Support\Facades\DB;

class EloquentIdempotencyStore implements IdempotencyStoreInterface
{
    public function findActive(?int $userId, string $method, string $path, string $key): ?IdempotencyKey
    {
        $record = IdempotencyKey::query()
            ->where('user_id', $userId)
            ->where('method', $method)
            ->where('path', $path)
            ->where('idempotency_key', $key)
            ->first();

        if (! $record) {
            return null;
        }

        if ($record->expires_at !== null && $record->expires_at->isPast()) {
            $record->delete();

            return null;
        }

        return $record;
    }

    public function save(StoreIdempotencyRecordDTO $dto): IdempotencyKey
    {
        return DB::transaction(function () use ($dto) {
            return IdempotencyKey::query()->updateOrCreate(
                [
                    'user_id' => $dto->userId,
                    'method' => $dto->method,
                    'path' => $dto->path,
                    'idempotency_key' => $dto->idempotencyKey,
                ],
                [
                    'request_hash' => $dto->requestHash,
                    'status_code' => $dto->statusCode,
                    'response_body' => $dto->responseBody,
                    'expires_at' => $dto->expiresAt,
                ]
            );
        });
    }
}
