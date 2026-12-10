#!/bin/sh
# Starts the backend the way its README describes: tables, roles, the first admin, then the server.
set -e
cd /app

# Laravel needs a key; the API logs in with database tokens, so a new key per start is fine
if [ -z "$APP_KEY" ]; then
    APP_KEY="$(php artisan key:generate --show)"
    export APP_KEY
fi

php artisan migrate --force
php artisan db:seed --class=PermissionsSeeder --force

# The backend's own command for the first admin; it reads the password from the terminal
if [ -n "$RIVA_ADMIN_EMAIL" ] && [ -n "$RIVA_ADMIN_PASSWORD" ]; then
    printf '%s\n' "$RIVA_ADMIN_PASSWORD" \
        | php artisan dealership:admin "$RIVA_ADMIN_EMAIL" --name="${RIVA_ADMIN_NAME:-Administrator}" \
        || true
fi

exec php artisan serve --host=0.0.0.0 --port=8000
