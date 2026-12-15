#!/usr/bin/env bash
set -euo pipefail
source "$(dirname "$0")/release-common.sh"

deploy_release() {
    [[ ! -e storage/framework/down ]] || refuse "Already in maintenance. Inspect the failed release before retrying."
    branch=$(git branch --show-current)
    [[ $branch == main || -z $branch ]] || refuse "Use the deployment clone on main."
    git rev-parse HEAD > "$previous.tmp"
    mv "$previous.tmp" "$previous"
    maintenance
    if [[ -z $branch ]]; then
        git switch main
    fi
    git pull --ff-only origin main
    [[ $(git rev-parse HEAD) == "$(git rev-parse FETCH_HEAD)" ]] || refuse "Local main differs from the remote release."
    build_release
    php artisan migrate --force --no-interaction
    php artisan permissions:sync --no-interaction
    finish_release
}

deploy_release
