#!/bin/sh
set -eu

# Gunakan APP_KEY dari environment jika sudah tersedia.
# Jika kosong pada development lokal, buat dan simpan key secara persisten.
KEY_FILE="/var/www/.runtime-secrets/app_key"

if [ -z "${APP_KEY:-}" ]; then
    mkdir -p "$(dirname "$KEY_FILE")"
    if [ ! -s "$KEY_FILE" ]; then
        umask 077
        php -r 'echo "base64:" . base64_encode(random_bytes(32)) . PHP_EOL;' > "$KEY_FILE"
    fi

    APP_KEY="$(cat "$KEY_FILE")"
    export APP_KEY
fi

# Pastikan direktori storage & cache tersedia dan dapat ditulis user non-root.
mkdir -p \
    /var/www/storage/app/public \
    /var/www/storage/app/private \
    /var/www/storage/framework/cache/data \
    /var/www/storage/framework/sessions \
    /var/www/storage/framework/views \
    /var/www/storage/logs \
    /var/www/bootstrap/cache

# Buat symlink public/storage secara idempoten untuk berkas disk public (avatar).
if [ ! -L /var/www/public/storage ]; then
    php artisan storage:link --no-interaction
fi

# Verifikasi izin tulis direktori upload publik & privat.
test -w /var/www/storage/app/public
test -w /var/www/storage/app/private

# CATATAN: Migrasi database sengaja TIDAK dijalankan saat boot container web.
# Jalankan migrasi melalui release job terpisah: /var/www/docker/release.sh

# Jalankan Laravel sebagai proses utama container (PID 1 via exec).
exec php -d expose_php=0 artisan serve --host=0.0.0.0 --port="${PORT:-8000}"
