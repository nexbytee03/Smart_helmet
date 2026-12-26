-- Apply once after schema.sql. Existing data is retained; new fields start NULL.
USE smart_helmet;
ALTER TABLE users ADD UNIQUE KEY uq_user_role (user_id, role);
ALTER TABLE workers
 ADD supervisor_id INT UNSIGNED NULL,
 ADD supervisor_role ENUM('admin','supervisor') NOT NULL DEFAULT 'supervisor',
 ADD location_name VARCHAR(255) NULL,
 ADD latitude DECIMAL(9,6) NULL,
 ADD longitude DECIMAL(9,6) NULL,
 ADD CONSTRAINT ck_worker_supervisor_role CHECK (supervisor_role='supervisor'),
 ADD CONSTRAINT fk_worker_supervisor FOREIGN KEY (supervisor_id,supervisor_role) REFERENCES users(user_id,role) ON DELETE RESTRICT,
 ADD CONSTRAINT ck_worker_lat CHECK (latitude BETWEEN -90 AND 90),
 ADD CONSTRAINT ck_worker_lon CHECK (longitude BETWEEN -180 AND 180),
 ADD CONSTRAINT ck_worker_coordinates CHECK ((latitude IS NULL AND longitude IS NULL) OR (latitude IS NOT NULL AND longitude IS NOT NULL));
ALTER TABLE sensor_data
 ADD battery_percentage DECIMAL(5,2) NULL,
 ADD gas_detected BOOLEAN NULL,
 ADD temperature_detected BOOLEAN NULL,
 ADD humidity_detected BOOLEAN NULL,
 ADD CONSTRAINT ck_sensor_battery CHECK (battery_percentage BETWEEN 0 AND 100),
 ADD CONSTRAINT ck_sensor_gas_flag CHECK (gas_detected IN (0,1)),
 ADD CONSTRAINT ck_sensor_temperature_flag CHECK (temperature_detected IN (0,1)),
 ADD CONSTRAINT ck_sensor_humidity_flag CHECK (humidity_detected IN (0,1));
ALTER TABLE alerts MODIFY alert_type ENUM('fall','impact','gas','flame','sos','helmet_not_worn','temperature','humidity') NOT NULL;
