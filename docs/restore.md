# Backup and local recovery

## Back up a consistent copy

Use a trusted host with Bash, the PostgreSQL client matching the server, tar and shasum. Mount two independent encrypted destinations outside the application. Grant the database and media operator access to the data destination only. A separate custodian controls the key vault. Files are private by mode but the scripts do not encrypt the volumes.

1. Pause writers, scheduled dispatch and workers. Wait for transactions and uploads to finish. A database snapshot alone cannot make the media archive consistent.
2. Set PGHOST, PGPORT, PGDATABASE and PGUSER for the intended database. Use a protected PostgreSQL password file. Inject APP_KEY, APP_PREVIOUS_KEYS and GUEST_INDEX_KEY through a secret manager. Never print them or use shell tracing.
3. Run the following command with existing root directories. The script makes a new directory under each destination and prints the common identifier. It fails on reused names.

```bash
scripts/backup.sh storage/app /mnt/data-backups /mnt/key-vault
```

4. Check the exit status and require both data checksums, a readable dump catalogue and the matching keys with the custodian. Treat partial directories as failed attempts. Resume writers when the copy is complete. Keep independent off-site copies according to the owner's retention policy. Back up after key rotations and before risky migrations. Schedule backups through the infrastructure operator during a coordinated write pause.
5. The dump includes application data and schema, not cluster roles. Preserve the PostgreSQL version, required extensions, release commit and external credentials in the operations inventory. If using remote object storage, preserve its versioned objects separately.

## Restore drill

Use a separate trusted local machine with outbound mail, integrations, workers and scheduler disabled. Accept only a trusted backup. SHA-256 detects corruption but cannot authenticate a malicious archive.

1. Set PGHOST to 127.0.0.1, PGPORT to the local port and PGUSER to a local role allowed to create a database. Choose an unused database name ending in _test and a new storage directory. Leave the application disconnected.
2. Run the command below. It verifies both checksums, creates a database from template0 and restores without source roles or grants. It refuses an existing database or storage path. If it fails, preserve the evidence and retry with new names.

```bash
PGHOST=127.0.0.1 PGDATABASE=roommah_restore_drill_test \
    scripts/restore.sh /mnt/data-backups/IDENTIFIER /srv/drills/IDENTIFIER
```

3. Use the matching release in an isolated testing environment. Point it only at the restored database and restored storage. Have the key custodian inject all three matching values from the separate key set. Never source a backup as executable shell code. Never generate a replacement APP_KEY.
4. Compare counts by property for rooms, reservations, payments, folios and audits. Reconcile ledger sums. Check a representative private file, decrypt a known test value and verify its identity lookup HMAC. Check migration status before considering any upgrade. Record the identifier, duration and results without guest data.
5. Keep all traffic disconnected. A restore drill gives no authority to replace live data. Production cutover, cleanup and retention decisions belong to the owner.

## Local evidence

On 2026-12-15, PostgreSQL 18.7 restored synthetic backup 20261215T021631Z-roommah_load24_test into a newly created roommah_restore24_test. Both files passed SHA-256. The copy contained 100 rooms, 7,300 reservations, 7,300 folios, 7,300 payments, 730 audits and a ledger sum of 0.00. An isolated private test file decrypted with the recovered application key and verified with the recovered guest index key. The drill used temporary directories and generated keys. No live archive, external vault or remote object store was accessed.
