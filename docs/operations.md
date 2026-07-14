# Operations guide

This guide is the operator entry point for DeloHub SI. It identifies the service boundaries, routine checks, and
decision owners without duplicating the command-by-command procedures in the runbooks. The committed topology is a
production candidate, not evidence of a live service.

## Service ownership map

| Boundary                  | Runtime responsibility                                                                                          | Authoritative guide                                          |
| ------------------------- | --------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------ |
| HTTPS ingress             | Terminate TLS, preserve trusted proxy headers, expose only the web entry point, and monitor public health       | [Deployment](runbooks/deployment.md)                         |
| Laravel API               | Serve authenticated and public API traffic with production caches and debug disabled                            | [Deployment](runbooks/deployment.md)                         |
| Migration job             | Run one reviewed migration job per release before application replicas start                                    | [Deployment](runbooks/deployment.md)                         |
| Redis worker              | Process `security`, `notifications`, `search`, and `default` queues with bounded retries and graceful recycling | [Monitoring](runbooks/monitoring.md)                         |
| Scheduler                 | Run job expiration, alert dispatch, search/outbox maintenance, privacy staging cleanup, and token pruning       | [Architecture](architecture.md#search-and-asynchronous-work) |
| PostgreSQL                | Preserve authoritative application, history, privacy, audit, and outbox state                                   | [Backup and restore](runbooks/backup-restore.md)             |
| Redis                     | Provide cache, session, lock, and queue state; it is not the domain source of truth                             | [Architecture](architecture.md#responsibility-boundaries)    |
| RabbitMQ                  | Receive confirmed domain events published from the PostgreSQL outbox                                            | [Monitoring](runbooks/monitoring.md)                         |
| Elasticsearch             | Hold a rebuildable public-job projection; PostgreSQL remains the fallback and source of truth                   | [Architecture](architecture.md#search-and-asynchronous-work) |
| Object storage and ClamAV | Keep résumé objects private, quarantine new bytes, fail closed, and release only clean objects                  | [Security](security.md#cv-and-file-safety)                   |
| SMTP                      | Deliver verification, invitation, alert, and application-status mail without logging message content            | [Monitoring](runbooks/monitoring.md)                         |

## Release readiness

Before a deployment, the release owner should confirm:

- the intended commit passed the gates in the [testing guide](testing.md);
- production image references are immutable and reviewed;
- schema changes have a forward and rollback/repair plan;
- the production environment contains no placeholder values or demo-seeding flags;
- TLS, DNS, secret storage, SMTP, private storage/scanner access, RabbitMQ, and Elasticsearch endpoints are owned and
  monitored;
- PostgreSQL and private résumé backups are current, encrypted, access-controlled, and restorable;
- the privacy notice, retention decisions, processor inventory, support contact, and security contact match the
  actual operator.

Use the [deployment runbook](runbooks/deployment.md) for activation, health verification, rollback boundaries, and
the manual GitHub staging workflow.

## Routine operating checks

### Each deployment

- Confirm the migration service completed once and did not seed demo data.
- Verify Nginx and API health, then exercise one public read and one authenticated role boundary.
- Check worker and scheduler logs for repeated exceptions, stale code, or unavailable private dependencies.
- Confirm outbox backlog, failed jobs, quarantine backlog, and scanner health remain within operator-defined alerts.
- Record the deployed commit and immutable backend/web image digests.

### Daily

- Review failed jobs, unpublished or repeatedly failed outbox events, resume scans awaiting retry, and scheduled-task
  freshness.
- Review database capacity, queue age, HTTP error rates, and dependency latency without collecting request bodies,
  credentials, résumé content, or unnecessary personal identifiers.
- Triage security and privacy events through restricted channels.

### On an approved schedule

- Run and record a restore exercise against an explicitly ephemeral target.
- Rebuild the Elasticsearch projection from PostgreSQL and verify fallback behavior.
- Exercise clean-file and EICAR scanner probes in an isolated test environment.
- Review dependency and container findings, certificate expiry, access roles, retained data, and backup aging.
- Test incident contacts and escalation paths.

The concrete signals and alert suggestions are in the [monitoring runbook](runbooks/monitoring.md). Backup commands and
destructive-operation guards are in the [backup and restore runbook](runbooks/backup-restore.md).

## Incident and privacy handling

Do not place credentials, access tokens, candidate records, résumé contents, signed URLs, or message bodies in issues
or general-purpose logs. For a suspected compromise or privacy incident:

1. Follow the [incident-response runbook](runbooks/incident-response.md).
2. Preserve necessary evidence in an access-restricted location.
3. Contain affected credentials, services, or access paths without destroying authoritative records.
4. Coordinate controller, legal, and notification decisions with the actual operator.
5. Record remediation and verify the complete affected workflow before restoring normal traffic.

Candidate-rights behavior and unresolved controller obligations are summarized in the
[privacy guide](privacy.md). Security controls and review boundaries are documented in
[security and privacy](security.md).

## Operator-controlled decisions

The repository cannot select the production host, domain, certificate, secret store, external endpoints, backup
destination, monitoring channel, retention schedule, legal basis, controller identity, support address, security
contact, CODEOWNERS identity, or repository license. A public launch remains blocked until the responsible owner has
made and documented those decisions.
