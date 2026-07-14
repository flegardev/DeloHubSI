# Changelog

This file records notable repository changes. The project has not published a tagged release yet, so the current
production-candidate work remains under **Unreleased**.

## Unreleased

### Added

- Bilingual candidate, employer, and administrator workspaces for student and career employment workflows.
- Private candidate profiles and résumés, application tracking, employer notes and messaging, saved jobs, alerts,
  notifications, reporting, moderation, and aggregate job analytics.
- GDPR-oriented data export, processing restriction/resumption, request history, and guarded account anonymization.
- Private S3-compatible résumé quarantine, fail-closed ClamAV scanning, and policy-gated clean-file downloads.
- Redis-backed cache and queues, scheduled lifecycle tasks, a transactional RabbitMQ outbox, and Elasticsearch job
  projection with PostgreSQL fallback.
- OpenAPI 3.1 contract validation, backend and frontend automated tests, browser journeys, immutable production image
  builds, dependency audits, secret/reference scans, and container vulnerability gates.
- Single-host production-candidate topology plus deployment, monitoring, incident, backup, privacy, testing, and
  operations documentation.

### Security and privacy

- Added role, ownership, membership, and application-participant authorization boundaries with negative tests.
- Added named throttles for authentication, messaging, reports, invitations, and privacy actions.
- Added minimized audit records for moderation, account actions, invitations, expiration, and privacy workflows.
- Kept real deployment secrets external and local demo identities explicitly fictional.

### Known release boundaries

- No public deployment or production availability is claimed.
- Production hosting, domain/TLS, monitored contacts, SMTP, private service endpoints, off-site backups, approved
  retention, and legal review remain operator-controlled work.
- No repository-wide license or active CODEOWNERS identity has been selected.

For current implementation and operational detail, see the [README](README.md),
[architecture](docs/architecture.md), [operations guide](docs/operations.md), and
[testing guide](docs/testing.md).
