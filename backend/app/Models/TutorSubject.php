<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TutorSubject extends Model
{
    use HasFactory;

    protected $fillable = [
        'tutor_profile_id',
        'subject_id',
        'proficiency_level',
    ];

    protected function casts(): array
    {
        return [
            'tutor_profile_id' => 'integer',
            'subject_id' => 'integer',
            'proficiency_level' => 'string',
        ];
    }

    public function tutorProfile(): BelongsTo
    {
        return $this->belongsTo(TutorProfile::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }
}
