<?php

namespace Tests\Feature;

use App\DTOs\CreateGroupDTO;
use App\DTOs\CreateQuizDTO;
use App\DTOs\CreateStudySessionDTO;
use App\DTOs\CreateTutoringRequestDTO;
use App\DTOs\CreateTutoringReviewDTO;
use App\DTOs\UpsertTutorProfileDTO;
use App\Exceptions\DomainInvariantException;
use App\Models\Availability;
use App\Models\GroupMember;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Models\StudyGroup;
use App\Models\StudySession;
use App\Models\Subject;
use App\Models\TutorAvailability;
use App\Models\TutoringRequest;
use App\Models\TutoringReview;
use App\Models\TutorProfile;
use App\Models\User;
use App\Services\GroupService;
use App\Services\QuizService;
use App\Services\StudySessionService;
use App\Services\TutoringReviewService;
use App\Services\TutoringService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DomainBusinessInvariantAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_http_rejects_negative_hourly_rate_on_tutor_profile_across_post_put_and_patch(): void
    {
        $user = User::factory()->create();
        $subject = Subject::factory()->create();

        $payload = [
            'bio' => 'Tutor matematika',
            'hourly_rate' => -50000,
            'subject_ids' => [$subject->id],
            'format_online' => true,
            'format_offline' => false,
            'availability' => [[
                'day_of_week' => 1,
                'start_time' => '09:00',
                'end_time' => '12:00',
            ]],
        ];

        foreach (['postJson', 'putJson', 'patchJson'] as $method) {
            $response = $this
                ->actingAs($user, 'sanctum')
                ->{$method}('/api/v1/tutoring/profile', $payload);

            $response
                ->assertStatus(422)
                ->assertJsonValidationErrors(['hourly_rate']);
        }

        $this->assertDatabaseCount('tutor_profiles', 0);
    }

    public function test_http_rejects_negative_and_zero_max_members_on_study_group_create_and_update(): void
    {
        $user = User::factory()->create();
        $subject = Subject::factory()->create();

        foreach ([-5, 0] as $invalidCapacity) {
            $this
                ->actingAs($user, 'sanctum')
                ->postJson('/api/v1/groups', [
                    'name' => 'Grup Algoritma',
                    'subject_id' => $subject->id,
                    'max_members' => $invalidCapacity,
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['max_members']);
        }

        $this->assertDatabaseCount('study_groups', 0);

        $group = StudyGroup::factory()->create([
            'creator_id' => $user->id,
            'subject_id' => $subject->id,
            'max_members' => 10,
        ]);

        GroupMember::factory()->create([
            'study_group_id' => $group->id,
            'user_id' => $user->id,
            'role' => 'admin',
            'status' => 'accepted',
        ]);

        foreach (['putJson', 'patchJson'] as $method) {
            $this
                ->actingAs($user, 'sanctum')
                ->{$method}("/api/v1/groups/{$group->id}", [
                    'max_members' => -3,
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['max_members']);
        }

        $this->assertDatabaseHas('study_groups', [
            'id' => $group->id,
            'max_members' => 10,
        ]);
    }

    public function test_http_rejects_negative_capacity_and_duration_on_study_session_create_and_update(): void
    {
        $host = User::factory()->create();
        $subject = Subject::factory()->create();
        $group = StudyGroup::factory()->create([
            'creator_id' => $host->id,
            'subject_id' => $subject->id,
            'max_members' => 10,
        ]);

        $this
            ->actingAs($host, 'sanctum')
            ->postJson('/api/v1/study-sessions', [
                'study_group_id' => $group->id,
                'title' => 'Sesi Negatif',
                'max_participants' => -4,
                'scheduled_at' => now()->addDay()->toIso8601String(),
                'duration_minutes' => -60,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['max_participants', 'duration_minutes']);

        $this->assertDatabaseCount('study_sessions', 0);

        $session = StudySession::factory()->create([
            'host_id' => $host->id,
            'study_group_id' => $group->id,
            'subject_id' => $subject->id,
            'max_participants' => 8,
            'duration_minutes' => 60,
            'status' => 'scheduled',
        ]);

        foreach (['putJson', 'patchJson'] as $method) {
            $this
                ->actingAs($host, 'sanctum')
                ->{$method}("/api/v1/study-sessions/{$session->id}", [
                    'max_participants' => 0,
                    'duration_minutes' => 0,
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['max_participants', 'duration_minutes']);
        }

        $this->assertDatabaseHas('study_sessions', [
            'id' => $session->id,
            'max_participants' => 8,
            'duration_minutes' => 60,
        ]);
    }

    public function test_http_rejects_negative_duration_on_tutoring_request_and_session_update(): void
    {
        $tutor = User::factory()->create();
        $student = User::factory()->create();
        $subject = Subject::factory()->create();
        $profile = TutorProfile::factory()->create([
            'user_id' => $tutor->id,
            'hourly_rate' => 50000,
            'status' => 'active',
        ]);

        $this
            ->actingAs($student, 'sanctum')
            ->postJson('/api/v1/tutoring/requests', [
                'tutor_profile_id' => $profile->id,
                'subject_id' => $subject->id,
                'topic' => 'Kalkulus Dasar',
                'scheduled_at' => now()->addDays(2)->format('Y-m-d H:i:s'),
                'duration_minutes' => -30,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['duration_minutes']);

        $this->assertDatabaseCount('tutoring_requests', 0);

        $tutoringRequest = TutoringRequest::factory()->create([
            'student_id' => $student->id,
            'tutor_profile_id' => $profile->id,
            'subject_id' => $subject->id,
            'duration_minutes' => 60,
            'status' => 'accepted',
        ]);

        foreach (['putJson', 'patchJson'] as $method) {
            $this
                ->actingAs($tutor, 'sanctum')
                ->{$method}("/api/v1/tutoring/requests/{$tutoringRequest->id}/session", [
                    'scheduled_at' => now()->addDays(3)->format('Y-m-d H:i:s'),
                    'duration_minutes' => -45,
                    'session_format' => 'online',
                    'meeting_link' => 'https://meet.example.com/room-1',
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['duration_minutes']);
        }

        $this->assertDatabaseHas('tutoring_requests', [
            'id' => $tutoringRequest->id,
            'duration_minutes' => 60,
        ]);
    }

    public function test_http_rejects_negative_metrics_on_quiz_create_and_update(): void
    {
        $creator = User::factory()->create();
        $subject = Subject::factory()->create();

        $this
            ->actingAs($creator, 'sanctum')
            ->postJson('/api/v1/quizzes', [
                'subject_id' => $subject->id,
                'title' => 'Kuis Negatif',
                'duration_minutes' => -15,
                'max_attempts' => -1,
                'pass_score' => -10,
                'questions' => [[
                    'question_text' => '2 + 2 = ?',
                    'question_type' => 'multiple_choice',
                    'points' => -5,
                    'options' => [
                        ['option_text' => '4', 'is_correct' => true],
                        ['option_text' => '5', 'is_correct' => false],
                    ],
                ]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'duration_minutes',
                'max_attempts',
                'pass_score',
                'questions.0.points',
            ]);

        $this->assertDatabaseCount('quizzes', 0);

        $quiz = Quiz::factory()->create([
            'creator_id' => $creator->id,
            'subject_id' => $subject->id,
            'duration_minutes' => 30,
            'max_attempts' => 3,
            'pass_score' => 70,
        ]);

        foreach (['putJson', 'patchJson'] as $method) {
            $this
                ->actingAs($creator, 'sanctum')
                ->{$method}("/api/v1/quizzes/{$quiz->id}", [
                    'duration_minutes' => 0,
                    'max_attempts' => 0,
                    'pass_score' => -1,
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors([
                    'duration_minutes',
                    'max_attempts',
                    'pass_score',
                ]);
        }

        $this->assertDatabaseHas('quizzes', [
            'id' => $quiz->id,
            'duration_minutes' => 30,
            'max_attempts' => 3,
            'pass_score' => 70,
        ]);
    }

    public function test_http_rejects_negative_review_rating_and_invalid_profile_availability_via_patch(): void
    {
        $tutor = User::factory()->create();
        $student = User::factory()->create();
        $subject = Subject::factory()->create();
        $profile = TutorProfile::factory()->create([
            'user_id' => $tutor->id,
            'status' => 'active',
        ]);
        $tutoringRequest = TutoringRequest::factory()->create([
            'student_id' => $student->id,
            'tutor_profile_id' => $profile->id,
            'subject_id' => $subject->id,
            'status' => 'completed',
        ]);

        foreach ([-1, 0, 6] as $invalidRating) {
            $this
                ->actingAs($student, 'sanctum')
                ->postJson("/api/v1/tutoring/requests/{$tutoringRequest->id}/reviews", [
                    'rating' => $invalidRating,
                    'comment' => 'Ulasan tidak valid',
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['rating']);
        }

        $this->assertDatabaseCount('tutoring_reviews', 0);

        $this
            ->actingAs($student, 'sanctum')
            ->patchJson('/api/v1/profile', [
                'availabilities' => [[
                    'day_of_week' => 1,
                    'start_time' => '15:00',
                    'end_time' => '14:00',
                ]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['availabilities.0.end_time']);
    }

    public function test_domain_models_reject_invalid_invariants_without_persisting_rows(): void
    {
        $user = User::factory()->create();
        $tutor = User::factory()->create();
        $subject = Subject::factory()->create();

        $this->assertThrowsDomainInvariant(
            fn () => TutorProfile::create([
                'user_id' => $tutor->id,
                'hourly_rate' => -10000,
                'status' => 'active',
            ]),
            'hourly_rate'
        );
        $this->assertDatabaseCount('tutor_profiles', 0);

        $this->assertThrowsDomainInvariant(
            fn () => StudyGroup::create([
                'creator_id' => $user->id,
                'subject_id' => $subject->id,
                'name' => 'Grup Ilegal',
                'slug' => 'grup-ilegal',
                'max_members' => -5,
            ]),
            'max_members'
        );
        $this->assertDatabaseCount('study_groups', 0);

        $validGroup = StudyGroup::factory()->create([
            'creator_id' => $user->id,
            'subject_id' => $subject->id,
        ]);

        $this->assertThrowsDomainInvariant(
            fn () => StudySession::create([
                'host_id' => $user->id,
                'study_group_id' => $validGroup->id,
                'subject_id' => $subject->id,
                'title' => 'Sesi Ilegal',
                'max_participants' => -2,
                'scheduled_at' => now()->addDay(),
                'duration_minutes' => -30,
                'status' => 'scheduled',
            ]),
            'max_participants'
        );
        $this->assertDatabaseCount('study_sessions', 0);

        $validProfile = TutorProfile::factory()->create([
            'user_id' => $tutor->id,
            'hourly_rate' => 25000,
        ]);

        $this->assertThrowsDomainInvariant(
            fn () => TutorAvailability::create([
                'tutor_profile_id' => $validProfile->id,
                'day_of_week' => 1,
                'start_time' => '14:00:00',
                'end_time' => '13:00:00',
            ]),
            'end_time'
        );
        $this->assertDatabaseCount('tutor_availabilities', 0);

        $this->assertThrowsDomainInvariant(
            fn () => Availability::create([
                'user_id' => $user->id,
                'day_of_week' => 8,
                'start_time' => '09:00:00',
                'end_time' => '11:00:00',
            ]),
            'day_of_week'
        );
        $this->assertDatabaseCount('availabilities', 0);

        $this->assertThrowsDomainInvariant(
            fn () => TutoringRequest::create([
                'student_id' => $user->id,
                'tutor_profile_id' => $validProfile->id,
                'subject_id' => $subject->id,
                'topic' => 'Aljabar',
                'scheduled_at' => now()->addDay(),
                'duration_minutes' => -15,
                'status' => 'pending',
            ]),
            'duration_minutes'
        );
        $this->assertDatabaseCount('tutoring_requests', 0);

        $completedRequest = TutoringRequest::factory()->create([
            'student_id' => $user->id,
            'tutor_profile_id' => $validProfile->id,
            'subject_id' => $subject->id,
            'status' => 'completed',
        ]);

        $this->assertThrowsDomainInvariant(
            function () use ($completedRequest): void {
                $completedRequest->status = 'accepted';
                $completedRequest->save();
            },
            'status'
        );
        $this->assertDatabaseHas('tutoring_requests', [
            'id' => $completedRequest->id,
            'status' => 'completed',
        ]);

        $this->assertThrowsDomainInvariant(
            fn () => TutoringReview::create([
                'tutoring_request_id' => $completedRequest->id,
                'student_id' => $user->id,
                'tutor_profile_id' => $validProfile->id,
                'rating' => -1,
            ]),
            'rating'
        );
        $this->assertDatabaseCount('tutoring_reviews', 0);

        $this->assertThrowsDomainInvariant(
            fn () => Quiz::create([
                'creator_id' => $user->id,
                'subject_id' => $subject->id,
                'title' => 'Kuis Ilegal',
                'slug' => 'kuis-ilegal',
                'duration_minutes' => -10,
                'max_attempts' => 0,
                'pass_score' => -5,
            ]),
            'duration_minutes'
        );
        $this->assertDatabaseCount('quizzes', 0);

        $validQuiz = Quiz::factory()->create([
            'creator_id' => $user->id,
            'subject_id' => $subject->id,
        ]);

        $this->assertThrowsDomainInvariant(
            fn () => QuizQuestion::create([
                'quiz_id' => $validQuiz->id,
                'question_text' => 'Soal poin negatif',
                'question_type' => 'multiple_choice',
                'points' => -5,
                'order' => 1,
            ]),
            'points'
        );
        $this->assertDatabaseCount('quiz_questions', 0);

        $this->assertThrowsDomainInvariant(
            fn () => QuizAttempt::create([
                'quiz_id' => $validQuiz->id,
                'user_id' => $user->id,
                'score' => -20,
                'total_points' => 10,
                'started_at' => now(),
                'completed_at' => now()->subMinutes(5),
                'status' => 'completed',
            ]),
            'score'
        );
        $this->assertDatabaseCount('quiz_attempts', 0);
    }

    public function test_domain_services_reject_invalid_invariants_when_called_directly(): void
    {
        $user = User::factory()->create();
        $tutor = User::factory()->create();
        $subject = Subject::factory()->create();

        $groupService = app(GroupService::class);
        $this->assertThrowsDomainInvariant(
            fn () => $groupService->create(CreateGroupDTO::fromArray([
                'subject_id' => $subject->id,
                'name' => 'Grup Service Negatif',
                'max_members' => -10,
            ]), $user),
            'max_members'
        );
        $this->assertDatabaseCount('study_groups', 0);

        $group = StudyGroup::factory()->create([
            'creator_id' => $user->id,
            'subject_id' => $subject->id,
        ]);

        $sessionService = app(StudySessionService::class);
        $this->assertThrowsDomainInvariant(
            fn () => $sessionService->create(CreateStudySessionDTO::fromArray([
                'study_group_id' => $group->id,
                'title' => 'Sesi Service Negatif',
                'max_participants' => -5,
                'scheduled_at' => now()->addDay()->toDateTimeString(),
                'duration_minutes' => -30,
            ]), $user),
            'max_participants'
        );
        $this->assertDatabaseCount('study_sessions', 0);

        $tutoringService = app(TutoringService::class);
        $this->assertThrowsDomainInvariant(
            fn () => $tutoringService->saveProfile($tutor->id, UpsertTutorProfileDTO::fromArray([
                'bio' => 'Tutor tarif negatif',
                'hourly_rate' => -25000,
                'subject_ids' => [$subject->id],
                'format_online' => true,
                'format_offline' => false,
                'availability' => [[
                    'day_of_week' => 1,
                    'start_time' => '09:00',
                    'end_time' => '12:00',
                ]],
            ])),
            'hourly_rate'
        );
        $this->assertDatabaseCount('tutor_profiles', 0);

        $profile = TutorProfile::factory()->create([
            'user_id' => $tutor->id,
            'hourly_rate' => 0,
            'status' => 'active',
        ]);

        $this->assertThrowsDomainInvariant(
            fn () => $tutoringService->createRequest($user->id, CreateTutoringRequestDTO::fromArray([
                'tutor_profile_id' => $profile->id,
                'subject_id' => $subject->id,
                'topic' => 'Struktur Data',
                'scheduled_at' => now()->addDay()->toDateTimeString(),
                'duration_minutes' => -60,
            ])),
            'duration_minutes'
        );
        $this->assertDatabaseCount('tutoring_requests', 0);

        $completedRequest = TutoringRequest::factory()->create([
            'student_id' => $user->id,
            'tutor_profile_id' => $profile->id,
            'subject_id' => $subject->id,
            'status' => 'completed',
        ]);

        $reviewService = app(TutoringReviewService::class);
        $this->assertThrowsDomainInvariant(
            fn () => $reviewService->createReview($completedRequest, $user->id, CreateTutoringReviewDTO::fromArray([
                'rating' => -2,
                'comment' => 'Tidak valid',
            ])),
            'rating'
        );
        $this->assertDatabaseCount('tutoring_reviews', 0);

        $quizService = app(QuizService::class);
        $this->assertThrowsDomainInvariant(
            fn () => $quizService->create(CreateQuizDTO::fromArray([
                'subject_id' => $subject->id,
                'title' => 'Kuis Service Negatif',
                'duration_minutes' => -5,
                'max_attempts' => 0,
                'pass_score' => -10,
                'questions' => [[
                    'question_text' => '1 + 1 = ?',
                    'question_type' => 'multiple_choice',
                    'points' => -1,
                    'options' => [
                        ['option_text' => '2', 'is_correct' => true],
                        ['option_text' => '3', 'is_correct' => false],
                    ],
                ]],
            ]), $user->id),
            'duration_minutes'
        );
        $this->assertDatabaseCount('quizzes', 0);
    }

    private function assertThrowsDomainInvariant(callable $callback, string $expectedField): void
    {
        try {
            $callback();
            $this->fail("Expected DomainInvariantException for field [{$expectedField}], but no exception was thrown.");
        } catch (DomainInvariantException $exception) {
            $this->assertSame(422, $exception->status());
            $this->assertArrayHasKey($expectedField, $exception->errors());
        }
    }
}
