CREATE DATABASE IF NOT EXISTS photography_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE photography_db;

CREATE TABLE IF NOT EXISTS owners (
  id INT AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  display_name VARCHAR(120) NOT NULL,
  is_admin BOOLEAN DEFAULT FALSE,
  email_verified_at DATETIME NULL,
  email_verification_token_hash VARCHAR(64) NULL,
  email_verification_sent_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS pending_signups (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  display_name VARCHAR(120) NOT NULL,
  verification_token_hash VARCHAR(64) NOT NULL,
  verification_sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS bookings (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  type VARCHAR(80) NOT NULL,
  package VARCHAR(80) NOT NULL,
  promo VARCHAR(120) NOT NULL DEFAULT 'None',
  date_label VARCHAR(120) NOT NULL,
  time_label VARCHAR(80) NOT NULL,
  name VARCHAR(160) NOT NULL,
  email VARCHAR(190) NOT NULL,
  phone VARCHAR(80) NOT NULL,
  notes TEXT NOT NULL,
  customer_id BIGINT UNSIGNED NULL,
  status ENUM('Pending', 'Confirmed', 'Cancelled') NOT NULL DEFAULT 'Pending',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS customers (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(160) NOT NULL DEFAULT '',
  email VARCHAR(190) NOT NULL UNIQUE,
  phone VARCHAR(80) NOT NULL DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS payment_methods (
  id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(30) NOT NULL UNIQUE,
  label VARCHAR(60) NOT NULL,
  is_online BOOLEAN NOT NULL DEFAULT FALSE,
  is_active BOOLEAN NOT NULL DEFAULT TRUE,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS booking_payments (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  booking_id BIGINT UNSIGNED NOT NULL,
  payment_method_id SMALLINT UNSIGNED NOT NULL,
  amount DECIMAL(10,2) NOT NULL,
  currency CHAR(3) NOT NULL DEFAULT 'PHP',
  payment_status ENUM('Pending', 'AwaitingProof', 'Paid', 'Failed', 'Refunded') NOT NULL DEFAULT 'Pending',
  payment_type ENUM('Full', 'Deposit', 'Balance') NOT NULL DEFAULT 'Full',
  reference_no VARCHAR(120) NULL,
  proof_url VARCHAR(255) NULL,
  paid_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_booking_payments_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
  CONSTRAINT fk_booking_payments_method FOREIGN KEY (payment_method_id) REFERENCES payment_methods(id)
) ENGINE=InnoDB;

INSERT INTO payment_methods (code, label, is_online, is_active)
VALUES
  ('CASH', 'Cash', FALSE, TRUE),
  ('GCASH', 'GCash', TRUE, TRUE),
  ('CARD', 'Credit/Debit Card', TRUE, TRUE)
ON DUPLICATE KEY UPDATE
  label = VALUES(label),
  is_online = VALUES(is_online),
  is_active = VALUES(is_active);

-- Change the password before production use.
-- Default owner login:
-- Email: owner@sheena.local
-- Password: owner123
INSERT INTO owners (email, password_hash, display_name, is_admin, email_verified_at, email_verification_token_hash, email_verification_sent_at)
VALUES (
  'owner@sheena.local',
  '$2y$10$IP9mQfytkqjiu84vVfToR.Oky7Flk9I2d2Q4b6wthJzQ6L4mIkjPO',
  'Owner',
  TRUE,
  CURRENT_TIMESTAMP,
  NULL,
  NULL
)
ON DUPLICATE KEY UPDATE
  is_admin = TRUE,
  email_verified_at = CURRENT_TIMESTAMP,
  email_verification_token_hash = NULL,
  email_verification_sent_at = NULL;
