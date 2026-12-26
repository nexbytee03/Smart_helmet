-- Initial smart helmet schema. Import once into a new database.
-- Application connections must also use UTC: SET time_zone = '+00:00'.
CREATE DATABASE smart_helmet CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE smart_helmet;
SET time_zone = '+00:00';

CREATE TABLE workers (
    worker_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    department VARCHAR(50) NULL,
    phone VARCHAR(20) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE users (
    user_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(254) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('admin', 'supervisor') NOT NULL DEFAULT 'supervisor',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB;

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
    CONSTRAINT ck_sensor_sos CHECK (sos_pressed IN (0, 1))
) ENGINE=InnoDB;

CREATE TABLE alerts (
    alert_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    helmet_id INT UNSIGNED NOT NULL,
    data_id BIGINT UNSIGNED NULL,
    acknowledged_by INT UNSIGNED NULL,
    alert_type ENUM('fall', 'impact', 'gas', 'flame', 'sos', 'helmet_not_worn', 'temperature') NOT NULL,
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
