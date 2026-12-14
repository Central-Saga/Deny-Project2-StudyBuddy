'use client';

import { useEffect } from 'react';
import ErrorFallbackView from '@/components/ui/ErrorFallbackView';
import { logBoundaryError } from '@/lib/observability/error-logger';

export default function AppError({
  error,
  reset,
}: {
  error: Error & { digest?: string };
  reset: () => void;
}) {
  useEffect(() => {
    logBoundaryError('app-root', error, error.digest);
  }, [error]);

  return (
    <ErrorFallbackView
      title="Terjadi Kesalahan"
      description="Halaman mengalami kendala tak terduga. Silakan coba kembali atau kembali ke beranda."
      digest={error.digest}
      onReset={reset}
      homeHref="/"
      homeLabel="Kembali ke Beranda"
    />
  );
}
