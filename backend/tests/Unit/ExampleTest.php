<?php

namespace Tests\Unit;

use App\DTOs\AuditEventDTO;
use App\DTOs\CreateGroupDTO;
use App\DTOs\RegisterUserDTO;
use PHPUnit\Framework\TestCase;

class ExampleTest extends TestCase
{
    public function test_core_dtos_preserve_typed_domain_values(): void
    {
        $registerDto = RegisterUserDTO::fromArray([
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => 'SecretPass123!',
        ]);

        $this->assertSame('Budi Santoso', $registerDto->name);
        $this->assertSame('budi@example.com', $registerDto->email);

        $groupDto = CreateGroupDTO::fromArray([
            'name' => 'Grup Algoritma',
            'subject_id' => 5,
            'description' => 'Belajar struktur data',
            'max_members' => 12,
            'is_private' => true,
        ]);

        $this->assertSame('Grup Algoritma', $groupDto->name);
        $this->assertSame(12, $groupDto->maxMembers);
        $this->assertTrue($groupDto->isPrivate);

        $auditDto = new AuditEventDTO(
            logName: 'security',
            event: 'test_event',
            description: 'Unit check DTO',
            properties: ['key' => 'value'],
        );

        $this->assertSame('security', $auditDto->logName);
        $this->assertSame(['key' => 'value'], $auditDto->properties);
    }
}
