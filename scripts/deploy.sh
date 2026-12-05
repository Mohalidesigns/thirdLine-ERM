#!/usr/bin/env bash
# Server-side deploy script — invoked by the GitHub Actions runner over SSH
# as the unprivileged `deploy` user. Pulls latest main, rebuilds, migrates,
# and restarts services (restarts via scoped passwordless sudo).
set -euo pipefail

APP_DIR=/var/www/thirdLine-ERM
cd "$APP_DIR"

echo "==> Pulling latest main"
git config --global --add safe.directory "$APP_DIR" || true
git fetch --all --prune
git reset --hard origin/main

echo "==> PHP dependencies"
composer install --no-dev --optimize-autoloader --no-interaction

echo "==> Frontend build"
npm ci --no-audit --no-fund
npm run build

echo "==> Migrations"
php artisan migrate --force

# The permission catalogue is additive: SeedsPermissions::syncCatalog uses
# findOrCreate and givePermissionTo and never revokes, so re-running it on every
# deploy adds the permissions a release introduced to tenants that already exist
# — which a fresh-install seeder otherwise never reaches. Note that it also
# re-grants a catalogue permission an administrator had removed from a built-in
# role, and recreates a built-in role that was deleted.
echo "==> Sync permission catalog"
php artisan db:seed --class=RolesAndPermissionsSeeder --force

# The BCMS process catalogue is fed from Processes. Idempotent: the first run
# gives every BCMS-only process a home in Processes; later runs only reconcile
# anything the observer missed. A failure here must not stop the deploy half
# way (set -e): the catalogue catches up on the next run or by hand.
echo "==> Feed the BCMS process catalogue from Processes"
php artisan bcms:sync-processes --apply || echo "WARNING: bcms:sync-processes failed; see storage/logs and re-run it by hand."

echo "==> Cache config/routes/views"
php artisan config:cache
php artisan route:cache
php artisan view:cache

# Files are owned deploy:www-data with setgid dirs, so www-data inherits
# group ownership automatically — only runtime-writable trees need g+w.
#
# Only what this user owns. The app and the queue worker run as www-data and
# create directories of their own under storage (storage/app/private/rcsa was
# the first); only a file's owner may chmod it, and find cannot descend into a
# www-data directory it may not read. Either error used to abort the deploy
# under `set -e` after migrate but before preflight and the restart — the
# 2026-10-16 deploy of 6ae4611 stopped exactly there. A www-data-owned path is
# already writable by www-data, so skipping it, subtree and all, loses nothing.
# It is listed, not hidden: ownership drift is worth seeing in the deploy log.
echo "==> Ensure runtime-writable permissions"
DEPLOY_USER="$(id -un)"
find storage bootstrap/cache ! -user "$DEPLOY_USER" -prune -print \
    | sed 's/^/    skipped, not owned by '"$DEPLOY_USER"': /'
find storage bootstrap/cache ! -user "$DEPLOY_USER" -prune -o -type d -exec chmod 2775 {} +
find storage bootstrap/cache ! -user "$DEPLOY_USER" -prune -o -type f -exec chmod 664 {} +

# Deliberately AFTER migrate and the config/route/view caches, so preflight
# inspects the configuration and schema this deploy actually produced rather
# than the previous one — several checks read the database, and the module gate
# reads config('features.*') as cached.
#
# And deliberately BEFORE the restart. It is the last point where this script
# can decline to put new workers into service. Not a perfect boundary: the code
# is already on disk from the git reset above, and php-fpm picks up changed
# files on its own unless opcache.validate_timestamps=0 — but the queue worker
# keeps running the old code until it is restarted, and a failed deploy that
# stops here is far easier to reason about than one that completed.
#
# Migrations have already run by this point. That is unavoidable without a
# more elaborate scheme and is worth knowing: a preflight failure means the
# schema moved and the services did not.
echo "==> Preflight"
if ! php artisan app:preflight; then
    echo
    echo "!!  PREFLIGHT FAILED — services were NOT restarted."
    echo "!!  New code is on disk and migrations have run; the queue worker is still"
    echo "!!  on the previous release. Fix what preflight reported, then re-run the"
    echo "!!  deploy. Do not restart the services by hand to 'get it up'."
    echo
    exit 1
fi

echo "==> Restart services"
sudo /usr/bin/systemctl restart php8.4-fpm
sudo /usr/bin/systemctl restart risk-queue

echo "==> Deploy complete: $(git rev-parse --short HEAD)"
