# Smart Helmet database — attached ER diagram and approved requirements

The canonical SQL is [config/schema.sql](../config/schema.sql). It implements the five core entities from `IMG_5798.heic`, with the later supervisor, worksite, hazard-status and fixed-admin requirements. XAMPP database: **smart_helmet**, MariaDB on port **3307**.

The existing database already contains these core entities and relationships. The SQL has been consolidated into complete CREATE TABLE definitions so new installations no longer depend on embedded upgrade steps. Existing records do not need to be dropped or recreated.

## Core relationships

```mermaid
erDiagram
    USERS o|--o{ VOICE_MESSAGES : sends
    HELMETS ||--o{ VOICE_MESSAGES : receives
    USERS o|--o{ WORKERS : supervises
    WORKERS o|--o{ HELMETS : assigned
    HELMETS ||--o{ SENSOR_DATA : records
    HELMETS ||--o{ ALERTS : generates
    SENSOR_DATA o|--o{ ALERTS : explains
    USERS o|--o{ ALERTS : acknowledges
```

A helmet can be unassigned. Every sensor reading and alert must identify a helmet. An alert may omit its sensor link and acknowledging user. When an alert references a reading, the reading must belong to the same helmet.

## 1. users — USER in the drawing

| Column | SQL type | Meaning |
|---|---|---|
| user_id | INT UNSIGNED, primary key, auto-increment | Account ID |
| name | VARCHAR(100) | Account holder name |
| email | VARCHAR(254), unique | Login email |
| password_hash | VARCHAR(255) | PHP password hash, never a plain password |
| role | ENUM(admin, supervisor) | Account role |
| created_at | DATETIME | Creation time |
| admin_slot | Generated TINYINT, unique | Internal enforcement of a single admin |

The existing admin is retained. A unique index blocks a second admin; triggers prevent deleting the existing admin or changing its role or ID. Profile/password maintenance remains possible. A completely empty installation must provision its first admin before use.

## 2. workers — WORKER in the drawing

| Column | SQL type | Meaning |
|---|---|---|
| worker_id | INT UNSIGNED, primary key, auto-increment | Worker ID |
| name | VARCHAR(100) | Worker name |
| department | VARCHAR(50), nullable | Department |
| phone | VARCHAR(20), nullable | Phone number |
| created_at | DATETIME | Record creation time |
| supervisor_id | INT UNSIGNED, nullable foreign key | Assigned supervisor |
| supervisor_role | ENUM(admin, supervisor), constrained to supervisor | Internal enforcement that the assigned account is a supervisor |
| location_name | VARCHAR(255), nullable | Registered worksite |

The last three columns support the approved supervisor filtering workflow. There are no worker latitude/longitude columns. Workers are personnel records, not login accounts.

## 3. helmets — HELMET in the drawing

| Column | SQL type | Meaning |
|---|---|---|
| helmet_id | INT UNSIGNED, primary key, auto-increment | Helmet ID |
| worker_id | INT UNSIGNED, nullable foreign key | Assigned worker |
| serial_number | VARCHAR(50), unique | Device identifier |
| status | ENUM(active, maintenance, retired) | Equipment lifecycle |
| last_seen | DATETIME, nullable | Last device contact recorded by ingestion |

A worker can have multiple helmets. This equipment lifecycle status is separate from the worker's SAFE/DANGER/OFFLINE/UNKNOWN status.

## 4. sensor_data — SENSOR_DATA in the drawing

| Column(s) | SQL type | Meaning |
|---|---|---|
| data_id | BIGINT UNSIGNED, primary key, auto-increment | Reading ID |
| helmet_id | INT UNSIGNED, required foreign key | Reporting helmet |
| recorded_at | DATETIME(3) | The drawing's timestamp, stored in UTC |
| temperature | FLOAT, nullable | Celsius |
| humidity | FLOAT, nullable | Relative humidity, 0–100% |
| gas_level | SMALLINT UNSIGNED, nullable | Raw ADC value, 0–4095; not calibrated ppm |
| acceleration_x, acceleration_y, acceleration_z | FLOAT, nullable | Acceleration axes |
| gyro_x, gyro_y, gyro_z | FLOAT, nullable | Gyroscope axes |
| flame_detected, fall_detected, impact_detected | BOOLEAN, nullable | Diagram hazard flags |
| helmet_worn, sos_pressed | BOOLEAN, nullable | Helmet wearing and SOS |
| gas_detected, temperature_detected, humidity_detected | BOOLEAN, nullable | Later-approved hazard flags |
| battery_percentage | DECIMAL(5,2), nullable | Reserved existing storage; hidden in the supervisor interface |

Flags use 0 for false, 1 for true and NULL for unavailable. The application derives safety from recent measurements and flags; it does not treat missing data as SAFE. Stale data is OFFLINE with last-known safety retained. No new battery-monitoring feature is introduced by retaining its existing optional column.

## 5. alerts — ALERT in the drawing

| Column | SQL type | Meaning |
|---|---|---|
| alert_id | BIGINT UNSIGNED, primary key, auto-increment | Alert ID |
| helmet_id | INT UNSIGNED, required foreign key | Relevant helmet |
| data_id | BIGINT UNSIGNED, nullable foreign key | Related reading |
| acknowledged_by | INT UNSIGNED, nullable foreign key | User who acknowledged it |
| alert_type | ENUM | fall, impact, gas, flame, sos, helmet_not_worn, temperature, humidity |
| message | TEXT | Event description |
| status | ENUM(new, acknowledged, resolved) | Alert lifecycle |
| triggered_at | DATETIME(3) | Event creation time, UTC |
| acknowledged_at | DATETIME(3), nullable | Acknowledgment time, UTC |

Acknowledged user and time must either both be absent or both be present. Acknowledged alerts enter the history view. Acknowledgment does not change the worker's sensor-derived safety status.

## Deliberate physical differences from the handwritten drawing

- Singular entity names are implemented using the app's existing plural table names. The diagram's `timestamp` is `recorded_at`.
- Reading/alert IDs use BIGINT for capacity, and timestamps retain millisecond precision.
- Login emails retain VARCHAR(254), avoiding truncation of existing valid addresses.
- Roles and lifecycle statuses use constrained ENUM values rather than unrestricted VARCHAR values.
- The gas column retains the existing integer ADC contract rather than FLOAT. Changing to calibrated fractional gas values would require a separate ingestion change.
- Optional assignments and unavailable measurements support unassigned equipment and UNKNOWN readings.

## Existing auxiliary tables

`emergency_institutions` and `emergency_service_categories` are outside the five-table ER core. Their existing data is preserved; this database step does not implement generative AI. The eighth table, `voice_messages`, links a supervisor and target helmet to the message text, queue status, delivery timestamps and any error.

## Open and manage the database

Open [phpMyAdmin](http://localhost/phpmyadmin/index.php?route=/database/structure&db=smart_helmet). Start Apache and MySQL in XAMPP Manager if the database is unavailable. See [record management](MANAGE-RECORDS.md) for adding/deleting workers and supervisors and for linked-record restrictions.

Use `config/schema.sql` only for a new database. Existing `smart_helmet` is retained. Private full SQL exports are in `database/backups/` and are excluded from Git. Neither the hosted database nor the private Drive copy is changed by this schema-consolidation step.

## Observed schema diagram — 4 November 2026

See [the current diagram](diagrams/CURRENT-SCHEMA.png), [scalable SVG](diagrams/CURRENT-SCHEMA.svg), and [comparison with the original picture](diagrams/SCHEMA-COMPARISON.md). This snapshot was verified against Alwaysdata. XAMPP was stopped during the inspection.
