<?php

namespace App\Services;

use App\DTOs\AuditEventDTO;
use App\Models\ActivityLog;

class AuditTrailService
{
    /** @var list<string> */
    private const SENSITIVE_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'remember_token',
        'token',
        'access_token',
        'refresh_token',
        'secret',
        'cookie',
        'authorization',
        'api_key',
    ];

    public function record(AuditEventDTO $event): ?ActivityLog
    {
        $logger = activity($event->logName)
            ->event($event->event)
            ->withProperties($this->redactSensitive($event->properties));

        if ($event->causer !== null) {
            $logger->causedBy($event->causer);
        }

        if ($event->subject !== null) {
            $logger->performedOn($event->subject);
        }

        $logged = $logger->log($event->description);

        return $logged instanceof ActivityLog ? $logged : null;
    }

    /**
     * @param  iterable<string|int, mixed>  $data
     * @return array<string, mixed>
     */
    private function redactSensitive(iterable $data): array
    {
        $sanitized = [];

        foreach ($data as $key => $value) {
            $normalizedKey = strtolower((string) $key);

            if ($this->isSensitiveKey($normalizedKey)) {
                $sanitized[$key] = '[REDACTED]';

                continue;
            }

            if (is_array($value)) {
                $sanitized[$key] = $this->redactSensitive($value);

                continue;
            }

            $sanitized[$key] = $value;
        }

        return $sanitized;
    }

    private function isSensitiveKey(string $key): bool
    {
        foreach (self::SENSITIVE_KEYS as $sensitive) {
            if ($key === $sensitive || str_contains($key, $sensitive)) {
                return true;
            }
        }

        return false;
    }
}
