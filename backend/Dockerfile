# syntax=docker/dockerfile:1

# ==============================================================================
# Stage 1: Build PHP extensions (compiler & -dev headers stay out of runtime)
# ==============================================================================
FROM php:8.4-cli AS php-builder

RUN apt-get update && apt-get install -y --no-install-recommends \
    build-essential \
    git \
    unzip \
    libonig-dev \
    libxml2-dev \
    libzip-dev \
    libpq-dev \
    && docker-php-ext-install -j"$(nproc)" pdo pdo_pgsql pgsql mbstring zip exif pcntl \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && rm -rf /var/lib/apt/lists/*

# ==============================================================================
# Stage 2: Install Composer dependencies (cached by composer.json & lock)
# ==============================================================================
FROM php-builder AS vendor-builder

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www

COPY composer.json composer.lock ./

ARG APP_ENV=production
RUN if [ "$APP_ENV" = "production" ]; then \
        composer install --no-dev --prefer-dist --no-interaction --no-scripts --optimize-autoloader; \
    else \
        composer install --prefer-dist --no-interaction --no-scripts --optimize-autoloader; \
    fi

# ==============================================================================
# Stage 3: Minimal non-root runtime image
# ==============================================================================
FROM php:8.4-cli AS runtime

RUN apt-get update && apt-get install -y --no-install-recommends \
    ca-certificates \
    curl \
    libonig5 \
    libpq5 \
    libxml2 \
    libzip5 \
    && rm -rf /var/lib/apt/lists/*

COPY --from=php-builder /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
COPY --from=php-builder /usr/local/etc/php/conf.d/ /usr/local/etc/php/conf.d/
COPY docker/php/security.ini /usr/local/etc/php/conf.d/99-security.ini

RUN groupadd --gid 10001 appgroup \
    && useradd --uid 10001 --gid appgroup --shell /bin/sh --create-home appuser

WORKDIR /var/www

COPY --chown=appuser:appgroup --from=vendor-builder /var/www/vendor /var/www/vendor
COPY --chown=appuser:appgroup . /var/www

RUN mkdir -p \
        /var/www/storage/app/public \
        /var/www/storage/app/private \
        /var/www/storage/framework/cache/data \
        /var/www/storage/framework/sessions \
        /var/www/storage/framework/views \
        /var/www/storage/logs \
        /var/www/bootstrap/cache \
        /var/www/.runtime-secrets \
    && rm -f /var/www/bootstrap/cache/*.php \
    && php artisan package:discover --ansi --no-interaction \
    && chown -R appuser:appgroup \
        /var/www/storage \
        /var/www/bootstrap/cache \
        /var/www/public \
        /var/www/.runtime-secrets \
    && chmod -R ug+rwx /var/www/storage /var/www/bootstrap/cache /var/www/.runtime-secrets \
    && chmod +x \
        /var/www/docker/start.sh \
        /var/www/docker/release.sh \
        /var/www/docker/worker.sh \
        /var/www/docker/scheduler.sh

USER appuser

EXPOSE 8000

HEALTHCHECK --interval=10s --timeout=5s --start-period=20s --retries=3 \
    CMD curl -fsS http://127.0.0.1:8000/up >/dev/null || exit 1

CMD ["php", "-d", "expose_php=0", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
