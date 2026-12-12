-- ============================================================
-- SILKWORM DATABASE MANAGEMENT SYSTEM (PTRI)
-- File:   C:\xampp\htdocs\silkworm\database.sql
-- Engine: MariaDB / MySQL (XAMPP), InnoDB, utf8mb4
-- Import: phpMyAdmin > Import tab > choose this file > Go
-- ============================================================

CREATE DATABASE IF NOT EXISTS silkworm_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE silkworm_db;

SET FOREIGN_KEY_CHECKS = 0;

-- Re-import safe: drop tables individually (no DROP DATABASE; avoids Windows errno 41)
DROP TABLE IF EXISTS activity_logs;
DROP TABLE IF EXISTS reference_images;
DROP TABLE IF EXISTS larval_observations;
DROP TABLE IF EXISTS egg_observations;
DROP TABLE IF EXISTS eggs;
DROP TABLE IF EXISTS larvae;
DROP TABLE IF EXISTS variations;
DROP TABLE IF EXISTS generations;
DROP TABLE IF EXISTS users;

-- ------------------------------------------------------------
-- 1. users
-- ------------------------------------------------------------
CREATE TABLE users (
  user_id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  username       VARCHAR(50)  NOT NULL,
  full_name      VARCHAR(100) NOT NULL,
  email          VARCHAR(120) DEFAULT NULL,
  password_hash  VARCHAR(255) NOT NULL,
  role           ENUM('admin','staff') NOT NULL DEFAULT 'staff',
  is_active      TINYINT(1)   NOT NULL DEFAULT 1,
  last_login     DATETIME     DEFAULT NULL,
  created_at     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  UNIQUE KEY uq_users_username (username),
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_role (role)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 2. generations (self-referencing: preserves lineage history)
-- ------------------------------------------------------------
CREATE TABLE generations (
  generation_id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  generation_code       VARCHAR(30)  NOT NULL,            -- e.g. GEN-001
  generation_name       VARCHAR(100) NOT NULL,
  start_date            DATE         DEFAULT NULL,
  parent_generation_id  INT UNSIGNED DEFAULT NULL,        -- previous generation
  notes                 TEXT         DEFAULT NULL,
  created_by            INT UNSIGNED DEFAULT NULL,
  created_at            TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at            TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (generation_id),
  UNIQUE KEY uq_generations_code (generation_code),
  KEY idx_generations_parent (parent_generation_id),
  KEY idx_generations_start (start_date),
  CONSTRAINT fk_generations_parent
    FOREIGN KEY (parent_generation_id) REFERENCES generations (generation_id)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_generations_user
    FOREIGN KEY (created_by) REFERENCES users (user_id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 3. variations (reference library of larval types)
-- ------------------------------------------------------------
CREATE TABLE variations (
  variation_id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  variation_code         VARCHAR(30)  NOT NULL,           -- e.g. VAR-001
  variation_name         VARCHAR(100) NOT NULL,
  description            TEXT         DEFAULT NULL,
  physical_characteristics TEXT       DEFAULT NULL,
  color                  VARCHAR(60)  DEFAULT NULL,
  appearance             VARCHAR(255) DEFAULT NULL,
  reference_photo        VARCHAR(255) DEFAULT NULL,       -- main/cover photo path
  notes                  TEXT         DEFAULT NULL,
  created_by             INT UNSIGNED DEFAULT NULL,
  created_at             TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at             TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (variation_id),
  UNIQUE KEY uq_variations_code (variation_code),
  UNIQUE KEY uq_variations_name (variation_name),
  KEY idx_variations_color (color),
  CONSTRAINT fk_variations_user
    FOREIGN KEY (created_by) REFERENCES users (user_id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 4. larvae (larval groups)
-- ------------------------------------------------------------
CREATE TABLE larvae (
  larva_id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  group_code               VARCHAR(30)  NOT NULL,         -- e.g. LRV-0001
  group_name               VARCHAR(100) NOT NULL,
  generation_id            INT UNSIGNED NOT NULL,
  variation_id             INT UNSIGNED DEFAULT NULL,
  parent_larva_id          INT UNSIGNED DEFAULT NULL,     -- parent group, if any
  observation_date         DATE         NOT NULL,
  physical_characteristics TEXT         DEFAULT NULL,
  color                    VARCHAR(60)  DEFAULT NULL,
  appearance               VARCHAR(255) DEFAULT NULL,
  photo_path               VARCHAR(255) DEFAULT NULL,
  remarks                  TEXT         DEFAULT NULL,
  created_by               INT UNSIGNED DEFAULT NULL,
  created_at               TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at               TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (larva_id),
  UNIQUE KEY uq_larvae_code (group_code),
  KEY idx_larvae_generation (generation_id),
  KEY idx_larvae_variation (variation_id),
  KEY idx_larvae_parent (parent_larva_id),
  KEY idx_larvae_obsdate (observation_date),
  CONSTRAINT fk_larvae_generation
    FOREIGN KEY (generation_id) REFERENCES generations (generation_id)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_larvae_variation
    FOREIGN KEY (variation_id) REFERENCES variations (variation_id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_larvae_parent
    FOREIGN KEY (parent_larva_id) REFERENCES larvae (larva_id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_larvae_user
    FOREIGN KEY (created_by) REFERENCES users (user_id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 5. eggs (egg batches; manual egg counts)
-- ------------------------------------------------------------
CREATE TABLE eggs (
  egg_id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  record_code       VARCHAR(30)  NOT NULL,                -- e.g. EGG-0001
  batch_name        VARCHAR(100) NOT NULL,
  egg_count         INT UNSIGNED NOT NULL DEFAULT 0,
  collection_date   DATE         NOT NULL,
  generation_id     INT UNSIGNED NOT NULL,
  variation_id      INT UNSIGNED DEFAULT NULL,
  parent_larva_id   INT UNSIGNED DEFAULT NULL,            -- parent larval group (optional)
  observations      TEXT         DEFAULT NULL,
  created_by        INT UNSIGNED DEFAULT NULL,
  created_at        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (egg_id),
  UNIQUE KEY uq_eggs_code (record_code),
  KEY idx_eggs_generation (generation_id),
  KEY idx_eggs_variation (variation_id),
  KEY idx_eggs_parent (parent_larva_id),
  KEY idx_eggs_collection (collection_date),
  CONSTRAINT fk_eggs_generation
    FOREIGN KEY (generation_id) REFERENCES generations (generation_id)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_eggs_variation
    FOREIGN KEY (variation_id) REFERENCES variations (variation_id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_eggs_parent_larva
    FOREIGN KEY (parent_larva_id) REFERENCES larvae (larva_id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_eggs_user
    FOREIGN KEY (created_by) REFERENCES users (user_id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 6. egg_observations (egg-count history per batch)
-- ------------------------------------------------------------
CREATE TABLE egg_observations (
  observation_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  egg_id            INT UNSIGNED NOT NULL,
  observation_date  DATE         NOT NULL,
  egg_count         INT UNSIGNED NOT NULL,
  notes             TEXT         DEFAULT NULL,
  recorded_by       INT UNSIGNED DEFAULT NULL,
  created_at        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (observation_id),
  KEY idx_eggobs_egg (egg_id),
  KEY idx_eggobs_date (observation_date),
  CONSTRAINT fk_eggobs_egg
    FOREIGN KEY (egg_id) REFERENCES eggs (egg_id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_eggobs_user
    FOREIGN KEY (recorded_by) REFERENCES users (user_id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 7. larval_observations (development history per larval group)
-- ------------------------------------------------------------
CREATE TABLE larval_observations (
  observation_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  larva_id          INT UNSIGNED NOT NULL,
  observation_date  DATE         NOT NULL,
  growth_stage      VARCHAR(50)  DEFAULT NULL,            -- e.g. 1st instar ... 5th instar, spinning
  development_notes TEXT         DEFAULT NULL,
  recorded_by       INT UNSIGNED DEFAULT NULL,
  created_at        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (observation_id),
  KEY idx_larvobs_larva (larva_id),
  KEY idx_larvobs_date (observation_date),
  CONSTRAINT fk_larvobs_larva
    FOREIGN KEY (larva_id) REFERENCES larvae (larva_id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_larvobs_user
    FOREIGN KEY (recorded_by) REFERENCES users (user_id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 8. reference_images (reference library pictures)
-- ------------------------------------------------------------
CREATE TABLE reference_images (
  image_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  variation_id  INT UNSIGNED NOT NULL,
  title         VARCHAR(150) NOT NULL,
  file_path     VARCHAR(255) NOT NULL,
  caption       TEXT         DEFAULT NULL,
  uploaded_by   INT UNSIGNED DEFAULT NULL,
  created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (image_id),
  KEY idx_refimg_variation (variation_id),
  CONSTRAINT fk_refimg_variation
    FOREIGN KEY (variation_id) REFERENCES variations (variation_id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_refimg_user
    FOREIGN KEY (uploaded_by) REFERENCES users (user_id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 9. activity_logs (audit trail)
-- ------------------------------------------------------------
CREATE TABLE activity_logs (
  log_id       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id      INT UNSIGNED DEFAULT NULL,
  action       VARCHAR(30)  NOT NULL,                     -- LOGIN, LOGOUT, CREATE, UPDATE, DELETE, EXPORT
  module       VARCHAR(40)  NOT NULL,                     -- eggs, larvae, generations, ...
  record_id    INT UNSIGNED DEFAULT NULL,
  description  VARCHAR(255) DEFAULT NULL,
  ip_address   VARCHAR(45)  DEFAULT NULL,
  created_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (log_id),
  KEY idx_logs_user (user_id),
  KEY idx_logs_module (module),
  KEY idx_logs_created (created_at),
  CONSTRAINT fk_logs_user
    FOREIGN KEY (user_id) REFERENCES users (user_id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

SET FOREIGN_KEY_CHECKS = 1;

-- ------------------------------------------------------------
-- INITIAL ADMINISTRATOR ACCOUNT
--   Username: admin
--   Password: Admin@12345   (CHANGE IT after first login)
--   Stored as a bcrypt hash; verified with password_verify().
-- ------------------------------------------------------------
INSERT INTO users (username, full_name, email, password_hash, role)
VALUES (
  'admin',
  'System Administrator',
  NULL,
  '$2y$12$WYr1ZtQ/Wp1sUEf2GQ3GlOJgUkLL57d/WJGGO4w2ir6ltNtlzlarO',
  'admin'
);