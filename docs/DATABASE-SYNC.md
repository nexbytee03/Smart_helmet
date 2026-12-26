# XAMPP and Alwaysdata synchronization

## Fresh start — October 30, 2026

Both project databases were backed up before clearing the application records. Each existing admin account is retained with its original credentials. Supervisors, workers, helmets, telemetry, alerts, and emergency-directory records were removed. The website structure and unrelated XAMPP databases are unchanged. Do not run `tools/setup_demo.php` or import demo SQL into these databases: those tools deliberately create sample records.

## Adding supervisors

On the website, log in as admin and open **Manage supervisors**. Save a name, unique email and password (at least 12 characters). The form inserts a `users` record with role `supervisor` and a PHP password hash.

In XAMPP phpMyAdmin, select `smart_helmet` → `users` → **Insert**. Supply `name`, unique `email`, a PHP `password_hash()` result in `password_hash`, and `role = supervisor`. Leave `user_id` automatic, `created_at` at its default and the generated `admin_slot` untouched. Plaintext passwords or MySQL MD5/SHA functions do not produce a compatible login hash. Prefer the admin form to create passwords.

The website reads its hosted database on each request. Refresh **Manage supervisors** after synchronization to see SQL-created accounts. Workers are separate records in `workers`; adding a worker does not create a supervisor login.

## Background service on this Mac

The private configuration is `deployment/sync/config.json`. A macOS user LaunchAgent, `net.nexbyte.database-sync`, runs `tools/sync/engine.py` with that configuration. It polls every 15 seconds after each completed cycle, over authenticated SSH. Allow additional time for the network/database requests. This is eventual synchronization, not an instant shared database.

The Mac must be awake, connected to the internet, logged into the configured macOS account, and XAMPP MySQL must be running. When it is unavailable, the hosted website continues working. Synchronization resumes when connectivity returns. Schema changes and admin profiles/passwords are **not** synchronized. Both databases retain their own admin credentials.

Check `deployment/sync/state/status.json`: `ok: true` and a recent `checked_at` indicate a successful check. A failure/conflict pauses propagation and records a short reason there. The service does not send notifications. After moving the project folder, update the absolute paths in the private configuration and LaunchAgent before restarting it.

Manual check (when the background agent is stopped):

```sh
python3 tools/sync/engine.py --config deployment/sync/config.json --once
```

On macOS, inspect with `launchctl print gui/$(id -u)/net.nexbyte.database-sync`. Stop with `launchctl bootout gui/$(id -u)/net.nexbyte.database-sync`; start with `launchctl bootstrap gui/$(id -u) ~/Library/LaunchAgents/net.nexbyte.database-sync.plist`.

## Conflicts and limitations

The engine compares both sides against the previous synchronized state. One-sided additions, edits and deletions propagate. Different edits to the same record, delete-versus-edit, and simultaneous inserts using the same ID pause for review. Foreign-key and unique-key failures also block the transaction. Do not delete baseline/journal files to bypass a conflict. Back up and reconcile the affected records with the pending journal before resuming.

Each database application is transactional and checks its expected state under locks. A private durable journal lets a retry finish an interrupted operation without applying it twice. There is no cross-server distributed transaction: one endpoint can temporarily be ahead; if another edit intervenes, review is required. Full-table snapshots are intended for this small project, not high-volume continuous telemetry.

The CLI bridge is not a public web endpoint. SSH keys, synchronization snapshots (which include supervisor password hashes), journals, credentials and backups remain private and Git-ignored. The program never automatically resolves conflicting values or changes the admin. Application deletion guards still apply.

## Recovery

Local pre-reset backup: `database/backups/before-fresh-start-20261030.sql`. Hosted backup path is recorded privately in `/home/nexbyte/backups/latest-supervisor-backup`. Stop synchronization before restoring any backup; restoring old data is a separate operation and requires a reviewed new baseline. The current local export is `database/backups/smart_helmet-for-xampp.sql`.
