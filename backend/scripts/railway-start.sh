#!/bin/sh
set -eu

php artisan config:cache
php artisan route:cache

# Keep the existing API and the Laravel scheduler in the same Railway replica.
php artisan serve --host=0.0.0.0 --port="${PORT:-8080}" &
api=$!
php artisan schedule:work &
scheduler=$!

stop() {
    kill "$scheduler" "$api" 2>/dev/null || true
    wait "$scheduler" || true
    wait "$api" || true
}

trap 'stop; exit 0' TERM INT
while kill -0 "$api" 2>/dev/null && kill -0 "$scheduler" 2>/dev/null; do
    sleep 2
done

# Restart the replica if either child unexpectedly exits.
stop
exit 1
