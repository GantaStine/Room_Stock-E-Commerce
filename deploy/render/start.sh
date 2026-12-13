#!/bin/sh
set -eu

php artisan migrate --force

if [ "${RENDER_DEMO_SEED:-false}" = "true" ]; then
    php artisan db:seed --class=RenderDemoSeeder --force
fi

php artisan storage:link --force
php artisan config:cache
php artisan view:cache

exec apache2-foreground
