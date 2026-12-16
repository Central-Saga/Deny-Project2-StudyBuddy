# Study Buddy 🎓

[![CI](https://github.com/Central-Saga/Deny-Project2-StudyBuddy/actions/workflows/ci.yml/badge.svg)](https://github.com/Central-Saga/Deny-Project2-StudyBuddy/actions/workflows/ci.yml)

**Study Buddy** adalah platform belajar kolaboratif untuk mahasiswa: mencari partner belajar (*Find Buddy*), mengelola grup dan jadwal sesi belajar, berbagi materi, mengerjakan kuis, serta melakukan *peer tutoring*. Tersedia pula panel administrator untuk pemantauan statistik dan moderasi aktivitas.

> **Dokumentasi terkait:** [Product Requirements (`docs/PRD.md`)](docs/PRD.md) · [Panduan Audit (`docs/AUDIT.md`)](docs/AUDIT.md) · [Manifest Audit (`audit.yml`)](audit.yml)

---

## Daftar Isi

- [1. Ringkasan Stack & Struktur Proyek](#1-ringkasan-stack--struktur-proyek)
- [2. Prasyarat (Prerequisites)](#2-prasyarat-prerequisites)
- [3. Quickstart — Jalankan dari Nol dengan Docker (≤15 Menit sampai Login)](#3-quickstart--jalankan-dari-nol-dengan-docker-15-menit-sampai-login)
- [4. Akun Uji & Variabel Environment](#4-akun-uji--variabel-environment)
- [5. Pengembangan Lokal Tanpa Docker (Opsional)](#5-pengembangan-lokal-tanpa-docker-opsional)
- [6. Pengujian, Kualitas Kode, & Kesiapan Deploy](#6-pengujian-kualitas-kode--kesiapan-deploy)
- [7. Operability: Backup, Restore Database, & Troubleshooting](#7-operability-backup-restore-database--troubleshooting)

---

## 1. Ringkasan Stack & Struktur Proyek

| Lapisan | Teknologi Aktual | Direktori / Service |
| :--- | :--- | :--- |
| **Frontend** | Next.js 16.5.1 (App Router + Turbopack), React 19, TypeScript (`strict`), Tailwind CSS 4, Zod, Vitest | `frontend/` (`frontend`, port `3000`) |
| **Backend / API** | Laravel 13, PHP 8.4 (Docker image), Laravel Sanctum (`HttpOnly` cookie auth), Laravel Pint | `backend/` (`backend`, port `8000`) |
| **Queue Worker** | Laravel Queue Worker (`queue:work`) | `backend/` (`queue`) |
| **Database** | PostgreSQL 16 (`postgres:16-alpine`) | `db` (port `5432`) |
| **Cache & Queue Broker** | Redis 7 (`redis:7-alpine`, mode `failover`) | `redis` (port `6379` internal) |

Frontend memanggil API melalui path relatif `/api/v1` melalui client terpusat `frontend/lib/api/`. Next.js meneruskan (*rewrite*) `/api/*` ke service `backend:8000` di jaringan Docker dan autentikasi menggunakan **`HttpOnly` cookie `studybuddy_auth_token`** (`SameSite=Lax`, `Path=/`, masa berlaku `SANCTUM_EXPIRATION=1440` menit).

```text
Deny-Project2-StudyBuddy/
├── backend/                 # Laravel 13 REST API (DTO, Service, Repository, Policy, Tests)
│   ├── app/
│   ├── database/            # Migrations, Factories, Idempotent Seeders
│   ├── docker/start.sh      # Entrypoint container (auto APP_KEY, migrate --force, serve)
│   ├── routes/api.php       # Endpoint /api/v1/*
│   ├── .env.example
│   └── Dockerfile
├── frontend/                # Next.js 16.5.1 (Dashboard Mahasiswa & Panel Admin)
│   ├── app/                 # Server Component auth guard (/dashboard, /admin)
│   ├── components/          # UI & 17 form tervalidasi Zod
│   ├── hooks/
│   ├── lib/api/             # Centralized API client, cache invalidation, race guard
│   ├── lib/schemas/         # Skema Zod boundary API & form
│   ├── proxy.ts             # Server request auth guard Next.js 16
│   ├── tests/               # Vitest test suite
│   ├── .env.example
│   └── Dockerfile
├── docs/
│   ├── PRD.md               # Kebutuhan produk & Acceptance Criteria (AC-01..AC-12)
│   ├── AUDIT.md             # Akun uji per role & panduan verifikasi audit
│   └── screenshots/
├── audit.yml                # Manifest Audit Standar 496
├── docker-compose.yml       # 5 services: backend, queue, redis, frontend, db
├── .env.example             # Konfigurasi environment root Docker Compose
├── package.json             # Delegasi `npm test` ke frontend Vitest
└── README.md
```

---

## 2. Prasyarat (Prerequisites)

- **Jalur Utama (Disarankan — Docker):**
  - **Git**
  - **Docker Desktop** (Windows/macOS) atau **Docker Engine + Docker Compose v2** (Linux) yang sedang aktif
  - Port lokal **`3000`**, **`8000`**, dan **`5432`** tidak sedang digunakan aplikasi lain
- **Jalur Lokal Tanpa Docker (Opsional):**
  - **PHP 8.4+**, **Composer 2+**, **Node.js 22+** (lihat `.nvmrc` / `.node-version`), **npm**, **PostgreSQL 16**, dan **Redis 7** (opsional, karena `CACHE_STORE=failover` dapat fallback)

---

## 3. Quickstart — Jalankan dari Nol dengan Docker (≤15 Menit sampai Login)

Jalankan seluruh perintah berikut dari **folder root repositori** (direktori yang berisi `docker-compose.yml`).

### Langkah 1 — Clone Repositori

```bash
git clone https://github.com/Central-Saga/Deny-Project2-StudyBuddy.git
cd Deny-Project2-StudyBuddy
```

### Langkah 2 — Siapkan Berkas Environment (`.env`)

**macOS / Linux / Git Bash:**
```bash
cp .env.example .env
cp backend/.env.example backend/.env
```

**Windows PowerShell:**
```powershell
Copy-Item .env.example .env
Copy-Item backend/.env.example backend/.env
```

> Catatan:
> - `backend/docker/start.sh` otomatis membuat dan menyimpan `APP_KEY` persisten di volume `app_secrets` bila `APP_KEY` di `.env` dibiarkan kosong. Anda juga dapat mengisi `APP_KEY` secara manual bila diinginkan.
> - Nilai default di `.env.example` (`SEED_PASSWORD=StudyBuddySeed123!`, `DB_PASSWORD=replace_with_your_local_db_password`) hanya untuk development lokal — **jangan pernah commit file `.env`**.

### Langkah 3 — Build & Jalankan Semua Service

```bash
docker compose up -d --build
docker compose ps
```

Pastikan seluruh 5 service (`db`, `redis`, `backend`, `queue`, `frontend`) berstatus `running` / `healthy`. Migrasi database **tidak** dijalankan saat boot web container agar aman untuk *horizontal scaling*; jalankan langkah rilis/migrasi secara terpisah sebelum rollout:

```bash
# Jalankan release job terpisah (migrate --force + storage:link + config/route/view cache)
docker compose --profile release run --rm backend-release
```

### Langkah 4 — Jalankan Seeder (Idempoten)

```bash
docker compose exec backend php artisan db:seed --force
```

Seeder (`SubjectSeeder`, `UserSeeder`, `AdminSeeder`, `DemoDataSeeder`) bersifat **idempoten** sehingga aman dijalankan ulang tanpa membuat duplikasi akun.

### Langkah 5 — Verifikasi Aplikasi Hidup & Uji Login

1. **Via Browser:**
   - Login: http://localhost:3000/login
   - Registrasi: http://localhost:3000/register
   - Dashboard Mahasiswa (terproteksi server guard): http://localhost:3000/dashboard
   - Panel Admin (terproteksi server guard): http://localhost:3000/admin
   - Backend Healthcheck: http://localhost:8000/up

2. **Via `curl` (Verifikasi `GET /up` -> `POST /api/v1/login` -> `GET /api/v1/me` dengan `HttpOnly` Cookie):**

```bash
# 1. Cek healthcheck backend (harus HTTP 200)
curl -i http://localhost:8000/up

# 2. Login sebagai user dan simpan HttpOnly cookie studybuddy_auth_token
curl -i -c cookies.txt -X POST http://localhost:8000/api/v1/login \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{"email":"budi@example.com","password":"StudyBuddySeed123!"}'

# 3. Verifikasi sesi aktif memakai cookie yang baru diterima (harus HTTP 200)
curl -i -b cookies.txt http://localhost:8000/api/v1/me \
  -H "Accept: application/json"

# 4. Bersihkan file cookie sementara
rm -f cookies.txt
```

### Menghentikan Container

```bash
docker compose stop       # berhenti sementara, volume database tetap tersimpan
docker compose down       # hentikan dan hapus container/jaringan, volume DB tetap aman
```

### Prosedur Deploy, Release Job, & Rollback

Urutan standar rilis produksi (migrasi terpisah dari boot web replica):

```bash
# 1. Build multi-stage non-root images
docker compose build

# 2. Jalankan release job satu kali (migrate --force, storage:link, config/route/view cache)
docker compose --profile release run --rm backend-release

# 3. Rollout service aplikasi
docker compose up -d

# 4. Verifikasi readiness & health check
curl -fsS http://127.0.0.1:8000/up
curl -fsS http://127.0.0.1:8000/api/v1/health/ready
```

Jika terjadi regresi pasca-rilis, lakukan **rollback**:

```bash
# 1. Rollback 1 langkah migrasi database terakhir
docker compose --profile release run --rm backend-release php artisan migrate:rollback --step=1 --force

# 2. Deploy ulang image tag stabil sebelumnya dan bersihkan cache
docker compose up -d
docker compose exec backend php artisan optimize:clear
```

### Queue Worker, Scheduler (Cron 1 Menit), & Pemantauan `failed_jobs`

Pada deployment non-container (VM/VPS), pasang cron 1 menit berikut untuk menjalankan scheduler Laravel:

```cron
* * * * * cd /var/www && php artisan schedule:run >> /dev/null 2>&1
```

Pada Docker Compose, service `backend-worker` (`worker.sh`) dan `backend-scheduler` (`scheduler.sh`) berjalan otomatis memakai image non-root. Perintah operasional harian:

```bash
docker compose exec backend php artisan schedule:list
docker compose exec backend php artisan studybuddy:monitor-failed-jobs
docker compose exec backend php artisan queue:failed
docker compose exec backend php artisan queue:retry all
docker compose exec backend php artisan queue:prune-failed --hours=168
```

---

## 4. Akun Uji & Variabel Environment

### Akun Uji (Sinkron dengan `docs/AUDIT.md` & `audit.yml`)

Seluruh akun berikut dibuat oleh `DatabaseSeeder` menggunakan `SEED_PASSWORD` pada `.env.example` dan `backend/.env.example`:

| Role | Email | Password | Hak Akses |
| :--- | :--- | :--- | :--- |
| `admin` | `admin@studybuddy.test` | `SEED_PASSWORD` (`StudyBuddySeed123!`) | Panel Admin (`/admin`, `/api/v1/admin/*`): statistik, manajemen user, moderasi grup/kuis/laporan materi, verifikasi tutor. |
| `user` | `budi@example.com` | `SEED_PASSWORD` (`StudyBuddySeed123!`) | Dashboard Mahasiswa (`/dashboard/*`, `/api/v1/*`): profil, Find Buddy, grup, sesi, materi, kuis, notifikasi, peer tutoring. |
| `user` *(tambahan)* | `siti@example.com` | `SEED_PASSWORD` (`StudyBuddySeed123!`) | Akun uji kedua untuk skenario multi-user, koneksi buddy, dan verifikasi anti-IDOR. |

### Variabel Environment Utama (`.env.example` & `backend/.env.example`)

| Variabel | Nilai Default (`.env.example`) | Fungsi |
| :--- | :--- | :--- |
| `APP_ENV` / `APP_DEBUG` | `local` / `false` | Mode aplikasi (`APP_DEBUG=false` fail-safe di produksi). |
| `APP_URL` | `http://localhost:8000` | Base URL backend Laravel. |
| `FRONTEND_URL` | `http://localhost:3000` | Origin frontend yang diizinkan oleh CORS (`supports_credentials: true`). |
| `SANCTUM_EXPIRATION` | `1440` | Masa berlaku token Sanctum dalam menit (24 jam). |
| `SANCTUM_AUTH_COOKIE` | `studybuddy_auth_token` | Nama `HttpOnly` cookie autentikasi. |
| `DB_CONNECTION` / `DB_HOST` / `DB_PORT` | `pgsql` / `db` / `5432` | Koneksi PostgreSQL 16 di Docker (`127.0.0.1` bila tanpa Docker). |
| `DB_DATABASE` / `DB_USERNAME` / `DB_PASSWORD` | `study_buddy_db` / `studybuddy_user` / *(isi lokal)* | Kredensial database PostgreSQL. |
| `SEED_PASSWORD` | `StudyBuddySeed123!` | Password default seluruh akun uji seeder (`UserSeeder` & `AdminSeeder`). |
| `CACHE_STORE` / `QUEUE_CONNECTION` | `failover` / `failover` | Menggunakan Redis (`redis:6379`) dengan fallback otomatis. |
| `NEXT_PUBLIC_API_URL` | `/api/v1` | Prefix API frontend (diteruskan rewrite Next.js ke `backend:8000`). |
| `NEXT_PUBLIC_BACKEND_ORIGIN` | `http://localhost:8000` | Origin backend untuk aset gambar `/storage`. |

### Konfigurasi per Environment (`development`, `staging`, `production`)

Template environment terpisah tersedia di `backend/` dan `frontend/` tanpa menyertakan rahasia nyata:

| Environment | Template Backend | Template Frontend | Pengaturan Kritis |
| :--- | :--- | :--- | :--- |
| **Development** | `backend/.env.development.example` | `frontend/.env.development.example` | `APP_ENV=local`, `APP_DEBUG=true`, `LOG_CHANNEL=stack`, `SESSION_SECURE_COOKIE=false`, origin `http://localhost:*`. |
| **Staging** | `backend/.env.staging.example` | `frontend/.env.staging.example` | `APP_ENV=staging`, `APP_DEBUG=false`, `LOG_CHANNEL=json`, `LOG_LEVEL=info`, `SESSION_SECURE_COOKIE=true`, `TRUSTED_PROXIES` subnet privat, origin `https://staging*`. |
| **Production** | `backend/.env.production.example` | `frontend/.env.production.example` | `APP_ENV=production`, `APP_DEBUG=false`, `LOG_CHANNEL=json`, `LOG_LEVEL=warning`, `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`, `FILESYSTEM_DISK=s3`, origin `https://*`, ganti seluruh placeholder `CHANGE_ME_*` lewat secret manager. |

Salin template sesuai target environment (contoh untuk development lokal):

```bash
cp backend/.env.development.example backend/.env
cp frontend/.env.development.example frontend/.env.local
```

> Seluruh berkas `.env`, `.env.local`, `.env.development`, `.env.staging`, dan `.env.production` otomatis diabaikan oleh `.gitignore`; hanya berkas template `*.example` yang disimpan di Git.

---

## 5. Pengembangan Lokal Tanpa Docker (Opsional)

Jika ingin menjalankan langsung di host (memerlukan **PHP 8.4+**, **Composer**, **Node.js 22+** sesuai `.nvmrc`/`.node-version`, dan **PostgreSQL 16** aktif):

```bash
# Backend
cd backend
cp .env.example .env
composer install
php artisan key:generate
php artisan migrate --seed
php artisan storage:link
php artisan serve --host=127.0.0.1 --port=8000
```

Buka terminal baru untuk **Frontend**:

```bash
cd frontend
cp .env.example .env.local
npm ci
npm run dev
```

---

## 6. Pengujian, Kualitas Kode, & Kesiapan Deploy

### Backend (Docker PHP 8.4 + PostgreSQL 16)

Test backend menggunakan database terpisah `study_buddy_test` (lihat `backend/phpunit.xml`):

```bash
# 1. Buat database test (cukup sekali)
docker compose exec db createdb -U studybuddy_user study_buddy_test

# 2. Jalankan seluruh test suite backend
docker compose exec backend php artisan test

# 3. Cek gaya kode PHP (Laravel Pint)
docker compose exec backend ./vendor/bin/pint --test

# 4. Uji kesiapan cache deploy (route & config cache)
docker compose exec backend php artisan route:cache
docker compose exec backend php artisan config:cache
docker compose exec backend php artisan optimize:clear
```

### Frontend (Next.js 16 + TypeScript + Vitest)

```bash
# Jalankan seluruh test suite Vitest (dari root atau folder frontend/)
npm test
npm --prefix frontend test

# Cek TypeScript (wajib 0 error sebelum & sesudah build)
npm --prefix frontend run typecheck

# Audit keamanan dependensi produksi (wajib 0 critical/high)
npm --prefix frontend audit --omit=dev --audit-level=high

# Linting & production build
npm --prefix frontend run lint
npm --prefix frontend run build
```

---

## 7. Operability: Backup, Restore Database, & Troubleshooting

### Backup & Restore PostgreSQL (`db`)

```bash
# Backup database study_buddy_db ke file SQL berstempel waktu
docker compose exec -T db pg_dump -U studybuddy_user -d study_buddy_db > backup_studybuddy_$(date +%Y%m%d_%H%M%S).sql

# Restore dari file backup SQL
docker compose exec -T db psql -U studybuddy_user -d study_buddy_db < backup_studybuddy_YYYYMMDD_HHMMSS.sql
```

> Jangan pernah commit file `.sql` hasil backup ke repositori Git.

### Troubleshooting Umum

| Masalah | Penyebab & Solusi |
| :--- | :--- |
| Port `3000`, `8000`, atau `5432` bentrok | Hentikan aplikasi lain yang memakai port tersebut atau sesuaikan pemetaan port pada `docker-compose.yml`. |
| Login berhasil tapi `/dashboard` balik ke `/login` | Pastikan mengakses lewat `http://localhost:3000` (bukan campuran `localhost` dan `127.0.0.1`) agar cookie `studybuddy_auth_token` dan CORS `FRONTEND_URL` cocok. |
| `db` gagal start atau autentikasi DB gagal | Pastikan `.env` di root sudah dibuat sebelum `docker compose up -d`. Untuk reset total volume lokal (menghapus semua data DB lokal), jalankan `docker compose down -v && docker compose up -d --build`. |
| Perubahan `.env` / config belum terbaca | Jalankan `docker compose exec backend php artisan optimize:clear` lalu `docker compose restart backend`. |
| Gambar avatar / file materi tidak muncul | Jalankan `docker compose exec backend php artisan storage:link` dan pastikan `NEXT_PUBLIC_BACKEND_ORIGIN=http://localhost:8000`. |
| Error versi PHP lokal (`requires PHP >= 8.4`) | Jalankan seluruh perintah Artisan/Composer di dalam container `backend` (`docker compose exec backend ...`) yang sudah memakai PHP 8.4. |
