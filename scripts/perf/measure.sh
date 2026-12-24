#!/usr/bin/env bash
# Measures the CMS on a big site. Makes a copy of the working tree in $PERF_DIR (default /tmp/cms-perf), installs it there,
# fills it with data and opens the pages. Needs PHP with pdo_sqlite or pdo_mysql, nothing in the working tree changes.
#
#   scripts/perf/measure.sh sqlite
#   DB_HOST=127.0.0.1 DB_DATABASE=cms_perf DB_USERNAME=... DB_PASSWORD=... scripts/perf/measure.sh mysql
#
# The database must be empty or left by the previous run: the data are reused, so "before" and "after" compare the same site.
set -euo pipefail

DB="${1:-sqlite}"; FILTER="${2:-}"
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
WORK="${PERF_DIR:-/tmp/cms-perf}/$DB"
mkdir -p "$WORK"

# The code is new on every run, the database, the settings and the uploads stay.
tar -C "$ROOT" -cf - --exclude=./.git --exclude=./build --exclude=./node_modules --exclude=./storage --exclude=./.env \
    --exclude='./database/*.sqlite' --exclude='./bootstrap/cache/*.php' --exclude=./public/uploads . | tar -C "$WORK" -xf -
cd "$WORK"
mkdir -p storage/app storage/logs storage/framework/{cache/data,sessions,views} public/uploads
[ -f .env ] || { cp .env.example .env; php artisan key:generate --quiet; }

export DB_CONNECTION="$DB" APP_ENV=production APP_DEBUG=false LOG_LEVEL=error
[ "$DB" != sqlite ] || export DB_DATABASE="$WORK/database/database.sqlite"

if [ ! -f storage/perf-ready ]; then
    php artisan cms:install --no-interaction --site-name=Perf --admin-name=Perf --admin-email=perf@example.com --admin-password=perf-password
    php -d memory_limit=1G scripts/perf/seed.php ${PERF_SIZE:-}
    [ -f storage/perf-ready ]
fi

SECONDS=0; php artisan migrate --force --quiet; echo "migrations: $SECONDS s"
# The provider with the measurements exists only in this copy.
grep -q PerfProvider bootstrap/providers.php || sed -i 's#^return \[#require_once __DIR__."/../scripts/perf/PerfProvider.php";\n\nreturn [\n    Perf\\PerfProvider::class,#' bootstrap/providers.php
php artisan view:cache --quiet
php -r 'require "vendor/autoload.php"; $a = require "bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $s = microtime(true); app(App\Cms\Content\SearchIndex::class)->fill(600); printf("search index: %.0f s, %d MB\n", microtime(true) - $s, memory_get_peak_usage(true) / 1048576);'
php scripts/perf/measure.php "$FILTER"
[ -n "$FILTER" ] || php -d memory_limit=128M scripts/perf/copy.php
