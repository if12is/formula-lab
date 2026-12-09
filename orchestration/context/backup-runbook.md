# Backup runbook (U-05 / U-10)

For the owner or whoever operates the server. All commands run from `apps/api`.

## What runs by itself
| When | Command | What |
| --- | --- | --- |
| daily 02:00 (`BACKUP_DAILY_AT`) | `backup:run` | `pg_dump` (custom format, one consistent snapshot) streamed through libsodium secretstream (XChaCha20-Poly1305) into `fl-backup-<UTC time>.flbak`, plus `<file>.manifest.json`; then prunes by the retention policy (owner decision 2026-12-07): the newest backup of each of the last `BACKUP_RETENTION_DAILY`=14 days, `BACKUP_RETENTION_WEEKLY`=8 ISO weeks and `BACKUP_RETENTION_MONTHLY`=12 months is kept (UTC, current period included), the rest is deleted; the newest backup is never pruned; a tier set to 0 is off, all three 0 keeps everything |
| 1st of the month 04:00 (`BACKUP_RESTORE_TEST_DAY/AT`) | `backup:restore-test` | restores the newest backup into a throwaway database `fl_restore_test_<time>`, compares row counts with the manifest, drops it |

The Laravel scheduler must be running (`* * * * * php artisan schedule:run` in cron). Every attempt, failed ones included, is appended to `backup_runs` (append-only): kind, status, file, SHA-256, sizes, duration, reason. **Check it**: a failed or missing row is the alarm; nothing else sends one yet.

## One-time setup
1. Generate the key: `php -r 'echo base64_encode(random_bytes(32));'` and put it in `.env` as `BACKUP_ENCRYPTION_KEY`.
2. **Keep a copy of that key somewhere else** (password manager, printed in a safe). Without it every backup is unreadable. It is never committed. Keep it separate from `APP_MASTER_KEY` (U-02), and keep a copy of `APP_MASTER_KEY` too: a restored database holds the formula composition encrypted with it.
3. Optional: `BACKUP_PATH` (default `storage/app/backups`). Put it on a different disk than the database. The PostgreSQL role needs CREATEDB (for the restore test); `pg_dump` and `pg_restore` must be on the PATH (or set `BACKUP_PG_DUMP_BINARY` / `BACKUP_PG_RESTORE_BINARY`).
4. **Off-site copy** (owner decision 2026-12-07: S3-compatible). `BACKUP_OFFSITE_ENABLED=true` makes every `backup:run` copy the encrypted file and then its manifest to the disk `backup_offsite` (`BACKUP_S3_*`; AWS S3, Backblaze B2, Cloudflare R2 or MinIO with `BACKUP_S3_ENDPOINT` and path style), compare size and SHA-256 of what arrived, and apply the same 14/8/12 retention there. A copy that arrives different is deleted and the run is recorded as FAILED (the local backup stays), so the readiness check and `backup_runs` tell you. The bucket only ever holds ciphertext; give it a key that can write and list but not delete if the provider allows (retention then needs a second credential or the provider's lifecycle rule). The `league/flysystem-aws-s3-v3` package is installed (owner decision 20, 2026-12-09) and the `backup_offsite` disk is env-driven (`BACKUP_S3_*`, no keys in the repo). It is OFF by default because the bucket and keys do not exist and the owner does not need them yet (decision 21): no failure-alert channel is wired either, so read `backup_runs`/the readiness check. The code was tested against a faked disk, never against a real bucket: do one `backup:run` by hand after switching it on and look at the bucket. A backup on the same machine does not survive losing the machine.

## Check a backup
`php artisan backup:verify [file]` (default newest): manifest signature (HMAC with the key), SHA-256 of the file against it, then a full authenticated decryption. A changed byte, a cut file, a wrong key or a missing manifest each fail with a clear message.

## Restore (trial first, always)
`php artisan backup:restore [file] --into=<new_scratch_db>`
- Verifies and decrypts first; creates the new database only afterwards, loads it all-or-nothing, prints key-table counts next to the manifest. Exit code 1 if any count differs.
- Refuses: the live database, the database the backup came from, any configured connection database, a database that already exists, an unsafe name. It never writes into an existing database.
- The scratch database stays for you to inspect (`psql <scratch_db>`); drop it when done: `DROP DATABASE <scratch_db>;`.

## Putting a restored database live (manual, after the trial passed)
The commands deliberately do not overwrite the live database. After a trial restore looks right:
1. Stop the app (maintenance mode) and the scheduler.
2. Rename the broken database aside and the scratch one into its place, in `psql` on the `postgres` database: `ALTER DATABASE formula_lab RENAME TO formula_lab_broken;` then `ALTER DATABASE <scratch_db> RENAME TO formula_lab;` (disconnect sessions first).
3. Start the app, open a few formulas, check the latest `audit_log` entries. Keep `formula_lab_broken` until you are sure.

## Recovery on a new server (the machine and its disk are gone)
You need three things from your password manager: `BACKUP_ENCRYPTION_KEY`, `APP_MASTER_KEY` (the restored composition is sealed with it) and the bucket keys.
1. Install the app, set the three values in `.env`, `BACKUP_OFFSITE_ENABLED=true`.
2. `php artisan backup:fetch-offsite` (the newest, or a name) copies the file and manifest into `BACKUP_PATH`; it never overwrites a local file and never decrypts.
3. `php artisan backup:verify` then `php artisan backup:restore --into=<new_db>` and go live as above. Proved end to end in `tests/Feature/Backup/EncryptedCompositionRestoreTest.php` (real `pg_dump`/`pg_restore`, test keys): the restored composition opens with the master key and stays shut without it.

## When something fails
- `BACKUP_ENCRYPTION_KEY` missing/invalid: set it (see above); the failed run is already in `backup_runs`.
- `pg_dump failed: ...`: the message carries the tool's own error (credentials, version mismatch, server down). Use a `pg_dump` at least as new as the server.
- Off-site copy failed (`backup_runs` row of kind backup, status failed, reason names the file): the disk is unreachable or the bucket/keys are wrong; the local backup is fine. Fix and run `backup:run` again.
- Counts differ after a restore: a real problem, do not rely on that backup; run `backup:run` again and test again.
