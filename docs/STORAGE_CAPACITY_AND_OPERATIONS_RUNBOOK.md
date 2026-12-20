# SchoolPilot Storage Capacity and Operations Runbook

## Purpose

This runbook explains how platform operators should inspect tenant storage, respond to quota warnings, protect school data, and plan infrastructure capacity. It complements the Render deployment checklist and the read-only Platform Storage Monitoring dashboard.

## What the dashboard measures today

Open **Platform Admin → Storage monitoring** (route: \`/platform/storage\`).

| Metric | Current measurement |
|---|---|
| Per-school database footprint | Tenant SQLite database file plus its \`-wal\` and \`-shm\` sidecars when present |
| Per-school file footprint | All files beneath the school's \`schools/{slug}\` directory on the Laravel public disk, including school logos and student passport photographs |
| Database/file quota | Logical allowances from the recognized subscription plan in the central plan catalogue |
| Platform aggregate | Sum of the measured tenant footprints and configured quotas |

The dashboard is read-only. It does not report the actual Render disk's provisioned capacity or free space.

### Measurement boundaries

The figures are not a complete physical-disk accounting:
- SQLite database, WAL, and SHM sizes are a snapshot; WAL size may vary with active writes and checkpointing.
- School file measurements exclude backups, temporary uploads, app/runtime files, logs, and files outside the tenant directory.
- Logical plan quotas are not a reservation of physical disk space. Schools may use less than their allowance.
- A missing or custom quota must be reviewed in the plan catalogue; do not treat it as unlimited or assign an assumed value.
- File quota enforcement currently covers school logo uploads and student passport photographs uploaded during individual enrollment, student edits, and ZIP/CSV imports. It does not cover files stored outside \`schools/{slug}\`, backups, temporary uploads, or every possible application upload path.

## Responding to usage warnings

### At 80% or higher

1. Open the platform storage dashboard and identify the tenant and the resource near its limit.
2. Confirm the tenant's plan and configured allowance in **Subscription plans**.
3. Review school-specific uploaded files and the tenant database growth trend, if available.
4. Contact the school administrator with a clear notice of current usage and plan allowance.
5. If the school's legitimate needs exceed the plan, propose a plan upgrade or quota adjustment approved by the platform owner.
6. Record the operational action in the platform's normal support/audit workflow.

### At or above 100%

1. Do not delete student, staff, financial, or academic records to make room.
2. Do not manually delete SQLite database, WAL, or SHM files. Deleting a sidecar while the database is active can cause data loss or corruption.
3. Confirm the usage reading and identify which quota has been reached.
4. Arrange an approved plan/quota change or infrastructure capacity increase.
5. If database growth threatens service stability, follow the incident process and schedule a controlled maintenance window.
6. Create and securely verify a backup before any disk resizing, data cleanup, or migration.
7. Test any restore or migration in an isolated environment before changing production data.

## Render disk capacity planning

Logical per-school quotas must not be summed and treated as an exact disk-sizing target. Actual provisioned disk needs to account for:
- Actual utilization across all tenant databases and files.
- SQLite WAL/SHM sidecars and temporary operational files.
- Central registry and Laravel runtime data stored on the persistent disk.
- Backup staging space if archives are created on the same disk.
- Growth headroom and maintenance operations.

Use the Render service's own disk-capacity/free-space metrics and billing configuration for physical capacity. The platform storage dashboard is a tenant-level usage view, not a replacement for host-level monitoring.

### SQLite deployment constraint

The current database-per-school SQLite architecture is intended for one application instance with a persistent disk. Do not horizontally scale multiple app instances against the same SQLite files. WAL mode does not remove the single-host deployment constraint.

Before the product needs multiple app instances, higher sustained concurrent writes, or independent file storage scaling, plan and test:
- Migration of tenant data to a managed database architecture (PostgreSQL is the likely next candidate).
- S3-compatible object storage for uploads and off-host backups.
- Tenant-aware storage keys, authorization, and migration tooling.
- Backup/restore automation and tested recovery objectives.
- Load and concurrency testing before production cutover.

## Backup and recovery safety

Use the procedure in [Render deployment and release checklist](RENDER_DEPLOYMENT.md#creating-and-verifying-a-schoolpilot-backup).

- Backups contain sensitive student/staff data; restrict access and use private transfer.
- Keep a verified copy outside Render.
- A ZIP and its manifest are not sufficient evidence of recoverability; conduct a restore drill in an isolated environment.
- Do not resize, detach, recreate, or replace a persistent disk before creating and verifying an off-host backup.
- The current backup command is operator-invoked; recurring off-site backup automation is a separate operational task. After creating an archive, run `php artisan schoolpilot:backup:verify /absolute/path/to/backup.zip` before transferring it off-host. The verifier checks the ZIP structure, manifest file list, SHA-256 checksums, and SQLite `PRAGMA integrity_check` for every database snapshot. A successful verification is necessary but does not replace a restore drill in an isolated environment.
- To rehearse recovery, run `php artisan schoolpilot:backup:restore /absolute/path/to/backup.zip --destination=/absolute/path/to/new-restore-directory` on a trusted machine or isolated service. The destination must be a new path whose parent already exists; the command refuses existing paths and any destination overlapping configured live database/upload directories. It verifies the archive first, stages the files privately, and publishes the completed restore with a directory rename. The resulting directory contains `central.sqlite`, `tenants/*.sqlite`, and `public/` uploads. It does not connect the restored files to the running application or replace live data.

## Operator checklist

- [ ] Review tenant storage dashboard periodically.
- [ ] Verify plan catalogue quotas are configured for all paid plans and trials.
- [ ] Review tenants with missing/custom quotas.
- [ ] Inspect actual Render disk capacity and free-space indicators independently.
- [ ] Verify each backup archive with `schoolpilot:backup:verify` before off-host transfer.
- [ ] Keep one known-good verified off-host backup.
- [ ] Run `schoolpilot:backup:restore` into a new isolated directory and inspect the restored databases and uploads.
- [ ] Avoid deleting tenant data or SQLite sidecars as a quota remedy.
- [ ] Revisit PostgreSQL and object storage before multi-instance scaling.

## Status of future controls

The following remain follow-up engineering/operations work, not capabilities promised by the current dashboard:
- Host-level disk free-space monitoring and alerts.
- Accounting for upload locations outside \`schools/{slug}\`, backups, and temporary storage.
- Universal hard database quota enforcement across every write path.
- Scheduled usage snapshots, growth trend charts, and notifications.
- Automated off-site backups and retention policies.
- Object storage integration and multi-instance-ready database architecture.
