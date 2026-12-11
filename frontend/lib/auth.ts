import { publicEnv } from '@/lib/env';

export const API_URL = publicEnv.NEXT_PUBLIC_API_URL.replace(/\/$/, '');

export function authHeaders(
  extra: Record<string, string> = {}
): Record<string, string> {
  return {
    Accept: 'application/json',
    ...extra,
  };
}

export function clearAuthSession(): void {
  // Autentikasi menggunakan httpOnly cookie yang dikelola sepenuhnya oleh server.
}

export function redirectToLogin(): void {
  clearAuthSession();
  if (typeof window !== 'undefined') {
    window.location.replace('/login');
  }
}
