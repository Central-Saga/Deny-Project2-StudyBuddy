<?php

namespace App\Models;

use RuntimeException;
use Spatie\Activitylog\Models\Activity;

class ActivityLog extends Activity
{
    protected $table = 'activity_log';

    /** @var array<int, string> */
    public $guarded = ['id'];

    /** @var list<string> */
    protected $fillable = [
        'log_name',
        'description',
        'subject_type',
        'subject_id',
        'event',
        'causer_type',
        'causer_id',
        'attribute_changes',
        'properties',
        'batch_uuid',
    ];

    protected function casts(): array
    {
        return [
            'attribute_changes' => 'collection',
            'properties' => 'collection',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new RuntimeException('Audit trail activity_log bersifat append-only dan tidak dapat diubah.');
        });

        static::deleting(static function (): never {
            throw new RuntimeException('Audit trail activity_log bersifat append-only dan tidak dapat dihapus.');
        });
    }
}
