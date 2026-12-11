import type { z } from 'zod';
import { publicEnv } from '@/lib/env';
import { readValidatedJson } from '@/lib/schemas';
import {
  clearApiCache,
  deriveCacheTagsFromUrl,
  getCachedApiEntry,
  invalidateApiCache,
  setCachedApiEntry,
} from './cache';
import { isAbortError } from './race';

const API_BASE = publicEnv.NEXT_PUBLIC_API_URL;
const MUTATION_METHODS = new Set(['POST', 'PUT', 'PATCH', 'DELETE']);

export interface ApiRequestOptions extends RequestInit {
  idempotencyKey?: string;
  invalidateTags?: readonly string[];
}

export interface ApiGetOptions extends Omit<RequestInit, 'method'> {
  useCache?: boolean;
  cacheTtlMs?: number;
  tags?: readonly string[];
}

function resolveInputUrl(input: RequestInfo | URL): string {
  if (typeof input === 'string') {
    return input;
  }

  if (input instanceof Request) {
    return input.url;
  }

  return input.toString();
}

export async function apiFetch(
  input: RequestInfo | URL,
  init: ApiRequestOptions = {}
): Promise<Response> {
  const { idempotencyKey, invalidateTags, ...requestInit } = init;
  const headers = new Headers(
    requestInit.headers ??
      (input instanceof Request ? input.headers : undefined)
  );

  if (idempotencyKey && !headers.has('Idempotency-Key')) {
    headers.set('Idempotency-Key', idempotencyKey);
  }

  const inputUrl = resolveInputUrl(input);
  const method = (requestInit.method ?? (input instanceof Request ? input.method : 'GET')).toUpperCase();

  if (typeof window === 'undefined') {
    const response = await fetch(input, {
      ...requestInit,
      credentials: 'include',
      cache: requestInit.cache ?? 'no-store',
      headers,
    });

    if (response.ok && MUTATION_METHODS.has(method)) {
      if (inputUrl.endsWith('/logout')) {
        clearApiCache();
      } else {
        invalidateApiCache(invalidateTags ?? deriveCacheTagsFromUrl(inputUrl));
      }
    }

    return response;
  }

  const apiRoot = new URL(API_BASE, window.location.origin);
  const target = new URL(inputUrl, window.location.origin);

  const basePath = apiRoot.pathname.replace(/\/+$/, '');
  const targetPath = target.pathname.replace(/\/+$/, '');

  const isApiRequest =
    target.origin === apiRoot.origin &&
    (targetPath === basePath || targetPath.startsWith(`${basePath}/`));

  const isPublicAuth =
    targetPath === `${basePath}/login` || targetPath === `${basePath}/register`;

  if (isApiRequest && !headers.has('Accept')) {
    headers.set('Accept', 'application/json');
  }

  let response: Response;

  try {
    response = await fetch(input, {
      ...requestInit,
      credentials: 'include',
      cache: requestInit.cache ?? 'no-store',
      headers,
    });
  } catch (error) {
    if (isAbortError(error)) {
      throw error;
    }

    throw new Error(
      'Tidak dapat terhubung ke server. Periksa koneksi lalu coba lagi.'
    );
  }

  if (response.ok && MUTATION_METHODS.has(method)) {
    if (targetPath.endsWith('/logout')) {
      clearApiCache();
    } else {
      invalidateApiCache(invalidateTags ?? deriveCacheTagsFromUrl(targetPath));
    }
  }

  if (isApiRequest && !isPublicAuth && response.status === 401) {
    clearApiCache();

    if (
      window.location.pathname !== '/login' &&
      window.location.pathname !== '/register'
    ) {
      window.location.replace('/login');
    }
  }

  return response;
}

export async function serverApiFetch(
  url: string,
  options: {
    cookieHeader?: string;
    timeoutMs?: number;
    method?: string;
  } = {}
): Promise<Response> {
  const headers = new Headers({
    Accept: 'application/json',
  });

  if (options.cookieHeader) {
    headers.set('Cookie', options.cookieHeader);
  }

  return fetch(url, {
    method: options.method ?? 'GET',
    headers,
    cache: 'no-store',
    signal: options.timeoutMs ? AbortSignal.timeout(options.timeoutMs) : undefined,
  });
}

export async function apiFetchJson<T>(
  input: RequestInfo | URL,
  schema: z.ZodType<T>,
  init: ApiRequestOptions = {}
): Promise<{ response: Response; data: T }> {
  const response = await apiFetch(input, init);
  const endpoint = resolveInputUrl(input);
  const data = await readValidatedJson(response, schema, endpoint);

  return { response, data };
}

export async function apiGet<T>(
  url: string,
  schema: z.ZodType<T>,
  options: ApiGetOptions = {}
): Promise<T> {
  const { useCache = true, cacheTtlMs, tags, ...fetchOptions } = options;

  if (useCache) {
    const cached = getCachedApiEntry(url, schema);
    if (cached !== undefined) {
      return cached;
    }
  }

  const { response, data } = await apiFetchJson(url, schema, {
    ...fetchOptions,
    method: 'GET',
  });

  if (!response.ok) {
    throw new Error(`Permintaan GET ${url} gagal dengan status ${response.status}.`);
  }

  if (useCache) {
    setCachedApiEntry(url, data, tags, cacheTtlMs);
  }

  return data;
}

export async function apiMutate<T>(
  method: 'POST' | 'PUT' | 'PATCH' | 'DELETE',
  url: string,
  schema: z.ZodType<T>,
  body?: BodyInit | Record<string, unknown>,
  options: ApiRequestOptions = {}
): Promise<{ response: Response; data: T }> {
  const headers = new Headers(options.headers);
  let serializedBody: BodyInit | undefined;

  if (body instanceof FormData || typeof body === 'string' || body instanceof Blob) {
    serializedBody = body;
  } else if (body !== undefined) {
    if (!headers.has('Content-Type')) {
      headers.set('Content-Type', 'application/json');
    }
    serializedBody = JSON.stringify(body);
  }

  return apiFetchJson(url, schema, {
    ...options,
    method,
    headers,
    body: serializedBody,
  });
}
