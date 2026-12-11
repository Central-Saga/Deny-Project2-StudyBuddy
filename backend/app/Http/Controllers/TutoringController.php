<?php

namespace App\Http\Controllers;

use App\DTOs\CreateTutoringRequestDTO;
use App\DTOs\TutorFilterDTO;
use App\DTOs\TutoringSessionDTO;
use App\DTOs\UpsertTutorProfileDTO;
use App\Http\Requests\SaveTutorProfileRequest;
use App\Http\Requests\StoreTutoringRequest;
use App\Services\Tutoring\TutoringException;
use App\Services\TutoringService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TutoringController extends Controller
{
    public function __construct(private readonly TutoringService $service) {}

    public function tutors(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'subject_id' => ['nullable', 'integer', 'exists:subjects,id'],
            'format' => ['nullable', 'in:online,offline'],
            'day_of_week' => ['nullable', 'integer', 'min:0', 'max:6', 'required_with:time'],
            'time' => ['nullable', 'date_format:H:i'],
        ]);

        return response()->json(
            $this->service->listTutors($request->user()->id, TutorFilterDTO::fromArray($validated))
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

    public function updateProfileStatus(Request $request): JsonResponse
    {
        $validated = $request->validate(['status' => ['required', 'in:active,inactive']]);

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

    public function updateStatus(int $id, Request $request): JsonResponse
    {
        $validated = $request->validate(['status' => ['required', 'in:accepted,rejected,completed,cancelled']]);

        try {
            $data = $this->service->updateStatus(
                $id,
                $request->user()->id,
                $validated['status'],
                fn () => $this->validatedSession($request)
            );
        } catch (TutoringException $e) {
            return $this->error($e);
        }

        return response()->json(['message' => 'Status tutoring berhasil diperbarui.', 'data' => $data]);
    }

    public function updateSession(int $id, Request $request): JsonResponse
    {
        try {
            $data = $this->service->updateSession(
                $id,
                $request->user()->id,
                fn () => $this->validatedSession($request)
            );
        } catch (TutoringException $e) {
            return $this->error($e);
        }

        return response()->json(['message' => 'Detail sesi tutoring berhasil diperbarui.', 'data' => $data]);
    }

    private function validatedSession(Request $request): TutoringSessionDTO
    {
        return TutoringSessionDTO::fromArray($request->validate([
            'scheduled_at' => ['required', 'date', 'after:now'],
            'duration_minutes' => ['required', 'integer', 'min:30', 'max:240'],
            'session_format' => ['required', 'in:online,offline'],
            'meeting_link' => ['nullable', 'url', 'max:1000'],
            'location' => ['nullable', 'string', 'max:500'],
            'session_notes' => ['nullable', 'string', 'max:5000'],
        ]));
    }

    private function error(TutoringException $e): JsonResponse
    {
        return response()->json(['message' => $e->getMessage()], $e->status());
    }
}
