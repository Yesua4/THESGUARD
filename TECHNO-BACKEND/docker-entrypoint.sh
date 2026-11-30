#!/bin/sh
# Shared entrypoint for both the "web" (Laravel API) and "reverb" (websocket
# server) processes -- they run from the same Docker image, just with a
# different PROCESS_TYPE env var set per Render/Railway service, mirroring
# the Heroku-style Procfile pattern without needing per-platform start-command
# syntax.
set -e

PORT="${PORT:-10000}"

if [ "$PROCESS_TYPE" = "reverb" ]; then
    exec php artisan reverb:start --host=0.0.0.0 --port="$PORT"
fi

php artisan migrate --force --no-interaction
php artisan config:cache

# Laravel scheduler (weekly database backup, see routes/console.php), in the
# background of the web service only. It is restarted if it ever exits, and
# a failure in it never affects the API below. Set RUN_SCHEDULER=false on the
# service to turn it off without a code change.
if [ "${RUN_SCHEDULER:-true}" != "false" ]; then
    ( while true; do php artisan schedule:work || true; sleep 60; done ) &
fi

exec php artisan serve --host=0.0.0.0 --port="$PORT"
