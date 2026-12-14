import Link from 'next/link';

export default function NotFound() {
  return (
    <main className="flex min-h-screen items-center justify-center bg-slate-50 px-4 py-12">
      <div className="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-8 text-center shadow-sm">
        <p className="text-xs font-bold uppercase tracking-[0.18em] text-blue-600">
          Error 404
        </p>
        <h1 className="mt-2 text-2xl font-extrabold tracking-tight text-slate-900">
          Halaman Tidak Ditemukan
        </h1>
        <p className="mt-3 text-sm leading-6 text-slate-600">
          Maaf, tautan yang kamu tuju tidak tersedia atau sudah dipindahkan.
        </p>

        <div className="mt-6 flex flex-col gap-3 sm:flex-row sm:justify-center">
          <Link
            href="/"
            className="rounded-xl bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-blue-700"
          >
            Kembali ke Beranda
          </Link>
          <Link
            href="/dashboard"
            className="rounded-xl border border-slate-200 bg-white px-5 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50"
          >
            Ke Dashboard
          </Link>
        </div>

        <p className="mt-5 text-xs text-slate-500">
          Belum masuk?{' '}
          <Link href="/login" className="font-semibold text-blue-600 hover:underline">
            Masuk ke akun StudyBuddy
          </Link>
        </p>
      </div>
    </main>
  );
}
