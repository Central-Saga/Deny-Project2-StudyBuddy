import type { z } from 'zod';
import { publicEnv } from '@/lib/env';
import { readValidatedJson } from '@/lib/schemas';

const API_BASE = publicEnv.NEXT_PUBLIC_API_URL;

export async function apiFetch(
  input: RequestInfo | URL,
  init: RequestInit = {}
): Promise<Response> {
  const headers = new Headers(
    init.headers ??
      (input instanceof Request ? input.headers : undefined)
  );

  if (typeof window === 'undefined') {
    return fetch(input, {
      ...init,
      credentials: 'include',
      headers,
    });
  }

  const inputUrl =
    typeof input === 'string'
      ? input
      : input instanceof Request
        ? input.url
        : input.toString();

  const apiRoot = new URL(API_BASE, window.location.origin);
  const target = new URL(inputUrl, window.location.origin);

  const basePath = apiRoot.pathname.replace(/\/+$/, '');
  const targetPath = target.pathname.replace(/\/+$/, '');

  const isApiRequest =
    target.origin === apiRoot.origin &&
    (targetPath === basePath ||
      targetPath.startsWith(`${basePath}/`));

  const isPublicAuth =
    targetPath === `${basePath}/login` ||
    targetPath === `${basePath}/register`;

  if (isApiRequest && !headers.has('Accept')) {
    headers.set('Accept', 'application/json');
  }

  let response: Response;

  try {
    response = await fetch(input, {
      ...init,
      credentials: 'include',
      headers,
    });
  } catch (error) {
    if (error instanceof Error && error.name === 'AbortError') {
      throw error;
    }

    throw new Error(
      'Tidak dapat terhubung ke server. Periksa koneksi lalu coba lagi.'
    );
  }

  if (
    isApiRequest &&
    !isPublicAuth &&
    response.status === 401
  ) {
    if (
      window.location.pathname !== '/login' &&
      window.location.pathname !== '/register'
    ) {
      window.location.replace('/login');
    }
  }

  return response;
}

export async function apiFetchJson<T>(
  input: RequestInfo | URL,
  schema: z.ZodType<T>,
  init: RequestInit = {}
): Promise<{ response: Response; data: T }> {
  const response = await apiFetch(input, init);
  const endpoint =
    typeof input === 'string'
      ? input
      : input instanceof Request
        ? input.url
        : input.toString();

  const data = await readValidatedJson(response, schema, endpoint);

  return { response, data };
}
