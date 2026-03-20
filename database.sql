-- Senior Care & Neighborly Assistance Network (SC-NAN)
-- MVP schema for XAMPP / PHP 8.x (CS251 scaffold).
--
-- Tables required by prompt:
-- - users (Senior / Family Proxy / Pal) + background check tracking
-- - services (Errands, Tech Support, Companionship)
-- - visits (service scheduling + state machine + safety triggers + geofence)
-- - silver_points_ledger (SilverPoints ledger)
-- - escrow_holds (escrow holding logic)
-- - skill badges + user badge mapping (Pal Discovery)

CREATE DATABASE IF NOT EXISTS senior_care_system
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE senior_care_system;

-- =========================
-- Users + roles + KYC status
-- =========================
CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  role ENUM('senior','family_proxy','pal') NOT NULL,
  kyc_status ENUM('pending','verified','rejected') NOT NULL DEFAULT 'pending',

  display_name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,

  subscription_tier ENUM('none','basic','premium') NOT NULL DEFAULT 'none',

  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL,

  UNIQUE KEY uq_users_email (email),
  PRIMARY KEY (id)
) ENGINE=InnoDB;

-- =========================
-- Admins (separate table)
-- =========================
CREATE TABLE IF NOT EXISTS admins (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  email VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

  PRIMARY KEY (id),
  UNIQUE KEY uq_admins_email (email)
) ENGINE=InnoDB;

-- Seed Admin Account (admin@admin.com / admin123)
INSERT INTO admins (email, password_hash)
VALUES
  ('admin@admin.com', '$2y$10$ElQ4SMdw7JmEbVuhJ2YEB.RPieMIPdTrJwtRUuLwh31RhYwQzvPGK')
ON DUPLICATE KEY UPDATE
  password_hash=VALUES(password_hash);

-- =========================
-- Background Checks (Pal verification)
-- =========================
CREATE TABLE IF NOT EXISTS background_checks (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  status ENUM('pending','passed','failed') NOT NULL DEFAULT 'pending',
  provider_reference VARCHAR(120) NULL,
  completed_at DATETIME NULL,

  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL,

  PRIMARY KEY (id),
  KEY idx_bg_user (user_id),
  CONSTRAINT fk_bg_user FOREIGN KEY (user_id) REFERENCES users(id)
    ON DELETE CASCADE
) ENGINE=InnoDB;

-- =========================
-- Services
-- =========================
CREATE TABLE IF NOT EXISTS services (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(80) NOT NULL,
  description VARCHAR(500) NULL,
  is_active TINYINT UNSIGNED NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

  PRIMARY KEY (id),
  UNIQUE KEY uq_services_name (name)
) ENGINE=InnoDB;

-- Seed services for MVP demo:
INSERT IGNORE INTO services (name, description) VALUES
  ('Errands', 'Shopping, pickups, and practical assistance.'),
  ('Tech Support', 'Device, connectivity, and basic technology help.'),
  ('Companionship', 'Social support and in-home companionship tasks.');

-- =========================
-- Skill badges (Pal Discovery)
-- =========================
CREATE TABLE IF NOT EXISTS skill_badges (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(120) NOT NULL,
  description VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

  PRIMARY KEY (id),
  UNIQUE KEY uq_skill_badges_name (name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS user_skill_badges (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  badge_id INT UNSIGNED NOT NULL,
  level ENUM('basic','intermediate','advanced') NOT NULL DEFAULT 'basic',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

  PRIMARY KEY (id),
  UNIQUE KEY uq_user_badge (user_id, badge_id),
  KEY idx_usb_badge (badge_id),
  CONSTRAINT fk_usb_user FOREIGN KEY (user_id) REFERENCES users(id)
    ON DELETE CASCADE,
  CONSTRAINT fk_usb_badge FOREIGN KEY (badge_id) REFERENCES skill_badges(id)
    ON DELETE CASCADE
) ENGINE=InnoDB;

-- =========================
-- Visits / Services scheduling + lifecycle + safety + geofence
-- =========================
CREATE TABLE IF NOT EXISTS visits (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,

  requested_by_user_id INT UNSIGNED NOT NULL, -- Senior or Family Proxy
  senior_user_id INT UNSIGNED NOT NULL,

  service_id INT UNSIGNED NOT NULL,
  task_type VARCHAR(120) NOT NULL,
  details VARCHAR(800) NULL,
  complexity TINYINT UNSIGNED NOT NULL DEFAULT 2, -- 1..5

  assigned_pal_user_id INT UNSIGNED NULL,

  scheduled_start_at DATETIME NULL,

  status ENUM('requested','accepted','live','completed','cancelled') NOT NULL DEFAULT 'requested',

  requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  accepted_at DATETIME NULL,
  live_at DATETIME NULL,
  completed_at DATETIME NULL,
  cancelled_at DATETIME NULL,

  -- Safety: Panic Button (Function 33) + escalation
  panic_triggered_at DATETIME NULL,
  welfare_check_requested_at DATETIME NULL,
  escalation_status ENUM('none','pending','escalated','resolved') NOT NULL DEFAULT 'none',

  -- Geofenced Check-in (Function 15)
  geofence_center_lat DECIMAL(9,6) NULL,
  geofence_center_lng DECIMAL(9,6) NULL,
  geofence_radius_meters INT UNSIGNED NOT NULL DEFAULT 250,

  geofence_checkin_lat DECIMAL(9,6) NULL,
  geofence_checkin_lng DECIMAL(9,6) NULL,
  geofence_checked_in_at DATETIME NULL,
  geofence_status ENUM('not_checked','checked','failed') NOT NULL DEFAULT 'not_checked',

  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL,

  PRIMARY KEY (id),
  KEY idx_visits_senior (senior_user_id),
  KEY idx_visits_pal (assigned_pal_user_id),
  KEY idx_visits_status (status),

  CONSTRAINT fk_visits_requested_by FOREIGN KEY (requested_by_user_id) REFERENCES users(id)
    ON DELETE RESTRICT,
  CONSTRAINT fk_visits_senior FOREIGN KEY (senior_user_id) REFERENCES users(id)
    ON DELETE RESTRICT,
  CONSTRAINT fk_visits_service FOREIGN KEY (service_id) REFERENCES services(id)
    ON DELETE RESTRICT,
  CONSTRAINT fk_visits_pal FOREIGN KEY (assigned_pal_user_id) REFERENCES users(id)
    ON DELETE SET NULL
) ENGINE=InnoDB;

-- =========================
-- SilverPoints Ledger + escrow holding logic
-- =========================
CREATE TABLE IF NOT EXISTS silver_points_ledger (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  related_visit_id INT UNSIGNED NULL,

  points_delta INT NOT NULL, -- negative = deduction
  entry_type ENUM('escrow_hold','escrow_release','deduction','award','adjustment') NOT NULL DEFAULT 'deduction',
  reason VARCHAR(200) NOT NULL,

  -- Helpful for UI/debugging
  complexity TINYINT UNSIGNED NULL,
  subscription_tier ENUM('none','basic','premium') NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

  PRIMARY KEY (id),
  KEY idx_spl_user (user_id),
  KEY idx_spl_visit (related_visit_id),
  CONSTRAINT fk_spl_user FOREIGN KEY (user_id) REFERENCES users(id)
    ON DELETE CASCADE,
  CONSTRAINT fk_spl_visit FOREIGN KEY (related_visit_id) REFERENCES visits(id)
    ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS escrow_holds (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  visit_id INT UNSIGNED NOT NULL,
  senior_user_id INT UNSIGNED NOT NULL,
  pal_user_id INT UNSIGNED NULL,

  hold_points INT NOT NULL,
  hold_hours DECIMAL(6,2) NOT NULL DEFAULT 0,
  status ENUM('holding','released','cancelled') NOT NULL DEFAULT 'holding',

  held_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  released_at DATETIME NULL,
  cancelled_at DATETIME NULL,

  PRIMARY KEY (id),
  UNIQUE KEY uq_escrow_visit (visit_id),
  CONSTRAINT fk_escrow_visit FOREIGN KEY (visit_id) REFERENCES visits(id)
    ON DELETE CASCADE,
  CONSTRAINT fk_escrow_senior FOREIGN KEY (senior_user_id) REFERENCES users(id)
    ON DELETE RESTRICT,
  CONSTRAINT fk_escrow_pal FOREIGN KEY (pal_user_id) REFERENCES users(id)
    ON DELETE SET NULL
) ENGINE=InnoDB;

