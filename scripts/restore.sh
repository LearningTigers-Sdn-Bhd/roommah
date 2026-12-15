#!/usr/bin/env bash
set -euo pipefail
umask 077

: "${PGUSER:?Set PGUSER}" "${PGDATABASE:?Set a new local database ending in _test}"
: "${1:?Pass a completed data backup directory}" "${2:?Pass a new directory for restored storage}"
[[ ${PGHOST:-} == 127.0.0.1 && $PGDATABASE =~ ^[A-Za-z0-9_]+_test$ ]] || {
    echo "Restore only to 127.0.0.1 and a dedicated _test database." >&2
    exit 2
}
unset PGHOSTADDR PGSERVICE PGSERVICEFILE
[[ ! -e "$2" && ! -L "$2" ]] || { echo "Choose a new storage directory." >&2; exit 2; }
backup=$(cd "$1" && pwd -P)
(cd "$backup" && shasum -a 256 -c SHA256SUMS)
# Creating the database ourselves guarantees that an existing target is never overwritten.
createdb --no-password --template=template0 "$PGDATABASE"
mkdir "$2"
tar -xzf "$backup/storage.tar.gz" -C "$2"
pg_restore --no-password --exit-on-error --single-transaction --no-owner --no-privileges --dbname="$PGDATABASE" "$backup/database.dump"
echo "Restore complete. Verify counts and decryption before using the copy."
