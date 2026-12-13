-- Dalton's web inbox — MySQL 5.7 schema.
-- Import once (phpMyAdmin → Import, or: mysql -h HOST -u USER -p DBNAME < schema.sql).
-- Table names are prefixed with mail_ so they can share a database with other apps.

CREATE TABLE IF NOT EXISTS mail_messages (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  msg_key       CHAR(64)     NOT NULL,                 -- sha256 from the agent; makes ingest idempotent
  from_name     VARCHAR(255) NOT NULL DEFAULT '',
  from_addr     VARCHAR(320) NOT NULL DEFAULT '',
  subject       VARCHAR(998) NOT NULL DEFAULT '',
  sent_at       DATETIME     NULL,                     -- UTC
  delivered_at  DATETIME     NOT NULL,                 -- UTC
  body_text     MEDIUMTEXT   NOT NULL,
  body_html     MEDIUMTEXT   NULL,                     -- already sanitized by the agent
  dropped_attachments TEXT   NULL,                     -- JSON list of names not delivered
  is_read       TINYINT(1)   NOT NULL DEFAULT 0,
  is_archived   TINYINT(1)   NOT NULL DEFAULT 0,
  deleted_at    DATETIME     NULL,                     -- soft delete (Trash)
  PRIMARY KEY (id),
  UNIQUE KEY uq_msg_key (msg_key),
  KEY idx_box (deleted_at, is_archived, delivered_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mail_attachments (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  message_id   INT UNSIGNED NOT NULL,
  filename     VARCHAR(255) NOT NULL,
  mime         VARCHAR(100) NOT NULL,
  size         INT UNSIGNED NOT NULL,
  content_id   VARCHAR(255) NULL,                      -- set for inline images (cid:)
  stored_name  CHAR(64)     NOT NULL,                  -- random file name in private/storage/
  PRIMARY KEY (id),
  KEY idx_message (message_id),
  CONSTRAINT fk_att_message FOREIGN KEY (message_id) REFERENCES mail_messages (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mail_settings (
  name   VARCHAR(64) NOT NULL,
  value  TEXT        NOT NULL,
  PRIMARY KEY (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mail_login_attempts (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  ip            VARCHAR(45)  NOT NULL,
  attempted_at  DATETIME     NOT NULL,
  PRIMARY KEY (id),
  KEY idx_ip_time (ip, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
