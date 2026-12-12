-- ============================================================
-- SILKWORM DBMS - IoT / Live Egg add-on (additive, safe to re-run)
-- File:   C:\xampp\htdocs\silkworm\database_iot.sql
-- Import: phpMyAdmin > click silkworm_db > Import tab > choose this file > Go
-- It only ADDS two tables. It never drops or changes existing data.
-- ============================================================
USE silkworm_db;

-- One row per monitored egg sensor ("channel"). Holds the LATEST reading,
-- so the Live Egg page is a single quick query.
CREATE TABLE IF NOT EXISTS sensor_channels (
  channel_id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  device_id        VARCHAR(40)  NOT NULL,
  channel_no       TINYINT UNSIGNED NOT NULL,          -- 1 = Egg 1, 2 = Egg 2 ...
  label            VARCHAR(100) DEFAULT NULL,
  egg_id           INT UNSIGNED DEFAULT NULL,          -- egg batch this sensor is monitoring
  temp_c           DECIMAL(6,2) DEFAULT NULL,
  cj_c             DECIMAL(6,2) DEFAULT NULL,          -- cold-junction temperature
  zone             TINYINT UNSIGNED NOT NULL DEFAULT 0, -- 0 OK,1 COLD,2 VERY COLD,3 HOT,4 FAULT,5 DEAD
  fault_reg        TINYINT UNSIGNED NOT NULL DEFAULT 0,
  dead_in_s        INT UNSIGNED DEFAULT NULL,          -- seconds left before "dead"
  dead_latched     TINYINT(1) NOT NULL DEFAULT 0,
  wifi_rssi        SMALLINT DEFAULT NULL,
  uptime_s         INT UNSIGNED DEFAULT NULL,
  last_seen        DATETIME DEFAULT NULL,
  last_logged      DATETIME DEFAULT NULL,
  last_logged_zone TINYINT UNSIGNED DEFAULT NULL,
  reset_requested  TINYINT(1) NOT NULL DEFAULT 0,      -- admin pressed "Reset dead latch"
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (channel_id),
  UNIQUE KEY uq_channel_device (device_id, channel_no),
  KEY idx_channel_egg (egg_id),
  CONSTRAINT fk_channel_egg FOREIGN KEY (egg_id) REFERENCES eggs (egg_id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- History: saved about once a minute and whenever the zone changes (not every 2 seconds).
CREATE TABLE IF NOT EXISTS sensor_readings (
  reading_id   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  channel_id   INT UNSIGNED NOT NULL,
  temp_c       DECIMAL(6,2) DEFAULT NULL,
  cj_c         DECIMAL(6,2) DEFAULT NULL,
  zone         TINYINT UNSIGNED NOT NULL,
  fault_reg    TINYINT UNSIGNED NOT NULL DEFAULT 0,
  recorded_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (reading_id),
  KEY idx_readings_channel_time (channel_id, recorded_at),
  CONSTRAINT fk_readings_channel FOREIGN KEY (channel_id) REFERENCES sensor_channels (channel_id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;
