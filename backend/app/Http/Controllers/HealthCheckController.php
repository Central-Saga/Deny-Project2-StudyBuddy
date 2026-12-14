<?php

namespace App\Http\Controllers;

use App\Services\HealthCheckService;
use Illuminate\Http\JsonResponse;

class HealthCheckController extends Controller
{
    public function __construct(
        private readonly HealthCheckService $healthCheck
    ) {}

    public function up(): JsonResponse
    {
        return $this->readiness();
    }

    public function liveness(): JsonResponse
    {
        return response()->json($this->healthCheck->liveness(), 200);
    }

    public function readiness(): JsonResponse
    {
        $result = $this->healthCheck->readiness();

        return response()->json(
            $result['payload'],
            $result['healthy'] ? 200 : 503
        );
    }
}
