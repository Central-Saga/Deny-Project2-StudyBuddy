<?php

namespace Tests\Feature;

use App\Models\GroupMember;
use App\Models\Quiz;
use App\Models\SessionParticipant;
use App\Models\StudyGroup;
use App\Models\StudySession;
use App\Models\Subject;
use App\Models\TutorProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionClass;
use Tests\TestCase;

class MassAssignmentProtectionAuditTest extends TestCase
{
    use RefreshDatabase;

    private const FORBIDDEN_FILLABLE_COLUMNS = [
        'role',
        'is_admin',
        'balance',
        'tenant_id',
        'account_status',
        'is_verified',
        'verified_by',
        'verified_at',
        'admin_disabled_at',
        'admin_disabled_by',
        'admin_disabled_was_published',
    ];

    public function test_all_eloquent_models_use_explicit_fillable_without_empty_guarded_or_authorization_columns(): void
    {
        $modelFiles = glob(app_path('Models/*.php')) ?: [];
        sort($modelFiles);

        $this->assertCount(23, $modelFiles);

        foreach ($modelFiles as $file) {
            $source = file_get_contents($file);
            $this->assertIsString($source);

            $this->assertDoesNotMatchRegularExpression(
                '/guarded\s*=\s*\[\s*\]/',
                $source,
                basename($file).' tidak boleh menggunakan $guarded = [].'
            );

            $className = 'App\\Models\\'.basename($file, '.php');
            $reflection = new ReflectionClass($className);
            /** @var Model $model */
            $model = $reflection->newInstance();
            $fillable = $model->getFillable();

            $this->assertNotEmpty(
                $fillable,
                "{$className} wajib mendefinisikan \$fillable secara eksplisit."
            );

            $forbiddenFound = array_values(array_intersect($fillable, self::FORBIDDEN_FILLABLE_COLUMNS));
            $this->assertSame(
                [],
                $forbiddenFound,
                "{$className} tidak boleh mengekspos kolom otorisasi/moderasi di \$fillable: ".implode(', ', $forbiddenFound)
            );
        }
    }

    public function test_models_ignore_authorization_and_moderation_columns_during_mass_assignment(): void
    {
        $member = new GroupMember;
        $member->fill([
            'study_group_id' => 1,
            'user_id' => 2,
            'role' => 'admin',
            'status' => 'accepted',
        ]);
        $this->assertNull($member->role);
        $this->assertSame('accepted', $member->status);

        $participant = new SessionParticipant;
        $participant->fill([
            'study_session_id' => 1,
            'user_id' => 2,
            'role' => 'host',
            'status' => 'accepted',
        ]);
        $this->assertNull($participant->role);
        $this->assertSame('accepted', $participant->status);

        $tutorProfile = new TutorProfile;
        $tutorProfile->fill([
            'user_id' => 1,
            'hourly_rate' => 25000,
            'is_verified' => true,
            'verified_by' => 99,
        ]);
        $this->assertNull($tutorProfile->is_verified);
        $this->assertNull($tutorProfile->verified_by);

        $quiz = new Quiz;
        $quiz->fill([
            'title' => 'Kuis Aman',
            'admin_disabled_at' => now(),
            'admin_disabled_by' => 99,
            'admin_disabled_was_published' => true,
        ]);
        $this->assertSame('Kuis Aman', $quiz->title);
        $this->assertNull($quiz->admin_disabled_at);
        $this->assertNull($quiz->admin_disabled_by);
    }

    public function test_http_endpoints_ignore_injected_role_and_moderation_fields(): void
    {
        $registerResponse = $this->postJson('/api/v1/register', [
            'name' => 'Penyerang Mass Assignment',
            'email' => 'attacker@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'role' => 'admin',
            'is_admin' => true,
            'account_status' => 'suspended',
        ]);

        $registerResponse
            ->assertCreated()
            ->assertJsonPath('user.role', User::ROLE_USER)
            ->assertJsonPath('user.account_status', User::STATUS_ACTIVE);

        $attacker = User::where('email', 'attacker@example.com')->firstOrFail();

        $this->actingAs($attacker, 'sanctum')
            ->putJson('/api/v1/profile', [
                'name' => 'Attacker Updated',
                'role' => 'admin',
                'is_admin' => true,
                'account_status' => 'suspended',
            ])
            ->assertOk();

        $attacker->refresh();
        $this->assertSame(User::ROLE_USER, $attacker->role);
        $this->assertSame(User::STATUS_ACTIVE, $attacker->account_status);

        $owner = User::factory()->create();
        $subject = Subject::factory()->create();
        $group = StudyGroup::factory()->withCreatorAsAdmin()->create([
            'creator_id' => $owner->id,
            'subject_id' => $subject->id,
            'is_private' => false,
        ]);

        $this->actingAs($attacker, 'sanctum')
            ->postJson("/api/v1/groups/{$group->id}/toggle-join", [
                'role' => 'admin',
                'is_admin' => true,
            ])
            ->assertOk();

        $this->assertDatabaseHas('group_members', [
            'study_group_id' => $group->id,
            'user_id' => $attacker->id,
            'role' => 'member',
        ]);

        $session = StudySession::factory()->create([
            'host_id' => $owner->id,
            'study_group_id' => $group->id,
            'subject_id' => $subject->id,
            'status' => 'scheduled',
        ]);

        $this->actingAs($attacker, 'sanctum')
            ->postJson("/api/v1/study-sessions/{$session->id}/join", [
                'role' => 'host',
                'is_admin' => true,
            ])
            ->assertOk();

        $this->assertDatabaseHas('session_participants', [
            'study_session_id' => $session->id,
            'user_id' => $attacker->id,
            'role' => 'participant',
        ]);

        $quizResponse = $this->actingAs($attacker, 'sanctum')
            ->postJson('/api/v1/quizzes', [
                'subject_id' => $subject->id,
                'title' => 'Kuis Uji Proteksi',
                'pass_score' => 70,
                'admin_disabled_at' => now()->toIso8601String(),
                'admin_disabled_by' => $owner->id,
                'questions' => [[
                    'question_text' => '1 + 1 = ?',
                    'question_type' => 'multiple_choice',
                    'points' => 10,
                    'options' => [
                        ['option_text' => '2', 'is_correct' => true],
                        ['option_text' => '3', 'is_correct' => false],
                    ],
                ]],
            ]);

        $quizResponse->assertCreated();
        $createdQuizId = (int) $quizResponse->json('data.id');
        $this->assertDatabaseHas('quizzes', [
            'id' => $createdQuizId,
            'admin_disabled_at' => null,
            'admin_disabled_by' => null,
        ]);
    }
}
