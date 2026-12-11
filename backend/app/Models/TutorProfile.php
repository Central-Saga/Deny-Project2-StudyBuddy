<?php

namespace App\Models;

use App\Exceptions\DomainInvariantException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $verified_at
 */
class TutorProfile extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'bio',
        'hourly_rate',
        'status',
        'rating_avg',
        'reviews_count',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'hourly_rate' => 'decimal:2',
            'is_verified' => 'boolean',
            'status' => 'string',
            'rating_avg' => 'decimal:2',
            'reviews_count' => 'integer',
            'format_online' => 'boolean',
            'format_offline' => 'boolean',
            'verified_by' => 'integer',
            'verified_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $profile): void {
            $errors = [];

            $hourlyRate = $profile->getAttribute('hourly_rate');
            if ($hourlyRate !== null && ((float) $hourlyRate < 0 || (float) $hourlyRate > 99999999.99)) {
                $errors['hourly_rate'] = 'Tarif per jam tutor tidak boleh negatif.';
            }

            $ratingAvg = $profile->getAttribute('rating_avg');
            if ($ratingAvg !== null && ((float) $ratingAvg < 0 || (float) $ratingAvg > 5)) {
                $errors['rating_avg'] = 'Rata-rata rating tutor harus antara 0 hingga 5.';
            }

            $reviewsCount = $profile->getAttribute('reviews_count');
            if ($reviewsCount !== null && (int) $reviewsCount < 0) {
                $errors['reviews_count'] = 'Jumlah ulasan tutor tidak boleh negatif.';
            }

            if ($errors !== []) {
                throw DomainInvariantException::withMessages($errors);
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'verified_by'
        );
    }

    public function subjects(): HasMany
    {
        return $this->hasMany(
            TutorSubject::class
        );
    }

    public function availabilities(): HasMany
    {
        return $this->hasMany(
            TutorAvailability::class
        );
    }

    public function tutoringRequests(): HasMany
    {
        return $this->hasMany(
            TutoringRequest::class
        );
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(
            TutoringReview::class
        );
    }
}
