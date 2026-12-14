'use client';

import { useEffect } from 'react';
import ErrorFallbackView from '@/components/ui/ErrorFallbackView';
import { logBoundaryError } from '@/lib/observability/error-logger';

export default function DashboardError({
  error,
  reset,
}: {
  error: Error & { digest?: string };
  reset: () => void;
}) {
  useEffect(() => {
    logBoundaryError('dashboard-segment', error, error.digest);
  }, [error]);

  return (
    <ErrorFallbackView
      title="Halaman Dashboard Bermasalah"
      description="Konten dashboard gagal dimuat untuk sementara. Klik Coba Lagi atau kembali ke ringkasan dashboard."
      digest={error.digest}
      onReset={reset}
      homeHref="/dashboard"
      homeLabel="Kembali ke Dashboard"
      compact
    />
  );
}
