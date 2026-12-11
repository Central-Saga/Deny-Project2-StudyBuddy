<?php

namespace App\Models;

use App\Exceptions\DomainInvariantException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class TutoringRequest extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'student_id',
        'tutor_profile_id',
        'subject_id',
        'topic',
        'notes',
        'scheduled_at',
        'duration_minutes',
        'status',
        'meeting_link',
    ];

    protected function casts(): array
    {
        return [
            'student_id' => 'integer',
            'tutor_profile_id' => 'integer',
            'subject_id' => 'integer',
            'scheduled_at' => 'datetime',
            'duration_minutes' => 'integer',
            'status' => 'string',
            'session_format' => 'string',
            'deleted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $request): void {
            $errors = [];

            $durationMinutes = $request->getAttribute('duration_minutes');
            if ($durationMinutes !== null && ((int) $durationMinutes < 30 || (int) $durationMinutes > 240)) {
                $errors['duration_minutes'] = 'Durasi tutoring harus antara 30 hingga 240 menit.';
            }

            if ($request->exists && $request->isDirty('status')) {
                $originalStatus = (string) $request->getOriginal('status');

                if (in_array($originalStatus, ['completed', 'rejected', 'cancelled'], true)) {
                    $errors['status'] = 'Status permintaan tutoring yang sudah final tidak dapat diubah.';
                }
            }

            if ($errors !== []) {
                throw DomainInvariantException::withMessages($errors);
            }
        });
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function tutorProfile(): BelongsTo
    {
        return $this->belongsTo(TutorProfile::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function review(): HasOne
    {
        return $this->hasOne(TutoringReview::class);
    }
}
