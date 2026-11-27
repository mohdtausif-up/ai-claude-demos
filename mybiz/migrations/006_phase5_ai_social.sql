-- Phase 5 — AI content assistant (G17) and social auto-post (G18).

-- Per-owner, per-calendar-month credit ledger for the AI assistant (plan limit: ai_assistant.credits_per_month).
CREATE TABLE ai_usage (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  site_id INT UNSIGNED NULL,
  period CHAR(7) NOT NULL,
  task VARCHAR(40) NOT NULL,
  provider VARCHAR(20) NOT NULL,
  credits SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_ai_user_period (user_id, period),
  KEY idx_ai_period (period, provider),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One connected Facebook Page per site. The access token is encrypted (AES-256-GCM, see Services/Social/Vault.php).
CREATE TABLE social_connections (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL UNIQUE,
  platform ENUM('facebook') NOT NULL DEFAULT 'facebook',
  page_id VARCHAR(64) NOT NULL,
  page_name VARCHAR(120) NOT NULL DEFAULT '',
  token_enc TEXT NOT NULL,
  status ENUM('connected','error') NOT NULL DEFAULT 'connected',
  last_error VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Outbound post queue. source_feature/source_id make auto-posts idempotent (one post per offer/event).
CREATE TABLE social_posts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  source_feature VARCHAR(30) NOT NULL DEFAULT 'manual',
  source_id INT UNSIGNED NULL,
  message VARCHAR(500) NOT NULL,
  link VARCHAR(255) NOT NULL DEFAULT '',
  status ENUM('queued','sent','simulated','failed','cancelled') NOT NULL DEFAULT 'queued',
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  next_attempt_at DATETIME NULL,
  external_id VARCHAR(120) NULL,
  last_error VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  sent_at DATETIME NULL,
  UNIQUE KEY uq_social_source (site_id, source_feature, source_id),
  KEY idx_social_due (status, next_attempt_at),
  KEY idx_social_site_sent (site_id, status, sent_at),
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
