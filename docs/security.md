# Security and privacy

DeloHub SI is designed to handle identity data, CVs, candidate profiles, applications, saved jobs, alert
preferences, in-app/email notifications, employer notes, and audit records. These are security- and
privacy-sensitive even in a portfolio environment. This document records the required posture; it is not a claim
that every control is implemented and it is not legal advice.

The implemented application stores accounts, employer-owned companies/jobs, private candidate profiles and resume
files, applications and status history, employer internal notes, application messages, abuse reports, company
verification cycles, job moderation decisions, candidate bookmarks/alerts/database notifications, privacy-request
records, platform settings, and append-only audit records. Policies scope candidates to their own records, employers
to their company memberships, application participants to their messages, and moderation/operations endpoints to
the admin role. Redis backs versioned public-taxonomy caching and queued alert delivery; PostgreSQL remains the
durable authority. The application also stores hashed company-manager invitations, encrypts their queued mail
payload, automatically closes and audits past-due listings, publishes minimized lifecycle events through a
transactional outbox, and exposes guarded account suspension, taxonomy, settings, and system-health operations.
Hosted-environment controls called out below still require operator configuration and verification. Local demo
records are fictional and must not be treated as a safe substitute for production controls.

## Regulatory posture

Any real operator must assess its obligations under the EU General Data Protection Regulation (GDPR), Slovenia's
ZVOP-2, employment law, electronic communications rules, and any rules governing employment intermediaries or
student work. The operator—not this repository—must determine purposes, controller/processor roles, lawful bases,
notices, retention, contracts, international transfers, and whether a data protection impact assessment is needed.

As reviewed on 12 July 2026, Slovenia's official legal register lists ZVOP-2 as effective from 26 January 2023 and
shows later amendments in 2025 and 2026. Implementers must check the current consolidated text instead of relying
on the original 2022 publication or this summary.

DeloHub SI must not claim to issue official student-work referrals or operate as a licensed intermediary without
the required authorization and verified legal basis.

## Delivery status

Use this table in reviews so design intent is not confused with shipped protection.

| Control area      | Implemented/current boundary                                                                                                                                                                                                  | Before real personal data                                                                                                |
| ----------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------ |
| Authentication    | Expiring Sanctum bearer tokens, current/all-device revocation, daily pruning, strong passwords, and verified-email role boundaries                                                                                            | Add token abilities, reset flow, abuse monitoring, optional privileged-user MFA                                          |
| Authorization     | Role middleware, owner/company/application policies, owner-only pending invitations, and explicit admin operations                                                                                                            | Accepted-member suspension/removal, role/owner transfer, and admin re-authentication/step-up controls                    |
| Transport/session | Explicit bearer-token API; five-minute signed resume capability URLs; trusted forwarded IP/host/port/proto handling behind internal Nginx                                                                                        | HTTPS/HSTS, safe token/capability handling, upstream proxy header-overwrite and production CORS review                   |
| Files             | Random private S3-compatible paths; PDF/DOC/DOCX extension and detected-MIME validation; 5 MiB limit; fail-closed ClamAV quarantine; clean-only application/download gates                                                    | Production object encryption/IAM/retention validation, scanner isolation/monitoring, and recurring clean/EICAR exercises |
| Privacy requests  | Versioned policy acceptance; candidate JSON export, processing restriction/resumption, request ledger, and guarded account anonymization                                                                                      | Operator case deadlines, legal holds, processor coordination, backup aging, and reviewed correction workflow             |
| Retention         | Erasure removes resume bytes/preferences and anonymizes retained application history; abandoned file staging is cleaned; confirmed outbox events are pruned after a configurable 30 days while unpublished/failed rows remain | Approved schedules for alerts, notifications, applications, audit rows, backups, and deletion evidence                   |
| Audit/monitoring  | Transactional histories plus minimized moderation, expiration, invitation, and privacy audit records; operational runbooks                                                                                                    | Tamper evidence, approved retention, owned monitoring/alerting, and recurring restore/incident exercises                 |
| Async delivery    | Redis worker/scheduler, after-commit jobs, durable match ledger, transactional domain outbox, confirmed RabbitMQ publish with backoff                                                                                         | Queue/SMTP/broker monitoring, dead-letter operations, exactly-once-safe UX, and provider review/preferences              |
| Dependencies      | Locked dependencies, pinned CI actions, secret scan, image build/runtime gate, Trivy scan, SBOM/provenance configuration                                                                                                      | Operator patch SLA, digest update process, signed releases, and deployed artifact policy                                 |

The implemented admin API covers reports, non-admin account suspension/restoration, taxonomy management, allow-listed
platform settings, minimized system status, and a redacted failed-job listing in addition to moderation and audit
operations. Application-participant messaging and fail-closed resume malware scanning are also implemented.
Employer status transitions also enqueue encrypted candidate mail/database notifications after commit. Accepted-member
removal/suspension, role/owner transfer, privileged re-authentication, and complete operator/legal privacy-case
management remain **planned**. The API must not be described as an unrestricted operator console or raw
data-access surface.

Seed and demo data must always be fictional. Demo credentials are local-only, intentionally non-secret values and
must never be enabled or reused in production. The demo candidate has profile metadata, one saved job, one active
daily alert with a future `next_run_at`, a trusted synthetic clean resume, and one reviewing application with status
history and two messages. The seed also creates an open abuse report and three days of job metrics; it does not
dispatch mail or fabricate an in-app notification. The demo admin, verification decisions, approved jobs, resume,
application, messages, report, and metrics are all fictional. Do not upload a real CV or verification evidence to
local, CI, staging, screenshots, fixtures, or issue reports.

## Data inventory and default classification

| Data                                   | Classification                          | Default handling                                                                             |
| -------------------------------------- | --------------------------------------- | -------------------------------------------------------------------------------------------- |
| Public job and approved company fields | Public                                  | Moderated; escape on output; retain publication history as justified                         |
| Account email and contact details      | Personal/confidential                   | Restricted access; never log credentials or full session data                                |
| Candidate profile and application      | Personal/confidential                   | Candidate plus authorized company members; private by default                                |
| CV and cover material                  | Highly sensitive document               | Private encrypted storage; explicit authorization and expiring download                      |
| Resume scan verdict/signature/error    | Restricted security metadata            | Internal scanner/operations scope; expose only safe status/time; minimize retention/logging  |
| Employer internal notes                | Confidential; may contain personal data | Employer-team scope; never shown to candidates unless policy/legal process requires          |
| Saved jobs and alert criteria          | Personal/confidential preference data   | Candidate-owner scope; minimize criteria; delete on request subject to approved policy       |
| Alert database/email notifications     | Personal/confidential communication     | Candidate-owner/mailbox scope; minimize job summaries and define retention/read-state policy |
| Verification submissions/review notes  | Confidential; may contain personal data | Employer-member/admin scope; expose only the latest cycle to employer APIs                   |
| Company invitation email/status        | Personal/confidential                   | Team-member scope; masked in token preview; raw token never stored or returned               |
| Audit/security events                  | Restricted                              | Append-oriented, access-controlled, minimized, integrity monitored                           |
| Aggregated analytics                   | Internal                                | Aggregate or anonymize; prevent small-cohort re-identification                               |
| Redis taxonomy cache                   | Public derived data                     | Versioned six-hour keys; never cache candidate-specific responses under shared keys          |

Special-category data should not be requested. Because candidates can still include it in free text or documents,
access and retention controls must assume that unexpected sensitive content may be present.

## Privacy principles

### Transparency and lawful processing

- Present a layered privacy notice in Slovenian and English before collecting candidate or verification data.
- Record the notice/version shown and the processing context. Record consent only when consent is actually the
  chosen lawful basis; do not use a single blanket checkbox for unrelated processing.
- Separate necessary application processing from optional alerts, analytics, and marketing choices.
- Make withdrawal as easy as opt-in where consent is used, without pretending withdrawal erases processing that
  has another valid basis or retention duty.

### Data minimization and purpose limitation

- Collect only fields needed for the stated student/career workflow.
- Keep candidate profiles non-public by default and avoid indexing them in public search.
- Avoid storing government identifiers, bank details, health information, or referral documents unless a reviewed
  feature has a clear necessity and legal basis.
- Restrict employer exports and bulk access; prevent using applications as an unrelated talent database by default.

### Data-subject rights

Verified candidates can now download a scoped JSON export, restrict/resume selected processing with current-password
confirmation, review their privacy-request history, and request account anonymization with current-password plus
explicit retained-history acknowledgement. Erasure revokes active tokens/sessions, removes preference/notification
data and private resume bytes, redacts candidate-supplied application text, anonymizes direct identifiers, records
the result, and preserves relational application history. Restriction blocks new profile/resume/application/saved-job/
alert processing while leaving reads and resumption available.

Before real use, the operator still needs an owned case workflow for deadlines, correction, objections, identity
exceptions, rejection/appeal reasons, legal holds, backup aging, derived-index verification, and third-party processor
coordination. Export currently relies on the verified bearer session rather than an additional password challenge;
that risk must be reviewed alongside the final browser token strategy.

Deletion is not equivalent to deleting a user row. The implementation must distinguish removable data, records
that require temporary restricted retention, security/audit evidence, backups, and information owned by another
party. Legal holds and rejected requests need a documented, access-controlled reason.

## Retention framework

Final periods require operator/legal approval and must be configurable. The values below are design placeholders,
not legal conclusions.

| Record                            | Trigger                           | Placeholder behavior                                                                 |
| --------------------------------- | --------------------------------- | ------------------------------------------------------------------------------------ |
| Unverified account                | Registration without verification | Remind, then delete after a short configurable period                                |
| Closed job application            | Closure/withdrawal/rejection      | Restrict, then delete or anonymize after an approved period                          |
| CV no longer attached or selected | User removal/replacement          | Remove promptly unless needed for an active application and disclosed basis          |
| Saved job / job alert             | User deletion or alert removal    | Account erasure removes these; otherwise apply an approved short retention schedule  |
| Alert match / notification        | Delivery and read-state age       | Expire on an approved short schedule; keep only delivery evidence that is necessary  |
| Company verification submission   | Verification decision             | Remove excess evidence promptly; retain justified minimal decision metadata          |
| Security/audit event              | Event creation                    | Retain for a defined security window with restricted access                          |
| Backups                           | Backup creation                   | Rotate on schedule; expired personal data ages out and is not restored into live use |

Every additional retention job should be idempotent, observable, tested in dry-run mode, and able to honor
restrictions or legal holds. The implemented erasure-staging cleanup is a narrow safety cleanup, not the final
business-record retention schedule.

## Authentication and sessions

- Use Laravel's password hashing and framework authentication primitives; never invent password crypto.
- The current API issues Sanctum bearer tokens. Hash them at rest, send them only in the `Authorization` header, and
  revoke the current token on logout or every account token through the explicit all-device endpoint. Tokens have
  an explicit configurable seven-day expiry by default; the scheduler prunes expired rows daily.
- Keep token persistence and lifetime minimal. Never place a bearer token in a URL, log, analytics event, or
  source-controlled configuration. Avoid long-lived JavaScript-readable browser storage.
- Before production, formally choose between hardened bearer-token handling and Sanctum's stateful HTTP-only
  cookie mode. If cookies are adopted, configure CSRF, `Secure`, `HttpOnly`, `SameSite`, domains, and CORS together.
- Rate limit login, registration, verification, password-reset, and token creation by both account signal and IP,
  with care for shared networks and account enumeration.
- Redis-backed IP rate-limit buckets are short-lived abuse controls. They are not copied into audit, policy,
  session, or analytics records; database-session request identifiers are deliberately unsupported.
- Require re-authentication or step-up authentication for password/email changes, exports, destructive account
  actions, and high-risk administrator operations.
- Never place credentials, access tokens, session cookies, or reset secrets in URL paths/query strings or logs.
  Password-reset mail uses a fragment that is not sent in HTTP requests or referrers, and the SPA removes it from
  the address bar after copying the one-time value into memory.

## Authorization

Authorization is enforced by Laravel middleware, policies, and domain services on every request and queued action.
Frontend route guards only improve navigation.

- Default deny.
- Scope employer access through `company_members` records and specific policies. Pending invitation state is
  separate and grants no access. The current schema does not yet model accepted-member suspension/removal or role
  and ownership transfer.
- Keep administrator capabilities explicit. The dedicated `/admin` surface covers overview, company/job moderation,
  the audit feed, reports, non-admin account suspension/restoration, taxonomy records, allow-listed platform settings,
  minimized system status, and a redacted failed-job listing. Admins can also pass selected employer/admin policies,
  so the role is privileged and needs negative tests. It does not provide unrestricted raw-model, queue-payload, or
  exception serialization.
- Prevent insecure direct-object references by authorizing the loaded resource, not only its ID format.
- Protect application notes and messages separately; only the candidate and authorized employer-company members for
  the active application may read or create its messages. A user who can view an unrelated job cannot view its
  applicants or conversations.
- Keep candidate application responses separate from employer resources so internal notes and candidate contact
  details cannot leak through accidental serialization. Candidate status history also omits the transition note
  and changing actor; the employer detail resource includes them only after company-membership authorization.
- Saved-job lists/status checks must suppress no-longer-public jobs; alert and database-notification lookups must
  always derive ownership from the authenticated user rather than trusting an input user ID.
- Idempotent saved-job deletion resolves only through the caller's saved rows and returns a uniform `204` for
  absent, hidden, soft-deleted, or never-saved slugs so it cannot become a private-job existence oracle.
- Continue adding negative tests for candidate ownership, notification/alert cross-user IDs, employer cross-company
  access, resume references, and future suspended memberships.
- Treat the `manager` invitation as a broad company-data grant: an accepted manager receives the existing access to
  jobs, applicants, applicant CVs, and internal notes. Only owners can create or revoke pending invitations;
  administrators are intentionally excluded from the team routes despite their override in other company policies.

The implemented public job query allow-lists filters and exposes only published, approved, verified-company,
visibility-due, non-expired jobs. Candidate routes require a Sanctum token, verified email, and the candidate role and derive
ownership from `candidate_profiles.user_id` or the authenticated `users.id`, depending on the aggregate. The 10
saved-job, alert, and notification routes additionally share a 60-request-per-minute throttle. Alert creation and
reactivation require a verified email address; this reduces misdirected mail but is not consent or a substitute for
delivery preferences. Employer routes require verified email plus an employer/admin role and authorize through the
target job's company membership. Resume-download URL creation authorizes the candidate owner or an employer member
whose job has an application using that resume; administrators have no blanket CV-download bypass.
The resulting URL expires after five minutes and its signature—not a session—is the download capability. Public job
resources expose only a limited company summary and never moderation notes. Public discovery and applying also
require job moderation `approved`, company verification `verified`, and internal `publicly_available_at <= now()`.
Admin routes require Sanctum, the exact
`admin` role, and a shared 60-request-per-minute throttle; candidate/employer tokens receive `403` and cannot read
review queues or the audit feed.

Company invitation preview is public but requires a 256-bit random token in a validated JSON body and returns only
a company summary plus masked address/status. Creation requires an owner with a verified email and a verified
company; acceptance requires a verified matching employer and rechecks the company under lock. The token is SHA-256 hashed in
PostgreSQL, never returned by the API, placed in a browser fragment rather than an HTTP query, and moved into
tab-scoped session storage before the SPA clears browser history. Rate limits cover preview, acceptance, team read,
create, and revoke separately. Tokens must still be treated as bearer credentials in mailboxes and browser memory.

### Moderation boundary

- New jobs start moderation `pending`. Employer publication/re-publication submits them for review but does not make
  them public; a published approved listing reset by an accepted mutable-field update is hidden immediately.
- `publicly_available_at` is the internal visibility event: the last required approval/publication/company gate sets
  it, and moderation reset, pause, close, or rejection clears it. Public APIs do not serialize the timestamp; alerts
  use it to avoid treating an employer's older `published_at` as the moment a listing became visible.
- `jobs:expire` runs hourly under one-server/no-overlap scheduler locks and rechecks rows under a database lock.
  Published or paused listings remain active through `expires_at`; on the next date they become `closed`, lose
  `publicly_available_at`, receive `expired_at`, and append one null-actor `job.expired` audit. The current business
  date follows the application's UTC timezone and must be reviewed before a Slovenian production launch.
- The additive migration marks listings that were already published as approved so deployment does not unexpectedly
  remove the existing catalog. That grandfathering is a rollout decision, not evidence that an admin re-reviewed
  those records.
- Admin job approval requires pending moderation, lifecycle `published`, and a verified company. Rejection requires a
  reason, forces lifecycle `paused`, and removes even a previously approved listing from public results.
- Company approval/rejection can review only `pending`. A rejected decision remains in its verification row;
  employer resubmission creates a new pending row, keeping prior review notes and timestamps as history.
- Public and candidate resources do not serialize company review notes, job moderation notes, moderator identity, or
  audit records. Employer company/job resources receive the latest decision needed to correct and resubmit; full
  moderation queues and audit reads remain admin-only.

## CV and file safety

The current resume workflow implements a deliberately narrow private-file boundary:

- Local Compose uses a private S3-compatible MinIO bucket; production Compose requires `RESUME_DISK=s3`, explicit
  bucket credentials, and a private reachable ClamAV service. Native backend setup may use the private local disk.
- Laravel first writes bytes under a server-generated `.quarantine/resumes/{candidate_profile_id}/{uuid}.{extension}`
  key. A clean verdict moves the object to a separately randomized `resumes/{candidate_profile_id}/...` key.
- Upload validation requires a file no larger than 5 MiB and checks both the `pdf`/`doc`/`docx` extension and the
  allow-listed PDF, Microsoft Word, or Office Open XML MIME type.
- PostgreSQL stores display/original names, disk/path, MIME type, byte size, SHA-256, default flag, scan state,
  attempts, quarantine/scanned timestamps, engine, bounded signature/error details, and record timestamps. API
  resources expose safe display metadata plus only `scan_status` and `scanned_at`; storage coordinates, digest,
  engine, malware signature, and scanner error never leave the API.
- An encrypted, unique, after-commit `ScanResume` job streams the object through ClamAV `INSTREAM` on the Redis
  `security` queue. It has a 60-second timeout, three attempts with bounded backoff, and never parses document content
  in the web process. The scheduler dispatches up to 100 pending/retryable scans every ten minutes, with a configurable
  maximum of six recorded attempts.
- `pending` and scanner `error` states remain quarantined and unavailable. `infected` is terminal and remains
  quarantined with a bounded internal signature. Only `clean` objects leave quarantine. Scanner/network/storage
  failures fail closed and are retried rather than releasing the file.
- A failed metadata transaction removes the newly written object. Deleting an unused resume removes its private
  object and soft-deletes metadata; resumes referenced by applications cannot be deleted through the API.
- Authorized URL creation is forbidden until the resume is `clean`, then returns a five-minute signed URL. The raw
  signed download also rechecks clean state and object existence, is throttled, and sends the original filename as
  the attachment name without revealing the storage path. Application creation rejects any non-clean resume.

A signed URL is a bearer capability: anyone who obtains it can download that one file until expiry. It must travel
only over HTTPS and must not appear in logs, analytics, referrers, screenshots, chat, or support tickets.

The repository includes clean, infected, scanner-failure, bounded-redrive, and live clean/EICAR scanner checks. This
does not prove a hosted object store or scanner is operated safely. Before real documents, validate bucket encryption,
versioning/retention, least-privilege IAM, access logging, lifecycle/deletion behavior, ClamAV signature freshness,
private network exposure, capacity, alerting, and recovery. Run `php artisan resumes:storage-check`,
`php artisan resumes:scanner-check`, and its `--eicar`
variant after deployment without using a real CV.

## Application and API controls

- Validate input with explicit request objects and allow-list mass-assignable fields.
- Parameterize queries through Eloquent/query builder; review any raw SQL.
- Escape untrusted content by default in Vue. If rich text is introduced, sanitize it server-side with a maintained
  allow-list and test stored XSS payloads.
- Use CSRF protection for stateful browser requests and narrowly configured CORS for known origins.
- Current route limits are: shared 5/minute for register/login; 6/minute for each verification route; 30/minute for
  signed resume bytes; 60/minute per IP for public job search; 5/minute for CV upload; 30/minute for download-URL
  creation; 20/minute for candidate apply/withdraw; 60/minute for employer mutations; 30/minute for note writes;
  shared 30/minute for application messaging and report submission; shared 60/minute for all 10 candidate discovery
  routes and the admin group; and invitation-specific limits of 20/minute for preview, 10/minute for acceptance,
  60/minute for team read, 5/minute for creation, and 30/minute for revocation. Privacy export/restriction actions
  permit 5/hour per user and 20/hour per IP; erasure permits 2/day per user and 5/day per IP. Authenticated named
  limiters also enforce broader per-IP ceilings.
- Do not expose stack traces or database details outside local development.
- Keep the implemented multi-table job writes transactional and publication transitions state-checked.
  Application creation, employer status changes, and candidate withdrawal already update current status and append
  history in one transaction. Message creation persists the authorized message before dispatching its notification;
  preserve these atomicity and after-commit boundaries as delivery channels evolve.
- Keep company/job moderation state changes and their audit append in the same locked transaction. Never publish or
  accept an application by checking lifecycle state without also checking moderation approval and company
  verification.
- Validate webhook signatures and replay windows before adding third-party integrations.

## Cache, queue, and notification boundary

- Only the public category/location/skill arrays use application-level caching. Compose stores them in Redis for six
  hours under versioned `taxonomies:{categories|locations|skills}:v1` keys. PostgreSQL stays authoritative; successful
  admin taxonomy creates and updates invalidate the exact affected key after commit. Never place candidate-specific
  data in these shared public keys.
- `job-alerts:dispatch` runs every minute with one-server and no-overlap scheduler locks; the overlap mutex expires
  after 10 minutes so a crashed scheduler cannot suppress dispatch for a full day. It selects only active, due
  alerts with verified owners, chunks IDs by 100, and puts ID-only jobs on the Redis `notifications` queue. Queue
  payload minimization reduces exposure but does not make Redis public-safe; require authentication, private
  networking, least privilege, encryption where appropriate, and bounded persistence/backup decisions.
- `DeliverJobAlert` runs after commit, is unique by alert ID through completion/final failure, retries at most three
  times with bounded backoff, and rechecks that mutable alert state is due, active, verified, and unchanged before
  sending. A terminal failure defers a still-due alert to its next daily/weekly run instead of allowing a fresh retry
  cycle every minute. The database uniquely constrains each alert/job match and the worker inserts ledgers
  idempotently.
- Matching begins at alert creation, considers only currently public jobs through the worker's execution window,
  excludes durable prior matches, and caps each delivery at 20. This prevents a new alert from emailing the whole
  old catalog and bounds message/database payload size.
- The queued job calls synchronous channels in `mail`, then `database` order. Delivery state and match rows are
  committed after both channels return. A process/database failure after SMTP succeeds can therefore resend email
  on retry; uniqueness and the match constraint prevent concurrent duplicate work/rows but do not provide exactly
  once mail. Monitor retries/failures and make repeated alerts recognizable and safe.
- Database notifications contain the alert name, match counts, and public job summaries and are personal records
  even though the jobs themselves are public. The read endpoint scopes by the caller's notification relation.
  Do not log SMTP bodies, alert names/keywords, notification payloads, or recipient addresses unnecessarily.
- Verified email is required to create or reactivate an alert. The UI also needs clear alert controls and any
  legally required preference/unsubscribe mechanism before real delivery; email verification alone is not a lawful
  basis or durable consent record.
- Company invitation mail is queued only after the invitation transaction commits and uses Laravel queue encryption
  because the job temporarily carries the raw token. PostgreSQL stores only the hash and a non-PII active-key hash;
  audit context stores invitation/member IDs and role, not the address or token. Redis still requires private
  networking, authentication, least privilege, and retention controls. There is no durable mail outbox or resend
  endpoint: if enqueue fails after commit, the owner must revoke and recreate the invitation.
- Resume scans use encrypted ID-only jobs on the dedicated `security` queue. Monitor pending/error scan age, exhausted
  attempts, worker failures, ClamAV reachability/signature age, and quarantine growth without logging filenames,
  object keys, signatures tied to identities, scanner errors containing infrastructure details, or document bytes.

## Secrets and environments

- Commit examples only; keep real values in an approved secret manager or deployment environment.
- Treat all `VITE_*` variables as public browser configuration.
- Use separate credentials for local, CI, staging, and production, with least privilege and rotation.
- Never copy production databases, CVs, or access tokens into development.
- Keep automated tests isolated from every persistent database. The committed PHPUnit bootstrap overrides Docker
  variables to SQLite `:memory:`, and the base test case refuses to start unless that boundary is active.
- Disable `APP_DEBUG` outside local development and restrict operational dashboards such as queue, Mailpit, or
  RabbitMQ management interfaces from public access.
- Monitor the `backend-worker` and `backend-scheduler` as separate processes. Their Compose entrypoints deliberately
  disable dependency installation, migration, and seeding; deployment orchestration must keep that single-writer
  startup boundary and restart workers after code/config changes.
- Rotate any secret immediately if it appears in Git history, logs, screenshots, chat, or CI artifacts.

## Logging, audit, and incident readiness

Operational logs should be structured and carry a correlation ID, but exclude passwords, secrets, authorization
headers, cookies, CV content, full cover messages, and unnecessary contact fields. The bundled Nginx access format
also excludes client IP addresses, forwarded IP addresses, user agents, referrers, and query strings; it retains only
the timestamp, method, path, protocol, response status/size, and duration. Audit logs are a separate product record,
not a copy of operational logs.

Production Redis receives its secret through the deployment environment, writes a mode-`0600` runtime configuration
on tmpfs, unsets the password before `redis-server` starts, and keeps the secret out of server and health-check
command arguments. The checked-in Redis configuration contains no credential.

The implemented moderation audit service appends records for company submission/resubmission/approval/rejection and
job submission/reset/approval/rejection, automatic expiration, and company invitation create/revoke/accept. Each
row stores a nullable actor, action, polymorphic target type/ID, nullable minimal JSON context, and creation
timestamp. Request IP addresses, user agents, and derived fingerprints are not stored on audit or policy-acceptance
records. Current context is limited to state transitions such as `from`/`to`; reasons and free-text review notes stay
on the governed company-verification or job record rather than being duplicated into audit metadata.

Only `GET /api/v1/admin/audit-logs` exposes audit data. It is admin-role protected, shares the admin throttle,
supports an exact action filter, and returns only the record ID, action, short target type/ID, actor ID/name/email,
minimal context as `metadata`, and timestamp. No API route creates, updates, or deletes arbitrary audit rows;
workflow services append inside the same transaction as the governed change.

This is append-only application/API behavior, not database immutability, cryptographic chaining, or complete audit
coverage. Before production, add tamper evidence/integrity monitoring, approved retention and access review,
correlation/outcome conventions, and coverage for role/membership changes, suspensions, privileged file access, and
privacy-request results. Audit records are not a justification to retain unlimited personal data.

Before production, define incident ownership, triage, evidence preservation, containment, credential rotation,
processor communication, restoration, and GDPR/ZVOP-2 breach-assessment/escalation steps. Run a restore test and a
tabletop exercise; a backup that has not been restored is unverified.

## Review checklist before handling real users

- [ ] Threat model reviewed for candidate, employer, administrator, file, and asynchronous trust boundaries
- [ ] Production HTTPS, proxy, Sanctum token persistence/revocation, CORS, and applicable cookie/CSRF settings tested
- [ ] Authorization matrix covered by negative feature tests
- [ ] Redis cache/queue isolation, cache invalidation, unique locks, scheduler overlap, retries, and failed jobs tested
- [ ] Mail provider, sender identity, preference/unsubscribe behavior, retry duplicates, and notification retention reviewed
- [ ] Private upload quarantine, scan, access, expiry, and deletion tested
- [ ] Data inventory, purposes, lawful bases, notices, processors, transfers, and retention approved
- [ ] Access/export/correction/restriction/deletion workflows tested end to end
- [ ] Admin actions, privacy requests, and sensitive file access are auditable
- [ ] Logs and error tracking checked for personal data and secrets
- [ ] Dependency, container, and application scans triaged
- [ ] Backup, restore, monitoring, incident, and credential-rotation procedures exercised
- [ ] Demo/staging data proven fictional and environment access restricted

## Reporting a vulnerability

Do not publish an exploitable report or personal data in a public issue. Use the repository owner's private security
contact or Git hosting security-advisory channel. Add a dedicated `SECURITY.md` with a monitored contact and response
expectations before the repository is made public.

## Authoritative references

- [GDPR — Regulation (EU) 2016/679 on EUR-Lex](https://eur-lex.europa.eu/eli/reg/2016/679/oj)
- [European Commission: GDPR principles and individual rights](https://commission.europa.eu/law/law-topic/data-protection/information-individuals_en)
- [Slovenian legal register: current ZVOP-2 record and consolidated text](https://pisrs.si/pregledPredpisa?id=ZAKO7959++)
- [Slovenian Information Commissioner: ZVOP-2 overview](https://www.ip-rs.si/zakonodaja/zakon-o-varstvu-osebnih-podatkov/zvop-2)

Guidance aids interpretation; only applicable legislation and authoritative legal decisions create binding duties.
