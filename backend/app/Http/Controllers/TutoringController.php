<?php

namespace App\Http\Controllers;

use App\DTOs\CreateTutoringRequestDTO;
use App\DTOs\TutorFilterDTO;
use App\DTOs\TutoringSessionDTO;
use App\DTOs\UpsertTutorProfileDTO;
use App\Http\Requests\SaveTutorProfileRequest;
use App\Http\Requests\SearchTutorsRequest;
use App\Http\Requests\StoreTutoringRequest;
use App\Http\Requests\UpdateTutoringRequestStatusRequest;
use App\Http\Requests\UpdateTutoringSessionRequest;
use App\Http\Requests\UpdateTutorProfileStatusRequest;
use App\Services\Tutoring\TutoringException;
use App\Services\TutoringService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TutoringController extends Controller
{
    public function __construct(private readonly TutoringService $service) {}

    public function tutors(SearchTutorsRequest $request): JsonResponse
    {
        return response()->json(
            $this->service->listTutors($request->user()->id, TutorFilterDTO::fromArray($request->validated()))
        );
    }

    public function myProfile(Request $request): JsonResponse
    {
        return response()->json($this->service->myProfile($request->user()->id));
    }

    public function saveProfile(SaveTutorProfileRequest $request): JsonResponse
    {
        try {
            $profile = $this->service->saveProfile(
                $request->user()->id,
                UpsertTutorProfileDTO::fromArray($request->validated())
            );
        } catch (TutoringException $e) {
            return $this->error($e);
        }

        return response()->json([
            'message' => 'Profil tutor berhasil disimpan.',
            'data' => $profile,
        ]);
    }

    public function updateProfileStatus(UpdateTutorProfileStatusRequest $request): JsonResponse
    {
        $validated = $request->validated();

        try {
            $this->service->updateProfileStatus($request->user()->id, $validated['status']);
        } catch (TutoringException $e) {
            return $this->error($e);
        }

        return response()->json([
            'message' => $validated['status'] === 'active'
                ? 'Mode tutor berhasil diaktifkan.'
                : 'Mode tutor berhasil dinonaktifkan.',
            'status' => $validated['status'],
        ]);
    }

    public function requests(Request $request): JsonResponse
    {
        return response()->json($this->service->requests($request->user()->id));
    }

    public function createRequest(StoreTutoringRequest $request): JsonResponse
    {
        try {
            $requestId = $this->service->createRequest(
                $request->user()->id,
                CreateTutoringRequestDTO::fromArray($request->validated())
            );
        } catch (TutoringException $e) {
            return $this->error($e);
        }

        return response()->json([
            'message' => 'Permintaan tutoring berhasil dikirim.',
            'request_id' => $requestId,
        ], 201);
    }

    public function updateStatus(int $id, UpdateTutoringRequestStatusRequest $request): JsonResponse
    {
        $validated = $request->validated();

        try {
            $data = $this->service->updateStatus(
                $id,
                $request->user()->id,
                $validated['status'],
                fn () => TutoringSessionDTO::fromArray($validated)
            );
        } catch (TutoringException $e) {
            return $this->error($e);
        }

        return response()->json(['message' => 'Status tutoring berhasil diperbarui.', 'data' => $data]);
    }

    public function updateSession(int $id, UpdateTutoringSessionRequest $request): JsonResponse
    {
        $validated = $request->validated();

        try {
            $data = $this->service->updateSession(
                $id,
                $request->user()->id,
                fn () => TutoringSessionDTO::fromArray($validated)
            );
        } catch (TutoringException $e) {
            return $this->error($e);
        }

        return response()->json(['message' => 'Detail sesi tutoring berhasil diperbarui.', 'data' => $data]);
    }

    private function error(TutoringException $e): JsonResponse
    {
        return response()->json(['message' => $e->getMessage()], $e->status());
    }
}
