# API conventions

This document records the HTTP contract implemented through completed Milestone 2 and the current Milestone 3
candidate-discovery/notification slice. The generated route list, request validators, API
resources, and feature tests remain authoritative. Sections marked **planned** must not be presented as
implemented functionality.

## Base URL and media type

- API routes use the versioned `/api/v1` prefix.
- Requests and responses use `application/json`, except multipart uploads.
- Timestamps use ISO 8601 with an explicit offset and are stored in UTC.
- Public identifiers must not expose sensitive meaning. Whether numeric IDs or UUID/ULID identifiers are used,
  authorization must never depend on identifier unpredictability.

Example local URL:

```text
http://localhost:<published-api-port>/api/v1
```

Use `php artisan route:list --path=api` in the backend container for the exact current endpoints.

## Authentication

Laravel Sanctum bearer tokens protect account and employer operations. The authentication contract is:

```text
GET  /api/v1                                      public API metadata
GET  /api/v1/health                               public liveness metadata
POST /api/v1/auth/register                        create a candidate/employer account and token
POST /api/v1/auth/login                           exchange valid credentials for a token
POST /api/v1/auth/forgot-password                 request an enumeration-safe reset message
POST /api/v1/auth/reset-password                  consume a one-time token and set a strong password
GET  /api/v1/auth/email/verify/{id}/{hash}         verify through a signed, throttled link
GET  /api/v1/auth/me                              return the authenticated user
POST /api/v1/auth/logout                          revoke the current token
DELETE /api/v1/auth/tokens                        revoke every token for the authenticated user
POST /api/v1/auth/email/verification-notification resend a verification link (throttled)
```

Protected requests send `Authorization: Bearer <token>` and `Accept: application/json`. Logout revokes the token
used for that request; `DELETE /auth/tokens` intentionally revokes every device token and reports the number
removed. Tokens expire after `SANCTUM_EXPIRATION` minutes (10,080 by default), store their explicit expiry, and a
daily scheduler prunes expired rows after a 24-hour recovery window. Token abilities remain planned. Registration
allows only `candidate` or `employer`; `admin` can never be self-assigned through the public endpoint.

Password recovery uses Laravel's broker and hashed one-time database tokens. `POST /auth/forgot-password` always
returns the same `202` message for a valid email shape, whether or not an account exists, and both the route and
broker throttle repeated requests. Mail is queued with an encrypted payload. The action opens
`FRONTEND_URL/reset-password` with the token and normalized address in the URL fragment; the SPA copies the values
to memory and removes the fragment before submitting them. Tokens expire after 60 minutes and are consumed once.
A successful reset applies the same strong-password rules as registration, rotates the remember token, and revokes
all existing Sanctum tokens for the account.

The current `/health` response proves the Laravel HTTP process is responsive; it is not a deep readiness check for
PostgreSQL or every infrastructure service. Compose health checks remain the local dependency signal.

### Register example

```http
POST /api/v1/auth/register HTTP/1.1
Accept: application/json
Content-Type: application/json

{
  "name": "Ana Novak",
  "email": "ana@example.si",
  "password": "SecurePass123!",
  "password_confirmation": "SecurePass123!",
  "role": "candidate",
  "device_name": "web"
}
```

Passwords must contain at least 12 characters with upper- and lowercase letters, a number, and a symbol. The email
is normalized to lowercase. Successful registration returns HTTP `201` with `data.user` and a one-time plaintext
`data.token`; only the token hash is stored by Sanctum.

```json
{
  "data": {
    "user": {
      "id": 1,
      "name": "Ana Novak",
      "email": "ana@example.si",
      "role": "candidate",
      "email_verified": false,
      "created_at": "2026-07-12T12:00:00.000000Z"
    },
    "token": "<show-once-token>"
  }
}
```

Development verification and password-reset email is captured by Mailpit at `http://localhost:8025`. The
verification action opens
`FRONTEND_URL/verify-email` with an RFC 3986-encoded `verification_url` query parameter containing the exact
temporary signed backend URL. The frontend must call that value unchanged; the backend remains the signature and
expiry authority. Email delivery in a real environment requires a reviewed provider and privacy/retention configuration.

### Local demo accounts

When the backend runs with `APP_ENV=local`, `php artisan migrate --seed` creates three fictional accounts:

| Role      | Email                       | Password       | Seeded scope                                                                    |
| --------- | --------------------------- | -------------- | ------------------------------------------------------------------------------- |
| Admin     | `admin@demo.delohub.si`     | `DemoPass123!` | Reviews for two verified companies and six approved jobs                        |
| Employer  | `employer@demo.delohub.si`  | `DemoPass123!` | Owns the two verified companies and six published jobs                          |
| Candidate | `candidate@demo.delohub.si` | `DemoPass123!` | Typed profile, saved job/alert, trusted clean resume, and reviewing application |

The environment-guarded seeder idempotently creates the bookmark and alert, a trusted synthetic clean resume, a
reviewing application with status history and two messages, an open abuse report, and three days of job metrics. A
fresh seed does not dispatch mail or fabricate an in-app notification. These credentials and synthetic records must
never be enabled or reused outside local development.

Do not place tokens in URLs, logs, analytics, error reports, or source control. Persistent JavaScript-readable
browser storage expands the impact of XSS; keep the current token lifetime and persistence minimal, and
reassess Sanctum's stateful HTTP-only cookie mode before production use.

## Roles and authorization

Foundation roles are stable machine names:

- `candidate`
- `employer`
- `admin`

Roles grant broad platform capability; ownership, membership, and policies grant access to a specific resource.
Candidate profile/resume/application/saved-job/alert/notification operations require a verified candidate account
and are owner-scoped. Employer company, job, applicant, note, and team operations require a verified
employer/admin account; non-admin access is derived from membership in the job's company. Resume URL generation
permits only the candidate owner or an employer member when an application for their company's job uses that
resume; the administrator role has no blanket CV access. API responses use `403
Forbidden` for an authenticated caller lacking permission and may use `404 Not Found` when concealment is required
by policy.

Company-team routes are intentionally stricter: team reads require an `employer` membership, invitation writes
require the `owner` membership, and administrators do not inherit team-invitation authority. A manager membership
currently grants the existing company-scoped job, applicant, applicant-resume, and internal-note capabilities.

The `/api/v1/admin` route group requires a Sanctum token plus the exact `admin` role and is throttled to 60 requests
per minute. Employer and candidate roles cannot read moderation queues or audit records, even when the caller owns
the company or job being reviewed.

## Response shape

Single resources use a top-level `data` member:

```json
{
  "data": {
    "id": 42,
    "type": "career",
    "title": "Backend developer"
  }
}
```

Paginated collections return `data`, pagination `links`, and `meta`; unpaginated taxonomy collections return
`data`. API resources allow-list fields instead of returning raw models, so new database columns do not become
accidental API fields.

## Validation errors

Laravel validation failures use HTTP `422` and field-keyed arrays:

```json
{
  "message": "The given data was invalid.",
  "errors": {
    "email": ["The email field must be a valid email address."]
  }
}
```

Machine-readable error codes may be added alongside human messages for client behavior and localization. Never
return stack traces, SQL, secret values, or internal exception messages outside local development.

## Status codes

| Status                      | Use                                                                       |
| --------------------------- | ------------------------------------------------------------------------- |
| `200 OK`                    | Successful read or update with a response body                            |
| `201 Created`               | Resource created; include a resource representation or `Location`         |
| `204 No Content`            | Successful action with no response body                                   |
| `401 Unauthorized`          | No valid authentication                                                   |
| `403 Forbidden`             | Authenticated but not authorized                                          |
| `404 Not Found`             | Missing or intentionally concealed resource                               |
| `409 Conflict`              | State transition or uniqueness conflict not expressed as field validation |
| `422 Unprocessable Content` | Validation failure                                                        |
| `429 Too Many Requests`     | Rate limit exceeded; include retry information where practical            |

## Public job discovery

These endpoints are implemented and do not require authentication:

```text
GET /api/v1/jobs
GET /api/v1/jobs/{slug}
GET /api/v1/categories
GET /api/v1/locations
GET /api/v1/skills
```

The public job endpoints expose only jobs whose lifecycle status is `published`, moderation status is `approved`,
company is `verified`, `published_at` is not in the future, internal `publicly_available_at` is non-null and not in
the future, and optional `expires_at` has not passed. Draft, paused, closed, pending/rejected, unverified-company,
future, expired, and soft-deleted jobs return `404` from the public detail route and never appear in the collection.
Moderation fields, `publicly_available_at`, and review notes are not public resource fields.

`publicly_available_at` records when the publication, moderation, and company-verification timing gates permit
exposure: normally the later of publication and approval, or the company-verification decision when that is the
final gate. Expiration remains a separate public-query condition. Moderation reset, pause, close, or rejection
clears the timestamp; a later approval/verification establishes a new value. The additive migration backfills
existing approved published rows from their publication/moderation timestamps. Job alerts use this timestamp for
eligibility from alert creation onward, so an old `published_at` cannot suppress a newly public job.

The additive moderation migration deliberately grandfathered listings already in `published` status by setting
their moderation state to `approved`; it did not put an existing live catalog behind a new empty queue. Every new,
re-published, or materially edited approved listing follows the review gate described below.

### Listing filters

```http
GET /api/v1/jobs?type=career&search=Laravel&location=ljubljana&workplace=hybrid&category=informacijska-tehnologija&per_page=12&page=1 HTTP/1.1
Accept: application/json
```

| Parameter                              | Contract                                                                                                |
| -------------------------------------- | ------------------------------------------------------------------------------------------------------- |
| `type`                                 | `student` or `career`                                                                                   |
| `search`                               | Elasticsearch relevance/suggestions when healthy; PostgreSQL substring fallback; maximum 100 characters |
| `location`                             | Location slug or case-insensitive exact location name                                                   |
| `workplace`                            | `on_site`, `hybrid`, or `remote`                                                                        |
| `category`                             | Category slug or case-insensitive exact category name                                                   |
| `skill`                                | Skill slug or case-insensitive exact skill name                                                         |
| `featured`                             | Boolean featured-listing filter                                                                         |
| `published_after`, `published_before`  | Inclusive `YYYY-MM-DD` bounds; after must not exceed before                                             |
| `min_compensation`, `max_compensation` | Non-negative bounds; require `type`, and maximum must be at least minimum                               |
| `seniority`                            | `entry`, `mid`, `senior`, or `lead`; only with `type=career`                                            |
| `contract`                             | `permanent` or `fixed_term`; only with `type=career`                                                    |
| `sort`                                 | `relevance`, `date`, or `compensation`; compensation requires `type`                                    |
| `direction`                            | `asc` or `desc`                                                                                         |
| `page`                                 | Positive page number                                                                                    |
| `per_page`                             | Positive page size; default `12`, maximum `50`                                                          |

Different filters combine with AND. Text queries use the rebuildable Elasticsearch projection for ranked candidate
IDs and suggestions when it is healthy; PostgreSQL reapplies visibility/structured filters and remains authoritative.
If Elasticsearch is unavailable, bounded case-insensitive PostgreSQL matching keeps search available. Arbitrary
database-column parameters are not accepted.

The paginated envelope always includes top-level search metadata alongside `data`, `links`, and `meta`. A minimal
empty result has this shape:

```json
{
  "data": [],
  "search": {
    "backend": "postgresql",
    "suggestions": []
  }
}
```

When Elasticsearch serves the text search, `backend` is `elasticsearch` and `suggestions` contains its bounded
string suggestions. PostgreSQL remains authoritative in either case.

A representative item in the paginated collection has this shape:

```json
{
  "id": 42,
  "slug": "laravel-razvijalec",
  "title": "Laravel razvijalec",
  "type": "career",
  "location": "Ljubljana",
  "workplace": "hybrid",
  "compensation": "2.800–3.600 € bruto / mesec",
  "published_at": "2026-07-12T12:00:00+00:00",
  "featured": false,
  "company": {
    "id": 7,
    "name": "Alpska Koda d.o.o.",
    "logo_url": null,
    "verified": true
  },
  "skills": ["Laravel", "PostgreSQL", "Vue.js"]
}
```

`GET /api/v1/jobs/{slug}` returns the same summary fields plus `description`, `category`, `expires_at`, and a typed
`details` object. A career detail response includes:

```json
{
  "data": {
    "id": 42,
    "slug": "laravel-razvijalec",
    "title": "Laravel razvijalec",
    "type": "career",
    "location": "Ljubljana",
    "workplace": "hybrid",
    "compensation": "2.800–3.600 € bruto / mesec",
    "published_at": "2026-07-12T12:00:00+00:00",
    "featured": false,
    "company": {
      "id": 7,
      "name": "Alpska Koda d.o.o.",
      "logo_url": null,
      "verified": true
    },
    "skills": ["Laravel", "PostgreSQL", "Vue.js"],
    "description": "Razvijajte sodobne spletne rešitve v izkušeni produktni ekipi.",
    "category": {
      "id": 1,
      "name": "Informacijska tehnologija",
      "slug": "informacijska-tehnologija"
    },
    "expires_at": "2026-08-31",
    "details": {
      "salary_min": "2800.00",
      "salary_max": "3600.00",
      "salary_basis": "monthly",
      "salary_type": "gross",
      "employment_type": "full_time",
      "contract_type": "permanent",
      "seniority_level": "mid",
      "experience_years": 3,
      "education_level": null,
      "visa_support": false,
      "benefits": ["Fleksibilen delovni čas"],
      "probation_months": 3,
      "application_deadline": "2026-08-31"
    }
  }
}
```

Student details instead expose gross/estimated-net hourly rates, weekly hours, schedule, student-status and
minimum-age requirements, dates, `temporary`/`recurring` work type, referral requirement, and paid training.
Taxonomy endpoints return alphabetically sorted, unpaginated `data` arrays. Categories and skills contain `id`,
`name`, and `slug`; locations additionally contain `region`. In the Compose runtime, each response is cached in
Redis for 21,600 seconds (six hours) under `taxonomies:categories:v1`, `taxonomies:locations:v1`, or
`taxonomies:skills:v1`. PostgreSQL remains authoritative. Admin taxonomy creates and updates invalidate the exact
affected cache key after the transaction commits.

## Candidate saved jobs

All routes in this section require `auth:sanctum`, the exact `candidate` role, and the nested 60-requests-per-minute
candidate-discovery throttle:

```text
GET    /api/v1/candidate/saved-jobs
GET    /api/v1/candidate/saved-jobs/status?job_ids[]=42&job_ids[]=51
PUT    /api/v1/candidate/saved-jobs/{job:slug}
DELETE /api/v1/candidate/saved-jobs/{slug}
```

The collection is newest-first and paginates 20 rows per page. Each item contains the bookmark ID, numeric job ID,
save timestamp, and the standard public job summary:

```json
{
  "data": {
    "id": 9,
    "job_id": 42,
    "saved_at": "2026-07-13T10:15:00+00:00",
    "job": {
      "id": 42,
      "slug": "laravel-razvijalec",
      "title": "Laravel razvijalec",
      "type": "career",
      "location": "Ljubljana",
      "workplace": "hybrid",
      "compensation": "2.800–3.600 € bruto / mesec",
      "published_at": "2026-07-12T12:00:00+00:00",
      "featured": false,
      "company": {
        "id": 7,
        "name": "Alpska Koda d.o.o.",
        "logo_url": null,
        "verified": true
      },
      "skills": ["Laravel", "PostgreSQL", "Vue.js"]
    }
  }
}
```

This is also the single-resource shape returned by `PUT`; the list wraps equivalent items in `data` plus Laravel
pagination `links` and `meta`.

`status` accepts one to 50 distinct integer IDs and returns only the caller's currently public saved jobs:

```json
{
  "data": {
    "saved_job_ids": [42]
  }
}
```

`PUT` requires a currently public job and returns HTTP `200` with one `SavedJobResource`; repeating it is
idempotent because `(user_id, job_id)` is unique and the write uses insert-or-ignore. `DELETE` resolves only through
the caller's saved rows and uniformly returns `204` for absent, never-saved, hidden, or soft-deleted slugs. This
keeps stale-bookmark removal idempotent without creating a private-job existence oracle. Lists and batch status
deliberately omit bookmarks whose jobs are not currently public.

## Candidate job alerts

These candidate-only routes share the 60-requests-per-minute discovery throttle:

```text
GET    /api/v1/candidate/job-alerts
POST   /api/v1/candidate/job-alerts
PATCH  /api/v1/candidate/job-alerts/{id}
DELETE /api/v1/candidate/job-alerts/{id}
```

Each candidate may own at most 20 alerts. `GET` returns the complete newest-first collection as an unpaginated
`data` array. Create accepts this normalized contract:

```http
POST /api/v1/candidate/job-alerts HTTP/1.1
Authorization: Bearer <token>
Accept: application/json
Content-Type: application/json

{
  "name": "Hibridni Laravel oglasi",
  "keywords": "Laravel",
  "job_type": "career",
  "workplace": "hybrid",
  "category_id": 1,
  "location_id": 2,
  "frequency": "daily",
  "is_active": true
}
```

| Field         | Contract                                                                             |
| ------------- | ------------------------------------------------------------------------------------ |
| `name`        | Required trimmed string, maximum 120 characters                                      |
| `keywords`    | Nullable trimmed substring, maximum 255 characters; blank input normalizes to `null` |
| `job_type`    | Nullable `student` or `career`                                                       |
| `workplace`   | Nullable `on_site`, `hybrid`, or `remote`                                            |
| `category_id` | Nullable existing taxonomy ID                                                        |
| `location_id` | Nullable existing taxonomy ID                                                        |
| `frequency`   | Required `daily` or `weekly`                                                         |
| `is_active`   | Optional boolean on create, default `true`; optional on update                       |

`PATCH` accepts any subset, with the same enums, lengths, and nullable filters. Alert IDs are numeric and always
resolved within the authenticated owner. All candidate routes require a verified email; an authenticated
unverified candidate receives HTTP `403` and can still use the auth profile/logout/resend utilities. Exceeding 20
alerts is HTTP `422` under `errors.alerts`.

Create returns `201`; update returns `200`; delete returns `204`. A resource has this shape:

```json
{
  "data": {
    "id": 14,
    "name": "Hibridni Laravel oglasi",
    "keywords": "Laravel",
    "job_type": "career",
    "workplace": "hybrid",
    "category_id": 1,
    "location_id": 2,
    "category": {
      "id": 1,
      "name": "Informacijska tehnologija",
      "slug": "informacijska-tehnologija"
    },
    "location": {
      "id": 2,
      "name": "Ljubljana",
      "slug": "ljubljana",
      "region": "Osrednjeslovenska"
    },
    "frequency": "daily",
    "is_active": true,
    "last_checked_at": "2026-07-13T10:15:00+00:00",
    "next_run_at": "2026-07-14T10:15:00+00:00",
    "last_sent_at": null,
    "last_match_count": 0,
    "created_at": "2026-07-13T10:15:00+00:00",
    "updated_at": "2026-07-13T10:15:00+00:00"
  }
}
```

Create schedules the first run one day or one week later. Reactivation, frequency changes, and filter changes reset
`last_checked_at` and calculate a fresh `next_run_at`; a name-only update or deactivation does not. Matching applies
all configured structured filters with AND. `keywords` is one case-insensitive substring checked across job title,
description, company name, and skill name.

### Dispatch, matching, and notifications

Laravel schedules `job-alerts:dispatch` every minute with `onOneServer()` and a 10-minute stale-lock expiry on
`withoutOverlapping(10)`. The command
selects active, due alerts whose owner is verified, chunks IDs in groups of 100, and dispatches one ID-only
`DeliverJobAlert` per alert. The job runs on Redis queue `notifications`, has three attempts, backoff delays of 10,
60, and 300 seconds, and a 60-second timeout. It implements `ShouldQueueAfterCommit` and `ShouldBeUnique` with the
alert ID as `uniqueId()`; no fixed `uniqueFor` is configured, so the cache lock is held through processing and
released on completion or final failure. After all three attempts fail, the terminal failure hook moves an otherwise
still-due alert to its next normal daily/weekly run. This prevents the every-minute dispatcher from continuously
creating a fresh three-attempt cycle; Laravel's failed-job store retains the failed execution for operations.

The worker snapshots and then rechecks that the alert is active, due, still owned by a verified user, and unchanged
before delivery. It considers public jobs whose `publicly_available_at` falls from alert creation through the
current execution window, excludes rows already in `job_alert_matches`, orders by visibility time then ID, and
caps a delivery at 20 jobs. `job_alert_matches` also has a unique `(job_alert_id, job_id)` constraint and uses
insert-or-ignore. These two layers prevent concurrent duplicate work and duplicate match-ledger rows; they do not
promise exactly-once SMTP delivery if a process fails after sending but before committing its delivery state.

With no matches, the job advances `last_checked_at`/`next_run_at` and stores `last_match_count=0` without notifying.
On success, synchronous notification channels run in order `mail`, then `database`; only afterward does the worker
record match rows and advance `last_checked_at`, `next_run_at`, `last_sent_at`, and `last_match_count`. A thrown
delivery failure advances none of this state, allowing the configured queue retry.

Candidate notification routes use the same auth/role/throttle boundary:

```text
GET  /api/v1/candidate/notifications
POST /api/v1/candidate/notifications/{id}/read
```

The collection is newest-first and paginates 20 rows per page. Only notifications belonging to the caller can be
listed or marked read. The `{id}` route value must be a UUID; malformed or foreign IDs return `404` before any
cross-owner record can be exposed. Marking an owned notification read is idempotent and returns its refreshed
resource:

```json
{
  "data": {
    "id": "22d59a43-2a86-46fb-9342-a763ef20f3a0",
    "kind": "job_alert_matches",
    "type": "job_alert_matches",
    "title": "Nova delovna mesta",
    "message": "Za opozorilo »Hibridni Laravel oglasi« smo našli eno novo delovno mesto.",
    "job_alert_id": 14,
    "alert_name": "Hibridni Laravel oglasi",
    "match_count": 1,
    "matched_count": 1,
    "jobs": [
      {
        "id": 42,
        "slug": "laravel-razvijalec",
        "title": "Laravel razvijalec",
        "company": "Alpska Koda d.o.o.",
        "location": "Ljubljana",
        "url": "/jobs/laravel-razvijalec"
      }
    ],
    "read_at": "2026-07-14T10:16:00+00:00",
    "created_at": "2026-07-14T10:15:05+00:00"
  }
}
```

## Employer company and job lifecycle

All routes below require `Authorization: Bearer <token>`. Company/job lifecycle routes accept an `employer` or
`admin` role; the three team/invitation-management routes require the exact `employer` role. Non-admin employers
see only companies and jobs reachable through their own company memberships. Employer job route parameters are
numeric job IDs, while public job details use slugs.

| Method and path                                                 | Implemented behavior                                             |
| --------------------------------------------------------------- | ---------------------------------------------------------------- |
| `GET /api/v1/employer/companies`                                | List companies available to the caller                           |
| `POST /api/v1/employer/companies`                               | Create a pending company and attach the caller as owner          |
| `POST /api/v1/employer/companies/{company}/submit-verification` | Resubmit a rejected company for verification                     |
| `GET /api/v1/employer/companies/{company}/team`                 | Read the caller's company members and 50 newest invitations      |
| `POST /api/v1/employer/companies/{company}/invitations`         | Owner creates one expiring manager invitation; returns `201`     |
| `DELETE /api/v1/employer/companies/{company}/invitations/{id}`  | Owner revokes a pending invitation; returns `204`                |
| `GET /api/v1/employer/jobs`                                     | List the caller's jobs, including non-public states; 20 per page |
| `POST /api/v1/employer/jobs`                                    | Create a typed draft job                                         |
| `GET /api/v1/employer/jobs/{job}`                               | Read an authorized employer job by numeric ID                    |
| `PATCH /api/v1/employer/jobs/{job}`                             | Update mutable shared and matching type-specific fields          |
| `DELETE /api/v1/employer/jobs/{job}`                            | Soft-delete an authorized job; returns `204`                     |
| `POST /api/v1/employer/jobs/{job}/publish`                      | Submit a valid draft or paused job for moderation                |
| `POST /api/v1/employer/jobs/{job}/pause`                        | Pause a published job                                            |
| `POST /api/v1/employer/jobs/{job}/close`                        | Close a job                                                      |

Employer job resources include `applications_count`, allowing the dashboard to open a job's applicant pipeline
without exposing any applicant data in the job collection itself.

### Create a company

```http
POST /api/v1/employer/companies HTTP/1.1
Accept: application/json
Authorization: Bearer <token>
Content-Type: application/json

{
  "name": "Alpska Koda d.o.o.",
  "registration_number": "FICTIONAL-DEMO-001",
  "description": "Fictional Slovenian product studio.",
  "website": "https://example.com/demo-company",
  "logo_url": null
}
```

The response is HTTP `201`. The server generates a unique slug, sets `verification_status` to `pending`, creates
the owner membership and initial pending `company_verifications` row, and appends a
`company.verification.submitted` audit record in the same transaction.

```json
{
  "data": {
    "id": 7,
    "name": "Alpska Koda d.o.o.",
    "slug": "alpska-koda",
    "registration_number": "FICTIONAL-DEMO-001",
    "description": "Fictional Slovenian product studio.",
    "website": "https://example.com/demo-company",
    "logo_url": null,
    "verification_status": "pending",
    "verified": false,
    "verified_at": null,
    "membership_role": "owner",
    "created_at": "2026-07-12T12:00:00+00:00",
    "latest_verification": {
      "id": 12,
      "status": "pending",
      "submission_note": null,
      "review_note": null,
      "submitted_at": "2026-07-12T12:00:00+00:00",
      "reviewed_at": null,
      "reviewer": null
    }
  }
}
```

`latest_verification` is included on employer/admin company reads. The database preserves one record for each
submission/review cycle, while this API slice exposes only the latest cycle; there is no verification-history list
endpoint. The additive migration created one baseline row matching every pre-existing company's status without
inventing a reviewer; later submissions preserve real actors. An employer member may resubmit only a `rejected`
company:

```http
POST /api/v1/employer/companies/7/submit-verification HTTP/1.1
Accept: application/json
Authorization: Bearer <token>
Content-Type: application/json

{
  "registration_number": "FICTIONAL-DEMO-001-CORRECTED",
  "submission_note": "Registration details corrected."
}
```

`registration_number` is required, unique except for the current company, and limited to 50 characters;
`submission_note` is nullable and limited to 5,000. Resubmission changes the company from `rejected` to `pending`,
creates a new pending verification row without overwriting the rejected review, and writes a
`company.verification.resubmitted` audit entry. Other company states return a field-keyed HTTP `422` error.

### Create a career-job draft

```http
POST /api/v1/employer/jobs HTTP/1.1
Accept: application/json
Authorization: Bearer <token>
Content-Type: application/json

{
  "company_id": 7,
  "type": "career",
  "title": "Laravel razvijalec",
  "description": "Razvijajte sodobne spletne rešitve v izkušeni produktni ekipi.",
  "category_id": 1,
  "location_id": 1,
  "workplace": "hybrid",
  "expires_at": "2026-08-31",
  "skill_ids": [1, 2, 3],
  "career_details": {
    "salary_min": 2800,
    "salary_max": 3600,
    "salary_basis": "monthly",
    "salary_type": "gross",
    "employment_type": "full_time",
    "contract_type": "permanent",
    "seniority_level": "mid",
    "experience_years": 3,
    "visa_support": false,
    "benefits": ["Fleksibilen delovni čas"],
    "probation_months": 3,
    "application_deadline": "2026-08-31"
  }
}
```

Creation returns HTTP `201` with the public detail fields plus employer-only identifiers, `status: "draft"`,
`moderation_status: "pending"`, nullable moderation detail, `expires_at`, `created_at`, and `updated_at`. The server
generates the slug and creator; clients cannot choose lifecycle/moderation state or publication timestamps. `type`
and `company_id` are immutable after creation. A student draft uses `student_details` and may not send
`career_details`; a career draft uses the inverse rule.

Publication is a guarded employer submission, not immediate public approval. The company must be `verified`, expiry
must remain in the future, and at least one skill is required. Student jobs additionally require weekly hours and a
schedule; career jobs require a minimum salary. `draft -> published` and `paused -> published` always set
`moderation_status: "pending"`, clear the prior moderator/note/timestamp, and append
`job.moderation.submitted`; the listing remains hidden until an admin approves it. `published -> paused` and any
non-deleted state to `closed` are also valid. Repeating the already-reached state action is idempotent, but closed
jobs cannot be published. Invalid transitions or incomplete publication data return field-keyed HTTP `422` errors.
The same shared publishability service runs after every update to an already-published listing and again under the
administrator approval lock. A pending listing therefore cannot be approved with a null/past expiry, missing
type-specific publication fields, or an invalid stored compensation/date range.

An accepted update to a currently published, approved listing resets moderation to `pending`, clears the prior
decision fields, hides the listing immediately, and appends `job.moderation.reset`. Pausing an approved job retains
its approval, but re-publishing it still creates a fresh pending review. Admin rejection forces the lifecycle state
to `paused`; after correcting the listing, the employer re-publishes through the same endpoint to resubmit it.
The current controller conservatively treats every accepted PATCH to a published approved job as review-relevant,
so clients should not send no-op updates.

Employer job resources expose the decision needed to drive that UI: `moderation_status`
(`pending`/`approved`/`rejected`), nullable `moderation_note`, nullable `moderated_at`, and a nullable
`moderator: { id, name }`. They also expose nullable `expired_at` and the server-derived `is_public` decision. The
hourly `jobs:expire` command closes only `published` or `paused` rows whose `expires_at` date is before today,
clears `publicly_available_at`, sets `expired_at`, and appends one `job.expired` system audit with a null actor.
The final date remains active through that date; reruns are idempotent. Manual publish and close operations clear a
stale automatic-expiration marker. These fields, `status`, and `applications_count` are never part of public job
resources.

## Employer team invitations

The following public preview endpoint accepts the token in JSON rather than in a path or query string:

```http
POST /api/v1/company-invitations/preview HTTP/1.1
Accept: application/json
Content-Type: application/json

{ "token": "<64 lowercase hexadecimal characters>" }
```

A valid token returns only the company summary, masked address, role, status, and expiry. The raw token is never
returned:

```json
{
  "data": {
    "company": {
      "id": 7,
      "name": "Alpska Koda d.o.o.",
      "logo_url": null,
      "verified": true
    },
    "email_hint": "m***@example.com",
    "role": "manager",
    "status": "pending",
    "expires_at": "2026-07-20T12:00:00+00:00"
  }
}
```

`GET /api/v1/employer/companies/{company}/team` requires a company member and returns:

```json
{
  "data": {
    "company": { "id": 7, "name": "Alpska Koda d.o.o." },
    "membership_role": "owner",
    "can_manage_team": true,
    "can_invite": true,
    "members": [
      {
        "id": 9,
        "user_id": 12,
        "name": "Eva Kovač",
        "email": "eva@example.com",
        "role": "owner",
        "joined_at": "2026-07-12T12:00:00+00:00"
      }
    ],
    "invitations": []
  }
}
```

Only an owner with a verified email may create an invitation, and creation also requires a verified company. Any
current owner may revoke a pending invitation even if verification later changes, so a lost grant can still be
invalidated. The create body is `{ "email": "manager@example.com" }`; email is normalized to lowercase and the
only accepted role is `manager`. A company may hold at most 25 active invitations and only one active invitation
for a company/address pair. Existing members and known candidate/admin addresses are rejected without exposing a
token. The default lifetime is 168 hours and is configurable with `COMPANY_INVITATION_TTL_HOURS`.

The database stores a unique SHA-256 token hash and a non-PII active uniqueness key. The queued mail job carries
the raw token only in a Laravel-encrypted Redis payload and links to
`/company-invitation#token=...`; the fragment does not enter the initial HTTP request or referrer. The Vue page
moves it into tab-scoped session storage, clears browser history, and sends it only in JSON bodies.

Acceptance requires a Sanctum-authenticated, verified `employer` whose normalized email exactly matches the live
invitation and whose target company remains verified:

```http
POST /api/v1/company-invitations/accept HTTP/1.1
Accept: application/json
Authorization: Bearer <token>
Content-Type: application/json

{ "token": "<64 lowercase hexadecimal characters>" }
```

The locked transaction creates the unique `manager` membership, marks the invitation accepted, clears its active
key, and appends a minimized `company.invitation.accepted` audit record. Retrying with the same account is
idempotent; another account, a mismatched/unverified address, candidate/admin role, revoked token, expired token, or
unverified company is rejected. Revocation is idempotent for a pending/revoked invitation, returns `204` without
changing an already expired invitation, and cannot revoke an accepted membership. Accepted-member removal,
suspension, role changes, and owner transfer are not implemented.

## Admin moderation and audit

All routes in this section require `Authorization: Bearer <token>`, the exact `admin` role, and share a 60-request
per-minute throttle. Route parameters are numeric IDs. The Vue `/admin` dashboard consumes these endpoints to show
overview cards, searchable/filterable company and job queues, detail review panels, approve/reject actions, and a
paginated read-only audit feed with loading, empty, and error states.

| Method and path                                  | Implemented behavior                                                          |
| ------------------------------------------------ | ----------------------------------------------------------------------------- |
| `GET /api/v1/admin/overview`                     | Return moderation and platform counters                                       |
| `GET /api/v1/admin/companies`                    | Paginate company review queue; optional `status` and `search`; 20 per page    |
| `GET /api/v1/admin/companies/{company}`          | Read one company, owner summary, and latest verification cycle                |
| `POST /api/v1/admin/companies/{company}/approve` | Approve a pending company and review record                                   |
| `POST /api/v1/admin/companies/{company}/reject`  | Reject a pending company with a required reason                               |
| `GET /api/v1/admin/jobs`                         | Paginate job queue; optional moderation/lifecycle/search filters; 20 per page |
| `GET /api/v1/admin/jobs/{job}`                   | Read one complete employer job plus company and moderation fields             |
| `POST /api/v1/admin/jobs/{job}/approve`          | Approve a submitted pending job                                               |
| `POST /api/v1/admin/jobs/{job}/reject`           | Reject a pending or approved job and pause it                                 |
| `GET /api/v1/admin/audit-logs`                   | Paginate newest append-only records; optional exact `action`; 30 per page     |

### Overview and queue filters

The overview response is intentionally aggregate-only:

```json
{
  "data": {
    "pending_companies": 2,
    "pending_jobs": 4,
    "verified_companies": 8,
    "approved_jobs": 17,
    "total_users": 31,
    "audit_logs_today": 6
  }
}
```

Company queue `status` is `pending`, `verified`, or `rejected`; `search` is a case-insensitive company-name or
registration-number substring up to 160 characters. Pending companies sort first, then rejected, then verified,
with newest records first within the queue. The admin company resource extends the employer company shape with
`updated_at`, an owner `{ id, name, email }` summary, and `latest_verification` containing `id`, `status`, nullable
submission/review notes, submission/review timestamps, and nullable reviewer `{ id, name }`.

Job queue `status` is the moderation state `pending`, `approved`, or `rejected`; `lifecycle_status` is `draft`,
`published`, `paused`, or `closed`; `search` matches job title or company name and is limited to 160 characters.
Drafts are excluded from the moderation queue until the employer submits them. Pending submitted jobs sort first,
then rejected and approved records, with newest records first. The admin job resource extends the employer job
resource with its public-safe company summary.

### Moderation decisions

Both approval endpoints accept an optional note:

```json
{
  "note": "Reviewed against the fictional demo details."
}
```

`note` is nullable and limited to 5,000 characters. Company approval requires a pending company with a non-empty
registration number; it updates the current pending verification row to `verified`, records the reviewer and review
timestamp/note, and sets the company `verified_at`. Company rejection requires the same pending state and uses a
required `reason` instead:

```json
{
  "reason": "Registration number could not be verified."
}
```

`reason` is limited to 5,000 characters and becomes the review note. Rejected verification records remain history;
the employer must correct and resubmit to create a new pending cycle.

Job approval requires moderation `pending`, lifecycle `published`, and a `verified` company. It records the admin,
timestamp, and optional note; the listing becomes public only if the other public date/expiry rules also pass. Job
rejection accepts moderation `pending` or `approved`, requires the same `reason` payload, stores it as the moderation
note, and sets lifecycle `paused` plus moderation `rejected`, removing an approved listing from public results
immediately. State checks and each matching audit append occur inside the moderation transaction; invalid state
returns field-keyed HTTP `422`.

### Append-only audit resource

The current application has no audit-log create, update, or delete endpoint. Domain workflows append records for:

- `company.verification.submitted`
- `company.verification.resubmitted`
- `company.verification.approved`
- `company.verification.rejected`
- `job.moderation.submitted`
- `job.moderation.reset`
- `job.moderation.approved`
- `job.moderation.rejected`

`GET /api/v1/admin/audit-logs?action=job.moderation.rejected` optionally filters by one exact action string (maximum
120 characters). Each allow-listed resource contains `id`, `action`, short `auditable_type` (`Company` or `Job`),
`auditable_id`, nullable actor `{ id, name, email }`, nullable `metadata`, and `created_at`. Current metadata is
minimal transition context such as `{ "from": "pending", "to": "approved" }`. Audit rows do not collect request IP
addresses, user agents, or derived fingerprints. The feed is admin-only and read-only; append-only application
behavior is not a claim of cryptographic immutability or database-level tamper evidence.

## Candidate profile and private resumes

Candidate profile and collection routes require a Sanctum token plus the `candidate` role:

| Method and path                                        | Implemented behavior                                                    |
| ------------------------------------------------------ | ----------------------------------------------------------------------- |
| `GET /api/v1/candidate/profile`                        | Return the caller's profile or `{ "data": null }`                       |
| `PUT /api/v1/candidate/profile`                        | Create or replace the caller's shared and matching typed profile        |
| `GET /api/v1/candidate/resumes`                        | Return safe metadata, default resume first and then newest              |
| `POST /api/v1/candidate/resumes`                       | Upload one private PDF/DOC/DOCX resume as multipart data; returns `201` |
| `DELETE /api/v1/candidate/resumes/{resume}`            | Delete an owned, unused resume and private object; returns `204`        |
| `POST /api/v1/candidate/resumes/{resume}/download-url` | Mint a five-minute signed capability after `ResumePolicy` authorization |

The URL-generation route is authenticated but intentionally not candidate-role-only: an admin or an employer
member with an application that uses the resume can also pass `ResumePolicy`. Employer application detail already
embeds a newly minted URL, so clients normally do not need the explicit endpoint.

### Upsert a typed profile

```http
PUT /api/v1/candidate/profile HTTP/1.1
Accept: application/json
Authorization: Bearer <token>
Content-Type: application/json

{
  "location_id": 4,
  "profile_type": "both",
  "headline": "Študentka informatike in junior razvijalka",
  "bio": "Zanimajo me dostopne spletne aplikacije.",
  "phone": "+386 40 000 000",
  "student_profile": {
    "school_name": "Fiktivna univerza",
    "study_program": "Računalništvo in informatika",
    "student_status_valid_until": "2027-09-30"
  },
  "career_profile": {
    "current_title": "Junior spletna razvijalka",
    "years_experience": 1,
    "education_level": "Dodiplomski študij v teku",
    "desired_workplace": "hybrid"
  }
}
```

`profile_type` is `student`, `career`, or `both`; it requires exactly the corresponding nested object(s).
Switching type removes an obsolete subtype row in the same transaction. `location_id` is a nullable taxonomy ID,
not free text. `headline` is limited to 160 characters, `bio` to 5,000, and `phone` to 40. The response allow-lists
the same profile fields, an optional location resource, both nullable subtype resources, and timestamps.

### Upload and download a resume

```bash
curl -X POST http://localhost:8080/api/v1/candidate/resumes \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <token>" \
  -F "file=@fictional-resume.pdf" \
  -F "display_name=Glavni življenjepis" \
  -F "is_default=true"
```

The upload must be no larger than 5 MiB. Validation checks both the `pdf`, `doc`, or `docx` extension and an
allow-listed PDF/Microsoft Word/Office Open XML MIME type. A server UUID—not the original filename—forms the private
quarantine path on the configured private disk. The first upload becomes default automatically; explicitly making
another resume default clears the flag on its siblings. The response starts in `pending` scan state and contains only:

```json
{
  "data": {
    "id": 9,
    "display_name": "Glavni življenjepis",
    "original_filename": "fictional-resume.pdf",
    "mime_type": "application/pdf",
    "size_bytes": 48231,
    "is_default": true,
    "erased_at": null,
    "scan_status": "pending",
    "scanned_at": null,
    "created_at": "2026-07-12T12:00:00+00:00",
    "updated_at": "2026-07-12T12:00:00+00:00"
  }
}
```

`scan_status` is `pending`, `clean`, `infected`, or `error`. An encrypted unique `security`-queue job streams the
quarantined object through ClamAV. A clean verdict moves it to a new randomized non-quarantine key; infected and
scanner-error objects remain unavailable and scanner/storage failures fail closed. The scheduler redrives bounded
pending/error scans every ten minutes up to the configured attempt limit. `disk`, private `path`, `sha256`, scan
attempt count, engine, malware signature, and scanner error are never API fields. Metadata failure cleans up the new
object. A resume referenced by any application cannot be deleted and returns field-keyed HTTP `422`; deleting an unused default
resume promotes the newest remaining resume.

Authorized URL creation returns:

```json
{
  "data": {
    "url": "http://localhost:8080/api/v1/resumes/9/download?expires=...&signature=...",
    "expires_at": "2026-07-12T12:05:00+00:00"
  }
}
```

`GET /api/v1/resumes/{resume}/download` requires a valid Laravel signature and is throttled to 30 requests per
minute. It does not require a session because the unexpired signature is the bearer capability. The response is a
private, non-cacheable attachment with `X-Content-Type-Options: nosniff`. Do not log, persist, or forward the signed
URL. Download-URL creation returns `403` until the resume is clean; the signed route independently returns `404` for
a non-clean or missing object. Applying with a pending, infected, or scanner-error resume returns field-keyed `422`.
The `ResumeUploaded` event does not itself mark a file safe; only the persisted clean scan state does.

## Candidate applications

All candidate routes below require a Sanctum token plus the `candidate` role:

| Method and path                                              | Implemented behavior                                                        |
| ------------------------------------------------------------ | --------------------------------------------------------------------------- |
| `POST /api/v1/jobs/{job:slug}/applications`                  | Apply to an accepting job with an owned clean-scanned resume; returns `201` |
| `GET /api/v1/candidate/applications`                         | Paginated newest-first tracking list; 20 per page; optional `job_id` filter |
| `GET /api/v1/candidate/applications/{application}`           | Read an owned application with status history                               |
| `POST /api/v1/candidate/applications/{application}/withdraw` | Withdraw an eligible owned application and append history                   |

Apply payload:

```json
{
  "resume_id": 9,
  "cover_message": "Z veseljem bi predstavila svoje projektne izkušnje."
}
```

`cover_message` is nullable and limited to 10,000 characters. The caller must already have a profile and own the
selected non-deleted resume. The job must be lifecycle `published`, moderation `approved`, owned by a `verified`
company, currently public, unexpired, and—where set—inside the career application deadline. A unique database
constraint plus locked transaction permits only one application per candidate profile and job. Creation writes
both `status: "submitted"` and the initial history row atomically.

Candidate application resources contain `id`, current status, cover message, submitted/withdrawn and model
timestamps, the public job summary, safe resume metadata, and `history` when detail/history was loaded. Employer
internal notes are never included. Candidate history entries expose only `id`, `from_status`, `to_status`, and
`created_at`; the history note and actor are intentionally omitted. Status values are `submitted`, `reviewing`,
`shortlisted`, `interview`, `offer`, `hired`, `rejected`, and `withdrawn`.

Withdrawal accepts an optional `{ "note": "..." }` with a 5,000-character limit. A candidate may withdraw from
`submitted`, `reviewing`, `shortlisted`, `interview`, or `offer`; `hired`, `rejected`, and `withdrawn` are terminal.
The current state, `withdrawn_at`, and history entry update in one locked transaction. Invalid withdrawal returns
field-keyed HTTP `422`.

## Employer applicant pipeline

These routes require a Sanctum token plus an `employer` or `admin` role. A non-admin must belong to the application
job's company:

| Method and path                                            | Implemented behavior                                                           |
| ---------------------------------------------------------- | ------------------------------------------------------------------------------ |
| `GET /api/v1/employer/jobs/{job}/applications`             | Paginated newest-first list, 20 per page; optional application `status` filter |
| `GET /api/v1/employer/applications/{application}`          | Applicant/profile/history/notes plus resume metadata and a fresh signed URL    |
| `PATCH /api/v1/employer/applications/{application}/status` | Perform an allowed locked transition and append history                        |
| `GET /api/v1/employer/applications/{application}/notes`    | Return oldest-first internal notes                                             |
| `POST /api/v1/employer/applications/{application}/notes`   | Add an internal note; returns `201`                                            |

Employer list resources include the job summary, candidate account plus private profile, safe resume metadata,
and current application data. Detail additionally includes status history, internal notes, and resume
`download_url`/`expires_at`. Employer history includes the optional transition note and changing actor's ID/name.
Candidate email/phone and notes therefore remain company-membership-scoped.

Status update payload is `{ "status": "reviewing", "note": "Optional history note" }`; `note` is nullable and
limited to 5,000 characters. Allowed employer transitions are:

| Current       | Allowed next state(s)     |
| ------------- | ------------------------- |
| `submitted`   | `reviewing`, `rejected`   |
| `reviewing`   | `shortlisted`, `rejected` |
| `shortlisted` | `interview`, `rejected`   |
| `interview`   | `offer`, `rejected`       |
| `offer`       | `hired`, `rejected`       |
| `hired`       | None                      |
| `rejected`    | None                      |
| `withdrawn`   | None                      |

Current status and history update in one locked transaction. Unsupported transitions return field-keyed HTTP
`422`. Internal-note creation accepts `{ "body": "..." }` up to 10,000 characters. Notes include only their body,
timestamps, and the author ID/name and are never candidate-facing. After a successful employer transition, an
encrypted queued `ApplicationStatusChangedNotification` sends mail plus an in-app database notification to the
candidate on the `notifications` queue. Its allow-listed database payload identifies the event, application, job,
new status, title, and message; it does not expose the employer's optional internal history note. Application
messages use the separately authorized conversation routes below and produce their own distinct notification type.

## Messaging, reports, analytics, and platform operations

The following operational routes are implemented and included in the OpenAPI parity gate:

| Route                                       | Contract                                                                                                                |
| ------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------- |
| `GET /applications/{application}/messages`  | Candidate or company member lists an authorized application conversation, 50 per page; received unread rows become read |
| `POST /applications/{application}/messages` | Send 1–2,000 trimmed characters on an active authorized application and notify the opposite side                        |
| `POST /reports`                             | File one active report per reporter/target/category for `job`, `company`, or authorized `application` targets           |
| `GET /employer/jobs/{job}/analytics`        | Owned 7–365 day views, applications, conversion, status breakdown, and daily series; default 30 days                    |
| `POST /employer/jobs/{job}/duplicate`       | Deep-copy an owned typed job, details, and skills into a new pending draft                                              |
| `GET /platform-settings`                    | Public allow-list only (`support_email` and maintenance banner when configured)                                         |
| `GET /admin/reports`                        | Paginate reports; optional status and target-type filters                                                               |
| `PATCH /admin/reports/{report}`             | Move an open report to reviewing/resolved/dismissed; closed reports are immutable                                       |
| `GET /admin/users`                          | Paginate users with search, role, and suspension filters                                                                |
| `POST /admin/users/{user}/suspension`       | Suspend a non-admin with a reason, revoke tokens, and remove sessions                                                   |
| `DELETE /admin/users/{user}/suspension`     | Lift a suspension and audit the action                                                                                  |
| `POST /admin/taxonomy/{type}`               | Create a category, location, or skill using normalized unique name/slug rules                                           |
| `PATCH /admin/taxonomy/{type}/{id}`         | Partially update an allow-listed taxonomy row and invalidate its public cache                                           |
| `GET /admin/settings`                       | List all allow-listed platform settings for administration                                                              |
| `PATCH /admin/settings/{key}`               | Update only a configured key through its key-specific validation rules and cache invalidation                           |
| `GET /admin/system`                         | Minimized PostgreSQL, Redis, Elasticsearch, queue, and outbox status without credentials or payloads                    |
| `GET /admin/system/failed-jobs`             | Paginated minimized failed-job metadata; queue payloads and exception bodies are not exposed                            |

Messaging and report creation require a verified, active bearer-token account and share the 30/minute boundary.
All admin routes require the exact admin role and the shared 60/minute admin boundary. A suspended account receives
HTTP `423` with `code: account_suspended` at login and authenticated API boundaries. These operator APIs still need
an owned production escalation/on-call process; their presence is not evidence that one exists.

## Idempotency and concurrency

- **Implemented:** company/job creation and job detail/skill updates use database transactions.
- **Implemented:** publish, pause, and close validate the current state; repeating an already-completed state action
  returns the resource without creating another transition.
- **Implemented:** a unique candidate-profile/job key, row locks, and an ownership check prevent duplicate or
  cross-candidate applications.
- **Implemented:** application creation, employer transitions, and candidate withdrawal append history in the same
  transaction as the current-state write.
- **Implemented:** company submissions/resubmissions and admin review decisions lock the governing records, preserve
  verification cycles, and append their audit entry in the same transaction.
- **Implemented:** publishing/re-publishing a job or updating a published approved listing resets moderation to
  pending; admin job approval/rejection uses locked state checks and appends the audit entry atomically.
- **Implemented:** hourly expiration rechecks each due job under a row lock, closes it and appends its null-actor
  audit in one transaction; `expired_at` prevents duplicate processing.
- **Implemented:** owner invitation creation serializes per company, hashes the token, enforces one active
  company/address key, and appends its audit in the same transaction. Acceptance locks both invitation and company,
  relies on the unique membership key, and is idempotent for the same recipient.
- **Implemented:** a job or resume referenced by an application cannot be deleted through its API; the database
  foreign keys also restrict parent deletion.
- **Implemented:** saved-job writes are idempotent and the database uniquely constrains each candidate/job pair.
- **Implemented:** one unique queued delivery per alert plus the unique alert/job match ledger protects concurrent
  alert scans; delivery jobs are dispatched after commit and recheck due/active/verified/unchanged state before send.
- **Planned:** optimistic concurrency (`updated_at`/ETag) for simultaneous employer/admin edits.
- **Planned:** use idempotency keys for retried side-effecting integrations where duplicates matter.
- **Implemented:** job/company/application mutations record domain events in the same PostgreSQL transaction; the
  scheduled outbox publisher reserves rows, confirms RabbitMQ publication, and applies bounded retry backoff.
- **Implemented:** job observers dispatch unique after-commit `search` queue jobs; the Elasticsearch projection is
  idempotently upserted/deleted and can be rebuilt from PostgreSQL with `php artisan jobs:search-rebuild`.

## Candidate privacy controls

All routes require a verified candidate bearer token. `GET /candidate/privacy/requests` lists the caller's request
history. `GET /candidate/privacy/export` returns a non-cacheable JSON export and records a completed export request.

`POST /candidate/privacy/restriction` and `DELETE /candidate/privacy/restriction` require the current password.
Restriction returns HTTP `423` with code `processing_restricted` for profile writes, resume uploads, applications,
saved-job creation, and alert creation/update while preserving reads and the ability to resume processing.

`DELETE /candidate/privacy/account` requires the current password, literal confirmation `DELETE`, and
`acknowledge_retained_history: true`. It revokes tokens/sessions, removes preference and notification data, erases
private resume bytes, clears candidate/profile free text, anonymizes the account, redacts candidate-supplied
application history while preserving necessary relational history, and records an auditable privacy request. The
file staging step is restored if database anonymization fails; a scheduled cleanup handles abandoned staging files.
These controls do not replace an operator-approved legal-hold, backup-aging, processor, or response-deadline process.

`GET /admin/privacy-requests` gives administrators a read-only, paginated oversight view across request lifecycle
records. It validates `type`, `status`, `candidate_id`, date-range, page, and page-size filters; returns only the
existing request lifecycle plus minimized candidate identity; and never exposes the internal active key. Candidate
and employer roles are denied. Assignment, legal holds, deadline management, and status mutation remain outside
this endpoint until the owner and legal reviewer approve a case-management policy.

## Remaining adjacent workflows

Accepted company-member removal/suspension and role/owner transfer, richer failed-job/operator UI, privileged
re-authentication, and complete operator/legal privacy-case mutation/hold management are **planned**. Extension/MIME/size
validation is only the upload gate; the separately persisted clean ClamAV verdict is the availability gate.
Alert-match, message, and application-status notifications remain distinct event types, and the implemented privacy
APIs and audit feed do not replace an operator-owned legal response workflow.

## Rate limits and observability

The exact implemented route-level throttles are:

| Boundary                                                                 | Limit                         |
| ------------------------------------------------------------------------ | ----------------------------- |
| `POST /auth/register`, `/auth/login`, `/auth/forgot-password`            | 5 requests per minute         |
| `POST /auth/reset-password`                                              | 10 requests per minute        |
| Signed `GET /auth/email/verify/{id}/{hash}`                              | 6 requests per minute         |
| Authenticated `POST /auth/email/verification-notification`               | 6 requests per minute         |
| Signed `GET /resumes/{resume}/download`                                  | 30 requests per minute        |
| Public `POST /company-invitations/preview`                               | 20 requests per minute        |
| Authenticated employer `POST /company-invitations/accept`                | 10 requests per minute        |
| Team `GET`, invitation `POST`, invitation `DELETE`                       | 60, 5, and 30 per minute      |
| Public `GET /jobs` search/listing collection                             | 60 requests per minute per IP |
| Resume upload / authorized download-URL creation                         | 5 / 30 per minute per user    |
| Candidate apply/withdraw operations                                      | 20 requests per minute        |
| Employer company/job/status/application writes                           | 60 requests per minute        |
| Employer application-note writes                                         | 30 requests per minute        |
| Application messages and authenticated report submission                 | Shared 30 requests per minute |
| All saved-job, job-alert, and candidate-notification routes listed above | Shared 60 requests per minute |
| Privacy export/restriction/resumption                                    | 5 requests per hour per user  |
| Candidate account erasure                                                | 2 requests per day per user   |
| Entire `/admin` route group                                              | Shared 60 requests per minute |

The authenticated risk-based limiters also apply broader per-IP ceilings to reduce multi-account abuse. Responses
should carry a request/correlation ID
that is also present in structured server logs. Logs must exclude passwords, cookies, authorization headers, CV
contents, signed URLs, cover messages, alert keywords, notification bodies, notes, and unnecessary personal data.

## Compatibility and documentation

- Additive response fields are allowed within a version; clients should ignore unknown fields.
- Removing/renaming fields or changing semantics requires a version or a documented migration window.
- The reviewed source is [openapi.json](openapi.json). CI validates its OpenAPI 3.1 structure, internal references,
  operation IDs, signed/auth/error documentation, and exact method/path parity with Laravel routes. Change the
  contract and this narrative together.
- Keep authentication, validation, pagination, errors, and privacy-sensitive fields covered by feature tests.
