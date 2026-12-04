#!/usr/bin/env bash
set -e

ROLE="${CONTAINER_ROLE:-web}"

if [ "$ROLE" = "web" ]; then
    echo "[netra-web] Running database migrations..."
    php artisan migrate --force
    if [ "${AUTO_SEED_IF_EMPTY:-true}" = "true" ]; then
        php artisan netra:ensure-seeded
    fi
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
    exec /usr/bin/supervisord -c /etc/supervisord.conf
elif [ "$ROLE" = "reverb" ]; then
    echo "[netra-reverb] Starting Laravel Reverb WebSocket server..."
    exec php artisan reverb:start --host=0.0.0.0 --port=8080
elif [ "$ROLE" = "queue" ]; then
    echo "[netra-queue] Starting Queue Worker & Redis Telemetry Subscriber..."
    exec /usr/bin/supervisord -c /etc/supervisord-queue.conf
else
    exec "$@"
fi
