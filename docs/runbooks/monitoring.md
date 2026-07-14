# Monitoring runbook

The current API and Nginx health routes are liveness signals. They are not proof that PostgreSQL, Redis, SMTP, queue
workers, scheduler, Elasticsearch, RabbitMQ, private object storage, ClamAV, backups, or third-party processors are
healthy.

## Minimum signals

- HTTP availability, latency percentiles, 4xx and 5xx rates, and deployment SHA.
- PostgreSQL connections, storage, slow queries, backup age, and migration failures.
- Redis availability, memory and evictions, queue depth and oldest age, and failed jobs.
- Worker restarts, terminal job failures, scheduler heartbeat, alert dispatch lag, resume-scan/redrive lag, and
  expiration runs.
- Elasticsearch cluster/index health, projection age/failures, fallback-search ratio, and rebuild results.
- RabbitMQ connection/confirm failures, outbox pending/oldest age, retry attempts, and publish latency.
- Privacy-request failures and abandoned erasure-staging cleanup without logging identities or exported payloads.
- SMTP failures and retries without recording recipient addresses or message bodies.
- Private object-storage reachability/capacity/errors, quarantine growth, pending/error scan age, exhausted scan
  attempts, clean-object release failures, and signed-download errors without recording keys or signed URLs.
- ClamAV reachability, latency, timeouts, signature freshness, update failures, EICAR-check results, and resource
  saturation without logging document bytes or identity-linked malware signatures.
- Nginx, PHP, and container restarts and resource saturation.

The bundled privacy-minimized Nginx and Laravel stderr logs are plain text. When an operator selects a collector,
normalize them to structured JSON with a correlation ID while continuing to exclude authorization headers, cookies,
passwords, invitation tokens, signed URLs, CV content, cover messages, notes, notification bodies, client IP/user-agent
identifiers, and unnecessary contact data. Audit records remain a separate minimized product record.

## Suggested alerts

| Signal | Initial trigger |
| --- | --- |
| Public health unavailable | 3 consecutive checks |
| 5xx ratio | Above 2% for 5 minutes with a minimum request count |
| Queue oldest age | Above 5 minutes |
| Failed jobs | Any sustained non-zero count |
| Resume quarantine | Oldest pending/error scan above the approved SLO, any exhausted scan, or unexpected growth |
| ClamAV | Unreachable, stale signatures, repeated timeout/error verdicts, or failed scheduled clean/EICAR check |
| Private object storage | Read/write/move failures, access-policy drift, or capacity/lifecycle alarm |
| Scheduler heartbeat | Missing for 5 minutes |
| Search projection | Cluster red, repeated fallback, or projection oldest age above the approved SLO |
| Domain outbox | Oldest unpublished event above 5 minutes or repeated confirm failure |
| Backup age | Exceeds approved RPO |
| PostgreSQL or Redis capacity | Above 80%, urgent above 90% |

Tune thresholds against staging load and expected traffic. Route alerts to an owned, tested channel.

## Triage

1. Correlate the alert with deployment and infrastructure changes.
2. Check Compose status and bounded logs; do not paste secrets or personal data into tickets.
3. Check failed jobs and queue age before retrying. Make repeated email side effects safe first; never manually mark a
   resume clean or move it out of quarantine.
4. Verify database, object storage, and ClamAV capacity/reachability. Use only the built-in clean/EICAR stream checks;
   do not copy a user's CV into a ticket or ad-hoc scanner command.
5. Escalate through incident-response.md when security, integrity, or personal data may be involved.

## External blockers

Select and configure the metrics, logging, and error-tracking provider, retention region, access roles, notification
channel, on-call ownership, synthetic probe, and privacy filters. The repository deliberately contains no provider
DSN.
