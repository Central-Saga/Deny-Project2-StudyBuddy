<?php

namespace Tests\Feature;

use App\Contracts\IdempotencyStoreInterface;
use App\DTOs\CreateGroupDTO;
use App\DTOs\CreateQuizDTO;
use App\Exceptions\DomainInvariantException;
use App\Models\IdempotencyKey;
use App\Models\Subject;
use App\Models\User;
use App\Repositories\Contracts\BuddyRepositoryInterface;
use App\Repositories\Contracts\GroupRepositoryInterface;
use App\Repositories\Contracts\MaterialRepositoryInterface;
use App\Repositories\Contracts\QuizRepositoryInterface;
use App\Repositories\Contracts\TutoringRepositoryInterface;
use App\Repositories\Eloquent\BuddyRepository;
use App\Repositories\Eloquent\GroupRepository;
use App\Repositories\Eloquent\MaterialRepository;
use App\Repositories\Eloquent\QuizRepository;
use App\Repositories\Eloquent\TutoringRepository;
use App\Services\GroupService;
use App\Services\Idempotency\EloquentIdempotencyStore;
use App\Services\QuizService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use Tests\TestCase;

class ServiceArchitectureAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_services_accept_dtos_not_raw_arrays_and_all_dtos_are_readonly(): void
    {
        $serviceDir = app_path('Services');
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($serviceDir));
        $arrayParamViolations = [];
        $scannedServices = 0;

        foreach ($iterator as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $scannedServices++;
            $lines = file($file->getPathname(), FILE_IGNORE_NEW_LINES) ?: [];

            foreach ($lines as $index => $line) {
                if (preg_match('/function\s+\w+\s*\(\s*array\s+\$/', $line) === 1) {
                    $arrayParamViolations[] = basename($file->getPathname()).':'.($index + 1).': '.trim($line);
                }
            }
        }

        $this->assertGreaterThan(5, $scannedServices);
        $this->assertSame([], $arrayParamViolations, 'Service methods must accept typed DTOs instead of raw arrays.');

        $dtoFiles = glob(app_path('DTOs/*.php')) ?: [];
        $this->assertGreaterThanOrEqual(15, count($dtoFiles));

        foreach ($dtoFiles as $dtoFile) {
            $className = 'App\\DTOs\\'.pathinfo($dtoFile, PATHINFO_FILENAME);
            $reflection = new ReflectionClass($className);

            $this->assertTrue($reflection->isReadOnly(), "{$className} must be declared readonly.");
            $this->assertTrue($reflection->isFinal(), "{$className} must be declared final.");
        }
    }

    public function test_services_use_db_transaction_and_provider_registers_explicit_bindings(): void
    {
        $serviceDir = app_path('Services');
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($serviceDir));
        $transactionFiles = [];

        foreach ($iterator as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $contents = file_get_contents($file->getPathname()) ?: '';
            if (str_contains($contents, 'DB::transaction(')) {
                $transactionFiles[] = basename($file->getPathname());
            }
        }

        $this->assertGreaterThanOrEqual(6, count($transactionFiles));
        $this->assertContains('GroupService.php', $transactionFiles);
        $this->assertContains('StudySessionService.php', $transactionFiles);
        $this->assertContains('QuizService.php', $transactionFiles);
        $this->assertContains('MaterialService.php', $transactionFiles);
        $this->assertContains('TutoringService.php', $transactionFiles);
        $this->assertContains('TutoringReviewService.php', $transactionFiles);

        $providerSource = file_get_contents(app_path('Providers/AppServiceProvider.php')) ?: '';
        $this->assertStringContainsString('public array $bindings', $providerSource);
        $this->assertStringContainsString('$this->app->bind(', $providerSource);

        $this->assertInstanceOf(BuddyRepository::class, app()->make(BuddyRepositoryInterface::class));
        $this->assertInstanceOf(GroupRepository::class, app()->make(GroupRepositoryInterface::class));
        $this->assertInstanceOf(MaterialRepository::class, app()->make(MaterialRepositoryInterface::class));
        $this->assertInstanceOf(QuizRepository::class, app()->make(QuizRepositoryInterface::class));
        $this->assertInstanceOf(TutoringRepository::class, app()->make(TutoringRepositoryInterface::class));
        $this->assertInstanceOf(EloquentIdempotencyStore::class, app()->make(IdempotencyStoreInterface::class));
    }

    public function test_service_transactions_roll_back_cleanly_on_invariant_violations(): void
    {
        $user = User::factory()->create();
        $subject = Subject::factory()->create();

        $groupService = app(GroupService::class);

        try {
            $groupService->create(CreateGroupDTO::fromArray([
                'subject_id' => $subject->id,
                'name' => 'Grup Gagal Transaksi',
                'max_members' => 0,
            ]), $user);
            $this->fail('Expected DomainInvariantException for invalid max_members.');
        } catch (DomainInvariantException $e) {
            $this->assertSame(422, $e->status());
            $this->assertArrayHasKey('max_members', $e->errors());
        }

        $this->assertDatabaseCount('study_groups', 0);
        $this->assertDatabaseCount('group_members', 0);

        $quizService = app(QuizService::class);

        try {
            $quizService->create(CreateQuizDTO::fromArray([
                'subject_id' => $subject->id,
                'title' => 'Quiz Rollback',
                'duration_minutes' => 15,
                'pass_score' => 70,
                'questions' => [[
                    'question_text' => 'Pertanyaan ilegal',
                    'question_type' => 'multiple_choice',
                    'points' => -10,
                    'options' => [
                        ['option_text' => 'A', 'is_correct' => true],
                        ['option_text' => 'B', 'is_correct' => false],
                    ],
                ]],
            ]), $user->id);
            $this->fail('Expected DomainInvariantException for negative question points.');
        } catch (DomainInvariantException $e) {
            $this->assertSame(422, $e->status());
            $this->assertArrayHasKey('questions.0.points', $e->errors());
        }

        $this->assertDatabaseCount('quizzes', 0);
        $this->assertDatabaseCount('quiz_questions', 0);
    }

    public function test_post_groups_with_same_idempotency_key_replays_response_without_duplicating_records(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $subject = Subject::factory()->create();
        $key = 'idem-group-'.Str::uuid();

        $payload = [
            'subject_id' => $subject->id,
            'name' => 'Grup Idempoten',
            'description' => 'Uji POST 2x',
            'max_members' => 10,
            'is_private' => false,
        ];

        $first = $this->actingAs($user, 'sanctum')
            ->withHeader('Idempotency-Key', $key)
            ->postJson('/api/v1/groups', $payload);

        $first->assertCreated()
            ->assertHeader('X-Idempotency-Replayed', 'false');

        $second = $this->actingAs($user, 'sanctum')
            ->withHeader('Idempotency-Key', $key)
            ->postJson('/api/v1/groups', $payload);

        $second->assertCreated()
            ->assertHeader('X-Idempotency-Replayed', 'true');

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertDatabaseCount('study_groups', 1);
        $this->assertSame(1, IdempotencyKey::query()->count());

        // Same key with different payload -> 409 Conflict
        $conflict = $this->actingAs($user, 'sanctum')
            ->withHeader('Idempotency-Key', $key)
            ->postJson('/api/v1/groups', [
                ...$payload,
                'name' => 'Payload Berbeda',
            ]);

        $conflict->assertStatus(409)
            ->assertJsonStructure(['message']);
        $this->assertDatabaseCount('study_groups', 1);

        // Different user reusing the same Idempotency-Key does not collide
        $otherUserResponse = $this->actingAs($otherUser, 'sanctum')
            ->withHeader('Idempotency-Key', $key)
            ->postJson('/api/v1/groups', [
                ...$payload,
                'name' => 'Grup User Lain',
            ]);

        $otherUserResponse->assertCreated()
            ->assertHeader('X-Idempotency-Replayed', 'false');
        $this->assertDatabaseCount('study_groups', 2);
    }

    public function test_post_materials_and_notifications_read_all_support_idempotency_key(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $user = User::factory()->create();
        $materialKey = 'idem-material-'.Str::uuid();

        $file = UploadedFile::fake()->create('modul.pdf', 120, 'application/pdf');

        $firstUpload = $this->actingAs($user, 'sanctum')
            ->withHeader('Idempotency-Key', $materialKey)
            ->post('/api/v1/materials', [
                'title' => 'Modul Algoritma',
                'subject' => 'Algoritma',
                'description' => 'Catatan kuliah',
                'file' => $file,
            ], ['Accept' => 'application/json']);

        $firstUpload->assertCreated()
            ->assertHeader('X-Idempotency-Replayed', 'false');

        $secondUpload = $this->actingAs($user, 'sanctum')
            ->withHeader('Idempotency-Key', $materialKey)
            ->post('/api/v1/materials', [
                'title' => 'Modul Algoritma',
                'subject' => 'Algoritma',
                'description' => 'Catatan kuliah',
                'file' => $file,
            ], ['Accept' => 'application/json']);

        $secondUpload->assertCreated()
            ->assertHeader('X-Idempotency-Replayed', 'true');

        $this->assertSame($firstUpload->json('material.id'), $secondUpload->json('material.id'));
        $this->assertDatabaseCount('materials', 1);

        // POST /api/v1/notifications/read-all 2x with same Idempotency-Key
        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\SystemNotification',
            'notifiable_type' => User::class,
            'notifiable_id' => $user->id,
            'data' => json_encode(['message' => 'Halo']),
            'read_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $notifKey = 'idem-notif-'.Str::uuid();

        $firstReadAll = $this->actingAs($user, 'sanctum')
            ->withHeader('Idempotency-Key', $notifKey)
            ->postJson('/api/v1/notifications/read-all');

        $firstReadAll->assertOk()
            ->assertHeader('X-Idempotency-Replayed', 'false');

        $secondReadAll = $this->actingAs($user, 'sanctum')
            ->withHeader('Idempotency-Key', $notifKey)
            ->postJson('/api/v1/notifications/read-all');

        $secondReadAll->assertOk()
            ->assertHeader('X-Idempotency-Replayed', 'true');
    }
}
