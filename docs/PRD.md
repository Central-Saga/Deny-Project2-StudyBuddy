# Product Requirements Document (PRD) — StudyBuddy

## 1. Ringkasan Produk & Masalah yang Diselesaikan

**StudyBuddy** adalah platform kolaborasi belajar untuk mahasiswa yang menyatukan pencarian teman belajar (*Find Buddy*), pengelolaan grup belajar (*Study Groups*), penjadwalan sesi belajar (*Study Sessions*), berbagi materi kuliah (*Materials*), latihan kuis interaktif (*Quizzes*), serta bimbingan sebaya (*Peer Tutoring*) dalam satu aplikasi web terpadu (Laravel 13 API + Next.js 16 App Router).

**Masalah yang diselesaikan:**
- Mahasiswa kesulitan menemukan rekan belajar dengan mata kuliah, gaya belajar, dan ketersediaan waktu yang cocok.
- Aktivitas belajar kelompok (jadwal sesi, tautan pertemuan, materi, latihan kuis) sering tercecer di banyak kanal tanpa moderasi.
- Kebutuhan bimbingan sebaya (*peer tutoring*) memerlukan mekanisme penjadwalan sesuai ketersediaan tutor, alur persetujuan status yang jelas, serta ulasan transparan.

---

## 2. Aktor & Role Pengguna

Seluruh role pengguna pada sistem selaras dengan `App\Models\User` dan `docs/AUDIT.md`:

| Role | Deskripsi | Halaman Utama |
|---|---|---|
| `user` | Mahasiswa terautentikasi dengan status akun `active`. Dapat mencari buddy, mengelola profil & ketersediaan, membuat/mengikuti grup & sesi belajar, mengunggah/melaporkan materi, membuat/mengerjakan kuis, serta bertindak sebagai student maupun peer tutor. | `/dashboard`, `/dashboard/find-buddy`, `/dashboard/groups`, `/dashboard/calendar`, `/dashboard/materials`, `/dashboard/quizzes`, `/dashboard/tutoring`, `/dashboard/notifications`, `/dashboard/profile` |
| `admin` | Administrator platform dengan status akun `active`. Memiliki seluruh akses moderasi dan tata kelola sistem. | `/admin`, `/admin/users`, `/admin/groups`, `/admin/tutors`, `/admin/reports`, `/admin/quizzes` |

---

## 3. Kebutuhan Fungsional (Functional Requirements)

1. **Autentikasi, Registrasi, & Manajemen Profil**
   - Registrasi (`POST /api/v1/register`), login (`POST /api/v1/login`), profil sesi (`GET /api/v1/me`), dan logout (`POST /api/v1/logout`) berbasis Laravel Sanctum Bearer token.
   - Pengguna dapat memperbarui profil, mata kuliah, gaya belajar, ketersediaan jadwal (`PUT|PATCH /api/v1/profile`), dan foto avatar (`POST /api/v1/profile/avatar`).
   - Akun dengan status `suspended` ditolak saat login maupun saat mengakses endpoint terproteksi.
2. **Find Buddy & Koneksi Pertemanan**
   - Pencarian rekan belajar berdasarkan kecocokan mata kuliah, gaya belajar, dan ketersediaan (`GET /api/v1/buddies`, `GET /api/v1/buddies/{id}`).
   - Pengelolaan koneksi buddy: kirim permintaan (`POST /api/v1/buddies/{id}/connect`), lihat koneksi (`GET /api/v1/buddy-connections`), terima/tolak (`PATCH /api/v1/buddy-connections/{connection}/accept|reject`), dan putus/batalkan (`DELETE /api/v1/buddy-connections/{connection}`).
3. **Grup Belajar (*Study Groups*)**
   - CRUD grup belajar (`GET|POST /api/v1/groups`, `GET|PUT|PATCH|DELETE /api/v1/groups/{group}`) dengan batas kapasitas `max_members` (`2..100`) dan mode publik/privat.
   - Bergabung/keluar grup (`POST /api/v1/groups/{group}/toggle-join`) dan persetujuan anggota grup privat oleh admin grup (`PATCH /api/v1/groups/{group}/members/{member}/status`).
4. **Sesi Belajar & Kalender (*Study Sessions*)**
   - CRUD sesi belajar (`apiResource /api/v1/study-sessions`) dengan batas peserta `max_participants` (`2..100`) dan durasi `duration_minutes` (`15..480`).
   - Bergabung/keluar sesi (`POST /api/v1/study-sessions/{studySession}/join|leave`) khusus anggota grup aktif dengan proteksi kapasitas penuh.
5. **Materi Belajar & Laporan Moderasi (*Materials*)**
   - Unggah, lihat, perbarui, hapus, dan unduh materi (`apiResource /api/v1/materials`, `GET /api/v1/materials/{material}/download`).
   - Pelaporan materi oleh pengguna (`POST /api/v1/materials/{material}/reports`, `GET /api/v1/material-reports`) tanpa duplikasi laporan `pending`.
6. **Kuis Interaktif (*Quizzes*)**
   - Pembuatan dan pengelolaan kuis (`GET|POST /api/v1/quizzes`, `GET|PUT|PATCH|DELETE /api/v1/quizzes/{quiz}`) dengan konfigurasi `duration_minutes` (`1..600`), `max_attempts` (`1..100`), `pass_score` (`0..100`), dan poin pertanyaan (`1..100`).
   - Pengerjaan dan pengumpulan percobaan kuis (`POST /api/v1/quizzes/{quiz}/attempts`, `POST /api/v1/quizzes/{quiz}/attempts/{attempt}/submit`) dengan penilaian otomatis.
7. **Peer Tutoring & Ulasan**
   - Pencarian tutor aktif (`GET /api/v1/tutoring/tutors`), pengelolaan profil tutor & tarif non-negatif (`GET /api/v1/tutoring/profile/me`, `POST|PUT|PATCH /api/v1/tutoring/profile`, `PUT|PATCH /api/v1/tutoring/profile/status`).
   - Pengajuan permintaan tutoring (`POST /api/v1/tutoring/requests`), pengelolaan status (`PUT|PATCH /api/v1/tutoring/requests/{id}/status`), penjadwalan detail sesi (`PUT|PATCH /api/v1/tutoring/requests/{id}/session`), dan pemberian ulasan rating `1..5` setelah sesi selesai (`POST /api/v1/tutoring/requests/{tutoringRequest}/reviews`).
8. **Notifikasi & Panel Administrasi**
   - Daftar notifikasi & tandai terbaca (`GET /api/v1/notifications`, `PATCH /api/v1/notifications/{id}/read`, `POST /api/v1/notifications/read-all`).
   - Panel admin (`/api/v1/admin/*`): dashboard statistik, moderasi status user, inspeksi grup, verifikasi tutor, penanganan laporan & hapus/pulihkan materi, serta nonaktifkan/pulihkan kuis.

---

## 4. Kebutuhan Non-Fungsional (Non-Functional Requirements)

- **Keamanan:** Autentikasi Sanctum, pemisahan role `admin` vs `user` melalui middleware `admin` dan `active`, proteksi anti-IDOR pada resource milik pengguna, rate limiting `5/menit` pada login/register, validasi input ketat, serta `0` CVE `critical`/`high` pada dependensi produksi frontend.
- **Keandalan & Integritas Domain:** Seluruh invariant bisnis (nilai negatif/out-of-range, rentang waktu, transisi status final) ditegakkan di lapisan domain (Eloquent Models & Domain Services) dan mengembalikan HTTP `422` dengan format JSON seragam; 100% (22/22) model Eloquent memiliki `casts()` lengkap; seeder 100% idempoten.
- **Validasi Boundary & Kualitas Kode:** 100% boundary respons API & env di frontend divalidasi secara runtime dengan `zod`; `tsc --noEmit` lulus `0 error` (baik sebelum maupun sesudah `next build`); automated test berjalan di CI (PHPUnit + Vitest).
- **Usability:** Antarmuka responsif di desktop dan mobile dengan umpan balik error validasi yang jelas untuk pengguna.

---

## 5. Acceptance Criteria

- **AC-01 (Login Multi-Role & Sesi Aktif):**
  *Given* database telah di-seed dengan `DatabaseSeeder`, *when* akun `admin` (`admin@studybuddy.test`) dan akun `user` (`budi@example.com`) mengirim `POST /api/v1/login` menggunakan `SEED_PASSWORD`, *then* keduanya menerima HTTP `200` dengan `access_token` valid dan `GET /api/v1/me` mengembalikan profil beserta `role` masing-masing.
- **AC-02 (Proteksi Autentikasi & Akun Suspended):**
  *Given* pengguna belum login atau berstatus `account_status = suspended`, *when* mengakses endpoint terproteksi `/api/v1/me` atau `/api/v1/groups`, *then* tamu ditolak dengan HTTP `401` dan akun tersuspensi ditolak dengan HTTP `403`.
- **AC-03 (Otorisasi Role Admin vs User):**
  *Given* pengguna login sebagai role `user`, *when* mengakses `/api/v1/admin/dashboard` atau endpoint `/api/v1/admin/*`, *then* sistem menolak dengan HTTP `403`, sedangkan role `admin` menerima HTTP `200`.
- **AC-04 (Rate Limiting Autentikasi):**
  *Given* klien mengirim lebih dari 5 permintaan `POST /api/v1/login` atau `POST /api/v1/register` dalam 1 menit, *when* permintaan ke-6 diterima, *then* sistem menolak dengan HTTP `429 Too Many Requests` beserta header `Retry-After`.
- **AC-05 (Validasi & Otorisasi Grup Belajar):**
  *Given* pengguna login sebagai `user`, *when* membuat atau memperbarui grup via `POST /api/v1/groups` atau `PUT|PATCH /api/v1/groups/{group}` dengan `max_members <= 1` (termasuk negatif/nol), *then* sistem menolak dengan HTTP `422` dan `errors.max_members`; pengguna non-admin grup yang mencoba mengubah/menghapus grup ditolak dengan HTTP `403`.
- **AC-06 (Penjadwalan & Kapasitas Sesi Belajar):**
  *Given* ketua grup membuat sesi via `POST /api/v1/study-sessions`, *when* `max_participants` atau `duration_minutes` bernilai negatif/di luar batas (`2..100` / `15..480`), *then* sistem menolak dengan HTTP `422`; anggota non-grup yang memanggil `POST /api/v1/study-sessions/{studySession}/join` ditolak dengan HTTP `403`.
- **AC-07 (Find Buddy & Koneksi Anti-Self-Connect):**
  *Given* pengguna login, *when* mengirim `POST /api/v1/buddies/{id}/connect` ke dirinya sendiri atau menduplikasi koneksi aktif, *then* sistem menolak dengan HTTP `422`; permintaan koneksi valid ke pengguna lain tersimpan dengan status `pending` dan hanya penerima yang dapat `accept`/`reject`.
- **AC-08 (Manajemen Materi & Anti-IDOR):**
  *Given* pengguna mengunggah materi via `POST /api/v1/materials`, *when* pengguna lain yang bukan pemilik mencoba `PUT|PATCH` atau `DELETE /api/v1/materials/{material}`, *then* sistem menolak dengan HTTP `403`; laporan duplikat berstatus `pending` pada `POST /api/v1/materials/{material}/reports` ditolak dengan HTTP `422`.
- **AC-09 (Kuis Interaktif & Penilaian Otomatis):**
  *Given* pembuat kuis membuat kuis valid via `POST /api/v1/quizzes`, *when* payload memiliki `duration_minutes`, `max_attempts`, `pass_score`, atau `questions.*.points` negatif/tidak valid, *then* sistem menolak dengan HTTP `422`; saat peserta memulai dan mengumpulkan percobaan kuis valid, skor dihitung otomatis dan batas `max_attempts` ditegakkan.
- **AC-10 (Peer Tutoring, Tarif Non-Negatif, & Transisi Status):**
  *Given* pengguna menyimpan profil tutor via `POST|PUT|PATCH /api/v1/tutoring/profile` atau mengajukan sesi via `POST /api/v1/tutoring/requests`, *when* `hourly_rate < 0` atau `duration_minutes` di luar `30..240` atau jadwal di luar ketersediaan tutor, *then* sistem menolak dengan HTTP `422`; status terminal (`completed`, `rejected`, `cancelled`) tidak dapat diubah kembali.
- **AC-11 (Ulasan Peer Tutoring):**
  *Given* sesi tutoring berstatus `completed`, *when* student pemilik request mengirim `POST /api/v1/tutoring/requests/{tutoringRequest}/reviews` dengan `rating` antara `1..5`, *then* ulasan tersimpan (`201`) dan memperbarui `rating_avg` tutor; rating di luar `1..5`, sesi belum selesai, atau ulasan ganda ditolak dengan HTTP `422`.
- **AC-12 (Moderasi Admin):**
  *Given* administrator login pada `/api/v1/admin/*`, *when* memverifikasi tutor, menonaktifkan/memulihkan kuis, menangguhkan user reguler, atau menghapus/memulihkan materi terlapor, *then* perubahan status tersimpan konsisten dan kuis yang dinonaktifkan admin tidak dapat dipublikasikan kembali oleh pembuatnya (`422`).
- **AC-13 (Penegakan Invariant di Lapisan Domain & Casts Model):**
  *Given* kode internal memanggil langsung Service atau Eloquent Model tanpa melewati HTTP FormRequest, *when* nilai melanggar invariant domain (negatif/out-of-range/rentang waktu terbalik), *then* domain melempar `DomainInvariantException` (`422`) tanpa menulis baris korup ke database, dan seluruh 22/22 model memiliki `casts()` lengkap.
- **AC-14 (Keamanan & Kualitas Frontend):**
  *Given* repositori di-checkout bersih tanpa folder `.next/`, *when* menjalankan `npm --prefix frontend run typecheck`, `npm --prefix frontend test`, `npm --prefix frontend audit --omit=dev --audit-level=high`, dan `npm --prefix frontend run build`, *then* seluruh perintah lulus dengan `exit code 0` (`0` TS error, `0` critical/high CVE, dan 100% boundary API/env tervalidasi `zod`).
