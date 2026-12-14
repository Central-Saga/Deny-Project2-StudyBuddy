'use client';

import { useEffect } from 'react';
import ErrorFallbackView from '@/components/ui/ErrorFallbackView';
import { logBoundaryError } from '@/lib/observability/error-logger';

export default function AdminError({
  error,
  reset,
}: {
  error: Error & { digest?: string };
  reset: () => void;
}) {
  useEffect(() => {
    logBoundaryError('admin-segment', error, error.digest);
  }, [error]);

  return (
    <ErrorFallbackView
      title="Halaman Admin Bermasalah"
      description="Panel admin mengalami kendala tak terduga. Klik Coba Lagi atau kembali ke ringkasan admin."
      digest={error.digest}
      onReset={reset}
      homeHref="/admin"
      homeLabel="Kembali ke Admin"
      compact
    />
  );
}
