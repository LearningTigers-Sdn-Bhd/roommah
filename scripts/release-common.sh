#!/usr/bin/env bash
# Sourced by deploy.sh and rollback.sh. Failure deliberately leaves maintenance on.
set -euo pipefail
export GIT_TERMINAL_PROMPT=0
cd "$(dirname "$0")/.."
state=$(git rev-parse --absolute-git-dir)
previous="$state/roommah-previous"
mkdir "$state/roommah-release.lock"
trap 'rmdir "$state/roommah-release.lock"' EXIT
trap 'echo "Release failed. Check maintenance status and the recovery runbook before reopening." >&2' ERR

refuse() { echo "$1" >&2; exit 1; }

[[ -z $(git status --porcelain --untracked-files=normal) ]] || refuse "Use a clean release checkout."
[[ ! -e public/hot ]] || refuse "Remove the development hot-file from this release."
[[ -n ${DB_DATABASE:-} && $DB_DATABASE != db_dev_roommah && -z ${DB_URL:-} ]] || refuse "Export the intended DB_DATABASE and leave DB_URL unset."
case ${APP_ENV:-} in
    staging|production) ;;
    testing) [[ $DB_DATABASE == *_test ]] || refuse "Use a test database." ;;
    *) refuse "Export APP_ENV as staging or production." ;;
esac

verify_target() {
    php -r '
        require "vendor/autoload.php";
        $app = require "bootstrap/app.php";
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $db = config("database.connections.pgsql");
        if (config("app.env") !== getenv("APP_ENV") || config("database.default") !== "pgsql"
            || !empty($db["url"]) || $db["database"] !== getenv("DB_DATABASE")
            || config("app.maintenance.driver") !== "file") {
            fwrite(STDERR, "Check environment, config cache, PostgreSQL and file maintenance settings.\n");
            exit(1);
        }
    '
}

maintenance() {
    if [[ ! -f storage/framework/down ]]; then
        verify_target
        php artisan down --render=errors::503 --retry=60 --no-interaction
    fi
}

build_release() {
    composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist
    verify_target
    php artisan config:clear
    php artisan route:clear
    php artisan event:clear
    verify_target
    npm ci --include=dev
    npm run build
}

finish_release() {
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
    php artisan event:cache
    php artisan horizon:terminate
    php artisan queue:restart
    php artisan up
    git rev-parse HEAD
}
