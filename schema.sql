-- CareNest (Project 20, CS251 Spring 2026)
-- MySQL schema.sql (PDO + prepared statements)

CREATE DATABASE IF NOT EXISTS carenest
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE carenest;

SET sql_mode = 'STRICT_ALL_TABLES';

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(160) NOT NULL,
  email VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','senior','pal','proxy') NOT NULL,
  status ENUM('pending','active','rejected','suspended') NOT NULL DEFAULT 'pending',
  phone VARCHAR(30) NULL,
  address VARCHAR(255) NULL,
  profile_photo VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_role_status (role, status)
) ENGINE=InnoDB;

-- Bootstrap Admin (active) so approvals can start immediately.
-- Login: admin@carenest.local / admin123
INSERT INTO users (name, email, password_hash, role, status)
VALUES ('CareNest Admin', 'admin@carenest.local', '$2y$10$WucWODZeO6ypr7qKrupdtuZPEuGSyXZ9lXSXO.IJZTnXqQpvdTu0W', 'admin', 'active')
ON DUPLICATE KEY UPDATE
  name=VALUES(name),
  password_hash=VALUES(password_hash),
  role=VALUES(role),
  status=VALUES(status);

CREATE TABLE IF NOT EXISTS senior_profiles (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  comfort_preferences TEXT NULL,
  allergies TEXT NULL,
  mobility_notes TEXT NULL,
  emergency_contact_1_name VARCHAR(160) NULL,
  emergency_contact_1_phone VARCHAR(30) NULL,
  emergency_contact_2_name VARCHAR(160) NULL,
  emergency_contact_2_phone VARCHAR(30) NULL,
  vitals_bp VARCHAR(20) NULL,
  vitals_hr INT NULL,
  membership_tier ENUM('bronze','silver','gold') NOT NULL DEFAULT 'bronze',
  PRIMARY KEY (id),
  UNIQUE KEY uq_senior_profiles_user (user_id),
  CONSTRAINT fk_senior_profiles_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS proxy_senior_links (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  proxy_user_id INT UNSIGNED NOT NULL,
  senior_user_id INT UNSIGNED NOT NULL,
  relationship VARCHAR(50) NULL,
  status ENUM('pending','active') NOT NULL DEFAULT 'pending',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_proxy_senior (proxy_user_id, senior_user_id),
  KEY idx_proxy_senior_status (status),
  CONSTRAINT fk_proxy_user FOREIGN KEY (proxy_user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_senior_user FOREIGN KEY (senior_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS pal_profiles (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  bio TEXT NULL,
  service_radius_km INT NULL DEFAULT 10,
  transport_mode ENUM('walking','cycling','driving') NOT NULL DEFAULT 'driving',
  background_check_status ENUM('pending','submitted','approved','rejected') NOT NULL DEFAULT 'pending',
  rating_avg DECIMAL(3,2) NOT NULL DEFAULT 0.00,
  total_visits INT NOT NULL DEFAULT 0,
  availability_notes TEXT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pal_profiles_user (user_id),
  CONSTRAINT fk_pal_profiles_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS skill_badges (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  pal_id INT UNSIGNED NOT NULL,
  badge_name VARCHAR(100) NOT NULL,
  verified BOOLEAN NOT NULL DEFAULT 0,
  document_path VARCHAR(255) NULL,
  issued_at DATE NULL,
  PRIMARY KEY (id),
  KEY idx_skill_badges_pal (pal_id),
  CONSTRAINT fk_skill_badges_pal FOREIGN KEY (pal_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS service_categories (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(120) NOT NULL,
  icon VARCHAR(50) NULL,
  description TEXT NULL,
  base_points_cost INT NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_service_categories_name (name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS visit_requests (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  senior_id INT UNSIGNED NOT NULL,
  pal_id INT UNSIGNED NULL,
  service_category_id INT UNSIGNED NOT NULL,
  status ENUM('requested','accepted','active','completed','cancelled') NOT NULL DEFAULT 'requested',
  urgency ENUM('low','medium','high') NOT NULL DEFAULT 'low',
  description TEXT NULL,
  scheduled_date DATE NULL,
  scheduled_time TIME NULL,
  estimated_duration_hrs DECIMAL(3,1) NULL,
  frequency ENUM('once','weekly','biweekly','monthly') NOT NULL DEFAULT 'once',
  checkin_time DATETIME NULL,
  checkout_time DATETIME NULL,
  pal_notes TEXT NULL,
  -- Payment Health (escrow + deadline handling)
  points_required INT UNSIGNED NOT NULL DEFAULT 0,
  points_locked INT UNSIGNED NOT NULL DEFAULT 0,
  grace_until DATETIME NULL,
  at_risk BOOLEAN NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_visits_status (status),
  KEY idx_visits_senior (senior_id),
  KEY idx_visits_pal (pal_id),
  KEY idx_visits_payment_risk (senior_id, at_risk),
  CONSTRAINT fk_visits_senior FOREIGN KEY (senior_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_visits_pal FOREIGN KEY (pal_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_visits_service FOREIGN KEY (service_category_id) REFERENCES service_categories(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS silverpoints_ledger (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  transaction_type ENUM('earned','spent','gifted','admin_award','admin_deduct','refund') NOT NULL,
  amount INT NOT NULL,
  description TEXT NULL,
  related_visit_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_ledger_user (user_id),
  KEY idx_ledger_visit (related_visit_id),
  CONSTRAINT fk_ledger_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_ledger_visit FOREIGN KEY (related_visit_id) REFERENCES visit_requests(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS ratings (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  visit_id INT UNSIGNED NOT NULL,
  rater_user_id INT UNSIGNED NOT NULL,
  ratee_user_id INT UNSIGNED NOT NULL,
  stars TINYINT UNSIGNED NOT NULL,
  comment TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_ratings_visit (visit_id),
  CONSTRAINT fk_ratings_visit FOREIGN KEY (visit_id) REFERENCES visit_requests(id) ON DELETE CASCADE,
  CONSTRAINT fk_ratings_rater FOREIGN KEY (rater_user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_ratings_ratee FOREIGN KEY (ratee_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notifications (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  title VARCHAR(200) NOT NULL,
  message TEXT NOT NULL,
  is_read BOOLEAN NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_notifications_user (user_id, is_read),
  CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Pal "passed" on a request: hide from that Pal's list
CREATE TABLE IF NOT EXISTS pal_passed_requests (
  pal_id INT UNSIGNED NOT NULL,
  visit_request_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (pal_id, visit_request_id),
  CONSTRAINT fk_passed_pal FOREIGN KEY (pal_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_passed_visit FOREIGN KEY (visit_request_id) REFERENCES visit_requests(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS admin_broadcasts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  admin_user_id INT UNSIGNED NOT NULL,
  message TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_broadcasts_admin FOREIGN KEY (admin_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Seed service categories
INSERT IGNORE INTO service_categories (name, icon, description, base_points_cost) VALUES
('Grocery', 'basket', 'Shopping and grocery help.', 30),
('Transportation', 'car-front', 'Rides and transportation support.', 40),
('Medical Escort', 'heart-pulse', 'Escort to appointments.', 50),
('Companionship', 'people', 'Social visits and companionship.', 25),
('Home Maintenance', 'house-gear', 'Light household help.', 45),
('Other', 'stars', 'Custom support request.', 20);

