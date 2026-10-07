-- ============================================================
-- Proposal Portal Database Schema
-- Engine: MySQL 5.7+ / MariaDB 10.3+
-- ============================================================

CREATE TABLE IF NOT EXISTS settings (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  setting_key   VARCHAR(100) NOT NULL UNIQUE,
  setting_value MEDIUMTEXT,
  updated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_users (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username      VARCHAR(100) NOT NULL UNIQUE,
  email         VARCHAR(255) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  full_name     VARCHAR(255) NOT NULL,
  role          ENUM('admin','staff') NOT NULL DEFAULT 'staff',
  session_token VARCHAR(64) DEFAULT NULL,
  last_login    DATETIME DEFAULT NULL,
  active        TINYINT(1) NOT NULL DEFAULT 1,
  created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rate_limit_log (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  identifier VARCHAR(255) NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_identifier (identifier),
  INDEX idx_created   (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS audit_log (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED DEFAULT NULL,
  action      VARCHAR(100) NOT NULL,
  entity_type VARCHAR(50)  DEFAULT NULL,
  entity_id   INT UNSIGNED DEFAULT NULL,
  details     TEXT         DEFAULT NULL,
  ip_address  VARCHAR(45)  NOT NULL,
  user_agent  VARCHAR(500) DEFAULT NULL,
  created_at  DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_user   (user_id),
  INDEX idx_action (action),
  INDEX idx_date   (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS service_categories (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(255) NOT NULL,
  description TEXT,
  sort_order  INT NOT NULL DEFAULT 0,
  active      TINYINT(1) NOT NULL DEFAULT 1,
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS services (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category_id     INT UNSIGNED NOT NULL,
  name            VARCHAR(255) NOT NULL,
  description     TEXT,
  estimated_hours DECIMAL(6,2) NOT NULL DEFAULT 1.00,
  hours_min       DECIMAL(6,2) NOT NULL DEFAULT 0.50,
  hours_max       DECIMAL(6,2) NOT NULL DEFAULT 2.00,
  unit            ENUM('fixed','per_page','per_item','per_hour','per_account') NOT NULL DEFAULT 'fixed',
  annual_renewal  TINYINT(1) NOT NULL DEFAULT 0,
  renewal_note    VARCHAR(500) DEFAULT NULL,
  notes           TEXT,
  sort_order      INT NOT NULL DEFAULT 0,
  active          TINYINT(1) NOT NULL DEFAULT 1,
  created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_category (category_id),
  INDEX idx_active   (active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sub_services (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  service_id       INT UNSIGNED NOT NULL,
  name             VARCHAR(255) NOT NULL,
  description      TEXT,
  additional_hours DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  sort_order       INT NOT NULL DEFAULT 0,
  active           TINYINT(1) NOT NULL DEFAULT 1,
  INDEX idx_service (service_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customers (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name          VARCHAR(255) NOT NULL,
  business_name VARCHAR(255) DEFAULT NULL,
  abn           VARCHAR(20)  DEFAULT NULL,
  email         VARCHAR(255) NOT NULL,
  phone         VARCHAR(50)  DEFAULT NULL,
  address       TEXT         DEFAULT NULL,
  city          VARCHAR(100) DEFAULT NULL,
  state         VARCHAR(50)  DEFAULT NULL,
  postcode      VARCHAR(10)  DEFAULT NULL,
  website       VARCHAR(255) DEFAULT NULL,
  notes         TEXT         DEFAULT NULL,
  created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS proposals (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  proposal_number VARCHAR(50) NOT NULL UNIQUE,
  customer_id     INT UNSIGNED NOT NULL,
  status          ENUM('draft','finalised','sent','accepted','rejected') NOT NULL DEFAULT 'draft',
  platform_type   VARCHAR(100) DEFAULT NULL,
  hourly_rate     DECIMAL(10,2) NOT NULL DEFAULT 150.00,
  total_hours     DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  subtotal        DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  discount_amount  DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  gst_amount       DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  total_cost       DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  annual_renewal_total DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  notes           TEXT DEFAULT NULL,
  internal_notes  TEXT DEFAULT NULL,
  valid_until     DATE DEFAULT NULL,
  pdf_path        VARCHAR(500) DEFAULT NULL,
  created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  finalised_at    DATETIME DEFAULT NULL,
  sent_at         DATETIME DEFAULT NULL,
  INDEX idx_customer (customer_id),
  INDEX idx_status   (status),
  INDEX idx_number   (proposal_number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Links platforms to the categories that appear for them.
-- Empty = category shows on all platforms.
CREATE TABLE IF NOT EXISTS platform_categories (
  platform    VARCHAR(100) NOT NULL,
  category_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (platform, category_id),
  INDEX idx_platform (platform)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS proposal_items (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  proposal_id    INT UNSIGNED NOT NULL,
  service_id     INT UNSIGNED DEFAULT NULL,
  sub_service_id INT UNSIGNED DEFAULT NULL,
  name           VARCHAR(255) NOT NULL,
  description    TEXT,
  quantity       DECIMAL(8,2) NOT NULL DEFAULT 1,
  unit           VARCHAR(50) DEFAULT 'fixed',
  estimated_hours DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  total_hours    DECIMAL(8,2) NOT NULL DEFAULT 0.00,
  unit_cost      DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  total_cost     DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  annual_renewal  TINYINT(1) NOT NULL DEFAULT 0,
  renewal_note   VARCHAR(500) DEFAULT NULL,
  sort_order     INT NOT NULL DEFAULT 0,
  INDEX idx_proposal (proposal_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
