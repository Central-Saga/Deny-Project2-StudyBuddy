<?php

namespace Tests\Feature;

use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\AttachAuthCookieMiddleware;
use App\Models\GroupMember;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizOption;
use App\Models\QuizQuestion;
use App\Models\StudyGroup;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RouteMiddlewareAndProxyAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_trusted_proxy_uses_real_client_ip_from_trusted_proxies_and_blocks_public_spoofing(): void
    {
        $this->assertFileExists(config_path('trustedproxy.php'));
        $this->assertStringNotContainsString(
            'env(',
            (string) File::get(base_path('bootstrap/app.php'))
        );
        $this->assertStringNotContainsString(
            'env(',
            (string) File::get(app_path('Http/Middleware/TrustProxies.php'))
        );

        foreach (['127.0.0.1', '172.18.0.1'] as $trustedProxyIp) {
            $this->withServerVariables(['REMOTE_ADDR' => $trustedProxyIp])
                ->withHeaders([
                    'X-Forwarded-For' => '203.0.113.42',
                    'X-Forwarded-Proto' => 'https',
                ])
                ->getJson('http://localhost/api/v1/health/ready')
                ->assertOk();

            $this->assertSame('203.0.113.42', request()->ip());
            $this->assertTrue(request()->isSecure());
        }

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.99'])
            ->withHeaders([
                'X-Forwarded-For' => '203.0.113.42',
                'X-Forwarded-Proto' => 'https',
            ])
            ->getJson('http://localhost/api/v1/health/ready')
            ->assertOk();

        $this->assertSame('198.51.100.99', request()->ip());
        $this->assertFalse(request()->isSecure());
    }

    public function test_nested_routes_enable_scope_bindings_and_reject_mismatched_child_resources_with_404(): void
    {
        $nestedRoutes = [];

        foreach (Route::getRoutes() as $route) {
            $uri = '/'.ltrim($route->uri(), '/');

            if (! str_starts_with($uri, '/api/v1/')) {
                continue;
            }

            if (preg_match_all('/\{[^}]+\}/', $uri) >= 2) {
                $nestedRoutes[] = $uri;
                $this->assertTrue(
                    $route->enforcesScopedBindings(),
                    "Nested route {$uri} wajib mengaktifkan scopeBindings()."
                );
            }
        }

        $this->assertGreaterThanOrEqual(2, count($nestedRoutes));

        $owner = User::factory()->create();
        $student = User::factory()->create();
        $subject = Subject::factory()->create();

        $groupA = StudyGroup::factory()->create([
            'creator_id' => $owner->id,
            'subject_id' => $subject->id,
            'is_private' => true,
        ]);
        $groupB = StudyGroup::factory()->create([
            'creator_id' => $owner->id,
            'subject_id' => $subject->id,
            'is_private' => true,
        ]);

        GroupMember::create([
            'study_group_id' => $groupA->id,
            'user_id' => $owner->id,
            'status' => 'accepted',
            'joined_at' => now(),
        ]);
        $memberA = GroupMember::create([
            'study_group_id' => $groupA->id,
            'user_id' => $student->id,
            'status' => 'pending',
        ]);
        $memberB = GroupMember::create([
            'study_group_id' => $groupB->id,
            'user_id' => $student->id,
            'status' => 'pending',
        ]);

        $this->actingAs($owner, 'sanctum')
            ->patchJson("/api/v1/groups/{$groupA->id}/members/{$memberB->id}/status", [
                'status' => 'accepted',
            ])
            ->assertNotFound();

        $this->actingAs($owner, 'sanctum')
            ->patchJson("/api/v1/groups/{$groupA->id}/members/{$memberA->id}/status", [
                'status' => 'accepted',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted');

        $quizA = Quiz::create([
            'creator_id' => $owner->id,
            'subject_id' => $subject->id,
            'title' => 'Quiz Scoped A',
            'slug' => 'quiz-scoped-a',
            'duration_minutes' => 30,
            'pass_score' => 70,
            'is_published' => true,
        ]);
        $questionA = QuizQuestion::create([
            'quiz_id' => $quizA->id,
            'question_text' => 'Pertanyaan A?',
            'question_type' => 'multiple_choice',
            'points' => 10,
            'order' => 1,
        ]);
        $optionA = QuizOption::create([
            'quiz_question_id' => $questionA->id,
            'option_text' => 'Benar',
            'is_correct' => true,
        ]);

        $quizB = Quiz::create([
            'creator_id' => $owner->id,
            'subject_id' => $subject->id,
            'title' => 'Quiz Scoped B',
            'slug' => 'quiz-scoped-b',
            'duration_minutes' => 30,
            'pass_score' => 70,
            'is_published' => true,
        ]);

        $attemptA = QuizAttempt::create([
            'quiz_id' => $quizA->id,
            'user_id' => $student->id,
            'status' => 'in_progress',
            'started_at' => now(),
        ]);
        $attemptB = QuizAttempt::create([
            'quiz_id' => $quizB->id,
            'user_id' => $student->id,
            'status' => 'in_progress',
            'started_at' => now(),
        ]);

        $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/quizzes/{$quizA->id}/attempts/{$attemptB->id}/submit", [
                'answers' => [
                    ['question_id' => $questionA->id, 'option_id' => $optionA->id],
                ],
            ])
            ->assertNotFound();

        $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/quizzes/{$quizA->id}/attempts/{$attemptA->id}/submit", [
                'answers' => [
                    ['question_id' => $questionA->id, 'option_id' => $optionA->id],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('attempt_id', $attemptA->id);
    }

    public function test_api_routes_enforce_ordered_middleware_and_named_rate_limiters(): void
    {
        /** @var Router $router */
        $router = app('router');

        $findRoute = static function (string $method, string $uri) use ($router) {
            foreach ($router->getRoutes() as $route) {
                $routeUri = '/'.ltrim($route->uri(), '/');
                if ($routeUri === $uri && in_array(strtoupper($method), $route->methods(), true)) {
                    return $route;
                }
            }

            return null;
        };

        $loginRoute = $findRoute('POST', '/api/v1/login');
        $this->assertNotNull($loginRoute);
        $loginMiddleware = $router->gatherRouteMiddleware($loginRoute);
        $this->assertContains(ThrottleRequests::class.':api', $loginMiddleware);
        $this->assertContains(ThrottleRequests::class.':auth', $loginMiddleware);

        $uploadRoute = $findRoute('POST', '/api/v1/materials');
        $this->assertNotNull($uploadRoute);
        $uploadMiddleware = $router->gatherRouteMiddleware($uploadRoute);
        $this->assertContains(ThrottleRequests::class.':uploads', $uploadMiddleware);
        $this->assertContains(Authenticate::class.':sanctum', $uploadMiddleware);

        $adminRoute = $findRoute('GET', '/api/v1/admin/users/{user}');
        $this->assertNotNull($adminRoute);
        $adminMiddleware = $router->gatherRouteMiddleware($adminRoute);

        $cookieIndex = array_search(AttachAuthCookieMiddleware::class, $adminMiddleware, true);
        $throttleIndex = array_search(ThrottleRequests::class.':api', $adminMiddleware, true);
        $authIndex = array_search(Authenticate::class.':sanctum', $adminMiddleware, true);
        $bindingsIndex = array_search(SubstituteBindings::class, $adminMiddleware, true);
        $adminIndex = array_search(AdminMiddleware::class, $adminMiddleware, true);

        $this->assertIsInt($cookieIndex);
        $this->assertIsInt($throttleIndex);
        $this->assertIsInt($authIndex);
        $this->assertIsInt($bindingsIndex);
        $this->assertIsInt($adminIndex);

        $this->assertLessThan($throttleIndex, $cookieIndex);
        $this->assertLessThan($authIndex, $throttleIndex);
        $this->assertLessThan($bindingsIndex, $authIndex);
        $this->assertLessThan($adminIndex, $bindingsIndex);
    }

    public function test_auth_throttle_uses_trusted_forwarded_ip_and_isolates_distinct_clients(): void
    {
        $payload = [
            'email' => 'rate-limit-proxy-test@example.com',
            'password' => 'wrong-password-123',
        ];

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $response = $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
                ->withHeaders(['X-Forwarded-For' => '203.0.113.77'])
                ->postJson('/api/v1/login', $payload);

            $response->assertStatus(422)
                ->assertHeader('X-RateLimit-Limit', '5');
        }

        $blockedResponse = $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders(['X-Forwarded-For' => '203.0.113.77'])
            ->postJson('/api/v1/login', $payload);

        $blockedResponse->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertJsonPath('success', false);

        $otherClientResponse = $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders(['X-Forwarded-For' => '203.0.113.88'])
            ->postJson('/api/v1/login', $payload);

        $otherClientResponse->assertStatus(422)
            ->assertHeader('X-RateLimit-Remaining', '4');
    }
}
