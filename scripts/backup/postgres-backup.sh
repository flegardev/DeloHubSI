#!/bin/sh
set -eu

usage() {
    cat <<'EOF'
Usage: postgres-backup.sh --output PATH [--overwrite]

Required environment: PGHOST, PGPORT, PGDATABASE, PGUSER, PGPASSWORD.
The default behavior refuses to replace an existing dump or checksum.
--overwrite is the explicit confirmation required to replace those two files.
EOF
}

output=""
overwrite=0

while [ "$#" -gt 0 ]; do
    case "$1" in
        --output)
            [ "$#" -ge 2 ] || { echo "--output requires a path." >&2; exit 2; }
            output=$2
            shift 2
            ;;
        --overwrite)
            overwrite=1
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

[ -n "$output" ] || { echo "--output is required." >&2; exit 2; }
: "${PGHOST:?PGHOST is required}"
: "${PGPORT:?PGPORT is required}"
: "${PGDATABASE:?PGDATABASE is required}"
: "${PGUSER:?PGUSER is required}"
: "${PGPASSWORD:?PGPASSWORD is required}"

command -v pg_dump >/dev/null 2>&1 || { echo "pg_dump is required." >&2; exit 1; }
command -v pg_restore >/dev/null 2>&1 || { echo "pg_restore is required." >&2; exit 1; }
command -v sha256sum >/dev/null 2>&1 || { echo "sha256sum is required." >&2; exit 1; }

case "$output" in
    *.dump) ;;
    *) echo "Backup output must use the .dump suffix." >&2; exit 2 ;;
esac

checksum="${output}.sha256"
if [ "$overwrite" -ne 1 ] && { [ -e "$output" ] || [ -e "$checksum" ]; }; then
    echo "Refusing to overwrite an existing dump or checksum. Pass --overwrite only after verifying the target." >&2
    exit 1
fi

directory=$(dirname "$output")
mkdir -p "$directory"
umask 077

partial="${output}.partial.$$"
checksum_partial="${checksum}.partial.$$"
cleanup() {
    rm -f -- "$partial" "$checksum_partial"
}
trap cleanup EXIT HUP INT TERM

pg_dump \
    --format=custom \
    --compress=9 \
    --no-owner \
    --no-privileges \
    --file="$partial"

pg_restore --list "$partial" >/dev/null

hash_record=$(sha256sum "$partial")
hash=${hash_record%% *}
printf '%s  %s\n' "$hash" "$(basename "$output")" >"$checksum_partial"

if [ "$overwrite" -eq 1 ]; then
    mv -f -- "$partial" "$output"
else
    ln "$partial" "$output" || {
        echo "Backup target appeared while the dump was running; nothing was replaced." >&2
        exit 1
    }
    rm -f -- "$partial"
fi

if [ "$overwrite" -eq 1 ]; then
    mv -f -- "$checksum_partial" "$checksum"
else
    if ! ln "$checksum_partial" "$checksum"; then
        rm -f -- "$output"
        echo "Checksum target appeared while the dump was running; the newly created dump was removed." >&2
        exit 1
    fi
    rm -f -- "$checksum_partial"
fi

trap - EXIT HUP INT TERM
echo "PostgreSQL backup created: $output"
echo "Checksum created: $checksum"
