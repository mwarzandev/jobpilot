# JobPilot API (Laravel 13) on FrankenPHP.
# The same image runs the web server or the queue worker (see docker/entrypoint.sh).
FROM dunglas/frankenphp:1-php8.3

# The base image gives frankenphp the "bind to port 80" file capability. Hosts like
# Render block binaries with file capabilities ("Operation not permitted"), and we
# listen on $PORT (> 1024) anyway, so the capability is removed.
RUN install-php-extensions pdo_pgsql pdo_sqlite pcntl intl zip opcache @composer \
 && setcap -r /usr/local/bin/frankenphp

WORKDIR /app
ENV COMPOSER_ALLOW_SUPERUSER=1 \
    APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    PORT=8000

# Dependencies first, so code changes do not reinstall them.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY . .
# dump-autoload also runs "php artisan package:discover" (composer.json scripts).
RUN composer dump-autoload --optimize --no-dev \
 && chmod +x docker/entrypoint.sh \
 && chown -R www-data:www-data storage bootstrap/cache

# The base image checks Caddy's admin API, which php-server does not run.
# Hosting platforms check GET /up instead.
HEALTHCHECK NONE

EXPOSE 8000
ENTRYPOINT ["/app/docker/entrypoint.sh"]
