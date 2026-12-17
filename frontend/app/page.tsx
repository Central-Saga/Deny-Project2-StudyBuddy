import Image from "next/image";
import Link from "next/link";
import { createPageMetadata } from "@/lib/metadata";

export const metadata = createPageMetadata({
  title: "Beranda | StudyBuddy",
  description:
    "StudyBuddy membantu mahasiswa menemukan teman belajar, grup, materi, kuis, dan tutor.",
  path: "/",
});

const FEATURES = [
  {
    icon: "/globe.svg",
    title: "Grup & Sesi Belajar",
    description:
      "Bentuk grup diskusi per mata kuliah, jadwalkan sesi belajar bersama, dan kelola peserta dengan mudah.",
  },
  {
    icon: "/file.svg",
    title: "Berbagi Materi & Kuis",
    description:
      "Unggah ringkasan kuliah secara aman serta latih pemahaman melalui kuis interaktif berbatas waktu.",
  },
  {
    icon: "/window.svg",
    title: "Teman Belajar & Tutoring",
    description:
      "Temukan study buddy berdasarkan jadwal kosong atau ajukan sesi bimbingan dengan tutor terverifikasi.",
  },
] as const;

export default function Home() {
  return (
    <div className="flex min-h-screen flex-col bg-slate-50 font-sans text-slate-900">
      <header className="border-b border-slate-200 bg-white">
        <div className="mx-auto flex w-full max-w-5xl items-center justify-between px-6 py-4">
          <Link
            href="/"
            className="text-lg font-extrabold tracking-tight text-blue-700"
          >
            StudyBuddy
          </Link>
          <nav aria-label="Navigasi utama" className="flex items-center gap-3">
            <Link
              href="/login"
              className="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-800 transition hover:bg-slate-100"
            >
              Masuk
            </Link>
            <Link
              href="/register"
              className="rounded-xl bg-blue-700 px-4 py-2 text-sm font-semibold text-white transition hover:bg-blue-800"
            >
              Daftar
            </Link>
          </nav>
        </div>
      </header>

      <main
        id="main-content"
        tabIndex={-1}
        className="mx-auto flex w-full max-w-5xl flex-1 flex-col justify-center px-6 py-16"
      >
        <section aria-labelledby="hero-heading" className="max-w-2xl space-y-6">
          <p className="inline-flex items-center gap-2 rounded-full bg-blue-50 px-3 py-1 text-xs font-bold uppercase tracking-wider text-blue-800">
            <Image
              src="/globe.svg"
              alt=""
              width={16}
              height={16}
              priority
              aria-hidden="true"
              className="h-4 w-4"
            />
            Learn Together, Grow Together
          </p>
          <h1
            id="hero-heading"
            className="text-4xl font-extrabold tracking-tight text-slate-900 sm:text-5xl"
          >
            Belajar Lebih Terarah Bersama Teman Kuliah
          </h1>
          <p className="text-base leading-relaxed text-slate-700 sm:text-lg">
            StudyBuddy menyatukan grup belajar, jadwal sesi kolaboratif, materi
            kuliah, kuis latihan, dan tutoring kampus dalam satu platform yang
            cepat dan mudah diakses.
          </p>
          <div className="flex flex-col gap-3 pt-2 sm:flex-row">
            <Link
              href="/login"
              className="inline-flex items-center justify-center rounded-xl bg-blue-700 px-6 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-800"
            >
              Masuk ke Akun
            </Link>
            <Link
              href="/register"
              className="inline-flex items-center justify-center rounded-xl border border-slate-300 bg-white px-6 py-3 text-sm font-semibold text-slate-800 transition hover:bg-slate-100"
            >
              Buat Akun Baru
            </Link>
          </div>
        </section>

        <section
          aria-labelledby="features-heading"
          className="mt-16 border-t border-slate-200 pt-12"
        >
          <h2
            id="features-heading"
            className="text-xl font-bold tracking-tight text-slate-900"
          >
            Fitur Utama StudyBuddy
          </h2>
          <div className="mt-6 grid grid-cols-1 gap-6 md:grid-cols-3">
            {FEATURES.map((feature) => (
              <article
                key={feature.title}
                className="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs"
              >
                <div className="mb-3 flex h-9 w-9 items-center justify-center rounded-lg bg-blue-50">
                  <Image
                    src={feature.icon}
                    alt=""
                    width={20}
                    height={20}
                    loading="lazy"
                    aria-hidden="true"
                    className="h-5 w-5"
                  />
                </div>
                <h3 className="text-base font-bold text-slate-900">
                  {feature.title}
                </h3>
                <p className="mt-2 text-sm leading-relaxed text-slate-700">
                  {feature.description}
                </p>
              </article>
            ))}
          </div>
        </section>
      </main>

      <footer className="border-t border-slate-200 bg-white">
        <div className="mx-auto flex w-full max-w-5xl flex-col items-center justify-between gap-2 px-6 py-5 text-xs text-slate-700 sm:flex-row">
          <p>© 2026 StudyBuddy Platform. All rights reserved.</p>
          <div className="flex items-center gap-4">
            <Link href="/login" className="font-semibold text-blue-700 hover:underline">
              Masuk
            </Link>
            <Link href="/register" className="font-semibold text-blue-700 hover:underline">
              Daftar
            </Link>
          </div>
        </div>
      </footer>
    </div>
  );
}
