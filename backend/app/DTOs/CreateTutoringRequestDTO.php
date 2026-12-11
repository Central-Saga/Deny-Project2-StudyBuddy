<?php

namespace App\DTOs;

final readonly class CreateTutoringRequestDTO
{
    public function __construct(
        public int $tutorProfileId,
        public int $subjectId,
        public string $topic,
        public string $scheduledAt,
        public mixed $durationMinutes,
        public ?string $notes = null,
    ) {}

    /**
     * @param  array<string, mixed>  $validated
     */
    public static function fromArray(array $validated): self
    {
        return new self(
            tutorProfileId: (int) $validated['tutor_profile_id'],
            subjectId: (int) $validated['subject_id'],
            topic: (string) $validated['topic'],
            scheduledAt: (string) $validated['scheduled_at'],
            durationMinutes: $validated['duration_minutes'] ?? null,
            notes: array_key_exists('notes', $validated) && $validated['notes'] !== null ? (string) $validated['notes'] : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'tutor_profile_id' => $this->tutorProfileId,
            'subject_id' => $this->subjectId,
            'topic' => $this->topic,
            'notes' => $this->notes,
            'scheduled_at' => $this->scheduledAt,
            'duration_minutes' => $this->durationMinutes,
        ];
    }
}
