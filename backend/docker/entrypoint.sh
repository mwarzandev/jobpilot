#!/bin/sh
# Starts JobPilot's backend container. ROLE decides what it runs:
#   ROLE=web     (default) the API, served by FrankenPHP on $PORT
#   ROLE=worker  the queue worker that talks to Gemini
#   ROLE=all     both in one container (for free hosting plans without background workers)
set -e

cd /app

# Any other command (e.g. "php artisan key:generate --show") runs as is.
if [ "$#" -gt 0 ]; then
  exec "$@"
fi

if [ -z "$APP_KEY" ]; then
  echo "APP_KEY is not set. Generate one with: php artisan key:generate --show" >&2
  exit 1
fi

mkdir -p storage/app/private storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs
php artisan config:cache
php artisan route:cache

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
  php artisan migrate --force
fi

worker() {
  # --max-time restarts the worker every hour so memory stays low; the loop brings it back.
  while true; do
    php artisan queue:work --tries=1 --timeout=200 --max-time=3600 || sleep 5
  done
}

case "${ROLE:-web}" in
  worker)
    exec php artisan queue:work --tries=1 --timeout=200
    ;;
  all)
    worker &
    exec frankenphp php-server --root /app/public --listen ":${PORT:-8000}"
    ;;
  *)
    exec frankenphp php-server --root /app/public --listen ":${PORT:-8000}"
    ;;
esac
