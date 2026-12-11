<?php

namespace Tests\Feature;

use App\Models\BuddyConnection;
use App\Models\Material;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizOption;
use App\Models\QuizQuestion;
use App\Models\StudyGroup;
use App\Models\StudySession;
use App\Models\Subject;
use App\Models\TutoringRequest;
use App\Models\TutorProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuthorizationRoleMatrixAndIdorAuditTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithRole(string $role, string $accountStatus = 'active'): User
    {
        $user = User::factory()->create();
        $user->role = $role;
        $user->account_status = $accountStatus;
        $user->save();

        return $user->fresh();
    }

    public function test_guest_and_suspended_users_are_blocked_from_protected_and_admin_endpoints(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized()->assertJsonStructure(['message']);
        $this->getJson('/api/v1/groups')->assertUnauthorized();
        $this->getJson('/api/v1/admin/dashboard')->assertUnauthorized();
        $this->getJson('/api/v1/admin/users')->assertUnauthorized();

        $suspendedUser = $this->createUserWithRole('user', 'suspended');

        $this->actingAs($suspendedUser, 'sanctum')
            ->getJson('/api/v1/groups')
            ->assertForbidden()
            ->assertJsonStructure(['message']);

        $this->actingAs($suspendedUser, 'sanctum')
            ->getJson('/api/v1/admin/dashboard')
            ->assertForbidden();
    }

    public function test_role_matrix_enforces_rbac_between_user_and_admin_roles(): void
    {
        $regularUser = $this->createUserWithRole('user');
        $adminUser = $this->createUserWithRole('admin');

        $adminEndpoints = [
            '/api/v1/admin/dashboard',
            '/api/v1/admin/users',
            '/api/v1/admin/groups',
            '/api/v1/admin/tutors',
            '/api/v1/admin/quizzes',
            '/api/v1/admin/material-reports',
        ];

        foreach ($adminEndpoints as $endpoint) {
            $this->actingAs($regularUser, 'sanctum')
                ->getJson($endpoint)
                ->assertForbidden()
                ->assertJsonStructure(['message']);

            $this->actingAs($adminUser, 'sanctum')
                ->getJson($endpoint)
                ->assertOk();
        }
    }

    public function test_user_role_cannot_access_or_mutate_other_users_groups_sessions_and_materials_by_id(): void
    {
        $owner = $this->createUserWithRole('user');
        $intruder = $this->createUserWithRole('user');
        $subject = Subject::factory()->create();

        $group = StudyGroup::factory()->create([
            'creator_id' => $owner->id,
            'subject_id' => $subject->id,
            'is_private' => true,
        ]);

        $session = StudySession::factory()->create([
            'host_id' => $owner->id,
            'study_group_id' => $group->id,
            'subject_id' => $subject->id,
            'status' => 'scheduled',
        ]);

        $material = Material::factory()->create([
            'user_id' => $owner->id,
            'subject' => 'Basis Data',
        ]);

        // Intruder ('user') attempts IDOR on StudyGroup, StudySession, Material -> 403
        $this->actingAs($intruder, 'sanctum')
            ->patchJson("/api/v1/groups/{$group->id}", ['name' => 'Hijacked Group'])
            ->assertForbidden();

        $this->actingAs($intruder, 'sanctum')
            ->deleteJson("/api/v1/groups/{$group->id}")
            ->assertForbidden();

        $this->actingAs($intruder, 'sanctum')
            ->getJson("/api/v1/study-sessions/{$session->id}")
            ->assertForbidden();

        $this->actingAs($intruder, 'sanctum')
            ->patchJson("/api/v1/study-sessions/{$session->id}", ['title' => 'Hijacked Session'])
            ->assertForbidden();

        $this->actingAs($intruder, 'sanctum')
            ->deleteJson("/api/v1/study-sessions/{$session->id}")
            ->assertForbidden();

        $this->actingAs($intruder, 'sanctum')
            ->putJson("/api/v1/materials/{$material->id}", [
                'title' => 'Hijacked Material',
                'subject' => 'Basis Data',
            ])
            ->assertForbidden();

        $this->actingAs($intruder, 'sanctum')
            ->deleteJson("/api/v1/materials/{$material->id}")
            ->assertForbidden();

        // Owner ('user') retains legitimate access
        $this->actingAs($owner, 'sanctum')
            ->patchJson("/api/v1/groups/{$group->id}", ['name' => 'Updated By Owner'])
            ->assertOk();

        $this->assertSame('Updated By Owner', $group->fresh()->name);
    }

    public function test_user_role_cannot_mutate_other_users_quizzes_tutoring_buddies_or_notifications_by_id(): void
    {
        $owner = $this->createUserWithRole('user');
        $tutorUser = $this->createUserWithRole('user');
        $intruder = $this->createUserWithRole('user');
        $subject = Subject::factory()->create();

        $quiz = Quiz::factory()->create([
            'creator_id' => $owner->id,
            'subject_id' => $subject->id,
            'is_published' => true,
        ]);

        $question = QuizQuestion::factory()->create([
            'quiz_id' => $quiz->id,
            'points' => 10,
        ]);

        $option = QuizOption::factory()->create([
            'quiz_question_id' => $question->id,
            'is_correct' => true,
        ]);

        $attempt = QuizAttempt::factory()->create([
            'quiz_id' => $quiz->id,
            'user_id' => $owner->id,
            'status' => 'in_progress',
        ]);

        $tutorProfile = TutorProfile::factory()->create([
            'user_id' => $tutorUser->id,
            'status' => 'active',
        ]);

        $tutoringRequest = TutoringRequest::factory()->create([
            'student_id' => $owner->id,
            'tutor_profile_id' => $tutorProfile->id,
            'subject_id' => $subject->id,
            'status' => 'completed',
        ]);

        $connection = BuddyConnection::factory()->create([
            'requester_id' => $owner->id,
            'receiver_id' => $tutorUser->id,
            'status' => 'pending',
        ]);

        $notificationId = (string) Str::uuid();
        DB::table('notifications')->insert([
            'id' => $notificationId,
            'type' => 'App\\Notifications\\SystemNotification',
            'notifiable_type' => User::class,
            'notifiable_id' => $owner->id,
            'data' => json_encode(['message' => 'Private alert']),
            'read_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Quiz & QuizAttempt IDOR
        $this->actingAs($intruder, 'sanctum')
            ->patchJson("/api/v1/quizzes/{$quiz->id}", ['title' => 'Hijacked Quiz'])
            ->assertForbidden();

        $this->actingAs($intruder, 'sanctum')
            ->deleteJson("/api/v1/quizzes/{$quiz->id}")
            ->assertForbidden();

        $this->actingAs($intruder, 'sanctum')
            ->postJson("/api/v1/quizzes/{$quiz->id}/attempts/{$attempt->id}/submit", [
                'answers' => [
                    ['question_id' => $question->id, 'option_id' => $option->id],
                ],
            ])
            ->assertNotFound();

        // TutoringRequest & TutoringReview IDOR
        $this->actingAs($intruder, 'sanctum')
            ->patchJson("/api/v1/tutoring/requests/{$tutoringRequest->id}/status", [
                'status' => 'cancelled',
            ])
            ->assertForbidden();

        $this->actingAs($intruder, 'sanctum')
            ->postJson("/api/v1/tutoring/requests/{$tutoringRequest->id}/reviews", [
                'rating' => 5,
                'comment' => 'Forged review',
            ])
            ->assertForbidden();

        // BuddyConnection IDOR
        $this->actingAs($intruder, 'sanctum')
            ->patchJson("/api/v1/buddy-connections/{$connection->id}/accept")
            ->assertForbidden();

        $this->actingAs($intruder, 'sanctum')
            ->deleteJson("/api/v1/buddy-connections/{$connection->id}")
            ->assertForbidden();

        // Notification IDOR (scoped per user -> 404 & unread intact)
        $this->actingAs($intruder, 'sanctum')
            ->patchJson("/api/v1/notifications/{$notificationId}/read")
            ->assertNotFound();

        $this->assertNull(
            DB::table('notifications')->where('id', $notificationId)->value('read_at')
        );
    }

    public function test_backend_rejects_client_validation_bypass_payloads_with_422(): void
    {
        $student = $this->createUserWithRole('user');
        $tutorUser = $this->createUserWithRole('user');
        $subject = Subject::factory()->create();

        $tutorProfile = TutorProfile::factory()->create([
            'user_id' => $tutorUser->id,
            'status' => 'active',
        ]);

        $completedRequest = TutoringRequest::factory()->create([
            'student_id' => $student->id,
            'tutor_profile_id' => $tutorProfile->id,
            'subject_id' => $subject->id,
            'status' => 'completed',
        ]);

        // Bypass ReviewModal client validation -> 422
        $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/tutoring/requests/{$completedRequest->id}/reviews", [
                'rating' => 9,
                'comment' => str_repeat('a', 1500),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['rating']);

        // Bypass RequestTutorModal client validation -> 422
        $this->actingAs($student, 'sanctum')
            ->postJson('/api/v1/tutoring/requests', [
                'tutor_profile_id' => $tutorProfile->id,
                'subject_id' => $subject->id,
                'topic' => '',
                'scheduled_at' => now()->subDay()->toISOString(),
                'duration_minutes' => 10,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['topic', 'scheduled_at', 'duration_minutes']);

        // Bypass GroupFormModal client validation -> 422
        $this->actingAs($student, 'sanctum')
            ->postJson('/api/v1/groups', [
                'name' => '',
                'subject_id' => $subject->id,
                'max_members' => 0,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'max_members']);

        // Bypass QuizFormModal client validation -> 422
        $this->actingAs($student, 'sanctum')
            ->postJson('/api/v1/quizzes', [
                'title' => '',
                'subject_id' => $subject->id,
                'duration_minutes' => -5,
                'questions' => [],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'duration_minutes', 'questions']);
    }
}
