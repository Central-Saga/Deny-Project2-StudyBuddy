<?php

namespace Tests\Feature;

use App\DTOs\AuditEventDTO;
use App\Models\ActivityLog;
use App\Models\TutorProfile;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\HealthCheckService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class AuditTrailAndHealthCheckAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_activitylog_package_is_installed_and_configured_with_append_only_model(): void
    {
        $composer = json_decode((string) File::get(base_path('composer.json')), true);

        $this->assertIsArray($composer);
        $this->assertArrayHasKey('spatie/laravel-activitylog', $composer['require'] ?? []);
        $this->assertSame(ActivityLog::class, config('activitylog.activity_model'));
        $this->assertTrue(Schema::hasTable('activity_log'));
        $this->assertSame('monolog', config('logging.channels.json.driver'));
    }

    public function test_critical_mutations_are_recorded_in_activity_log_without_leaking_secrets(): void
    {
        $rawPassword = 'SuperSecretPassword99!';

        $this->postJson('/api/v1/register', [
            'name' => 'Audit User',
            'email' => 'audit-user@example.com',
            'password' => $rawPassword,
            'password_confirmation' => $rawPassword,
        ])->assertCreated();

        $user = User::where('email', 'audit-user@example.com')->firstOrFail();

        $this->postJson('/api/v1/login', [
            'email' => 'audit-user@example.com',
            'password' => $rawPassword,
        ])->assertOk();

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/admin/users/{$user->id}/status", [
                'account_status' => User::STATUS_SUSPENDED,
            ])
            ->assertOk();

        $tutorProfile = TutorProfile::create([
            'user_id' => $user->id,
            'bio' => 'Tutor untuk uji audit',
            'hourly_rate' => 75000,
            'status' => 'active',
            'format_online' => true,
            'format_offline' => false,
        ]);

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/admin/tutors/{$tutorProfile->id}/verification", [
                'is_verified' => true,
            ])
            ->assertOk();

        app(AuditTrailService::class)->record(new AuditEventDTO(
            logName: 'security',
            event: 'secret_redaction_check',
            description: 'Uji redaksi field sensitif pada audit trail.',
            subject: $user,
            causer: $admin,
            properties: [
                'password' => $rawPassword,
                'access_token' => 'plain-secret-token-value',
                'safe_note' => 'visible',
            ],
        ));

        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'auth',
            'event' => 'registered',
            'subject_id' => $user->id,
        ]);
        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'auth',
            'event' => 'logged_in',
            'causer_id' => $user->id,
        ]);
        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'admin',
            'event' => 'user_status_updated',
            'causer_id' => $admin->id,
            'subject_id' => $user->id,
        ]);
        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'admin',
            'event' => 'tutor_verified',
            'causer_id' => $admin->id,
            'subject_id' => $tutorProfile->id,
        ]);

        $redactedRow = ActivityLog::where('event', 'secret_redaction_check')->firstOrFail();
        $this->assertSame('[REDACTED]', $redactedRow->getProperty('password'));
        $this->assertSame('[REDACTED]', $redactedRow->getProperty('access_token'));
        $this->assertSame('visible', $redactedRow->getProperty('safe_note'));

        $allPropertiesJson = ActivityLog::query()->pluck('properties')->toJson();
        $this->assertStringNotContainsString($rawPassword, $allPropertiesJson);
        $this->assertStringNotContainsString('plain-secret-token-value', $allPropertiesJson);
    }

    public function test_activity_log_is_append_only_and_rejects_update_or_delete_in_eloquent_and_postgresql(): void
    {
        $user = User::factory()->create();

        $log = app(AuditTrailService::class)->record(new AuditEventDTO(
            logName: 'security',
            event: 'immutable_probe',
            description: 'Log immutable yang tidak boleh diubah atau dihapus.',
            subject: $user,
            causer: $user,
            properties: ['action' => 'probe'],
        ));

        $this->assertInstanceOf(ActivityLog::class, $log);

        $eloquentUpdateBlocked = false;
        try {
            $log->update(['description' => 'tampered-via-eloquent']);
        } catch (RuntimeException) {
            $eloquentUpdateBlocked = true;
        }
        $this->assertTrue($eloquentUpdateBlocked, 'Eloquent update pada ActivityLog wajib ditolak.');

        $eloquentDeleteBlocked = false;
        try {
            $log->delete();
        } catch (RuntimeException) {
            $eloquentDeleteBlocked = true;
        }
        $this->assertTrue($eloquentDeleteBlocked, 'Eloquent delete pada ActivityLog wajib ditolak.');

        $rawUpdateBlocked = false;
        try {
            DB::transaction(function () use ($log): void {
                DB::table('activity_log')
                    ->where('id', $log->id)
                    ->update(['description' => 'tampered-via-sql']);
            });
        } catch (QueryException) {
            $rawUpdateBlocked = true;
        }
        $this->assertTrue($rawUpdateBlocked, 'Raw SQL UPDATE pada activity_log wajib ditolak trigger PostgreSQL.');

        $rawDeleteBlocked = false;
        try {
            DB::transaction(function () use ($log): void {
                DB::table('activity_log')
                    ->where('id', $log->id)
                    ->delete();
            });
        } catch (QueryException) {
            $rawDeleteBlocked = true;
        }
        $this->assertTrue($rawDeleteBlocked, 'Raw SQL DELETE pada activity_log wajib ditolak trigger PostgreSQL.');

        $this->assertDatabaseHas('activity_log', [
            'id' => $log->id,
            'description' => 'Log immutable yang tidak boleh diubah atau dihapus.',
        ]);
    }

    public function test_health_and_readiness_endpoints_return_structured_json_with_request_id_and_security_headers(): void
    {
        $correlationId = 'audit-req-220-check';

        $upResponse = $this->withHeader('X-Request-Id', $correlationId)->get('/up');
        $upResponse->assertOk()
            ->assertHeader('X-Request-Id', $correlationId)
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertJsonStructure([
                'status',
                'app',
                'timestamp',
                'checks' => [
                    'database' => ['status', 'driver', 'latency_ms'],
                    'redis' => ['status', 'driver', 'latency_ms'],
                    'queue' => ['status', 'driver', 'latency_ms'],
                ],
            ])
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.database.status', 'ok');

        $liveResponse = $this->getJson('/api/v1/health');
        $liveResponse->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonStructure(['status', 'app', 'timestamp']);
        $this->assertNotEmpty($liveResponse->headers->get('X-Request-Id'));

        $readyResponse = $this->getJson('/api/v1/health/ready');
        $readyResponse->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.database.status', 'ok')
            ->assertJsonPath('checks.redis.status', 'ok')
            ->assertJsonPath('checks.queue.status', 'ok');
    }

    public function test_readiness_returns_503_without_leaking_credentials_when_dependency_fails(): void
    {
        $this->app->instance(HealthCheckService::class, new class extends HealthCheckService
        {
            public function readiness(): array
            {
                return [
                    'healthy' => false,
                    'payload' => [
                        'status' => 'degraded',
                        'app' => 'StudyBuddy',
                        'timestamp' => now()->toIso8601String(),
                        'checks' => [
                            'database' => ['status' => 'down', 'driver' => 'pgsql', 'latency_ms' => 1.5, 'error' => 'Database connection failed.'],
                            'redis' => ['status' => 'ok', 'driver' => 'array', 'latency_ms' => 0.1],
                            'queue' => ['status' => 'ok', 'driver' => 'sync', 'latency_ms' => 0.1],
                        ],
                    ],
                ];
            }
        });

        foreach (['/up', '/api/v1/health/ready'] as $uri) {
            $response = $this->getJson($uri);
            $response->assertStatus(503)
                ->assertJsonPath('status', 'degraded')
                ->assertJsonPath('checks.database.status', 'down');

            $body = (string) $response->getContent();
            $this->assertStringNotContainsString('SQLSTATE', $body);
            $this->assertStringNotContainsString('Stack trace', $body);
        }
    }
}
