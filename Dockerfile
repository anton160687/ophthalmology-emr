FROM node:24-alpine AS client
WORKDIR /workspace/client
COPY client/package.json client/package-lock.json ./
RUN npm ci
COPY client/ ./
RUN npm run build

FROM php:8.4-cli-bookworm AS demo
RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev libonig-dev unzip \
    && docker-php-ext-install pdo_pgsql mbstring \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /application
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist
COPY . ./
COPY --from=client /workspace/public/app ./public/app
EXPOSE 8080
CMD ["php", "-S", "0.0.0.0:8080", "-t", "public"]

FROM dunglas/frankenphp:1.14.1-php8.4-bookworm AS hosted
WORKDIR /app
RUN install-php-extensions pdo_pgsql mbstring \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY --from=demo /application/ /app/
COPY deployment/Caddyfile /etc/caddy/Caddyfile
CMD ["--config", "/etc/caddy/Caddyfile", "--adapter", "caddyfile"]
