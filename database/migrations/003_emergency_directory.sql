-- Additive directory schema; does not alter existing application tables.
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
