<?php

namespace App\Models;

use App\Exceptions\DomainInvariantException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $scheduled_at
 * @property-read User|null $host
 * @property-read StudyGroup $studyGroup
 * @property-read Subject|null $subject
 * @property-read Collection<int, SessionParticipant> $participants
 */
class StudySession extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'host_id',
        'study_group_id',
        'subject_id',
        'title',
        'description',
        'meeting_link',
        'max_participants',
        'scheduled_at',
        'duration_minutes',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'host_id' => 'integer',
            'study_group_id' => 'integer',
            'subject_id' => 'integer',
            'max_participants' => 'integer',
            'scheduled_at' => 'datetime',
            'duration_minutes' => 'integer',
            'status' => 'string',
            'deleted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $session): void {
            $errors = [];

            $maxParticipants = $session->getAttribute('max_participants');
            if ($maxParticipants !== null && ((int) $maxParticipants < 2 || (int) $maxParticipants > 100)) {
                $errors['max_participants'] = 'Kapasitas peserta sesi harus antara 2 hingga 100.';
            }

            $durationMinutes = $session->getAttribute('duration_minutes');
            if ($durationMinutes !== null && ((int) $durationMinutes < 15 || (int) $durationMinutes > 480)) {
                $errors['duration_minutes'] = 'Durasi sesi belajar harus antara 15 hingga 480 menit.';
            }

            if ($errors !== []) {
                throw DomainInvariantException::withMessages($errors);
            }
        });
    }

    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_id');
    }

    public function studyGroup(): BelongsTo
    {
        return $this->belongsTo(StudyGroup::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /**
     * @return HasMany<SessionParticipant, $this>
     */
    public function participants(): HasMany
    {
        return $this->hasMany(SessionParticipant::class);
    }
}
