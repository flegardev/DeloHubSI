#!/bin/sh
set -eu

usage() {
    cat <<'EOF'
Usage: postgres-restore-test.sh --input PATH --confirm-ephemeral-test [--keep-database]

Creates a uniquely named ephemeral database, invokes the guarded restore, runs
basic integrity checks, and drops only that generated database. The explicit
--confirm-ephemeral-test flag is mandatory. --keep-database preserves it for
manual inspection and prints its name.
EOF
}

input=""
confirmed=0
keep=0

while [ "$#" -gt 0 ]; do
    case "$1" in
        --input)
            [ "$#" -ge 2 ] || { echo "--input requires a path." >&2; exit 2; }
            input=$2
            shift 2
            ;;
        --confirm-ephemeral-test)
            confirmed=1
            shift
            ;;
        --keep-database)
            keep=1
            shift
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
[ "$confirmed" -eq 1 ] || {
    echo "Refusing to create/drop an ephemeral database without --confirm-ephemeral-test." >&2
    exit 1
}

: "${PGHOST:?PGHOST is required}"
: "${PGPORT:?PGPORT is required}"
: "${PGDATABASE:?PGDATABASE must name the maintenance connection database}"
: "${PGUSER:?PGUSER is required}"
: "${PGPASSWORD:?PGPASSWORD is required}"

command -v createdb >/dev/null 2>&1 || { echo "createdb is required." >&2; exit 1; }
command -v dropdb >/dev/null 2>&1 || { echo "dropdb is required." >&2; exit 1; }
command -v psql >/dev/null 2>&1 || { echo "psql is required." >&2; exit 1; }

script_dir=$(CDPATH= cd -- "$(dirname "$0")" && pwd)
target="delohub_restore_test_$(date -u +%Y%m%d%H%M%S)_$$"
created=0

cleanup() {
    if [ "$created" -eq 1 ] && [ "$keep" -ne 1 ]; then
        case "$target" in
            delohub_restore_test_*) PGDATABASE="$PGDATABASE" dropdb --if-exists "$target" ;;
            *) echo "Safety guard refused to drop unexpected database name: $target" >&2 ;;
        esac
    fi
}
trap cleanup EXIT HUP INT TERM

createdb "$target"
created=1

PGDATABASE="$target" "$script_dir/postgres-restore.sh" \
    --input "$input" \
    --confirm-target "$target"

migrations=$(PGDATABASE="$target" psql --no-psqlrc --tuples-only --no-align --set ON_ERROR_STOP=1 \
    --command="SELECT count(*) FROM migrations;")
[ "$migrations" -gt 0 ] || {
    echo "Restore test failed: migrations table contains no rows." >&2
    exit 1
}

PGDATABASE="$target" psql --no-psqlrc --set ON_ERROR_STOP=1 \
    --command="SELECT count(*) AS users_count FROM users;" >/dev/null

if [ "$keep" -eq 1 ]; then
    echo "Restore test passed; preserved ephemeral database: $target"
else
    echo "Restore test passed; generated database will now be removed: $target"
fi
