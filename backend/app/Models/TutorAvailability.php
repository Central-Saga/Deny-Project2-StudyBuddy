<?php

namespace App\Models;

use App\Exceptions\DomainInvariantException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TutorAvailability extends Model
{
    use HasFactory;

    protected $fillable = [
        'tutor_profile_id',
        'day_of_week',
        'start_time',
        'end_time',
        'is_recurring',
    ];

    protected function casts(): array
    {
        return [
            'tutor_profile_id' => 'integer',
            'day_of_week' => 'integer',
            'is_recurring' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $availability): void {
            $errors = [];

            if (
                $availability->day_of_week !== null
                && ($availability->day_of_week < 0 || $availability->day_of_week > 6)
            ) {
                $errors['day_of_week'] = 'Hari ketersediaan harus antara 0 hingga 6.';
            }

            if (
                $availability->start_time !== null
                && $availability->end_time !== null
                && (string) $availability->end_time <= (string) $availability->start_time
            ) {
                $errors['end_time'] = 'Jam selesai ketersediaan harus setelah jam mulai.';
            }

            if ($errors !== []) {
                throw DomainInvariantException::withMessages($errors);
            }
        });
    }

    public function tutorProfile(): BelongsTo
    {
        return $this->belongsTo(TutorProfile::class);
    }
}
