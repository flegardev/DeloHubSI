# DeloHub SI

DeloHub SI is a portfolio-grade Slovenian employment platform designed around two distinct experiences in one
system: temporary student work and regular career employment. Candidates, employers, and administrators share
one identity and company model while job-specific rules remain separated.

Created and maintained by [Tini Flegar](https://github.com/flegardev). DeloHub SI keeps its own product identity;
personal portfolio branding is intentionally limited to this documentation credit.

Full-Stack Developer · IT & Finance · [flegardev@gmail.com](mailto:flegardev@gmail.com)

> **Project status:** Milestones 1–3 and the repository-side production-quality portfolio slice are complete and
> locally verified. The product includes typed job discovery, employer listing/applicant/team workflows, private
> candidate profiles and clean-scanned resumes, applications and messaging, alerts/notifications, analytics,
> reporting, privacy controls, and role-specific candidate/employer/admin interfaces in Slovenian and English. The
> professional runtime includes Redis workers/scheduling, a transactional RabbitMQ outbox, an Elasticsearch search
> projection with PostgreSQL fallback, private S3-compatible storage, and fail-closed ClamAV scanning. A reviewed
> OpenAPI 3.1 contract covers all 91 API operations and is checked against Laravel routes/auth middleware; PHPUnit,
> Vitest, Playwright, static analysis, supply-chain checks, and production-container smoke gates cover the repository.
> A hosted staging/production environment still requires operator-owned infrastructure, secrets, domain/TLS, and
> monitoring; this repository does not claim a public deployment.

The platform is a technical demonstration. It does **not** issue official student-work referrals, act as a
licensed employment intermediary, or replace legal, tax, or employment advice.

## Service independence

> DeloHub SI contains no AI functionality and requires no AI API keys or model credits. Core development and testing use open-source, locally runnable services.

> The software does not require paid third-party APIs. Operating a public production deployment may still involve infrastructure expenses such as hosting, a domain name, email delivery, storage, backups, and monitoring, depending on the operator’s chosen providers.

## Product areas

| Area            | Purpose                                                                  | Delivery                                                                                              |
| --------------- | ------------------------------------------------------------------------ | ----------------------------------------------------------------------------------------------------- |
| `/student-jobs` | Temporary work discovery with hourly-rate and eligibility fields         | Listing, detail, filters, and authenticated applications implemented                                  |
| `/career-jobs`  | Regular employment discovery with salary, contract, and seniority fields | Listing, detail, filters, and authenticated applications implemented                                  |
| `/candidate`    | Private profile, resume, application, and discovery management           | Profiles/resumes, tracking, saved jobs, alerts, notifications, and read state implemented             |
| `/employers`    | Company, vacancy, applicant, and team management                         | Verification, moderated authoring, applicant pipeline, private resumes/notes, and manager invitations |
| `/admin`        | Moderation, reports, privacy oversight, users, taxonomy, and operations  | Admin overview/review UI plus authenticated operational APIs and audit feed implemented               |

## Portfolio preview

The walkthrough uses only deterministic fictional local seed data. [Watch the recorded portfolio demo](docs/demo/delohub-si-demo.webm).

[![DeloHub SI desktop home page](docs/screenshots/home-desktop.png)](docs/screenshots/home-desktop.png)

Representative captures: [career discovery](docs/screenshots/career-jobs.png),
[career job detail](docs/screenshots/job-detail.png),
[candidate dashboard](docs/screenshots/candidate-dashboard.png),
[employer analytics](docs/screenshots/employer-analytics.png),
[admin operations](docs/screenshots/admin-operations.png), and
[mobile home](docs/screenshots/home-mobile.png).

Refresh the release evidence against the local Compose port with the locked Playwright runtime. The capture stays
portable through `PLAYWRIGHT_BASE_URL`; it stages and validates every artifact before replacing the published media:

```powershell
cd frontend
$env:PLAYWRIGHT_BASE_URL = 'http://127.0.0.1:8080'
npm run portfolio:capture
```

## Technology

The current slice is deliberately small enough to run and test as a coherent end-to-end product increment.

| Layer    | Implemented                                                                                                                                                                                                                                                 | Planned extensions                                           |
| -------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------ |
| Backend  | PHP 8.5, Laravel 13, Sanctum, OpenAPI 3.1, private S3-compatible files, ClamAV scanning, Redis queues, privacy controls, messaging/reports/operations, application-status notifications, transactional outbox, RabbitMQ publisher, Elasticsearch projection | Accepted-member lifecycle and privileged re-authentication   |
| Frontend | Vue 3, TypeScript, Vite, Vue Router, Pinia, Tailwind CSS, Slovenian/English UI, legal/verification flows, and candidate/employer/admin operational workspaces                                                                                               | Accessibility and broader cross-browser review               |
| Data     | PostgreSQL source of truth and analytics, Redis cache/session/queue, rebuildable Elasticsearch job index, durable RabbitMQ outbox                                                                                                                           | Approved retention automation and aggregate analytics        |
| Runtime  | Local Compose plus immutable PHP/Nginx production targets, migration/worker/scheduler topology, and guarded PostgreSQL backup/restore tooling                                                                                                               | Real staging host, monitoring provider, off-site backups     |
| Quality  | PHPUnit, Pint, Larastan/PHPStan, Vitest, Playwright E2E, ESLint, Prettier, type checks, OpenAPI parity, secret/reference scans, Trivy, and CI                                                                                                               | Expanded accessibility, performance, and security regression |

Compose provisions the complete local portfolio infrastructure so its boundaries can be tested. PostgreSQL remains
authoritative; Elasticsearch is a rebuildable public-job projection and text search falls back to PostgreSQL when
that projection is unavailable. A transactional PostgreSQL outbox is published to RabbitMQ with confirms and
bounded retry backoff. Redis caches versioned category/location/skill responses for six hours and backs the local
Laravel queue. Local Compose stores resume bytes in private S3-compatible MinIO and streams quarantined uploads to
ClamAV before releasing them; only clean resumes can be used in applications or exposed through authorized,
five-minute signed download capabilities. Production requires a private S3-compatible store and reachable ClamAV
service. Company and job moderation decisions are transactional PostgreSQL records with an admin-only audit feed.
Application status changes enqueue encrypted mail/database notifications after the locked transition commits;
the candidate, employer, and admin workspaces expose the implemented operational workflows.
The implemented job-alert dispatcher checks due alerts every
minute and sends match summaries through email plus the candidate's database notification feed. The scheduler also
closes published or paused listings after their final active date. Company-owner invitations use a hashed database
token, an encrypted Redis queue payload, a URL fragment, verified-email acceptance, and append-only audit events.

## Repository layout

```text
delo-hub-si/
├── backend/             Laravel REST API
├── frontend/            Vue 3 + TypeScript client
├── docker/              Container configuration
├── docs/                Architecture, API, and security decisions
├── .github/workflows/   Continuous integration
└── compose.yaml         Local multi-container stack
```

## Local setup

### Requirements

- Docker Desktop or Docker Engine with Compose v2
- Git
- At least 6 GB of memory available to Docker for the complete local stack

Native PHP, Composer, Node.js, and PostgreSQL installs are optional when using Docker.

### Start with Docker

From the repository root:

```bash
docker compose up --build -d
docker compose ps
```

The backend entrypoint installs locked Composer dependencies, runs pending migrations, and idempotently seeds
roles, taxonomies, and the fictional employer/job/candidate-profile/admin demo when `APP_ENV=local`. The seeded
companies and jobs already have demo verification/moderation decisions. The candidate also has one saved job, one
active daily alert that is not due until the future, a trusted synthetic clean resume, and one reviewing application
with status history and two participant messages. The seed creates an open abuse report and three days of job
metrics; it does not dispatch mail or fabricate an in-app notification.
Non-local environments never receive the demo dataset from `DatabaseSeeder`. Verify the public application and API
health through Nginx:

```bash
curl http://localhost:8080/api/v1/health
```

PowerShell users can run `Invoke-RestMethod http://localhost:8080/api/v1/health` instead. Container startup can
take a few minutes on the first build while dependencies and images are downloaded.

| Service                   | Default local address                             | Purpose                                      |
| ------------------------- | ------------------------------------------------- | -------------------------------------------- |
| Application through Nginx | `http://localhost:8080`                           | Recommended browser/API entry point          |
| Vite dev server           | `http://localhost:5173`                           | Direct frontend development                  |
| PostgreSQL                | `localhost:5432`                                  | Relational source of truth                   |
| Redis                     | `localhost:6379`                                  | Taxonomy cache, sessions, and alert queue    |
| RabbitMQ                  | `localhost:5672`                                  | Confirmed transactional-outbox publication   |
| RabbitMQ management       | `http://localhost:15672`                          | Local broker inspection                      |
| Elasticsearch             | `http://localhost:9200`                           | Rebuildable public-job search projection     |
| Mailpit                   | `http://localhost:8025`                           | Captured development email                   |
| MinIO API / console       | `http://localhost:9000` / `http://localhost:9001` | Local S3-compatible storage                  |
| ClamAV                    | Internal only                                     | Streamed malware scanning for resume uploads |

Every published port is bound to `127.0.0.1` by default. The local management interfaces are development tools,
not production deployment surfaces.

To stop the stack without deleting database data:

```bash
docker compose down
```

Do not add `--volumes` unless deleting local PostgreSQL data is intentional.

### Run without Docker

Use this path only when local PHP, Composer, Node.js, and PostgreSQL versions match the project requirements.

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Before migrating, update the copied backend `.env` for native services: use `127.0.0.1` instead of Compose service
names such as `postgres`, set the local database credentials, and either configure local Redis/Mail/S3 services or
use development fallbacks such as `CACHE_STORE=database`, `SESSION_DRIVER=file`, `QUEUE_CONNECTION=sync`,
`MAIL_MAILER=log`, and `FILESYSTEM_DISK=local`.

In another terminal:

```bash
cd frontend
npm ci
npm run dev
```

## Environment variables

The Compose file supplies documented local-only defaults, so a root `.env` is optional. Copy the sanitized root
`.env.example` to an untracked `.env` when host ports need overrides. `backend/.env.example` is the separate
sanitized template for native backend setup. Never commit a real `.env` file or credentials.

| Compose override                                                           | Default                          | Notes                                                                                                      |
| -------------------------------------------------------------------------- | -------------------------------- | ---------------------------------------------------------------------------------------------------------- |
| `NGINX_PORT`, `FRONTEND_PORT`                                              | `8080`, `5173`                   | Browser entry point and direct Vite port                                                                   |
| `POSTGRES_DB`, `POSTGRES_USER`, `POSTGRES_PASSWORD`, `POSTGRES_PORT`       | Local `delo_hub` values, `5432`  | Change credentials for any shared environment                                                              |
| `REDIS_PASSWORD`, `REDIS_PORT`                                             | Local development value, `6379`  | Redis requires authentication                                                                              |
| `RABBITMQ_DEFAULT_USER`, `RABBITMQ_DEFAULT_PASS`, `RABBITMQ_DEFAULT_VHOST` | Local development values         | Broker credentials and virtual host                                                                        |
| `RABBITMQ_PORT`, `RABBITMQ_MANAGEMENT_PORT`                                | `5672`, `15672`                  | AMQP and management UI                                                                                     |
| `ELASTICSEARCH_PORT`, `ELASTICSEARCH_MEMORY_LIMIT`                         | `9200`, `1g`                     | Local single-node service; security is disabled locally                                                    |
| `MAILPIT_SMTP_PORT`, `MAILPIT_HTTP_PORT`, `MAILPIT_MAX_MESSAGES`           | `1025`, `8025`, `5000`           | Local captured email only                                                                                  |
| `MINIO_ROOT_USER`, `MINIO_ROOT_PASSWORD`, `MINIO_BUCKET`                   | Local development values         | S3-compatible local storage                                                                                |
| `MINIO_API_PORT`, `MINIO_CONSOLE_PORT`, `AWS_DEFAULT_REGION`               | `9000`, `9001`, `eu-central-1`   | Storage endpoints and SDK region                                                                           |
| `RESUME_DISK`, `RESUME_MAX_KILOBYTES`, `RESUME_DOWNLOAD_TTL_MINUTES`       | `s3`, `5120`, `5`                | Private resume store, upload limit, and signed-capability lifetime in local Compose                        |
| `CLAMAV_CONNECT_TIMEOUT`, `CLAMAV_READ_TIMEOUT`                            | `3`, `30`                        | Fail-closed streamed scanner timeouts                                                                      |
| `RESUME_SCAN_RETRY_BATCH_SIZE`, `RESUME_SCAN_MAXIMUM_ATTEMPTS`             | `100`, `6`                       | Ten-minute bounded scan redrive                                                                            |
| `APP_KEY`, `APP_DEBUG`, `LOG_LEVEL`                                        | Known local key, `true`, `debug` | Replace the key and disable debug outside local development                                                |
| `COMPANY_INVITATION_TTL_HOURS`                                             | `168`                            | Lifetime of a manager invitation; the worker encrypts its queued token payload                             |
| `RUN_MIGRATIONS`, `RUN_SEEDERS`                                            | `1`, `1`                         | Set `0` only when migration/seeding setup is managed separately; local seeding includes the fictional demo |
| `VITE_API_BASE_URL`                                                        | `/api/v1`                        | Browser-visible API root                                                                                   |
| `CHOKIDAR_USEPOLLING`                                                      | `true`                           | Reliable bind-mount watching; may use more CPU                                                             |

Any value prefixed with `VITE_` is compiled into browser code and is public. API credentials and private keys
must remain server-side.

Local Compose sets `RESUME_DISK=s3` and provisions a private MinIO bucket; native backend setup defaults to `local`.
Other controls include `RESUME_MAX_KILOBYTES` (`5120`), `RESUME_DOWNLOAD_TTL_MINUTES` (`5`), ClamAV host/timeouts,
and bounded scan retry settings. The application rejects the `public` disk or a disk configured with public
visibility. Production Compose requires S3 credentials/bucket plus a private reachable ClamAV host; the operator
must still validate object encryption, IAM, retention, and scanner monitoring.

## Development commands

Use the container service names from `compose.yaml` if they differ from the examples below.

```bash
# Backend
docker compose exec backend php artisan migrate --seed --force
docker compose exec backend php artisan db:seed --class='Database\Seeders\DemoJobBoardSeeder' --force
docker compose exec backend php artisan jobs:expire
docker compose exec backend php artisan resumes:storage-check
docker compose exec backend php artisan resumes:scanner-check
docker compose exec backend php artisan resumes:scanner-check --eicar
docker compose exec backend composer validate --strict
docker compose exec backend php artisan test
docker compose exec backend ./vendor/bin/pint --test
docker compose exec backend composer analyse

# Frontend
docker compose exec frontend npm run lint
docker compose exec frontend npm run format:check
docker compose exec frontend npm run typecheck
docker compose exec frontend npm run test
docker compose exec frontend npm run build

# Inspect services and logs
docker compose ps
docker compose logs --tail=100 backend backend-worker backend-scheduler frontend

# Contracts and production model
docker compose exec -T backend php artisan route:list --path=api --json | \
  python scripts/validate_openapi.py --spec docs/openapi.json --routes-json -
python scripts/scan_secrets.py
python scripts/verify_immutable_refs.py
docker compose --env-file .env.production.example -f compose.production.yaml config --quiet
```

Compose runs `backend-worker` as
`php artisan queue:work redis --queue=security,notifications,search,default --sleep=1 --tries=3 --backoff=10,60,300 --timeout=60 --max-time=3600`
and `backend-scheduler` as `php artisan schedule:work --no-interaction`. Both wait for the healthy backend and set
all entrypoint preparation, Composer, migration, and seeding flags to `0`, so only the main backend service owns
startup preparation.

`migrate --seed` applies pending migrations and runs idempotent roles/taxonomies. In the local environment it also
runs `DemoJobBoardSeeder`; the second command is useful when only the fictional demo data needs to be refreshed.
That seeder refuses to run outside `APP_ENV=local`.

Backend tests use a dedicated bootstrap that force-overrides Docker environment variables to `APP_ENV=testing`,
SQLite `:memory:`, array cache/session, and synchronous queues. The base test case fails closed before database
refreshes unless that exact isolated database is active; do not remove this guard or point tests at a shared
PostgreSQL database.

When developing natively, run the same application commands inside `backend/` or `frontend/` without the
`docker compose exec <service>` prefix.

## Architecture

```mermaid
flowchart LR
    Browser[Vue 3 browser client] -->|HTTPS / JSON| Edge[Nginx]
    Edge --> SPA[Vue static assets / Vite dev server]
    Edge --> API[Laravel REST API]
    API -->|accounts, jobs, profiles, applications, alerts, invitations, moderation, audit| DB[(PostgreSQL)]
    API -->|quarantine writes; signed clean-only capability| Files[Private S3-compatible objects / MinIO]
    API -->|versioned taxonomy cache; queued jobs| Redis[(Redis)]
    Scheduler[Laravel scheduler] -->|scan alerts; redrive resume scans; expire listings| DB
    Scheduler --> Redis
    Redis --> Worker[Laravel queue worker]
    Worker -->|match ledger + database notification| DB
    Worker -->|development email| Mailpit[Mailpit]
    Worker -->|quarantined resume stream| ClamAV[ClamAV]
    Worker --> Files
    API -->|transactional outbox; confirmed publish| RabbitMQ[RabbitMQ]
    Worker -->|rebuildable public-job projection| Search[Elasticsearch]
```

The current API is rooted at `/api/v1`; `GET /api/v1/health` is public and authentication endpoints issue Sanctum
bearer tokens. Public job and taxonomy reads use PostgreSQL. Candidate resources are owner-scoped, while employer
job and applicant operations require both role middleware and company membership. Resume responses expose safe
metadata, never filesystem paths or checksums. Admin routes require the `admin` role, are throttled, and expose
moderation queues, reports, non-admin account suspension, taxonomy/settings operations, minimized system status,
redacted failed-job metadata, and a minimized audit feed. Public jobs and applications require
a published, admin-approved listing owned by a verified company whose `publicly_available_at` has arrived. That
timestamp determines when a job becomes alert-eligible; matching starts at alert creation and excludes the durable
alert/job match ledger rather than relying on `last_checked_at` alone. Candidate-only saved-job, alert, and notification
routes are owner-scoped; alert creation and reactivation require a verified email address. Taxonomy cache keys are
versioned (`taxonomies:{categories|locations|skills}:v1`) and expire after six hours. Successful admin taxonomy
creates and updates invalidate the exact affected key after commit. Company-team reads require membership; only an
owner with a verified email in a verified company may create a manager invitation, while any current owner may
revoke a pending one. Acceptance requires a matching verified employer account and rechecks company verification. Past-due
published or paused jobs close hourly and receive a single system audit record. The machine-readable contract is
[OpenAPI 3.1](docs/openapi.json). The detailed boundaries and ER
diagrams are in
[Architecture](docs/architecture.md), current payloads are in [API](docs/api.md), and personal-data controls are in
[Security and privacy](docs/security.md).

## Production candidate and operations

compose.production.yaml builds non-root immutable backend and Nginx/Vue images, gates startup on a one-shot
migration service, and runs separate worker and scheduler processes. PostgreSQL and Redis remain internal;
operator-provided Elasticsearch and TLS-verified RabbitMQ endpoints may be self-hosted or managed. It contains no demo seeding or local credential
defaults. .env.production.example is deliberately non-runnable until every placeholder is replaced through an
approved deployment secret store.

This is deployment infrastructure, not evidence of a deployed service. TLS, domain and DNS, host hardening, secrets,
SMTP, monitored alerts, and encrypted off-site backup storage require an actual operator. Follow:

- [Deployment](docs/runbooks/deployment.md)
- [Backup and restore](docs/runbooks/backup-restore.md)
- [Monitoring](docs/runbooks/monitoring.md)
- [Incident response](docs/runbooks/incident-response.md)

## Milestones

1. **Foundation — complete:** repository rules, Docker environment, Laravel and Vue shells, PostgreSQL,
   authentication, roles, CI, and base tests.
2. **Job-board MVP — complete:** companies, typed jobs, public discovery, employer authoring, private candidate
   profiles/resumes, applications, withdrawal, applicant status/history/notifications, internal notes and messages,
   company/job moderation, saved jobs, alerts, reporting, analytics/duplication, and role-specific workspaces.
3. **Professional platform — complete:** privacy export/restriction/erasure, named sensitive-action throttles,
   S3-compatible quarantine and ClamAV release gates, Redis cache/queues/scheduling, transactional RabbitMQ outbox,
   Elasticsearch projection/fallback, OpenAPI route parity, and operational admin APIs/UI.
4. **Repository production candidate — complete locally:** immutable non-root images, migration/worker/scheduler
   topology, browser E2E, CI security/runtime gates, guarded backup/restore tests, deployment/monitoring/incident
   runbooks, bilingual fictional demo data, screenshots, and the demonstration video are delivered. A real hosted
   staging/production rollout, domain/TLS/secrets/SMTP, owned monitoring, encrypted off-site backups, and approved
   retention/audit/legal operations remain external operator work.

### Demo caveat

The local seed provides one admin account, one verified fictional employer account, one fictional candidate
profile, two verified companies with review history, six approved published jobs, one saved candidate job, one
active daily candidate alert with a future `next_run_at`, a trusted synthetic clean resume, and one reviewing
application with status history and two messages. It also creates an open abuse report and three days of job metrics;
a fresh seed does not dispatch mail or fabricate an in-app notification:

| Role      | Email                       | Password       |
| --------- | --------------------------- | -------------- |
| Admin     | `admin@demo.delohub.si`     | `DemoPass123!` |
| Employer  | `employer@demo.delohub.si`  | `DemoPass123!` |
| Candidate | `candidate@demo.delohub.si` | `DemoPass123!` |

The dataset is intended only for local development. Its obvious non-production credentials must never be reused or
enabled in production. Upload only fictional documents when testing; a public hosted demo URL is not provided at
this stage.

## Key trade-offs

- One modular application avoids duplicating users, companies, skills, and search while preserving separate
  student and career validation through subtype tables and domain services.
- A REST API and Vue SPA demonstrate an explicit frontend/backend boundary at the cost of additional auth and
  CORS configuration.
- PostgreSQL remains the source of truth. Elasticsearch is a rebuildable search projection, not a second authority;
  structured visibility filters remain in PostgreSQL and text search degrades to PostgreSQL when the index is down.
- Job lifecycle and moderation are separate states: employers can submit or pause a listing, but only an approved
  listing from a verified company is public. This keeps moderation explicit at the cost of an additional state
  machine and resubmission flow. Expiration closes a listing after its date has passed while keeping manual and
  automatic closure distinguishable through `expired_at`.
- Manager invitations deliberately grant the existing broad company-member capability for jobs, applicants,
  private applicant resumes, and internal notes. Only owners can issue or revoke pending invitations; accepted
  member removal, role changes, and owner transfer remain a required follow-up.
- Redis is used for bounded cache and queue workloads while PostgreSQL retains durable state. RabbitMQ receives
  confirmed domain events from a transactional outbox; Elasticsearch consumes idempotent search projection jobs.
- Candidate export, processing restriction, and account anonymization are implemented and audited. Final retention,
  legal-hold, backup aging, and processor coordination still require operator/legal approval before real data.

## Privacy and responsible use

DeloHub SI now stores private profile, resume, application, status-history, saved-job, alert, notification, and
employer-note data. These are personal and potentially highly sensitive records. The current slice applies allow-listed API resources,
owner/company authorization, private storage, short-lived downloads, transactional history, admin-only moderation,
and append-only audit records with minimized API context. Candidate export, processing restriction, guarded account
anonymization, private object quarantine, and fail-closed malware scanning are implemented, but approved
retention/audit-integrity controls, deployed monitoring, storage/scanner operations, and a reviewed legal process
remain required. Compliance depends on the actual operator, purposes,
notices, contracts, and deployment; this repository
is not legal advice.

See [Security and privacy](docs/security.md) before implementing any personal-data feature.

## Contributing

- Create a focused branch and keep pull requests reviewable.
- Include migrations for schema changes; never edit shared databases manually.
- Add or update tests with behavior changes.
- Run relevant lint, type, build, and test commands before opening a pull request.
- Do not commit secrets, production data, real CVs, or screenshots containing personal data.
- Record architectural or privacy-significant decisions in `docs/`.

### Git workflow

- Keep `main` releasable and protect it from direct pushes.
- Use short-lived branches such as `feat/job-search`, `fix/auth-rate-limit`, or `docs/privacy-posture`.
- Require a pull request, at least one review when collaborators are available, and all CI checks before merge.
- Prefer small, meaningful commits and a linear/squash merge policy selected by the repository owner.
- Never force-push a shared branch, rewrite published history, or commit generated secrets and personal data.
- Treat failing security, migration, backend-test, frontend-build, lint, and type checks as merge blockers once those
  checks exist.

## License

No repository-wide license has been selected. All rights remain with the repository owner unless a license is added.
Licenses declared by framework templates and third-party dependencies apply to those components; they do not by
themselves grant a license for the repository's original application code. The owner should choose and add a root
license before public distribution.
