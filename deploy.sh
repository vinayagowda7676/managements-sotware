#!/usr/bin/env bash
#
# deploy.sh — runs ON the EC2 server to release the latest code.
#
# The GitHub Actions "deploy" job SSHes in, pulls origin/main, then runs this
# script. You can also run it by hand on the server for a manual release:
#
#     cd /var/www/app && git pull && ./deploy.sh
#
# It is safe to re-run (idempotent).

set -euo pipefail

echo "==> Deploy started: $(date)"

# Match the PHP-FPM service to your installed version, e.g. php8.3-fpm.
PHP_FPM_SERVICE="php8.3-fpm"

# ---------------------------------------------------------------------------
# 1) Maintenance mode (so users see a 503 instead of half-deployed code).
#    '|| true' so a fresh/never-installed app doesn't abort the script.
# ---------------------------------------------------------------------------
php artisan down --retry=15 || true

# ---------------------------------------------------------------------------
# 2) PHP dependencies — production only, optimized autoloader.
# ---------------------------------------------------------------------------
echo "==> Installing Composer dependencies"
composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist

# ---------------------------------------------------------------------------
# 3) Frontend build (React/Inertia via Vite).
# ---------------------------------------------------------------------------
echo "==> Building frontend assets"
npm ci
npm run build

# ---------------------------------------------------------------------------
# 4) Database migrations. --force is required to run in production.
# ---------------------------------------------------------------------------
echo "==> Running migrations"
php artisan migrate --force

# ---------------------------------------------------------------------------
# 5) Rebuild framework caches for speed.
# ---------------------------------------------------------------------------
echo "==> Rebuilding caches"
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache || true

# Make sure the public storage symlink exists.
php artisan storage:link || true

# ---------------------------------------------------------------------------
# 6) Restart queue workers so they pick up the new code.
# ---------------------------------------------------------------------------
php artisan queue:restart || true

# ---------------------------------------------------------------------------
# 7) Reload PHP-FPM to clear OPcache (new code takes effect).
#    Requires passwordless sudo for exactly this command — see DEPLOYMENT.md.
# ---------------------------------------------------------------------------
if command -v systemctl >/dev/null 2>&1; then
  sudo systemctl reload "${PHP_FPM_SERVICE}" 2>/dev/null || echo "!! Skipped PHP-FPM reload (configure sudo — see DEPLOYMENT.md)"
fi

# ---------------------------------------------------------------------------
# 8) Bring the app back online.
# ---------------------------------------------------------------------------
php artisan up

echo "==> Deploy finished: $(date)"
