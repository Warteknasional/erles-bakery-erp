#!/usr/bin/env sh
set -eu

cd /var/www/html

# Ensure .env exists for artisan commands even when config comes from container env vars
if [ ! -f .env ] && [ -f .env.example ]; then
    cp .env.example .env
fi

# Bridge Render's DATABASE_URL into Laravel's DB_URL when DB_URL is not explicitly set
if [ -z "${DB_URL:-}" ] && [ -n "${DATABASE_URL:-}" ]; then
    export DB_URL="$DATABASE_URL"
fi

# Optional inline Firebase service-account JSON for cloud FCM & Firestore sync
if [ -n "${FIREBASE_CREDENTIALS_JSON:-}" ]; then
    printf '%s' "$FIREBASE_CREDENTIALS_JSON" > /tmp/firebase-service-account.json
    export FIREBASE_CREDENTIALS="/tmp/firebase-service-account.json"
fi

php artisan config:clear || true

# Run migrations automatically in cloud environments when enabled
if [ "${AUTO_MIGRATE:-true}" = "true" ]; then
    echo "[entrypoint] Running database migrations..."
    php artisan migrate --force
fi

# Seed initial users/categories/products only once when users table is empty
if [ "${AUTO_SEED:-true}" = "true" ]; then
    USER_COUNT=$(php -r "require 'vendor/autoload.php'; \$app = require 'bootstrap/app.php'; \$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); echo \App\Models\User::count();" 2>/dev/null || echo "0")
    if [ "$USER_COUNT" = "0" ]; then
        echo "[entrypoint] Seeding initial database records..."
        php artisan db:seed --force
    else
        echo "[entrypoint] Skipping seed (existing users: $USER_COUNT)."
    fi
fi

PORT_TO_USE="${PORT:-8000}"
echo "[entrypoint] Starting Laravel on 0.0.0.0:${PORT_TO_USE}..."
exec php artisan serve --host=0.0.0.0 --port="$PORT_TO_USE"
