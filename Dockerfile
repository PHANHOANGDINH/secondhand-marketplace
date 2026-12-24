# Production image for one container: nginx (public port $PORT, default 8080) serves the built Vue app and passes
# /api, /sanctum, /up to PHP-FPM; /app and /apps go to Reverb on 127.0.0.1:6001; the scheduler runs beside them.
# Build: docker build -t passdi-web --build-arg VITE_REVERB_APP_KEY=... --build-arg VITE_REVERB_HOST=<domain> .
# Secrets are runtime environment variables only, never build args (VITE_* values end up in public JavaScript).

# ---- 1. Frontend build ----
FROM node:24-alpine AS frontend
WORKDIR /app
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY frontend/ ./
ARG VITE_API_BASE_URL=/
ARG VITE_REVERB_APP_KEY=
ARG VITE_REVERB_HOST=
ARG VITE_REVERB_PORT=443
ARG VITE_REVERB_SCHEME=https
ARG VITE_GOOGLE_CLIENT_ID=
ENV VITE_API_BASE_URL=$VITE_API_BASE_URL \
    VITE_REVERB_APP_KEY=$VITE_REVERB_APP_KEY \
    VITE_REVERB_HOST=$VITE_REVERB_HOST \
    VITE_REVERB_PORT=$VITE_REVERB_PORT \
    VITE_REVERB_SCHEME=$VITE_REVERB_SCHEME \
    VITE_GOOGLE_CLIENT_ID=$VITE_GOOGLE_CLIENT_ID
RUN npm run build

# ---- 2. Runtime ----
FROM php:8.4-fpm-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends nginx supervisor libicu-dev libzip-dev libpng-dev \
        libjpeg62-turbo-dev libwebp-dev libfreetype6-dev unzip \
    && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
    && docker-php-ext-install -j"$(nproc)" bcmath exif gd intl opcache pcntl pdo_mysql zip \
    && rm -rf /var/lib/apt/lists/* /etc/nginx/sites-enabled/default \
    && ln -sf /dev/stdout /var/log/nginx/access.log \
    && ln -sf /dev/stderr /var/log/nginx/error.log

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY deploy/php.ini /usr/local/etc/php/conf.d/zz-passdi.ini
COPY deploy/php-fpm.conf /usr/local/etc/php-fpm.d/zz-passdi.conf
COPY deploy/nginx.conf /etc/nginx/conf.d/passdi.conf
COPY deploy/supervisord.conf /etc/supervisor/passdi.conf
COPY deploy/start.sh /usr/local/bin/passdi-start

WORKDIR /var/www/backend

# Dependencies first so code changes reuse this layer.
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist

COPY backend/ ./
COPY --from=frontend /app/dist /var/www/frontend
# Demo product photos and videos (local storage is not in git; Render free has no persistent disk).
COPY deploy/storage-seed/ storage/app/public/

RUN composer dump-autoload --optimize --no-dev \
    && php artisan package:discover --ansi \
    && mkdir -p storage/app/public storage/app/private storage/framework/cache/data storage/framework/sessions \
        storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod +x /usr/local/bin/passdi-start

EXPOSE 8080
CMD ["passdi-start"]
