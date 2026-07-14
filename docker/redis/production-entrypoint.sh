#!/bin/sh
set -eu

case "${REDIS_PASSWORD:-}" in
    ""|*CHANGE_ME*)
        echo "REDIS_PASSWORD is missing or still a placeholder." >&2
        exit 1
        ;;
esac

case "${REDIS_PASSWORD}" in
    *[!A-Za-z0-9_+=/-]*)
        echo "REDIS_PASSWORD must use a base64/base64url-safe character set." >&2
        exit 1
        ;;
esac

umask 077
install -d -m 0700 /run/redis

cp /usr/local/etc/redis/redis-base.conf /run/redis/redis.conf
printf 'requirepass "%s"\n' "${REDIS_PASSWORD}" >> /run/redis/redis.conf
unset REDIS_PASSWORD

exec /usr/local/bin/docker-entrypoint.sh redis-server /run/redis/redis.conf
