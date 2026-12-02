# Testing guide

DeloHub SI uses layered automated gates so domain behavior, authorization, browser workflows, service integrations,
and production images are checked at the boundary where each can fail. The canonical automation is the
[GitHub Actions CI workflow](../.github/workflows/ci.yml); contributors should run the affected local gates before a
pull request.

## Test environments

| Environment                  | Purpose                                                                                                               | Data and dependencies                                                                                             |
| ---------------------------- | --------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------- |
| Backend test process         | Fast API, policy, domain, queue, and failure-path tests                                                               | Dedicated test configuration and database; external search/storage/scanner behavior is isolated where appropriate |
| Frontend Vitest/jsdom        | Components, stores, API clients, localization, route metadata, and view states                                        | Deterministic fixtures and mocked API boundaries                                                                  |
| Local Compose                | PostgreSQL, Redis, RabbitMQ, Elasticsearch, Mailpit, S3Mock, ClamAV, Laravel, Vue, worker, and scheduler behavior | Fictional demo data only                                                                                          |
| Playwright Compose run       | Public, candidate, employer, administrator, and responsive browser journeys                                           | Fresh seeded local database and local services                                                                    |
| Production-candidate Compose | Immutable image, migration-gate, non-root runtime, ingress, and health smoke checks                                   | Explicit non-production CI values; no demo seeding                                                                |

Never run `migrate:fresh`, destructive restore tests, or demo seeders against a shared or production database.

## Focused local gates

### Repository contracts

From the repository root:

```bash
python scripts/validate_openapi.py --spec docs/openapi.json
python scripts/scan_secrets.py
python scripts/verify_immutable_refs.py
docker compose config --quiet
docker compose --env-file .env.production.example -f compose.production.yaml config --quiet
```

Route/auth parity adds Laravel's live route list:

```bash
docker compose exec -T backend php artisan route:list --path=api --json |
  python scripts/validate_openapi.py --spec docs/openapi.json --routes-json -
```

### Backend

```bash
docker compose exec -T backend composer validate --strict
docker compose exec -T backend composer quality
docker compose exec -T backend composer audit --locked --no-interaction
```

`composer quality` runs Pint in check mode, Larastan/PHPStan, and the PHPUnit/Laravel suite. Backend tests use the
repository test bootstrap to prevent local Docker storage and Elasticsearch settings from leaking into test
behavior. Authorization changes should include denied-role, wrong-owner, wrong-company, and private-file cases, not
only happy paths.

### Frontend

From `frontend/` or through the frontend container:

```bash
npm ci
npm run format:check
npm run lint
npm run typecheck
npm run test
npm run build
npm audit --audit-level=high
```

The translation-key check runs before Vitest. New user-facing work must cover loading, empty, success, and error
states and keep Slovenian/English keys synchronized.

### Browser journeys

Start the local stack, apply a fresh fictional seed only in an isolated environment, install the locked Chromium
runtime, and run:

```bash
cd frontend
npx --no-install playwright install chromium
npm run test:e2e
```

The suite exercises public discovery plus candidate, employer, administrator, and mobile navigation. CI runs it
sequentially against an isolated Compose project and removes its volumes afterward. A browser failure should be
triaged with the retained screenshot, trace, video, HTTP response, and container logs; do not weaken assertions to
hide a service-startup or authorization defect.

The development network is Compose-project scoped, so a unique `COMPOSE_PROJECT_NAME` keeps service discovery
isolated when a disposable test project runs alongside another local project.

## Service integration checks

Local Compose provides every essential integration without paid accounts:

- S3Mock exercises the local S3 upload and download workflow with fictional data. Its loopback endpoint does not validate AWS signatures. The production stack requires a private S3-compatible provider.
- The new development stack uses the `s3mock_data` volume. Objects in an old `minio_data` volume need an explicit S3 export and import if you want to carry them over.
- ClamAV exercises clean-file and EICAR fail-closed behavior.
- Elasticsearch exercises projection/search while tests also verify PostgreSQL fallback.
- RabbitMQ exercises confirmed outbox publication; PostgreSQL remains the delivery ledger.
- Mailpit captures development email without external delivery.

The CI browser preparation runs storage and scanner probes before browser tests. Search, outbox, malware, privacy,
rate-limit, moderation, and application workflows also have backend feature coverage. See
[Architecture](architecture.md) and [Security and privacy](security.md) for the invariants those tests protect.

## Production and recovery gates

CI builds the production PHP and Nginx targets, fails on high or critical container findings for which an upstream
fix is available, starts the production Compose contract without demo seeding, and checks the public health,
required ingress security headers, and OpenAPI endpoints. Unfixed operating-system or vendor findings remain visible
for triage but are outside that blocking image-scan scope. A green image smoke test does not replace operator
verification of TLS, external dependencies, monitoring, or backup destinations.

Backup scripts include explicit target and ephemeral-test confirmations. Follow the
[backup and restore runbook](runbooks/backup-restore.md) for a real dump/restore exercise; never infer recoverability
from a successful backup command alone. The repository ignores `*.dump` and `*.dump.sha256` artifacts, but operators
should still write backups directly to access-controlled storage outside the working tree.

## Reporting results

Pull-request and release notes should record:

- the exact commands run and whether they ran locally, in containers, or in CI;
- test and assertion counts reported by the tools, without copying stale historical numbers;
- skipped or unavailable gates and the concrete reason;
- failed checks and the fix or accepted owner-controlled blocker; and
- production image digests and scan scope when images are release candidates.

No repository-wide coverage percentage is currently enforced. Prefer tests around authorization, state transitions,
privacy/file boundaries, retries/idempotency, and regression-prone UI behavior over an unsupported coverage claim.
