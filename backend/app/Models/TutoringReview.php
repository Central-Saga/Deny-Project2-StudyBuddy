<?php

namespace App\Models;

use App\Exceptions\DomainInvariantException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property-read User|null $student
 */
class TutoringReview extends Model
{
    use HasFactory;

    protected $fillable = [
        'tutoring_request_id',
        'student_id',
        'tutor_profile_id',
        'rating',
        'comment',
    ];

    protected function casts(): array
    {
        return [
            'tutoring_request_id' => 'integer',
            'student_id' => 'integer',
            'tutor_profile_id' => 'integer',
            'rating' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $review): void {
            $rating = $review->getAttribute('rating');
            if ($rating !== null && ((int) $rating < 1 || (int) $rating > 5)) {
                throw DomainInvariantException::withMessages([
                    'rating' => 'Rating ulasan tutoring harus antara 1 hingga 5.',
                ]);
            }
        });
    }

    public function tutoringRequest(): BelongsTo
    {
        return $this->belongsTo(TutoringRequest::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function tutorProfile(): BelongsTo
    {
        return $this->belongsTo(TutorProfile::class);
    }
}
