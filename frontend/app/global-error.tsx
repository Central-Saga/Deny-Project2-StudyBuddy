'use client';

import { useEffect } from 'react';
import Link from 'next/link';
import { logBoundaryError } from '@/lib/observability/error-logger';

export default function GlobalError({
  error,
  reset,
}: {
  error: Error & { digest?: string };
  reset: () => void;
}) {
  useEffect(() => {
    logBoundaryError('global-root', error, error.digest);
  }, [error]);

  return (
    <html lang="id" className="h-full antialiased">
      <body className="flex min-h-full items-center justify-center bg-slate-50 px-4 py-12 font-sans text-slate-900">
        <main
          role="alert"
          className="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-8 text-center shadow-sm"
        >
          <div
            aria-hidden="true"
            className="mx-auto mb-4 flex h-12 w-12 items-center justify-center rounded-2xl bg-red-50 text-xl font-bold text-red-600"
          >
            !
          </div>
          <h1 className="text-xl font-bold text-slate-900">
            Aplikasi Mengalami Gangguan
          </h1>
          <p className="mt-3 text-sm leading-6 text-slate-600">
            Terjadi kesalahan fatal saat memuat aplikasi. Silakan muat ulang halaman atau kembali ke beranda.
          </p>
          {error.digest && (
            <p className="mt-3 rounded-lg bg-slate-100 px-3 py-1.5 font-mono text-xs text-slate-500">
              Kode referensi: {error.digest}
            </p>
          )}
          <div className="mt-6 flex flex-col gap-3 sm:flex-row sm:justify-center">
            <button
              type="button"
              onClick={reset}
              className="rounded-xl bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-blue-700"
            >
              Coba Lagi
            </button>
            <Link
              href="/"
              className="rounded-xl border border-slate-200 bg-white px-5 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50"
            >
              Kembali ke Beranda
            </Link>
          </div>
        </main>
      </body>
    </html>
  );
}
