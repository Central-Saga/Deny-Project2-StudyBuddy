<?php

namespace Tests\Feature;

use App\Models\StudyGroup;
use App\Models\Subject;
use App\Models\TutorProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class FormRequestValidationAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_controllers_have_zero_inline_validation_calls(): void
    {
        $controllerFiles = File::allFiles(app_path('Http/Controllers'));
        $violations = [];

        foreach ($controllerFiles as $file) {
            $content = (string) File::get($file->getPathname());
            if (preg_match('/->validate\s*\(|Validator::make\s*\(/', $content) === 1) {
                $violations[] = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());
            }
        }

        $this->assertGreaterThan(0, count($controllerFiles));
        $this->assertSame([], $violations, 'Ditemukan validasi inline di controller: '.implode(', ', $violations));
    }

    public function test_form_requests_scope_all_rule_exists_and_enforce_password_min(): void
    {
        $requestFiles = File::allFiles(app_path('Http/Requests'));
        $unscopedExists = [];
        $rawStringExists = [];
        $passwordMinCount = 0;

        foreach ($requestFiles as $file) {
            $content = (string) File::get($file->getPathname());
            $relative = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());

            if (preg_match('/[\'"]exists:[^\'"]+[\'"]/', $content) === 1) {
                $rawStringExists[] = $relative;
            }

            if (preg_match_all('/Rule::exists\([^\)]+\)\s*(?:->\s*[a-zA-Z0-9_]+\s*\()?/s', $content, $matches) > 0) {
                foreach ($matches[0] as $segment) {
                    if (! str_contains($segment, '->where(')) {
                        $unscopedExists[] = $relative;
                    }
                }
            }

            if (str_contains($content, 'Password::min(')) {
                $passwordMinCount++;
            }
        }

        $this->assertGreaterThanOrEqual(30, count($requestFiles));
        $this->assertSame([], $rawStringExists, 'Masih ada string exists: tanpa scope Rule::exists: '.implode(', ', $rawStringExists));
        $this->assertSame([], $unscopedExists, 'Ditemukan Rule::exists tanpa ->where(...): '.implode(', ', $unscopedExists));
        $this->assertGreaterThanOrEqual(1, $passwordMinCount, 'Password::min() wajib aktif di FormRequest autentikasi.');
    }

    public function test_mutation_endpoints_return_consistent_422_without_stack_or_sql_leak(): void
    {
        $user = User::factory()->create();

        $endpoints = [
            ['POST', '/api/v1/register', []],
            ['POST', '/api/v1/groups', []],
            ['POST', '/api/v1/study-sessions', []],
            ['POST', '/api/v1/materials', []],
            ['POST', '/api/v1/quizzes', []],
            ['POST', '/api/v1/tutoring/requests', []],
            ['PUT', '/api/v1/tutoring/profile', []],
        ];

        $leakPatterns = ['SQLSTATE', 'Stack trace', '.php:', 'Illuminate\\', 'vendor/'];

        foreach ($endpoints as [$method, $uri, $payload]) {
            $response = $uri === '/api/v1/register'
                ? $this->json($method, $uri, $payload)
                : $this->actingAs($user, 'sanctum')->json($method, $uri, $payload);

            $response->assertStatus(422)
                ->assertJsonStructure(['message', 'errors']);

            $rawBody = (string) $response->getContent();
            foreach ($leakPatterns as $pattern) {
                $this->assertStringNotContainsString($pattern, $rawBody, "Kebocoran '{$pattern}' pada {$method} {$uri}");
            }
        }
    }

    public function test_register_rejects_weak_passwords_via_password_min_rule(): void
    {
        $weakPasswords = [
            'short1',
            'onlyletters',
            '12345678',
        ];

        foreach ($weakPasswords as $index => $weakPassword) {
            $response = $this->postJson('/api/v1/register', [
                'name' => 'Weak Password User',
                'email' => "weak{$index}@example.com",
                'password' => $weakPassword,
                'password_confirmation' => $weakPassword,
            ]);

            $response->assertStatus(422)
                ->assertJsonValidationErrors(['password']);
        }
    }

    public function test_scoped_rule_exists_rejects_soft_deleted_group_and_inactive_tutor(): void
    {
        $user = User::factory()->create();
        $tutorUser = User::factory()->create();
        $subject = Subject::create([
            'name' => 'Kalkulus Lanjut',
            'slug' => 'kalkulus-lanjut',
            'code' => 'MAT201',
            'description' => 'Mata kuliah kalkulus',
        ]);

        $deletedGroup = StudyGroup::create([
            'name' => 'Grup Dihapus',
            'slug' => 'grup-dihapus',
            'subject_id' => $subject->id,
            'creator_id' => $user->id,
            'max_members' => 10,
            'is_private' => false,
        ]);
        $deletedGroup->delete();

        $sessionResponse = $this->actingAs($user, 'sanctum')->postJson('/api/v1/study-sessions', [
            'study_group_id' => $deletedGroup->id,
            'title' => 'Sesi Grup Dihapus',
            'max_participants' => 5,
            'scheduled_at' => now()->addDay()->toDateTimeString(),
            'duration_minutes' => 60,
        ]);

        $sessionResponse->assertStatus(422)
            ->assertJsonValidationErrors(['study_group_id']);

        $inactiveTutor = TutorProfile::create([
            'user_id' => $tutorUser->id,
            'bio' => 'Tutor nonaktif',
            'hourly_rate' => 50000,
            'status' => 'inactive',
            'format_online' => true,
            'format_offline' => false,
        ]);

        $tutoringResponse = $this->actingAs($user, 'sanctum')->postJson('/api/v1/tutoring/requests', [
            'tutor_profile_id' => $inactiveTutor->id,
            'subject_id' => $subject->id,
            'topic' => 'Integral Lipat',
            'scheduled_at' => now()->addDays(2)->toDateTimeString(),
            'duration_minutes' => 60,
        ]);

        $tutoringResponse->assertStatus(422)
            ->assertJsonValidationErrors(['tutor_profile_id']);
    }
}
