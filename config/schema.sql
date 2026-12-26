-- NexByte: attached five-table ER diagram plus approved project requirements.
-- Complete fresh-install schema for XAMPP MariaDB. Import only into a NEW database.
-- See docs/DATABASE-SCHEMA.md for diagram mappings and retained auxiliary tables.
-- Existing smart_helmet is already compatible; do not drop it or rerun this file.
-- Application connections must also use UTC: SET time_zone = '+00:00'.
CREATE DATABASE smart_helmet CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE smart_helmet;
SET time_zone = '+00:00';

-- 1. USER in the attached diagram: admin and supervisor login accounts.
CREATE TABLE users (
    user_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(254) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('admin', 'supervisor') NOT NULL DEFAULT 'supervisor',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    -- Approved addition: at most one admin; triggers below preserve its identity.
    admin_slot TINYINT GENERATED ALWAYS AS (CASE WHEN role='admin' THEN 1 ELSE NULL END) STORED,
    UNIQUE KEY uq_single_admin (admin_slot),
    UNIQUE KEY uq_user_role (user_id, role),
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB;

-- 2. WORKER in the diagram: worker profiles, not login accounts.
CREATE TABLE workers (
    worker_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    department VARCHAR(50) NULL,
    phone VARCHAR(20) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    -- Approved additions: supervisor scope and registered worksite (no worker GPS).
    supervisor_id INT UNSIGNED NULL,
    supervisor_role ENUM('admin','supervisor') NOT NULL DEFAULT 'supervisor',
    location_name VARCHAR(255) NULL,
    CONSTRAINT ck_worker_supervisor_role CHECK (supervisor_role='supervisor'),
    CONSTRAINT fk_worker_supervisor FOREIGN KEY (supervisor_id,supervisor_role)
        REFERENCES users(user_id,role) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 3. HELMET in the diagram: a worker may have multiple helmets.
CREATE TABLE helmets (
    helmet_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    worker_id INT UNSIGNED NULL,
    serial_number VARCHAR(50) NOT NULL,
    status ENUM('active', 'maintenance', 'retired') NOT NULL DEFAULT 'active',
    last_seen DATETIME NULL,
    UNIQUE KEY uq_helmets_serial_number (serial_number),
    CONSTRAINT fk_helmets_worker FOREIGN KEY (worker_id)
        REFERENCES workers (worker_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 4. SENSOR_DATA in the diagram: timestamp is named recorded_at in the app.
CREATE TABLE sensor_data (
    data_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    helmet_id INT UNSIGNED NOT NULL,
    -- UTC receipt time assigned by the server unless explicitly supplied.
    recorded_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    temperature FLOAT NULL COMMENT 'Degrees Celsius',
    humidity FLOAT NULL COMMENT 'Relative humidity percent',
    gas_level SMALLINT UNSIGNED NULL COMMENT 'Raw ESP32 ADC reading; not calibrated ppm',
    acceleration_x FLOAT NULL COMMENT 'm/s^2, including gravity',
    acceleration_y FLOAT NULL COMMENT 'm/s^2, including gravity',
    acceleration_z FLOAT NULL COMMENT 'm/s^2, including gravity',
    gyro_x FLOAT NULL COMMENT 'Radians per second',
    gyro_y FLOAT NULL COMMENT 'Radians per second',
    gyro_z FLOAT NULL COMMENT 'Radians per second',
    -- NULL means unavailable; 0 means false; 1 means true.
    flame_detected BOOLEAN NULL,
    fall_detected BOOLEAN NULL,
    impact_detected BOOLEAN NULL,
    helmet_worn BOOLEAN NULL,
    sos_pressed BOOLEAN NULL,
    -- Approved additions: explicit environment hazard flags.
    gas_detected BOOLEAN NULL,
    temperature_detected BOOLEAN NULL,
    humidity_detected BOOLEAN NULL,
    -- Reserved storage only; battery is not displayed until monitoring is implemented.
    battery_percentage DECIMAL(5,2) NULL,
    KEY ix_sensor_helmet_time (helmet_id, recorded_at),
    UNIQUE KEY uq_sensor_data_helmet (data_id, helmet_id),
    CONSTRAINT fk_sensor_helmet FOREIGN KEY (helmet_id)
        REFERENCES helmets (helmet_id) ON DELETE RESTRICT,
    CONSTRAINT ck_sensor_humidity CHECK (humidity BETWEEN 0 AND 100),
    CONSTRAINT ck_sensor_gas CHECK (gas_level BETWEEN 0 AND 4095),
    CONSTRAINT ck_sensor_flame CHECK (flame_detected IN (0, 1)),
    CONSTRAINT ck_sensor_fall CHECK (fall_detected IN (0, 1)),
    CONSTRAINT ck_sensor_impact CHECK (impact_detected IN (0, 1)),
    CONSTRAINT ck_sensor_worn CHECK (helmet_worn IN (0, 1)),
    CONSTRAINT ck_sensor_sos CHECK (sos_pressed IN (0, 1)),
    CONSTRAINT ck_sensor_battery CHECK (battery_percentage BETWEEN 0 AND 100),
    CONSTRAINT ck_sensor_gas_flag CHECK (gas_detected IN (0,1)),
    CONSTRAINT ck_sensor_temperature_flag CHECK (temperature_detected IN (0,1)),
    CONSTRAINT ck_sensor_humidity_flag CHECK (humidity_detected IN (0,1))
) ENGINE=InnoDB;

-- 5. ALERT in the diagram: sensor and acknowledging-user links are optional.
CREATE TABLE alerts (
    alert_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    helmet_id INT UNSIGNED NOT NULL,
    data_id BIGINT UNSIGNED NULL,
    acknowledged_by INT UNSIGNED NULL,
    alert_type ENUM('fall', 'impact', 'gas', 'flame', 'sos', 'helmet_not_worn', 'temperature', 'humidity') NOT NULL,
    message TEXT NOT NULL,
    status ENUM('new', 'acknowledged', 'resolved') NOT NULL DEFAULT 'new',
    triggered_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    acknowledged_at DATETIME(3) NULL,
    KEY ix_alerts_status_time (status, triggered_at),
    KEY ix_alerts_helmet_time (helmet_id, triggered_at),
    CONSTRAINT fk_alerts_helmet FOREIGN KEY (helmet_id)
        REFERENCES helmets (helmet_id) ON DELETE RESTRICT,
    -- A linked reading must belong to the same helmet as this alert.
    CONSTRAINT fk_alerts_sensor FOREIGN KEY (data_id, helmet_id)
        REFERENCES sensor_data (data_id, helmet_id) ON DELETE RESTRICT,
    CONSTRAINT fk_alerts_user FOREIGN KEY (acknowledged_by)
        REFERENCES users (user_id) ON DELETE RESTRICT,
    CONSTRAINT ck_alerts_ack_pair CHECK (
        (acknowledged_by IS NULL AND acknowledged_at IS NULL) OR
        (acknowledged_by IS NOT NULL AND acknowledged_at IS NOT NULL)
    ),
    CONSTRAINT ck_alerts_ack_status CHECK (
        status <> 'acknowledged' OR acknowledged_by IS NOT NULL
    )
) ENGINE=InnoDB;


-- Existing auxiliary directory tables: outside the five-table ER core.
-- Preserved for compatibility; no generative AI service is implemented here.
CREATE TABLE IF NOT EXISTS emergency_institutions (
 institution_id VARCHAR(64) PRIMARY KEY,
 name VARCHAR(200) NOT NULL,
 record_kind ENUM('facility','dispatch') NOT NULL,
 city VARCHAR(100) NULL,
 coverage VARCHAR(100) NOT NULL,
 area VARCHAR(100) NULL,
 address VARCHAR(500) NULL,
 latitude DECIMAL(9,6) NULL,
 longitude DECIMAL(9,6) NULL,
 contacts JSON NOT NULL,
 description TEXT NOT NULL,
 source_url VARCHAR(1000) NOT NULL,
 last_verified DATE NOT NULL,
 verification_method ENUM('official_website_review') NOT NULL,
 availability_status ENUM('unknown') NOT NULL DEFAULT 'unknown',
 record_sha256 CHAR(64) NOT NULL,
 CONSTRAINT ck_emergency_coordinates CHECK ((latitude IS NULL AND longitude IS NULL) OR (latitude IS NOT NULL AND longitude IS NOT NULL)),
 CONSTRAINT ck_emergency_lat CHECK (latitude BETWEEN -90 AND 90),
 CONSTRAINT ck_emergency_lon CHECK (longitude BETWEEN -180 AND 180),
 CONSTRAINT ck_dispatch_no_coordinates CHECK (record_kind <> 'dispatch' OR (latitude IS NULL AND longitude IS NULL)),
 KEY ix_emergency_location(city,area)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS emergency_service_categories (
 institution_id VARCHAR(64) NOT NULL,
 service_type ENUM('emergency_hospital','ambulance','trauma_care','fire_service','burn_care','emergency_dispatch') NOT NULL,
 PRIMARY KEY(institution_id,service_type),
 KEY ix_emergency_category(service_type),
 FOREIGN KEY(institution_id) REFERENCES emergency_institutions(institution_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- After provisioning the first admin, retain exactly that admin account.
-- A unique generated slot serializes concurrent attempts to add another admin.
DELIMITER $$
CREATE TRIGGER protect_fixed_admin_delete BEFORE DELETE ON users FOR EACH ROW
BEGIN
 IF OLD.role='admin' THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='The fixed admin account cannot be deleted';
 END IF;
END$$
CREATE TRIGGER protect_fixed_admin_update BEFORE UPDATE ON users FOR EACH ROW
BEGIN
 IF OLD.role='admin' AND (NEW.role<>OLD.role OR NEW.user_id<>OLD.user_id) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='The fixed admin identity and role cannot be changed';
 END IF;
END$$
DELIMITER ;

CREATE TABLE IF NOT EXISTS voice_messages (
    message_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    supervisor_id INT UNSIGNED NULL,
    helmet_id INT UNSIGNED NOT NULL,
    message_text VARCHAR(160) NOT NULL,
    status ENUM('queued','received','spoken','failed','expired') NOT NULL DEFAULT 'queued',
    created_at DATETIME(3) NOT NULL,
    expires_at DATETIME(3) NOT NULL,
    received_at DATETIME(3) NULL,
    spoken_at DATETIME(3) NULL,
    error_message VARCHAR(255) NULL,
    KEY ix_voice_helmet_queue (helmet_id, status, expires_at),
    KEY ix_voice_supervisor_history (supervisor_id, created_at),
    CONSTRAINT fk_voice_supervisor FOREIGN KEY (supervisor_id) REFERENCES users (user_id) ON DELETE SET NULL,
    CONSTRAINT fk_voice_helmet FOREIGN KEY (helmet_id) REFERENCES helmets (helmet_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
