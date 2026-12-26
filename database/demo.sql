USE smart_helmet;
SET time_zone = '+00:00';
START TRANSACTION;
INSERT INTO workers (name, department, phone)
VALUES ('Demo Worker', 'CSE299 demonstration', NULL);
SET @worker = LAST_INSERT_ID();
INSERT INTO helmets (worker_id, serial_number, status, last_seen)
VALUES (@worker, 'DEMO-H01', 'active', UTC_TIMESTAMP());
SET @helmet = LAST_INSERT_ID();
INSERT INTO sensor_data
(helmet_id, temperature, humidity, gas_level, acceleration_x, acceleration_y,
 acceleration_z, gyro_x, gyro_y, gyro_z, flame_detected, fall_detected,
 impact_detected, helmet_worn, sos_pressed)
VALUES (@helmet, 29.5, 65, 420, 0.1, 0.2, 9.81, 0, 0, 0, 0, 0, 0, 1, 1);
SET @reading = LAST_INSERT_ID();
INSERT INTO alerts (helmet_id, data_id, alert_type, message)
VALUES (@helmet, @reading, 'sos', 'DEMO ONLY: simulated SOS button press to verify the database relationship.');
COMMIT;
