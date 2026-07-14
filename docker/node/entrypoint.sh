#!/bin/sh
set -eu

cd /app

if [ ! -f package.json ]; then
    echo "DeloHub frontend files are missing from /app." >&2
    exit 1
fi

if [ -f package-lock.json ]; then
    lock_hash="$(sha256sum package-lock.json | awk '{print $1}')"
    installed_hash="$(cat node_modules/.delo-hub-lock-hash 2>/dev/null || true)"

    if [ ! -d node_modules/.bin ] || [ "$lock_hash" != "$installed_hash" ]; then
        npm ci
        printf '%s\n' "$lock_hash" > node_modules/.delo-hub-lock-hash
    fi
elif [ ! -d node_modules/.bin ]; then
    npm install
fi

exec "$@"
