import { NextResponse, type NextRequest } from 'next/server';
import {
  buildContentSecurityPolicy,
  generateCspNonce,
  SECURITY_HEADERS,
} from '@/lib/security/csp';

const AUTH_COOKIE_NAME = 'studybuddy_auth_token';

const PROTECTED_PREFIXES = ['/dashboard', '/admin'] as const;

export function isProtectedPathname(pathname: string): boolean {
  return PROTECTED_PREFIXES.some(
    (prefix) => pathname === prefix || pathname.startsWith(`${prefix}/`)
  );
}

function applySecurityHeaders(response: NextResponse, csp: string): NextResponse {
  for (const header of SECURITY_HEADERS) {
    response.headers.set(header.key, header.value);
  }
  response.headers.set('Content-Security-Policy', csp);
  response.headers.delete('X-Powered-By');
  return response;
}

export function proxy(request: NextRequest): NextResponse {
  const { pathname, search } = request.nextUrl;
  const nonce = generateCspNonce();
  const csp = buildContentSecurityPolicy(nonce);

  if (isProtectedPathname(pathname)) {
    const sessionCookie = request.cookies.get(AUTH_COOKIE_NAME)?.value?.trim();

    if (!sessionCookie) {
      const loginUrl = new URL('/login', request.url);
      loginUrl.searchParams.set('redirect', `${pathname}${search}`);
      return applySecurityHeaders(NextResponse.redirect(loginUrl, 307), csp);
    }
  }

  const requestHeaders = new Headers(request.headers);
  requestHeaders.set('x-nonce', nonce);
  requestHeaders.set('Content-Security-Policy', csp);

  const response = NextResponse.next({
    request: {
      headers: requestHeaders,
    },
  });

  return applySecurityHeaders(response, csp);
}

export const config = {
  matcher: [
    '/((?!_next/static|_next/image|favicon.ico|.*\\.(?:svg|png|jpg|jpeg|gif|webp|ico)$).*)',
  ],
};
