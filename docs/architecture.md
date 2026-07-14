# Architecture

This document describes the intended DeloHub SI architecture, the completed Milestone 2 job-board/admin work, and
the implemented Milestone 3 discovery, privacy, search-projection, transactional-outbox, and operational slices.
Statements marked **planned** are design direction, not claims about currently shipped behavior.

## Goals and constraints

- Support student work and regular employment without creating two applications.
- Keep Laravel as the authority for business rules and PostgreSQL as the system of record.
- Expose a versionable REST/JSON boundary to a Vue TypeScript client.
- Make the development foundation runnable with Docker Compose and testable in CI.
- Treat CVs, profiles, and applications as sensitive personal data from the first schema and API decisions.
- Add operational complexity only when a product workflow needs it.

The current slices do not provide an actual production deployment, accepted-member removal/role or ownership
transfer, a complete operator UI for every administrative API, official student referrals, a licensed recruitment
service, or complete operator/legal privacy-case management.

## System context

```mermaid
flowchart TB
    Candidate[Candidate] -->|profile, resume, browse, save, alert, apply, track, withdraw| Platform[DeloHub SI]
    Employer[Employer team] -->|own company; invite managers; draft and submit jobs| Platform
    Employer -->|review applicants, transition status, add internal notes| Platform
    Admin[Administrator] -->|verify companies; moderate jobs; review audit| Platform

    Platform -->|transactional domain, notification, moderation, and audit data| PostgreSQL[(PostgreSQL)]
    Platform -->|verification, invitation, and job-alert email| Mail[Mail provider / local Mailpit]
    Platform -->|quarantined/clean private resume objects; signed clean-only downloads| Storage[Private S3-compatible storage]
    Platform -->|streamed ClamAV INSTREAM scan| Scanner[Private ClamAV service]
    Platform -->|rebuildable public-job projection| Search[Elasticsearch]
    Admin -->|reports, suspension, taxonomy, settings, system queues| Platform

    StudentService[Official student-work / referral services] -. external; not impersonated .- Platform
```

The dashed student-service relationship is informational. DeloHub SI may eventually link to or integrate with a
properly authorized service, but it must never claim to create an official referral on its own.

## Container and component view

```mermaid
flowchart LR
    subgraph Client
        UI[Vue 3 + TypeScript SPA]
    end

    subgraph Edge
        Proxy[Nginx]
    end

    subgraph Application
        Routes[Laravel API routes]
        Auth[Sanctum bearer tokens + authorization policies]
        Modules[Domain modules / services]
        Workers[Redis queue worker]
        Scheduler[Laravel scheduler]
    end

    subgraph Data
        PG[(PostgreSQL)]
        Redis[(Redis)]
        Rabbit[(RabbitMQ)]
        Elastic[(Elasticsearch)]
        Objects[(Private S3-compatible objects / MinIO locally)]
        Scanner[ClamAV]
    end

    UI -->|HTTPS / JSON| Proxy
    Proxy --> Routes
    Routes --> Auth
    Auth --> Modules
    Modules --> PG
    Modules -->|versioned taxonomy cache; queued jobs| Redis
    Scheduler -->|due-alert every minute; resume redrive every ten; expiration hourly| PG
    Scheduler -->|alert and resume-scan IDs| Redis
    Redis --> Workers
    Workers -->|match ledger + database notifications| PG
    Workers -->|alert and encrypted-payload invitation email| Mail[SMTP / Mailpit locally]
    Modules -->|transactional outbox; confirmed publish| Rabbit
    Workers -->|unique after-commit search jobs| Elastic
    Modules -->|private quarantine writes; signed 5-minute clean reads| Objects
    Workers -->|quarantined streams| Objects
    Workers -->|INSTREAM scan| Scanner
```

### Responsibility boundaries

| Component                                     | Owns                                                                                                             | Does not own                                    |
| --------------------------------------------- | ---------------------------------------------------------------------------------------------------------------- | ----------------------------------------------- |
| Vue client                                    | Presentation, interaction state, accessible responsive UI                                                        | Authorization decisions or secrets              |
| Nginx                                         | Local edge routing and static/proxy behavior                                                                     | Application business rules                      |
| Laravel API                                   | Validation, authorization, workflows, API resources, transactions                                                | Search as a source of truth                     |
| PostgreSQL                                    | Durable relational state, privacy ledger, domain outbox, and authoritative visibility                            | Disposable caches or derived indexes            |
| Redis                                         | Six-hour taxonomy cache, session state, unique-job locks, alert/invitation mail queue                            | Durable domain records                          |
| Laravel scheduler / Redis worker              | Due-alert delivery, encrypted invitation mail, resume scanning/redrive, search projection, and hourly expiration | Canonical alert/job/resume state                |
| RabbitMQ                                      | Confirmed publication of transactional domain-outbox events                                                      | Direct user-facing consistency                  |
| Elasticsearch                                 | Rebuildable ranked public-job text-search projection                                                             | Canonical jobs or visibility rules              |
| SMTP / Mailpit locally                        | Verification, invitation, and job-alert email delivery                                                           | Durable application state                       |
| Private S3-compatible storage (MinIO locally) | Quarantined and clean resume objects behind policy-gated signed capabilities                                     | Resume metadata, scan verdict, or authorization |
| ClamAV                                        | Streamed signature verdicts for quarantined objects                                                              | Authorization or object lifecycle               |

## Domain shape

The implemented product boundary combines a shared typed `jobs` aggregate with private candidate/application and
moderation/governance aggregates. Student and career validation stays explicit instead of accumulating dozens of
nullable columns. Resume metadata/scan state lives in PostgreSQL while bytes remain on a configured private disk;
Compose uses S3-compatible object storage.
Applications link one candidate profile, approved published job, and owned resume; status history and employer-only
notes are separate records. Candidate users own saved-job rows, normalized job alerts, match-ledger rows, and
database notifications. `publicly_available_at` records when the publication, moderation, and company-verification
timing gates permit exposure and anchors alert matching independently of the employer's original publication
timestamp. `expired_at` distinguishes an automatic scheduler closure from a manual close. Company owners create
hashed, expiring manager invitations whose email job payload is encrypted in Redis; accepted membership remains
the authorization source. Company verification cycles, job moderation state, and minimized append-only audit rows
capture governance decisions. Versioned policy-acceptance and privacy-request rows track candidate export,
restriction, and erasure outcomes. Transactional domain-outbox rows decouple committed mutations from confirmed
RabbitMQ publication, while Elasticsearch remains a rebuildable projection rather than authority.

```mermaid
flowchart TD
    Identity[Identity & access - implemented] --> Candidate[Candidate profiles - implemented]
    Identity --> Companies[Companies & membership - implemented]
    Companies --> Jobs[Shared jobs - implemented]
    Companies --> Verification[Company verification history - implemented]
    Jobs --> Student[Student job details - implemented]
    Jobs --> Career[Career job details - implemented]
    Jobs --> Moderation[Job moderation - implemented]
    Candidate --> Resumes[Private resumes - implemented]
    Candidate --> Applications[Applications - implemented]
    Resumes --> Applications
    Jobs --> Applications
    Candidate --> Discovery[Saved jobs, alerts & notifications - implemented]
    Jobs --> Discovery
    Discovery --> Async[Redis worker + scheduler - implemented]
    Applications --> Pipeline[Status history & internal notes - implemented]
    Applications --> Messages[Candidate/employer messaging - implemented]
    Verification --> Governance[Admin dashboard & audit logs - implemented]
    Moderation --> Governance
    Identity --> Operations[Reports, suspension & platform operations - implemented API]
    Candidate --> Privacy[Export, restriction & anonymization - implemented]
    Jobs --> Search[Elasticsearch projection - implemented]
    Governance --> Outbox[Transactional domain events - implemented]
```

Suggested Laravel module boundaries are `Identity`, `Candidates`, `Companies`, `Jobs`, `Applications`,
`Discovery`, and `Governance`. The current discovery boundary uses conventional controllers, normalized request
objects, API resources, an alert matcher/schedule service, a unique queued job, mail/database notification channels,
and durable ledger constraints. Separate packages or microservices would be premature.

## Implemented ER model

The solid entities below exist in migrations. This diagram focuses on the core job-board, discovery, privacy, and
outbox boundaries; it is not an exhaustive rendering of every operational table or column. Framework cache/session
tables and the explicitly listed compact-diagram omissions below are excluded for readability. The `jobs` table
contains employment listings; Laravel's database queue payload table, if enabled later, must retain a distinct name
such as `queued_jobs`.

```mermaid
erDiagram
    ROLES {
        bigint id PK
        string name UK
        string label
        timestamps created_updated
    }

    USERS {
        bigint id PK
        bigint role_id FK
        string name
        string email UK
        timestamp email_verified_at
        string password
        string locale
        timestamp processing_restricted_at
        timestamp anonymized_at
        timestamps created_updated
    }

    CANDIDATE_PROFILES {
        bigint id PK
        bigint user_id FK,UK
        bigint location_id FK
        string profile_type
        string headline
        text bio
        string phone
        timestamps created_updated
    }

    STUDENT_PROFILES {
        bigint candidate_profile_id PK,FK
        string school_name
        string study_program
        date student_status_valid_until
        timestamps created_updated
    }

    CAREER_PROFILES {
        bigint candidate_profile_id PK,FK
        string current_title
        int years_experience
        string education_level
        string desired_workplace
        timestamps created_updated
    }

    RESUMES {
        bigint id PK
        bigint candidate_profile_id FK
        string display_name
        string original_filename
        string disk
        string path UK
        string mime_type
        bigint size_bytes
        string sha256
        boolean is_default
        string scan_status
        int scan_attempts
        timestamp quarantined_at
        timestamp scanned_at
        string scan_engine
        timestamp deleted_at
    }

    PERMISSIONS {
        bigint id PK
        string name UK
        text description
        timestamps created_updated
    }

    PERMISSION_ROLE {
        bigint permission_id PK,FK
        bigint role_id PK,FK
    }

    PERSONAL_ACCESS_TOKENS {
        bigint id PK
        string tokenable_type
        bigint tokenable_id
        string name
        string token UK
        text abilities
        timestamp expires_at
    }

    CATEGORIES {
        bigint id PK
        string name UK
        string slug UK
    }

    LOCATIONS {
        bigint id PK
        string name UK
        string slug UK
        string region
    }

    SKILLS {
        bigint id PK
        string name UK
        string slug UK
    }

    COMPANIES {
        bigint id PK
        string name
        string slug UK
        string registration_number UK
        string verification_status
        timestamp verified_at
    }

    COMPANY_MEMBERS {
        bigint id PK
        bigint company_id FK
        bigint user_id FK
        string role
    }

    COMPANY_INVITATIONS {
        bigint id PK
        bigint company_id FK
        bigint invited_by FK
        bigint accepted_by FK
        string email
        string role
        string token_hash UK
        string active_key UK
        timestamp expires_at
        timestamp accepted_at
        timestamp revoked_at
        timestamps created_updated
    }

    COMPANY_VERIFICATIONS {
        bigint id PK
        bigint company_id FK
        bigint submitted_by FK
        bigint reviewed_by FK
        string status
        text submission_note
        text review_note
        timestamp submitted_at
        timestamp reviewed_at
        timestamps created_updated
    }

    JOBS {
        bigint id PK
        bigint company_id FK
        bigint category_id FK
        bigint location_id FK
        bigint created_by FK
        string type
        string status
        string workplace
        string slug UK
        string title
        boolean featured
        timestamp published_at
        timestamp publicly_available_at
        date expires_at
        timestamp expired_at
        string moderation_status
        bigint moderated_by FK
        timestamp moderated_at
        text moderation_note
    }

    STUDENT_JOB_DETAILS {
        bigint job_id PK,FK
        decimal gross_hourly_rate
        decimal estimated_net_hourly_rate
        int weekly_hours
        string work_type
    }

    CAREER_JOB_DETAILS {
        bigint job_id PK,FK
        decimal salary_min
        decimal salary_max
        string salary_basis
        string salary_type
        string employment_type
        string contract_type
        string seniority_level
    }

    JOB_SKILL {
        bigint job_id PK,FK
        bigint skill_id PK,FK
    }

    APPLICATIONS {
        bigint id PK
        bigint candidate_profile_id FK
        bigint job_id FK
        bigint resume_id FK
        string status
        text cover_message
        timestamp submitted_at
        timestamp withdrawn_at
        timestamps created_updated
    }

    APPLICATION_STATUS_HISTORY {
        bigint id PK
        bigint application_id FK
        bigint changed_by FK
        string from_status
        string to_status
        text note
        timestamp created_at
    }

    APPLICATION_NOTES {
        bigint id PK
        bigint application_id FK
        bigint author_id FK
        text body
        timestamps created_updated
    }

    SAVED_JOBS {
        bigint id PK
        bigint user_id FK
        bigint job_id FK
        timestamps created_updated
    }

    JOB_ALERTS {
        bigint id PK
        bigint user_id FK
        string name
        string keywords
        string job_type
        string workplace
        bigint category_id FK
        bigint location_id FK
        string frequency
        boolean is_active
        timestamp last_checked_at
        timestamp next_run_at
        timestamp last_sent_at
        int last_match_count
        timestamps created_updated
    }

    JOB_ALERT_MATCHES {
        bigint id PK
        bigint job_alert_id FK
        bigint job_id FK
        timestamps created_updated
    }

    NOTIFICATIONS {
        uuid id PK
        string type
        string notifiable_type
        bigint notifiable_id
        text data
        timestamp read_at
        timestamps created_updated
    }

    AUDIT_LOGS {
        bigint id PK
        bigint actor_id FK
        string action
        string auditable_type
        bigint auditable_id
        json context
        timestamp created_at
    }

    POLICY_ACCEPTANCES {
        bigint id PK
        bigint user_id FK
        string policy
        string version
        timestamp accepted_at
    }

    PRIVACY_REQUESTS {
        bigint id PK
        uuid reference UK
        bigint user_id FK
        string type
        string status
        string outcome_code
        timestamp requested_at
        timestamp completed_at
    }

    DOMAIN_OUTBOX_EVENTS {
        uuid id PK
        string event_type
        string aggregate_type
        string aggregate_id
        json payload
        timestamp available_at
        timestamp published_at
        integer attempts
    }

    ROLES ||--o{ USERS : assigns
    ROLES ||--o{ PERMISSION_ROLE : grants
    PERMISSIONS ||--o{ PERMISSION_ROLE : grouped_in
    USERS ||--o{ PERSONAL_ACCESS_TOKENS : may_own
    USERS ||--o{ POLICY_ACCEPTANCES : accepts
    USERS ||--o{ PRIVACY_REQUESTS : requests
    USERS ||--o| CANDIDATE_PROFILES : owns
    LOCATIONS ||--o{ CANDIDATE_PROFILES : locates
    CANDIDATE_PROFILES ||--o| STUDENT_PROFILES : student_type
    CANDIDATE_PROFILES ||--o| CAREER_PROFILES : career_type
    CANDIDATE_PROFILES ||--o{ RESUMES : owns
    USERS ||--o{ COMPANY_MEMBERS : joins
    COMPANIES ||--o{ COMPANY_MEMBERS : includes
    COMPANIES ||--o{ COMPANY_INVITATIONS : issues
    USERS ||--o{ COMPANY_INVITATIONS : invites_or_accepts
    COMPANIES ||--o{ COMPANY_VERIFICATIONS : reviewed_in
    USERS ||--o{ COMPANY_VERIFICATIONS : submits_or_reviews
    USERS ||--o{ JOBS : creates
    USERS ||--o{ JOBS : moderates
    COMPANIES ||--o{ JOBS : owns
    CATEGORIES ||--o{ JOBS : classifies
    LOCATIONS ||--o{ JOBS : locates
    JOBS ||--o| STUDENT_JOB_DETAILS : student_type
    JOBS ||--o| CAREER_JOB_DETAILS : career_type
    JOBS ||--o{ JOB_SKILL : requires
    SKILLS ||--o{ JOB_SKILL : maps
    CANDIDATE_PROFILES ||--o{ APPLICATIONS : submits
    JOBS ||--o{ APPLICATIONS : receives
    RESUMES ||--o{ APPLICATIONS : attaches
    APPLICATIONS ||--o{ APPLICATION_STATUS_HISTORY : records
    USERS ||--o{ APPLICATION_STATUS_HISTORY : changes
    APPLICATIONS ||--o{ APPLICATION_NOTES : annotates
    USERS ||--o{ APPLICATION_NOTES : authors
    USERS ||--o{ SAVED_JOBS : saves
    JOBS ||--o{ SAVED_JOBS : bookmarked_as
    USERS ||--o{ JOB_ALERTS : configures
    CATEGORIES ||--o{ JOB_ALERTS : filters
    LOCATIONS ||--o{ JOB_ALERTS : filters
    JOB_ALERTS ||--o{ JOB_ALERT_MATCHES : records
    JOBS ||--o{ JOB_ALERT_MATCHES : matched_by
    USERS ||--o{ NOTIFICATIONS : receives
    USERS ||--o{ AUDIT_LOGS : acts
```

Implemented constraints include unique emails and slugs, one profile per candidate user, one application per
candidate/job pair, one saved row per user/job, one alert-match row per alert/job, unique private resume paths,
unique company membership per user/company pair, one active company/email invitation key, unique hashed invitation
and Sanctum tokens, typed enum values, and fixed-precision compensation. Jobs and resumes use soft deletion.
Application indexes support candidate and employer status
timelines; moderation indexes put pending reviews first; alert indexes support owner/active/due scans; history and
note rows restrict parent deletion. API write paths enforce matching profile/job subtypes, resume ownership,
company membership, moderation state, owned alerts/notifications, and allowed status transitions.

Registration assigns the explicitly requested `candidate` or `employer` role and never permits public `admin`
self-assignment. Non-admin employer routes additionally require membership in the target company; the global
employer role does not grant access to another company's jobs. New companies start `pending`, new jobs start
`draft` with moderation `pending`, and employer submission requires both a verified company and complete
type-specific data. A submitted job uses lifecycle `published` but remains outside public queries until moderation
is `approved`. The migration grandfathered already-published listings as approved to preserve the existing catalog.
A separate additive migration derives `publicly_available_at` from existing publication/moderation timestamps;
later lifecycle, moderation, and company-verification transitions maintain or clear that visibility timestamp.
An hourly, one-server, no-overlap command locks past-due published or paused jobs, closes them, clears visibility,
sets `expired_at`, and appends one null-actor system audit. A final date remains active through that date.

Candidate profiles are private and may be `student`, `career`, or `both`; only the matching one-to-one subtype rows
are retained. Resume metadata is allow-listed by API resources, while disk names, paths, and SHA-256 values stay
server-side. Applying creates the `submitted` state and its first history row in one transaction. Employer status
changes and candidate withdrawal append history in the same transaction as the current-state update. Internal notes
are available only through membership-scoped employer/admin operations.

Saved-job lists and status checks expose only currently public jobs, while deletion can clean up the caller's stale
or soft-deleted bookmark. Alert criteria are normalized columns rather than opaque JSON: optional keyword, job type,
workplace, category, and location plus `daily`/`weekly` frequency and scheduling state. Database notification data
stores the minimized alert name, counts, and up to 20 public job summaries; API resources never serialize another
user's notification.

Each company creation starts a pending verification cycle. Admin approval/rejection completes that row; employer
resubmission after rejection creates a new pending row, preserving earlier decisions. Admin job decisions and
employer submissions/resets append a separate audit row in the same transaction. The API exposes audit records only
to admins and does not expose stored request IP/user-agent fields. An owner with a verified email in a verified
company may issue at most 25 active manager invitations. Only the token hash and a non-PII active uniqueness key are
stored; the raw
token appears in a URL fragment and an encrypted queued notification. Acceptance locks the invitation, requires a
matching verified employer email, creates the unique manager membership, clears the active key, and audits the
company without copying the email or token into audit context.

## Wider domain map and remaining plans

The following wider map connects the implemented candidate/application/discovery, messaging, reporting, and
operations tables to remaining platform work. The status table is authoritative where the diagram mixes shipped and
planned entities.

| Status      | Tables                                                                                                                                                                                                                                                                                                                                                                                                                    |
| ----------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Implemented | `users` with suspension/privacy state, companies/membership/verification/invitations, jobs/moderation/visibility/expiration/daily metrics, job details/skills, taxonomies, candidate profiles/subtypes, resumes with malware-scan state, applications/history/notes/messages, saved jobs/alerts/matches/notifications, reports, platform settings, policy acceptances, privacy requests, domain outbox events, audit logs |
| Planned     | Accepted-member removal and role/ownership transfer state and richer operator workflow/UI state                                                                                                                                                                                                                                                                                                                           |

```mermaid
erDiagram
    USERS ||--o| CANDIDATE_PROFILES : has
    USERS ||--o{ COMPANY_MEMBERS : joins
    USERS ||--o{ SAVED_JOBS : saves
    USERS ||--o{ JOB_ALERTS : configures
    USERS ||--o{ NOTIFICATIONS : receives
    USERS ||--o{ APPLICATION_NOTES : authors
    USERS ||--o{ APPLICATION_MESSAGES : sends
    USERS ||--o{ APPLICATION_STATUS_HISTORY : changes
    USERS ||--o{ COMPANY_VERIFICATIONS : submits_or_reviews
    USERS ||--o{ AUDIT_LOGS : acts

    CANDIDATE_PROFILES ||--o| STUDENT_PROFILES : specializes
    CANDIDATE_PROFILES ||--o| CAREER_PROFILES : specializes
    CANDIDATE_PROFILES ||--o{ RESUMES : owns
    CANDIDATE_PROFILES ||--o{ APPLICATIONS : submits
    LOCATIONS ||--o{ CANDIDATE_PROFILES : locates

    COMPANIES ||--o{ COMPANY_MEMBERS : includes
    COMPANIES ||--o{ COMPANY_VERIFICATIONS : requests
    COMPANIES ||--o{ JOBS : publishes

    JOBS ||--o| STUDENT_JOB_DETAILS : typed_as
    JOBS ||--o| CAREER_JOB_DETAILS : typed_as
    JOBS ||--o{ JOB_SKILL : requires
    SKILLS ||--o{ JOB_SKILL : maps
    CATEGORIES ||--o{ JOBS : classifies
    LOCATIONS ||--o{ JOBS : locates
    CATEGORIES ||--o{ JOB_ALERTS : filters
    LOCATIONS ||--o{ JOB_ALERTS : filters

    JOBS ||--o{ APPLICATIONS : receives
    JOBS ||--o{ SAVED_JOBS : bookmarked_as
    JOBS ||--o{ JOB_ALERT_MATCHES : matched_by
    JOB_ALERTS ||--o{ JOB_ALERT_MATCHES : records
    RESUMES ||--o{ APPLICATIONS : attached_to
    APPLICATIONS ||--o{ APPLICATION_STATUS_HISTORY : records
    APPLICATIONS ||--o{ APPLICATION_NOTES : annotates
    APPLICATIONS ||--o{ APPLICATION_MESSAGES : discusses

    USERS {
        bigint id PK
        string email UK
    }
    CANDIDATE_PROFILES {
        bigint id PK
        bigint user_id FK,UK
        bigint location_id FK
        string profile_type
        string headline
        text bio
        string phone
    }
    STUDENT_PROFILES {
        bigint candidate_profile_id PK,FK
        string school_name
        string study_program
        date student_status_valid_until
    }
    CAREER_PROFILES {
        bigint candidate_profile_id PK,FK
        string current_title
        int years_experience
        string education_level
        string desired_workplace
    }
    RESUMES {
        bigint id PK
        bigint candidate_profile_id FK
        string disk
        string path UK
        string mime_type
        bigint size_bytes
        string sha256
        boolean is_default
        string scan_status
        int scan_attempts
        timestamp quarantined_at
        timestamp scanned_at
    }
    COMPANIES {
        bigint id PK
        string name
        string verification_status
    }
    COMPANY_MEMBERS {
        bigint company_id FK
        bigint user_id FK
        string role
    }
    COMPANY_VERIFICATIONS {
        bigint id PK
        bigint company_id FK
        bigint submitted_by FK
        bigint reviewed_by FK
        string status
        text submission_note
        text review_note
        timestamp submitted_at
        timestamp reviewed_at
    }
    JOBS {
        bigint id PK
        bigint company_id FK
        bigint category_id FK
        bigint location_id FK
        string type
        string status
        string moderation_status
        bigint moderated_by FK
        timestamp moderated_at
        text moderation_note
        timestamp publicly_available_at
        string slug UK
    }
    STUDENT_JOB_DETAILS {
        bigint job_id PK,FK
        decimal gross_hourly_rate
        int weekly_hours
    }
    CAREER_JOB_DETAILS {
        bigint job_id PK,FK
        decimal salary_min
        decimal salary_max
        string contract_type
    }
    SKILLS {
        bigint id PK
        string name UK
    }
    JOB_SKILL {
        bigint job_id PK,FK
        bigint skill_id PK,FK
    }
    CATEGORIES {
        bigint id PK
        string name
    }
    LOCATIONS {
        bigint id PK
        string name
    }
    APPLICATIONS {
        bigint id PK
        bigint candidate_profile_id FK
        bigint job_id FK
        bigint resume_id FK
        string status
        timestamp submitted_at
        timestamp withdrawn_at
    }
    APPLICATION_STATUS_HISTORY {
        bigint id PK
        bigint application_id FK
        bigint changed_by FK
        string from_status
        string to_status
        text note
    }
    APPLICATION_NOTES {
        bigint id PK
        bigint application_id FK
        bigint author_id FK
        text body
    }
    APPLICATION_MESSAGES {
        bigint id PK
        bigint application_id FK
        bigint sender_id FK
    }
    SAVED_JOBS {
        bigint id PK
        bigint user_id FK
        bigint job_id FK
    }
    JOB_ALERTS {
        bigint id PK
        bigint user_id FK
        string name
        string keywords
        string job_type
        string workplace
        bigint category_id FK
        bigint location_id FK
        string frequency
        boolean is_active
        timestamp last_checked_at
        timestamp next_run_at
        timestamp last_sent_at
        int last_match_count
    }
    JOB_ALERT_MATCHES {
        bigint id PK
        bigint job_alert_id FK
        bigint job_id FK
    }
    NOTIFICATIONS {
        uuid id PK
        string notifiable_type
        bigint notifiable_id
        text data
        timestamp read_at
    }
    AUDIT_LOGS {
        bigint id PK
        bigint actor_id FK
        string action
        string auditable_type
        bigint auditable_id
        json context
        timestamp created_at
    }
```

The compact target diagram includes application messages and the core persisted resume scan state. Abuse reports,
account-suspension details, platform settings, daily job metrics, taxonomy administration/audit details, failed-queue
inspection, resume scan engine/error/signature details, soft-delete columns, and most framework support tables are
omitted for readability but are implemented in migrations/services/APIs. Membership removal/role transfer remains
planned. Elasticsearch has no canonical relational projection table: its index is disposable and rebuilt from
PostgreSQL.

### Invariants

- **Implemented:** employer submission requires exactly one detail record matching `jobs.type`, complete
  publication fields, and a verified company. Submission sets lifecycle `published` plus moderation `pending`;
  public discovery and apply additionally require moderation `approved` and the company to remain verified.
- **Implemented:** new jobs start pending; re-publishing a paused/rejected job and updating a published approved job
  reset it to pending and remove it from public queries. Admin rejection forces lifecycle `paused`. Already-published
  jobs were grandfathered to approved by the additive migration so rollout did not hide the existing catalog.
- **Implemented:** public queries additionally require `publicly_available_at <= now()`. Approval records the later
  of approval and a future `published_at`; company approval re-establishes visibility for affected approved jobs;
  moderation reset, pause, close, and rejection clear the timestamp. Alert matching uses this value rather than
  treating an old employer publication timestamp as a new public event.
- **Implemented:** a pending company verification is the only reviewable state. Rejection preserves its completed
  row, and employer correction/resubmission creates a new pending row instead of overwriting review history.
- **Implemented:** compensation uses fixed-precision decimals. This Slovenian slice assumes EUR; career listings
  explicitly distinguish gross/net and monthly/annual values, while student rates are gross hourly amounts.
- **Implemented:** employer access is scoped through company membership; the role name alone never grants access
  to every company.
- **Implemented:** members may read their company team, but only an owner may create or revoke a pending manager
  invitation. Creation and acceptance require verified email, creation also requires a verified company, and
  acceptance requires the exact invited employer address. Tokens are SHA-256 hashed at rest and encrypted in the
  Redis notification payload. Accepted-member removal, suspension, role changes, and owner transfer are not yet
  implemented.
- **Implemented:** published or paused jobs with an expiration date before the current application date are closed
  hourly under row and scheduler locks. `expired_at` and one `job.expired` audit preserve why the public timestamp
  was cleared; reruns are idempotent.
- **Implemented:** the database permits only one application per candidate profile and job; apply also requires an
  active published job and a resume owned by that candidate.
- **Implemented:** application creation, employer transitions, and candidate withdrawal append status history in
  the same database transaction as the current status update.
- **Implemented:** resume metadata and scan state belong in PostgreSQL; local Compose uses private S3-compatible
  MinIO objects and production requires `RESUME_DISK=s3`. New bytes enter randomized quarantine keys. An encrypted,
  unique, after-commit `ScanResume` job streams them to ClamAV on the `security` queue; only a persisted clean verdict
  moves the object out of quarantine and permits applications or five-minute signed downloads. Pending, infected,
  error, missing-object, and scanner-outage states fail closed. API resources never expose disk/path/digest, scan
  attempts, engine, malware signature, or scanner error.
- **Implemented:** company/job moderation mutations use locked transactions and append an audit row with actor,
  action, target, timestamp, and minimal transition context. The admin API is read-only for audit data and omits
  stored request IP/user-agent fields; append-only service/API behavior is not cryptographic immutability.
- **Implemented:** a candidate may save a public job idempotently; `(user_id, job_id)` is unique, private lists/status
  hide jobs that later cease to be public, and owner-scoped deletion can remove a stale or soft-deleted bookmark.
- **Implemented:** a verified candidate may own at most 20 normalized daily/weekly alerts. Creation starts the
  schedule from now rather than backfilling the catalog; reactivation/frequency/filter updates reschedule the alert.
- **Implemented:** the every-minute dispatcher selects active due alerts with verified owners in chunks of 100.
  `DeliverJobAlert` is queued after commit on Redis `notifications`, is unique by alert ID, rechecks an unchanged
  deliverable snapshot, and matches at most 20 newly public jobs per run.
- **Implemented:** the unique alert/job match ledger plus the queue uniqueness lock protect concurrent duplicates.
  Mail then database notification delivery occurs before the ledger transaction, so the system is retryable but
  does not claim exactly-once SMTP delivery across a process/database failure boundary.
- **Implemented:** taxonomy arrays use six-hour versioned cache keys. Admin taxonomy creates and updates invalidate
  the exact affected key after the database transaction commits.
- **Implemented:** candidate account erasure removes private resume bytes and preference/notification records,
  revokes tokens/sessions, redacts candidate free text, anonymizes direct identifiers, and retains necessary
  application relations. Restriction blocks selected new processing; operator legal holds and final retention
  decisions remain external policy.

## API and authentication

The browser client communicates with Laravel under `/api/v1` using JSON except multipart resume uploads. Public
reads expose only published, approved, verified-company, visibility-due, non-expired jobs and reference taxonomies.
Sanctum bearer tokens protect candidate and employer operations. Candidate resources—including saved jobs, alerts,
and notifications—are owner-scoped; employer access to an application, resume, or note is derived from membership
in the job's company. The temporary signed resume route is deliberately unauthenticated:
the unexpired signature is the narrowly scoped bearer capability. Logout revokes the current token. Tokens and
signed capability URLs must never appear in logs. Admin overview, company/job moderation, and audit endpoints require
the exact `admin` role and share a 60-request-per-minute route throttle; employer/candidate roles cannot read them.
The 10 discovery routes separately share candidate role middleware and a 60-request-per-minute throttle; alert
creation/reactivation also requires a verified email. Public job and application checks require lifecycle
`published`, moderation `approved`, `publicly_available_at <= now()`, and a verified company. A
hardened production deployment should reassess browser token persistence versus Sanctum's stateful HTTP-only cookie
flow, because JavaScript-readable persistent storage expands the impact of XSS.

See [API conventions](api.md) for the current contract. Policies and service-layer checks are authoritative;
hiding controls in Vue is only a usability measure.

### Vue discovery integration

The slice adds no browser routes. `/student-jobs` and `/career-jobs` request batch saved status only after candidate
authentication resolves; guests are sent to login for private actions, and employer/admin sessions make no private
candidate call. Listing and `/jobs/:slug` save controls use optimistic state with busy/error rollback. The listing
alert action converts selected taxonomy slugs to numeric IDs and creates an active daily alert with the page's fixed
job type plus current search/workplace/category/location criteria.

`/candidate` composes separate saved-job, alert, and notification panels. They provide paginated bookmark removal,
verified-email-gated alert create/edit/toggle/delete, paginated notification reads, and explicit per-item read state.
Each panel owns its loading, empty, error, retry, and mutation feedback so a discovery failure does not blank the
existing profile, resume, or application dashboard.

### Vue employer-operations integration

`/employers` loads the company list independently from listing and taxonomy data; once that list is available, the
team panel loads the selected company's members and invitations separately. Members can inspect the current team;
owners can create invitations and revoke pending manager invitations with explicit loading, empty, validation,
success, and error states. After revocation, the panel reloads authoritative invitation history so expiry races are
shown accurately. The listing summary uses the backend's `is_public` decision, while automatically closed rows carry
a separate `Potekel` badge.

Invitation email opens `/company-invitation#token=...`. The SPA immediately moves the fragment token into
tab-scoped session storage and removes the fragment from browser history before calling the preview API with the
token in a JSON body. The same-tab token survives login or employer registration without entering either redirect
URL. The page distinguishes guest, wrong-role, unverified-email, invalid, expired, revoked, already-accepted, busy,
error, and success states. Backend policy and token checks remain authoritative.

## Search and asynchronous work

PostgreSQL implements authoritative visibility and structured filters, saved jobs, alert criteria/state, match
ledgers, privacy/outbox state, and database notifications. Elasticsearch provides ranked public-job text candidates
and suggestions; failures degrade to PostgreSQL substring search. Redis stores the three six-hour versioned taxonomy
arrays and backs the local `notifications,search,default` queue worker. The scheduler runs `job-alerts:dispatch` every minute with one-server
and no-overlap locks whose stale mutex expires after 10 minutes; it enqueues only alert IDs. The same scheduler runs
`jobs:expire` at minute 5 of every hour, `outbox:publish` every minute, confirmed-outbox pruning daily at 03:40,
daily privacy staging cleanup, and daily expired-token pruning with equivalent locks. The worker retries
three times with `10,60,300`-second backoff,
has a 60-second timeout, snapshots/rechecks mutable alert state, and sends synchronous `mail` then `database`
notification channels inside the queued job. Queue jobs, cache entries, and uniqueness locks are disposable;
PostgreSQL remains the durable authority.

Invitation mail is also queued on `notifications`, after the invitation transaction commits. Laravel encrypts the
queued job because it temporarily carries the raw invitation token; PostgreSQL stores only its SHA-256 hash. This
protects queue-at-rest inspection but does not replace Redis access controls or mail-delivery monitoring.

Domain observers write minimized events into `domain_outbox_events` inside the governing transaction. The scheduled
publisher reserves one row at a time, declares a durable topic exchange, waits for broker confirms, and records
publication or bounded exponential retry state. RabbitMQ is an integration boundary, not a source of user-visible
consistency. Search observer jobs dispatch after commit on the `search` queue, are unique per job, and idempotently
upsert/delete documents. `jobs:search-rebuild` recreates the entire index from publicly visible PostgreSQL rows.
Only confirmed outbox rows older than the configurable retention window are pruned; unpublished and failed rows are
retained for recovery.

After all three attempts fail, a terminal hook defers an otherwise still-due alert to its next daily/weekly run.
This preserves the unmatched backlog without allowing the every-minute dispatcher to create an unbounded sequence
of fresh retry cycles.

Compose runs the worker as
`php artisan queue:work redis --queue=security,notifications,search,default --sleep=1 --tries=3 --backoff=10,60,300 --timeout=60 --max-time=3600`
and the scheduler as `php artisan schedule:work --no-interaction`. Only the one-shot migration service prepares
the shared Laravel configuration and view caches before it applies migrations. Backend, worker, and scheduler then
start without mutating those caches concurrently; production entrypoints never install Composer dependencies or run
seeders.

The scheduler writes a short-lived Redis heartbeat every minute and dispatches a security-queue heartbeat job. The
worker records that second heartbeat only after it consumes the job. Production health checks fail when either role
is stale for five minutes. Compose also applies explicit CPU, memory, and PID ceilings plus read-only root filesystems
and narrowly scoped writable volumes/tmpfs mounts; operators must load-test and tune those bounded defaults for the
selected host rather than removing them.

The local stack runs RabbitMQ, Elasticsearch, MinIO, and ClamAV for integration testing. The production Compose
contract instead requires operator-provided endpoints, which may be self-hosted or managed: private S3-compatible
resume storage, a private reachable ClamAV host, Elasticsearch HTTPS with verified TLS/basic credentials, and
RabbitMQ TLS with peer and hostname verification. The
backend, worker, and scheduler receive explicit outbound networking; PostgreSQL and Redis remain on an internal
network without host ports.

## Deployment progression

1. **Local vertical slices:** Compose services, migrations, environment-guarded fictional admin/employer/job/candidate
   data, public discovery, employer authoring/applicant APIs, candidate profile/resume/application/saved-job/alert/
   notification APIs, admin moderation/audit APIs and dashboard, Redis taxonomy cache and alert queue, worker,
   scheduler, private MinIO object storage, ClamAV resume scanning, local mail capture, and development logging.
2. **CI:** clean dependency installs, lint/static checks, isolated PostgreSQL, migrations, tests, frontend build,
   and dependency/security scanning.
3. **Staging candidate:** immutable PHP/Nginx images, a no-seeder production Compose topology, one-shot migration
   gate, sanitized environment contract, manual environment-gated workflow, health checks, and operational runbooks
   are committed. A real host, protected secrets, HTTPS, fictional data policy, monitoring, and successful deployment
   remain external work.
4. **Production candidate:** backups and restore test, monitoring, alerting, retention tasks, private storage,
   incident process, and completed security/privacy review.

Local Compose configuration is not production deployment configuration.

## Architectural decisions and trade-offs

| Decision                                 | Benefit                                                                 | Cost / mitigation                                                                                          |
| ---------------------------------------- | ----------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------- |
| Modular monolith                         | Simple transactions and deployment; strong Laravel portfolio signal     | Enforce module boundaries with policies, services, tests, and review                                       |
| One shared jobs table plus details       | Reuses discovery and company data while keeping validation explicit     | Cross-table invariant needs transactions and tests                                                         |
| Vue SPA + REST API                       | Clear typed client/server contract and future client flexibility        | More CORS, CSRF, and API-versioning work                                                                   |
| PostgreSQL source of truth               | Relational integrity and recoverable system state                       | Elasticsearch must be rebuilt/monitored; PostgreSQL fallback preserves availability                        |
| Sanctum bearer tokens in the current API | Simple versioned API contract and explicit revocation                   | Browser persistence is XSS-sensitive; avoid unsafe storage and reassess stateful cookies before production |
| Separate job lifecycle/moderation states | Employers retain authoring controls while admins gate public visibility | More transitions and UI states; centralize checks and cover resubmission with tests                        |
| Explicit public-availability timestamp   | Alerts see when publication/moderation/company timing gates pass        | Every lifecycle/moderation/company transition must maintain or clear it                                    |
| Redis cache and alert queue              | Fast bounded taxonomy reads and real async delivery                     | Cache invalidation and worker/scheduler health become operational responsibilities                         |
| Unique job plus durable match ledger     | Prevents concurrent duplicate alert work and match rows                 | SMTP/database boundaries remain at-least-once; monitor and design user-safe retries                        |
| Staged infrastructure                    | Lower local resource cost and easier failure isolation                  | Later milestones must add operational tests before launch                                                  |
| Private-by-default profiles/files        | Stronger privacy posture                                                | Sharing requires explicit, expiring access paths                                                           |

## Change rules

- Add schema changes through reviewed migrations and include rollback/data-transition implications.
- Keep API resources separate from Eloquent serialization to prevent accidental field exposure.
- Document new external systems, personal-data categories, and trust boundaries here and in `security.md`.
- Keep audit context minimized and append new action names deliberately. Audit and policy-acceptance records do not
  persist request IP addresses, user agents, or derived fingerprints; never add them to context or serializers.
- Prefer reversible, idempotent jobs and events with correlation IDs.
- Record major departures from this design as an ADR before implementation.
