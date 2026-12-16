<?php

namespace App\Services;

use App\Models\Subject;

class SubjectService
{
    public function __construct(
        private readonly ?ResilientCacheService $cache = null
    ) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function list(): array
    {
        $ttlSeconds = max(1, (int) config('cache.ttl.subjects', 3600));

        $result = ($this->cache ?? app(ResilientCacheService::class))->remember(
            'subjects:list',
            $ttlSeconds,
            static fn (): array => Subject::query()
                ->select('id', 'code', 'name')
                ->orderBy('name')
                ->limit(200)
                ->get()
                ->map(static fn (Subject $subject): array => $subject->only(['id', 'code', 'name']))
                ->all()
        );

        return is_array($result) ? $result : [];
    }
}
