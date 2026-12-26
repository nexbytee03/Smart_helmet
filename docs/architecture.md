# Software architecture

## Request flow

```mermaid
flowchart LR
    Admin[Admin browser] --> PHP[PHP pages and actions]
    Supervisor[Supervisor browser] --> PHP
    Simulator[Gateway simulator or JSON client] --> API[API key protected ingestion]
    PHP --> DB[(MySQL / MariaDB)]
    API --> DB
    DB --> Poll[Session protected polling API]
    Poll --> Supervisor
```

Admin pages manage supervisors, workers and helmets. Supervisors see only currently assigned workers.
`common/auth.php` handles sessions, roles and CSRF checks; `config/db.php` provides the shared MySQLi connection.
`api/receive_data.php` validates incoming data, resolves a registered helmet, and commits readings and alerts together.
`api/get_worker_data.php` supplies dashboard updates under the logged-in supervisor's scope.
Worker status is derived from the latest sensor data. Fresh complete measurements and clear flags are required for SAFE; fresh hazards produce DANGER. Readings older than 60 seconds are OFFLINE with last-known status. Never-seen or incomplete fresh readings are UNKNOWN.

Registered-worksite filtering always includes the logged-in supervisor assignment constraint. Worker details expose the latest 60 chronological samples per helmet for Chart.js graphs. Worker coordinates are removed from schema and forms; battery is reserved in storage but omitted from supervisor responses. Unacknowledged alerts remain on worker details. Only acknowledged records appear in alert history; acknowledgment never changes telemetry status.

## Data model

Core tables: users, workers, helmets, sensor_data and alerts.
Workforce records are created and assigned through the admin portal.
Emergency institutions and service categories support the implemented directory import utilities.
They are data preparation only; there is no connected recommendation model.

## Deployment boundary

Alwaysdata serves `/home/nexbyte/www`, containing the public wrapper, rewrite rules and the seven allowlisted public CSS/JavaScript assets.
The application lives at `/home/nexbyte/helmet`; the router allowlists public endpoints and assets.
Database configuration and gateway keys remain outside the document root.
The proxy terminates TLS; wrappers recognize the forwarded HTTPS scheme for secure sessions.
The local PHP development server uses `router.php` directly.

## Verification and scope

Syntax checks and dataset validation were rerun for the portfolio cleanup.
Hosted admin/supervisor login, access guards, secure cookies and HTTPS redirects were verified during deployment.
See START-HERE.md for local integration-test requirements; those tests must not target production.
No performance, penetration-testing or production-reliability certification is claimed.
Hardware firmware and generative AI integration remain outside the implemented software described here.

## Connection and timestamp labels

Worker details show each helmet's connection status separately from its safety status.
ONLINE means a recent sensor reading (within 60 seconds); it is not a separate hardware heartbeat.
OFFLINE means the latest reading is stale or has an invalid timestamp. UNKNOWN means no reading has arrived or the browser cannot reach the server.
“Last sensor update (UTC)” comes from the stored reading. “Dashboard refreshed” records the browser's last successful fetch and does not imply new telemetry.
On a server failure, current safety becomes UNKNOWN while the prior safety state and sensor timestamp remain visible. An earlier DANGER is retained even if it was already stale.

Run `python3 tests/run_connection_ui.py` for the isolated browser regression checks (requires PHP, MySQL, Node, Playwright and Chromium). Runtime paths can be supplied through the environment variables documented in that runner.

Public assets are served directly by Apache on the hosted site with one-day caching. Content-hashed query versions refresh changed assets; the local PHP router serves the same asset allowlist. Private files still pass through the router and remain blocked.
