# Manage workers, supervisors and the fixed admin

## Using the project

Open http://127.0.0.1:8299/ and log in as the existing admin. The XAMPP account is currently `admin@helmet.example`; its password has not been reset. Hosted credentials are independent.

- **Manage workers:** add, edit or delete workers. Assign a supervisor and registered worksite as needed.
- **Manage supervisors:** add, edit or delete supervisors. The form creates a secure password hash automatically.
- Supervisor accounts cannot perform these management actions.

## Using phpMyAdmin

Open http://localhost/phpmyadmin/ and select `smart_helmet`.

- Worker records are in `workers`. Use **Insert**, **Edit** or **Delete**. `worker_id` is generated automatically. `supervisor_id` can be NULL or the ID of a supervisor in `users`; keep `supervisor_role` as `supervisor`.
- Supervisor accounts are rows in `users` with `role = supervisor`. `user_id` is automatic. Leave the generated `admin_slot` field alone. Supply a PHP `password_hash()` result in `password_hash`, not the plain password; the admin form handles this for you.
- The existing admin is permanent. A unique generated admin slot blocks adding another admin, including promoting a supervisor while an admin exists. Database triggers prevent deleting the admin or changing its user ID or role. Its profile and password can still be maintained without replacing the account.
- A new empty schema permits provisioning the first admin via `tools/setup_demo.php`. After provisioning, normal INSERT/UPDATE/DELETE operations retain exactly one admin. Database owners with schema-changing privileges can deliberately remove database protections; do not drop the index or triggers.

## Deleting linked records

Deletion is intentionally not cascading:

1. Before deleting a worker, unassign or reassign its helmets using **Manage helmets**. Deleting the worker does not erase the helmet's sensor readings or alerts. The current schema associates telemetry with helmets, so detaching a helmet also removes that worker's route to its old telemetry.
2. Before deleting a supervisor, reassign or unassign their workers.
3. A supervisor referenced as the person who acknowledged an alert must remain, preserving attribution. Such deletion is blocked with an explanation. No historical alerts are silently erased.

Use a database export before manual changes. The current export is private at `database/backups/smart_helmet-for-xampp.sql`.

For an existing installation, back up, confirm exactly one admin, and apply `database/migrations/005_fixed_admin.sql` once. New installations use the complete `config/schema.sql` and should not apply that migration again.

## Current fresh-start state

Only the preserved admin remains in each active database. Add real supervisors through the admin form or valid SQL users rows. See [DATABASE-SYNC.md](DATABASE-SYNC.md) for two-way propagation, password hashing, refresh timing and conflict handling. Do not run demo provisioning on these databases.
