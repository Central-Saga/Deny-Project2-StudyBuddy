<?php

namespace Tests\Feature;

use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

class ThinControllerAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_controllers_are_at_most_150_lines(): void
    {
        $controllerDir = app_path('Http/Controllers');
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($controllerDir));

        $scannedCount = 0;
        $oversized = [];

        foreach ($iterator as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $scannedCount++;
            $lineCount = count(file($file->getPathname()) ?: []);

            if ($lineCount > 150) {
                $relPath = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());
                $oversized[] = "{$relPath}:{$lineCount}";
            }
        }

        $this->assertGreaterThanOrEqual(20, $scannedCount);
        $this->assertSame([], $oversized, 'All controllers must stay at or below 150 lines.');
    }

    public function test_no_controller_contains_direct_database_or_eloquent_queries(): void
    {
        $controllerDir = app_path('Http/Controllers');
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($controllerDir));

        $scannedCount = 0;
        $queryViolations = [];
        $pattern = '/\bDB::|::(?:query|where|whereHas|whereIn|with|withCount|find|findOrFail|first|firstOrFail|all|create|updateOrCreate|firstOrCreate|count|exists|latest|orderBy|paginate)\s*\(|\$(?!this->(?:service|quizService|authService|profileService|notificationService|subjectService|dashboardService|adminUserService)\b)[a-zA-Z_][a-zA-Z0-9_]*->(?:where|whereIn|whereHas|with|withCount|orderBy|latest|paginate|save|sync|attach|detach|load|tokens)\s*\(/';

        foreach ($iterator as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $scannedCount++;
            $lines = file($file->getPathname(), FILE_IGNORE_NEW_LINES) ?: [];

            foreach ($lines as $index => $line) {
                if (preg_match($pattern, $line) === 1) {
                    $relPath = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());
                    $queryViolations[] = "{$relPath}:".($index + 1).': '.trim($line);
                }
            }
        }

        $this->assertGreaterThanOrEqual(20, $scannedCount);
        $this->assertSame([], $queryViolations, 'Controllers must not execute direct DB/Eloquent queries.');
    }

    public function test_refactored_controllers_preserve_runtime_contracts_for_profile_tutoring_notifications_subjects_and_admin(): void
    {
        $admin = User::factory()->create();
        $admin->role = User::ROLE_ADMIN;
        $admin->account_status = User::STATUS_ACTIVE;
        $admin->save();

        $student = User::factory()->create();
        $student->role = User::ROLE_USER;
        $student->account_status = User::STATUS_ACTIVE;
        $student->save();

        $subject = Subject::factory()->create();

        // ProfileController -> ProfileService
        $this->actingAs($student, 'sanctum')
            ->patchJson('/api/v1/profile', [
                'name' => 'Mahasiswa Refaktor',
                'university' => 'Universitas Audit',
                'subject_ids' => [$subject->id],
            ])
            ->assertOk()
            ->assertJsonPath('user.name', 'Mahasiswa Refaktor');

        // SubjectController -> SubjectService
        $this->actingAs($student, 'sanctum')
            ->getJson('/api/v1/subjects')
            ->assertOk()
            ->assertJsonFragment(['id' => $subject->id]);

        // NotificationController -> NotificationService
        $this->actingAs($student, 'sanctum')
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonStructure(['notifications', 'unread_count']);

        // TutoringController -> TutoringService + SaveTutorProfileRequest
        $this->actingAs($student, 'sanctum')
            ->postJson('/api/v1/tutoring/profile', [
                'bio' => 'Tutor backend',
                'hourly_rate' => 50000,
                'subject_ids' => [$subject->id],
                'format_online' => true,
                'format_offline' => false,
                'availability' => [[
                    'day_of_week' => 1,
                    'start_time' => '09:00',
                    'end_time' => '11:00',
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Profil tutor berhasil disimpan.');

        // AdminDashboardController -> AdminDashboardService
        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/dashboard')
            ->assertOk()
            ->assertJsonStructure(['stats' => ['total_users', 'total_groups', 'total_tutors']]);

        // AdminUserController -> AdminUserService
        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/users')
            ->assertOk()
            ->assertJsonPath('message', 'Daftar user berhasil diambil.');

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/admin/users/{$student->id}/status", [
                'account_status' => User::STATUS_SUSPENDED,
            ])
            ->assertOk()
            ->assertJsonPath('data.account_status', User::STATUS_SUSPENDED);
    }
}
