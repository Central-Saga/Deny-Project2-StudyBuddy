export function sanitizeRedirectPath(
  raw: string | null | undefined,
  fallback: string
): string {
  if (typeof raw !== 'string') {
    return fallback;
  }

  const trimmed = raw.trim();
  if (!trimmed.startsWith('/')) {
    return fallback;
  }

  // Reject protocol-relative URLs, backslashes, or control characters.
  if (
    trimmed.startsWith('//') ||
    trimmed.startsWith('/\\') ||
    trimmed.includes('\\') ||
    /[\u0000-\u001f\u007f]/.test(trimmed)
  ) {
    return fallback;
  }

  // Reject schemes embedded in path (e.g. /javascript:...)
  if (/^\/[a-z][a-z0-9+.-]*:/i.test(trimmed)) {
    return fallback;
  }

  return trimmed;
}

export function resolvePostLoginDestination(
  role: string | null | undefined,
  rawRedirect: string | null | undefined
): string {
  const isAdmin = role === 'admin';
  const fallback = isAdmin ? '/admin' : '/dashboard';
  const safePath = sanitizeRedirectPath(rawRedirect, fallback);

  if (isAdmin) {
    return safePath === '/admin' || safePath.startsWith('/admin/') || safePath.startsWith('/admin?')
      ? safePath
      : fallback;
  }

  return safePath === '/dashboard' ||
    safePath.startsWith('/dashboard/') ||
    safePath.startsWith('/dashboard?')
    ? safePath
    : fallback;
}
