# XAMPP database and phpMyAdmin setup

XAMPP provides the database server (MariaDB, labeled MySQL in its control panel), Apache and phpMyAdmin. Kiro edits SQL/PHP files; it does not host the database.

## This Mac

XAMPP 8.2.4 now runs on this Apple Silicon Mac through Rosetta. MariaDB 10.4.28 uses port **3307** and `/Applications/XAMPP/xamppfiles/var/mysql/mysql.sock`, alongside Homebrew MySQL on port 3306. The existing healthcare and other XAMPP databases were preserved.

- phpMyAdmin: http://localhost/phpmyadmin/
- Project database: `smart_helmet` (eight tables)
- Local project: http://127.0.0.1:8299/ (XAMPP PHP development server)
- Private database connection: `config/local.php`

Add workforce records through the admin portal. Both databases now start with only the existing admin; see [two-way synchronization](DATABASE-SYNC.md).

## Fresh installation

1. Open XAMPP Manager. Start MySQL and Apache. If another service occupies a port, choose a free XAMPP port rather than stopping unrelated projects.
2. Open `http://localhost/phpmyadmin/` (use Apache's configured port if different).
3. At the server level, choose **Import**, select `config/schema.sql`, and execute. The script creates `smart_helmet` and all eight tables. Do this only when that database does not already exist. Do not import the historical baseline or older migrations afterwards.
4. Copy `config/local.php.example` to `config/local.php`. Set the actual XAMPP database username/password. On this Mac use XAMPP's socket from the example; on Windows use host `127.0.0.1`, the XAMPP database port and `socket => null`. Environment variables override this file, so remove old HELMET_DB_* overrides from the terminal.
5. Use PHP 8.2+ with mysqli and mbstring. Run `php tools/setup_demo.php` only for a new installation; generated login details are in `.local-credentials.json`.
6. Start the portal with `php -S 127.0.0.1:8299 router.php`; open `http://127.0.0.1:8299/`. PHP may come from Herd while the database runs in XAMPP. No web framework or npm build is required.

## Preserve the existing project data

Export the existing database as SQL, including structure and data, before changing anything. Import that export into an empty XAMPP database instead of importing the fresh schema. Select that database in phpMyAdmin and import `database/migrations/004_remove_worker_coordinates.sql` if the export still has worker coordinates. This migration is rerunnable and removes only those two worker columns and their constraints. All worker, supervisor, helmet, reading and alert records remain.

A private export of the upgraded local database is prepared at `database/backups/smart_helmet-for-xampp.sql`. Create an empty `smart_helmet` database in XAMPP phpMyAdmin and import that export to retain the current local records. This export is excluded from Git. The clean schema and existing local records have now been imported into XAMPP.

Verify the eight tables, record counts and both role logins before switching `config/local.php`. In phpMyAdmin SQL, run `SELECT VERSION(), DATABASE();` to confirm the XAMPP database, and `SHOW COLUMNS FROM workers;` to confirm no latitude/longitude. Keep the original export private in `database/backups/`.

Do not run setup_demo against an imported existing database: preserve its existing credentials. The configured background service synchronizes non-admin data with Alwaysdata while this Mac and XAMPP are available; see [DATABASE-SYNC.md](DATABASE-SYNC.md).

## Apache serving (optional)

The PHP server above is the simplest local application runner. If serving through XAMPP Apache, configure a dedicated virtual host whose document root contains only a wrapper and rewrite rules, following `deployment-examples/alwaysdata/`. Adapt the absolute paths and omit Alwaysdata's environment loader. Keep the repository outside the public document root. The app uses root-relative routes; putting the entire repository under an htdocs subfolder is not a supported setup.

## Current dashboard rules

- Only assigned workers appear, including when filtering a registered worksite.
- Fresh explicit hazards or an unworn helmet produce DANGER. Fresh complete clear readings produce SAFE.
- Readings older than 60 seconds produce OFFLINE, with last-known status displayed. No readings/incomplete readings produce UNKNOWN. Future timestamps are treated as invalid/offline.
- Acknowledgment moves an alert to history but never clears a sensor hazard.
- Worker coordinates and battery display are absent. Optional battery storage is reserved for later.
- Charts show the latest 60 samples per helmet in chronological UTC order, with missing values left as gaps.
- RAG and outbound emergency messaging remain deferred.
