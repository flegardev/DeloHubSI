#!/bin/sh
set -eu

usage() {
    cat <<'EOF'
Usage: postgres-restore.sh --input PATH --confirm-target DATABASE

Required environment: PGHOST, PGPORT, PGDATABASE, PGUSER, PGPASSWORD.
PGDATABASE is the restore target and must exactly match --confirm-target.
The target must already exist and contain no user tables. This script never
drops a database, drops schema objects, or uses pg_restore --clean.
EOF
}

input=""
confirmation=""

while [ "$#" -gt 0 ]; do
    case "$1" in
        --input)
            [ "$#" -ge 2 ] || { echo "--input requires a path." >&2; exit 2; }
            input=$2
            shift 2
            ;;
        --confirm-target)
            [ "$#" -ge 2 ] || { echo "--confirm-target requires the exact database name." >&2; exit 2; }
            confirmation=$2
            shift 2
            ;;
        --help|-h)
            usage
            exit 0
            ;;
        *)
            echo "Unknown argument: $1" >&2
            usage >&2
            exit 2
            ;;
    esac
done

[ -n "$input" ] || { echo "--input is required." >&2; exit 2; }
[ -f "$input" ] || { echo "Backup does not exist: $input" >&2; exit 1; }
: "${PGHOST:?PGHOST is required}"
: "${PGPORT:?PGPORT is required}"
: "${PGDATABASE:?PGDATABASE is required}"
: "${PGUSER:?PGUSER is required}"
: "${PGPASSWORD:?PGPASSWORD is required}"

[ "$confirmation" = "$PGDATABASE" ] || {
    echo "Refusing restore: --confirm-target must exactly equal PGDATABASE." >&2
    exit 1
}

case "$PGDATABASE" in
    postgres|template0|template1|"")
        echo "Refusing to restore into a PostgreSQL maintenance or template database." >&2
        exit 1
        ;;
esac

command -v psql >/dev/null 2>&1 || { echo "psql is required." >&2; exit 1; }
command -v pg_restore >/dev/null 2>&1 || { echo "pg_restore is required." >&2; exit 1; }

checksum="${input}.sha256"
if [ -f "$checksum" ]; then
    command -v sha256sum >/dev/null 2>&1 || { echo "sha256sum is required to verify the sidecar." >&2; exit 1; }
    checksum_record=$(cat "$checksum")
    expected_hash=${checksum_record%% *}
    expected_record="$expected_hash  $(basename "$input")"
    case "$expected_hash" in
        ""|*[!0-9A-Fa-f]*)
            echo "Refusing restore: checksum sidecar does not contain a SHA-256 digest." >&2
            exit 1
            ;;
    esac
    [ "${#expected_hash}" -eq 64 ] && [ "$checksum_record" = "$expected_record" ] || {
        echo "Refusing restore: checksum sidecar must contain exactly the expected dump basename." >&2
        exit 1
    }
    actual_record=$(sha256sum "$input")
    actual_hash=${actual_record%% *}
    [ "$actual_hash" = "$expected_hash" ] || {
        echo "Refusing restore: SHA-256 checksum verification failed for $input" >&2
        exit 1
    }
    echo "$(basename "$input"): OK"
else
    echo "Refusing unverified restore: expected checksum sidecar $checksum" >&2
    exit 1
fi

pg_restore --list "$input" >/dev/null

user_tables=$(psql --no-psqlrc --tuples-only --no-align --set ON_ERROR_STOP=1 \
    --command="SELECT count(*) FROM pg_catalog.pg_tables WHERE schemaname NOT IN ('pg_catalog', 'information_schema');")
[ "$user_tables" = "0" ] || {
    echo "Refusing to restore into non-empty database $PGDATABASE ($user_tables user tables found)." >&2
    exit 1
}

pg_restore \
    --exit-on-error \
    --single-transaction \
    --no-owner \
    --no-privileges \
    --dbname="$PGDATABASE" \
    "$input"

echo "Restore completed into explicitly confirmed empty database: $PGDATABASE"
