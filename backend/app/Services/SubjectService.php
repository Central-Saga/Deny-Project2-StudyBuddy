<?php

namespace App\Services;

use App\Models\Subject;
use Illuminate\Support\Facades\Cache;

class SubjectService
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function list(): array
    {
        return Cache::remember(
            'subjects:list',
            config('cache.ttl'),
            fn () => Subject::query()
                ->select('id', 'code', 'name')
                ->orderBy('name')
                ->limit(200)
                ->get()
                ->map(fn (Subject $subject) => $subject->only(['id', 'code', 'name']))
                ->all()
        );
    }
}
