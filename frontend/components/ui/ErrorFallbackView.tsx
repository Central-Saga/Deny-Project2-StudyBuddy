'use client';

import Link from 'next/link';

export interface ErrorFallbackViewProps {
  title?: string;
  description?: string;
  digest?: string | null;
  onReset?: () => void;
  homeHref?: string;
  homeLabel?: string;
  compact?: boolean;
}

export default function ErrorFallbackView({
  title = 'Terjadi Kesalahan',
  description = 'Halaman mengalami kendala tak terduga. Silakan coba muat ulang atau kembali ke halaman utama.',
  digest,
  onReset,
  homeHref = '/',
  homeLabel = 'Kembali ke Beranda',
  compact = false,
}: ErrorFallbackViewProps) {
  return (
    <main
      role="alert"
      className={
        compact
          ? 'flex min-h-[360px] w-full items-center justify-center rounded-2xl border border-slate-200 bg-white px-4 py-10'
          : 'flex min-h-screen items-center justify-center bg-slate-50 px-4 py-12'
      }
    >
      <div className="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-8 text-center shadow-sm">
        <div
          aria-hidden="true"
          className="mx-auto mb-4 flex h-12 w-12 items-center justify-center rounded-2xl bg-red-50 text-xl font-bold text-red-600"
        >
          !
        </div>

        <h1 className="text-xl font-bold text-slate-900">{title}</h1>

        <p className="mt-3 text-sm leading-6 text-slate-600">{description}</p>

        {digest && (
          <p className="mt-3 rounded-lg bg-slate-100 px-3 py-1.5 font-mono text-xs text-slate-500">
            Kode referensi: {digest}
          </p>
        )}

        <div className="mt-6 flex flex-col gap-3 sm:flex-row sm:justify-center">
          {onReset && (
            <button
              type="button"
              onClick={onReset}
              className="rounded-xl bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-blue-700"
            >
              Coba Lagi
            </button>
          )}

          <Link
            href={homeHref}
            className="rounded-xl border border-slate-200 bg-white px-5 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50"
          >
            {homeLabel}
          </Link>
        </div>
      </div>
    </main>
  );
}
