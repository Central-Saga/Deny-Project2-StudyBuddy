<?php

namespace App\Models;

use App\Exceptions\DomainInvariantException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property-read int|null $accepted_members_count
 * @property-read int|null $pending_members_count
 * @property-read int|null $rejected_members_count
 * @property-read int|null $group_admins_count
 * @property-read User|null $creator
 * @property-read Subject|null $subject
 * @property-read Collection<int, GroupMember> $members
 * @property-read Collection<int, StudySession> $sessions
 */
class StudyGroup extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'creator_id',
        'subject_id',
        'name',
        'slug',
        'description',
        'max_members',
        'is_private',
    ];

    protected function casts(): array
    {
        return [
            'creator_id' => 'integer',
            'subject_id' => 'integer',
            'max_members' => 'integer',
            'is_private' => 'boolean',
            'deleted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $group): void {
            $maxMembers = $group->getAttribute('max_members');
            if ($maxMembers !== null && ((int) $maxMembers < 2 || (int) $maxMembers > 100)) {
                throw DomainInvariantException::withMessages([
                    'max_members' => 'Kapasitas anggota grup harus antara 2 hingga 100.',
                ]);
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

    /**
     * @return HasMany<GroupMember, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(GroupMember::class);
    }

    /**
     * @return HasMany<StudySession, $this>
     */
    public function sessions(): HasMany
    {
        return $this->hasMany(StudySession::class);
    }
}
