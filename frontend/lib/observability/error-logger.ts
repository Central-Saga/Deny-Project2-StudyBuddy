export interface BoundaryErrorLog {
  boundary: string;
  message: string;
  digest: string | null;
  pathname: string | null;
  timestamp: string;
}

function redactSensitiveText(input: string): string {
  return input
    .replace(/Bearer\s+[A-Za-z0-9\-._~+/]+=*/gi, 'Bearer [REDACTED]')
    .replace(/studybuddy_auth_token=[^;\s]+/gi, 'studybuddy_auth_token=[REDACTED]');
}

export function buildBoundaryErrorLog(
  boundary: string,
  error: unknown,
  digest?: string | null
): BoundaryErrorLog {
  const rawMessage =
    error instanceof Error && error.message.trim().length > 0
      ? error.message.trim()
      : 'Unexpected rendering error';

  const errorDigest =
    digest ??
    (error &&
    typeof error === 'object' &&
    'digest' in error &&
    typeof error.digest === 'string'
      ? error.digest
      : null);

  const pathname =
    typeof window !== 'undefined' && window.location
      ? window.location.pathname
      : null;

  return {
    boundary,
    message: redactSensitiveText(rawMessage),
    digest: errorDigest,
    pathname,
    timestamp: new Date().toISOString(),
  };
}

export function logBoundaryError(
  boundary: string,
  error: unknown,
  digest?: string | null
): BoundaryErrorLog {
  const entry = buildBoundaryErrorLog(boundary, error, digest);
  console.error('[StudyBuddy ErrorBoundary]', entry);
  return entry;
}
