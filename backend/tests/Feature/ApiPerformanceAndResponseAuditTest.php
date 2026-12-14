<?php

namespace Tests\Feature;

use App\Http\Resources\BuddyConnectionResource;
use App\Http\Resources\GroupMemberResource;
use App\Http\Resources\MaterialReportResource;
use App\Http\Resources\MaterialResource;
use App\Http\Resources\SessionParticipantResource;
use App\Http\Resources\StudyGroupResource;
use App\Http\Resources\StudySessionResource;
use App\Http\Resources\TutoringReviewResource;
use App\Http\Resources\UserResource;
use App\Models\BuddyConnection;
use App\Models\GroupMember;
use App\Models\Material;
use App\Models\MaterialReport;
use App\Models\Quiz;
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
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ApiPerformanceAndResponseAuditTest extends TestCase
{
    use RefreshDatabase;

    private function countQueries(callable $callback): int
    {
        $count = 0;

        DB::listen(function () use (&$count): void {
            $count++;
        });

        $callback();

        return $count;
    }

    private function createUser(string $role = User::ROLE_USER): User
    {
        $user = User::factory()->create();
        $user->role = $role;
        $user->account_status = User::STATUS_ACTIVE;
        $user->save();

        return $user;
    }

    private function seedDataset(User $user, int $rows): Subject
    {
        $subject = Subject::firstOrCreate(
            ['code' => 'IF213'],
            ['name' => 'Rekayasa Performa', 'slug' => 'rekayasa-performa']
        );

        $tutorUser = $this->createUser(User::ROLE_USER);
        $tutorProfile = TutorProfile::create([
            'user_id' => $tutorUser->id,
            'bio' => 'Tutor performa backend',
            'hourly_rate' => 50000,
            'format_online' => true,
            'format_offline' => false,
            'status' => 'active',
        ]);
        $tutorProfile->subjects()->create(['subject_id' => $subject->id]);
        TutorAvailability::create([
            'tutor_profile_id' => $tutorProfile->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '12:00',
            'is_active' => true,
        ]);

        for ($i = 1; $i <= $rows; $i++) {
            $group = StudyGroup::create([
                'creator_id' => $user->id,
                'subject_id' => $subject->id,
                'name' => "Grup Audit {$i}",
                'slug' => 'grup-audit-'.$i.'-'.Str::lower(Str::random(6)),
                'description' => "Deskripsi grup {$i}",
                'max_members' => 20,
                'is_private' => false,
            ]);

            $member = new GroupMember([
                'study_group_id' => $group->id,
                'user_id' => $user->id,
                'status' => 'accepted',
                'joined_at' => now(),
            ]);
            $member->role = 'admin';
            $member->save();

            $session = StudySession::create([
                'host_id' => $user->id,
                'study_group_id' => $group->id,
                'subject_id' => $subject->id,
                'title' => "Sesi Audit {$i}",
                'description' => "Deskripsi sesi {$i}",
                'meeting_link' => 'https://meet.example.com/sesi-'.$i,
                'max_participants' => 20,
                'scheduled_at' => now()->addDays($i),
                'duration_minutes' => 60,
                'status' => 'scheduled',
            ]);

            $participant = new SessionParticipant([
                'study_session_id' => $session->id,
                'user_id' => $user->id,
                'status' => 'accepted',
                'joined_at' => now(),
            ]);
            $participant->role = 'host';
            $participant->save();

            $material = Material::create([
                'user_id' => $user->id,
                'title' => "Materi Audit {$i}",
                'description' => "Deskripsi materi {$i}",
                'subject' => $subject->name,
                'file_path' => "materials/audit-{$i}.pdf",
                'file_type' => 'pdf',
                'file_size' => 1024,
            ]);

            MaterialReport::create([
                'material_id' => $material->id,
                'reporter_id' => $tutorUser->id,
                'reason' => "Laporan audit valid ke-{$i} untuk pengujian.",
                'status' => 'pending',
            ]);

            $quiz = Quiz::create([
                'creator_id' => $user->id,
                'subject_id' => $subject->id,
                'title' => "Kuis Audit {$i}",
                'slug' => 'kuis-audit-'.$i.'-'.Str::lower(Str::random(6)),
                'description' => "Deskripsi kuis {$i}",
                'duration_minutes' => 30,
                'pass_score' => 70,
                'max_attempts' => 3,
                'is_published' => true,
            ]);

            $question = QuizQuestion::create([
                'quiz_id' => $quiz->id,
                'question_text' => "Pertanyaan {$i}?",
                'question_type' => 'multiple_choice',
                'points' => 10,
                'order' => 1,
            ]);

            QuizOption::create([
                'quiz_question_id' => $question->id,
                'option_text' => 'Jawaban benar',
                'is_correct' => true,
            ]);

            TutoringRequest::create([
                'student_id' => $user->id,
                'tutor_profile_id' => $tutorProfile->id,
                'subject_id' => $subject->id,
                'topic' => "Topik Audit {$i}",
                'scheduled_at' => now()->addDays($i),
                'duration_minutes' => 60,
                'status' => 'pending',
            ]);

            DB::table('notifications')->insert([
                'id' => (string) Str::uuid(),
                'type' => 'audit.notification',
                'notifiable_type' => User::class,
                'notifiable_id' => $user->id,
                'data' => json_encode(['title' => "Notif {$i}", 'message' => "Pesan {$i}"]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $subject;
    }

    public function test_all_primary_api_endpoints_execute_at_most_ten_queries_and_avoid_n_plus_one(): void
    {
        $user = $this->createUser(User::ROLE_USER);
        $admin = $this->createUser(User::ROLE_ADMIN);

        $this->seedDataset($user, 2);

        $groupsQueryAt2 = $this->countQueries(function () use ($user): void {
            $this->actingAs($user, 'sanctum')->getJson('/api/v1/groups')->assertOk();
        });
        $materialsQueryAt2 = $this->countQueries(function () use ($user): void {
            $this->actingAs($user, 'sanctum')->getJson('/api/v1/materials')->assertOk();
        });

        $this->seedDataset($user, 10);

        $groupsQueryAt12 = $this->countQueries(function () use ($user): void {
            $this->actingAs($user, 'sanctum')->getJson('/api/v1/groups')->assertOk();
        });
        $materialsQueryAt12 = $this->countQueries(function () use ($user): void {
            $this->actingAs($user, 'sanctum')->getJson('/api/v1/materials')->assertOk();
        });

        $this->assertSame($groupsQueryAt2, $groupsQueryAt12, 'GET /api/v1/groups must be O(1) without N+1.');
        $this->assertSame($materialsQueryAt2, $materialsQueryAt12, 'GET /api/v1/materials must be O(1) without N+1.');

        $userEndpoints = [
            '/api/v1/groups',
            '/api/v1/study-sessions',
            '/api/v1/materials',
            '/api/v1/quizzes',
            '/api/v1/tutoring/tutors',
            '/api/v1/tutoring/requests',
            '/api/v1/notifications',
            '/api/v1/subjects',
        ];

        foreach ($userEndpoints as $endpoint) {
            $queries = $this->countQueries(function () use ($user, $endpoint): void {
                $this->actingAs($user, 'sanctum')->getJson($endpoint)->assertOk();
            });

            $this->assertLessThanOrEqual(
                10,
                $queries,
                "Endpoint {$endpoint} executed {$queries} queries (budget <= 10)."
            );
        }

        $adminEndpoints = [
            '/api/v1/admin/dashboard',
            '/api/v1/admin/users',
            '/api/v1/admin/tutors',
            '/api/v1/admin/groups',
            '/api/v1/admin/quizzes',
            '/api/v1/admin/material-reports',
        ];

        foreach ($adminEndpoints as $endpoint) {
            $queries = $this->countQueries(function () use ($admin, $endpoint): void {
                $this->actingAs($admin, 'sanctum')->getJson($endpoint)->assertOk();
            });

            $this->assertLessThanOrEqual(
                10,
                $queries,
                "Admin endpoint {$endpoint} executed {$queries} queries (budget <= 10)."
            );
        }
    }

    public function test_prevent_lazy_loading_is_enabled_and_all_json_resources_avoid_lazy_loading(): void
    {
        $this->assertTrue(Model::preventsLazyLoading());

        $user = $this->createUser(User::ROLE_USER);
        $other = $this->createUser(User::ROLE_USER);
        $subject = $this->seedDataset($user, 1);

        $request = Request::create('/api/v1/groups', 'GET');
        $request->setUserResolver(fn () => $user);

        $freshUser = User::query()->findOrFail($user->id);
        $freshGroup = StudyGroup::query()->firstOrFail();
        $freshMember = GroupMember::query()->firstOrFail();
        $freshSession = StudySession::query()->firstOrFail();
        $freshParticipant = SessionParticipant::query()->firstOrFail();
        $freshMaterial = Material::query()->firstOrFail();
        $freshReport = MaterialReport::query()->firstOrFail();

        $connection = BuddyConnection::create([
            'requester_id' => $user->id,
            'receiver_id' => $other->id,
            'status' => 'pending',
        ]);
        $freshConnection = BuddyConnection::query()->findOrFail($connection->id);

        $tutoringRequest = TutoringRequest::query()->firstOrFail();
        $review = TutoringReview::create([
            'tutoring_request_id' => $tutoringRequest->id,
            'student_id' => $user->id,
            'tutor_profile_id' => $tutoringRequest->tutor_profile_id,
            'rating' => 5,
            'comment' => 'Sangat membantu',
        ]);
        $freshReview = TutoringReview::query()->findOrFail($review->id);

        $this->assertIsArray((new UserResource($freshUser))->resolve($request));
        $this->assertIsArray((new StudyGroupResource($freshGroup))->resolve($request));
        $this->assertIsArray((new GroupMemberResource($freshMember))->resolve($request));
        $this->assertIsArray((new StudySessionResource($freshSession))->resolve($request));
        $this->assertIsArray((new SessionParticipantResource($freshParticipant))->resolve($request));
        $this->assertIsArray((new MaterialResource($freshMaterial))->resolve($request));
        $this->assertIsArray((new MaterialReportResource($freshReport))->resolve($request));
        $this->assertIsArray((new BuddyConnectionResource($freshConnection))->resolve($request));
        $this->assertIsArray((new TutoringReviewResource($freshReview))->resolve($request));
        $this->assertSame('IF213', $subject->code);
    }

    public function test_crud_endpoints_return_consistent_http_status_code_matrix(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $user = $this->createUser(User::ROLE_USER);
        $subject = Subject::firstOrCreate(
            ['code' => 'IF214'],
            ['name' => 'Basis Data', 'slug' => 'basis-data-audit']
        );

        // Unauthenticated -> 401
        foreach (['/api/v1/groups', '/api/v1/study-sessions', '/api/v1/materials', '/api/v1/quizzes'] as $endpoint) {
            $this->getJson($endpoint)->assertStatus(401);
        }

        // Groups matrix: GET list 200, GET missing 404, POST invalid 422, DELETE missing 404, POST valid 201
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/groups')->assertStatus(200);
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/groups/999999')->assertStatus(404);
        $this->actingAs($user, 'sanctum')->postJson('/api/v1/groups', ['max_members' => -5])->assertStatus(422);
        $this->actingAs($user, 'sanctum')->deleteJson('/api/v1/groups/999999')->assertStatus(404);

        $createdGroup = $this->actingAs($user, 'sanctum')->postJson('/api/v1/groups', [
            'name' => 'Grup Matriks Status',
            'subject_id' => $subject->id,
            'description' => 'Testing status code',
            'max_members' => 10,
            'is_private' => false,
        ])->assertStatus(201);
        $groupId = (int) $createdGroup->json('data.id');

        // Study Sessions matrix
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/study-sessions')->assertStatus(200);
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/study-sessions/999999')->assertStatus(404);
        $this->actingAs($user, 'sanctum')->postJson('/api/v1/study-sessions', ['duration_minutes' => -10])->assertStatus(422);
        $this->actingAs($user, 'sanctum')->deleteJson('/api/v1/study-sessions/999999')->assertStatus(404);
        $this->actingAs($user, 'sanctum')->postJson('/api/v1/study-sessions', [
            'study_group_id' => $groupId,
            'subject_id' => $subject->id,
            'title' => 'Sesi Matriks Status',
            'scheduled_at' => now()->addDays(2)->format('Y-m-d H:i:s'),
            'duration_minutes' => 60,
            'max_participants' => 10,
        ])->assertStatus(201);

        // Materials matrix
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/materials')->assertStatus(200);
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/materials/999999')->assertStatus(404);
        $this->actingAs($user, 'sanctum')->postJson('/api/v1/materials', [])->assertStatus(422);
        $this->actingAs($user, 'sanctum')->deleteJson('/api/v1/materials/999999')->assertStatus(404);
        $this->actingAs($user, 'sanctum')->post('/api/v1/materials', [
            'title' => 'Materi Matriks Status',
            'subject' => 'Basis Data',
            'description' => 'Catatan ringkas',
            'file' => UploadedFile::fake()->create('catatan.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertStatus(201);

        // Quizzes matrix
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/quizzes')->assertStatus(200);
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/quizzes/999999')->assertStatus(404);
        $this->actingAs($user, 'sanctum')->postJson('/api/v1/quizzes', ['duration_minutes' => -5])->assertStatus(422);
        $this->actingAs($user, 'sanctum')->deleteJson('/api/v1/quizzes/999999')->assertStatus(404);
        $this->actingAs($user, 'sanctum')->postJson('/api/v1/quizzes', [
            'title' => 'Kuis Matriks Status',
            'subject_id' => $subject->id,
            'duration_minutes' => 20,
            'pass_score' => 70,
            'is_published' => true,
            'questions' => [
                [
                    'question_text' => '1 + 1 = ?',
                    'question_type' => 'multiple_choice',
                    'points' => 10,
                    'options' => [
                        ['option_text' => '2', 'is_correct' => true],
                        ['option_text' => '3', 'is_correct' => false],
                    ],
                ],
            ],
        ])->assertStatus(201);
    }

    public function test_pagination_clamps_per_page_and_safe_filter_sort_never_returns_500(): void
    {
        $user = $this->createUser(User::ROLE_USER);
        $admin = $this->createUser(User::ROLE_ADMIN);
        $this->seedDataset($user, 15);

        $groupsPage = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/groups?per_page=5')
            ->assertOk();
        $this->assertCount(5, $groupsPage->json('data'));
        $this->assertSame(5, $groupsPage->json('meta.per_page'));

        $groupsClamped = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/groups?per_page=9999')
            ->assertOk();
        $this->assertLessThanOrEqual(100, (int) $groupsClamped->json('meta.per_page'));

        $materialsPage = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/materials?per_page=5&sort=invalid_column;DROP&direction=sideways')
            ->assertOk();
        $this->assertCount(5, $materialsPage->json('data'));
        $this->assertSame(5, $materialsPage->json('pagination.per_page'));

        $materialsClamped = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/materials?per_page=9999')
            ->assertOk();
        $this->assertLessThanOrEqual(100, (int) $materialsClamped->json('pagination.per_page'));

        $adminUsersPage = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/users?per_page=5')
            ->assertOk();
        $this->assertSame(5, $adminUsersPage->json('meta.per_page'));

        $adminUsersClamped = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/users?per_page=9999')
            ->assertOk();
        $this->assertLessThanOrEqual(100, (int) $adminUsersClamped->json('meta.per_page'));

        $notificationsPage = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/notifications?per_page=5')
            ->assertOk();
        $this->assertCount(5, $notificationsPage->json('notifications'));
    }
}
