<?php

namespace App\Http\Resources;

use App\Models\StudySession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StudySession
 */
class StudySessionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isJoined = (bool) ($this->is_joined ?? false);

        $authUser = $request->user();
        $isHost =
            (int) $this->host_id ===
            (int) ($authUser !== null ? $authUser->id : 0);

        return [
            'id' => $this->id,
            'host_id' => $this->host_id,
            'study_group_id' => $this->study_group_id,
            'subject_id' => $this->subject_id,
            'title' => $this->title,
            'description' => $this->description,

            'meeting_link' => ($isJoined || $isHost)
                    ? $this->meeting_link
                    : null,

            'max_participants' => $this->max_participants,
            'scheduled_at' => $this->scheduled_at?->toIso8601String(),
            'duration_minutes' => $this->duration_minutes,
            'status' => $this->status,
            'participants_count' => $this->whenCounted(
                'participants',
                fn () => (int) $this->participants_count,
                (int) ($this->participants_count ?? 0)
            ),
            'is_joined' => $isJoined || $isHost,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),

            'host' => UserResource::make(
                $this->whenLoaded('host')
            ),

            'study_group' => StudyGroupResource::make(
                $this->whenLoaded('studyGroup')
            ),

            'subject' => SubjectResource::make(
                $this->whenLoaded('subject')
            ),

            'participants' => SessionParticipantResource::collection(
                $this->whenLoaded('participants')
            ),
        ];
    }
}
