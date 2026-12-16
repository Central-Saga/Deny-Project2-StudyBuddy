#!/bin/sh
set -eu

echo "[release] Memastikan direktori storage & cache tersedia..."
mkdir -p \
    /var/www/storage/app/public \
    /var/www/storage/app/private \
    /var/www/storage/framework/cache/data \
    /var/www/storage/framework/sessions \
    /var/www/storage/framework/views \
    /var/www/storage/logs \
    /var/www/bootstrap/cache

echo "[release] Memeriksa koneksi database sebelum migrasi..."
php artisan db:monitor --max=100 --no-interaction >/dev/null 2>&1 || true

echo "[release] Menjalankan migrasi database (--force)..."
php artisan migrate --force --no-interaction

echo "[release] Memastikan symlink public/storage..."
if [ ! -L /var/www/public/storage ]; then
    php artisan storage:link --no-interaction
fi

echo "[release] Membangun cache konfigurasi, route, dan view..."
php artisan config:cache --no-interaction
php artisan route:cache --no-interaction
php artisan view:cache --no-interaction

echo "[release] Release job selesai dengan sukses."
