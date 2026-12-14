<?php

namespace App\Http\Controllers\Admin;

use App\DTOs\AdminTutorFilterDTO;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\IndexAdminTutorsRequest;
use App\Http\Requests\Admin\UpdateTutorVerificationRequest;
use App\Models\TutorProfile;
use App\Services\AdminTutorService;
use Illuminate\Http\JsonResponse;

class AdminTutorController extends Controller
{
    public function __construct(private AdminTutorService $service) {}

    /**
     * Daftar seluruh tutor.
     */
    public function index(IndexAdminTutorsRequest $request): JsonResponse
    {
        $validated = $request->validated();

        return response()->json([
            'message' => 'Daftar tutor berhasil diambil.',
            'data' => $this->service->list(AdminTutorFilterDTO::fromArray($validated)),
        ]);
    }

    /**
     * Detail tutor.
     */
    public function show(TutorProfile $tutorProfile): JsonResponse
    {
        $data = $this->service->detail($tutorProfile->id);

        if (! $data) {
            return response()->json(['message' => 'Tutor tidak ditemukan.'], 404);
        }

        return response()->json([
            'message' => 'Detail tutor berhasil diambil.',
            'data' => $data,
        ]);
    }

    /**
     * Verify / Unverify tutor.
     */
    public function updateVerification(
        UpdateTutorVerificationRequest $request,
        TutorProfile $tutorProfile
    ): JsonResponse {
        $validated = $request->validated();

        $verified = (bool) $validated['is_verified'];

        $data = $this->service->updateVerification(
            $tutorProfile,
            $verified,
            $request->user()->id
        );

        return response()->json([
            'message' => $verified
                ? 'Tutor berhasil diverifikasi.'
                : 'Verifikasi tutor berhasil dibatalkan.',
            'data' => $data,
        ]);
    }
}
