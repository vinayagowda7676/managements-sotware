#!/usr/bin/env bash
# Production deploy script — runs on the EC2 server (triggered by GitHub Actions on
# every push to the `production` branch, or run manually: bash scripts/deploy.sh).
set -euo pipefail

APP_DIR="/var/www/taskly"
BRANCH="production"

cd "$APP_DIR"

echo "==> Entering maintenance mode"
php artisan down --retry=60 || true

echo "==> Pulling latest $BRANCH"
git fetch origin "$BRANCH"
git reset --hard "origin/$BRANCH"

echo "==> Installing PHP dependencies"
composer install --no-dev --optimize-autoloader --no-interaction

echo "==> Building frontend"
npm ci
npm run build

echo "==> Running database migrations"
php artisan migrate --force

echo "==> Refreshing caches"
php artisan config:cache
php artisan route:cache || php artisan route:clear
php artisan view:cache || php artisan view:clear

echo "==> Fixing permissions"
sudo chown -R www-data:www-data storage bootstrap/cache || true

echo "==> Reloading PHP-FPM (clears OPcache)"
sudo systemctl reload php8.3-fpm || true

echo "==> Leaving maintenance mode"
php artisan up

echo "==> Deploy complete: $(git rev-parse --short HEAD)"
