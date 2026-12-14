<?php

namespace Tests\Feature;

use App\Models\Availability;
use App\Models\BuddyConnection;
use App\Models\GroupMember;
use App\Models\Material;
use App\Models\SessionParticipant;
use App\Models\StudyGroup;
use App\Models\StudySession;
use App\Models\Subject;
use App\Models\TutoringRequest;
use App\Models\TutorProfile;
use App\Models\User;
use App\Models\UserSubject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StudyBuddyApiTest extends TestCase
{
    use RefreshDatabase;

    private function createSubject(): Subject
    {
        return Subject::factory()->create();
    }

    private function createGroup(User $user): StudyGroup
    {
        $factory = StudyGroup::factory()
            ->withCreatorAsAdmin()
            ->for($user, 'creator');

        return $factory->create();
    }

    private function createStudySession(
        User $creator,
        StudyGroup $group
    ): int {
        $response = $this
            ->actingAs($creator, 'sanctum')
            ->postJson('/api/v1/study-sessions', [
                'study_group_id' => $group->id,
                'title' => 'Session Participant Test',
                'description' => 'Session untuk pengujian participant.',
                'meeting_link' => 'https://meet.google.com/session-participant-test',
                'max_participants' => 10,
                'scheduled_at' => '2030-01-20 19:00:00',
                'duration_minutes' => 60,
            ]);

        $response->assertCreated();

        return (int) $response->json('data.id');
    }

    public function test_user_can_register(): void
    {
        $response = $this->postJson('/api/v1/register', [
            'name' => 'Test Register User',
            'email' => 'register@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('message', 'Registrasi berhasil')
            ->assertJsonStructure([
                'user',
            ])
            ->assertJsonMissingPath('access_token')
            ->assertCookie((string) config('sanctum.cookie_name', 'studybuddy_auth_token'));

        $this->assertDatabaseHas('users', [
            'email' => 'register@example.com',
            'name' => 'Test Register User',
        ]);
    }

    public function test_user_can_login(): void
    {
        $user = User::factory()->create([
            'email' => 'login@example.com',
            'password' => 'password123',
        ]);

        $response = $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => 'password123',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('message', 'Login berhasil')
            ->assertJsonStructure([
                'user',
            ])
            ->assertJsonMissingPath('access_token')
            ->assertCookie((string) config('sanctum.cookie_name', 'studybuddy_auth_token'));
    }

    public function test_user_can_create_group(): void
    {
        $user = User::factory()->create();
        $subject = $this->createSubject();

        $response = $this
            ->actingAs($user, 'sanctum')
            ->postJson('/api/v1/groups', [
                'name' => 'Group Test API',
                'subject_id' => $subject->id,
                'description' => 'Group untuk pengujian API.',
                'max_members' => 10,
                'is_private' => false,
            ]);

        $response
            ->assertCreated()
            ->assertJsonPath('message', 'Grup berhasil dibuat.')
            ->assertJsonPath('data.name', 'Group Test API')
            ->assertJsonPath('data.creator_id', $user->id)
            ->assertJsonStructure([
                'message',
                'data' => [
                    'id',
                    'name',
                    'slug',
                    'creator_id',
                    'subject_id',
                    'members',
                ],
            ]);

        $this->assertDatabaseHas('study_groups', [
            'name' => 'Group Test API',
            'creator_id' => $user->id,
            'subject_id' => $subject->id,
        ]);

        $this->assertDatabaseHas('group_members', [
            'user_id' => $user->id,
            'role' => 'admin',
            'status' => 'accepted',
        ]);
    }

    public function test_group_deletion_soft_deletes_sessions_and_frees_name(): void
    {
        $user = User::factory()->create();
        $subject = $this->createSubject();
        $payload = [
            'name' => 'Soft Delete Group',
            'subject_id' => $subject->id,
            'description' => 'Uji soft delete.',
            'max_members' => 10,
            'is_private' => false,
        ];

        $groupId = $this
            ->actingAs($user, 'sanctum')
            ->postJson('/api/v1/groups', $payload)
            ->assertCreated()
            ->json('data.id');

        $session = StudySession::create([
            'study_group_id' => $groupId,
            'subject_id' => $subject->id,
            'host_id' => $user->id,
            'title' => 'Sesi',
            'max_participants' => 5,
            'scheduled_at' => now()->addDay(),
            'duration_minutes' => 60,
        ]);

        $this
            ->actingAs($user, 'sanctum')
            ->deleteJson("/api/v1/groups/{$groupId}")
            ->assertOk();

        $this->assertSoftDeleted('study_groups', ['id' => $groupId]);
        $this->assertSoftDeleted($session);

        $this
            ->actingAs($user, 'sanctum')
            ->postJson('/api/v1/groups', $payload)
            ->assertCreated();
    }

    public function test_group_creation_rolls_back_when_membership_fails(): void
    {
        $user = User::factory()->create();
        $subject = $this->createSubject();

        $groupName = 'Transaction Rollback Group';

        // Simulasikan kegagalan saat membuat anggota admin.
        GroupMember::creating(function () {
            throw new \RuntimeException(
                'Simulated group membership failure'
            );
        });

        $response = $this
            ->actingAs($user, 'sanctum')
            ->postJson('/api/v1/groups', [
                'name' => $groupName,
                'subject_id' => $subject->id,
                'description' => 'Rollback transaction test.',
                'max_members' => 10,
                'is_private' => false,
            ]);

        $response
            ->assertStatus(500)
            ->assertJsonPath(
                'message',
                'Gagal membuat grup.'
            );

        // Grup tidak boleh tersimpan sebagian.
        $this->assertDatabaseMissing('study_groups', [
            'name' => $groupName,
            'creator_id' => $user->id,
        ]);

        $this->assertDatabaseMissing('group_members', [
            'user_id' => $user->id,
            'role' => 'admin',
        ]);
    }

    public function test_user_can_join_public_group(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();

        $group = $this->createGroup($owner);

        $response = $this
            ->actingAs($member, 'sanctum')
            ->postJson("/api/v1/groups/{$group->id}/toggle-join");

        $response
            ->assertOk()
            ->assertJsonPath('joined', true)
            ->assertJsonPath('status', 'accepted');

        $this->assertDatabaseHas('group_members', [
            'study_group_id' => $group->id,
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'accepted',
        ]);
    }

    public function test_creator_cannot_leave_own_group(): void
    {
        $user = User::factory()->create();

        $group = $this->createGroup($user);

        $response = $this
            ->actingAs($user, 'sanctum')
            ->postJson("/api/v1/groups/{$group->id}/toggle-join");

        $response
            ->assertUnprocessable()
            ->assertJsonPath(
                'message',
                'Creator grup tidak dapat keluar dari grup. Transfer pengelolaan grup terlebih dahulu.'
            );
    }

    public function test_group_creator_can_create_study_session(): void
    {
        $creator = User::factory()->create();

        $group = $this->createGroup($creator);

        $response = $this
            ->actingAs($creator, 'sanctum')
            ->postJson('/api/v1/study-sessions', [
                'study_group_id' => $group->id,
                'title' => 'Test Study Session',
                'description' => 'Session automated test.',
                'meeting_link' => 'https://meet.google.com/test-room',
                'max_participants' => 10,
                'scheduled_at' => '2030-01-15 19:00:00',
                'duration_minutes' => 60,
            ]);

        $response
            ->assertCreated()
            ->assertJsonPath(
                'message',
                'Sesi belajar berhasil dibuat.'
            )
            ->assertJsonPath(
                'data.title',
                'Test Study Session'
            )
            ->assertJsonStructure([
                'message',
                'data' => [
                    'id',
                    'title',
                    'study_group_id',
                    'host_id',
                    'subject_id',
                    'meeting_link',
                    'status',
                ],
            ]);

        $this->assertDatabaseHas('study_sessions', [
            'study_group_id' => $group->id,
            'host_id' => $creator->id,
            'title' => 'Test Study Session',
            'status' => 'scheduled',
        ]);
    }

    public function test_study_session_creation_rolls_back_when_participant_fails(): void
    {
        $creator = User::factory()->create();
        $group = $this->createGroup($creator);

        $sessionTitle = 'Transaction Rollback Session';

        // Simulasikan kegagalan saat membuat participant host.
        SessionParticipant::creating(function () {
            throw new \RuntimeException(
                'Simulated session participant failure'
            );
        });

        $response = $this
            ->actingAs($creator, 'sanctum')
            ->postJson('/api/v1/study-sessions', [
                'study_group_id' => $group->id,
                'title' => $sessionTitle,
                'description' => 'Rollback transaction test.',
                'meeting_link' => 'https://meet.google.com/rollback-test',
                'max_participants' => 10,
                'scheduled_at' => '2030-01-15 19:00:00',
                'duration_minutes' => 60,
            ]);

        $response
            ->assertStatus(500)
            ->assertJsonPath(
                'message',
                'Gagal membuat sesi belajar.'
            );

        // Study Session tidak boleh tersimpan sebagian.
        $this->assertDatabaseMissing('study_sessions', [
            'study_group_id' => $group->id,
            'title' => $sessionTitle,
        ]);

        $this->assertDatabaseMissing('session_participants', [
            'user_id' => $creator->id,
            'role' => 'host',
        ]);
    }

    public function test_regular_group_member_cannot_create_study_session(): void
    {
        $creator = User::factory()->create();
        $member = User::factory()->create();

        $group = $this->createGroup($creator);

        $group->members()->create([
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'accepted',
            'joined_at' => now(),
        ]);

        $response = $this
            ->actingAs($member, 'sanctum')
            ->postJson('/api/v1/study-sessions', [
                'study_group_id' => $group->id,
                'title' => 'Member Session',
                'description' => 'Member biasa tidak boleh membuat sesi.',
                'meeting_link' => 'https://meet.google.com/member-test',
                'max_participants' => 10,
                'scheduled_at' => '2030-01-15 19:00:00',
                'duration_minutes' => 60,
            ]);

        $response
            ->assertForbidden()
            ->assertJsonPath(
                'message',
                'Hanya ketua grup yang dapat membuat sesi belajar.'
            );

        $this->assertDatabaseMissing('study_sessions', [
            'title' => 'Member Session',
        ]);
    }

    public function test_non_member_cannot_create_study_session(): void
    {
        $creator = User::factory()->create();
        $outsider = User::factory()->create();

        $group = $this->createGroup($creator);

        $response = $this
            ->actingAs($outsider, 'sanctum')
            ->postJson('/api/v1/study-sessions', [
                'study_group_id' => $group->id,
                'title' => 'Unauthorized Session',
                'description' => 'Should be rejected.',
                'meeting_link' => 'https://meet.google.com/test-room',
                'max_participants' => 10,
                'scheduled_at' => '2030-01-15 19:00:00',
                'duration_minutes' => 60,
            ]);

        $response
            ->assertForbidden()
            ->assertJsonPath(
                'message',
                'Hanya ketua grup yang dapat membuat sesi belajar.'
            );

        $this->assertDatabaseMissing('study_sessions', [
            'title' => 'Unauthorized Session',
        ]);
    }

    public function test_accepted_group_member_can_join_study_session_and_receive_meeting_link(): void
    {
        $creator = User::factory()->create();
        $member = User::factory()->create();

        $group = $this->createGroup($creator);

        $group->members()->create([
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'accepted',
            'joined_at' => now(),
        ]);

        $sessionId = $this->createStudySession(
            $creator,
            $group
        );

        /*
         * Sebelum join:
         * sesi terlihat karena user anggota grup,
         * tetapi meeting link harus disembunyikan.
         */
        $beforeJoin = $this
            ->actingAs($member, 'sanctum')
            ->getJson('/api/v1/study-sessions');

        $beforeJoin
            ->assertOk()
            ->assertJsonPath('data.0.id', $sessionId)
            ->assertJsonPath('data.0.participants_count', 1)
            ->assertJsonPath('data.0.is_joined', false)
            ->assertJsonPath('data.0.meeting_link', null);

        $joinResponse = $this
            ->actingAs($member, 'sanctum')
            ->postJson(
                "/api/v1/study-sessions/{$sessionId}/join"
            );

        $joinResponse
            ->assertOk()
            ->assertJsonPath(
                'message',
                'Berhasil bergabung ke sesi.'
            );

        $this->assertDatabaseHas('session_participants', [
            'study_session_id' => $sessionId,
            'user_id' => $member->id,
            'role' => 'participant',
            'status' => 'accepted',
        ]);

        /*
         * Setelah join:
         * participant count bertambah dan
         * meeting link baru boleh diberikan.
         */
        $afterJoin = $this
            ->actingAs($member, 'sanctum')
            ->getJson('/api/v1/study-sessions');

        $afterJoin
            ->assertOk()
            ->assertJsonPath('data.0.id', $sessionId)
            ->assertJsonPath('data.0.participants_count', 2)
            ->assertJsonPath('data.0.is_joined', true)
            ->assertJsonPath(
                'data.0.meeting_link',
                'https://meet.google.com/session-participant-test'
            );
    }

    public function test_non_group_member_cannot_join_study_session(): void
    {
        $creator = User::factory()->create();
        $outsider = User::factory()->create();

        $group = $this->createGroup($creator);

        $sessionId = $this->createStudySession(
            $creator,
            $group
        );

        $response = $this
            ->actingAs($outsider, 'sanctum')
            ->postJson(
                "/api/v1/study-sessions/{$sessionId}/join"
            );

        $response
            ->assertForbidden()
            ->assertJsonPath(
                'message',
                'Anda harus menjadi anggota aktif grup terlebih dahulu.'
            );

        $this->assertDatabaseMissing('session_participants', [
            'study_session_id' => $sessionId,
            'user_id' => $outsider->id,
            'status' => 'accepted',
        ]);
    }

    public function test_pending_group_member_cannot_join_study_session(): void
    {
        $creator = User::factory()->create();
        $pendingMember = User::factory()->create();

        $group = $this->createGroup($creator);

        $group->members()->create([
            'user_id' => $pendingMember->id,
            'role' => 'member',
            'status' => 'pending',
            'joined_at' => null,
        ]);

        $sessionId = $this->createStudySession(
            $creator,
            $group
        );

        $response = $this
            ->actingAs($pendingMember, 'sanctum')
            ->postJson(
                "/api/v1/study-sessions/{$sessionId}/join"
            );

        $response
            ->assertForbidden()
            ->assertJsonPath(
                'message',
                'Anda harus menjadi anggota aktif grup terlebih dahulu.'
            );

        $this->assertDatabaseMissing('session_participants', [
            'study_session_id' => $sessionId,
            'user_id' => $pendingMember->id,
            'status' => 'accepted',
        ]);
    }

    public function test_group_member_can_leave_study_session(): void
    {
        $creator = User::factory()->create();
        $member = User::factory()->create();

        $group = $this->createGroup($creator);

        $group->members()->create([
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'accepted',
            'joined_at' => now(),
        ]);

        $sessionId = $this->createStudySession(
            $creator,
            $group
        );

        $this
            ->actingAs($member, 'sanctum')
            ->postJson(
                "/api/v1/study-sessions/{$sessionId}/join"
            )
            ->assertOk();

        $leaveResponse = $this
            ->actingAs($member, 'sanctum')
            ->postJson(
                "/api/v1/study-sessions/{$sessionId}/leave"
            );

        $leaveResponse
            ->assertOk()
            ->assertJsonPath(
                'message',
                'Berhasil keluar dari sesi.'
            );

        $this->assertDatabaseHas('session_participants', [
            'study_session_id' => $sessionId,
            'user_id' => $member->id,
            'status' => 'left',
        ]);

        $afterLeave = $this
            ->actingAs($member, 'sanctum')
            ->getJson('/api/v1/study-sessions');

        $afterLeave
            ->assertOk()
            ->assertJsonPath('data.0.id', $sessionId)
            ->assertJsonPath('data.0.participants_count', 1)
            ->assertJsonPath('data.0.is_joined', false)
            ->assertJsonPath('data.0.meeting_link', null);
    }

    public function test_host_cannot_leave_own_study_session(): void
    {
        $creator = User::factory()->create();

        $group = $this->createGroup($creator);

        $sessionId = $this->createStudySession(
            $creator,
            $group
        );

        $response = $this
            ->actingAs($creator, 'sanctum')
            ->postJson(
                "/api/v1/study-sessions/{$sessionId}/leave"
            );

        $response
            ->assertUnprocessable()
            ->assertJsonPath(
                'message',
                'Host tidak dapat keluar dari sesi. Batalkan sesi jika sudah tidak digunakan.'
            );

        $this->assertDatabaseHas('session_participants', [
            'study_session_id' => $sessionId,
            'user_id' => $creator->id,
            'role' => 'host',
            'status' => 'accepted',
        ]);
    }

    public function test_authenticated_user_can_upload_material(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $user = User::factory()->create();

        $file = UploadedFile::fake()->create(
            'materi-test.pdf',
            100,
            'application/pdf'
        );

        $response = $this
            ->actingAs($user, 'sanctum')
            ->post('/api/v1/materials', [
                'title' => 'Materi Automated Test',
                'description' => 'Materi untuk testing upload.',
                'subject' => 'Basis Data',
                'file' => $file,
            ]);

        $response
            ->assertCreated()
            ->assertJsonPath(
                'message',
                'Materi berhasil diunggah!'
            )
            ->assertJsonStructure([
                'message',
                'material' => [
                    'id',
                    'user_id',
                    'title',
                    'description',
                    'subject',
                    'file_path',
                    'file_type',
                    'file_size',
                ],
            ]);

        $this->assertDatabaseHas('materials', [
            'user_id' => $user->id,
            'title' => 'Materi Automated Test',
            'subject' => 'Basis Data',
            'file_type' => 'pdf',
        ]);

        Storage::disk('local')->assertExists(
            $response->json('material.file_path')
        );
    }

    public function test_material_upload_requires_a_file(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user, 'sanctum')
            ->postJson('/api/v1/materials', [
                'title' => 'Materi Tanpa File',
                'description' => 'Test validation.',
                'subject' => 'Basis Data',
            ]);

        $response->assertUnprocessable();

        $response->assertJsonValidationErrors([
            'file',
        ]);
    }

    public function test_material_owner_can_update_without_replacing_file(): void
    {
        Storage::fake('public');

        $owner = User::factory()->create();

        $file = UploadedFile::fake()->create(
            'materi-lama.pdf',
            100,
            'application/pdf'
        );

        $path = $file->store('materials', 'public');

        $material = Material::create([
            'user_id' => $owner->id,
            'title' => 'Judul Lama',
            'description' => 'Deskripsi lama.',
            'subject' => 'Basis Data',
            'file_path' => $path,
            'file_type' => 'pdf',
            'file_size' => $file->getSize(),
        ]);

        $response = $this
            ->actingAs($owner, 'sanctum')
            ->patchJson(
                "/api/v1/materials/{$material->id}",
                [
                    'title' => 'Judul Baru',
                    'description' => 'Deskripsi baru.',
                    'subject' => 'Pemrograman Web',
                ]
            );

        $response
            ->assertOk()
            ->assertJsonPath(
                'message',
                'Materi berhasil diperbarui.'
            )
            ->assertJsonPath(
                'material.title',
                'Judul Baru'
            )
            ->assertJsonPath(
                'material.subject',
                'Pemrograman Web'
            );

        $this->assertDatabaseHas('materials', [
            'id' => $material->id,
            'user_id' => $owner->id,
            'title' => 'Judul Baru',
            'description' => 'Deskripsi baru.',
            'subject' => 'Pemrograman Web',
            'file_path' => $path,
            'file_type' => 'pdf',
        ]);

        Storage::disk('public')->assertExists($path);
    }

    public function test_material_owner_can_replace_file(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $owner = User::factory()->create();

        $oldFile = UploadedFile::fake()->create(
            'materi-lama.pdf',
            100,
            'application/pdf'
        );

        $oldPath = $oldFile->store('materials', 'public');

        $material = Material::create([
            'user_id' => $owner->id,
            'title' => 'Materi Ganti File',
            'description' => 'Materi sebelum file diganti.',
            'subject' => 'Basis Data',
            'file_path' => $oldPath,
            'file_type' => 'pdf',
            'file_size' => $oldFile->getSize(),
        ]);

        $newFile = UploadedFile::fake()->create(
            'materi-baru.pptx',
            120,
            'application/vnd.openxmlformats-officedocument.presentationml.presentation'
        );

        /*
         * Frontend menggunakan POST + _method=PATCH agar multipart
         * upload tetap kompatibel dengan Laravel.
         */
        $response = $this
            ->actingAs($owner, 'sanctum')
            ->post(
                "/api/v1/materials/{$material->id}",
                [
                    '_method' => 'PATCH',
                    'file' => $newFile,
                ]
            );

        $response
            ->assertOk()
            ->assertJsonPath(
                'message',
                'Materi berhasil diperbarui.'
            )
            ->assertJsonPath(
                'material.file_type',
                'pptx'
            );

        $material->refresh();

        $this->assertNotSame(
            $oldPath,
            $material->file_path
        );

        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('local')->assertExists(
            $material->file_path
        );

        $this->assertDatabaseHas('materials', [
            'id' => $material->id,
            'file_path' => $material->file_path,
            'file_type' => 'pptx',
        ]);
    }

    public function test_non_owner_cannot_update_material(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $material = Material::create([
            'user_id' => $owner->id,
            'title' => 'Materi Milik Owner',
            'description' => 'Tidak boleh diedit user lain.',
            'subject' => 'Basis Data',
            'file_path' => 'materials/owner-material.pdf',
            'file_type' => 'pdf',
            'file_size' => 1024,
        ]);

        $response = $this
            ->actingAs($otherUser, 'sanctum')
            ->patchJson(
                "/api/v1/materials/{$material->id}",
                [
                    'title' => 'Percobaan Edit',
                ]
            );

        $response
            ->assertForbidden()
            ->assertExactJson([
                'message' => 'Anda tidak memiliki akses untuk mengubah materi ini',
            ]);

        $this->assertDatabaseHas('materials', [
            'id' => $material->id,
            'user_id' => $owner->id,
            'title' => 'Materi Milik Owner',
        ]);
    }

    public function test_material_owner_can_delete_material_and_file(): void
    {
        Storage::fake('public');

        $owner = User::factory()->create();

        $file = UploadedFile::fake()->create(
            'materi-hapus.pdf',
            100,
            'application/pdf'
        );

        $path = $file->store('materials', 'public');

        $material = Material::create([
            'user_id' => $owner->id,
            'title' => 'Materi Akan Dihapus',
            'description' => 'Materi untuk delete test.',
            'subject' => 'Basis Data',
            'file_path' => $path,
            'file_type' => 'pdf',
            'file_size' => $file->getSize(),
        ]);

        Storage::disk('public')->assertExists($path);

        $response = $this
            ->actingAs($owner, 'sanctum')
            ->deleteJson(
                "/api/v1/materials/{$material->id}"
            );

        $response
            ->assertOk()
            ->assertJsonPath(
                'message',
                'Materi berhasil dihapus'
            );

        $this->assertSoftDeleted('materials', [
            'id' => $material->id,
        ]);

        Storage::disk('public')->assertMissing($path);
    }

    public function test_non_owner_cannot_delete_material(): void
    {
        Storage::fake('public');

        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $file = UploadedFile::fake()->create(
            'owner-material.pdf',
            100,
            'application/pdf'
        );

        $path = $file->store('materials', 'public');

        $material = Material::create([
            'user_id' => $owner->id,
            'title' => 'Materi Owner',
            'description' => 'Tidak boleh dihapus user lain.',
            'subject' => 'Basis Data',
            'file_path' => $path,
            'file_type' => 'pdf',
            'file_size' => $file->getSize(),
        ]);

        $response = $this
            ->actingAs($otherUser, 'sanctum')
            ->deleteJson(
                "/api/v1/materials/{$material->id}"
            );

        $response
            ->assertForbidden()
            ->assertJsonPath(
                'message',
                'Anda tidak memiliki akses untuk menghapus materi ini'
            );

        $this->assertDatabaseHas('materials', [
            'id' => $material->id,
            'user_id' => $owner->id,
        ]);

        Storage::disk('public')->assertExists($path);
    }

    public function test_authenticated_user_can_report_material(): void
    {
        $owner = User::factory()->create();
        $reporter = User::factory()->create();

        $material = Material::create([
            'user_id' => $owner->id,
            'title' => 'Materi Test Report',
            'description' => 'Materi untuk automated test.',
            'subject' => 'Basis Data',
            'file_path' => 'materials/test-report.pdf',
            'file_type' => 'pdf',
            'file_size' => 1024,
        ]);

        $response = $this
            ->actingAs($reporter, 'sanctum')
            ->postJson(
                "/api/v1/materials/{$material->id}/reports",
                [
                    'reason' => 'Materi ini memiliki informasi yang perlu diperiksa.',
                ]
            );

        $response
            ->assertCreated()
            ->assertJsonPath(
                'message',
                'Laporan materi berhasil dikirim.'
            )
            ->assertJsonPath('data.material_id', $material->id)
            ->assertJsonPath('data.reporter_id', $reporter->id)
            ->assertJsonPath('data.status', 'pending');

        $this->assertDatabaseHas('material_reports', [
            'material_id' => $material->id,
            'reporter_id' => $reporter->id,
            'status' => 'pending',
        ]);
    }

    public function test_duplicate_pending_material_report_is_rejected(): void
    {
        $owner = User::factory()->create();
        $reporter = User::factory()->create();

        $material = Material::create([
            'user_id' => $owner->id,
            'title' => 'Materi Duplicate Report',
            'description' => 'Materi untuk duplicate report test.',
            'subject' => 'Pemrograman Web',
            'file_path' => 'materials/duplicate-report.pdf',
            'file_type' => 'pdf',
            'file_size' => 1024,
        ]);

        $payload = [
            'reason' => 'Materi ini perlu diperiksa oleh moderator.',
        ];

        $this
            ->actingAs($reporter, 'sanctum')
            ->postJson(
                "/api/v1/materials/{$material->id}/reports",
                $payload
            )
            ->assertCreated();

        $response = $this
            ->actingAs($reporter, 'sanctum')
            ->postJson(
                "/api/v1/materials/{$material->id}/reports",
                $payload
            );

        $response
            ->assertUnprocessable()
            ->assertJsonPath(
                'message',
                'Anda sudah memiliki laporan yang masih menunggu review untuk materi ini.'
            );
    }

    public function test_tutoring_review_requires_completed_request(): void
    {
        $student = User::factory()->create();
        $tutor = User::factory()->create();
        $subject = $this->createSubject();

        $profile = TutorProfile::create([
            'user_id' => $tutor->id,
            'bio' => 'Tutor untuk automated test.',
            'hourly_rate' => 0,
            'is_verified' => false,
            'status' => 'active',
            'rating_avg' => 0,
            'reviews_count' => 0,
        ]);

        $tutoringRequest = TutoringRequest::create([
            'student_id' => $student->id,
            'tutor_profile_id' => $profile->id,
            'subject_id' => $subject->id,
            'topic' => 'Belajar Basis Data',
            'notes' => null,
            'scheduled_at' => now()->addDay(),
            'duration_minutes' => 60,
            'status' => 'accepted',
            'meeting_link' => null,
        ]);

        $response = $this
            ->actingAs($student, 'sanctum')
            ->postJson(
                "/api/v1/tutoring/requests/{$tutoringRequest->id}/reviews",
                [
                    'rating' => 5,
                    'comment' => 'Tutor menjelaskan materi dengan baik.',
                ]
            );

        $response
            ->assertUnprocessable()
            ->assertJsonPath(
                'message',
                'Review hanya dapat diberikan setelah sesi tutoring selesai.'
            );
    }

    public function test_student_can_review_completed_tutoring(): void
    {
        $student = User::factory()->create();
        $tutor = User::factory()->create();
        $subject = $this->createSubject();

        $profile = TutorProfile::create([
            'user_id' => $tutor->id,
            'bio' => 'Tutor untuk review test.',
            'hourly_rate' => 0,
            'is_verified' => false,
            'status' => 'active',
            'rating_avg' => 0,
            'reviews_count' => 0,
        ]);

        $tutoringRequest = TutoringRequest::create([
            'student_id' => $student->id,
            'tutor_profile_id' => $profile->id,
            'subject_id' => $subject->id,
            'topic' => 'Belajar Laravel',
            'notes' => null,
            'scheduled_at' => now()->subHour(),
            'duration_minutes' => 60,
            'status' => 'completed',
            'meeting_link' => null,
        ]);

        $response = $this
            ->actingAs($student, 'sanctum')
            ->postJson(
                "/api/v1/tutoring/requests/{$tutoringRequest->id}/reviews",
                [
                    'rating' => 5,
                    'comment' => 'Penjelasannya sangat mudah dipahami.',
                ]
            );

        $response
            ->assertCreated()
            ->assertJsonPath(
                'message',
                'Review tutoring berhasil dikirim.'
            )
            ->assertJsonPath('data.rating', 5)
            ->assertJsonPath(
                'data.tutoring_request_id',
                $tutoringRequest->id
            );

        $this->assertDatabaseHas('tutoring_reviews', [
            'tutoring_request_id' => $tutoringRequest->id,
            'student_id' => $student->id,
            'tutor_profile_id' => $profile->id,
            'rating' => 5,
        ]);

        $profile->refresh();

        $this->assertSame(1, $profile->reviews_count);
        $this->assertSame('5.00', $profile->rating_avg);
    }

    public function test_completed_tutoring_cannot_be_reviewed_twice(): void
    {
        $student = User::factory()->create();
        $tutor = User::factory()->create();
        $subject = $this->createSubject();

        $profile = TutorProfile::create([
            'user_id' => $tutor->id,
            'bio' => 'Tutor duplicate review test.',
            'hourly_rate' => 0,
            'is_verified' => false,
            'status' => 'active',
            'rating_avg' => 0,
            'reviews_count' => 0,
        ]);

        $tutoringRequest = TutoringRequest::create([
            'student_id' => $student->id,
            'tutor_profile_id' => $profile->id,
            'subject_id' => $subject->id,
            'topic' => 'Belajar Algoritma',
            'notes' => null,
            'scheduled_at' => now()->subHour(),
            'duration_minutes' => 60,
            'status' => 'completed',
            'meeting_link' => null,
        ]);

        $payload = [
            'rating' => 4,
            'comment' => 'Sesi tutoring berjalan dengan baik.',
        ];

        $this
            ->actingAs($student, 'sanctum')
            ->postJson(
                "/api/v1/tutoring/requests/{$tutoringRequest->id}/reviews",
                $payload
            )
            ->assertCreated();

        $response = $this
            ->actingAs($student, 'sanctum')
            ->postJson(
                "/api/v1/tutoring/requests/{$tutoringRequest->id}/reviews",
                $payload
            );

        $response
            ->assertUnprocessable()
            ->assertJsonPath(
                'message',
                'Sesi tutoring ini sudah pernah direview.'
            );

        $this->assertDatabaseCount('tutoring_reviews', 1);
    }

    public function test_buddy_directory_requires_authentication(): void
    {
        $this->getJson('/api/v1/buddies')
            ->assertUnauthorized();

        $this->getJson('/api/v1/buddy-connections')
            ->assertUnauthorized();
    }

    public function test_buddy_directory_excludes_current_user_and_can_search(): void
    {
        $currentUser = User::factory()->create([
            'name' => 'Current User',
            'course' => 'Informatika',
        ]);

        $matchedBuddy = User::factory()->create([
            'name' => 'Made Database',
            'course' => 'Basis Data',
            'skills' => ['Diskusi'],
        ]);

        $otherBuddy = User::factory()->create([
            'name' => 'Komang Mobile',
            'course' => 'Mobile Programming',
            'skills' => ['Visual'],
        ]);

        $response = $this
            ->actingAs($currentUser, 'sanctum')
            ->getJson('/api/v1/buddies?search=database');

        $response
            ->assertOk()
            ->assertJsonPath('data.0.id', $matchedBuddy->id)
            ->assertJsonPath('data.0.name', 'Made Database');

        $ids = collect($response->json('data'))
            ->pluck('id')
            ->all();

        $this->assertNotContains(
            $currentUser->id,
            $ids
        );

        $this->assertNotContains(
            $otherBuddy->id,
            $ids
        );
    }

    public function test_buddy_detail_returns_profile_related_groups_and_connection_state(): void
    {
        $currentUser = User::factory()->create();

        $buddy = User::factory()->create([
            'name' => 'Buddy Detail',
            'course' => 'Pemrograman Web',
            'skills' => ['Diskusi'],
        ]);

        $buddy->profile()->create([
            'bio' => 'Belajar Laravel dan React.',
            'university' => 'INSTIKI',
            'major' => 'Informatika',
        ]);

        $group = $this->createGroup($buddy);

        $connection = BuddyConnection::create([
            'requester_id' => $currentUser->id,
            'receiver_id' => $buddy->id,
            'status' => 'accepted',
        ]);

        $response = $this
            ->actingAs($currentUser, 'sanctum')
            ->getJson("/api/v1/buddies/{$buddy->id}");

        $response
            ->assertOk()
            ->assertJsonPath('data.id', $buddy->id)
            ->assertJsonPath('data.name', 'Buddy Detail')
            ->assertJsonPath(
                'data.profile.university',
                'INSTIKI'
            )
            ->assertJsonPath(
                'data.is_connected',
                true
            )
            ->assertJsonPath(
                'data.connection_id',
                $connection->id
            )
            ->assertJsonPath(
                'data.connection_status',
                'accepted'
            )
            ->assertJsonPath(
                'data.connection_direction',
                'outgoing'
            )
            ->assertJsonPath(
                'data.related_groups.0.id',
                $group->id
            );
    }

    public function test_buddy_cannot_view_own_profile_as_buddy(): void
    {
        $user = User::factory()->create();

        $this
            ->actingAs($user, 'sanctum')
            ->getJson("/api/v1/buddies/{$user->id}")
            ->assertUnprocessable()
            ->assertJsonPath(
                'message',
                'Profil ini adalah profil Anda sendiri.'
            );
    }

    public function test_buddy_can_send_connection_request(): void
    {
        $requester = User::factory()->create();
        $receiver = User::factory()->create();

        $response = $this
            ->actingAs($requester, 'sanctum')
            ->postJson(
                "/api/v1/buddies/{$receiver->id}/connect"
            );

        $response
            ->assertCreated()
            ->assertJsonPath(
                'message',
                'Permintaan koneksi berhasil dikirim.'
            )
            ->assertJsonPath(
                'data.requester_id',
                $requester->id
            )
            ->assertJsonPath(
                'data.receiver_id',
                $receiver->id
            )
            ->assertJsonPath(
                'data.status',
                'pending'
            )
            ->assertJsonPath(
                'data.direction',
                'outgoing'
            );

        $this->assertDatabaseHas(
            'buddy_connections',
            [
                'requester_id' => $requester->id,
                'receiver_id' => $receiver->id,
                'status' => 'pending',
            ]
        );
    }

    public function test_buddy_cannot_connect_to_self(): void
    {
        $user = User::factory()->create();

        $this
            ->actingAs($user, 'sanctum')
            ->postJson(
                "/api/v1/buddies/{$user->id}/connect"
            )
            ->assertUnprocessable()
            ->assertJsonPath(
                'message',
                'Tidak dapat melakukan connect ke diri sendiri.'
            );

        $this->assertDatabaseCount(
            'buddy_connections',
            0
        );
    }

    public function test_buddy_duplicate_active_connection_is_rejected(): void
    {
        $requester = User::factory()->create();
        $receiver = User::factory()->create();

        $connection = BuddyConnection::create([
            'requester_id' => $requester->id,
            'receiver_id' => $receiver->id,
            'status' => 'pending',
        ]);

        $response = $this
            ->actingAs($requester, 'sanctum')
            ->postJson(
                "/api/v1/buddies/{$receiver->id}/connect"
            );

        $response
            ->assertConflict()
            ->assertJsonPath(
                'status',
                'pending'
            )
            ->assertJsonPath(
                'connection_id',
                $connection->id
            );

        $this->assertDatabaseCount(
            'buddy_connections',
            1
        );
    }

    public function test_buddy_rejected_connection_can_be_requested_again(): void
    {
        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();

        $connection = BuddyConnection::create([
            'requester_id' => $secondUser->id,
            'receiver_id' => $firstUser->id,
            'status' => 'rejected',
        ]);

        $response = $this
            ->actingAs($firstUser, 'sanctum')
            ->postJson(
                "/api/v1/buddies/{$secondUser->id}/connect"
            );

        $response
            ->assertCreated()
            ->assertJsonPath(
                'data.id',
                $connection->id
            )
            ->assertJsonPath(
                'data.requester_id',
                $firstUser->id
            )
            ->assertJsonPath(
                'data.receiver_id',
                $secondUser->id
            )
            ->assertJsonPath(
                'data.status',
                'pending'
            );

        $this->assertDatabaseHas(
            'buddy_connections',
            [
                'id' => $connection->id,
                'requester_id' => $firstUser->id,
                'receiver_id' => $secondUser->id,
                'status' => 'pending',
            ]
        );
    }

    public function test_buddy_receiver_can_accept_connection_request(): void
    {
        $requester = User::factory()->create();
        $receiver = User::factory()->create();

        $connection = BuddyConnection::create([
            'requester_id' => $requester->id,
            'receiver_id' => $receiver->id,
            'status' => 'pending',
        ]);

        $response = $this
            ->actingAs($receiver, 'sanctum')
            ->patchJson(
                "/api/v1/buddy-connections/{$connection->id}/accept"
            );

        $response
            ->assertOk()
            ->assertJsonPath(
                'message',
                'Permintaan buddy berhasil diterima.'
            )
            ->assertJsonPath(
                'data.status',
                'accepted'
            )
            ->assertJsonPath(
                'data.direction',
                'incoming'
            );

        $this->assertDatabaseHas(
            'buddy_connections',
            [
                'id' => $connection->id,
                'status' => 'accepted',
            ]
        );
    }

    public function test_buddy_requester_cannot_accept_own_request(): void
    {
        $requester = User::factory()->create();
        $receiver = User::factory()->create();

        $connection = BuddyConnection::create([
            'requester_id' => $requester->id,
            'receiver_id' => $receiver->id,
            'status' => 'pending',
        ]);

        $this
            ->actingAs($requester, 'sanctum')
            ->patchJson(
                "/api/v1/buddy-connections/{$connection->id}/accept"
            )
            ->assertForbidden();

        $this->assertDatabaseHas(
            'buddy_connections',
            [
                'id' => $connection->id,
                'status' => 'pending',
            ]
        );
    }

    public function test_buddy_receiver_can_reject_connection_request(): void
    {
        $requester = User::factory()->create();
        $receiver = User::factory()->create();

        $connection = BuddyConnection::create([
            'requester_id' => $requester->id,
            'receiver_id' => $receiver->id,
            'status' => 'pending',
        ]);

        $response = $this
            ->actingAs($receiver, 'sanctum')
            ->patchJson(
                "/api/v1/buddy-connections/{$connection->id}/reject"
            );

        $response
            ->assertOk()
            ->assertJsonPath(
                'message',
                'Permintaan buddy berhasil ditolak.'
            );

        $this->assertDatabaseHas(
            'buddy_connections',
            [
                'id' => $connection->id,
                'status' => 'rejected',
            ]
        );
    }

    public function test_buddy_requester_can_cancel_pending_request(): void
    {
        $requester = User::factory()->create();
        $receiver = User::factory()->create();

        $connection = BuddyConnection::create([
            'requester_id' => $requester->id,
            'receiver_id' => $receiver->id,
            'status' => 'pending',
        ]);

        $this
            ->actingAs($requester, 'sanctum')
            ->deleteJson(
                "/api/v1/buddy-connections/{$connection->id}"
            )
            ->assertOk()
            ->assertJsonPath(
                'message',
                'Permintaan buddy berhasil dibatalkan.'
            );

        $this->assertSoftDeleted($connection);
    }

    public function test_buddy_can_reconnect_after_cancelled_request(): void
    {
        $requester = User::factory()->create();
        $receiver = User::factory()->create();

        $connection = BuddyConnection::create([
            'requester_id' => $requester->id,
            'receiver_id' => $receiver->id,
            'status' => 'pending',
        ]);
        $connection->delete();

        $this
            ->actingAs($requester, 'sanctum')
            ->postJson("/api/v1/buddies/{$receiver->id}/connect")
            ->assertSuccessful();

        $this->assertDatabaseHas('buddy_connections', [
            'id' => $connection->id,
            'status' => 'pending',
            'deleted_at' => null,
        ]);
        $this->assertDatabaseCount('buddy_connections', 1);
    }

    public function test_buddy_receiver_cannot_delete_pending_request(): void
    {
        $requester = User::factory()->create();
        $receiver = User::factory()->create();

        $connection = BuddyConnection::create([
            'requester_id' => $requester->id,
            'receiver_id' => $receiver->id,
            'status' => 'pending',
        ]);

        $this
            ->actingAs($receiver, 'sanctum')
            ->deleteJson(
                "/api/v1/buddy-connections/{$connection->id}"
            )
            ->assertForbidden();

        $this->assertDatabaseHas(
            'buddy_connections',
            [
                'id' => $connection->id,
                'status' => 'pending',
            ]
        );
    }

    public function test_buddy_accepted_connection_can_be_disconnected(): void
    {
        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();

        $connection = BuddyConnection::create([
            'requester_id' => $firstUser->id,
            'receiver_id' => $secondUser->id,
            'status' => 'accepted',
        ]);

        $this
            ->actingAs($secondUser, 'sanctum')
            ->deleteJson(
                "/api/v1/buddy-connections/{$connection->id}"
            )
            ->assertOk()
            ->assertJsonPath(
                'message',
                'Koneksi buddy berhasil diputus.'
            );

        $this->assertSoftDeleted($connection);
    }

    public function test_buddy_connections_returns_incoming_and_outgoing_state(): void
    {
        $currentUser = User::factory()->create();

        $incomingUser = User::factory()->create([
            'name' => 'Incoming Buddy',
        ]);

        $outgoingUser = User::factory()->create([
            'name' => 'Outgoing Buddy',
        ]);

        BuddyConnection::create([
            'requester_id' => $incomingUser->id,
            'receiver_id' => $currentUser->id,
            'status' => 'pending',
        ]);

        BuddyConnection::create([
            'requester_id' => $currentUser->id,
            'receiver_id' => $outgoingUser->id,
            'status' => 'accepted',
        ]);

        $response = $this
            ->actingAs($currentUser, 'sanctum')
            ->getJson('/api/v1/buddy-connections');

        $response->assertOk();

        $connections = collect(
            $response->json('data')
        );

        $incoming = $connections->firstWhere(
            'other_user.id',
            $incomingUser->id
        );

        $outgoing = $connections->firstWhere(
            'other_user.id',
            $outgoingUser->id
        );

        $this->assertNotNull($incoming);
        $this->assertSame(
            'incoming',
            $incoming['direction']
        );
        $this->assertSame(
            'pending',
            $incoming['status']
        );

        $this->assertNotNull($outgoing);
        $this->assertSame(
            'outgoing',
            $outgoing['direction']
        );
        $this->assertSame(
            'accepted',
            $outgoing['status']
        );
    }

    public function test_buddy_search_scores_and_sorts_matches(): void
    {
        $currentUser = User::factory()->create();

        $database = $this->createSubject();
        $web = $this->createSubject();

        $bestBuddy = User::factory()->create([
            'name' => 'Best Buddy',
            'learning_styles' => ['Diskusi'],
            'last_active_at' => now()->subHour(),
        ]);

        UserSubject::create([
            'user_id' => $bestBuddy->id,
            'subject_id' => $database->id,
            'proficiency_level' => 'intermediate',
            'type' => 'learning',
        ]);

        UserSubject::create([
            'user_id' => $bestBuddy->id,
            'subject_id' => $web->id,
            'proficiency_level' => 'intermediate',
            'type' => 'learning',
        ]);

        Availability::create([
            'user_id' => $bestBuddy->id,
            'day_of_week' => 1,
            'start_time' => '19:00',
            'end_time' => '21:00',
            'timezone' => 'Asia/Jakarta',
            'is_recurring' => true,
        ]);

        $secondBuddy = User::factory()->create([
            'name' => 'Second Buddy',
            'learning_styles' => ['Visual'],
            'last_active_at' => now(),
        ]);

        UserSubject::create([
            'user_id' => $secondBuddy->id,
            'subject_id' => $database->id,
            'proficiency_level' => 'beginner',
            'type' => 'learning',
        ]);

        Availability::create([
            'user_id' => $secondBuddy->id,
            'day_of_week' => 1,
            'start_time' => '18:00',
            'end_time' => '21:30',
            'timezone' => 'Asia/Jakarta',
            'is_recurring' => true,
        ]);

        $notAvailableBuddy = User::factory()->create([
            'name' => 'Not Available Buddy',
            'learning_styles' => ['Diskusi'],
        ]);

        UserSubject::create([
            'user_id' => $notAvailableBuddy->id,
            'subject_id' => $database->id,
            'proficiency_level' => 'advanced',
            'type' => 'learning',
        ]);

        Availability::create([
            'user_id' => $notAvailableBuddy->id,
            'day_of_week' => 1,
            'start_time' => '08:00',
            'end_time' => '10:00',
            'timezone' => 'Asia/Jakarta',
            'is_recurring' => true,
        ]);

        $query = http_build_query([
            'subject_ids' => [
                $database->id,
                $web->id,
            ],
            'day_of_week' => 1,
            'start_time' => '20:00',
            'end_time' => '22:00',
            'learning_styles' => [
                'Diskusi',
            ],
        ]);

        $response = $this
            ->actingAs($currentUser, 'sanctum')
            ->getJson("/api/v1/buddies?{$query}");

        $response
            ->assertOk()
            ->assertJsonPath(
                'data.0.id',
                $bestBuddy->id
            )
            ->assertJsonPath(
                'data.0.match_score',
                4
            )
            ->assertJsonPath(
                'data.0.availability_match',
                true
            )
            ->assertJsonPath(
                'data.0.learning_style_match',
                true
            )
            ->assertJsonPath(
                'data.1.id',
                $secondBuddy->id
            )
            ->assertJsonPath(
                'data.1.match_score',
                2
            )
            ->assertJsonPath(
                'data.1.learning_style_match',
                false
            );

        $ids = collect(
            $response->json('data')
        )
            ->pluck('id')
            ->all();

        $this->assertNotContains(
            $notAvailableBuddy->id,
            $ids
        );
    }

    public function test_buddy_search_uses_last_active_as_score_tiebreaker(): void
    {
        $currentUser = User::factory()->create();

        $subject = $this->createSubject();

        $olderBuddy = User::factory()->create([
            'name' => 'Older Buddy',
            'last_active_at' => now()->subDay(),
        ]);

        $newerBuddy = User::factory()->create([
            'name' => 'Newer Buddy',
            'last_active_at' => now(),
        ]);

        foreach ([$olderBuddy, $newerBuddy] as $buddy) {
            UserSubject::create([
                'user_id' => $buddy->id,
                'subject_id' => $subject->id,
                'proficiency_level' => 'beginner',
                'type' => 'learning',
            ]);
        }

        $query = http_build_query([
            'subject_ids' => [
                $subject->id,
            ],
        ]);

        $response = $this
            ->actingAs($currentUser, 'sanctum')
            ->getJson("/api/v1/buddies?{$query}");

        $response
            ->assertOk()
            ->assertJsonPath(
                'data.0.id',
                $newerBuddy->id
            )
            ->assertJsonPath(
                'data.0.match_score',
                1
            )
            ->assertJsonPath(
                'data.1.id',
                $olderBuddy->id
            )
            ->assertJsonPath(
                'data.1.match_score',
                1
            );
    }

    public function test_user_can_update_buddy_matching_profile_data(): void
    {
        $user = User::factory()->create();

        $database = $this->createSubject();
        $web = $this->createSubject();

        $response = $this
            ->actingAs($user, 'sanctum')
            ->putJson('/api/v1/profile', [
                'name' => 'Updated User',
                'course' => 'Basis Data',
                'skills' => [
                    'Laravel',
                    'SQL',
                ],
                'bio' => 'Saya suka belajar bersama.',
                'learning_styles' => [
                    'Diskusi',
                    'Praktik Soal',
                ],
                'subject_ids' => [
                    $database->id,
                    $web->id,
                ],
                'availabilities' => [
                    [
                        'day_of_week' => 1,
                        'start_time' => '19:00',
                        'end_time' => '21:00',
                        'timezone' => 'Asia/Jakarta',
                        'is_recurring' => true,
                    ],
                    [
                        'day_of_week' => 3,
                        'start_time' => '18:00',
                        'end_time' => '20:00',
                        'timezone' => 'Asia/Jakarta',
                        'is_recurring' => true,
                    ],
                ],
            ]);

        $response
            ->assertOk()
            ->assertJsonPath(
                'message',
                'Profil berhasil diperbarui'
            )
            ->assertJsonPath(
                'user.name',
                'Updated User'
            )
            ->assertJsonPath(
                'user.learning_styles.0',
                'Diskusi'
            )
            ->assertJsonCount(
                2,
                'user.subjects'
            )
            ->assertJsonCount(
                2,
                'user.availabilities'
            );

        $this->assertDatabaseHas(
            'user_subjects',
            [
                'user_id' => $user->id,
                'subject_id' => $database->id,
                'type' => 'learning',
            ]
        );

        $this->assertDatabaseHas(
            'user_subjects',
            [
                'user_id' => $user->id,
                'subject_id' => $web->id,
                'type' => 'learning',
            ]
        );

        $this->assertDatabaseHas(
            'availabilities',
            [
                'user_id' => $user->id,
                'day_of_week' => 1,
            ]
        );

        $this->assertDatabaseHas(
            'profiles',
            [
                'user_id' => $user->id,
                'bio' => 'Saya suka belajar bersama.',
            ]
        );
    }

    public function test_user_can_clear_subjects_and_availabilities(): void
    {
        $user = User::factory()->create();

        $subject = $this->createSubject();

        UserSubject::create([
            'user_id' => $user->id,
            'subject_id' => $subject->id,
            'proficiency_level' => 'beginner',
            'type' => 'learning',
        ]);

        Availability::create([
            'user_id' => $user->id,
            'day_of_week' => 1,
            'start_time' => '19:00',
            'end_time' => '21:00',
            'timezone' => 'Asia/Jakarta',
            'is_recurring' => true,
        ]);

        $response = $this
            ->actingAs($user, 'sanctum')
            ->putJson('/api/v1/profile', [
                'subject_ids' => [],
                'availabilities' => [],
                'learning_styles' => [],
            ]);

        $response
            ->assertOk()
            ->assertJsonCount(
                0,
                'user.subjects'
            )
            ->assertJsonCount(
                0,
                'user.availabilities'
            )
            ->assertJsonCount(
                0,
                'user.learning_styles'
            );

        $this->assertDatabaseMissing(
            'user_subjects',
            [
                'user_id' => $user->id,
                'type' => 'learning',
            ]
        );

        $this->assertDatabaseMissing(
            'availabilities',
            [
                'user_id' => $user->id,
            ]
        );
    }

    public function test_profile_rejects_invalid_availability_time(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user, 'sanctum')
            ->putJson('/api/v1/profile', [
                'availabilities' => [
                    [
                        'day_of_week' => 1,
                        'start_time' => '21:00',
                        'end_time' => '19:00',
                    ],
                ],
            ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'availabilities.0.end_time',
            ]);
    }

    public function test_buddy_directory_automatically_scores_from_authenticated_user_profile(): void
    {
        $currentUser = User::factory()->create([
            'learning_styles' => ['Diskusi'],
        ]);

        $subject = $this->createSubject();

        UserSubject::create([
            'user_id' => $currentUser->id,
            'subject_id' => $subject->id,
            'proficiency_level' => 'beginner',
            'type' => 'learning',
        ]);

        Availability::create([
            'user_id' => $currentUser->id,
            'day_of_week' => 6,
            'start_time' => '19:00',
            'end_time' => '21:00',
            'timezone' => 'Asia/Jakarta',
            'is_recurring' => true,
        ]);

        $bestBuddy = User::factory()->create([
            'name' => 'Best Automatic Match',
            'learning_styles' => ['Diskusi'],
        ]);

        UserSubject::create([
            'user_id' => $bestBuddy->id,
            'subject_id' => $subject->id,
            'proficiency_level' => 'intermediate',
            'type' => 'learning',
        ]);

        Availability::create([
            'user_id' => $bestBuddy->id,
            'day_of_week' => 6,
            'start_time' => '20:00',
            'end_time' => '22:00',
            'timezone' => 'Asia/Jakarta',
            'is_recurring' => true,
        ]);

        User::factory()->create([
            'name' => 'No Automatic Match',
            'learning_styles' => ['Visual'],
        ]);

        $response = $this
            ->actingAs($currentUser, 'sanctum')
            ->getJson('/api/v1/buddies');

        $response
            ->assertOk()
            ->assertJsonPath('matching.mode', 'profile')
            ->assertJsonPath('matching.has_criteria', true)
            ->assertJsonPath('data.0.id', $bestBuddy->id)
            ->assertJsonPath('data.0.match_score', 3)
            ->assertJsonPath('data.0.availability_match', true)
            ->assertJsonPath('data.0.learning_style_match', true)
            ->assertJsonPath('data.0.matched_subjects.0.id', $subject->id);
    }
}
