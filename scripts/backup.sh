#!/usr/bin/env bash
set -euo pipefail
umask 077

: "${PGHOST:?Set PGHOST}" "${PGDATABASE:?Set PGDATABASE}" "${PGUSER:?Set PGUSER}"
: "${APP_KEY:?Load APP_KEY from the vault}" "${GUEST_INDEX_KEY:?Load GUEST_INDEX_KEY from the vault}"
: "${1:?Pass the storage/app directory}" "${2:?Pass the data backup root}" "${3:?Pass the separate key backup root}"
[[ $PGDATABASE =~ ^[A-Za-z0-9_]+$ && $PGDATABASE != db_dev_roommah ]] || exit 2
storage=$(cd "$1" && pwd -P)
data=$(cd "$2" && pwd -P)
keys=$(cd "$3" && pwd -P)
for left in "$storage" "$data" "$keys"; do
    for right in "$storage" "$data" "$keys"; do
        if [[ "$left" != "$right" && "$left/" == "$right/"* ]]; then
            echo "Use independent storage, backup and key roots." >&2
            exit 2
        fi
    done
done
[[ "$storage" != "$data" && "$keys" != "$data" && "$keys" != "$storage" && -d "$storage/private" ]] || exit 2
stamp="$(date -u +%Y%m%dT%H%M%SZ)-$PGDATABASE"
mkdir "$keys/$stamp" "$data/$stamp"
printf 'APP_KEY=%s\nAPP_PREVIOUS_KEYS=%s\nGUEST_INDEX_KEY=%s\n' "$APP_KEY" "${APP_PREVIOUS_KEYS:-}" "$GUEST_INDEX_KEY" > "$keys/$stamp/keys.env"
unset APP_KEY APP_PREVIOUS_KEYS GUEST_INDEX_KEY
cd "$data/$stamp"
pg_dump --no-password --format=custom --file=database.dump
tar -czf storage.tar.gz -C "$storage" .
shasum -a 256 database.dump storage.tar.gz > SHA256SUMS
printf '%s\n' "$stamp"
