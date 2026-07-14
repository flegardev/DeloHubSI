# Security policy

## Supported code

Only the current default branch and explicitly published releases receive security fixes. This project is not yet
approved for real personal data or production users.

## Reporting

Do not open a public issue for an exploitable vulnerability or include secrets, CVs, candidate details, signed URLs,
or production data in a report. Use the repository's private GitHub Security Advisory reporting channel.

Include:

- affected commit or release;
- concise impact and prerequisites;
- minimal fictional-data reproduction;
- whether credentials or personal data may be exposed;
- suggested mitigation, if known.

The repository owner must configure a monitored private contact and response expectations before public launch.
Until that exists, do not send sensitive evidence.

## Response posture

Maintainers should acknowledge privately, reproduce with fictional data, assess affected trust and privacy
boundaries, coordinate a fix and disclosure, rotate exposed credentials, and follow
docs/runbooks/incident-response.md. No response-time SLA is promised until an operator and on-call owner exist.
