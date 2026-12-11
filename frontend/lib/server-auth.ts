import { cookies } from 'next/headers';
import { redirect } from 'next/navigation';
import { authResponseSchema, readValidatedJson } from '@/lib/schemas';

export const AUTH_COOKIE_NAME = 'studybuddy_auth_token';

function resolveServerApiBaseUrl(): string {
  const candidates = [
    process.env.INTERNAL_API_URL,
    process.env.BACKEND_API_URL,
    process.env.NEXT_PUBLIC_API_URL,
  ];

  for (const candidate of candidates) {
    const trimmed = candidate?.trim();
    if (trimmed && /^https?:\/\//i.test(trimmed)) {
      return trimmed.replace(/\/$/, '');
    }
  }

  return 'http://127.0.0.1:8000/api/v1';
}

export async function requireServerSession(
  requiredRole: 'user' | 'admin'
): Promise<void> {
  const cookieStore = await cookies();
  const token = cookieStore.get(AUTH_COOKIE_NAME)?.value?.trim();

  if (!token) {
    redirect('/login');
  }

  const apiBaseUrl = resolveServerApiBaseUrl();

  let role: string | undefined;

  try {
    const response = await fetch(`${apiBaseUrl}/me`, {
      method: 'GET',
      headers: {
        Accept: 'application/json',
        Cookie: `${AUTH_COOKIE_NAME}=${token}`,
      },
      cache: 'no-store',
      signal: AbortSignal.timeout(3000),
    });

    if (!response.ok) {
      redirect('/login');
    }

    const payload = await readValidatedJson(
      response,
      authResponseSchema,
      '/me'
    );

    role = payload.user?.role;
  } catch (error) {
    // Re-throw Next.js redirect control-flow errors; fail closed on network/parse errors.
    if (
      error &&
      typeof error === 'object' &&
      'digest' in error &&
      typeof error.digest === 'string' &&
      error.digest.startsWith('NEXT_REDIRECT')
    ) {
      throw error;
    }

    redirect('/login');
  }

  if (!role) {
    redirect('/login');
  }

  if (requiredRole === 'admin' && role !== 'admin') {
    redirect('/dashboard');
  }

  if (requiredRole === 'user' && role === 'admin') {
    redirect('/admin');
  }
}
