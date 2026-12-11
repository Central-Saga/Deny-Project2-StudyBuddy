import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { existsSync, readdirSync, readFileSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';
import { z } from 'zod';
import {
  apiGet,
  apiMutate,
  clearApiCache,
  createLatestRequestController,
  subscribeCacheInvalidation,
} from '@/lib/api';

const FRONTEND_ROOT = process.cwd();

function collectSourceFiles(dir: string): string[] {
  const results: string[] = [];

  for (const entry of readdirSync(dir)) {
    const fullPath = join(dir, entry);
    const stat = statSync(fullPath);

    if (stat.isDirectory()) {
      results.push(...collectSourceFiles(fullPath));
    } else if (fullPath.endsWith('.ts') || fullPath.endsWith('.tsx')) {
      results.push(fullPath);
    }
  }

  return results;
}

function createDeferred<T>() {
  let resolve!: (value: T) => void;
  let reject!: (reason?: unknown) => void;
  const promise = new Promise<T>((res, rej) => {
    resolve = res;
    reject = rej;
  });

  return { promise, resolve, reject };
}

describe('Issue #208 — Centralized API Client, Cache Invalidation, and Anti-Race Audit', () => {
  const originalFetch = globalThis.fetch;

  beforeEach(() => {
    clearApiCache();
  });

  afterEach(() => {
    globalThis.fetch = originalFetch;
    clearApiCache();
    vi.restoreAllMocks();
  });

  it('centralizes all HTTP fetch calls inside frontend/lib/api with 0 raw fetch/axios outside api/', () => {
    const requiredModules = [
      join(FRONTEND_ROOT, 'lib', 'api', 'client.ts'),
      join(FRONTEND_ROOT, 'lib', 'api', 'cache.ts'),
      join(FRONTEND_ROOT, 'lib', 'api', 'race.ts'),
      join(FRONTEND_ROOT, 'lib', 'api', 'index.ts'),
    ];

    for (const modulePath of requiredModules) {
      expect(existsSync(modulePath), `Missing centralized API module: ${modulePath}`).toBe(true);
    }

    const scanRoots = [
      join(FRONTEND_ROOT, 'app'),
      join(FRONTEND_ROOT, 'components'),
      join(FRONTEND_ROOT, 'hooks'),
      join(FRONTEND_ROOT, 'lib'),
      join(FRONTEND_ROOT, 'types'),
    ];

    const violations: string[] = [];

    for (const root of scanRoots) {
      for (const filePath of collectSourceFiles(root)) {
        const relPath = relative(FRONTEND_ROOT, filePath).replaceAll('\\', '/');

        if (relPath.startsWith('lib/api/')) {
          continue;
        }

        const content = readFileSync(filePath, 'utf8');
        if (/(?<![A-Za-z0-9_.$])fetch\s*\(/.test(content) || /\baxios\b/i.test(content)) {
          violations.push(relPath);
        }
      }
    }

    expect(violations).toEqual([]);
  });

  it('invalidates cached list queries automatically after POST/PATCH/DELETE mutations (create -> list)', async () => {
    const groupListSchema = z.object({
      data: z.array(z.object({ id: z.number(), name: z.string() })),
    });
    const createGroupSchema = z.object({
      data: z.object({ id: z.number(), name: z.string() }),
    });

    const groups = [{ id: 1, name: 'Grup Awal' }];
    let getHits = 0;

    globalThis.fetch = vi.fn(async (input: RequestInfo | URL, init?: RequestInit) => {
      const url = typeof input === 'string' ? input : input.toString();
      const method = (init?.method ?? 'GET').toUpperCase();

      if (method === 'GET' && url.endsWith('/api/v1/groups')) {
        getHits++;
        return new Response(JSON.stringify({ data: [...groups] }), {
          status: 200,
          headers: { 'Content-Type': 'application/json' },
        });
      }

      if (method === 'POST' && url.endsWith('/api/v1/groups')) {
        const created = { id: 2, name: 'Grup Baru Audit' };
        groups.push(created);
        return new Response(JSON.stringify({ data: created }), {
          status: 201,
          headers: { 'Content-Type': 'application/json' },
        });
      }

      return new Response(JSON.stringify({ message: 'Not found' }), {
        status: 404,
        headers: { 'Content-Type': 'application/json' },
      });
    }) as typeof fetch;

    const invalidatedEvents: string[][] = [];
    const unsubscribe = subscribeCacheInvalidation((tags) => {
      invalidatedEvents.push([...tags]);
    });

    // 1. First GET populates cache
    const firstList = await apiGet('/api/v1/groups', groupListSchema);
    expect(firstList.data.map((g) => g.name)).toEqual(['Grup Awal']);
    expect(getHits).toBe(1);

    // 2. Second GET before mutation is served from cache
    const cachedList = await apiGet('/api/v1/groups', groupListSchema);
    expect(cachedList.data.map((g) => g.name)).toEqual(['Grup Awal']);
    expect(getHits).toBe(1);

    // 3. POST mutation creates new group and automatically invalidates 'groups' cache tag
    const created = await apiMutate(
      'POST',
      '/api/v1/groups',
      createGroupSchema,
      { name: 'Grup Baru Audit' },
      { idempotencyKey: 'idem-group-create-1' }
    );
    expect(created.response.status).toBe(201);
    expect(invalidatedEvents.some((tags) => tags.includes('groups'))).toBe(true);

    // 4. Subsequent GET fetches fresh list containing the newly created group (no stale data)
    const refreshedList = await apiGet('/api/v1/groups', groupListSchema);
    expect(getHits).toBe(2);
    expect(refreshedList.data.map((g) => g.name)).toContain('Grup Baru Audit');

    unsubscribe();
  });

  it('prevents race conditions across sequential requests via AbortController and monotonic sequence guard', async () => {
    const controller = createLatestRequestController();
    const slowFirst = createDeferred<string>();
    const fastSecond = createDeferred<string>();

    let firstSignal: AbortSignal | null = null;
    let secondSignal: AbortSignal | null = null;
    let activeViewState = '';

    const runFirst = controller
      .run(async (signal) => {
        firstSignal = signal;
        return slowFirst.promise;
      })
      .then((result) => {
        if (result.status === 'ok') {
          activeViewState = result.data;
        }
        return result;
      });

    // Start second navigation/request before first resolves
    const runSecond = controller
      .run(async (signal) => {
        secondSignal = signal;
        return fastSecond.promise;
      })
      .then((result) => {
        if (result.status === 'ok') {
          activeViewState = result.data;
        }
        return result;
      });

    // First request must be immediately aborted when second starts
    expect(firstSignal).not.toBeNull();
    expect(firstSignal!.aborted).toBe(true);
    expect(secondSignal).not.toBeNull();
    expect(secondSignal!.aborted).toBe(false);

    // Second request finishes first with fresh state
    fastSecond.resolve('/categories:fresh');
    const secondOutcome = await runSecond;
    expect(secondOutcome.status).toBe('ok');
    expect(activeViewState).toBe('/categories:fresh');

    // First (stale) request resolves late -> must be ignored and never overwrite activeViewState
    slowFirst.resolve('/old-page:stale');
    const firstOutcome = await runFirst;
    expect(firstOutcome.status).toBe('stale');
    expect(activeViewState).toBe('/categories:fresh');
  });
});
