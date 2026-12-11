<?php

namespace App\Models;

use App\Exceptions\DomainInvariantException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuizAttempt extends Model
{
    use HasFactory;

    protected $fillable = [
        'quiz_id',
        'user_id',
        'score',
        'total_points',
        'started_at',
        'completed_at',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'quiz_id' => 'integer',
            'user_id' => 'integer',
            'score' => 'integer',
            'total_points' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'status' => 'string',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $attempt): void {
            $errors = [];

            if ($attempt->score !== null && ($attempt->score < 0 || $attempt->score > 100)) {
                $errors['score'] = 'Skor percobaan kuis harus antara 0 hingga 100.';
            }

            if ($attempt->total_points !== null && $attempt->total_points < 0) {
                $errors['total_points'] = 'Total poin percobaan kuis tidak boleh negatif.';
            }

            if (
                $attempt->started_at !== null
                && $attempt->completed_at !== null
                && $attempt->completed_at->lt($attempt->started_at)
            ) {
                $errors['completed_at'] = 'Waktu selesai percobaan tidak boleh lebih awal dari waktu mulai.';
            }

            if ($errors !== []) {
                throw DomainInvariantException::withMessages($errors);
            }
        });
    }

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(QuizAnswer::class);
    }
}
