-- MAB Access Manager schema
-- Runs against the existing FreeRADIUS `radius` database.
-- All application-owned tables use the mab_ prefix.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS mab_groups (
  id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name                  VARCHAR(64) NOT NULL,
  label                 VARCHAR(120) NOT NULL,
  description           VARCHAR(255) NOT NULL DEFAULT '',
  vlan_id               SMALLINT UNSIGNED NULL,
  session_timeout       INT UNSIGNED NULL,
  idle_timeout          INT UNSIGNED NULL,
  acct_interim_interval INT UNSIGNED NULL,
  filter_id             VARCHAR(64) NULL,
  is_default            TINYINT(1) NOT NULL DEFAULT 0,
  created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_mab_groups_name (name),
  KEY idx_mab_groups_default (is_default)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS mab_devices (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  mac         CHAR(17) NOT NULL,
  label       VARCHAR(120) NOT NULL DEFAULT '',
  vendor      VARCHAR(64) NOT NULL DEFAULT '',
  group_id    INT UNSIGNED NULL,
  status      ENUM('active','disabled','expired') NOT NULL DEFAULT 'active',
  expires_at  DATE NULL,
  notes       VARCHAR(500) NOT NULL DEFAULT '',
  created_by  VARCHAR(64) NOT NULL DEFAULT '',
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_mab_devices_mac (mac),
  KEY idx_mab_devices_group (group_id),
  KEY idx_mab_devices_status (status),
  KEY idx_mab_devices_expiry (expires_at),
  CONSTRAINT fk_mab_devices_group FOREIGN KEY (group_id)
    REFERENCES mab_groups (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS mab_nas_meta (
  nas_id     INT NOT NULL,
  vendor     VARCHAR(32) NOT NULL DEFAULT 'generic',
  location   VARCHAR(120) NOT NULL DEFAULT '',
  port_range VARCHAR(120) NOT NULL DEFAULT '',
  notes      VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (nas_id),
  CONSTRAINT fk_mab_nas_meta_nas FOREIGN KEY (nas_id)
    REFERENCES nas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS mab_admins (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  username       VARCHAR(64) NOT NULL,
  password_hash  VARCHAR(255) NOT NULL,
  display_name   VARCHAR(120) NOT NULL DEFAULT '',
  last_login_at  DATETIME NULL,
  last_login_ip  VARCHAR(45) NULL,
  password_changed_at DATETIME NULL,
  auth_version   INT UNSIGNED NOT NULL DEFAULT 1,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_mab_admins_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS mab_settings (
  setting_key VARCHAR(64) NOT NULL,
  value       TEXT NULL,
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS mab_audit (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  actor      VARCHAR(64) NOT NULL DEFAULT '',
  action     VARCHAR(64) NOT NULL,
  target     VARCHAR(190) NOT NULL DEFAULT '',
  details    TEXT NULL,
  ip         VARCHAR(45) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_mab_audit_created (created_at),
  KEY idx_mab_audit_actor (actor)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS mab_login_attempts (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  username     VARCHAR(64) NOT NULL DEFAULT '',
  ip           VARCHAR(45) NOT NULL DEFAULT '',
  success      TINYINT(1) NOT NULL DEFAULT 0,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_mab_login_ip_time (ip, attempted_at),
  KEY idx_mab_login_user_time (username, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Optional auth-log enrichment, backward compatible with DaloRADIUS.
ALTER TABLE radpostauth
  ADD COLUMN IF NOT EXISTS nasipaddress VARCHAR(45) NOT NULL DEFAULT '' AFTER class;
ALTER TABLE radpostauth
  ADD COLUMN IF NOT EXISTS callingstationid VARCHAR(64) NOT NULL DEFAULT '' AFTER nasipaddress;

CREATE INDEX IF NOT EXISTS idx_radpostauth_username_time
  ON radpostauth (username, authdate);

ALTER TABLE nas
  ADD COLUMN IF NOT EXISTS require_ma VARCHAR(4) NOT NULL DEFAULT 'auto';

-- Dynamic SQL client lookup used by FreeRADIUS sites-enabled/mab-dynamic.
-- Maps a NAS source IP to an exact address or IPv4/CIDR range.
CREATE OR REPLACE VIEW mab_nas_client AS
SELECT
  n.id,
  n.nasname,
  n.shortname,
  n.secret,
  n.type,
  n.server,
  n.require_ma,
  CASE
    WHEN LOCATE('/', n.nasname) > 0 THEN
      FLOOR(INET_ATON(SUBSTRING_INDEX(n.nasname, '/', 1)) /
        POW(2, 32 - CAST(SUBSTRING_INDEX(n.nasname, '/', -1) AS UNSIGNED))) *
        POW(2, 32 - CAST(SUBSTRING_INDEX(n.nasname, '/', -1) AS UNSIGNED))
    ELSE INET_ATON(n.nasname)
  END AS ip_start,
  CASE
    WHEN LOCATE('/', n.nasname) > 0 THEN
      FLOOR(INET_ATON(SUBSTRING_INDEX(n.nasname, '/', 1)) /
        POW(2, 32 - CAST(SUBSTRING_INDEX(n.nasname, '/', -1) AS UNSIGNED))) *
        POW(2, 32 - CAST(SUBSTRING_INDEX(n.nasname, '/', -1) AS UNSIGNED))
        + POW(2, 32 - CAST(SUBSTRING_INDEX(n.nasname, '/', -1) AS UNSIGNED)) - 1
    ELSE INET_ATON(n.nasname)
  END AS ip_end
FROM nas n;
