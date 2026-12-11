import type { z } from 'zod';

export type CacheInvalidationListener = (tags: readonly string[]) => void;

interface CacheEntry<T = unknown> {
  data: T;
  tags: readonly string[];
  expiresAt: number;
}

const DEFAULT_CACHE_TTL_MS = 30_000;

const cacheStore = new Map<string, CacheEntry>();
const invalidationListeners = new Set<CacheInvalidationListener>();

export function normalizeCacheKey(url: string): string {
  return url.trim().replace(/\/+$/, '');
}

export function deriveCacheTagsFromUrl(url: string): string[] {
  const pathname = url.split('?')[0].toLowerCase();
  const tags = new Set<string>();

  if (pathname.includes('/admin/users')) tags.add('admin-users');
  if (pathname.includes('/admin/tutors')) tags.add('admin-tutors');
  if (pathname.includes('/admin/groups')) {
    tags.add('admin-groups');
    tags.add('groups');
  }
  if (pathname.includes('/admin/quizzes')) {
    tags.add('admin-quizzes');
    tags.add('quizzes');
  }
  if (pathname.includes('/admin/material-reports')) {
    tags.add('admin-reports');
    tags.add('materials');
  }
  if (pathname.includes('/admin/dashboard')) tags.add('admin-dashboard');

  if (pathname.includes('/groups')) {
    tags.add('groups');
    tags.add('admin-groups');
    tags.add('admin-dashboard');
  }
  if (pathname.includes('/study-sessions')) {
    tags.add('study-sessions');
    tags.add('groups');
    tags.add('admin-dashboard');
  }
  if (pathname.includes('/materials')) {
    tags.add('materials');
    tags.add('admin-reports');
    tags.add('admin-dashboard');
  }
  if (pathname.includes('/quizzes')) {
    tags.add('quizzes');
    tags.add('admin-quizzes');
    tags.add('admin-dashboard');
  }
  if (pathname.includes('/tutoring')) {
    tags.add('tutoring');
    tags.add('admin-tutors');
    tags.add('admin-dashboard');
  }
  if (pathname.includes('/notifications')) tags.add('notifications');
  if (pathname.includes('/budd')) tags.add('buddies');
  if (pathname.includes('/profile') || pathname.endsWith('/me')) tags.add('profile');
  if (pathname.includes('/subjects')) tags.add('subjects');

  if (tags.size === 0) {
    const cleanPath = pathname.replace(/^https?:\/\/[^/]+/i, '');
    tags.add(cleanPath || '/');
  }

  return Array.from(tags);
}

export function getCachedApiEntry<T>(
  key: string,
  schema: z.ZodType<T>
): T | undefined {
  const normalized = normalizeCacheKey(key);
  const entry = cacheStore.get(normalized);

  if (!entry) {
    return undefined;
  }

  if (Date.now() > entry.expiresAt) {
    cacheStore.delete(normalized);
    return undefined;
  }

  const parsed = schema.safeParse(entry.data);
  if (!parsed.success) {
    cacheStore.delete(normalized);
    return undefined;
  }

  return parsed.data;
}

export function setCachedApiEntry<T>(
  key: string,
  data: T,
  tags?: readonly string[],
  ttlMs: number = DEFAULT_CACHE_TTL_MS
): void {
  const normalized = normalizeCacheKey(key);
  const resolvedTags = tags && tags.length > 0 ? tags : deriveCacheTagsFromUrl(normalized);

  cacheStore.set(normalized, {
    data,
    tags: resolvedTags,
    expiresAt: Date.now() + Math.max(1, ttlMs),
  });
}

export function invalidateApiCache(tagsOrPrefix: string | readonly string[]): number {
  const targets = Array.isArray(tagsOrPrefix) ? tagsOrPrefix : [tagsOrPrefix];
  const normalizedTargets = targets.map((target) => target.toLowerCase().trim()).filter(Boolean);

  if (normalizedTargets.length === 0) {
    return 0;
  }

  let removed = 0;

  for (const [key, entry] of cacheStore.entries()) {
    const keyLower = key.toLowerCase();
    const matchesTag = entry.tags.some((tag) => normalizedTargets.includes(tag.toLowerCase()));
    const matchesPrefix = normalizedTargets.some((target) => keyLower.includes(target));

    if (matchesTag || matchesPrefix) {
      cacheStore.delete(key);
      removed++;
    }
  }

  for (const listener of invalidationListeners) {
    listener(normalizedTargets);
  }

  return removed;
}

export function clearApiCache(): void {
  cacheStore.clear();
  for (const listener of invalidationListeners) {
    listener(['*']);
  }
}

export function getApiCacheSize(): number {
  return cacheStore.size;
}

export function subscribeCacheInvalidation(listener: CacheInvalidationListener): () => void {
  invalidationListeners.add(listener);

  return () => {
    invalidationListeners.delete(listener);
  };
}
