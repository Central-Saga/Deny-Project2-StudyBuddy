<?php

namespace App\Models;

use App\Exceptions\DomainInvariantException;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 */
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

            $score = $attempt->getAttribute('score');
            if ($score !== null && ((int) $score < 0 || (int) $score > 100)) {
                $errors['score'] = 'Skor percobaan kuis harus antara 0 hingga 100.';
            }

            $totalPoints = $attempt->getAttribute('total_points');
            if ($totalPoints !== null && (int) $totalPoints < 0) {
                $errors['total_points'] = 'Total poin percobaan kuis tidak boleh negatif.';
            }

            $startedAt = $attempt->getAttribute('started_at');
            $completedAt = $attempt->getAttribute('completed_at');
            if (
                $startedAt instanceof CarbonInterface
                && $completedAt instanceof CarbonInterface
                && $completedAt->lt($startedAt)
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
