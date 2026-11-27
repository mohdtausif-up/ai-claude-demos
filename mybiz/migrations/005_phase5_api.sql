-- Phase 5 — Platform & AI (PRD §16): M15 public REST API + webhooks, M16 Zapier/Make hooks.

-- Per-site API keys. The full token is shown once; only a SHA-256 hash is stored.
CREATE TABLE IF NOT EXISTS api_keys (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  name VARCHAR(80) NOT NULL DEFAULT '',
  key_prefix CHAR(8) NOT NULL,
  key_hash CHAR(64) NOT NULL,
  scopes JSON NOT NULL,
  created_by INT UNSIGNED NULL,
  last_used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  revoked_at DATETIME NULL,
  UNIQUE KEY uq_api_keys_prefix (key_prefix),
  KEY idx_api_keys_site (site_id),
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Outbound webhook endpoints (owner-managed, or created by Zapier/Make REST hooks when api_key_id is set).
-- The signing secret must be recoverable to sign deliveries, so it is stored AES-256-GCM encrypted with APP_KEY.
CREATE TABLE IF NOT EXISTS webhook_endpoints (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  api_key_id INT UNSIGNED NULL,
  url VARCHAR(500) NOT NULL,
  events JSON NOT NULL,
  secret_enc TEXT NOT NULL,
  status ENUM('active','disabled') NOT NULL DEFAULT 'active',
  consecutive_failures SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  last_status SMALLINT NULL,
  last_error VARCHAR(255) NULL,
  last_delivered_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_webhook_endpoints_site (site_id, status),
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE,
  FOREIGN KEY (api_key_id) REFERENCES api_keys(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Delivery queue + log. Rows are kept after completion for the owner's delivery log.
CREATE TABLE IF NOT EXISTS webhook_deliveries (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  endpoint_id INT UNSIGNED NOT NULL,
  site_id INT UNSIGNED NOT NULL,
  event_id CHAR(28) NOT NULL,
  event VARCHAR(40) NOT NULL,
  payload MEDIUMTEXT NOT NULL,
  status ENUM('pending','sending','delivered','dead') NOT NULL DEFAULT 'pending',
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  next_attempt_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  response_code SMALLINT NULL,
  last_error VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  delivered_at DATETIME NULL,
  KEY idx_webhook_due (status, next_attempt_at),
  KEY idx_webhook_site (site_id, id),
  FOREIGN KEY (endpoint_id) REFERENCES webhook_endpoints(id) ON DELETE CASCADE,
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
