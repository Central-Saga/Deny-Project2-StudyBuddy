<?php

namespace App\Http\Controllers;

use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function __construct(
        private readonly NotificationService $notificationService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $perPage = max(1, min($request->integer('per_page', 50), 100));

        return response()->json(
            $this->notificationService->listForUser($request->user(), $perPage)
        );
    }

    public function markRead(string $id, Request $request): JsonResponse
    {
        if (! $this->notificationService->markRead($request->user(), $id)) {
            return response()->json([
                'message' => 'Notifikasi tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'message' => 'Notifikasi ditandai sudah dibaca.',
        ]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $this->notificationService->markAllRead($request->user());

        return response()->json([
            'message' => 'Semua notifikasi sudah dibaca.',
        ]);
    }
}
