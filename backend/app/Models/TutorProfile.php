<?php

namespace App\Models;

use App\Exceptions\DomainInvariantException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TutorProfile extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'bio',
        'hourly_rate',
        'is_verified',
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

            if (
                $profile->hourly_rate !== null
                && ((float) $profile->hourly_rate < 0 || (float) $profile->hourly_rate > 99999999.99)
            ) {
                $errors['hourly_rate'] = 'Tarif per jam tutor tidak boleh negatif.';
            }

            if (
                $profile->rating_avg !== null
                && ((float) $profile->rating_avg < 0 || (float) $profile->rating_avg > 5)
            ) {
                $errors['rating_avg'] = 'Rata-rata rating tutor harus antara 0 hingga 5.';
            }

            if ($profile->reviews_count !== null && $profile->reviews_count < 0) {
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
