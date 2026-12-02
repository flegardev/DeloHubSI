# Privacy guide

DeloHub SI handles identity details, candidate profiles, résumés, applications, messages, employer notes, alerts,
notifications, moderation reports, and audit records. This guide summarizes implemented privacy behavior and the
operator work still required. It documents GDPR-oriented controls; it is not legal advice or a compliance
certification.

The detailed data inventory, threat boundaries, authorization rules, retention framework, and authoritative legal
references remain in [Security and privacy](security.md).

## Implemented candidate controls

Verified candidates can use the private candidate workspace to:

- download a structured JSON export scoped to their account and candidate records;
- temporarily restrict selected profile, résumé, application, saved-job, and alert processing;
- resume that processing after current-password confirmation;
- review their privacy-request history; and
- request guarded account anonymization using the current password, an explicit confirmation phrase, and
  acknowledgement that relational application history is retained in anonymized form.

The anonymization workflow revokes active tokens and sessions, removes private résumé bytes and candidate preference
data, redacts candidate-supplied application text, anonymizes direct identifiers, records the outcome, and preserves
relational application/status history. It is deliberately described as anonymization rather than an unconditional
promise that every record disappears immediately.

Restriction prevents new candidate processing in the protected workflows while leaving the account readable enough
to review and resume the restriction. API paths and payloads are documented in the [API guide](api.md) and
[OpenAPI contract](openapi.json).

## Default handling boundaries

- Candidate profiles and résumé objects are private and are not indexed for public discovery.
- Employers receive applicant data only through an authorized application belonging to one of their company
  memberships.
- Résumés use randomized private object keys, enter quarantine, and must receive a clean ClamAV verdict before they
  can be attached or downloaded.
- Clean-file download capabilities are short-lived and remain subject to policy checks.
- Moderation and privacy activity uses minimized audit context rather than copies of request bodies.
- Aggregate job analytics are stored internally; the application includes no advertising tracker or third-party
  behavioral analytics SDK.
- Search, alert matching, moderation, and analytics use deterministic application rules and locally runnable
  services. No candidate data is sent to an AI model or AI API.

## Retention status

The repository implements narrow technical cleanup rules, including temporary erasure staging and configurable
confirmed-outbox pruning. It does **not** define the final production retention schedule for accounts, applications,
messages, notifications, audit records, backups, or legal holds.

Before real personal data is accepted, the controller must approve and document:

- purposes and lawful bases for each data category;
- the controller identity, privacy contact, and data-protection contact where required;
- retention and deletion periods, legal-hold behavior, backup aging, and restoration handling;
- subprocessors, hosting regions, transfers, contracts, and access roles;
- correction, objection, portability, restriction, erasure, and appeal procedures outside the implemented
  self-service slice;
- notification preferences, SMTP retry/duplicate handling, and evidence retention; and
- incident assessment and regulatory/data-subject notification responsibilities.

## Local and staging data

The demo seeder uses conspicuously fictional identities and credentials. Keep local and staging environments
fictional-only, do not upload real CVs, and do not copy production databases into test environments. Access to
Mailpit, S3Mock, RabbitMQ management, Elasticsearch, database ports, logs, backups, and browser traces must remain
local or otherwise access-controlled.

When testing export or anonymization, use an isolated database and verify token revocation, private-object cleanup,
redaction, retained-history minimization, and request/audit records together. The relevant automated coverage is
listed in the [testing guide](testing.md).

## Operational response

Privacy requests that cannot be completed through the candidate workspace require an authenticated, documented
operator process. Do not request identity documents through public issues or ordinary email. Record only the minimum
evidence needed, restrict access, apply the approved retention period, and follow the
[incident-response runbook](runbooks/incident-response.md) if exposure is suspected.

Production launch responsibilities and recurring checks are summarized in the
[operations guide](operations.md).
