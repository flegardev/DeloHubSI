# Incident-response runbook

This runbook is operational guidance, not a substitute for the operator's legal and security process.

## Roles and intake

- Name an incident commander, technical lead, communications owner, privacy/legal assessor, and scribe.
- Accept vulnerability reports through the repository's private GitHub Security Advisory channel.
- Never request passwords, access tokens, CVs, or other personal data in a public issue.

## First response

1. Record detection time, reporter, affected environment, symptoms, and current commit or image IDs.
2. Classify impact: availability, confidentiality, integrity, personal data, privileged access, or supply chain.
3. Preserve relevant logs without copying unnecessary personal data.
4. Contain narrowly: revoke affected tokens or credentials, isolate a service, disable a route, or roll back an
   image. Do not destroy evidence or wipe a database.
5. Check PostgreSQL, private S3-compatible objects, quarantine/scan state, ClamAV/signature-update health, Redis queue
   and cache, email delivery, audit records, deployment logs, Elasticsearch projection, RabbitMQ/outbox state, and
   third-party processors according to the suspected boundary.

## Personal-data assessment

The designated privacy/legal owner must determine whether GDPR or ZVOP-2 breach assessment, regulator notification,
individual notification, processor coordination, or evidence retention applies. Record facts and times; do not make
unsupported assurances.

## Recovery

- Rotate only confirmed or plausibly exposed secrets through the approved secret store.
- Rebuild from a reviewed commit and immutable images.
- Use the guarded restore procedure when data recovery is required.
- Validate authorization, privacy restriction/erasure boundaries, signed resume access, email, queues, scheduler,
  S3 object access, clean/EICAR scanner checks, clean-only application/download gates, outbox publication, search
  fallback/projection, audit, and public job visibility.
- Increase monitoring during recovery and define an exit criterion.

## Follow-up

Publish an internal timeline, root cause, affected data and systems, corrective actions with owners and dates,
detection gaps, and whether policies, tests, or runbooks changed. Keep public communication fact-based and free of
personal data or exploitable detail.

## External blockers

A monitored security contact, on-call rota, processor contacts, legal and privacy decision makers, regulatory
escalation criteria, and communications approval must be supplied by the actual operator.
