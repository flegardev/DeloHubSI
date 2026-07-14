# Deployment runbook

compose.production.yaml is a single-host production candidate, not a managed-cloud prescription. It builds
immutable PHP-FPM and Nginx/Vue images, runs migrations as a one-shot service, starts separate queue and scheduler
processes, and keeps PostgreSQL/Redis off host ports. TLS must terminate at a reviewed reverse proxy or load balancer.
Elasticsearch, RabbitMQ, private S3-compatible resume storage, and ClamAV are operator-provided services that may
be self-hosted or managed; no particular paid provider is required:
production startup rejects local resume storage, missing object credentials/bucket/scanner host, non-HTTPS custom S3
or Elasticsearch endpoints, placeholder credentials, and RabbitMQ without TLS. PostgreSQL remains authoritative if
search is temporarily down; resume access fails closed if storage or scanning is unavailable.

`ALLOW_INSECURE_CI_RUNTIME` is a narrow smoke-test escape hatch for the canonical CI workflow only. Real staging and
production must leave it `false`; the entrypoint otherwise enforces HTTPS application/storage endpoints and rejects
the committed CI-only application key.

## Preconditions

- Choose an operator, staging host, domain, TLS endpoint, registry, secret store, monitoring destination, and backup
  destination.
- Install Docker Engine with Compose v2 and restrict Docker access to deployment operators.
- Copy .env.production.example to an access-restricted file outside Git. Replace every CHANGE_ME and .invalid value,
  including both image references with reviewed registry digests. Generate APP_KEY with php artisan key:generate
  --show in a trusted environment.
- Keep APP_BIND_ADDRESS on loopback when a host reverse proxy forwards to the container. Do not expose PostgreSQL or
  Redis publicly. The TLS terminator must discard client-supplied `Forwarded`/`X-Forwarded-*` values and set one
  authoritative client IP, host, port, and scheme. The bundled Nginx validates the scheme and overwrites the
  FastCGI host/port/proto boundary; Laravel trusts these headers only because PHP-FPM is internal to Compose.
- Confirm an SMTP sender, privacy notice, retention schedule, restore process, and fictional-only staging data. Use
  `MAIL_SCHEME=smtp` for standard SMTP with STARTTLS (normally port 587) or `MAIL_SCHEME=smtps` for implicit TLS
  (normally port 465); `tls` is not a valid Symfony Mailer scheme. Keep `MAIL_REQUIRE_TLS=true` so STARTTLS cannot
  silently downgrade to plaintext.
- Provision a least-privilege Elasticsearch account/index and TLS RabbitMQ vhost/user. Use publicly trusted CAs or
  mount private CA/client-certificate files read-only at fixed `/run/secrets/...` paths through an operator-owned
  Compose override. Apply the mount to every PHP role that uses the endpoint, then set
  `ELASTICSEARCH_CA_BUNDLE`, `RABBITMQ_TLS_CA_FILE`, `RABBITMQ_TLS_CERT_FILE`, and `RABBITMQ_TLS_KEY_FILE` to those
  container paths. Never bake certificate keys into an image or commit them.
- Provision a private encrypted/versioned S3-compatible bucket with least-privilege credentials and lifecycle/access
  logging. Provision a current ClamAV service on a private network; never expose its unencrypted clamd TCP protocol
  to the public Internet. Approve quarantine, infected-object, scanner-error, and object-backup retention behavior.

## First staging release

    docker compose --env-file /secure/delohub/staging.env -f compose.production.yaml config --quiet
    docker compose --env-file /secure/delohub/staging.env -f compose.production.yaml pull
    docker compose --env-file /secure/delohub/staging.env -f compose.production.yaml up -d --no-build
    docker compose --env-file /secure/delohub/staging.env -f compose.production.yaml ps
    curl --fail --show-error https://staging.example.invalid/api/v1/health

Replace the example URL with the approved domain. The migrate service must complete successfully before the backend
starts. Seeders are disabled and rejected by the production entrypoint.

## Release sequence

1. Review the migration diff and take a verified PostgreSQL backup.
2. Build images from the reviewed commit, publish them, and record their registry digests. The staging workflow
   deploys the build outputs by digest rather than by a mutable tag.
3. Run CI and image scanning.
4. Pull the exact images on staging.
5. Run Docker Compose; the one-shot migration gate prepares the shared Laravel runtime caches and applies migrations
   before application processes start. Other PHP roles do not rewrite shared caches during startup.
6. Confirm the configured CPU, memory, and PID ceilings fit measured staging load. Keep the read-only root filesystems
   and explicit writable volume/tmpfs boundaries in place.
7. Verify the Nginx and API health routes, login, one public search, queue consumption, scheduler logs, and email in
   a fictional staging account. Confirm the `security` queue is consumed and the object bucket is private.
8. Run `php artisan jobs:search-rebuild`, verify the response reports Elasticsearch, and confirm a test outbox event
   reaches the expected RabbitMQ exchange without exposing its payload in logs.
9. Run `php artisan resumes:storage-check`, `php artisan resumes:scanner-check`, and
   `php artisan resumes:scanner-check --eicar`. Upload only a fictional
   test document and verify pending/error/infected objects cannot be applied with or downloaded, while a clean object
   leaves quarantine and becomes available.
10. Observe error, latency, queue, scan/quarantine, object-storage, search, broker, and outbox metrics before promotion.

Do not run demo seeders against staging or production. Do not use docker compose down --volumes.

## Rollback

- Application rollback: point BACKEND_IMAGE and WEB_IMAGE at the previous reviewed registry digests and run Compose
  again.
- Database rollback is not automatic. Prefer additive migrations and a corrective forward migration. Restore only
  through the guarded restore runbook after incident ownership explicitly accepts the recovery point.
- Record the deployed SHA, migration batch, operator, timestamps, verification, and rollback decision.

## External blockers

The repository cannot supply the host, domain, TLS certificate, GitHub environment approval, registry permissions,
SMTP/object-store credentials, private ClamAV service, secret values, security contact, or monitoring and backup
destinations.
