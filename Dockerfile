# Single-stage build: installs PHP + Node side by side, builds the Vite/Inertia
# frontend during the image build (not at container start, so cold starts on
# Render's free tier stay fast), then serves the app with `php artisan serve`.
#
# Kept simple on purpose (no nginx or php-fpm): the users are barangay staff, BHWs
# and residents, not high-volume traffic. PHP's own server answers one request at
# a time per worker, so it runs several workers (PHP_CLI_SERVER_WORKERS below):
# a room of people scanning the same QR code at a demo is then served side by side
# instead of in a queue. Swapping to nginx and php-fpm is the next step if real
# traffic ever needs it.
FROM php:8.4-cli

RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip curl libpq-dev libzip-dev libicu-dev \
    && docker-php-ext-install pdo pdo_pgsql pgsql zip intl bcmath opcache \
    && curl -fsSL https://deb.nodesource.com/setup_22.x | bash - \
    && apt-get install -y --no-install-recommends nodejs \
    && rm -rf /var/lib/apt/lists/*

# Must hold the registration form: 11 files of up to 5 MB (SubmitRegistrationRequest). PHP's own
# defaults (2 MB a file, 8 MB in all) would refuse most phone photos.
RUN { echo 'upload_max_filesize=6M'; echo 'post_max_size=64M'; echo 'max_file_uploads=20'; echo 'expose_php=Off'; } \
        > /usr/local/etc/php/conf.d/zz-resitrack.ini

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html
COPY . .

RUN composer install --no-dev --optimize-autoloader --no-interaction

# Wayfinder's Vite plugin shells out to `php artisan` to discover routes while
# building the frontend, so Laravel needs to be bootable at build time. This
# APP_KEY is a throwaway - Render injects the real one as an env var at
# container start, which takes priority over anything baked into the image.
RUN php -r "file_exists('.env') || copy('.env.example', '.env');" \
    && php artisan key:generate --force

RUN npm ci && npm run build

ENV APP_ENV=production
ENV LOG_CHANNEL=stderr
# Four requests answered at the same time. Laravel honours this only with
# `--no-reload` (see the CMD). Each worker is small, well inside the free plan's
# memory. Render's dashboard can override it without a new image.
ENV PHP_CLI_SERVER_WORKERS=4

EXPOSE 10000

# Runs on every boot (including every free-tier wake from sleep), not just the
# first deploy - migrate is safe to re-run (skips what's already applied), and
# this way a new migration merged into main gets applied automatically on the
# next boot without a manual step.
# The PSGC address lists load once (43,000+ places) and are skipped after that.
# A failed import must not keep the site from starting, so it is allowed to fail.
CMD php artisan migrate --force \
    && { php artisan psgc:import --if-empty || echo "PSGC import failed; address pickers will be empty until it is re-run"; } \
    && php artisan config:cache \
    && php artisan route:cache \
    && php artisan serve --no-reload --host=0.0.0.0 --port=${PORT:-10000}
