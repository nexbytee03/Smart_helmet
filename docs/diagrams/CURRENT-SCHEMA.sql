-- Observed table definitions, nexbyte_helmet, 2026-11-04. Reference only.
-- Import only into a separately selected empty database. Contains no records.

CREATE TABLE `users` (
  `user_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `email` varchar(254) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('admin','supervisor') NOT NULL DEFAULT 'supervisor',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `admin_slot` tinyint(4) GENERATED ALWAYS AS (case when `role` = 'admin' then 1 else NULL end) STORED,
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `uq_users_email` (`email`),
  UNIQUE KEY `uq_user_role` (`user_id`,`role`),
  UNIQUE KEY `uq_single_admin` (`admin_slot`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `workers` (
  `worker_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `department` varchar(50) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `supervisor_id` int(10) unsigned DEFAULT NULL,
  `supervisor_role` enum('admin','supervisor') NOT NULL DEFAULT 'supervisor',
  `location_name` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`worker_id`),
  KEY `fk_worker_supervisor` (`supervisor_id`,`supervisor_role`),
  CONSTRAINT `fk_worker_supervisor` FOREIGN KEY (`supervisor_id`, `supervisor_role`) REFERENCES `users` (`user_id`, `role`),
  CONSTRAINT `ck_worker_supervisor_role` CHECK (`supervisor_role` = _utf8mb4'supervisor')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `helmets` (
  `helmet_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `worker_id` int(10) unsigned DEFAULT NULL,
  `serial_number` varchar(50) NOT NULL,
  `status` enum('active','maintenance','retired') NOT NULL DEFAULT 'active',
  `last_seen` datetime DEFAULT NULL,
  PRIMARY KEY (`helmet_id`),
  UNIQUE KEY `uq_helmets_serial_number` (`serial_number`),
  KEY `fk_helmets_worker` (`worker_id`),
  CONSTRAINT `fk_helmets_worker` FOREIGN KEY (`worker_id`) REFERENCES `workers` (`worker_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `sensor_data` (
  `data_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `helmet_id` int(10) unsigned NOT NULL,
  `recorded_at` datetime(3) NOT NULL DEFAULT current_timestamp(3),
  `temperature` float DEFAULT NULL COMMENT 'Degrees Celsius',
  `humidity` float DEFAULT NULL COMMENT 'Relative humidity percent',
  `gas_level` smallint(5) unsigned DEFAULT NULL COMMENT 'Raw ESP32 ADC reading; not calibrated ppm',
  `acceleration_x` float DEFAULT NULL COMMENT 'm/s^2, including gravity',
  `acceleration_y` float DEFAULT NULL COMMENT 'm/s^2, including gravity',
  `acceleration_z` float DEFAULT NULL COMMENT 'm/s^2, including gravity',
  `gyro_x` float DEFAULT NULL COMMENT 'Radians per second',
  `gyro_y` float DEFAULT NULL COMMENT 'Radians per second',
  `gyro_z` float DEFAULT NULL COMMENT 'Radians per second',
  `flame_detected` tinyint(1) DEFAULT NULL,
  `fall_detected` tinyint(1) DEFAULT NULL,
  `impact_detected` tinyint(1) DEFAULT NULL,
  `helmet_worn` tinyint(1) DEFAULT NULL,
  `sos_pressed` tinyint(1) DEFAULT NULL,
  `battery_percentage` decimal(5,2) DEFAULT NULL,
  `gas_detected` tinyint(1) DEFAULT NULL,
  `temperature_detected` tinyint(1) DEFAULT NULL,
  `humidity_detected` tinyint(1) DEFAULT NULL,
  PRIMARY KEY (`data_id`),
  UNIQUE KEY `uq_sensor_data_helmet` (`data_id`,`helmet_id`),
  KEY `ix_sensor_helmet_time` (`helmet_id`,`recorded_at`),
  CONSTRAINT `fk_sensor_helmet` FOREIGN KEY (`helmet_id`) REFERENCES `helmets` (`helmet_id`),
  CONSTRAINT `ck_sensor_battery` CHECK (`battery_percentage` between 0 and 100),
  CONSTRAINT `ck_sensor_fall` CHECK (`fall_detected` in (0,1)),
  CONSTRAINT `ck_sensor_flame` CHECK (`flame_detected` in (0,1)),
  CONSTRAINT `ck_sensor_gas` CHECK (`gas_level` between 0 and 4095),
  CONSTRAINT `ck_sensor_gas_flag` CHECK (`gas_detected` in (0,1)),
  CONSTRAINT `ck_sensor_humidity` CHECK (`humidity` between 0 and 100),
  CONSTRAINT `ck_sensor_humidity_flag` CHECK (`humidity_detected` in (0,1)),
  CONSTRAINT `ck_sensor_impact` CHECK (`impact_detected` in (0,1)),
  CONSTRAINT `ck_sensor_sos` CHECK (`sos_pressed` in (0,1)),
  CONSTRAINT `ck_sensor_temperature_flag` CHECK (`temperature_detected` in (0,1)),
  CONSTRAINT `ck_sensor_worn` CHECK (`helmet_worn` in (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `alerts` (
  `alert_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `helmet_id` int(10) unsigned NOT NULL,
  `data_id` bigint(20) unsigned DEFAULT NULL,
  `acknowledged_by` int(10) unsigned DEFAULT NULL,
  `alert_type` enum('fall','impact','gas','flame','sos','helmet_not_worn','temperature','humidity') NOT NULL,
  `message` text NOT NULL,
  `status` enum('new','acknowledged','resolved') NOT NULL DEFAULT 'new',
  `triggered_at` datetime(3) NOT NULL DEFAULT current_timestamp(3),
  `acknowledged_at` datetime(3) DEFAULT NULL,
  PRIMARY KEY (`alert_id`),
  KEY `ix_alerts_status_time` (`status`,`triggered_at`),
  KEY `ix_alerts_helmet_time` (`helmet_id`,`triggered_at`),
  KEY `fk_alerts_sensor` (`data_id`,`helmet_id`),
  KEY `fk_alerts_user` (`acknowledged_by`),
  CONSTRAINT `fk_alerts_helmet` FOREIGN KEY (`helmet_id`) REFERENCES `helmets` (`helmet_id`),
  CONSTRAINT `fk_alerts_sensor` FOREIGN KEY (`data_id`, `helmet_id`) REFERENCES `sensor_data` (`data_id`, `helmet_id`),
  CONSTRAINT `fk_alerts_user` FOREIGN KEY (`acknowledged_by`) REFERENCES `users` (`user_id`),
  CONSTRAINT `ck_alerts_ack_pair` CHECK (`acknowledged_by` is null and `acknowledged_at` is null or `acknowledged_by` is not null and `acknowledged_at` is not null),
  CONSTRAINT `ck_alerts_ack_status` CHECK (`status` <> _utf8mb4'acknowledged' or `acknowledged_by` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `emergency_institutions` (
  `institution_id` varchar(64) NOT NULL,
  `name` varchar(200) NOT NULL,
  `record_kind` enum('facility','dispatch') NOT NULL,
  `city` varchar(100) DEFAULT NULL,
  `coverage` varchar(100) NOT NULL,
  `area` varchar(100) DEFAULT NULL,
  `address` varchar(500) DEFAULT NULL,
  `latitude` decimal(9,6) DEFAULT NULL,
  `longitude` decimal(9,6) DEFAULT NULL,
  `contacts` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`contacts`)),
  `description` text NOT NULL,
  `source_url` varchar(1000) NOT NULL,
  `last_verified` date NOT NULL,
  `verification_method` enum('official_website_review') NOT NULL,
  `availability_status` enum('unknown') NOT NULL DEFAULT 'unknown',
  `record_sha256` char(64) NOT NULL,
  PRIMARY KEY (`institution_id`),
  KEY `ix_emergency_location` (`city`,`area`),
  CONSTRAINT `ck_dispatch_no_coordinates` CHECK (`record_kind` <> _utf8mb4'dispatch' or `latitude` is null and `longitude` is null),
  CONSTRAINT `ck_emergency_coordinates` CHECK (`latitude` is null and `longitude` is null or `latitude` is not null and `longitude` is not null),
  CONSTRAINT `ck_emergency_lat` CHECK (`latitude` between -90 and 90),
  CONSTRAINT `ck_emergency_lon` CHECK (`longitude` between -180 and 180)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `emergency_service_categories` (
  `institution_id` varchar(64) NOT NULL,
  `service_type` enum('emergency_hospital','ambulance','trauma_care','fire_service','burn_care','emergency_dispatch') NOT NULL,
  PRIMARY KEY (`institution_id`,`service_type`),
  KEY `ix_emergency_category` (`service_type`),
  CONSTRAINT `emergency_service_categories_ibfk_1` FOREIGN KEY (`institution_id`) REFERENCES `emergency_institutions` (`institution_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DELIMITER $$
CREATE TRIGGER `protect_fixed_admin_update` BEFORE UPDATE ON `users` FOR EACH ROW
BEGIN
 IF OLD.role='admin' AND (NEW.role<>OLD.role OR NEW.user_id<>OLD.user_id) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='The fixed admin identity and role cannot be changed';
 END IF;
END$$
CREATE TRIGGER `protect_fixed_admin_delete` BEFORE DELETE ON `users` FOR EACH ROW
BEGIN
 IF OLD.role='admin' THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='The fixed admin account cannot be deleted';
 END IF;
END$$
DELIMITER ;
