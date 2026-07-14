# PostgreSQL backup and restore runbook

Named Docker volumes are persistence, not backups. PostgreSQL is the durable application authority; Redis cache and
queue state is disposable. Private resume objects live in S3-compatible storage and require a versioned, encrypted
backup/lifecycle policy coordinated with PostgreSQL scan/path metadata before real uploads.

## Required policy decisions

The operator must approve RPO/RTO, backup frequency, retention, encryption, off-site replication, access roles,
legal-hold behavior, and how expired personal data ages out of backups. Never put dumps in Git, CI artifacts, chat,
or an unencrypted shared folder.

## Create a backup

Run with PostgreSQL client tools matching the server major version:

    export PGHOST=postgres.example.internal PGPORT=5432 PGDATABASE=delo_hub PGUSER=backup_operator
    export PGPASSWORD='read-from-a-secret-manager'
    scripts/backup/postgres-backup.sh --output /secure/backups/delo-hub-20260713T120000Z.dump

The script writes a custom-format dump with restrictive permissions, validates its catalog, and creates a SHA-256
sidecar. It refuses existing targets. The --overwrite option is the explicit confirmation required to replace a
dump and its checksum; prefer a new timestamped name instead.

Copy both files to encrypted off-site storage and verify object checksum, version, and retention there.

## Restore

Create a new empty database. Never point the command at the live database:

    export PGHOST=restore-postgres.example.internal PGPORT=5432 PGDATABASE=delo_hub_restore PGUSER=restore_operator
    export PGPASSWORD='read-from-a-secret-manager'
    scripts/backup/postgres-restore.sh \
      --input /secure/backups/delo-hub-20260713T120000Z.dump \
      --confirm-target delo_hub_restore

The restore script requires exact target-name confirmation, verifies that the sidecar names and hashes the selected
dump, rejects maintenance databases, rejects any target containing user tables, restores in one transaction, and
never passes pg_restore --clean.

## Restore exercise

Use a disposable PostgreSQL instance or a role permitted to create and drop test databases:

    scripts/backup/postgres-restore-test.sh \
      --input /secure/backups/delo-hub-20260713T120000Z.dump \
      --confirm-ephemeral-test

The explicit flag permits the script to create and remove only a uniquely prefixed test database. Pass
--keep-database to preserve it for manual inspection. Verify row counts, authorization-critical records, private
file references, and application smoke tests before declaring the backup usable.

## Disaster recovery

1. Declare incident ownership and stop writes if continued writes increase loss.
2. Preserve logs and record the recovery point.
3. Restore to a new database; do not restore over the damaged database.
4. Validate migrations, counts, integrity, application flows, queue behavior, referenced private objects, quarantine
   versus clean paths, and clean-only access. Missing or inconsistent objects must remain unavailable; never repair a
   scan state by manually marking it clean.
5. Switch application credentials or endpoint only after approval.
6. Retain the prior database until recovery and privacy obligations permit disposal.
7. Record actual RPO/RTO and corrective actions.
