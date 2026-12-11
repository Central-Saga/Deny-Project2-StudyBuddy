<?php

namespace App\Models;

use App\Exceptions\DomainInvariantException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Quiz extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'creator_id',
        'subject_id',
        'title',
        'slug',
        'description',
        'duration_minutes',
        'pass_score',
        'max_attempts',
        'is_published',
    ];

    protected function casts(): array
    {
        return [
            'creator_id' => 'integer',
            'subject_id' => 'integer',
            'duration_minutes' => 'integer',
            'pass_score' => 'integer',
            'max_attempts' => 'integer',
            'is_published' => 'boolean',
            'admin_disabled_at' => 'datetime',
            'admin_disabled_by' => 'integer',
            'admin_disabled_was_published' => 'boolean',
            'deleted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $quiz): void {
            $errors = [];

            if (
                $quiz->duration_minutes !== null
                && ($quiz->duration_minutes < 1 || $quiz->duration_minutes > 600)
            ) {
                $errors['duration_minutes'] = 'Durasi kuis harus antara 1 hingga 600 menit.';
            }

            if (
                $quiz->max_attempts !== null
                && ($quiz->max_attempts < 1 || $quiz->max_attempts > 100)
            ) {
                $errors['max_attempts'] = 'Batas percobaan kuis harus antara 1 hingga 100.';
            }

            $passScore = $quiz->getAttribute('pass_score');
            if ($passScore !== null && ((int) $passScore < 0 || (int) $passScore > 100)) {
                $errors['pass_score'] = 'Nilai lulus kuis harus antara 0 hingga 100.';
            }

            if ($errors !== []) {
                throw DomainInvariantException::withMessages($errors);
            }
        });
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(QuizQuestion::class);
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class);
    }
}
