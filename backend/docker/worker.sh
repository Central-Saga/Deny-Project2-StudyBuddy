#!/bin/sh
set -eu

mkdir -p \
    /var/www/storage/framework/cache/data \
    /var/www/storage/logs \
    /var/www/bootstrap/cache

# Jalankan Laravel queue worker dengan retry, backoff, timeout, dan max-time aman.
exec php -d expose_php=0 artisan queue:work \
    --sleep=3 \
    --tries=3 \
    --max-time=3600 \
    --timeout=60 \
    --backoff=10
