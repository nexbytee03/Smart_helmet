-- Apply once after backup to an existing database with exactly one admin.
-- A unique generated slot serializes concurrent attempts to add another admin.
ALTER TABLE users ADD admin_slot TINYINT GENERATED ALWAYS AS (CASE WHEN role='admin' THEN 1 ELSE NULL END) STORED,
 ADD UNIQUE KEY uq_single_admin (admin_slot);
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
