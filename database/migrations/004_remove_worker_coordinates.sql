-- Upgrade an existing database AFTER a full backup. Select the database first.
-- Works on MySQL 8 and MariaDB. Rerunnable; preserves workers and relationships.
-- Removes only worker coordinates, not emergency institution coordinates.
SET @ddl = IF(EXISTS(SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='workers' AND CONSTRAINT_NAME='ck_worker_lat'), CONCAT('ALTER TABLE workers DROP ',IF(LOCATE('MariaDB',VERSION())>0,'CONSTRAINT ','CHECK '),'ck_worker_lat'), 'SELECT 1');
PREPARE migration_step FROM @ddl;
EXECUTE migration_step;
DEALLOCATE PREPARE migration_step;
SET @ddl = IF(EXISTS(SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='workers' AND CONSTRAINT_NAME='ck_worker_lon'), CONCAT('ALTER TABLE workers DROP ',IF(LOCATE('MariaDB',VERSION())>0,'CONSTRAINT ','CHECK '),'ck_worker_lon'), 'SELECT 1');
PREPARE migration_step FROM @ddl;
EXECUTE migration_step;
DEALLOCATE PREPARE migration_step;
SET @ddl = IF(EXISTS(SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='workers' AND CONSTRAINT_NAME='ck_worker_coordinates'), CONCAT('ALTER TABLE workers DROP ',IF(LOCATE('MariaDB',VERSION())>0,'CONSTRAINT ','CHECK '),'ck_worker_coordinates'), 'SELECT 1');
PREPARE migration_step FROM @ddl;
EXECUTE migration_step;
DEALLOCATE PREPARE migration_step;
SET @ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='workers' AND COLUMN_NAME='latitude'), 'ALTER TABLE workers DROP COLUMN latitude', 'SELECT 1');
PREPARE migration_step FROM @ddl;
EXECUTE migration_step;
DEALLOCATE PREPARE migration_step;
SET @ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='workers' AND COLUMN_NAME='longitude'), 'ALTER TABLE workers DROP COLUMN longitude', 'SELECT 1');
PREPARE migration_step FROM @ddl;
EXECUTE migration_step;
DEALLOCATE PREPARE migration_step;
