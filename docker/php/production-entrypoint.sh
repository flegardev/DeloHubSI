#!/bin/sh
set -eu

cd /var/www/backend
umask 027

case "${APP_ENV:-}" in
    production|staging) ;;
    *)
        echo "The production image requires APP_ENV=production or APP_ENV=staging." >&2
        exit 1
        ;;
esac

ci_runtime_relaxation=0
case "$(printf '%s' "${ALLOW_INSECURE_CI_RUNTIME:-false}" | tr '[:upper:]' '[:lower:]')" in
    1|true|yes|on)
        if [ "${APP_ENV}" != "staging" ]; then
            echo "ALLOW_INSECURE_CI_RUNTIME is accepted only with APP_ENV=staging." >&2
            exit 1
        fi
        ci_runtime_relaxation=1
        ;;
    0|false|no|off) ;;
    *)
        echo "ALLOW_INSECURE_CI_RUNTIME must be a boolean value." >&2
        exit 1
        ;;
esac

case "$(printf '%s' "${APP_DEBUG:-false}" | tr '[:upper:]' '[:lower:]')" in
    1|true|yes|on)
        echo "APP_DEBUG must be disabled in the production image." >&2
        exit 1
        ;;
esac

case "${APP_KEY:-}" in
    ""|*CHANGE_ME*|base64:ZGVsb2h1Yi1sb2NhbC1vbmx5LWRldi1rZXktMjAyNiE=)
        echo "APP_KEY is missing, still a placeholder, or reuses the known local key." >&2
        exit 1
        ;;
    base64:Y2ktb25seS1kZWxvLWh1Yi1rZXktMzItYnl0ZXMhISE=)
        if [ "${ci_runtime_relaxation}" != "1" ]; then
            echo "The committed CI-only APP_KEY is forbidden outside the explicit CI runtime." >&2
            exit 1
        fi
        ;;
esac

case "${DB_PASSWORD:-}" in
    ""|*CHANGE_ME*)
        echo "DB_PASSWORD is missing or still a placeholder." >&2
        exit 1
        ;;
esac

case "${REDIS_PASSWORD:-}" in
    ""|*CHANGE_ME*)
        echo "REDIS_PASSWORD is missing or still a placeholder." >&2
        exit 1
        ;;
esac

case "${RESUME_DISK:-}" in
    s3) ;;
    *)
        echo "The production image requires RESUME_DISK=s3 for private resume storage." >&2
        exit 1
        ;;
esac

case "${AWS_ACCESS_KEY_ID:-}" in
    ""|*CHANGE_ME*|replace-with-*)
        echo "Private object-storage credentials are missing or still placeholders." >&2
        exit 1
        ;;
esac

case "${AWS_SECRET_ACCESS_KEY:-}" in
    ""|*CHANGE_ME*|replace-with-*)
        echo "Private object-storage credentials are missing or still placeholders." >&2
        exit 1
        ;;
esac

case "${AWS_DEFAULT_REGION:-}" in
    ""|*CHANGE_ME*)
        echo "AWS_DEFAULT_REGION is missing or still a placeholder." >&2
        exit 1
        ;;
esac

case "${AWS_BUCKET:-}" in
    ""|*CHANGE_ME*)
        echo "AWS_BUCKET is missing or still a placeholder." >&2
        exit 1
        ;;
esac

case "${CLAMAV_HOST:-}" in
    ""|*CHANGE_ME*|*\.invalid)
        echo "CLAMAV_HOST is missing or still a placeholder." >&2
        exit 1
        ;;
esac

case "${CLAMAV_PORT:-}" in
    ""|*[!0-9]*)
        echo "CLAMAV_PORT must be a numeric TCP port." >&2
        exit 1
        ;;
esac

if [ "${CLAMAV_PORT}" -lt 1 ] || [ "${CLAMAV_PORT}" -gt 65535 ]; then
    echo "CLAMAV_PORT must be between 1 and 65535." >&2
    exit 1
fi

case "${APP_URL:-} ${FRONTEND_URL:-}" in
    *CHANGE_ME*|*.invalid*)
        echo "APP_URL and FRONTEND_URL must be real deployment URLs." >&2
        exit 1
        ;;
esac

case "${MAIL_MAILER:-}" in
    smtp) ;;
    *)
        echo "Production and staging mail delivery must use the standard smtp mailer." >&2
        exit 1
        ;;
esac

case "${MAIL_SCHEME:-}" in
    smtp|smtps) ;;
    *)
        echo "MAIL_SCHEME must be smtp (including STARTTLS) or smtps (implicit TLS)." >&2
        exit 1
        ;;
esac

case "$(printf '%s' "${MAIL_REQUIRE_TLS:-false}" | tr '[:upper:]' '[:lower:]')" in
    1|true|yes|on) ;;
    *)
        echo "MAIL_REQUIRE_TLS must be enabled in production and staging." >&2
        exit 1
        ;;
esac

if [ "${ci_runtime_relaxation}" != "1" ]; then
    case "${APP_URL:-} ${FRONTEND_URL:-}" in
        https://*' 'https://*) ;;
        *)
            echo "APP_URL and FRONTEND_URL must use HTTPS in production and real staging." >&2
            exit 1
            ;;
    esac

    case "${MAIL_MAILER:-} ${MAIL_HOST:-} ${MAIL_FROM_ADDRESS:-} ${MAIL_USERNAME:-} ${MAIL_PASSWORD:-}" in
        *CHANGE_ME*|*\.invalid*|log\ *)
            echo "Production or real staging mail settings are missing, local-only, or still placeholders." >&2
            exit 1
            ;;
    esac

    case "${AWS_ENDPOINT:-}" in
        "") ;;
        https://*\.invalid*)
            echo "AWS_ENDPOINT is still a placeholder." >&2
            exit 1
            ;;
        https://*) ;;
        *)
            echo "A custom AWS_ENDPOINT must use HTTPS in production and real staging." >&2
            exit 1
            ;;
    esac
fi

case "${ELASTICSEARCH_URL:-}" in
    https://*\.invalid*|https://)
        echo "ELASTICSEARCH_URL is still a placeholder or incomplete." >&2
        exit 1
        ;;
    https://*) ;;
    *)
        echo "ELASTICSEARCH_URL must use HTTPS in the production image." >&2
        exit 1
        ;;
esac

case "${ELASTICSEARCH_USERNAME:-}" in
    ""|*CHANGE_ME*)
        echo "Elasticsearch credentials are missing or still placeholders." >&2
        exit 1
        ;;
esac

case "${ELASTICSEARCH_PASSWORD:-}" in
    ""|*CHANGE_ME*)
        echo "Elasticsearch credentials are missing or still placeholders." >&2
        exit 1
        ;;
esac

case "${RABBITMQ_HOST:-}" in
    ""|*\.invalid*)
        echo "RabbitMQ connection settings are missing or still placeholders." >&2
        exit 1
        ;;
esac

case "${RABBITMQ_USER:-}" in
    ""|*CHANGE_ME*)
        echo "RabbitMQ connection settings are missing or still placeholders." >&2
        exit 1
        ;;
esac

case "${RABBITMQ_PASSWORD:-}" in
    ""|*CHANGE_ME*)
        echo "RabbitMQ connection settings are missing or still placeholders." >&2
        exit 1
        ;;
esac

case "$(printf '%s' "${RABBITMQ_TLS:-false}" | tr '[:upper:]' '[:lower:]')" in
    1|true|yes|on) ;;
    *)
        echo "RabbitMQ TLS must be enabled in the production image." >&2
        exit 1
        ;;
esac

if [ ! -f vendor/autoload.php ]; then
    echo "Immutable production dependencies are missing from the image." >&2
    exit 1
fi

if [ "${RUN_SEEDERS:-0}" != "0" ]; then
    echo "Production containers never run seeders from their entrypoint." >&2
    exit 1
fi

case "$(printf '%s' "${PREPARE_RUNTIME_CACHES:-0}" | tr '[:upper:]' '[:lower:]')" in
    1|true|yes|on)
        php artisan config:cache --no-interaction
        php artisan view:cache --no-interaction
        ;;
    0|false|no|off) ;;
    *)
        echo "PREPARE_RUNTIME_CACHES must be a boolean value." >&2
        exit 1
        ;;
esac

exec docker-php-entrypoint "$@"
