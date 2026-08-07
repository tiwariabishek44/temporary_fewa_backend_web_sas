# syntax=docker/dockerfile:1.7
# ─────────────────────────────────────────────────────────────────
# fewaoms-saas web — production image
# Multi-stage build:
#   1. composer-deps  — PHP vendor (cached on composer.lock)
#   2. node-build     — Vite assets (cached on package-lock.json)
#   3. runtime        — php:8.4-fpm-alpine + supervisord
# PDF/image rendering: wkhtmltopdf (certificates) + Imagick/librsvg (ID cards)
# Chromium/Puppeteer/Node removed — caused crashpad failures in production.
# ─────────────────────────────────────────────────────────────────

# ── Stage 1: Composer ────────────────────────────────────────────
# composer:lts pins to a stable PHP that matches our vendor lock (8.1-8.4),
# avoiding the rolling :2 tag picking up PHP 8.5 which breaks nette/schema.
FROM composer:lts AS composer-deps
WORKDIR /app
COPY composer.json composer.lock ./
# --ignore-platform-reqs is safe here: we only collect dependencies into
# vendor/. Real platform validation happens in the runtime stage where
# php-fpm-alpine has the correct extensions installed.
RUN composer install \
        --no-dev \
        --no-scripts \
        --no-autoloader \
        --prefer-dist \
        --ignore-platform-reqs

# ── Stage 2: Node / Vite ─────────────────────────────────────────
FROM node:22-alpine AS node-build
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --prefer-offline --no-audit --fund=false
COPY vite.config.* ./
COPY resources/ ./resources/
COPY public/ ./public/
RUN npm run build

# ── Stage 3: wkhtmltopdf binary (Alpine-compatible, no apt/apk package) ─────
# wkhtmltopdf is not in Alpine's apk repos; surnet builds a patched-Qt binary
# against Alpine's musl libc that we can copy directly into the runtime stage.
FROM surnet/alpine-wkhtmltopdf:3.23.2-0.12.6-small AS wkhtmltopdf-build

# ── Stage 4: Runtime ─────────────────────────────────────────────
FROM php:8.4-fpm-alpine AS runtime

# OS deps + PHP extensions
# `fcgi`        — cgi-fcgi used by php-fpm-healthcheck
# `imagemagick` + `librsvg` — powers Imagick PECL extension for ID card / QR
# `ghostscript` — required for Imagick to rasterise wkhtmltopdf PDFs into the
#                 certificate preview PNG (Imagick uses Ghostscript as its PDF
#                 delegate; without it the cert render throws "no decode
#                 delegate for this image format `PDF'")
# `ttf-dejavu` + `fontconfig` — fonts available to wkhtmltopdf
# `font-noto-devanagari` — Devanagari (Nepali) coverage for librsvg/Pango. Without
#                 it `fc-list :lang=ne` is EMPTY and every Nepali glyph on an ID
#                 card rasterises as tofu (□□□). The repo's own TTFs are also
#                 installed below (authoritative faces); this package is the
#                 belt-and-braces system-wide fallback. Lives in Alpine
#                 `community`, already enabled (imagemagick comes from there).
# wkhtmltopdf binary is copied from the surnet stage (musl-linked, no apk pkg)
RUN apk add --no-cache \
        supervisor curl bash fcgi \
        libpng libjpeg-turbo freetype libzip icu libxml2 oniguruma \
        imagemagick imagemagick-libs \
        librsvg \
        ghostscript \
        ttf-dejavu fontconfig font-noto-devanagari \
        # X11/stdc++ runtime libs required by the wkhtmltopdf musl binary
        libstdc++ libx11 libxrender libxext \
        mysql-client \
    && apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS \
        libpng-dev libjpeg-turbo-dev freetype-dev libzip-dev \
        icu-dev libxml2-dev oniguruma-dev linux-headers \
        imagemagick-dev librsvg-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_mysql mbstring bcmath intl gd zip xml opcache pcntl \
    && pecl install redis imagick \
    && docker-php-ext-enable redis imagick \
    && apk del .build-deps \
    && rm -rf /var/cache/apk/* /tmp/* /usr/local/lib/php/test \
    # Alpine's ImageMagick ships a deny-all coder policy; whitelist PDF/PS/EPS
    # so the cert-render Imagick rasterise step can actually open the PDF that
    # Ghostscript decoded. Idempotent — wraps the default coder pattern.
    && sed -i 's#pattern="{GIF,JPEG,PNG,WEBP}"#pattern="{GIF,JPEG,PNG,WEBP,PDF,PS,EPS}"#' /etc/ImageMagick-7/policy.xml

# Copy the wkhtmltopdf binary from surnet stage into the runtime image
COPY --from=wkhtmltopdf-build /bin/wkhtmltopdf /usr/local/bin/wkhtmltopdf

# ── Fonts (ID cards + certificates) ──────────────────────────────
# ID cards rasterise via Imagick → librsvg. librsvg resolves fonts through
# FONTCONFIG/PANGO and ignores the base64 `@font-face{src:url(data:font/ttf;…)}`
# block that App\Services\IdCards\Renderer::fontStyleBlock() embeds in the SVG —
# that block only ever served the *browser* previews. So the ONLY way a glyph
# reaches a rendered card is via a font installed in the image. Install the
# repo's authoritative faces (the same TTFs the previews embed, so preview and
# print agree) into their own /usr/share/fonts dir and rebuild the cache.
#
# Deliberately placed BEFORE the app `COPY . .` below: that copy only writes
# /var/www/html, so it can never clobber /usr/share/fonts — and this layer stays
# cached across app-code changes.
COPY resources/fonts/*.ttf /usr/share/fonts/truetype/fewaoms/
COPY docker/fonts/local.conf /etc/fonts/conf.d/99-fewaoms.conf

# Build-time guard: an image must NEVER again ship without Devanagari coverage.
#   1. `fc-list :lang=ne` non-empty  → Nepali glyphs exist somewhere in the image.
#   2. exact-match family check      → our own faces resolve as the PRIMARY for
#      each family the layouts request. `grep -qx` (whole-line) is required: the
#      weak Devanagari fallback in 99-fewaoms.conf makes fontconfig report
#      "Noto Sans Devanagari" for an unmatched pattern, which CONTAINS the
#      substring "Noto Sans" and would silently false-pass a plain `grep -q`.
#
#      EVERY family a shipped layout names has to be listed here, not just the
#      sans pair. The ncda-portrait card is set in 'Noto Serif' /
#      'Noto Serif Devanagari'; if either TTF ever fails to land, fontconfig
#      silently substitutes the nearest match (the sans face, or DejaVu Serif)
#      and the card rasterises in the WRONG TYPE with no error anywhere — the
#      same failure mode as the tofu incident, one step less obvious. A missing
#      face must fail the BUILD, not the print run.
#      Note 'Noto Serif' must be tested before/independently of
#      'Noto Serif Devanagari' for the same whole-line reason as above.
RUN fc-cache -f \
    && fc-list :lang=ne | grep -q . \
    && fc-match --format '%{family}\n' 'Noto Sans' | grep -qx 'Noto Sans' \
    && fc-match --format '%{family}\n' 'Noto Sans Devanagari' | grep -qx 'Noto Sans Devanagari' \
    && fc-match --format '%{family}\n' 'Noto Serif' | grep -qx 'Noto Serif' \
    && fc-match --format '%{family}\n' 'Noto Serif Devanagari' | grep -qx 'Noto Serif Devanagari' \
    && fc-match --format '%{family}\n' 'Marcellus' | grep -qx 'Marcellus' \
    && echo "fonts OK: $(fc-list :lang=ne | wc -l) Devanagari faces registered"

ENV HOME=/tmp


# PHP-FPM healthcheck helper
RUN curl -sSL https://raw.githubusercontent.com/renatomefi/php-fpm-healthcheck/master/php-fpm-healthcheck \
        -o /usr/local/bin/php-fpm-healthcheck \
    && chmod +x /usr/local/bin/php-fpm-healthcheck

# PHP / FPM / Supervisor configs
COPY docker/php/php.ini          /usr/local/etc/php/conf.d/99-production.ini
COPY docker/php/www.conf         /usr/local/etc/php-fpm.d/www.conf
COPY docker/php/supervisord.conf /etc/supervisord.conf

WORKDIR /var/www/html

# Application code
COPY --chown=www-data:www-data . .

# Drop dev artefacts that slipped through .dockerignore
RUN rm -rf node_modules tests .phpunit.result.cache .git .github deploy

# Composer binary (only needed for dump-autoload below)
COPY --from=composer-deps /usr/bin/composer /usr/local/bin/composer

# Vendor from composer stage
COPY --from=composer-deps --chown=www-data:www-data /app/vendor/ ./vendor/

# These writable paths must exist BEFORE dump-autoload: its post-autoload-dump
# hook runs `artisan package:discover`, which writes the package manifest into
# bootstrap/cache and instantiates the view compiler (needs framework/views).
# .dockerignore strips bootstrap/cache/* from the context, so recreate it here.
RUN mkdir -p bootstrap/cache \
        storage/framework/{cache,sessions,views,testing} \
        storage/logs

# --no-scripts: skip the post-autoload-dump hook (artisan package:discover).
# It runs the framework with no .env present (env is mounted at runtime), so
# config('view.compiled') resolves null and the Blade compiler throws "valid
# cache path". The package manifest is rebuilt automatically at runtime.
RUN composer dump-autoload --optimize --no-dev --classmap-authoritative --no-scripts

# Built Vite assets (overwrites stale public/build if any)
COPY --from=node-build --chown=www-data:www-data /app/public/build/ ./public/build/

# Storage + cache dirs (volumes overlay storage at runtime)
RUN mkdir -p \
        storage/framework/{cache,sessions,views,testing} \
        storage/logs \
        storage/app/{public,private} \
        bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

EXPOSE 9000
STOPSIGNAL SIGQUIT

# Supervisord runs php-fpm + queue workers + scheduler in one container.
CMD ["supervisord", "-c", "/etc/supervisord.conf"]
