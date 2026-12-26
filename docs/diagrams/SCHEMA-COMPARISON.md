# Handwritten diagram compared with the current database

Compared on 4 November 2026 against IMG_5798.heic and live table metadata from the Alwaysdata database `nexbyte_helmet`. XAMPP was stopped during this inspection, so its current schema was not independently verified. This task produced documentation from schema metadata and did not execute schema changes.

## Main differences

| Your picture | Current database |
|---|---|
| Five tables: USER, WORKER, HELMET, SENSOR_DATA, ALERT | Seven tables: the five core tables plus emergency_institutions and emergency_service_categories |
| USER, WORKER, HELMET and ALERT use singular names | users, workers, helmets and alerts use plural names |
| Attribute labels use hyphens in the handwriting | SQL identifiers use underscores |
| USER has six attributes | users adds the generated, unique admin_slot column |
| USER email is VARCHAR(100), role is VARCHAR(20) | email is VARCHAR(254), role is ENUM('admin','supervisor') |
| WORKER contains worker ID, name, department and phone | workers also contains created_at, supervisor_id, supervisor_role and location_name |
| No supervisor assignment relationship | workers(supervisor_id, supervisor_role) references users(user_id, role) |
| HELMET status is VARCHAR(20) | status is ENUM('active','maintenance','retired') |
| SENSOR_DATA uses timestamp | The column is recorded_at with DATETIME(3) precision |
| SENSOR_DATA data ID and ALERT alert ID are INT | They are BIGINT UNSIGNED and auto-increment |
| SENSOR_DATA gas_level is FLOAT | It is SMALLINT UNSIGNED, constrained to raw ADC values 0–4095 |
| Five Boolean flags appear in SENSOR_DATA | Those five remain, plus gas_detected, temperature_detected and humidity_detected |
| No battery field | battery_percentage exists as nullable DECIMAL(5,2), reserved in storage and hidden in the current interface |
| ALERT alert_type is VARCHAR(50), status is VARCHAR(20) | Both use ENUM values |
| ALERT data_id references a sensor record | (data_id, helmet_id) is a composite foreign key, ensuring the reading and alert belong to the same helmet |
| Acknowledging user and time are optional | They remain optional, with checks requiring both together and a user for acknowledged status |
| No fixed-admin enforcement shown | Unique admin_slot and two triggers protect the existing admin identity and prevent a second admin |
| Nullability is written explicitly for only a few fields | The current diagram reports the actual NULL setting for every column |

The current primary IDs are unsigned and auto-increment. Helmet assignment can be absent. Sensor measurements and flags may be NULL when unavailable. SQL BOOLEAN appears as TINYINT(1) in MariaDB metadata. Ordinary indexes, uniqueness constraints, default values and validation checks are fully listed in CURRENT-SCHEMA.sql.

## Relationships in the current schema

- A supervisor may have zero or many workers. Each worker may have zero or one assigned supervisor. The role component is constrained to supervisor.
- A worker may have zero or many helmets. Each helmet may have zero or one assigned worker.
- A helmet may have zero or many sensor records. Every sensor record has one helmet.
- A helmet may have zero or many alerts. Every alert has one helmet.
- A sensor record may be referenced by zero or many alerts. Each alert may have zero or one linked sensor record, for the same helmet.
- A user may acknowledge zero or many alerts. Each alert may have zero or one acknowledging user. The handwritten notes explicitly identify USER as the referenced table for acknowledged_by.
- An emergency institution may have zero or many category entries. Each category entry belongs to exactly one institution. Its primary key combines institution_id and service_type.

Every foreign key uses restrictive parent deletion. Cardinalities describe what the database permits, including empty collections.

## Additional tables

`emergency_institutions` stores emergency-service directory information and source verification metadata. Its latitude and longitude belong to institutions. Workers have no coordinate fields.

`emergency_service_categories` links an institution to service types. These two tables are present in the current database and therefore appear in the generated diagram.

## Files

- CURRENT-SCHEMA.png — high-resolution diagram for viewing and sharing.
- CURRENT-SCHEMA.svg — scalable diagram with selectable text.
- CURRENT-SCHEMA.sql — observed CREATE TABLE and trigger definitions, with live auto-increment counters removed. No records or credentials are included. Use it only with a separately selected empty database if reproducing this snapshot.

The diagram preserves the live column order. In sensor_data, battery_percentage precedes the three later-added hazard flags. That order differs from the consolidated fresh-install SQL while describing the same set of columns.
