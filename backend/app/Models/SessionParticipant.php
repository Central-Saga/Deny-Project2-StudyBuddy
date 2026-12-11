<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $joined_at
 * @property-read User|null $user
 */
class SessionParticipant extends Model
{
    use HasFactory;

    protected $fillable = [
        'study_session_id',
        'user_id',
        'status',
        'joined_at',
    ];

    protected function casts(): array
    {
        return [
            'study_session_id' => 'integer',
            'user_id' => 'integer',
            'role' => 'string',
            'status' => 'string',
            'joined_at' => 'datetime',
        ];
    }

    public function studySession(): BelongsTo
    {
        return $this->belongsTo(StudySession::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
