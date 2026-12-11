<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class OpenApiContractSyncAuditTest extends TestCase
{
    private function openApiPath(): string
    {
        return dirname(base_path()).DIRECTORY_SEPARATOR.'docs'.DIRECTORY_SEPARATOR.'openapi.yaml';
    }

    /**
     * Lightweight parser for docs/openapi.yaml covering paths, securitySchemes, and schema property bounds.
     *
     * @return array{
     *   openapi: ?string,
     *   cookieAuthName: ?string,
     *   cookieAuthIn: ?string,
     *   paths: array<string, list<string>>,
     *   schemas: array<string, array<string, array<string, int|string>>>
     * }
     */
    private function parseOpenApiSummary(string $path): array
    {
        $raw = file_get_contents($path);
        $this->assertIsString($raw);

        $lines = preg_split('/\r?\n/', $raw) ?: [];
        $openapi = null;
        $cookieAuthName = null;
        $cookieAuthIn = null;
        $paths = [];
        $schemas = [];

        $section = '';
        $inSecuritySchemes = false;
        $inCookieAuth = false;
        $inSchemas = false;
        $currentPath = null;
        $currentSchema = null;
        $inProperties = false;
        $currentProperty = null;

        foreach ($lines as $line) {
            if (trim($line) === '' || str_starts_with(ltrim($line), '#')) {
                continue;
            }

            $indent = strlen($line) - strlen(ltrim($line, ' '));
            $trimmed = trim($line);

            if ($indent === 0) {
                $inSecuritySchemes = false;
                $inCookieAuth = false;
                $inSchemas = false;
                $currentPath = null;
                $currentSchema = null;
                $inProperties = false;
                $currentProperty = null;

                if (preg_match('/^openapi:\s*["\']?([^"\']+)["\']?$/', $trimmed, $m) === 1) {
                    $openapi = trim($m[1]);
                } elseif ($trimmed === 'paths:') {
                    $section = 'paths';
                } elseif ($trimmed === 'components:') {
                    $section = 'components';
                } else {
                    $section = '';
                }

                continue;
            }

            if ($section === 'paths') {
                if ($indent === 2 && preg_match('/^([^:]+):$/', $trimmed, $m) === 1) {
                    $currentPath = trim($m[1], " '\"");
                    $paths[$currentPath] = [];
                } elseif ($indent === 4 && $currentPath !== null && preg_match('/^(get|post|put|patch|delete):$/', $trimmed, $m) === 1) {
                    $paths[$currentPath][] = $m[1];
                }

                continue;
            }

            if ($section === 'components') {
                if ($indent === 2) {
                    $inSecuritySchemes = $trimmed === 'securitySchemes:';
                    $inSchemas = $trimmed === 'schemas:';
                    $inCookieAuth = false;
                    $currentSchema = null;
                    $inProperties = false;
                    $currentProperty = null;

                    continue;
                }

                if ($inSecuritySchemes) {
                    if ($indent === 4) {
                        $inCookieAuth = $trimmed === 'cookieAuth:';
                    } elseif ($inCookieAuth && $indent === 6) {
                        if (preg_match('/^name:\s*(.+)$/', $trimmed, $m) === 1) {
                            $cookieAuthName = trim($m[1], " '\"");
                        } elseif (preg_match('/^in:\s*(.+)$/', $trimmed, $m) === 1) {
                            $cookieAuthIn = trim($m[1], " '\"");
                        }
                    }

                    continue;
                }

                if ($inSchemas) {
                    if ($indent === 4 && preg_match('/^([A-Za-z0-9_]+):$/', $trimmed, $m) === 1) {
                        $currentSchema = $m[1];
                        $schemas[$currentSchema] = [];
                        $inProperties = false;
                        $currentProperty = null;
                    } elseif ($indent === 6 && $currentSchema !== null) {
                        $inProperties = $trimmed === 'properties:';
                        $currentProperty = null;
                    } elseif ($indent === 8 && $currentSchema !== null && $inProperties && preg_match('/^([A-Za-z0-9_]+):/', $trimmed, $m) === 1) {
                        $currentProperty = $m[1];
                        $schemas[$currentSchema][$currentProperty] = [];
                    } elseif ($indent === 10 && $currentSchema !== null && $currentProperty !== null && preg_match('/^(minimum|maximum|minLength|maxLength):\s*(\d+)$/', $trimmed, $m) === 1) {
                        $schemas[$currentSchema][$currentProperty][$m[1]] = (int) $m[2];
                    }
                }
            }
        }

        return [
            'openapi' => $openapi,
            'cookieAuthName' => $cookieAuthName,
            'cookieAuthIn' => $cookieAuthIn,
            'paths' => $paths,
            'schemas' => $schemas,
        ];
    }

    public function test_openapi_spec_exists_and_declares_cookie_auth_and_schemas(): void
    {
        $path = $this->openApiPath();
        $this->assertFileExists($path);

        $spec = $this->parseOpenApiSummary($path);
        $this->assertSame('3.0.3', $spec['openapi']);
        $this->assertSame('studybuddy_auth_token', $spec['cookieAuthName']);
        $this->assertSame('cookie', $spec['cookieAuthIn']);
        $this->assertGreaterThanOrEqual(20, count($spec['schemas']));
    }

    public function test_all_registered_api_v1_routes_are_documented_in_openapi_paths(): void
    {
        $spec = $this->parseOpenApiSummary($this->openApiPath());
        $paths = $spec['paths'];

        $missing = [];
        $checkedRoutes = 0;

        foreach (Route::getRoutes() as $route) {
            $uri = '/'.ltrim($route->uri(), '/');

            if (! str_starts_with($uri, '/api/v1/')) {
                continue;
            }

            foreach ($route->methods() as $method) {
                if (in_array($method, ['HEAD', 'OPTIONS'], true)) {
                    continue;
                }

                $checkedRoutes++;
                $lowerMethod = strtolower($method);

                if (! in_array($lowerMethod, $paths[$uri] ?? [], true)) {
                    $missing[] = "{$method} {$uri}";
                }
            }
        }

        $this->assertGreaterThan(40, $checkedRoutes);
        $this->assertSame([], $missing, 'Every registered /api/v1/* route must be documented in docs/openapi.yaml.');
    }

    public function test_openapi_request_schemas_match_backend_form_request_validation_constraints(): void
    {
        $spec = $this->parseOpenApiSummary($this->openApiPath());
        $schemas = $spec['schemas'];

        $this->assertSame(2, $schemas['StoreGroupRequest']['max_members']['minimum'] ?? null);
        $this->assertSame(100, $schemas['StoreGroupRequest']['max_members']['maximum'] ?? null);

        $this->assertSame(15, $schemas['StoreStudySessionRequest']['duration_minutes']['minimum'] ?? null);
        $this->assertSame(480, $schemas['StoreStudySessionRequest']['duration_minutes']['maximum'] ?? null);
        $this->assertSame(2, $schemas['StoreStudySessionRequest']['max_participants']['minimum'] ?? null);
        $this->assertSame(100, $schemas['StoreStudySessionRequest']['max_participants']['maximum'] ?? null);

        $this->assertSame(30, $schemas['StoreTutoringRequest']['duration_minutes']['minimum'] ?? null);
        $this->assertSame(240, $schemas['StoreTutoringRequest']['duration_minutes']['maximum'] ?? null);

        $this->assertSame(1, $schemas['StoreTutoringReviewRequest']['rating']['minimum'] ?? null);
        $this->assertSame(5, $schemas['StoreTutoringReviewRequest']['rating']['maximum'] ?? null);

        $this->assertSame(0, $schemas['SaveTutorProfileRequest']['hourly_rate']['minimum'] ?? null);
        $this->assertSame(10, $schemas['StoreMaterialReportRequest']['reason']['minLength'] ?? null);
        $this->assertSame(1000, $schemas['StoreMaterialReportRequest']['reason']['maxLength'] ?? null);

        $this->assertSame(1, $schemas['StoreQuizRequest']['duration_minutes']['minimum'] ?? null);
        $this->assertSame(600, $schemas['StoreQuizRequest']['duration_minutes']['maximum'] ?? null);
    }
}
