#!/usr/bin/env bash
# Run on the production server (SSH) from the Laravel project root (folder containing artisan).
set -euo pipefail

echo "==> Pull latest code"
git fetch origin
git checkout master
git pull origin master

echo "==> Dependencies"
composer install --no-dev --optimize-autoloader

echo "==> Migrations"
php artisan migrate --force

echo "==> Clear caches"
php artisan optimize:clear

echo "==> Optional: rebuild caches when stable"
# php artisan config:cache
# php artisan route:cache
# php artisan view:cache

echo "==> Ensure storage link"
php artisan storage:link 2>/dev/null || (cd public && ln -snf ../storage/app/public storage)

chmod -R ug+rwx storage bootstrap/cache 2>/dev/null || true

echo "Done. Confirm COPILOT_ENABLED and OPENAI_API_KEY in .env on this server."