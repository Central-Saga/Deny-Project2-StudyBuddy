// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { http, HttpResponse } from 'msw';
import { z } from 'zod';
import {
  ApiValidationError,
  apiFetch,
  apiFetchJson,
  apiGet,
  apiMutate,
  clearApiCache,
  createLatestRequestController,
  deriveCacheTagsFromUrl,
  extractFieldErrors,
  extractZodFieldErrors,
  getApiCacheSize,
  getCachedApiEntry,
  getUnmappedFieldErrors,
  invalidateApiCache,
  isAbortError,
  parseApiError,
  serverApiFetch,
  setCachedApiEntry,
  subscribeCacheInvalidation,
} from '@/lib/api';
import {
  ApiResponseValidationError,
  apiDataOrDirectSchema,
  apiEnvelopeSchema,
  apiMessageResponseSchema,
  readErrorPayload,
  readOptionalValidatedJson,
  readValidatedJson,
  safeParseApiPayload,
  typedZodSchema,
} from '@/lib/schemas';
import { setupMswServer } from './mocks/lifecycle';
import {
  MOCK_API_BASE,
  createHttpErrorResponse,
  createValidationErrorResponse,
} from './mocks/handlers';
import { server } from './mocks/server';

setupMswServer();

const groupListSchema = apiEnvelopeSchema(
  z.array(
    z.object({
      id: z.number(),
      name: z.string(),
    })
  )
);

const singleGroupSchema = apiEnvelopeSchema(
  z.object({
    id: z.number(),
    name: z.string(),
  })
);

describe('MSW API Client & Error Handling', () => {
  beforeEach(() => {
    clearApiCache();
    window.history.replaceState({}, '', '/login');
  });

  it('handles GET, POST, PUT, PATCH, DELETE success flows with Idempotency-Key and cache invalidation', async () => {
    let getHits = 0;
    let capturedIdempotencyKey: string | null = null;
    let capturedAcceptHeader: string | null = null;

    server.use(
      http.get('*/api/v1/groups', ({ request }) => {
        getHits += 1;
        capturedAcceptHeader = request.headers.get('accept');
        return HttpResponse.json({
          success: true,
          data: [{ id: 10, name: `Grup Versi ${getHits}` }],
        });
      }),
      http.post('*/api/v1/groups', ({ request }) => {
        capturedIdempotencyKey = request.headers.get('idempotency-key');
        return HttpResponse.json(
          {
            success: true,
            message: 'Created',
            data: { id: 11, name: 'Grup Baru MSW' },
          },
          { status: 201 }
        );
      })
    );

    const first = await apiGet('/api/v1/groups', groupListSchema);
    expect(first.data[0]?.name).toBe('Grup Versi 1');
    expect(capturedAcceptHeader).toBe('application/json');
    expect(getApiCacheSize()).toBe(1);

    // Served from cache
    const cached = await apiGet('/api/v1/groups', groupListSchema);
    expect(cached.data[0]?.name).toBe('Grup Versi 1');
    expect(getHits).toBe(1);

    // POST mutation with Idempotency-Key invalidates groups cache
    const created = await apiMutate(
      'POST',
      '/api/v1/groups',
      singleGroupSchema,
      { name: 'Grup Baru MSW', subject_id: 1 },
      { idempotencyKey: 'idem-group-create-1' }
    );
    expect(created.response.status).toBe(201);
    expect(created.data.data.id).toBe(11);
    expect(capturedIdempotencyKey).toBe('idem-group-create-1');

    // Subsequent GET hits network because cache was invalidated
    const refreshed = await apiGet('/api/v1/groups', groupListSchema);
    expect(refreshed.data[0]?.name).toBe('Grup Versi 2');
    expect(getHits).toBe(2);

    // PUT, PATCH, DELETE mutations succeed
    const updated = await apiMutate(
      'PUT',
      `${MOCK_API_BASE}/groups/11`,
      singleGroupSchema,
      { name: 'Grup Diperbarui' }
    );
    expect(updated.response.status).toBe(200);
    expect(updated.data.data.name).toBe('Grup Diperbarui');

    const patched = await apiMutate(
      'PATCH',
      `${MOCK_API_BASE}/groups/11`,
      apiMessageResponseSchema,
      { is_private: true }
    );
    expect(patched.response.status).toBe(200);

    const deleted = await apiMutate(
      'DELETE',
      `${MOCK_API_BASE}/groups/11`,
      apiMessageResponseSchema
    );
    expect(deleted.response.status).toBe(200);
    expect(deleted.data.success).toBe(true);
  });

  it('handles 422 validation errors per field, nested keys, and unmapped field extraction', async () => {
    server.use(
      http.post(`${MOCK_API_BASE}/groups`, () =>
        createValidationErrorResponse(
          {
            name: ['Nama grup sudah digunakan.'],
            'members.0.email': ['Format email anggota tidak valid.'],
            unknown_field: ['Field tambahan tidak dikenali.'],
          },
          'Validasi gagal.'
        )
      )
    );

    const { response, data } = await apiFetchJson(
      `${MOCK_API_BASE}/groups`,
      apiMessageResponseSchema,
      {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ name: '' }),
      }
    );

    expect(response.status).toBe(422);
    const parsed = parseApiError(data, 'Fallback error', response.status);
    expect(parsed.status).toBe(422);
    expect(parsed.message).toBe('Validasi gagal.');
    expect(parsed.fieldErrors.name).toBe('Nama grup sudah digunakan.');
    expect(parsed.fieldErrors['members.0.email']).toBe(
      'Format email anggota tidak valid.'
    );
    expect(parsed.fieldErrors.members).toBe('Format email anggota tidak valid.');

    const unmapped = getUnmappedFieldErrors(parsed.fieldErrors, ['name', 'members']);
    expect(unmapped).toEqual(['Field tambahan tidak dikenali.']);

    const validationError = new ApiValidationError(
      parsed.message,
      parsed.fieldErrors,
      422
    );
    expect(validationError.name).toBe('ApiValidationError');
    expect(validationError.status).toBe(422);
    expect(validationError.fieldErrors.name).toBe('Nama grup sudah digunakan.');
  });

  it('handles 401, 403, 404, 429, and 500 HTTP error responses cleanly', async () => {
    const cases: Array<{ status: number; message: string; path: string }> = [
      { status: 401, message: 'Sesi berakhir. Silakan masuk ulang.', path: '/me' },
      { status: 403, message: 'Anda tidak memiliki akses.', path: '/groups' },
      { status: 404, message: 'Data tidak ditemukan.', path: '/groups/999' },
      { status: 429, message: 'Terlalu banyak permintaan. Coba lagi nanti.', path: '/login' },
      { status: 500, message: 'Terjadi kesalahan internal server.', path: '/materials' },
    ];

    for (const item of cases) {
      server.use(
        http.get(`${MOCK_API_BASE}${item.path}`, () =>
          createHttpErrorResponse(item.status, item.message)
        )
      );

      const response = await apiFetch(`${MOCK_API_BASE}${item.path}`, {
        method: 'GET',
      });
      expect(response.status).toBe(item.status);
      const errorPayload = await readErrorPayload(response);
      expect(errorPayload?.message).toBe(item.message);
    }

    // apiGet throws descriptive error on non-OK response
    server.use(
      http.get(`${MOCK_API_BASE}/subjects`, () =>
        createHttpErrorResponse(500, 'Server down')
      )
    );
    await expect(
      apiGet(`${MOCK_API_BASE}/subjects`, apiMessageResponseSchema, {
        useCache: false,
      })
    ).rejects.toThrow('status 500');
  });

  it('handles network failures (HttpResponse.error), malformed JSON, and AbortError', async () => {
    server.use(
      http.get(`${MOCK_API_BASE}/subjects`, () => HttpResponse.error())
    );

    await expect(
      apiFetch(`${MOCK_API_BASE}/subjects`, { method: 'GET' })
    ).rejects.toThrow('Tidak dapat terhubung ke server');

    // Malformed JSON response triggers ApiResponseValidationError
    server.use(
      http.get(`${MOCK_API_BASE}/materials`, () =>
        new HttpResponse('<html>502 Bad Gateway</html>', {
          status: 502,
          headers: { 'Content-Type': 'text/html' },
        })
      )
    );

    const htmlResponse = await apiFetch(`${MOCK_API_BASE}/materials`);
    await expect(
      readValidatedJson(htmlResponse.clone(), groupListSchema, '/materials')
    ).rejects.toBeInstanceOf(ApiResponseValidationError);

    const optionalFallback = await readOptionalValidatedJson(
      htmlResponse.clone(),
      groupListSchema,
      { data: [] },
      '/materials'
    );
    expect(optionalFallback).toEqual({ data: [] });

    const nullErrorPayload = await readErrorPayload(htmlResponse);
    expect(nullErrorPayload).toBeNull();

    // AbortError propagates without being wrapped as network error
    const abortController = new AbortController();
    abortController.abort();
    expect(isAbortError(new DOMException('Aborted', 'AbortError'))).toBe(true);
    expect(isAbortError(new Error('Other'))).toBe(false);
  });

  it('clears cache on logout, supports serverApiFetch with cookie header, and handles race controller', async () => {
    const notified: string[][] = [];
    const unsubscribe = subscribeCacheInvalidation((tags) => {
      notified.push([...tags]);
    });

    setCachedApiEntry(`${MOCK_API_BASE}/groups`, { data: [] }, undefined, 10_000);
    expect(getCachedApiEntry(`${MOCK_API_BASE}/groups`, z.object({ data: z.array(z.unknown()) }))).toEqual({
      data: [],
    });

    // Logout clears all cache entries
    const logoutRes = await apiFetch(`${MOCK_API_BASE}/logout`, {
      method: 'POST',
    });
    expect(logoutRes.ok).toBe(true);
    expect(getApiCacheSize()).toBe(0);
    expect(notified.some((tags) => tags.includes('*'))).toBe(true);
    unsubscribe();

    // serverApiFetch forwards Cookie header cleanly
    let receivedCookie: string | null = null;
    server.use(
      http.get(`${MOCK_API_BASE}/me`, ({ request }) => {
        receivedCookie = request.headers.get('cookie');
        return HttpResponse.json({ success: true, user: { id: 1, name: 'Admin', email: 'admin@studybuddy.test', role: 'admin' } });
      })
    );
    const serverRes = await serverApiFetch(`${MOCK_API_BASE}/me`, {
      cookieHeader: 'studybuddy_auth_token=test-token',
      timeoutMs: 3000,
    });
    expect(serverRes.ok).toBe(true);
    expect(receivedCookie).toBe('studybuddy_auth_token=test-token');

    // Cache tag derivation & invalidation helpers
    expect(deriveCacheTagsFromUrl('/api/v1/admin/users')).toContain('admin-users');
    expect(deriveCacheTagsFromUrl('/api/v1/admin/tutors')).toContain('admin-tutors');
    expect(deriveCacheTagsFromUrl('/api/v1/admin/groups')).toContain('admin-groups');
    expect(deriveCacheTagsFromUrl('/api/v1/admin/quizzes')).toContain('admin-quizzes');
    expect(deriveCacheTagsFromUrl('/api/v1/admin/material-reports')).toContain('admin-reports');
    expect(deriveCacheTagsFromUrl('/api/v1/admin/dashboard')).toContain('admin-dashboard');
    expect(deriveCacheTagsFromUrl('/api/v1/study-sessions')).toContain('study-sessions');
    expect(deriveCacheTagsFromUrl('/api/v1/materials')).toContain('materials');
    expect(deriveCacheTagsFromUrl('/api/v1/quizzes')).toContain('quizzes');
    expect(deriveCacheTagsFromUrl('/api/v1/tutoring/requests')).toContain('tutoring');
    expect(deriveCacheTagsFromUrl('/api/v1/notifications')).toContain('notifications');
    expect(deriveCacheTagsFromUrl('/api/v1/buddies')).toContain('buddies');
    expect(deriveCacheTagsFromUrl('/api/v1/profile')).toContain('profile');
    expect(deriveCacheTagsFromUrl('/api/v1/subjects')).toContain('subjects');
    expect(deriveCacheTagsFromUrl('/api/v1/custom-endpoint')).toContain('/api/v1/custom-endpoint');
    expect(invalidateApiCache([])).toBe(0);

    // Schema utilities
    const directOrEnv = apiDataOrDirectSchema(z.array(z.string()));
    expect(safeParseApiPayload(directOrEnv, ['a'])).toEqual(['a']);
    expect(safeParseApiPayload(directOrEnv, { data: ['b'] })).toEqual({ data: ['b'] });
    expect(safeParseApiPayload(directOrEnv, 123)).toBeNull();

    const customTyped = typedZodSchema<{ ok: boolean }>(z.object({ ok: z.boolean() }));
    expect(customTyped.safeParse({ ok: true }).success).toBe(true);
    expect(customTyped.safeParse({ ok: 'nope' }).success).toBe(false);

    // Zod field errors & extractFieldErrors edge cases
    const zodResult = z.object({ title: z.string().min(3, 'Minimal 3 karakter') }).safeParse({ title: 'a' });
    expect(zodResult.success).toBe(false);
    if (!zodResult.success) {
      expect(extractZodFieldErrors(zodResult.error)).toEqual({ title: 'Minimal 3 karakter' });
    }
    expect(extractFieldErrors(null)).toEqual({});

    // Race controller discards stale responses and propagates real errors on latest request
    const controller = createLatestRequestController();
    const stalePromise = controller.run(
      () =>
        new Promise<string>((resolve) => {
          setTimeout(() => resolve('stale-value'), 20);
        })
    );
    const latestPromise = controller.run(async () => 'latest-value');
    const [staleRes, latestRes] = await Promise.all([stalePromise, latestPromise]);
    expect(staleRes.status).toBe('stale');
    expect(latestRes).toEqual({ status: 'ok', data: 'latest-value', requestId: 2 });
    expect(controller.latestId()).toBe(2);

    await expect(
      controller.run(async () => {
        throw new Error('Boom');
      })
    ).rejects.toThrow('Boom');

    // Expired cache entry returns undefined
    vi.useFakeTimers();
    setCachedApiEntry(`${MOCK_API_BASE}/ttl-test`, { ok: true }, ['ttl'], 50);
    vi.advanceTimersByTime(100);
    expect(getCachedApiEntry(`${MOCK_API_BASE}/ttl-test`, z.object({ ok: z.boolean() }))).toBeUndefined();
    vi.useRealTimers();
  });
});
