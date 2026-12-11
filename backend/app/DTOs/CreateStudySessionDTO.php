<?php

namespace App\DTOs;

final readonly class CreateStudySessionDTO
{
    public function __construct(
        public int $studyGroupId,
        public string $title,
        public mixed $maxParticipants,
        public string $scheduledAt,
        public mixed $durationMinutes,
        public ?string $description = null,
        public ?string $meetingLink = null,
    ) {}

    /**
     * @param  array<string, mixed>  $validated
     */
    public static function fromArray(array $validated): self
    {
        return new self(
            studyGroupId: (int) $validated['study_group_id'],
            title: (string) $validated['title'],
            maxParticipants: $validated['max_participants'] ?? null,
            scheduledAt: (string) $validated['scheduled_at'],
            durationMinutes: $validated['duration_minutes'] ?? null,
            description: array_key_exists('description', $validated) ? ($validated['description'] !== null ? (string) $validated['description'] : null) : null,
            meetingLink: array_key_exists('meeting_link', $validated) ? ($validated['meeting_link'] !== null ? (string) $validated['meeting_link'] : null) : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'study_group_id' => $this->studyGroupId,
            'title' => $this->title,
            'description' => $this->description,
            'meeting_link' => $this->meetingLink,
            'max_participants' => $this->maxParticipants,
            'scheduled_at' => $this->scheduledAt,
            'duration_minutes' => $this->durationMinutes,
        ];
    }
}
