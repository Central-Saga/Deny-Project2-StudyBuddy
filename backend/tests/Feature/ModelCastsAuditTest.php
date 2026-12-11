<?php

namespace Tests\Feature;

use App\Models\Availability;
use App\Models\BuddyConnection;
use App\Models\GroupMember;
use App\Models\IdempotencyKey;
use App\Models\Material;
use App\Models\MaterialReport;
use App\Models\Profile;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\QuizOption;
use App\Models\QuizQuestion;
use App\Models\SessionParticipant;
use App\Models\StudyGroup;
use App\Models\StudySession;
use App\Models\Subject;
use App\Models\TutorAvailability;
use App\Models\TutoringRequest;
use App\Models\TutoringReview;
use App\Models\TutorProfile;
use App\Models\TutorSubject;
use App\Models\User;
use App\Models\UserSubject;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use ReflectionClass;
use Tests\TestCase;

class ModelCastsAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_eloquent_models_define_casts_method_without_legacy_casts_property(): void
    {
        $modelFiles = glob(app_path('Models/*.php')) ?: [];
        sort($modelFiles);

        $this->assertCount(23, $modelFiles);

        foreach ($modelFiles as $file) {
            $className = 'App\\Models\\'.basename($file, '.php');
            $reflection = new ReflectionClass($className);

            $this->assertTrue(
                $reflection->isSubclassOf(Model::class),
                "{$className} harus merupakan turunan Eloquent Model."
            );

            $this->assertTrue(
                $reflection->hasMethod('casts')
                    && $reflection->getMethod('casts')->getDeclaringClass()->getName() === $className,
                "{$className} wajib mendefinisikan method casts() sendiri."
            );

            $hasLegacyCastsProperty = $reflection->hasProperty('casts')
                && $reflection->getProperty('casts')->getDeclaringClass()->getName() === $className;

            $this->assertFalse(
                $hasLegacyCastsProperty,
                "{$className} tidak boleh menyisakan properti legacy \$casts."
            );

            /** @var Model $instance */
            $instance = $reflection->newInstance();
            $this->assertNotEmpty(
                $instance->getCasts(),
                "{$className} harus memiliki pemetaan casts yang tidak kosong."
            );
        }
    }

    public function test_all_models_map_required_migration_column_casts(): void
    {
        $expectedCastsByModel = [
            Availability::class => [
                'user_id' => 'integer',
                'day_of_week' => 'integer',
                'is_recurring' => 'boolean',
            ],
            BuddyConnection::class => [
                'requester_id' => 'integer',
                'receiver_id' => 'integer',
                'status' => 'string',
                'deleted_at' => 'datetime',
            ],
            GroupMember::class => [
                'study_group_id' => 'integer',
                'user_id' => 'integer',
                'role' => 'string',
                'status' => 'string',
                'joined_at' => 'datetime',
            ],
            Material::class => [
                'user_id' => 'integer',
                'file_size' => 'integer',
                'deleted_at' => 'datetime',
            ],
            MaterialReport::class => [
                'material_id' => 'integer',
                'reporter_id' => 'integer',
                'status' => 'string',
                'reviewed_by' => 'integer',
                'reviewed_at' => 'datetime',
            ],
            Profile::class => [
                'user_id' => 'integer',
                'created_at' => 'datetime',
                'updated_at' => 'datetime',
            ],
            Quiz::class => [
                'creator_id' => 'integer',
                'subject_id' => 'integer',
                'duration_minutes' => 'integer',
                'pass_score' => 'integer',
                'max_attempts' => 'integer',
                'is_published' => 'boolean',
                'admin_disabled_at' => 'datetime',
                'admin_disabled_by' => 'integer',
                'admin_disabled_was_published' => 'boolean',
                'deleted_at' => 'datetime',
            ],
            QuizAnswer::class => [
                'quiz_attempt_id' => 'integer',
                'quiz_question_id' => 'integer',
                'quiz_option_id' => 'integer',
                'is_correct' => 'boolean',
                'points_awarded' => 'integer',
            ],
            QuizAttempt::class => [
                'quiz_id' => 'integer',
                'user_id' => 'integer',
                'score' => 'integer',
                'total_points' => 'integer',
                'started_at' => 'datetime',
                'completed_at' => 'datetime',
                'status' => 'string',
            ],
            QuizOption::class => [
                'quiz_question_id' => 'integer',
                'is_correct' => 'boolean',
            ],
            QuizQuestion::class => [
                'quiz_id' => 'integer',
                'question_type' => 'string',
                'points' => 'integer',
                'order' => 'integer',
            ],
            SessionParticipant::class => [
                'study_session_id' => 'integer',
                'user_id' => 'integer',
                'role' => 'string',
                'status' => 'string',
                'joined_at' => 'datetime',
            ],
            StudyGroup::class => [
                'creator_id' => 'integer',
                'subject_id' => 'integer',
                'max_members' => 'integer',
                'is_private' => 'boolean',
                'deleted_at' => 'datetime',
            ],
            StudySession::class => [
                'host_id' => 'integer',
                'study_group_id' => 'integer',
                'subject_id' => 'integer',
                'max_participants' => 'integer',
                'scheduled_at' => 'datetime',
                'duration_minutes' => 'integer',
                'status' => 'string',
                'deleted_at' => 'datetime',
            ],
            Subject::class => [
                'created_at' => 'datetime',
                'updated_at' => 'datetime',
            ],
            TutorAvailability::class => [
                'tutor_profile_id' => 'integer',
                'day_of_week' => 'integer',
                'is_recurring' => 'boolean',
            ],
            TutoringRequest::class => [
                'student_id' => 'integer',
                'tutor_profile_id' => 'integer',
                'subject_id' => 'integer',
                'scheduled_at' => 'datetime',
                'duration_minutes' => 'integer',
                'status' => 'string',
                'session_format' => 'string',
                'deleted_at' => 'datetime',
            ],
            TutoringReview::class => [
                'tutoring_request_id' => 'integer',
                'student_id' => 'integer',
                'tutor_profile_id' => 'integer',
                'rating' => 'integer',
            ],
            TutorProfile::class => [
                'user_id' => 'integer',
                'hourly_rate' => 'decimal:2',
                'is_verified' => 'boolean',
                'status' => 'string',
                'rating_avg' => 'decimal:2',
                'reviews_count' => 'integer',
                'format_online' => 'boolean',
                'format_offline' => 'boolean',
                'verified_by' => 'integer',
                'verified_at' => 'datetime',
            ],
            TutorSubject::class => [
                'tutor_profile_id' => 'integer',
                'subject_id' => 'integer',
                'proficiency_level' => 'string',
            ],
            User::class => [
                'email_verified_at' => 'datetime',
                'password' => 'hashed',
                'skills' => 'array',
                'learning_styles' => 'array',
                'last_active_at' => 'datetime',
                'role' => 'string',
                'account_status' => 'string',
            ],
            UserSubject::class => [
                'user_id' => 'integer',
                'subject_id' => 'integer',
                'proficiency_level' => 'string',
                'type' => 'string',
            ],
            IdempotencyKey::class => [
                'user_id' => 'integer',
                'status_code' => 'integer',
                'response_body' => 'array',
                'expires_at' => 'datetime',
            ],
        ];

        $this->assertCount(23, $expectedCastsByModel);

        foreach ($expectedCastsByModel as $modelClass => $expectedCasts) {
            /** @var Model $model */
            $model = new $modelClass;
            $actualCasts = $model->getCasts();

            foreach ($expectedCasts as $column => $expectedType) {
                $this->assertArrayHasKey(
                    $column,
                    $actualCasts,
                    "{$modelClass} harus memetakan cast untuk kolom {$column}."
                );
                $this->assertSame(
                    $expectedType,
                    $actualCasts[$column],
                    "{$modelClass}::{$column} harus memiliki cast {$expectedType}."
                );
            }
        }
    }

    public function test_runtime_casts_produce_expected_php_types_after_database_reload(): void
    {
        $user = User::factory()->create([
            'password' => 'SecretPass123!',
            'skills' => ['Laravel', 'PostgreSQL'],
            'learning_styles' => ['Visual', 'Praktik Soal'],
            'last_active_at' => now(),
        ])->fresh();

        $this->assertInstanceOf(User::class, $user);
        $this->assertTrue(Hash::check('SecretPass123!', $user->password));
        $this->assertIsArray($user->skills);
        $this->assertIsArray($user->learning_styles);
        $this->assertInstanceOf(CarbonInterface::class, $user->last_active_at);

        $peer = User::factory()->create();
        $subject = Subject::factory()->create()->fresh();
        $this->assertInstanceOf(CarbonInterface::class, $subject->created_at);

        $profile = Profile::factory()->create(['user_id' => $user->id])->fresh();
        $this->assertIsInt($profile->user_id);
        $this->assertInstanceOf(CarbonInterface::class, $profile->created_at);

        $material = Material::factory()->create([
            'user_id' => $user->id,
            'file_size' => 2048,
        ])->fresh();
        $this->assertIsInt($material->user_id);
        $this->assertIsInt($material->file_size);
        $this->assertSame(2048, $material->file_size);

        $connection = BuddyConnection::factory()->create([
            'requester_id' => $user->id,
            'receiver_id' => $peer->id,
            'status' => 'pending',
        ])->fresh();
        $this->assertIsInt($connection->requester_id);
        $this->assertIsInt($connection->receiver_id);
        $this->assertSame('pending', $connection->status);

        $tutorProfile = TutorProfile::factory()->create([
            'user_id' => $peer->id,
            'hourly_rate' => 50000,
            'rating_avg' => 4.75,
            'reviews_count' => 12,
            'is_verified' => true,
            'format_online' => true,
            'format_offline' => false,
            'verified_by' => $user->id,
            'verified_at' => now(),
        ])->fresh();
        $this->assertSame('50000.00', $tutorProfile->hourly_rate);
        $this->assertSame('4.75', $tutorProfile->rating_avg);
        $this->assertIsInt($tutorProfile->reviews_count);
        $this->assertIsBool($tutorProfile->format_online);
        $this->assertIsBool($tutorProfile->format_offline);
        $this->assertInstanceOf(CarbonInterface::class, $tutorProfile->verified_at);

        $tutorSubject = TutorSubject::factory()->create([
            'tutor_profile_id' => $tutorProfile->id,
            'subject_id' => $subject->id,
            'proficiency_level' => 'advanced',
        ])->fresh();
        $this->assertIsInt($tutorSubject->tutor_profile_id);
        $this->assertIsInt($tutorSubject->subject_id);

        $userSubject = UserSubject::factory()->create([
            'user_id' => $user->id,
            'subject_id' => $subject->id,
            'proficiency_level' => 'intermediate',
            'type' => 'learning',
        ])->fresh();
        $this->assertIsInt($userSubject->user_id);
        $this->assertIsInt($userSubject->subject_id);

        $quiz = Quiz::factory()->create([
            'creator_id' => $user->id,
            'subject_id' => $subject->id,
            'duration_minutes' => 30,
            'pass_score' => 75,
            'max_attempts' => 2,
            'is_published' => true,
        ])->fresh();
        $this->assertIsInt($quiz->duration_minutes);
        $this->assertIsInt($quiz->pass_score);
        $this->assertIsBool($quiz->is_published);

        $question = QuizQuestion::factory()->create([
            'quiz_id' => $quiz->id,
            'points' => 10,
            'order' => 1,
        ])->fresh();
        $this->assertIsInt($question->quiz_id);
        $this->assertIsInt($question->points);
        $this->assertIsInt($question->order);
    }
}
