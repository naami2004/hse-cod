# syntax=docker/dockerfile:1
# HSE-COD portable image.
# Multi-stage: base (dev libs) -> ext-build (compile PHP extensions) ->
# vendor (Composer, --no-dev) -> runtime (clean php:8.3-apache-bookworm +
# runtime shared libs only + compiled extensions copied from ext-build).
# A `test` stage (FROM runtime + Composer dev deps) exists ONLY for running
# phpunit in acceptance; it is never the shipped runtime image.
# No secrets are baked in: configuration arrives via environment / .env at run time.

FROM php:8.3-apache-bookworm AS base

RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip curl openssl ca-certificates \
        libldap2-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev libwebp-dev \
        libzip-dev libicu-dev libonig-dev libxml2-dev \
    && rm -rf /var/lib/apt/lists/*

# --- Compile PHP extensions (build stage only) -------------------------------
FROM base AS ext-build

RUN docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" \
        gd ldap mbstring xml zip bcmath pdo_mysql exif opcache intl

COPY docker/php.ini /usr/local/etc/php/conf.d/hse.ini

WORKDIR /var/www/html

# --- Composer dependencies (production set) ----------------------------------
FROM ext-build AS vendor

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
# Composer's curl timeout is max(default_socket_timeout, 300)s per download;
# on slow links the largest dists (mpdf) need more than 300s, so raise it for
# this install only. The cache mount keeps completed dists between rebuilds.
RUN --mount=type=cache,target=/root/.cache/composer \
    php -d default_socket_timeout=3600 /usr/bin/composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress

# --- Runtime -----------------------------------------------------------------
# Same pinned base tag as the build stages, but ONLY the runtime shared
# libraries the compiled extensions actually link against (verified with
# `ldd` on gd.so/ldap.so/intl.so and `apt-cache depends` on bookworm):
#   libldap2-dev        -> libldap-2.5-0
#   libpng-dev          -> libpng16-16
#   libjpeg62-turbo-dev -> libjpeg62-turbo
#   libfreetype6-dev    -> libfreetype6
#   libwebp-dev         -> libwebp7 (GD WebP upload support)
#   libzip-dev          -> libzip4
#   libicu-dev          -> libicu72
#   libonig-dev         -> libonig5
#   libxml2-dev         -> libxml2
# curl is kept for the image HEALTHCHECK and openssl for the entrypoint's
# SETUP_TOKEN generation. git/unzip are build-time only and are NOT shipped.
FROM php:8.3-apache-bookworm AS runtime

RUN apt-get update && apt-get install -y --no-install-recommends \
        ca-certificates curl openssl \
        libldap-2.5-0 libpng16-16 libjpeg62-turbo libfreetype6 libwebp7 \
        libzip4 libicu72 libonig5 libxml2 \
    && rm -rf /var/lib/apt/lists/*

# Compiled extensions + their ini files from the ext-build stage.
COPY --from=ext-build /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
COPY --from=ext-build /usr/local/etc/php/conf.d/ /usr/local/etc/php/conf.d/

WORKDIR /var/www/html

RUN a2dismod mpm_event \
    && a2enmod mpm_prefork rewrite ssl alias \
    && a2dismod status || true

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY --from=vendor /var/www/html/vendor ./vendor
COPY . .

# Neutral placeholder branding at build time (real logo stays replaceable
# through the existing admin logo upload once the app is configured).
COPY docker/generic-logo.svg public/images/company-logo.svg
COPY docker/generic-logo.svg public/favicon.svg

COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/entrypoint.sh /usr/local/bin/hse-entrypoint.sh
COPY docker/apply-network.sh /usr/local/bin/hse-apply-network.sh
RUN chmod +x /usr/local/bin/hse-entrypoint.sh /usr/local/bin/hse-apply-network.sh

# Autoloader: try a full package discovery at build time (no .env / DB here);
# if it fails, ship the no-scripts autoloader and let the app discover
# packages on first boot once its environment is present.
RUN composer dump-autoload --optimize --no-dev --no-scripts \
    && (php artisan package:discover --ansi \
        || (echo "package:discover failed at build time; removing partial manifests, runtime will rediscover" \
            && rm -f bootstrap/cache/packages.php bootstrap/cache/services.php))

RUN mkdir -p \
        storage/app/private/cods \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && touch storage/logs/laravel.log \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R u+rwX,go+rX storage bootstrap/cache \
    && apachectl -t

# Image-level env defaults (compose `environment:` / `env_file` override).
ENV DB_CONNECTION=mysql CACHE_STORE=database SESSION_DRIVER=file QUEUE_CONNECTION=database

LABEL org.opencontainers.image.title="HSE-COD" \
      org.opencontainers.image.description="HSE-COD application (Apache/mod_php, Laravel)" \
      org.opencontainers.image.authors="Hichem Naami" \
      org.opencontainers.image.licenses="Apache-2.0" \
      org.opencontainers.image.copyright="Copyright 2026 Hichem Naami" \
      com.hse.cod.project="hse-cod-test"

HEALTHCHECK --interval=30s --timeout=5s --start-period=60s --retries=3 \
    CMD curl -fsS http://127.0.0.1/login >/dev/null || exit 1

ENTRYPOINT ["/usr/local/bin/hse-entrypoint.sh"]
CMD ["apache2-foreground"]
EXPOSE 80 443

# --- Test stage (acceptance only, NOT the shipped runtime) -------------------
# FROM runtime + Composer + dev dependencies (incl. phpunit) + tests.
# Build:  docker build --target test -t hse-cod:test .
FROM runtime AS test

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
RUN --mount=type=cache,target=/root/.cache/composer \
    php -d default_socket_timeout=3600 /usr/bin/composer install --no-interaction --no-progress --prefer-dist \
    && composer dump-autoload --no-scripts
