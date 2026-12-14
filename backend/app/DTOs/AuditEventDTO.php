<?php

namespace App\DTOs;

use Illuminate\Database\Eloquent\Model;

final readonly class AuditEventDTO
{
    /**
     * @param  array<string, mixed>  $properties
     */
    public function __construct(
        public string $logName,
        public string $event,
        public string $description,
        public ?Model $subject = null,
        public ?Model $causer = null,
        public array $properties = [],
    ) {}
}
