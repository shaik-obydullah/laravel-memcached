#!/bin/sh
set -eu

cd /var/www/html

# The container runs as the host user, so point Composer at a writable home.
export COMPOSER_HOME="${COMPOSER_HOME:-/tmp/composer}"
mkdir -p "$COMPOSER_HOME"

# First boot: create the local environment file.
if [ ! -f .env ]; then
    cp .env.example .env
fi

# First boot: install PHP dependencies.
if [ ! -d vendor ]; then
    composer install --no-interaction --prefer-dist --no-progress
fi

# First boot: Laravel needs an application key.
if ! grep -q '^APP_KEY=base64:' .env; then
    php artisan key:generate --force --no-interaction
fi

# SQLite database file for the demo.
if [ ! -f database/database.sqlite ]; then
    touch database/database.sqlite
fi

php artisan migrate --force --no-interaction

# The seeder uses firstOrCreate(), so this is safe to run on every boot.
php artisan db:seed --force --no-interaction

exec "$@"
