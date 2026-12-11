<?php

namespace App\Http\Middleware;

use App\Contracts\IdempotencyStoreInterface;
use App\DTOs\StoreIdempotencyRecordDTO;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

class EnforceIdempotencyKeyMiddleware
{
    public function __construct(
        private readonly IdempotencyStoreInterface $store
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (
            ! in_array(strtoupper($request->method()), ['POST', 'PUT', 'PATCH', 'DELETE'], true) ||
            ! $request->headers->has('Idempotency-Key')
        ) {
            return $next($request);
        }

        $rawKey = trim((string) $request->header('Idempotency-Key', ''));

        if ($rawKey === '' || strlen($rawKey) > 128) {
            return response()->json([
                'message' => 'Header Idempotency-Key harus berisi 1 hingga 128 karakter.',
                'errors' => [
                    'Idempotency-Key' => ['Header Idempotency-Key tidak valid.'],
                ],
            ], 422);
        }

        $userId = $request->user()?->id;
        $method = strtoupper($request->method());
        $path = '/'.ltrim($request->path(), '/');
        $requestHash = $this->computeRequestHash($request);

        $existing = $this->store->findActive($userId, $method, $path, $rawKey);

        if ($existing) {
            if (! hash_equals($existing->request_hash, $requestHash)) {
                return response()->json([
                    'message' => 'Idempotency-Key sudah digunakan untuk payload berbeda.',
                ], 409);
            }

            return response()
                ->json($existing->response_body, $existing->status_code)
                ->header('X-Idempotency-Replayed', 'true');
        }

        $response = $next($request);
        $status = $response->getStatusCode();

        if ($status >= 200 && $status < 300) {
            $decoded = json_decode((string) $response->getContent(), true);

            if (is_array($decoded)) {
                $this->store->save(new StoreIdempotencyRecordDTO(
                    userId: $userId,
                    method: $method,
                    path: $path,
                    idempotencyKey: $rawKey,
                    requestHash: $requestHash,
                    statusCode: $status,
                    responseBody: $decoded,
                    expiresAt: now()->addHours(24),
                ));
            }

            $response->headers->set('X-Idempotency-Replayed', 'false');
        }

        return $response;
    }

    private function computeRequestHash(Request $request): string
    {
        $payload = $this->normalizeValue($request->input());

        $files = [];
        foreach ($request->allFiles() as $field => $file) {
            $files[$field] = $this->normalizeFile($file);
        }
        ksort($files);

        $canonical = json_encode([
            'input' => $payload,
            'files' => $files,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return hash('sha256', $canonical ?: '');
    }

    private function normalizeValue(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        foreach ($value as $key => $item) {
            $value[$key] = $this->normalizeValue($item);
        }

        return $value;
    }

    private function normalizeFile(mixed $file): mixed
    {
        if ($file instanceof UploadedFile) {
            return [
                'name' => $file->getClientOriginalName(),
                'size' => $file->getSize(),
                'mime' => $file->getClientMimeType(),
            ];
        }

        if (is_array($file)) {
            return array_map(fn (mixed $item) => $this->normalizeFile($item), $file);
        }

        return null;
    }
}
