# Panduan Audit — StudyBuddy

Dokumen ini menyediakan prasyarat audit (Standar 496 — Gerbang G0) untuk repositori **StudyBuddy** (`Deny-Project2-StudyBuddy`).

## 1. Akun Uji per Role (`seed_accounts`)

Seluruh akun uji dibuat secara idempoten oleh `DatabaseSeeder` (`UserSeeder` & `AdminSeeder`) menggunakan variabel environment **`SEED_PASSWORD`** pada `.env.example` dan `backend/.env.example` (nilai default seed lokal: `StudyBuddySeed123!`).

| Role | Email | Password | Status | Hak Akses / Ruang Lingkup |
|---|---|---|---|---|
| `admin` | `admin@studybuddy.test` | `SEED_PASSWORD` (`StudyBuddySeed123!`) | `active` | Akses penuh panel admin (`/admin`, `/api/v1/admin/*`): dashboard statistik, manajemen user (suspend/activate), moderasi grup, verifikasi tutor, moderasi laporan materi, serta disable/restore kuis. |
| `user` | `budi@example.com` | `SEED_PASSWORD` (`StudyBuddySeed123!`) | `active` | Akses pengguna terautentikasi (`/dashboard/*`, `/api/v1/*`): profil, Find Buddy, grup belajar, sesi belajar & kalender, materi, kuis, notifikasi, dan mode peer tutor. |

> **Akun tambahan untuk uji multi-user / anti-IDOR (role `user`):** `siti@example.com` (password: `SEED_PASSWORD` / `StudyBuddySeed123!`), digunakan untuk menguji isolasi akses antar pengguna, permintaan koneksi buddy, pendaftaran grup/sesi, serta permintaan peer tutoring.

## 2. Endpoint & Konfigurasi Autentikasi

- **Base URL Backend (Lokal):** `http://localhost:8000`
- **Base URL Frontend (Lokal):** `http://localhost:3000`
- **Prefix API:** `/api/v1`
- **Mode Autentikasi:** Laravel Sanctum melalui `HttpOnly` cookie (`studybuddy_auth_token`, `SameSite=Lax`, `Path=/`, masa berlaku `SANCTUM_EXPIRATION=1440` menit). Raw token tidak dikembalikan di JSON response body dan tidak disimpan di `localStorage`/`sessionStorage`.
- **Health Check:** `GET /up`
- **Login:** `POST /api/v1/login`
  - Payload JSON: `{ "email": "<email>", "password": "<SEED_PASSWORD>" }`
  - Respons `200 OK`: melampirkan header `Set-Cookie: studybuddy_auth_token=...; HttpOnly; SameSite=Lax; Path=/` dan body `{ "message": "Login berhasil", "user": { "id": ..., "email": "...", "role": "admin|user", ... } }`
- **Profil Sesi Aktif:** `GET /api/v1/me` (mengirim cookie `studybuddy_auth_token` dengan `credentials: 'include'`)
- **Logout:** `POST /api/v1/logout` (mencabut token Sanctum aktif di DB dan menghapus cookie dengan `Max-Age=0`)
- **Registrasi Akun Baru:** `POST /api/v1/register` (rate-limited `5` request/menit bersama `/api/v1/login`)

## 3. Cara Menjalankan & Verifikasi Mandiri

### Menjalankan Stack Lokal (Docker Compose)
```bash
cp .env.example .env
docker compose up -d --build
docker compose exec backend php artisan migrate --seed
```

### Verifikasi Backend (PHP 8.4 + PostgreSQL 16)
```bash
# Jalankan migrasi & seeder (idempoten)
php artisan migrate --seed

# Jalankan seluruh automated test backend
php artisan test

# Cek formatting/linting PHP (Laravel Pint)
./vendor/bin/pint --test
```

### Verifikasi Frontend (Next.js 16 + TypeScript + Vitest)
```bash
npm --prefix frontend ci
npm --prefix frontend audit --omit=dev --audit-level=high
npm --prefix frontend run typecheck
npm --prefix frontend test
npm --prefix frontend run build
```
