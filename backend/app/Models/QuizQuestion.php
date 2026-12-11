<?php

namespace App\Models;

use App\Exceptions\DomainInvariantException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuizQuestion extends Model
{
    use HasFactory;

    protected $fillable = [
        'quiz_id',
        'question_text',
        'question_type',
        'points',
        'order',
    ];

    protected function casts(): array
    {
        return [
            'quiz_id' => 'integer',
            'question_type' => 'string',
            'points' => 'integer',
            'order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $question): void {
            if ($question->points !== null && ($question->points < 1 || $question->points > 100)) {
                throw DomainInvariantException::withMessages([
                    'points' => 'Poin pertanyaan kuis harus antara 1 hingga 100.',
                ]);
            }
        });
    }

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    public function options(): HasMany
    {
        return $this->hasMany(QuizOption::class);
    }
}
