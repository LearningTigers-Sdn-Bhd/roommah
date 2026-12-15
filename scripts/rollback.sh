#!/usr/bin/env bash
set -euo pipefail
source "$(dirname "$0")/release-common.sh"

rollback_release() {
    [[ -s $previous ]] || refuse "No previous release recorded. Use the recovery runbook."
    target=$(cat "$previous")
    [[ $target =~ ^[0-9a-f]{40}$ ]] || refuse "Invalid release marker."
    git merge-base --is-ancestor "$target" HEAD || refuse "Previous release is outside this checkout history."
    if ! git diff --quiet "$target" HEAD -- database/migrations; then
        git diff --name-status "$target" HEAD -- database/migrations
        case ${1:-} in
            --schema-compatible|--restored) ;;
            *) refuse "Review the changed schema. Confirm compatibility or completed recovery as documented." ;;
        esac
    fi
    maintenance
    git switch --detach "$target"
    build_release
    finish_release
}

rollback_release "$@"
