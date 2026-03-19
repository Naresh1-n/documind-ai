# ── Stage 1: Node — build frontend assets ───────────────────
FROM node:20-alpine AS frontend-builder

WORKDIR /app
COPY package*.json ./
RUN npm ci --silent
COPY resources/js ./resources/js
COPY vite.config.ts tsconfig.json tailwind.config.js postcss.config.js ./
RUN npm run build

# ── Stage 2: PHP — install Composer deps ────────────────────
FROM composer:2 AS composer-builder

WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --no-progress \
    --optimize-autoloader \
    --ignore-platform-reqs

# ── Stage 3: Production image ───────────────────────────────
FROM php:8.2-fpm-alpine AS production

# Install system dependencies
RUN apk add --no-cache \
    nginx \
    postgresql-dev \
    redis \
    supervisor \
    && docker-php-ext-install pdo pdo_pgsql bcmath opcache

# PHP production config
COPY docker/php/php.ini     /usr/local/etc/php/conf.d/custom.ini
COPY docker/nginx/nginx.conf /etc/nginx/nginx.conf
COPY docker/supervisor/supervisord.conf /etc/supervisor/conf.d/supervisord.conf

WORKDIR /var/www/html

# Copy built assets from previous stages
COPY --from=composer-builder /app/vendor  ./vendor
COPY --from=frontend-builder  /app/public/build ./public/build
COPY . .

# Set permissions
RUN chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

# Optimise for production
RUN php artisan config:cache \
    && php artisan route:cache \
    && php artisan view:cache

EXPOSE 80

CMD ["/usr/bin/supervisord", "-c", "/etc/supervisor/conf.d/supervisord.conf"]
