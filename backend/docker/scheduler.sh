#!/bin/sh
set -eu

mkdir -p \
    /var/www/storage/framework/cache/data \
    /var/www/storage/logs \
    /var/www/bootstrap/cache

# Jalankan Laravel scheduler setiap 1 menit (setara cron * * * * *).
exec php -d expose_php=0 artisan schedule:work
